<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Enrollment;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Services\Academic\ShonaNameMatcherService;
use App\Services\StudentClassMappingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class HardcopyRegisterReconciliationController extends Controller
{
    private const GRADES = ['Form 1', 'Form 2', 'Form 3', 'Form 4', 'Lower 6', 'Upper 6'];
    private const O_LEVEL_STREAMS = ['North', 'East', 'South', 'West'];
    private const A_LEVEL_STREAMS = ['Arts', 'Commercials', 'Sciences'];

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

    private function streamsForGrade(string $grade): array
    {
        if (in_array($grade, ['Lower 6', 'Upper 6'], true)) {
            return self::A_LEVEL_STREAMS;
        }

        return self::O_LEVEL_STREAMS;
    }

    public function index(Request $request, StudentClassMappingService $classMapping)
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

        $selectedGrade = trim((string) $request->input('grade', 'Form 1'));
        if (! in_array($selectedGrade, self::GRADES, true)) {
            $selectedGrade = 'Form 1';
        }

        $streamOptions = $this->streamsForGrade($selectedGrade);
        $selectedStream = trim((string) $request->input('stream', ''));
        if ($selectedStream !== '' && ! in_array($selectedStream, $streamOptions, true)) {
            $selectedStream = $classMapping->canonicalStreamName($selectedStream) ?? '';
        }

        $viewMode = (string) $request->input('view', 'all');
        if (! in_array($viewMode, ['all', 'unticked', 'reconciled', 'holding'], true)) {
            $viewMode = 'all';
        }

        // Load all reconciliation records for this school + academic year
        $recRecords = DB::table('student_register_reconciliations')
            ->where('school_id', $schoolId)
            ->where('academic_year', $academicYear)
            ->get()
            ->keyBy('student_id');

        $holdingStudentIds = $recRecords->filter(fn ($r) => $r->status === 'holding')->keys()->all();
        $reconciledStudentIds = $recRecords->filter(fn ($r) => $r->status === 'reconciled')->keys()->all();

        // Count holding area students (excluding archived/deleted)
        $holdingStudents = empty($holdingStudentIds)
            ? collect()
            : Student::where('school_id', $schoolId)
                ->whereIn('id', $holdingStudentIds)
                ->where('status', '!=', 'archived')
                ->orderBy('last_name')
                ->orderBy('first_name')
                ->get();

        $holdingCount = $holdingStudents->count();

        // Fetch all students currently placed in $selectedGrade (and optional $selectedStream), excluding Holding & Archived
        $gradeStudents = $this->loadStudentsInGrade(
            $schoolId,
            $selectedGrade,
            $selectedStream,
            $holdingStudentIds,
            $classMapping
        );

        $totalInForm = $gradeStudents->count();
        $reconciledInFormCount = $gradeStudents->filter(fn (Student $s) => isset($recRecords[$s->id]) && $recRecords[$s->id]->status === 'reconciled')->count();
        $untickedInFormCount = $totalInForm - $reconciledInFormCount;

        if ($viewMode === 'unticked') {
            $displayStudents = $gradeStudents->filter(fn (Student $s) => ! isset($recRecords[$s->id]) || $recRecords[$s->id]->status !== 'reconciled')->values();
        } elseif ($viewMode === 'reconciled') {
            $displayStudents = $gradeStudents->filter(fn (Student $s) => isset($recRecords[$s->id]) && $recRecords[$s->id]->status === 'reconciled')->values();
        } elseif ($viewMode === 'holding') {
            $displayStudents = $holdingStudents;
        } else {
            $displayStudents = $gradeStudents;
        }

        // For Holding Area view, also fetch invoice/payment counts so admin knows whether hard-delete or archive applies
        $holdingFinanceCounts = [];
        if ($viewMode === 'holding' && $holdingStudents->isNotEmpty()) {
            $hIds = $holdingStudents->pluck('id')->all();
            $invCounts = DB::table('invoices')->where('school_id', $schoolId)->whereIn('student_id', $hIds)->groupBy('student_id')->selectRaw('student_id, COUNT(*) as cnt')->pluck('cnt', 'student_id');
            $payCounts = DB::table('payments')->where('school_id', $schoolId)->whereIn('student_id', $hIds)->groupBy('student_id')->selectRaw('student_id, COUNT(*) as cnt')->pluck('cnt', 'student_id');
            foreach ($hIds as $hid) {
                $holdingFinanceCounts[$hid] = ((int) ($invCounts[$hid] ?? 0)) + ((int) ($payCounts[$hid] ?? 0));
            }
        }

        $yearOptions = collect([date('Y'), (string) ((int) date('Y') + 1), (string) ((int) date('Y') - 1)])
            ->merge(DB::table('enrollments')->where('school_id', $schoolId)->distinct()->pluck('academic_year'))
            ->filter(fn ($y) => preg_match('/^20\d{2}$/', (string) $y))
            ->unique()
            ->sortDesc()
            ->values();

        $pendingEnrichmentRows = session($this->enrichmentQueueKey($schoolId, $academicYear), []);
        $reconciledFormOptions = [];
        if (! empty($pendingEnrichmentRows)) {
            $reconciledInForm = $gradeStudents
                ->filter(fn (Student $s) => isset($recRecords[$s->id]) && $recRecords[$s->id]->status === 'reconciled')
                ->values();

            $pool = $reconciledInForm->isNotEmpty()
                ? $reconciledInForm
                : (empty($reconciledStudentIds)
                    ? collect()
                    : Student::where('school_id', $schoolId)
                        ->whereIn('id', $reconciledStudentIds)
                        ->where('status', '!=', 'archived')
                        ->orderBy('last_name')
                        ->orderBy('first_name')
                        ->get());

            foreach ($pool as $st) {
                $reconciledFormOptions[] = [
                    'id' => (int) $st->id,
                    'label' => trim($st->last_name . ', ' . $st->first_name) . ' (' . ($st->getRawOriginal('class_name') ?: $st->getRawOriginal('grade') ?: 'Reconciled') . ')',
                ];
            }
        }

        return view('admin.student-reconciliation.hardcopy', [
            'school' => $school,
            'academicYear' => $academicYear,
            'yearOptions' => $yearOptions,
            'grades' => self::GRADES,
            'selectedGrade' => $selectedGrade,
            'streamOptions' => $streamOptions,
            'allStreamsMap' => [
                'o_level' => self::O_LEVEL_STREAMS,
                'a_level' => self::A_LEVEL_STREAMS,
            ],
            'selectedStream' => $selectedStream,
            'viewMode' => $viewMode,
            'displayStudents' => $displayStudents,
            'recRecords' => $recRecords,
            'totalInForm' => $totalInForm,
            'reconciledInFormCount' => $reconciledInFormCount,
            'untickedInFormCount' => $untickedInFormCount,
            'holdingCount' => $holdingCount,
            'holdingFinanceCounts' => $holdingFinanceCounts,
            'classMapping' => $classMapping,
            'pendingEnrichmentRows' => $pendingEnrichmentRows,
            'reconciledFormOptions' => $reconciledFormOptions,
        ]);
    }

    public function toggleTick(Request $request, Student $student): JsonResponse
    {
        $user = Auth::user();
        $school = $this->resolveSchool($user);
        if (! $school || (int) $student->school_id !== (int) $school->id) {
            abort(403);
        }

        $validated = $request->validate([
            'academic_year' => ['required', 'string', 'regex:/^20\d{2}$/'],
            'grade' => ['nullable', 'string', 'max:50'],
            'stream' => ['nullable', 'string', 'max:80'],
            'reconciled' => ['required', 'boolean'],
        ]);

        $schoolId = (int) $school->id;
        $year = $validated['academic_year'];

        if ($validated['reconciled']) {
            DB::table('student_register_reconciliations')->updateOrInsert(
                [
                    'school_id' => $schoolId,
                    'academic_year' => $year,
                    'student_id' => $student->id,
                ],
                [
                    'status' => 'reconciled',
                    'reconciled_grade' => $validated['grade'] ?? $student->getRawOriginal('grade'),
                    'reconciled_stream' => $validated['stream'] ?? $student->getRawOriginal('class_name'),
                    'reconciled_at' => now(),
                    'reconciled_by' => $user?->id,
                    'updated_at' => now(),
                    'created_at' => now(),
                ]
            );
        } else {
            DB::table('student_register_reconciliations')
                ->where('school_id', $schoolId)
                ->where('academic_year', $year)
                ->where('student_id', $student->id)
                ->where('status', 'reconciled')
                ->delete();
        }

        return response()->json([
            'ok' => true,
            'reconciled' => (bool) $validated['reconciled'],
        ]);
    }

    public function updateRow(Request $request, Student $student, StudentClassMappingService $classMapping): JsonResponse
    {
        $user = Auth::user();
        $school = $this->resolveSchool($user);
        if (! $school || (int) $student->school_id !== (int) $school->id) {
            abort(403);
        }

        $validated = $request->validate([
            'academic_year' => ['required', 'string', 'regex:/^20\d{2}$/'],
            'grade' => ['required', 'string', 'max:50'],
            'stream' => ['required', 'string', 'max:80'],
            'first_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['nullable', 'string', 'max:100'],
        ]);

        $schoolId = (int) $school->id;
        $year = $validated['academic_year'];
        $grade = $classMapping->canonicalDisplayGrade($validated['grade']) ?? trim($validated['grade']);
        $stream = $classMapping->canonicalStreamName($validated['stream']) ?? trim($validated['stream']);
        $fullClassName = $classMapping->canonicalFullClassName($grade, $stream) ?? trim($grade . ' ' . $stream);

        DB::transaction(function () use ($student, $validated, $schoolId, $year, $grade, $stream, $fullClassName, $classMapping, $user) {
            $oldSummary = trim($student->first_name . ' ' . $student->last_name) . ' (' . ($student->getRawOriginal('grade') ?? '—') . ' / ' . ($student->getRawOriginal('class_name') ?? '—') . ')';

            $updates = [
                'grade' => $grade,
                'class_name' => $fullClassName,
            ];
            if (! empty(trim((string) ($validated['first_name'] ?? '')))) {
                $updates['first_name'] = trim($validated['first_name']);
            }
            if (! empty(trim((string) ($validated['last_name'] ?? '')))) {
                $updates['last_name'] = trim($validated['last_name']);
            }
            $student->update($updates);

            $resolvedClass = $classMapping->resolveClass($schoolId, $fullClassName, $grade, $year)
                ?? $classMapping->resolveClass($schoolId, $stream, $grade, $year);

            $this->syncActiveEnrollment($student, $schoolId, $year, $grade, $fullClassName, $resolvedClass?->id);

            DB::table('student_register_reconciliations')->updateOrInsert(
                [
                    'school_id' => $schoolId,
                    'academic_year' => $year,
                    'student_id' => $student->id,
                ],
                [
                    'status' => 'reconciled',
                    'reconciled_grade' => $grade,
                    'reconciled_stream' => $stream,
                    'reconciled_at' => now(),
                    'reconciled_by' => $user?->id,
                    'updated_at' => now(),
                    'created_at' => now(),
                ]
            );

            AuditLog::create([
                'school_id' => $schoolId,
                'user_id' => $user?->id,
                'action' => 'hardcopy_reconcile_update',
                'module' => 'students',
                'model_type' => Student::class,
                'model_id' => $student->id,
                'description' => "Hardcopy register update: {$oldSummary} -> {$student->first_name} {$student->last_name} ({$fullClassName}).",
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
            ]);
        });

        // Check if another student in the school already has a matching/sound-alike name
        $newFullName = trim($student->first_name . ' ' . $student->last_name);
        $matcher = app(ShonaNameMatcherService::class);
        $others = DB::table('students')
            ->where('school_id', $schoolId)
            ->where('status', '!=', 'archived')
            ->where('id', '!=', $student->id)
            ->select(['id', 'first_name', 'other_names', 'last_name', 'admission_number', 'registration_number', 'grade', 'class_name'])
            ->get();
        $dupMatches = $matcher->rankStudents($newFullName, $others, 3, 92);
        $duplicateWarning = null;
        if (! empty($dupMatches)) {
            $labels = array_map(fn ($m) => trim($m['student']->first_name . ' ' . $m['student']->last_name) . ' (ID ' . $m['student']->id . ' · ' . ($m['student']->grade ?: '—') . ' ' . ($m['student']->class_name ?: '') . ')', $dupMatches);
            $duplicateWarning = 'Saved! Note: Another student with a matching/similar name already exists: ' . implode(', ', $labels) . '. Leave any duplicate unticked and move it to Holding to clean up.';
        }

        return response()->json([
            'ok' => true,
            'full_name' => $newFullName,
            'grade' => $grade,
            'stream' => $stream,
            'class_name' => $fullClassName,
            'duplicate_warning' => $duplicateWarning,
        ]);
    }

    public function searchMissing(Request $request, ShonaNameMatcherService $matcher, StudentClassMappingService $classMapping): JsonResponse
    {
        $user = Auth::user();
        $school = $this->resolveSchool($user);
        if (! $school) {
            abort(403);
        }

        $q = trim((string) $request->query('q', ''));
        $year = trim((string) $request->query('academic_year', date('Y')));
        if (mb_strlen($q) < 2) {
            return response()->json(['matches' => []]);
        }

        $schoolId = (int) $school->id;

        // Lightweight fetch of all non-archived students in this school (~1,059 rows = <5ms)
        $allStudents = DB::table('students')
            ->where('school_id', $schoolId)
            ->where('status', '!=', 'archived')
            ->select(['id', 'first_name', 'other_names', 'last_name', 'admission_number', 'registration_number', 'grade', 'class_name', 'status'])
            ->get();

        $ranked = $matcher->rankStudents($q, $allStudents, 15, 62);
        if (empty($ranked)) {
            return response()->json(['matches' => []]);
        }

        $matchedIds = array_map(fn ($r) => $r['student']->id, $ranked);

        // Fetch latest active enrollment + reconciliation status for these top 15 matches
        $latestEnrollments = DB::table('enrollments as e')
            ->leftJoin('classes as c', 'c.id', '=', 'e.class_id')
            ->where('e.school_id', $schoolId)
            ->whereIn('e.student_id', $matchedIds)
            ->where('e.status', 'active')
            ->orderByDesc('e.id')
            ->get(['e.student_id', 'e.grade', 'e.class_name', 'c.grade as class_grade', 'c.name as class_reg_name'])
            ->unique('student_id')
            ->keyBy('student_id');

        $recMap = DB::table('student_register_reconciliations')
            ->where('school_id', $schoolId)
            ->where('academic_year', $year)
            ->whereIn('student_id', $matchedIds)
            ->get()
            ->keyBy('student_id');

        $results = array_map(function ($item) use ($latestEnrollments, $recMap, $classMapping) {
            $s = $item['student'];
            $enr = $latestEnrollments->get($s->id);
            $rec = $recMap->get($s->id);
            $currentGrade = $classMapping->canonicalDisplayGrade($enr?->class_grade ?? $enr?->grade ?? $s->grade) ?? ($s->grade ?: 'Unplaced');
            $currentClass = $enr?->class_reg_name ?? $enr?->class_name ?? $s->class_name ?? '—';

            return [
                'id' => $s->id,
                'first_name' => $s->first_name,
                'last_name' => $s->last_name,
                'full_name' => trim($s->first_name . ' ' . $s->last_name),
                'admission_number' => $s->admission_number,
                'current_grade' => $currentGrade,
                'current_class' => $currentClass,
                'status' => $s->status,
                'rec_status' => $rec?->status,
                'score' => $item['score'],
                'pull_url' => route('admin.student-reconciliation.hardcopy.pull', $s->id),
            ];
        }, $ranked);

        return response()->json(['matches' => $results]);
    }

    public function pullStudent(Request $request, Student $student, StudentClassMappingService $classMapping)
    {
        $user = Auth::user();
        $school = $this->resolveSchool($user);
        if (! $school || (int) $student->school_id !== (int) $school->id) {
            abort(403);
        }

        $validated = $request->validate([
            'academic_year' => ['required', 'string', 'regex:/^20\d{2}$/'],
            'grade' => ['required', 'string', 'max:50'],
            'stream' => ['required', 'string', 'max:80'],
            'first_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['nullable', 'string', 'max:100'],
        ]);

        $schoolId = (int) $school->id;
        $year = $validated['academic_year'];
        $grade = $classMapping->canonicalDisplayGrade($validated['grade']) ?? trim($validated['grade']);
        $stream = $classMapping->canonicalStreamName($validated['stream']) ?? trim($validated['stream']);
        $fullClassName = $classMapping->canonicalFullClassName($grade, $stream) ?? trim($grade . ' ' . $stream);

        DB::transaction(function () use ($student, $validated, $schoolId, $year, $grade, $stream, $fullClassName, $classMapping, $user) {
            $oldName = trim($student->first_name . ' ' . $student->last_name);
            $oldPlacement = ($student->getRawOriginal('grade') ?? '—') . ' / ' . ($student->getRawOriginal('class_name') ?? '—');

            $updates = [
                'grade' => $grade,
                'class_name' => $fullClassName,
                'status' => 'active',
            ];
            if (! empty(trim((string) ($validated['first_name'] ?? '')))) {
                $updates['first_name'] = trim($validated['first_name']);
            }
            if (! empty(trim((string) ($validated['last_name'] ?? '')))) {
                $updates['last_name'] = trim($validated['last_name']);
            }
            $student->update($updates);

            $resolvedClass = $classMapping->resolveClass($schoolId, $fullClassName, $grade, $year)
                ?? $classMapping->resolveClass($schoolId, $stream, $grade, $year);

            $this->syncActiveEnrollment($student, $schoolId, $year, $grade, $fullClassName, $resolvedClass?->id);

            DB::table('student_register_reconciliations')->updateOrInsert(
                [
                    'school_id' => $schoolId,
                    'academic_year' => $year,
                    'student_id' => $student->id,
                ],
                [
                    'status' => 'reconciled',
                    'reconciled_grade' => $grade,
                    'reconciled_stream' => $stream,
                    'reconciled_at' => now(),
                    'reconciled_by' => $user?->id,
                    'updated_at' => now(),
                    'created_at' => now(),
                ]
            );

            AuditLog::create([
                'school_id' => $schoolId,
                'user_id' => $user?->id,
                'action' => 'hardcopy_reconcile_pull',
                'module' => 'students',
                'model_type' => Student::class,
                'model_id' => $student->id,
                'description' => "Pulled student {$oldName} ({$oldPlacement}) into {$fullClassName} as {$student->first_name} {$student->last_name} and marked reconciled.",
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
            ]);
        });

        return back()->with('status', "Moved {$student->first_name} {$student->last_name} into {$fullClassName} and ticked Reconciled ✓.");
    }

    public function quickAdd(Request $request, StudentClassMappingService $classMapping, ShonaNameMatcherService $matcher)
    {
        $user = Auth::user();
        $school = $this->resolveSchool($user);
        if (! $school) {
            abort(403);
        }

        $validated = $request->validate([
            'academic_year' => ['required', 'string', 'regex:/^20\d{2}$/'],
            'grade' => ['required', 'string', 'max:50'],
            'stream' => ['required', 'string', 'max:80'],
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'gender' => ['nullable', 'in:male,female'],
            'is_boarding' => ['nullable', 'boolean'],
            'force_create' => ['nullable', 'boolean'],
        ]);

        $schoolId = (int) $school->id;

        // Shona-aware duplicate guard: prevent accidental duplicate creation unless explicitly confirmed
        if (! $request->boolean('force_create')) {
            $candidateName = trim($validated['first_name'] . ' ' . $validated['last_name']);
            $existingStudents = DB::table('students')
                ->where('school_id', $schoolId)
                ->where('status', '!=', 'archived')
                ->select(['id', 'first_name', 'other_names', 'last_name', 'admission_number', 'registration_number', 'grade', 'class_name', 'status'])
                ->get();

            $possibleDups = $matcher->rankStudents($candidateName, $existingStudents, 3, 86);
            if (! empty($possibleDups)) {
                $summary = array_map(
                    fn ($m) => trim($m['student']->first_name . ' ' . $m['student']->last_name)
                        . ' [ID ' . $m['student']->id . ' · ' . ($m['student']->grade ?: 'Unplaced') . ' / ' . ($m['student']->class_name ?: '—') . ', ' . $m['score'] . '% match]',
                    $possibleDups
                );

                return back()
                    ->withErrors([
                        'quick_add' => 'Possible duplicate student already exists: ' . implode('; ', $summary)
                            . '. Use the Shona Phonetic Search bar above to pull and edit them instead, OR tick "Confirm create anyway" in Quick-Add if this is genuinely a different student.',
                    ])
                    ->withInput();
            }
        }
        $year = $validated['academic_year'];
        $grade = $classMapping->canonicalDisplayGrade($validated['grade']) ?? trim($validated['grade']);
        $stream = $classMapping->canonicalStreamName($validated['stream']) ?? trim($validated['stream']);
        $fullClassName = $classMapping->canonicalFullClassName($grade, $stream) ?? trim($grade . ' ' . $stream);

        $student = DB::transaction(function () use ($validated, $schoolId, $year, $grade, $stream, $fullClassName, $classMapping, $user, $request) {
            $isBoarding = $request->boolean('is_boarding');

            $student = Student::create([
                'school_id' => $schoolId,
                'first_name' => trim($validated['first_name']),
                'last_name' => trim($validated['last_name']),
                'gender' => $validated['gender'] ?? null,
                'grade' => $grade,
                'class_name' => $fullClassName,
                'is_boarding' => $isBoarding,
                'status' => 'active',
            ]);

            $resolvedClass = $classMapping->resolveClass($schoolId, $fullClassName, $grade, $year)
                ?? $classMapping->resolveClass($schoolId, $stream, $grade, $year);

            $this->syncActiveEnrollment($student, $schoolId, $year, $grade, $fullClassName, $resolvedClass?->id);

            DB::table('student_register_reconciliations')->insert([
                'school_id' => $schoolId,
                'academic_year' => $year,
                'student_id' => $student->id,
                'status' => 'reconciled',
                'reconciled_grade' => $grade,
                'reconciled_stream' => $stream,
                'reconciled_at' => now(),
                'reconciled_by' => $user?->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            AuditLog::create([
                'school_id' => $schoolId,
                'user_id' => $user?->id,
                'action' => 'hardcopy_reconcile_quick_add',
                'module' => 'students',
                'model_type' => Student::class,
                'model_id' => $student->id,
                'description' => "Quick-added missing register student {$student->first_name} {$student->last_name} into {$fullClassName} ({$year}).",
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
            ]);

            return $student;
        });

        return back()->with('status', "Added {$student->first_name} {$student->last_name} to {$fullClassName} and marked Reconciled ✓.");
    }

    public function moveUntickedToHolding(Request $request, StudentClassMappingService $classMapping)
    {
        $user = Auth::user();
        $school = $this->resolveSchool($user);
        if (! $school) {
            abort(403);
        }

        $validated = $request->validate([
            'academic_year' => ['required', 'string', 'regex:/^20\d{2}$/'],
            'grade' => ['required', 'string', 'max:50'],
            'stream' => ['nullable', 'string', 'max:80'],
            'student_id' => ['nullable', 'integer'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $schoolId = (int) $school->id;
        $year = $validated['academic_year'];
        $grade = $validated['grade'];
        $stream = trim((string) ($validated['stream'] ?? ''));
        $reason = trim((string) ($validated['reason'] ?? '')) ?: "Not on {$year} {$grade}" . ($stream ? " {$stream}" : '') . ' hardcopy register';

        $recRecords = DB::table('student_register_reconciliations')
            ->where('school_id', $schoolId)
            ->where('academic_year', $year)
            ->get()
            ->keyBy('student_id');

        $holdingIds = $recRecords->filter(fn ($r) => $r->status === 'holding')->keys()->all();

        if (! empty($validated['student_id'])) {
            $targets = Student::where('school_id', $schoolId)
                ->where('id', (int) $validated['student_id'])
                ->with(['currentEnrollment.class'])
                ->get();
        } else {
            $allInForm = $this->loadStudentsInGrade($schoolId, $grade, $stream, $holdingIds, $classMapping);
            $targets = $allInForm->filter(fn (Student $s) => ! isset($recRecords[$s->id]) || $recRecords[$s->id]->status !== 'reconciled')->values();
        }

        if ($targets->isEmpty()) {
            return back()->with('status', 'No unticked students to move to the Holding Area.');
        }

        $movedCount = 0;

        DB::transaction(function () use ($targets, $schoolId, $year, $reason, $user, &$movedCount) {
            foreach ($targets as $student) {
                $enr = $student->currentEnrollment;
                $prevGrade = $enr?->class?->grade ?? $enr?->grade ?? $student->getRawOriginal('grade');
                $prevClass = $enr?->class?->name ?? $enr?->class_name ?? $student->getRawOriginal('class_name');
                $prevClassId = $enr?->class_id;

                DB::table('student_register_reconciliations')->updateOrInsert(
                    [
                        'school_id' => $schoolId,
                        'academic_year' => $year,
                        'student_id' => $student->id,
                    ],
                    [
                        'status' => 'holding',
                        'previous_grade' => $prevGrade,
                        'previous_class_name' => $prevClass,
                        'previous_class_id' => $prevClassId,
                        'previous_status' => $student->status,
                        'holding_reason' => $reason,
                        'moved_to_holding_at' => now(),
                        'moved_to_holding_by' => $user?->id,
                        'updated_at' => now(),
                        'created_at' => now(),
                    ]
                );

                // Remove student from that Form cleanly into the Unreconciled Holding Area
                $student->update([
                    'grade' => 'Holding',
                    'class_name' => 'Unreconciled Holding',
                ]);

                // Detach active enrollments from that form without deleting historical enrollment records
                Enrollment::where('school_id', $schoolId)
                    ->where('student_id', $student->id)
                    ->where('status', 'active')
                    ->update([
                        'status' => 'holding',
                    ]);

                $movedCount++;
            }

            AuditLog::create([
                'school_id' => $schoolId,
                'user_id' => $user?->id,
                'action' => 'hardcopy_moved_to_holding',
                'module' => 'students',
                'model_type' => Student::class,
                'model_id' => $movedCount === 1 ? $targets->first()->id : null,
                'description' => "Moved {$movedCount} unreconciled student(s) to Unreconciled Holding Area ({$reason}).",
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
            ]);
        });

        return back()->with('status', "Moved {$movedCount} unreconciled student(s) out of {$grade} into the Unreconciled Holding Area for final review.");
    }

    public function resolveHolding(Request $request, Student $student, StudentClassMappingService $classMapping)
    {
        $user = Auth::user();
        $school = $this->resolveSchool($user);
        if (! $school || (int) $student->school_id !== (int) $school->id) {
            abort(403);
        }

        $validated = $request->validate([
            'academic_year' => ['required', 'string', 'regex:/^20\d{2}$/'],
            'action' => ['required', 'in:reallocate,deactivate,archive,delete'],
            'grade' => ['nullable', 'string', 'max:50'],
            'stream' => ['nullable', 'string', 'max:80'],
        ]);

        $schoolId = (int) $school->id;
        $year = $validated['academic_year'];
        $action = $validated['action'];

        if ($action === 'reallocate') {
            $grade = $classMapping->canonicalDisplayGrade($validated['grade'] ?? null);
            $stream = $classMapping->canonicalStreamName($validated['stream'] ?? null);
            if (! $grade || ! $stream) {
                return back()->withErrors(['holding' => 'Please select both a Form and a Stream/Major to reallocate this student.']);
            }
            $fullClassName = $classMapping->canonicalFullClassName($grade, $stream) ?? trim($grade . ' ' . $stream);

            DB::transaction(function () use ($student, $schoolId, $year, $grade, $stream, $fullClassName, $classMapping, $user) {
                $student->update([
                    'grade' => $grade,
                    'class_name' => $fullClassName,
                    'status' => 'active',
                ]);

                $resolvedClass = $classMapping->resolveClass($schoolId, $fullClassName, $grade, $year)
                    ?? $classMapping->resolveClass($schoolId, $stream, $grade, $year);

                $this->syncActiveEnrollment($student, $schoolId, $year, $grade, $fullClassName, $resolvedClass?->id);

                DB::table('student_register_reconciliations')->updateOrInsert(
                    [
                        'school_id' => $schoolId,
                        'academic_year' => $year,
                        'student_id' => $student->id,
                    ],
                    [
                        'status' => 'reconciled',
                        'reconciled_grade' => $grade,
                        'reconciled_stream' => $stream,
                        'reconciled_at' => now(),
                        'reconciled_by' => $user?->id,
                        'updated_at' => now(),
                        'created_at' => now(),
                    ]
                );

                AuditLog::create([
                    'school_id' => $schoolId,
                    'user_id' => $user?->id,
                    'action' => 'holding_reallocated',
                    'module' => 'students',
                    'model_type' => Student::class,
                    'model_id' => $student->id,
                    'description' => "Reallocated {$student->first_name} {$student->last_name} from Holding Area into {$fullClassName} ({$year}).",
                    'ip_address' => request()->ip(),
                    'user_agent' => request()->userAgent(),
                ]);
            });

            return back()->with('status', "Reallocated {$student->first_name} {$student->last_name} into {$fullClassName} and marked Reconciled ✓.");
        }

        if ($action === 'deactivate') {
            DB::transaction(function () use ($student, $schoolId, $year, $user) {
                $student->update(['status' => 'inactive']);
                DB::table('student_register_reconciliations')
                    ->where('school_id', $schoolId)
                    ->where('academic_year', $year)
                    ->where('student_id', $student->id)
                    ->delete();

                AuditLog::create([
                    'school_id' => $schoolId,
                    'user_id' => $user?->id,
                    'action' => 'holding_deactivated',
                    'module' => 'students',
                    'model_type' => Student::class,
                    'model_id' => $student->id,
                    'description' => "Marked {$student->first_name} {$student->last_name} Inactive from Unreconciled Holding Area.",
                    'ip_address' => request()->ip(),
                    'user_agent' => request()->userAgent(),
                ]);
            });

            return back()->with('status', "Marked {$student->first_name} {$student->last_name} as Inactive.");
        }

        // Archive or safe delete (only hard-delete if 0 invoices & 0 payments)
        $hasFinancialHistory = Invoice::where('school_id', $schoolId)->where('student_id', $student->id)->exists()
            || Payment::where('school_id', $schoolId)->where('student_id', $student->id)->exists();

        if ($action === 'delete' && ! $hasFinancialHistory) {
            $name = trim($student->first_name . ' ' . $student->last_name);
            DB::transaction(function () use ($student, $schoolId, $user, $name) {
                AuditLog::create([
                    'school_id' => $schoolId,
                    'user_id' => $user?->id,
                    'action' => 'holding_deleted',
                    'module' => 'students',
                    'model_type' => Student::class,
                    'model_id' => $student->id,
                    'description' => "Deleted unreconciled ghost student {$name} (0 invoices, 0 payments) from Holding Area.",
                    'ip_address' => request()->ip(),
                    'user_agent' => request()->userAgent(),
                ]);
                $student->delete();
            });

            return back()->with('status', "Permanently deleted {$name} (had no invoices or payments).");
        }

        // Archive (either requested explicitly OR fallback when financial records exist)
        DB::transaction(function () use ($student, $schoolId, $year, $user) {
            $student->update([
                'status_before_archive' => $student->status,
                'status' => 'archived',
                'archived_at' => now(),
                'archived_by' => $user?->id,
                'archive_reason' => "Archived from {$year} Unreconciled Holding Area",
            ]);
            DB::table('student_register_reconciliations')
                ->where('school_id', $schoolId)
                ->where('academic_year', $year)
                ->where('student_id', $student->id)
                ->delete();

            AuditLog::create([
                'school_id' => $schoolId,
                'user_id' => $user?->id,
                'action' => 'holding_archived',
                'module' => 'students',
                'model_type' => Student::class,
                'model_id' => $student->id,
                'description' => "Archived {$student->first_name} {$student->last_name} from {$year} Unreconciled Holding Area (financial history preserved).",
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
            ]);
        });

        $note = ($action === 'delete' && $hasFinancialHistory)
            ? "Archived {$student->first_name} {$student->last_name} instead of deleting because they have existing invoices/payments."
            : "Archived {$student->first_name} {$student->last_name} from the Holding Area.";

        return back()->with('status', $note);
    }

    private function syncActiveEnrollment(Student $student, int $schoolId, string $year, string $grade, string $fullClassName, ?int $classId): void
    {
        $enrollment = Enrollment::where('school_id', $schoolId)
            ->where('student_id', $student->id)
            ->whereIn('status', ['active', 'holding'])
            ->orderByDesc('id')
            ->first();

        if ($enrollment) {
            $enrollment->update([
                'academic_year' => $enrollment->academic_year ?: $year,
                'grade' => $grade,
                'class_name' => $fullClassName,
                'class_id' => $classId,
                'status' => 'active',
            ]);
        } else {
            Enrollment::create([
                'school_id' => $schoolId,
                'student_id' => $student->id,
                'academic_year' => $year,
                'term' => 'Term 1',
                'enrollment_date' => now()->toDateString(),
                'grade' => $grade,
                'class_name' => $fullClassName,
                'class_id' => $classId,
                'is_boarding' => (bool) $student->is_boarding,
                'student_type' => $student->is_boarding ? 'boarding' : 'day',
                'status' => 'active',
            ]);
        }
    }

    private function loadStudentsInGrade(
        int $schoolId,
        string $grade,
        string $stream,
        array $excludeStudentIds,
        StudentClassMappingService $classMapping
    ) {
        $latestActiveEnrollmentMap = DB::table('enrollments')
            ->where('school_id', $schoolId)
            ->where('status', 'active')
            ->groupBy('student_id')
            ->selectRaw('student_id, MAX(id) as latest_id')
            ->pluck('latest_id', 'student_id');

        $activeEnrolledStudentIds = $latestActiveEnrollmentMap->keys()->all();
        $latestActiveEnrollmentIds = $latestActiveEnrollmentMap->values()->all();

        $gradeAliases = $classMapping->gradeAliases($grade);
        $likePrefixes = [];
        if (preg_match('/^Form\s+(\d+)$/i', $grade, $gm)) {
            $likePrefixes[] = 'Form ' . $gm[1] . ' %';
            $likePrefixes[] = 'Grade ' . $gm[1] . ' %';
        } elseif (strcasecmp($grade, 'Lower 6') === 0) {
            $likePrefixes[] = 'Lower 6 %';
            $likePrefixes[] = 'Lowers 6 %';
            $likePrefixes[] = '5 Lower 6%';
            $likePrefixes[] = 'Form 5 %';
        } elseif (strcasecmp($grade, 'Upper 6') === 0) {
            $likePrefixes[] = 'Upper 6 %';
            $likePrefixes[] = 'Uppers 6 %';
            $likePrefixes[] = '6 Upper 6%';
            $likePrefixes[] = 'Form 6 %';
        }

        $enrolledGradeIds = empty($latestActiveEnrollmentIds)
            ? []
            : DB::table('enrollments as e')
                ->leftJoin('classes as c', 'c.id', '=', 'e.class_id')
                ->whereIn('e.id', $latestActiveEnrollmentIds)
                ->where(function ($eq) use ($gradeAliases, $likePrefixes) {
                    $eq->whereIn(DB::raw('COALESCE(c.grade, e.grade)'), $gradeAliases);
                    foreach ($likePrefixes as $pfx) {
                        $eq->orWhere(DB::raw('COALESCE(c.grade, e.grade)'), 'like', $pfx)
                            ->orWhere(DB::raw('COALESCE(c.name, e.class_name)'), 'like', $pfx);
                    }
                })
                ->pluck('e.student_id')
                ->all();

        $query = Student::where('school_id', $schoolId)
            ->where('status', 'active')
            ->with(['currentEnrollment.class'])
            ->where(function ($q) use ($enrolledGradeIds, $activeEnrolledStudentIds, $gradeAliases, $likePrefixes) {
                if (! empty($enrolledGradeIds)) {
                    $q->whereIn('students.id', $enrolledGradeIds);
                }
                $q->orWhere(function ($profileQ) use ($activeEnrolledStudentIds, $gradeAliases, $likePrefixes) {
                    if (! empty($activeEnrolledStudentIds)) {
                        $profileQ->whereNotIn('students.id', $activeEnrolledStudentIds);
                    }
                    $profileQ->where(function ($matchQ) use ($gradeAliases, $likePrefixes) {
                        $matchQ->whereIn('students.grade', $gradeAliases);
                        foreach ($likePrefixes as $pfx) {
                            $matchQ->orWhere('students.grade', 'like', $pfx)
                                ->orWhere('students.class_name', 'like', $pfx);
                        }
                    });
                });
            });

        if (! empty($excludeStudentIds)) {
            $query->whereNotIn('students.id', $excludeStudentIds);
        }

        if ($stream !== '') {
            $streamVariants = $classMapping->streamMatchVariants($stream);
            $exactNames = array_values(array_unique(array_merge([$stream], $streamVariants['exact'])));
            $likeSuffixes = $streamVariants['likes'];

            $enrolledStreamIds = empty($latestActiveEnrollmentIds)
                ? []
                : DB::table('enrollments as e')
                    ->leftJoin('classes as c', 'c.id', '=', 'e.class_id')
                    ->whereIn('e.id', $latestActiveEnrollmentIds)
                    ->where(function ($sq) use ($exactNames, $likeSuffixes) {
                        $sq->whereIn(DB::raw('COALESCE(c.name, e.class_name)'), $exactNames);
                        foreach ($likeSuffixes as $like) {
                            $sq->orWhere(DB::raw('COALESCE(c.name, e.class_name)'), 'like', $like);
                        }
                    })
                    ->pluck('e.student_id')
                    ->all();

            $query->where(function ($q) use ($enrolledStreamIds, $activeEnrolledStudentIds, $exactNames, $likeSuffixes) {
                if (! empty($enrolledStreamIds)) {
                    $q->whereIn('students.id', $enrolledStreamIds);
                }
                $q->orWhere(function ($profileQ) use ($activeEnrolledStudentIds, $exactNames, $likeSuffixes) {
                    if (! empty($activeEnrolledStudentIds)) {
                        $profileQ->whereNotIn('students.id', $activeEnrolledStudentIds);
                    }
                    $profileQ->where(function ($matchQ) use ($exactNames, $likeSuffixes) {
                        $matchQ->whereIn('students.class_name', $exactNames);
                        foreach ($likeSuffixes as $like) {
                            $matchQ->orWhere('students.class_name', 'like', $like);
                        }
                    });
                });
            });
        }

        return $query->orderBy('last_name')->orderBy('first_name')->get();
    }

    /**
     * Download blank CSV template for enriching already-reconciled students (DOB, Gender, Middle Name & Guardian).
     */
    public function downloadEnrichmentTemplate()
    {
        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="class_register_enrichment_template.csv"',
        ];

        $csv = "first_name,other_names,last_name,gender,dob,grade,stream,guardian_name,relationship,guardian_phone,guardian_whatsapp,guardian_email\n"
            . "Sasha,Nokutenda,Chipiro,female,2009-01-05,Form 4,South,Nasha Makunike,Mother,0778508591,0715481212,\n";

        return response($csv, 200, $headers);
    }

    /**
     * Import a Class Register CSV to update Gender, DOB, Middle Name, and Guardian details
     * STRICTLY for students who are ALREADY reconciled in the selected Academic Year.
     * Never creates new students, never alters placements, and never touches financial records.
     */
    public function importEnrichmentCsv(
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
            'grade' => ['nullable', 'string', 'max:50'],
            'csv_file' => ['required', 'file', 'mimes:csv,txt', 'max:5120'],
        ]);

        $schoolId = (int) $school->id;
        $year = $validated['academic_year'];
        $preferredGrade = trim((string) ($validated['grade'] ?? ''));

        // Strictly load ONLY students who are ALREADY reconciled for this academic year
        $reconciledIds = DB::table('student_register_reconciliations')
            ->where('school_id', $schoolId)
            ->where('academic_year', $year)
            ->where('status', 'reconciled')
            ->pluck('student_id')
            ->all();

        if (empty($reconciledIds)) {
            return back()->withErrors([
                'csv_file' => "No students have been ticked Reconciled ✓ for {$year} yet. Please reconcile your Form register first before uploading DOB/Gender/Guardian details.",
            ]);
        }

        $reconciledStudents = Student::where('school_id', $schoolId)
            ->whereIn('id', $reconciledIds)
            ->where('status', '!=', 'archived')
            ->with(['guardians'])
            ->get();

        // Scope primarily to the selected Grade if provided, with fallback to all reconciled students in the year
        $gradeScopedStudents = $preferredGrade !== ''
            ? $reconciledStudents->filter(function (Student $s) use ($preferredGrade, $classMapping) {
                $g = $classMapping->canonicalDisplayGrade($s->getRawOriginal('grade') ?: $s->getRawOriginal('class_name'));

                return $g && strcasecmp($g, $preferredGrade) === 0;
            })->values()
            : $reconciledStudents;

        $handle = fopen($request->file('csv_file')->getRealPath(), 'r');
        if (! $handle) {
            return back()->withErrors(['csv_file' => 'Could not read the uploaded CSV file.']);
        }

        $rawHeaders = fgetcsv($handle);
        if (! is_array($rawHeaders) || empty($rawHeaders)) {
            fclose($handle);

            return back()->withErrors(['csv_file' => 'The uploaded CSV file is empty or missing a header row.']);
        }

        // Normalize header names (strip BOM, lowercase, trim)
        $headers = array_map(function ($h) {
            $h = preg_replace('/^\xEF\xBB\xBF/', '', (string) $h);

            return strtolower(trim(str_replace([' ', '-'], '_', $h)));
        }, $rawHeaders);

        $updatedStudents = 0;
        $guardiansLinked = 0;
        $pendingReviewRows = [];
        $rowNum = 1;

        DB::transaction(function () use (
            $handle,
            $headers,
            $gradeScopedStudents,
            $reconciledStudents,
            $matcher,
            $schoolId,
            $year,
            $user,
            &$updatedStudents,
            &$guardiansLinked,
            &$pendingReviewRows,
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

                $firstName = $row['first_name'] ?? '';
                $otherNames = $row['other_names'] ?? ($row['initial_'] ?? ($row['middle_name'] ?? ''));
                $lastName = $row['last_name'] ?? ($row['surname'] ?? '');

                // Skip sample placeholder row if left in CSV
                if (strcasecmp($firstName, 'John') === 0 && strcasecmp($lastName, 'Doe') === 0) {
                    continue;
                }

                $fullNameQuery = trim("{$firstName} {$lastName}");
                if ($fullNameQuery === '') {
                    continue;
                }

                $payload = [
                    'first_name' => $firstName,
                    'other_names' => $otherNames,
                    'last_name' => $lastName,
                    'gender' => $row['gender'] ?? '',
                    'dob' => $row['dob'] ?? ($row['date_of_birth'] ?? ''),
                    'birth_entry_number' => $row['birth_entry_number'] ?? ($row['birth_entry'] ?? ($row['birth_cert_number'] ?? '')),
                    'guardian_name' => $row['guardian_name'] ?? ($row['contact_full_name'] ?? ''),
                    'relationship' => $row['relationship'] ?? ($row['relationship_to_contact'] ?? 'Guardian'),
                    'guardian_phone' => $row['guardian_phone'] ?? ($row['contact_phone_number'] ?? ''),
                    'guardian_whatsapp' => $row['guardian_whatsapp'] ?? ($row['contact_whatsapp_number'] ?? ''),
                    'guardian_email' => $row['guardian_email'] ?? ($row['contact_email'] ?? ''),
                ];

                // Match ONLY against already-reconciled students (preferring selected grade first)
                $ranked = $matcher->rankStudents($fullNameQuery, $gradeScopedStudents, 2, 82);
                if (empty($ranked) && $gradeScopedStudents->count() !== $reconciledStudents->count()) {
                    $ranked = $matcher->rankStudents($fullNameQuery, $reconciledStudents, 2, 86);
                }

                $skipReason = null;
                if (empty($ranked)) {
                    $skipReason = 'Spelling difference — please verify & pick the matching student';
                } elseif (count($ranked) >= 2 && ($ranked[0]['score'] - $ranked[1]['score']) <= 2 && $ranked[0]['score'] < 96) {
                    $skipReason = "Ambiguous match between {$ranked[0]['student']->first_name} {$ranked[0]['student']->last_name} and {$ranked[1]['student']->first_name} {$ranked[1]['student']->last_name}";
                }

                if ($skipReason !== null) {
                    // Build ranked Shona-phonetic suggestions from already-reconciled students for 1-click human review
                    $suggMatches = $matcher->rankStudents($fullNameQuery, $gradeScopedStudents, 5, 35);
                    if (empty($suggMatches) && $gradeScopedStudents->count() !== $reconciledStudents->count()) {
                        $suggMatches = $matcher->rankStudents($fullNameQuery, $reconciledStudents, 5, 45);
                    }

                    $suggestions = array_map(fn ($m) => [
                        'student_id' => (int) $m['student']->id,
                        'name' => trim($m['student']->last_name . ', ' . $m['student']->first_name),
                        'class_name' => $m['student']->getRawOriginal('class_name') ?: $m['student']->getRawOriginal('grade') ?: 'Reconciled',
                        'score' => (int) $m['score'],
                    ], $suggMatches);

                    $pendingReviewRows[] = [
                        'id' => 'row_' . $rowNum . '_' . substr(md5($rowNum . '|' . $fullNameQuery . '|' . microtime(true)), 0, 8),
                        'row_num' => $rowNum,
                        'csv_name' => $fullNameQuery,
                        'reason' => $skipReason,
                        'payload' => $payload,
                        'suggestions' => $suggestions,
                    ];
                    continue;
                }

                /** @var Student $student */
                $student = $ranked[0]['student'];
                $res = $this->applyEnrichmentToStudent($student, $payload, $schoolId, false);
                if ($res['guardian_linked']) {
                    $guardiansLinked++;
                }
                $updatedStudents++;
            }

            AuditLog::create([
                'school_id' => $schoolId,
                'user_id' => $user?->id,
                'action' => 'hardcopy_enrichment_csv_import',
                'module' => 'students',
                'model_type' => Student::class,
                'model_id' => null,
                'description' => "Class Register CSV Enrichment ({$year}): updated {$updatedStudents} reconciled student(s), linked/updated {$guardiansLinked} guardian(s), queued " . count($pendingReviewRows) . ' row(s) for manual review.',
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
            ]);
        });

        fclose($handle);

        $queueKey = $this->enrichmentQueueKey($schoolId, $year);
        if (! empty($pendingReviewRows)) {
            session()->put($queueKey, $pendingReviewRows);
        } else {
            session()->forget($queueKey);
        }

        return back()->with(
            'status',
            "CSV Import Complete: Updated {$updatedStudents} already-reconciled student(s) and linked/updated {$guardiansLinked} guardian(s)."
                . (count($pendingReviewRows) ? ' (' . count($pendingReviewRows) . ' row(s) queued safely below for 1-by-1 verification & approval.)' : '')
        );
    }

    /**
     * Accept and apply a single safely-skipped CSV enrichment row to a chosen already-reconciled student.
     */
    public function acceptEnrichmentRow(Request $request): JsonResponse
    {
        $user = Auth::user();
        $school = $this->resolveSchool($user);
        if (! $school) {
            return response()->json(['ok' => false, 'message' => 'Unauthorized.'], 403);
        }

        $validated = $request->validate([
            'academic_year' => ['required', 'string', 'regex:/^20\d{2}$/'],
            'row_id' => ['required', 'string', 'max:80'],
            'student_id' => ['required', 'integer'],
            'update_name_spelling' => ['nullable', 'boolean'],
        ]);

        $schoolId = (int) $school->id;
        $year = $validated['academic_year'];
        $rowId = $validated['row_id'];
        $studentId = (int) $validated['student_id'];
        $updateName = $request->boolean('update_name_spelling');

        $queueKey = $this->enrichmentQueueKey($schoolId, $year);
        $queue = session($queueKey, []);
        $targetIndex = null;
        foreach ($queue as $idx => $item) {
            if (($item['id'] ?? '') === $rowId) {
                $targetIndex = $idx;
                break;
            }
        }

        if ($targetIndex === null) {
            return response()->json(['ok' => false, 'message' => 'This skipped row was already processed or cleared.'], 404);
        }

        // Enforce strict reconciled-only safety guard
        $isReconciled = DB::table('student_register_reconciliations')
            ->where('school_id', $schoolId)
            ->where('academic_year', $year)
            ->where('student_id', $studentId)
            ->where('status', 'reconciled')
            ->exists();

        if (! $isReconciled) {
            return response()->json(['ok' => false, 'message' => 'Selected student is not marked Reconciled ✓ for ' . $year . '.'], 422);
        }

        $student = Student::where('school_id', $schoolId)
            ->where('id', $studentId)
            ->where('status', '!=', 'archived')
            ->first();

        if (! $student) {
            return response()->json(['ok' => false, 'message' => 'Student not found.'], 404);
        }

        $item = $queue[$targetIndex];
        $payload = $item['payload'] ?? [];

        $res = DB::transaction(function () use ($student, $payload, $schoolId, $updateName, $year, $user, $item) {
            $applied = $this->applyEnrichmentToStudent($student, $payload, $schoolId, $updateName);

            AuditLog::create([
                'school_id' => $schoolId,
                'user_id' => $user?->id,
                'action' => 'hardcopy_enrichment_review_accept',
                'module' => 'students',
                'model_type' => Student::class,
                'model_id' => $student->id,
                'description' => "Verified & accepted skipped CSV Row {$item['row_num']} ({$item['csv_name']}) onto reconciled student {$student->first_name} {$student->last_name} ({$year})." . ($updateName ? ' Updated name spelling.' : ''),
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
            ]);

            return $applied;
        });

        array_splice($queue, $targetIndex, 1);
        if (empty($queue)) {
            session()->forget($queueKey);
        } else {
            session()->put($queueKey, array_values($queue));
        }

        $student->refresh();
        $displayName = trim($student->first_name . ' ' . $student->last_name);
        $guardianNote = $res['guardian_linked'] ? ' + Guardian linked' : '';

        return response()->json([
            'ok' => true,
            'message' => "Applied Row {$item['row_num']} to {$displayName}{$guardianNote}.",
            'remaining' => count($queue),
        ]);
    }

    /**
     * Dismiss a single skipped CSV row or clear the entire review queue.
     */
    public function dismissEnrichmentRow(Request $request): JsonResponse
    {
        $user = Auth::user();
        $school = $this->resolveSchool($user);
        if (! $school) {
            return response()->json(['ok' => false, 'message' => 'Unauthorized.'], 403);
        }

        $validated = $request->validate([
            'academic_year' => ['required', 'string', 'regex:/^20\d{2}$/'],
            'row_id' => ['required', 'string', 'max:80'],
        ]);

        $schoolId = (int) $school->id;
        $year = $validated['academic_year'];
        $queueKey = $this->enrichmentQueueKey($schoolId, $year);

        if ($validated['row_id'] === 'all') {
            session()->forget($queueKey);

            return response()->json(['ok' => true, 'remaining' => 0]);
        }

        $queue = session($queueKey, []);
        $queue = array_values(array_filter($queue, fn ($item) => ($item['id'] ?? '') !== $validated['row_id']));

        if (empty($queue)) {
            session()->forget($queueKey);
        } else {
            session()->put($queueKey, $queue);
        }

        return response()->json(['ok' => true, 'remaining' => count($queue)]);
    }

    private function enrichmentQueueKey(int $schoolId, string $academicYear): string
    {
        return "hardcopy_enrichment_skipped_{$schoolId}_{$academicYear}";
    }

    private function applyEnrichmentToStudent(Student $student, array $payload, int $schoolId, bool $updateNameSpelling = false): array
    {
        $studentUpdates = [];

        if ($updateNameSpelling) {
            $fn = trim((string) ($payload['first_name'] ?? ''));
            $ln = trim((string) ($payload['last_name'] ?? ''));
            if ($fn !== '') {
                $studentUpdates['first_name'] = $fn;
            }
            if ($ln !== '') {
                $studentUpdates['last_name'] = $ln;
            }
        }

        $rawGender = strtolower(trim((string) ($payload['gender'] ?? '')));
        if (in_array($rawGender, ['male', 'm'], true)) {
            $studentUpdates['gender'] = 'male';
        } elseif (in_array($rawGender, ['female', 'f'], true)) {
            $studentUpdates['gender'] = 'female';
        }

        $parsedDob = $this->parseFlexibleDate($payload['dob'] ?? '');
        if ($parsedDob !== null) {
            $studentUpdates['date_of_birth'] = $parsedDob;
        }

        $otherNames = trim((string) ($payload['other_names'] ?? ''));
        if ($otherNames !== '' && empty($student->other_names)) {
            $studentUpdates['other_names'] = $otherNames;
        }

        $birthEntry = strtoupper(trim((string) ($payload['birth_entry_number'] ?? '')));
        if ($birthEntry !== '') {
            $studentUpdates['birth_entry_number'] = mb_substr($birthEntry, 0, 60);
        }

        if (! empty($studentUpdates)) {
            $student->update($studentUpdates);
        }

        $guardianLinked = false;
        $guardianName = trim((string) ($payload['guardian_name'] ?? ''));
        $guardianPhone = trim((string) ($payload['guardian_phone'] ?? ''));
        $guardianWhatsapp = trim((string) ($payload['guardian_whatsapp'] ?? ''));
        $guardianEmail = trim((string) ($payload['guardian_email'] ?? ''));
        $relationship = trim((string) ($payload['relationship'] ?? '')) ?: 'Guardian';
        $primaryPhone = $guardianPhone !== '' ? $guardianPhone : $guardianWhatsapp;

        if ($guardianName !== '' || $primaryPhone !== '') {
            $canonicalPhone = \App\Services\Auth\PhoneNormalizer::canonical($primaryPhone);
            $guardian = null;

            if (strlen($canonicalPhone) >= 9) {
                $last9 = substr($canonicalPhone, -9);
                $guardian = \App\Models\Guardian::where('school_id', $schoolId)
                    ->whereNotNull('phone')
                    ->where('phone', '!=', '')
                    ->whereRaw("REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(phone, ' ', ''), '-', ''), '+', ''), '(', ''), ')', '') LIKE ?", ['%' . $last9])
                    ->get()
                    ->first(fn ($g) => \App\Services\Auth\PhoneNormalizer::matches($g->phone, $canonicalPhone));
            }

            $parts = preg_split('/\s+/', $guardianName, 2, PREG_SPLIT_NO_EMPTY) ?: [];
            $gFirst = $parts[0] ?? 'Parent';
            $gLast = $parts[1] ?? $student->last_name;

            if ($guardian) {
                $gUpdates = [];
                if (empty($guardian->email) && $guardianEmail !== '' && filter_var($guardianEmail, FILTER_VALIDATE_EMAIL)) {
                    $gUpdates['email'] = $guardianEmail;
                }
                if (! empty($gUpdates)) {
                    $guardian->update($gUpdates);
                }
            } else {
                $guardian = \App\Models\Guardian::create([
                    'school_id' => $schoolId,
                    'first_name' => $gFirst,
                    'last_name' => $gLast,
                    'phone' => $primaryPhone !== '' ? $primaryPhone : null,
                    'email' => ($guardianEmail !== '' && filter_var($guardianEmail, FILTER_VALIDATE_EMAIL)) ? $guardianEmail : null,
                ]);
            }

            $hasPrimary = DB::table('guardian_student')
                ->where('student_id', $student->id)
                ->where('is_primary', true)
                ->exists();

            $student->guardians()->syncWithoutDetaching([
                $guardian->id => [
                    'relationship' => ucfirst(strtolower($relationship)),
                    'is_primary' => ! $hasPrimary,
                ],
            ]);

            $guardianLinked = true;
        }

        return [
            'student_updated' => ! empty($studentUpdates),
            'guardian_linked' => $guardianLinked,
        ];
    }

    private function parseFlexibleDate(?string $raw): ?string
    {
        $val = trim((string) $raw);
        if ($val === '') {
            return null;
        }

        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'Y/m/d', 'd.m.Y'] as $fmt) {
            try {
                $dt = \Carbon\Carbon::createFromFormat($fmt, $val);
                if ($dt && $dt->year >= 1995 && $dt->year <= (int) date('Y')) {
                    return $dt->format('Y-m-d');
                }
            } catch (\Throwable $e) {
                // try next format
            }
        }

        return null;
    }
}
