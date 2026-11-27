<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Enrollment;
use App\Models\FeeStructure;
use App\Models\Guardian;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\LedgerEntry;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Imports\EnrollmentsImport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;

class EnrollmentController extends Controller
{
    public function index(Request $request)
    {
        $user = Auth::user();
        $school = $user?->school;

        if (! $school) {
            abort(400, 'No school context available for this user.');
        }

        $query = Enrollment::with(['student.guardians', 'student.currentEnrollment.class', 'invoices', 'class'])
            ->where('school_id', $school->id)
            ->whereHas('student', fn ($studentQuery) => $studentQuery
                ->where('school_id', $school->id)
                ->where('status', '!=', 'archived'));

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $query->whereHas('student', function ($sq) use ($search, $school) {
                $sq->where('school_id', $school->id);
                $terms = preg_split('/\s+/', $search, -1, PREG_SPLIT_NO_EMPTY) ?: [];

                foreach ($terms as $term) {
                    $sq->where(function ($termQuery) use ($term) {
                        $termQuery->where('first_name', 'like', "%{$term}%")
                            ->orWhere('other_names', 'like', "%{$term}%")
                            ->orWhere('last_name', 'like', "%{$term}%")
                            ->orWhere('email', 'like', "%{$term}%")
                            ->orWhere('admission_number', 'like', "%{$term}%")
                            ->orWhere('registration_number', 'like', "%{$term}%");
                        if (ctype_digit($term)) {
                            $termQuery->orWhere('id', (int) $term);
                        }
                    });
                }
            });
        }

        if ($request->filled('grade')) {
            $classMapping = app(\App\Services\StudentClassMappingService::class);
            $grade = $classMapping->canonicalGrade($school->id, $request->input('grade'), $request->input('grade'), (string) now()->year)
                ?? $request->input('grade');
            $gradeAliases = $classMapping->gradeAliases($grade);
            $classAliases = $classMapping->gradeAliasesForSchool($school->id, $grade);
            $query->where(function ($q) use ($gradeAliases, $classAliases, $school) {
                $q->whereHas('class', fn ($cq) => $cq->where('school_id', $school->id)->whereIn('grade', $gradeAliases))
                    ->orWhere(function ($legacy) use ($school, $gradeAliases, $classAliases) {
                        $legacy->whereDoesntHave('class')
                            ->where(function ($placement) use ($school, $gradeAliases, $classAliases) {
                                $placement->whereIn('grade', $gradeAliases)
                                    ->orWhereIn('class_name', $classAliases)
                                    ->orWhereHas('student', function ($sq) use ($school, $gradeAliases, $classAliases) {
                                        $sq->where('school_id', $school->id)
                                            ->where(function ($studentQuery) use ($gradeAliases, $classAliases) {
                                                $studentQuery->whereIn('grade', $gradeAliases)
                                                    ->orWhereIn('class_name', $classAliases);
                                            });
                                    });
                            });
                    });
            });
        }

        if ($request->filled('academic_year')) {
            $query->where('academic_year', $request->input('academic_year'));
        }

        if ($request->filled('term')) {
            $query->where('term', $request->input('term'));
        }

        if ($request->filled('stream') || $request->filled('class_name')) {
            $stream = $request->input('stream') ?: $request->input('class_name');
            $query->where(function ($q) use ($stream, $school) {
                $q->whereHas('class', fn ($cq) => $cq->where('school_id', $school->id)->where('name', $stream))
                    ->orWhere(function ($legacy) use ($stream, $school) {
                        $legacy->whereDoesntHave('class')
                            ->where(function ($placement) use ($stream, $school) {
                                $placement->where('class_name', $stream)
                                    ->orWhereHas('student', fn ($sq) => $sq->where('school_id', $school->id)->where('class_name', $stream));
                            });
                    });
            });
        }

        if ($request->filled('gender')) {
            $query->whereHas('student', fn ($sq) => $sq->where('school_id', $school->id)->where('gender', $request->gender));
        }

