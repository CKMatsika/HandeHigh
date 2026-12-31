<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Curriculum;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use App\Services\Academic\ShonaNameMatcherService;
use App\Services\StudentClassMappingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class TeacherAllocationImportController extends Controller
{
    private const SUBJECT_ALIASES = [
        'maths' => 'mathematics',
        'math' => 'mathematics',
        'eng' => 'english',
        'english lang' => 'english language',
        'lit' => 'literature',
        'geo' => 'geography',
        'geog' => 'geography',
        'hist' => 'history',
        'bio' => 'biology',
        'chem' => 'chemistry',
        'phys' => 'physics',
        'acc' => 'accounting',
        'accounts' => 'accounting',
        'poa' => 'principles of accounting',
        'comm' => 'commerce',
        'agri' => 'agriculture',
        'agric' => 'agriculture',
        'comp' => 'computer science',
        'ict' => 'computer science',
        'frs' => 'family and religious studies',
        'rs' => 'religious studies',
        'bes' => 'business enterprise skills',
        'bus' => 'business studies',
        'econ' => 'economics',
        'econs' => 'economics',
        'comb sci' => 'combined science',
        'int sci' => 'integrated science',
        'pe' => 'physical education',
        'f&n' => 'food and nutrition',
        'fn' => 'food and nutrition',
        'f&f' => 'fashion and fabrics',
        'td' => 'technical graphics',
        'tg' => 'technical graphics',
    ];

    private function resolveSchool(?User $user): ?School
    {
        if ($user?->school) {
            return $user->school;
        }
        if ($user?->hasRole('super-admin')) {
            return School::first();
        }

        return null;
    }

    private function queueKey(int $schoolId): string
    {
        return "teacher_allocations_review_queue_{$schoolId}";
    }

    public function index(Request $request)
    {
        $user = Auth::user();
        $school = $this->resolveSchool($user);
        if (! $school) {
            abort(403);
        }

        $schoolId = (int) $school->id;
        $academicYear = trim((string) $request->input('academic_year', date('Y')));
        if (! preg_match('/^20\d{2}$/', $academicYear)) {
            $academicYear = date('Y');
        }
        $term = trim((string) $request->input('term', 'Term 1'));

        $teachers = Teacher::where('school_id', $schoolId)
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get();

        $classes = SchoolClass::where('school_id', $schoolId)
            ->orderBy('grade')
            ->orderBy('name')
            ->get();

        $subjects = Subject::where('school_id', $schoolId)
            ->orderBy('name')
            ->get();

        $pendingRows = session($this->queueKey($schoolId), []);

        return view('admin.teachers.allocations-import', [
            'school' => $school,
            'academicYear' => $academicYear,
            'term' => $term,
            'teachers' => $teachers,
            'classes' => $classes,
            'subjects' => $subjects,
            'pendingRows' => $pendingRows,
        ]);
    }

    public function template()
    {
        $csv = "teacher_name,employee_code,grade,stream,class_name,subject,role_or_notes\n"
            . "Mr T. Moyo,TCH001,Form 4,South,Form 4 South,Mathematics,Class Teacher\n"
            . "Mrs R. Chikwanda,,Lower 6,Arts,Lower 6 Arts,History,Subject Teacher\n";

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="teacher_allocations_template.csv"',
        ]);
    }

    /**
     * Import Teacher Class & Subject Allocations CSV.
     * Strictly matches EXISTING Teachers, Classes, and Subjects — never creates junk duplicates.
     * Any uncertain or unmatched rows are queued safely for 1-by-1 human verification & approval.
     */
    public function import(
        Request $request,
        ShonaNameMatcherService $matcher,
        StudentClassMappingService $classMapping
    ) {
        $user = Auth::user();
        $school = $this->resolveSchool($user);
        if (! $school) {
            abort(403);
        }

        $validated = $request->validate([
            'academic_year' => ['required', 'string', 'regex:/^20\d{2}$/'],
            'term' => ['nullable', 'string', 'max:30'],
            'csv_file' => ['required', 'file', 'mimes:csv,txt', 'max:5120'],
        ]);

        $schoolId = (int) $school->id;
        $year = $validated['academic_year'];
        $term = trim((string) ($validated['term'] ?? '')) ?: 'Term 1';

        $teachers = Teacher::where('school_id', $schoolId)->get();
        $classes = SchoolClass::where('school_id', $schoolId)->get();
        $subjects = Subject::where('school_id', $schoolId)->get();

        $handle = fopen($request->file('csv_file')->getRealPath(), 'r');
        if (! $handle) {
            return back()->withErrors(['csv_file' => 'Could not read the uploaded CSV file.']);
        }

        $rawHeaders = fgetcsv($handle);
        if (! is_array($rawHeaders) || empty($rawHeaders)) {
            fclose($handle);

            return back()->withErrors(['csv_file' => 'The uploaded CSV file is empty or missing a header row.']);
        }

        $headers = array_map(function ($h) {
            $h = preg_replace('/^\xEF\xBB\xBF/', '', (string) $h);

            return strtolower(trim(str_replace([' ', '-'], '_', $h)));
        }, $rawHeaders);

        $appliedCount = 0;
        $classTeacherCount = 0;
        $curriculumCount = 0;
        $subjectLinkCount = 0;
        $pendingQueue = [];
        $rowNum = 1;

        DB::transaction(function () use (
            $handle,
            $headers,
            $teachers,
            $classes,
            $subjects,
            $matcher,
            $classMapping,
            $schoolId,
            $year,
            $term,
            $user,
            &$appliedCount,
            &$classTeacherCount,
            &$curriculumCount,
            &$subjectLinkCount,
            &$pendingQueue,
            &$rowNum
        ) {
            while (($cols = fgetcsv($handle)) !== false) {
                $rowNum++;
                if (count(array_filter($cols, fn ($v) => trim((string) $v) !== '')) === 0) {
                    continue;
                }

                $row = [];
                foreach ($headers as $i => $key) {
                    $row[$key] = trim((string) ($cols[$i] ?? ''));
                }

                $teacherRaw = $row['teacher_name'] ?? ($row['teacher'] ?? ($row['name'] ?? ''));
                $empCode = $row['employee_code'] ?? ($row['employee_id'] ?? ($row['ec_number'] ?? ''));
                $gradeRaw = $row['grade'] ?? ($row['form'] ?? '');
                $streamRaw = $row['stream'] ?? '';
                $classRaw = $row['class_name'] ?? ($row['class'] ?? '');
                $subjectRaw = $row['subject'] ?? ($row['subject_name'] ?? '');
                $roleRaw = $row['role_or_notes'] ?? ($row['role'] ?? ($row['notes'] ?? ''));

                // Skip sample placeholder row
                if (strcasecmp($teacherRaw, 'Mr T. Moyo') === 0 && strcasecmp($empCode, 'TCH001') === 0) {
                    continue;
                }

                if ($teacherRaw === '' && $empCode === '') {
                    continue;
                }

                // 1. Match Teacher
                $teacherMatch = $this->matchTeacher($teacherRaw, $empCode, $teachers, $matcher);
                $teacher = $teacherMatch['teacher'];

                // 2. Match Class (if grade/stream/class provided)
                $classSpecified = ($classRaw !== '' || $gradeRaw !== '' || $streamRaw !== '');
                $schoolClass = $classSpecified
                    ? $this->matchSchoolClass($schoolId, $classRaw, $gradeRaw, $streamRaw, $year, $classes, $classMapping)
                    : null;

                // 3. Match Subject (if subject provided)
                $subjectSpecified = ($subjectRaw !== '');
                $subject = $subjectSpecified
                    ? $this->matchSubject($subjectRaw, $subjects)
                    : null;

                $isClassTeacher = (bool) preg_match('/\b(class\s*teacher|form\s*teacher|homeroom|register\s*teacher|ct)\b/i', $roleRaw);

                $reasons = [];
                if (! $teacher) {
                    $reasons[] = $teacherMatch['reason'] ?: 'Teacher not matched';
                } elseif (($schoolClass || $subject) && ! $teacher->user_id && ($isClassTeacher || ($schoolClass && $subject))) {
                    $reasons[] = 'Teacher has no linked user login account';
                }
                if ($classSpecified && ! $schoolClass) {
                    $reasons[] = 'Class "' . trim("{$gradeRaw} {$streamRaw} {$classRaw}") . '" not matched';
                }
                if ($subjectSpecified && ! $subject) {
                    $reasons[] = 'Subject "' . $subjectRaw . '" not matched';
                }
                if (! $classSpecified && ! $subjectSpecified) {
                    $reasons[] = 'No class or subject listed on this row';
                }

                if (! empty($reasons)) {
                    $pendingQueue[] = [
                        'id' => 'talloc_' . $rowNum . '_' . substr(md5($rowNum . '|' . $teacherRaw . '|' . microtime(true)), 0, 8),
                        'row_num' => $rowNum,
                        'teacher_raw' => $teacherRaw ?: $empCode,
                        'class_raw' => trim($classRaw !== '' ? $classRaw : trim("{$gradeRaw} {$streamRaw}")),
                        'subject_raw' => $subjectRaw,
                        'role_raw' => $roleRaw,
                        'reasons' => implode(' · ', $reasons),
                        'suggested_teacher_id' => $teacher?->id ?? $teacherMatch['best_guess_id'],
                        'suggested_class_id' => $schoolClass?->id,
                        'suggested_subject_id' => $subject?->id,
                        'is_class_teacher' => $isClassTeacher,
                        'academic_year' => $year,
                        'term' => $term,
                    ];
                    continue;
                }

                $res = $this->applyAllocation($schoolId, $teacher, $schoolClass, $subject, $isClassTeacher, $year, $term);
                $appliedCount++;
                if ($res['class_teacher']) {
                    $classTeacherCount++;
                }
                if ($res['curriculum']) {
                    $curriculumCount++;
                }
                if ($res['subject_link']) {
                    $subjectLinkCount++;
                }
            }

            AuditLog::create([
                'school_id' => $schoolId,
                'user_id' => $user?->id,
                'action' => 'teacher_allocations_csv_import',
                'module' => 'teachers',
                'model_type' => Teacher::class,
                'model_id' => null,
                'description' => "Teacher Allocations CSV ({$year} {$term}): applied {$appliedCount} row(s) ({$classTeacherCount} class teacher, {$curriculumCount} class-subject curricula, {$subjectLinkCount} subject links), queued " . count($pendingQueue) . ' row(s) for manual review.',
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
            ]);
        });

        fclose($handle);

        $key = $this->queueKey($schoolId);
        if (! empty($pendingQueue)) {
            session()->put($key, $pendingQueue);
        } else {
            session()->forget($key);
        }

        return back()->with(
            'status',
            "Teacher Allocations Import Complete: Applied {$appliedCount} row(s) ({$classTeacherCount} Class Teacher, {$curriculumCount} Class-Subject Assignments, {$subjectLinkCount} Subject Links)."
                . (count($pendingQueue) ? ' (' . count($pendingQueue) . ' row(s) queued safely below for 1-by-1 verification & approval.)' : '')
        );
    }

    /**
     * Accept and apply a single safely-skipped Teacher Allocation row via AJAX.
     */
    public function acceptRow(Request $request): JsonResponse
    {
        $user = Auth::user();
        $school = $this->resolveSchool($user);
        if (! $school) {
            return response()->json(['ok' => false, 'message' => 'Unauthorized.'], 403);
        }

        $validated = $request->validate([
            'row_id' => ['required', 'string', 'max:80'],
            'teacher_id' => ['required', 'integer'],
            'class_id' => ['nullable', 'integer'],
            'subject_id' => ['nullable', 'integer'],
            'is_class_teacher' => ['nullable', 'boolean'],
        ]);

        $schoolId = (int) $school->id;
        $key = $this->queueKey($schoolId);
        $queue = session($key, []);
        $targetIndex = null;
        foreach ($queue as $idx => $item) {
            if (($item['id'] ?? '') === $validated['row_id']) {
                $targetIndex = $idx;
                break;
            }
        }

        if ($targetIndex === null) {
            return response()->json(['ok' => false, 'message' => 'This row was already processed or cleared.'], 404);
        }

        $teacher = Teacher::where('school_id', $schoolId)->where('id', (int) $validated['teacher_id'])->first();
        if (! $teacher) {
            return response()->json(['ok' => false, 'message' => 'Selected teacher not found.'], 422);
        }

        $schoolClass = ! empty($validated['class_id'])
            ? SchoolClass::where('school_id', $schoolId)->where('id', (int) $validated['class_id'])->first()
            : null;
        $subject = ! empty($validated['subject_id'])
            ? Subject::where('school_id', $schoolId)->where('id', (int) $validated['subject_id'])->first()
            : null;
        $isClassTeacher = $request->boolean('is_class_teacher');

        if (! $schoolClass && ! $subject) {
            return response()->json(['ok' => false, 'message' => 'Please choose at least a Class or a Subject to assign.'], 422);
        }

        if (($isClassTeacher || ($schoolClass && $subject)) && ! $teacher->user_id) {
            return response()->json(['ok' => false, 'message' => "{$teacher->full_name} does not have a linked login user account yet, so class/curriculum assignment cannot be saved."], 422);
        }

        $item = $queue[$targetIndex];
        $year = (string) ($item['academic_year'] ?? date('Y'));
        $term = (string) ($item['term'] ?? 'Term 1');

        DB::transaction(function () use ($schoolId, $teacher, $schoolClass, $subject, $isClassTeacher, $year, $term, $user, $item) {
            $this->applyAllocation($schoolId, $teacher, $schoolClass, $subject, $isClassTeacher, $year, $term);

            AuditLog::create([
                'school_id' => $schoolId,
                'user_id' => $user?->id,
                'action' => 'teacher_allocations_review_accept',
                'module' => 'teachers',
                'model_type' => Teacher::class,
                'model_id' => $teacher->id,
                'description' => "Verified & accepted Row {$item['row_num']} for {$teacher->full_name}"
                    . ($schoolClass ? " · Class: {$schoolClass->name}" : '')
                    . ($subject ? " · Subject: {$subject->name}" : '')
                    . ($isClassTeacher ? ' (Class Teacher)' : '') . '.',
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
            ]);
        });

        array_splice($queue, $targetIndex, 1);
        if (empty($queue)) {
            session()->forget($key);
        } else {
            session()->put($key, array_values($queue));
        }

        $summaryParts = [$teacher->full_name];
        if ($schoolClass) {
            $summaryParts[] = $schoolClass->name;
        }
        if ($subject) {
            $summaryParts[] = $subject->name;
        }
        if ($isClassTeacher) {
            $summaryParts[] = 'Class Teacher';
        }

        return response()->json([
            'ok' => true,
            'message' => 'Applied Row ' . $item['row_num'] . ': ' . implode(' · ', $summaryParts),
            'remaining' => count($queue),
        ]);
    }

    public function dismissRow(Request $request): JsonResponse
    {
        $user = Auth::user();
        $school = $this->resolveSchool($user);
        if (! $school) {
            return response()->json(['ok' => false, 'message' => 'Unauthorized.'], 403);
        }

        $validated = $request->validate([
            'row_id' => ['required', 'string', 'max:80'],
        ]);

        $key = $this->queueKey((int) $school->id);
        if ($validated['row_id'] === 'all') {
            session()->forget($key);

            return response()->json(['ok' => true, 'remaining' => 0]);
        }

        $queue = session($key, []);
        $queue = array_values(array_filter($queue, fn ($item) => ($item['id'] ?? '') !== $validated['row_id']));
        if (empty($queue)) {
            session()->forget($key);
        } else {
            session()->put($key, $queue);
        }

        return response()->json(['ok' => true, 'remaining' => count($queue)]);
    }

    private function applyAllocation(
        int $schoolId,
        Teacher $teacher,
        ?SchoolClass $schoolClass,
        ?Subject $subject,
        bool $isClassTeacher,
        string $year,
        string $term
    ): array {
        $didClassTeacher = false;
        $didCurriculum = false;
        $didSubjectLink = false;

        if ($subject) {
            $teacher->subjects()->syncWithoutDetaching([$subject->id]);
            $didSubjectLink = true;
        }

        if ($schoolClass && $isClassTeacher && $teacher->user_id) {
            $schoolClass->update(['teacher_id' => $teacher->user_id]);
            $didClassTeacher = true;
        }

        if ($schoolClass && $subject && $teacher->user_id) {
            Curriculum::updateOrCreate(
                [
                    'school_id' => $schoolId,
                    'class_id' => $schoolClass->id,
                    'subject_id' => $subject->id,
                    'academic_year' => $year,
                ],
                [
                    'teacher_id' => $teacher->user_id,
                    'term' => $term,
                ]
            );
            $didCurriculum = true;
        }

        return [
            'class_teacher' => $didClassTeacher,
            'curriculum' => $didCurriculum,
            'subject_link' => $didSubjectLink,
        ];
    }

    /**
     * @return array{teacher: ?Teacher, best_guess_id: ?int, reason: ?string}
     */
    private function matchTeacher(string $rawName, string $empCode, $teachers, ShonaNameMatcherService $matcher): array
    {
        if ($empCode !== '') {
            $byCode = $teachers->first(fn (Teacher $t) => $t->employee_id && strcasecmp(trim((string) $t->employee_id), $empCode) === 0);
            if ($byCode) {
                return ['teacher' => $byCode, 'best_guess_id' => $byCode->id, 'reason' => null];
            }
        }

        // Strip common titles (Mr, Mrs, Ms, Miss, Dr, Sir, Madam)
        $cleanName = trim((string) preg_replace('/^(mr|mrs|ms|miss|dr|prof|sir|madam)\.?\s+/i', '', trim($rawName)));
        if ($cleanName === '') {
            return ['teacher' => null, 'best_guess_id' => null, 'reason' => 'Missing teacher name'];
        }

        // Exact full-name match first
        $exact = $teachers->first(function (Teacher $t) use ($cleanName) {
            $f1 = trim($t->first_name . ' ' . $t->last_name);
            $f2 = trim($t->last_name . ' ' . $t->first_name);

            return strcasecmp($f1, $cleanName) === 0 || strcasecmp($f2, $cleanName) === 0;
        });
        if ($exact) {
            return ['teacher' => $exact, 'best_guess_id' => $exact->id, 'reason' => null];
        }

        // Initial + Surname match (e.g. "T. Moyo" -> "Tendai Moyo")
        if (preg_match('/^([a-z])\.?\s+([a-z]{2,})$/i', $cleanName, $m)) {
            $init = strtolower($m[1]);
            $sur = strtolower($m[2]);
            $initMatches = $teachers->filter(fn (Teacher $t) => str_starts_with(strtolower(trim((string) $t->first_name)), $init)
                && strtolower(trim((string) $t->last_name)) === $sur)->values();
            if ($initMatches->count() === 1) {
                $t = $initMatches->first();

                return ['teacher' => $t, 'best_guess_id' => $t->id, 'reason' => null];
            }
            if ($initMatches->count() > 1) {
                return ['teacher' => null, 'best_guess_id' => $initMatches->first()->id, 'reason' => "Ambiguous teacher initial \"{$rawName}\""];
            }
        }

        // Shona-aware phonetic fuzzy match (reusing rankStudents shape on Teacher objects)
        $ranked = $matcher->rankStudents($cleanName, $teachers, 2, 50);
        if (! empty($ranked)) {
            $top = $ranked[0];
            $second = $ranked[1] ?? null;
            if ($top['score'] >= 82 && (! $second || ($top['score'] - $second['score']) > 3 || $top['score'] >= 95)) {
                return ['teacher' => $top['student'], 'best_guess_id' => $top['student']->id, 'reason' => null];
            }

            return ['teacher' => null, 'best_guess_id' => $top['student']->id, 'reason' => "Teacher \"{$rawName}\" needs verification"];
        }

        return ['teacher' => null, 'best_guess_id' => null, 'reason' => "Teacher \"{$rawName}\" not found"];
    }

    private function matchSchoolClass(
        int $schoolId,
        string $classRaw,
        string $gradeRaw,
        string $streamRaw,
        string $year,
        $classes,
        StudentClassMappingService $classMapping
    ): ?SchoolClass {
        $grade = $classMapping->canonicalDisplayGrade($gradeRaw ?: $classRaw);
        $stream = $classMapping->canonicalStreamName($streamRaw ?: $classRaw);
        $canonicalFull = ($grade && $stream) ? $classMapping->canonicalFullClassName($grade, $stream) : null;

        if ($canonicalFull) {
            $resolved = $classMapping->resolveClass($schoolId, $canonicalFull, $grade, $year);
            if ($resolved) {
                return $resolved;
            }
        }

        if ($classRaw !== '') {
            $resolved = $classMapping->resolveClass($schoolId, $classRaw, $grade, $year);
            if ($resolved) {
                return $resolved;
            }
            $exact = $classes->first(fn (SchoolClass $c) => strcasecmp(trim((string) $c->name), $classRaw) === 0);
            if ($exact) {
                return $exact;
            }
        }

        return null;
    }

    private function matchSubject(string $rawSubject, $subjects): ?Subject
    {
        $needle = strtolower(trim($rawSubject));
        if ($needle === '') {
            return null;
        }
        $expanded = self::SUBJECT_ALIASES[$needle] ?? $needle;

        // 1. Exact code or exact name match
        $exact = $subjects->first(function (Subject $s) use ($needle, $expanded) {
            $name = strtolower(trim((string) $s->name));
            $code = strtolower(trim((string) $s->code));

            return $code === $needle || $name === $needle || $name === $expanded;
        });
        if ($exact) {
            return $exact;
        }

        // 2. Clean contains match if unique
        $contains = $subjects->filter(function (Subject $s) use ($expanded) {
            $name = strtolower(trim((string) $s->name));

            return strlen($expanded) >= 4 && (str_contains($name, $expanded) || str_contains($expanded, $name));
        })->values();

        if ($contains->count() === 1) {
            return $contains->first();
        }

        return null;
    }
}