        if ($request->filled('status')) {
            if ($request->status !== 'all') {
                $query->where('status', $request->status);
            }
        }

        if ($request->filled('student_type')) {
            $query->where('student_type', $request->student_type);
        }

        if ($request->input('residency') === 'boarding') {
            $query->where(function ($q) use ($school) {
                $q->where('is_boarding', true)
                    ->orWhere('student_type', 'boarding')
                    ->orWhereHas('student', fn ($sq) => $sq->where('school_id', $school->id)->where('is_boarding', true));
            });
        } elseif ($request->input('residency') === 'day') {
            $query->where(function ($q) use ($school) {
                $q->where(function ($enrollmentQuery) {
                    $enrollmentQuery->where('is_boarding', false)->orWhereNull('is_boarding');
                })->where(function ($typeQuery) {
                    $typeQuery->where('student_type', '!=', 'boarding')->orWhereNull('student_type');
                })->whereHas('student', function ($studentQuery) use ($school) {
                    $studentQuery->where('school_id', $school->id)
                        ->where(function ($boardingQuery) {
                            $boardingQuery->where('is_boarding', false)->orWhereNull('is_boarding');
                        });
                });
            });
        }

        // Keep filter choices scoped to this school's enrolments and classes.
        $gradeOptions = Enrollment::where('school_id', $school->id)
            ->whereNotNull('grade')->where('grade', '!=', '')
            ->distinct()->orderBy('grade')->pluck('grade')
            ->merge(SchoolClass::where('school_id', $school->id)
                ->whereNotNull('grade')->where('grade', '!=', '')
                ->distinct()->orderBy('grade')->pluck('grade'))
            ->unique()->sort()->values();

        $classOptions = Enrollment::where('school_id', $school->id)
            ->whereNotNull('class_name')->where('class_name', '!=', '')
            ->distinct()->orderBy('class_name')->pluck('class_name')
            ->merge(SchoolClass::where('school_id', $school->id)
                ->whereNotNull('name')->where('name', '!=', '')
                ->distinct()->orderBy('name')->pluck('name'))
            ->unique()->sort()->values();

        $academicYearOptions = Enrollment::where('school_id', $school->id)
            ->whereNotNull('academic_year')->where('academic_year', '!=', '')
            ->distinct()->orderByDesc('academic_year')->pluck('academic_year');
        $termOptions = Enrollment::where('school_id', $school->id)
            ->whereNotNull('term')->where('term', '!=', '')
            ->distinct()->orderBy('term')->pluck('term');
        $statusOptions = Enrollment::where('school_id', $school->id)
            ->whereNotNull('status')->where('status', '!=', '')
            ->distinct()->orderBy('status')->pluck('status');

        $enrollments = $query->orderByDesc('enrollment_date')
            ->paginate(15)
            ->appends($request->query());

        $pageStudentIds = $enrollments->getCollection()->pluck('student_id')->filter()->unique()->values();
        $pageAcademicYears = $enrollments->getCollection()->pluck('academic_year')->filter()->unique()->values();
        $duplicateEnrollmentKeys = collect();

        if ($pageStudentIds->isNotEmpty() && $pageAcademicYears->isNotEmpty()) {
            $duplicateEnrollmentKeys = Enrollment::where('school_id', $school->id)
                ->whereIn('student_id', $pageStudentIds)
                ->whereIn('academic_year', $pageAcademicYears)
                ->get(['student_id', 'academic_year', 'term'])
                ->groupBy(fn (Enrollment $row) => $this->enrollmentDuplicateKey($row->student_id, $row->academic_year, $row->term))
                ->filter(fn ($rows) => $rows->count() > 1)
                ->keys()
                ->flip();
        }

        $enrollments->getCollection()->each(function (Enrollment $enrollment) use ($duplicateEnrollmentKeys) {
            $key = $this->enrollmentDuplicateKey($enrollment->student_id, $enrollment->academic_year, $enrollment->term);
            $enrollment->setAttribute('possible_duplicate', $duplicateEnrollmentKeys->has($key));
        });

        return view('admin.enrollments.index', [
            'school' => $school,
            'enrollments' => $enrollments,
            'gradeOptions' => $gradeOptions,
            'classOptions' => $classOptions,
            'academicYearOptions' => $academicYearOptions,
            'termOptions' => $termOptions,
            'statusOptions' => $statusOptions,
        ]);
    }

    private function enrollmentDuplicateKey(int|string $studentId, ?string $academicYear, ?string $term): string
    {
        $termLabels = $this->equivalentTermLabels((string) $term);
        $normalizedTerm = preg_replace('/[^a-z0-9]/', '', mb_strtolower(trim((string) ($termLabels[0] ?? $term))));

        return implode('|', [$studentId, trim((string) $academicYear), $normalizedTerm]);
    }

    private function equivalentTermLabels(string $term): array
    {
        $normalized = preg_replace('/[^a-z0-9]/', '', mb_strtolower(trim($term)));

        return match ($normalized) {
            '1', 'term1', 'firstterm' => ['1', 'Term 1', 'Term1', 'First Term'],
            '2', 'term2', 'secondterm' => ['2', 'Term 2', 'Term2', 'Second Term'],
            '3', 'term3', 'thirdterm' => ['3', 'Term 3', 'Term3', 'Third Term'],
            default => [$term],
        };
    }

    public function show(Enrollment $enrollment)
    {
        $user = Auth::user();
        $school = $user?->school;

        if (! $school || $enrollment->school_id !== $school->id) {
            abort(403);
        }

        $enrollment->load(['student.guardians', 'invoices.items', 'invoices.allocations']);

        $isPossibleDuplicate = Enrollment::where('school_id', $school->id)
            ->where('student_id', $enrollment->student_id)
            ->where('academic_year', $enrollment->academic_year)
            ->whereIn('term', $this->equivalentTermLabels((string) $enrollment->term))
            ->where('id', '!=', $enrollment->id)
            ->exists();

        return view('admin.enrollments.show', [
            'school' => $school,
            'enrollment' => $enrollment,
            'isPossibleDuplicate' => $isPossibleDuplicate,
        ]);
    }

    public function edit(Enrollment $enrollment)
    {
        $user = Auth::user();
        $school = $user?->school;

        if (! $school || $enrollment->school_id !== $school->id) {
            abort(403);
        }

        $terms = ['Term 1', 'Term 2', 'Term 3'];
        $classes = SchoolClass::where('school_id', $school->id)
            ->where(function ($query) use ($enrollment) {
                $query->where('academic_year', $enrollment->academic_year)->orWhereNull('academic_year');
            })
            ->orderBy('grade')->orderBy('name')->get();

        return view('admin.enrollments.edit', [
            'school' => $school,
            'enrollment' => $enrollment,
            'terms' => $terms,
            'classes' => $classes,
        ]);
    }

    public function update(Request $request, Enrollment $enrollment)
    {
        $user = Auth::user();
        $school = $user?->school;

        if (! $school || $enrollment->school_id !== $school->id) {
            abort(403);
        }

        $validated = $request->validate([
            'academic_year' => ['required', 'string', 'max:20'],
            'term' => ['required', 'string', 'max:20'],
            'grade' => ['required', 'string', 'max:50'],
            'class_name' => ['nullable', 'string', 'max:50'],
            'is_boarding' => ['nullable', 'boolean'],
            'has_transport' => ['nullable', 'boolean'],
            'enrollment_date' => ['required', 'date'],
            'status' => ['required', 'string', 'max:20'],
        ]);

        $duplicateTermExists = $validated['status'] === 'active'
            && Enrollment::where('school_id', $school->id)
                ->where('student_id', $enrollment->student_id)
                ->where('academic_year', $validated['academic_year'])
                ->whereIn('term', $this->equivalentTermLabels($validated['term']))
                ->where('id', '!=', $enrollment->id)
                ->exists();

        if ($duplicateTermExists) {
            return back()->withInput()->withErrors([
                'term' => 'This student already has an enrollment for that academic year and term. Review the existing enrollment before changing this record.',
            ]);
        }

        $classMapping = app(\App\Services\StudentClassMappingService::class);
        $resolvedClass = $classMapping->resolveClass(
            $school->id,
            $validated['class_name'] ?? null,
            $validated['grade'] ?? null,
            $validated['academic_year'],
        );
        if (filled($validated['class_name'] ?? null) && ! $resolvedClass) {
            return back()->withInput()->withErrors([
                'class_name' => 'This class could not be matched unambiguously to a class in the school register. Check the grade and class combination.',
            ]);
        }
        if ($resolvedClass) {
            $validated['grade'] = $resolvedClass->grade;
            $validated['class_name'] = $resolvedClass->name;
        }

        $classification = app(\App\Services\StudentCategoryService::class)->fromRequest($request, $enrollment->student);
        $enrollment->update([
            'class_id' => $resolvedClass?->id ?? $enrollment->class_id,
            'academic_year' => $validated['academic_year'],
            'term' => $validated['term'],
            'grade' => $validated['grade'],
            'class_name' => $validated['class_name'] ?? null,
            'is_boarding' => $classification['is_boarding'],
            'student_type' => $classification['is_boarding'] ? 'boarding' : 'day',
            'has_transport' => $request->boolean('has_transport'),
            'enrollment_date' => $validated['enrollment_date'],
            'status' => $validated['status'],
        ]);

        $student = $enrollment->student;
        $currentEnrollment = $student?->currentEnrollment;

        if ($student && $currentEnrollment) {
            if ($currentEnrollment->is($enrollment)) {
                $student->update(array_merge($classification, [
                    'grade' => $validated['grade'],
                    'class_name' => $validated['class_name'] ?? null,
                    'has_transport' => $request->boolean('has_transport'),
                ]));
            } else {
                // Editing an older or duplicate enrollment must not roll the
                // student's current master profile back to historical values.
                $student->update([
                    'grade' => $currentEnrollment->grade,
                    'class_name' => $currentEnrollment->class_name,
                    'is_boarding' => $currentEnrollment->isBoarder(),
                    'has_transport' => (bool) $currentEnrollment->has_transport,
                ]);
            }
        }

        return redirect()
            ->route('admin.enrollments.show', $enrollment)
            ->with('status', 'Enrollment updated successfully.');
    }

    public function destroy(Request $request, Enrollment $enrollment)
    {
        $user = Auth::user();
        $school = $user?->school;

        if (! $school || $enrollment->school_id !== $school->id) {
            abort(403);
        }

        try {
            $studentName = DB::transaction(function () use ($enrollment, $school, $user, $request) {
                $target = Enrollment::where('school_id', $school->id)
                    ->whereKey($enrollment->id)
                    ->lockForUpdate()
                    ->first();

                if (! $target) {
                    throw ValidationException::withMessages([
                        'enrollment' => 'This enrollment has already been removed.',
                    ]);
                }

                $termLabels = $this->equivalentTermLabels((string) $target->term);
                $siblings = Enrollment::where('school_id', $school->id)
                    ->where('student_id', $target->student_id)
                    ->where('academic_year', $target->academic_year)
                    ->whereIn('term', $termLabels)
                    ->lockForUpdate()
                    ->orderByDesc('id')
                    ->get();

                $otherSiblings = $siblings->where('id', '!=', $target->id)->values();

                if ($otherSiblings->isEmpty()) {
                    throw ValidationException::withMessages([
                        'enrollment' => 'Only duplicate enrollments can be deleted. This is the only enrollment for this student in that academic year and term.',
                    ]);
                }

                if ($target->invoices()->exists()) {
                    throw ValidationException::withMessages([
                        'enrollment' => 'This duplicate enrollment has linked invoices and cannot be deleted. Delete the duplicate enrollment that has no linked invoice instead.',
                    ]);
                }

                $remainingForPeriod = $otherSiblings->firstWhere('status', 'active') ?? $otherSiblings->first();

                if (Schema::hasTable('admission_applications')) {
                    DB::table('admission_applications')
                        ->where('school_id', $school->id)
                        ->where('enrollment_id', $target->id)
                        ->update(['enrollment_id' => $remainingForPeriod->id]);
                }

                $deletedSnapshot = $target->only([
                    'id',
                    'student_id',
                    'class_id',
                    'academic_year',
                    'term',
                    'grade',
                    'class_name',
                    'is_boarding',
                    'student_type',
                    'has_transport',
                    'status',
                ]);

                $studentId = $target->student_id;
                $target->delete();

                $student = Student::where('school_id', $school->id)
                    ->whereKey($studentId)
                    ->lockForUpdate()
                    ->first();

                if ($student) {
                    $remainingEnrollment = Enrollment::with('class')
                        ->where('school_id', $school->id)
                        ->where('student_id', $student->id)
                        ->where('status', 'active')
                        ->orderByDesc('id')
                        ->first()
                        ?? Enrollment::with('class')
                            ->where('school_id', $school->id)
                            ->where('student_id', $student->id)
                            ->orderByDesc('id')
                            ->first();

                    if ($remainingEnrollment) {
                        $updates = [
                            'grade' => $remainingEnrollment->class?->grade ?? $remainingEnrollment->grade,
                            'class_name' => $remainingEnrollment->class?->name ?? $remainingEnrollment->class_name,
                            'is_boarding' => $remainingEnrollment->isBoarder(),
                            'has_transport' => (bool) $remainingEnrollment->has_transport,
                        ];

                        if ($remainingEnrollment->status === 'active' && $student->status !== 'archived') {
                            $updates['status'] = 'active';
                        }

                        $student->update($updates);
                    }
                }

                AuditLog::create([
                    'school_id' => $school->id,
                    'user_id' => $user->id,
                    'action' => 'duplicate_enrollment_deleted',
                    'model_type' => Enrollment::class,
                    'model_id' => $deletedSnapshot['id'],
                    'module' => 'academic',
                    'old_values' => $deletedSnapshot,
                    'new_values' => [
                        'kept_enrollment_id' => $remainingForPeriod->id,
                        'student_id' => $studentId,
                    ],
                    'description' => 'Deleted duplicate enrollment and synchronized student profile in Student Management.',
                    'ip_address' => $request->ip(),
                    'user_agent' => substr((string) $request->userAgent(), 0, 255),
                ]);

                return $student ? trim($student->first_name . ' ' . $student->last_name) : 'Student';
            });
        } catch (ValidationException $e) {
            return redirect()
                ->route('admin.enrollments.index', $request->only(['search', 'academic_year', 'term', 'grade', 'class_name', 'stream', 'residency', 'gender', 'status', 'page']))
                ->with('error', collect($e->errors())->flatten()->first() ?? 'Could not delete duplicate enrollment.');
        }

        return redirect()
            ->route('admin.enrollments.index', $request->only(['search', 'academic_year', 'term', 'grade', 'class_name', 'stream', 'residency', 'gender', 'status', 'page']))
            ->with('status', "Duplicate enrollment removed for {$studentName}. Their remaining enrollment has been synced to Student Management.");
    }

    public function print(Enrollment $enrollment)
    {
        $user = Auth::user();
        $school = $user?->school;

        if (! $school || $enrollment->school_id !== $school->id) {
            abort(403);
        }

        $enrollment->load(['student.guardians', 'invoices.items', 'invoices.allocations']);

        return view('admin.enrollments.print', [
            'school' => $school,
            'enrollment' => $enrollment,
        ]);
    }

    public function create()
    {
        $user = Auth::user();
        $school = $user?->school;

        if (! $school) {
            abort(400, 'No school context available for this user.');
        }

        $currentYear = now()->format('Y');
        $defaultAcademicYear = $currentYear;
        $terms = ['Term 1', 'Term 2', 'Term 3'];
        $classes = SchoolClass::where('school_id', $school->id)
            ->where(function ($query) use ($currentYear) {
                $query->where('academic_year', $currentYear)->orWhereNull('academic_year');
            })
            ->orderBy('grade')->orderBy('name')->get();

        return view('admin.enrollments.create', [
            'school' => $school,
            'defaultAcademicYear' => $defaultAcademicYear,
            'terms' => $terms,
            'classes' => $classes,
        ]);
    }

    public function store(Request $request)
    {
        $user = Auth::user();
        $school = $user?->school;

        if (! $school) {
            abort(400, 'No school context available for this user.');
        }

        $validated = $request->validate([
            'guardian_first_name' => ['required', 'string', 'max:255'],
            'guardian_last_name' => ['required', 'string', 'max:255'],
            'guardian_email' => ['nullable', 'email', 'max:255'],
            'guardian_phone' => ['nullable', 'string', 'max:50'],
            'guardian_address' => ['nullable', 'string', 'max:255'],
            'guardian_city' => ['nullable', 'string', 'max:100'],
            'guardian_country' => ['nullable', 'string', 'max:100'],
            'relationship' => ['nullable', 'string', 'max:50'],

            'student_first_name' => ['required', 'string', 'max:255'],
            'student_last_name' => ['required', 'string', 'max:255'],
            'student_gender' => ['nullable', 'string', 'max:20'],
            'student_date_of_birth' => ['nullable', 'date'],
            'grade' => ['required', 'string', 'max:50'],
            'class_name' => ['nullable', 'string', 'max:50'],
            'is_boarding' => ['nullable', 'boolean'],
            'has_transport' => ['nullable', 'boolean'],

            'academic_year' => ['required', 'string', 'max:20'],
            'term' => ['required', 'string', 'max:20'],
            'enrollment_date' => ['required', 'date'],
        ]);

        $classMapping = app(\App\Services\StudentClassMappingService::class);
        $resolvedClass = $classMapping->resolveClass(
            $school->id,
            $validated['class_name'] ?? null,
            $validated['grade'] ?? null,
            $validated['academic_year'],
        );
        if (filled($validated['class_name'] ?? null) && ! $resolvedClass) {
            return back()->withInput()->withErrors([
                'class_name' => 'This class could not be matched unambiguously to a class in the school register. Check the grade and class combination.',
            ]);
        }
        if ($resolvedClass) {
            $validated['grade'] = $resolvedClass->grade;
            $validated['class_name'] = $resolvedClass->name;
        }

        $classification = app(\App\Services\StudentCategoryService::class)->fromRequest($request);
        $isBoarding = $classification['is_boarding'];
        $hasTransport = $request->boolean('has_transport');

        $enrollment = DB::transaction(function () use ($validated, $school, $isBoarding, $hasTransport, $classification, $resolvedClass, $classMapping) {
            $guardianQuery = Guardian::where('school_id', $school->id);

            if (! empty($validated['guardian_email'])) {
                $guardianQuery->where('email', $validated['guardian_email']);
            }

            $guardian = $guardianQuery->first();

            if (! $guardian) {
                $guardian = Guardian::create([
                    'school_id' => $school->id,
                    'first_name' => $validated['guardian_first_name'],
                    'last_name' => $validated['guardian_last_name'],
                    'email' => $validated['guardian_email'] ?? null,
                    'phone' => $validated['guardian_phone'] ?? null,
                    'address' => $validated['guardian_address'] ?? null,
                    'city' => $validated['guardian_city'] ?? null,
                    'country' => $validated['guardian_country'] ?? null,
                ]);
            } else {
                $guardian->fill([
                    'first_name' => $validated['guardian_first_name'],
                    'last_name' => $validated['guardian_last_name'],
                    'phone' => $validated['guardian_phone'] ?? $guardian->phone,
                    'address' => $validated['guardian_address'] ?? $guardian->address,
                    'city' => $validated['guardian_city'] ?? $guardian->city,
                    'country' => $validated['guardian_country'] ?? $guardian->country,
                ]);
                $guardian->save();
            }

            $student = Student::create([
                'school_id' => $school->id,
                'first_name' => $validated['student_first_name'],
                'funding_status' => $classification['funding_status'] ?? 'regular',
                'last_name' => $validated['student_last_name'],
                'gender' => $validated['student_gender'] ?? null,
                'date_of_birth' => $validated['student_date_of_birth'] ?? null,
                'grade' => $validated['grade'],
                'class_name' => $validated['class_name'] ?? null,
                'is_boarding' => $isBoarding,
                'has_transport' => $hasTransport,
                'status' => 'active',
            ]);

            $guardian->students()->syncWithoutDetaching([
                $student->id => [
                    'relationship' => $validated['relationship'] ?? null,
                    'is_primary' => true,
                ],
            ]);

            $enrollment = Enrollment::create([
                'school_id' => $school->id,
                'student_id' => $student->id,
                'class_id' => $resolvedClass?->id,
                'academic_year' => $validated['academic_year'],
                'term' => $validated['term'],
                'grade' => $validated['grade'],
                'class_name' => $validated['class_name'] ?? null,
                'is_boarding' => $isBoarding,
                'student_type' => $isBoarding ? 'boarding' : 'day',
                'has_transport' => $hasTransport,
                'enrollment_date' => $validated['enrollment_date'],
                'status' => 'active',
            ]);

            $feeGradeAliases = $classMapping->gradeAliasesForSchool($school->id, $validated['grade']);
            $feeStructures = FeeStructure::where('school_id', $school->id)
                ->where('academic_year', $validated['academic_year'])
                ->where('term', $validated['term'])
            ->where(function ($q) use ($feeGradeAliases) {
                $q->whereNull('grade')->orWhereIn('grade', $feeGradeAliases);
            })
                ->get();

            $selectedFees = app(\App\Services\Finance\InvoiceFeeSelectionService::class)->select(
                $feeStructures,
                $validated['grade'],
                $isBoarding,
                $hasTransport,
                false,
                studentClassName: $resolvedClass?->name ?? $validated['class_name'] ?? null,
            );

            $invoiceTotal = 0;

            $invoiceNumber = 'INV-' . $school->code . '-' . now()->format('YmdHis');

            $invoice = Invoice::create([
                'school_id' => $school->id,
                'student_id' => $student->id,
                'guardian_id' => $guardian->id,
                'enrollment_id' => $enrollment->id,
                'number' => $invoiceNumber,
                'type' => 'fees',
                'academic_year' => $validated['academic_year'],
                'term' => $validated['term'],
                'issued_at' => now()->toDateString(),
                'due_date' => now()->addDays(14)->toDateString(),
                'status' => 'unpaid',
                'total_amount' => 0,
                'balance' => 0,
            ]);

            foreach ($selectedFees as $fee) {
                $quantity = 1;
                $lineTotal = $fee->amount * $quantity;
                $invoiceTotal += $lineTotal;

                InvoiceItem::create([
                    'school_id' => $school->id,
                    'invoice_id' => $invoice->id,
                    'fee_structure_id' => $fee->id,
                    'vote_code' => $fee->vote_code,
                    'description' => $fee->label,
                    'category' => $fee->category,
                    'quantity' => $quantity,
                    'unit_amount' => $fee->amount,
                    'line_total' => $lineTotal,
                    'project_id' => $fee->project_id,
                    'cost_center_id' => $fee->cost_center_id,
                ]);
            }

            if ($invoiceTotal > 0) {
                $invoice->update([
                    'total_amount' => $invoiceTotal,
                    'balance' => $invoiceTotal,
                ]);
                app(\App\Services\AccountingService::class)->postInvoice($invoice);
                app(\App\Services\Finance\ScholarshipService::class)->applyEligible($invoice);

                $entryDate = now()->toDateString();

                LedgerEntry::create([
                    'school_id' => $school->id,
                    'student_id' => $student->id,
                    'invoice_id' => $invoice->id,
                    'entry_date' => $entryDate,
                    'account_code' => 'FEES_RECEIVABLE',
                    'type' => 'debit',
                    'amount' => $invoiceTotal,
                    'description' => 'Fees receivable for invoice ' . $invoice->number,
                ]);

                LedgerEntry::create([
                    'school_id' => $school->id,
                    'student_id' => $student->id,
                    'invoice_id' => $invoice->id,
                    'entry_date' => $entryDate,
                    'account_code' => 'FEES_REVENUE',
                    'type' => 'credit',
                    'amount' => $invoiceTotal,
                    'description' => 'Fees revenue for invoice ' . $invoice->number,
                ]);
            }

            return $enrollment;
        });

        return redirect()
            ->route('admin.enrollments.index')
            ->with('status', 'Student enrolled and invoice generated successfully.');
    }

    /**
     * Show the bulk enrollment form.
     *
     * @return \Illuminate\View\View
     */
    public function bulkCreate()
    {
        $user = Auth::user();
        $school = $user?->school;

        if (! $school) {
            abort(400, 'No school context available for this user.');
        }

        return view('admin.enrollments.bulk-create', [
            'school' => $school,
        ]);
    }

    /**
     * Process the bulk enrollment file upload.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\RedirectResponse
     */
    public function bulkStore(Request $request)
    {
        $user = Auth::user();
        $school = $user?->school;

        if (! $school) {
            abort(400, 'No school context available for this user.');
        }

        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls,csv|max:10240', // 10MB max
        ]);

        try {
            $file = $request->file('file');
            $schoolId = $school->id;
            $import = new EnrollmentsImport($schoolId);

            DB::transaction(function () use ($file, $import) {
                Excel::import($import, $file);
            });

            return redirect()
                ->route('admin.enrollments.index')
                ->with('import_summary', $import->summary());
        } catch (\Maatwebsite\Excel\Validators\ValidationException $e) {
            $failures = $e->failures();
            
            return redirect()
                ->back()
                ->withErrors($e->errors())
                ->with('import_errors', $failures)
                ->withInput();
        } catch (\Exception $e) {
            return redirect()
                ->back()
                ->with('error', 'Error processing file: ' . $e->getMessage())
                ->withInput();
        }
    }

    /**
     * Download the bulk enrollment template.
     *
     * @return \Symfony\Component\HttpFoundation\BinaryFileResponse
     */
    public function downloadTemplate()
    {
        $user = Auth::user();
        $school = $user?->school;

        if (! $school) {
            abort(400, 'No school context available for this user.');
        }

        $template = tempnam(storage_path('app'), 'bulk-enrollment-template-');

        if ($template === false) {
            abort(500, 'Unable to create enrollment template.');
        }

        try {
            $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();
            $headers = [
                'student_name', 'email', 'phone', 'address', 'date_of_birth', 'gender',
                'class_name', 'academic_year', 'term', 'grade', 'is_boarding', 'has_transport', 'status',
                'student_category', 'residency', 'funding_status', 'scholarship_reference', 'scholarship_name',
                'scholarship_sponsor', 'scholarship_coverage_type', 'scholarship_coverage_basis',
                'scholarship_coverage_value', 'scholarship_covered_votes', 'scholarship_starts_on',
                'scholarship_ends_on', 'scholarship_accounting_treatment', 'scholarship_supporting_reference',
                'scholarship_academic_year','scholarship_funding_source','scholarship_sponsor_code','scholarship_recognition_evidence'
            ];

            $sheet->fromArray([$headers]);
            $examples = [
                'John Doe', 'john@example.com', '1234567890', '123 Main St', '2010-05-15', 'male',
                'Form 1 A', '2026', 'Term 1', 'Form 1', 'no', 'yes', 'active',
                'day', 'day', 'regular'
            ];
            $sheet->fromArray([$examples], null, 'A2');

            foreach (range(1, count($headers)) as $column) {
                $col = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($column);
                $sheet->getColumnDimension($col)->setAutoSize(true);
            }

            (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet))->save($template);

            return response()
                ->download($template, 'bulk-enrollment-template.xlsx')
                ->deleteFileAfterSend(true);
        } catch (\Throwable $e) {
            @unlink($template);
            throw $e;
        }
    }
}
