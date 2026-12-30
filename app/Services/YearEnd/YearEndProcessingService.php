<?php

namespace App\Services\YearEnd;

use App\Models\BedAssignment;
use App\Models\BorrowRecord;
use App\Models\CreditNote;
use App\Models\Enrollment;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentAsset;
use App\Models\StudentClearance;
use App\Models\User;
use App\Models\YearEndProcess;
use App\Services\StudentClassMappingService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class YearEndProcessingService
{
    /**
     * Standard grade progression order.
     */
    public const GRADE_ORDER = [
        'Grade 1' => 'Grade 2',
        'Grade 2' => 'Grade 3',
        'Grade 3' => 'Grade 4',
        'Grade 4' => 'Grade 5',
        'Grade 5' => 'Grade 6',
        'Grade 6' => 'Grade 7',
        'Grade 7' => 'Graduated', // Primary exit
        'Form 1'  => 'Form 2',
        'Form 2'  => 'Form 3',
        'Form 3'  => 'Form 4',
        'Form 4'  => 'Graduated', // O-Level exit
        'Form 5'  => 'Form 6',
        'Form 6'  => 'Graduated', // A-Level exit
    ];

    /**
     * Grades considered graduating exit streams.
     */
    public const GRADUATING_GRADES = ['Grade 7', 'Form 4', 'Form 6'];

    /**
     * Generate a new Year-End Transition Draft for a school.
     */
    public function generateTransitionDraft(School $school, string $sourceYear, string $targetYear, ?User $creator = null): YearEndProcess
    {
        $classMapping = app(StudentClassMappingService::class);

        // Fetch all active students in the school (excluding Unreconciled Holding Area) with their source-year enrollment & class
        $students = Student::where('school_id', $school->id)
            ->whereIn('status', ['active', 'pending_clearance'])
            ->where(function ($q) {
                $q->whereNull('grade')->orWhere('grade', '!=', 'Holding');
            })
            ->where(function ($q) {
                $q->whereNull('class_name')->orWhere('class_name', '!=', 'Unreconciled Holding');
            })
            ->with(['enrollments' => fn ($q) => $q->where('academic_year', $sourceYear)->with('class:id,school_id,grade,name')->orderByDesc('id')])
            ->orderBy('grade')
            ->orderBy('class_name')
            ->orderBy('last_name')
            ->get();

        $studentIds = $students->pluck('id')->all();
        $boardingMap = $students->mapWithKeys(fn (Student $s) => [$s->id => (bool) $s->is_boarding])->all();

        // Bulk-evaluate clearance across all students in 6 grouped queries (eliminates ~6,000 N+1 queries)
        $clearanceMap = $this->evaluateStudentClearanceBulk($school->id, $studentIds, $boardingMap);

        $draftItems = [];
        $promotionsCount = 0;
        $clearanceCount = 0;
        $retentionsCount = 0;

        foreach ($students as $student) {
            $sourceEnrollment = $student->enrollments->first();
            $rawGrade = $sourceEnrollment?->class?->grade
                ?: $sourceEnrollment?->grade
                ?: $student->getRawOriginal('grade')
                ?: $student->grade;
            $rawClass = $sourceEnrollment?->class?->name
                ?: $sourceEnrollment?->class_name
                ?: $student->class_name
                ?: '';

            $canonicalGrade = $this->resolveCanonicalGrade($classMapping, $school->id, $rawGrade, $rawClass, $sourceYear);
            $currentGrade = $canonicalGrade ?: (trim((string) $rawGrade) ?: 'Form 1');
            $currentClass = trim((string) $rawClass);

            $isGraduating = in_array($currentGrade, self::GRADUATING_GRADES, true);
            $nextGrade = self::GRADE_ORDER[$currentGrade] ?? null;
            $action = 'promote';
            $nextClassName = $currentClass;

            if ($isGraduating || $nextGrade === 'Graduated') {
                $action = 'move_to_clearance';
                $nextGrade = null;
                $nextClassName = null;
                $clearanceCount++;
            } else {
                $action = 'promote';
                $promotionsCount++;

                // Transform class name (e.g., "1A" -> "2A", "Form 1 North" -> "Form 2 North", "Lower 6 Science" -> "Upper 6 Science")
                if ($nextGrade && $currentClass !== '') {
                    $nextClassName = $this->deriveNextClassName($currentGrade, $nextGrade, $currentClass);
                }
            }

            $clearanceEvaluation = $clearanceMap[$student->id] ?? [
                'finance_status' => 'cleared',
                'finance_balance' => 0.0,
                'library_status' => 'cleared',
                'unreturned_books_count' => 0,
                'assets_status' => 'cleared',
                'unreturned_assets_count' => 0,
                'boarding_status' => $student->is_boarding ? 'cleared' : 'not_applicable',
                'is_fully_cleared' => true,
            ];

            $draftItems[] = [
                'student_id' => $student->id,
                'admission_number' => $student->admission_number ?? '—',
                'name' => $student->full_name,
                'gender' => $student->gender,
                'current_grade' => $currentGrade,
                'current_class_name' => $currentClass,
                'proposed_action' => $action, // promote, repeat, move_to_clearance, transfer_out
                'target_grade' => $nextGrade,
                'target_class_name' => $nextClassName,
                'is_boarding' => (bool) $student->is_boarding,
                'clearance_preview' => $clearanceEvaluation,
            ];
        }

        $summary = [
            'total_students' => count($students),
            'promotions_count' => $promotionsCount,
            'clearance_count' => $clearanceCount,
            'retentions_count' => $retentionsCount,
            'transfers_count' => 0,
        ];

        // Check if a draft already exists for this source & target year
        $existingDraft = YearEndProcess::where('school_id', $school->id)
            ->where('source_academic_year', $sourceYear)
            ->where('target_academic_year', $targetYear)
            ->where('status', 'draft')
            ->first();

        if ($existingDraft) {
            $existingDraft->update([
                'summary' => $summary,
                'draft_payload' => $draftItems,
                'created_by' => $creator?->id ?? $existingDraft->created_by,
            ]);
            return $existingDraft;
        }

        return YearEndProcess::create([
            'school_id' => $school->id,
            'source_academic_year' => $sourceYear,
            'target_academic_year' => $targetYear,
            'status' => 'draft',
            'summary' => $summary,
            'draft_payload' => $draftItems,
            'created_by' => $creator?->id,
        ]);
    }

    /**
     * Resolve a student's canonical grade ("Form 1".."Form 6", "Grade 1".."Grade 7")
     * handling Hande High variants like "Lower 6", "Upper 6", "L6", "U6", "6", "4".
     */
    private function resolveCanonicalGrade(
        StudentClassMappingService $classMapping,
        int $schoolId,
        ?string $rawGrade,
        ?string $rawClass,
        string $academicYear
    ): ?string {
        $mapped = $classMapping->canonicalGrade($schoolId, $rawGrade, $rawClass, $academicYear);
        if ($mapped && isset(self::GRADE_ORDER[$mapped])) {
            return $mapped;
        }

        $combined = strtolower(trim(($rawGrade ?? '') . ' ' . ($rawClass ?? '')));
        if (preg_match('/\b(upper\s*6|u6|form\s*6)\b/i', $combined)) {
            return 'Form 6';
        }
        if (preg_match('/\b(lower\s*6|l6|form\s*5)\b/i', $combined)) {
            return 'Form 5';
        }
        if (preg_match('/\bform\s*([1-6])\b/i', $combined, $m)) {
            return 'Form ' . $m[1];
        }
        if (preg_match('/^([1-6])$/', trim((string) $rawGrade), $m)) {
            return 'Form ' . $m[1];
        }
        if (preg_match('/\bgrade\s*([1-7])\b/i', $combined, $m)) {
            return 'Grade ' . $m[1];
        }

        return $mapped;
    }

    /**
     * Derive next logical class name based on grade progression.
     */
    private function deriveNextClassName(string $currentGrade, string $nextGrade, string $currentClass): string
    {
        if ($currentGrade === 'Form 5' && $nextGrade === 'Form 6') {
            if (stripos($currentClass, 'Lower 6') !== false) {
                return str_ireplace('Lower 6', 'Upper 6', $currentClass);
            }
            if (preg_match('/\bL6\b/i', $currentClass)) {
                return (string) preg_replace('/\bL6\b/i', 'U6', $currentClass);
            }
        }

        // Example: If current grade is "Form 1" and next is "Form 2", replace "Form 1" with "Form 2" or "1" with "2"
        $currentNumber = preg_replace('/[^0-9]/', '', $currentGrade);
        $nextNumber = preg_replace('/[^0-9]/', '', $nextGrade);

        if ($currentNumber && $nextNumber) {
            if (stripos($currentClass, $currentGrade) !== false) {
                return str_ireplace($currentGrade, $nextGrade, $currentClass);
            }
            if (str_starts_with($currentClass, $currentNumber)) {
                return $nextNumber . substr($currentClass, strlen($currentNumber));
            }
        }

        return $currentClass;
    }

    /**
     * Bulk-evaluate clearance requirements for a cohort of students in 6 grouped queries.
     *
     * @param  array<int, int>  $studentIds
     * @param  array<int, bool>  $boardingMap
     * @return array<int, array<string, mixed>>
     */
    public function evaluateStudentClearanceBulk(int $schoolId, array $studentIds, array $boardingMap): array
    {
        if (empty($studentIds)) {
            return [];
        }

        $invoicedByStudent = DB::table('invoices')
            ->where('school_id', $schoolId)
            ->whereIn('student_id', $studentIds)
            ->where('status', '!=', 'cancelled')
            ->groupBy('student_id')
            ->selectRaw('student_id, COALESCE(SUM(total_amount), 0) as total')
            ->pluck('total', 'student_id');

        $allocPaidByStudent = DB::table('payment_allocations')
            ->join('invoices', 'payment_allocations.invoice_id', '=', 'invoices.id')
            ->where('invoices.school_id', $schoolId)
            ->whereIn('invoices.student_id', $studentIds)
            ->groupBy('invoices.student_id')
            ->selectRaw('invoices.student_id, COALESCE(SUM(payment_allocations.amount), 0) as total')
            ->pluck('total', 'student_id');

        $directPaidByStudent = DB::table('payments')
            ->where('school_id', $schoolId)
            ->whereIn('student_id', $studentIds)
            ->where('status', 'completed')
            ->groupBy('student_id')
            ->selectRaw('student_id, COALESCE(SUM(amount), 0) as total')
            ->pluck('total', 'student_id');

        $creditsByStudent = DB::table('credit_notes')
            ->where('school_id', $schoolId)
            ->whereIn('student_id', $studentIds)
            ->where('status', 'applied')
            ->groupBy('student_id')
            ->selectRaw('student_id, COALESCE(SUM(CASE WHEN applied_amount > 0 THEN applied_amount ELSE total_amount END), 0) as total')
            ->pluck('total', 'student_id');

        $booksByStudent = DB::table('borrow_records')
            ->whereIn('student_id', $studentIds)
            ->whereNull('returned_at')
            ->groupBy('student_id')
            ->selectRaw('student_id, COUNT(*) as cnt')
            ->pluck('cnt', 'student_id');

        $assetsByStudent = DB::table('student_assets')
            ->whereIn('student_id', $studentIds)
            ->where('status', 'allocated')
            ->groupBy('student_id')
            ->selectRaw('student_id, COUNT(*) as cnt')
            ->pluck('cnt', 'student_id');

        $bedsByStudent = DB::table('bed_assignments')
            ->whereIn('student_id', $studentIds)
            ->where('is_current', true)
            ->distinct()
            ->pluck('student_id')
            ->flip();

        $results = [];
        foreach ($studentIds as $sid) {
            $totalInvoiced = (float) ($invoicedByStudent[$sid] ?? 0);
            $allocPaid = (float) ($allocPaidByStudent[$sid] ?? 0);
            $totalPaid = $allocPaid > 0 ? $allocPaid : (float) ($directPaidByStudent[$sid] ?? 0);
            $totalCredits = (float) ($creditsByStudent[$sid] ?? 0);

            $financeBalance = max(0, round($totalInvoiced - $totalPaid - $totalCredits, 2));
            $financeStatus = $financeBalance <= 0.009 ? 'cleared' : 'pending';

            $unreturnedBooks = (int) ($booksByStudent[$sid] ?? 0);
            $libraryStatus = $unreturnedBooks === 0 ? 'cleared' : 'pending';

            $unreturnedAssets = (int) ($assetsByStudent[$sid] ?? 0);
            $assetsStatus = $unreturnedAssets === 0 ? 'cleared' : 'pending';

            $isBoarding = (bool) ($boardingMap[$sid] ?? false);
            $hasActiveBed = $bedsByStudent->has($sid);
            $boardingStatus = ! $isBoarding ? 'not_applicable' : ($hasActiveBed ? 'pending' : 'cleared');

            $isFullyCleared = ($financeStatus === 'cleared')
                && ($libraryStatus === 'cleared')
                && ($assetsStatus === 'cleared')
                && in_array($boardingStatus, ['cleared', 'not_applicable'], true);

            $results[$sid] = [
                'finance_status' => $financeStatus,
                'finance_balance' => $financeBalance,
                'library_status' => $libraryStatus,
                'unreturned_books_count' => $unreturnedBooks,
                'assets_status' => $assetsStatus,
                'unreturned_assets_count' => $unreturnedAssets,
                'boarding_status' => $boardingStatus,
                'is_fully_cleared' => $isFullyCleared,
            ];
        }

        return $results;
    }

    /**
     * Evaluate live student clearance requirements across departments.
     */
    public function evaluateStudentClearance(Student $student): array
    {
        // 1. Finance: Check Invoices vs Paid/Credit notes
        $totalInvoiced = (float) Invoice::where('student_id', $student->id)->where('status', '!=', 'cancelled')->sum('total_amount');
        
        $totalPaid = (float) DB::table('payment_allocations')
            ->join('invoices', 'payment_allocations.invoice_id', '=', 'invoices.id')
            ->where('invoices.student_id', $student->id)
            ->sum('payment_allocations.amount');

        if ($totalPaid == 0) {
            $totalPaid = (float) Payment::where('student_id', $student->id)->where('status', 'completed')->sum('amount');
        }

        $totalCredits = (float) CreditNote::where('student_id', $student->id)->where('status', 'applied')->sum('applied_amount');
        if ($totalCredits == 0) {
            $totalCredits = (float) CreditNote::where('student_id', $student->id)->where('status', 'applied')->sum('total_amount');
        }

        $financeBalance = max(0, round($totalInvoiced - $totalPaid - $totalCredits, 2));
        $financeStatus = $financeBalance <= 0.009 ? 'cleared' : 'pending';

        // 2. Library: Unreturned books
        $unreturnedBooks = BorrowRecord::where('student_id', $student->id)
            ->whereNull('returned_at')
            ->count();
        $libraryStatus = $unreturnedBooks === 0 ? 'cleared' : 'pending';

        // 3. Assets: School assets allocated
        $unreturnedAssets = StudentAsset::where('student_id', $student->id)
            ->where('status', 'allocated')
            ->count();
        $assetsStatus = $unreturnedAssets === 0 ? 'cleared' : 'pending';

        // 4. Boarding / Hostel:
        $hasActiveBed = BedAssignment::where('student_id', $student->id)
            ->where('is_current', true)
            ->exists();
        $boardingStatus = !$student->is_boarding ? 'not_applicable' : ($hasActiveBed ? 'pending' : 'cleared');

        $isFullyCleared = ($financeStatus === 'cleared') &&
                          ($libraryStatus === 'cleared') &&
                          ($assetsStatus === 'cleared') &&
                          in_array($boardingStatus, ['cleared', 'not_applicable']);

        return [
            'finance_status' => $financeStatus,
            'finance_balance' => $financeBalance,
            'library_status' => $libraryStatus,
            'unreturned_books_count' => $unreturnedBooks,
            'assets_status' => $assetsStatus,
            'unreturned_assets_count' => $unreturnedAssets,
            'boarding_status' => $boardingStatus,
            'is_fully_cleared' => $isFullyCleared,
        ];
    }

    /**
     * Execute and apply an approved Year-End Transition batch.
     * Preserves all historical source-year invoices, payments, receipts, and GL postings untouched.
     */
    public function executeTransitionBatch(YearEndProcess $process, User $adminUser): void
    {
        DB::transaction(function () use ($process, $adminUser) {
            $school = $process->school;
            $sourceYear = $process->source_academic_year;
            $targetYear = $process->target_academic_year;
            $items = $process->draft_payload ?? [];

            $studentIds = array_values(array_unique(array_filter(array_map(
                fn ($item) => isset($item['student_id']) ? (int) $item['student_id'] : null,
                $items
            ))));

            $studentsById = Student::where('school_id', $school->id)
                ->whereIn('id', $studentIds)
                ->get()
                ->keyBy('id');

            $classCache = SchoolClass::where('school_id', $school->id)
                ->where('academic_year', $targetYear)
                ->get()
                ->keyBy(fn (SchoolClass $c) => strtolower(trim($c->grade) . '|' . trim($c->name)));

            $resolveClass = function (string $grade, string $name) use ($school, $targetYear, &$classCache): SchoolClass {
                $key = strtolower(trim($grade) . '|' . trim($name));
                if ($classCache->has($key)) {
                    return $classCache->get($key);
                }
                $created = SchoolClass::firstOrCreate(
                    [
                        'school_id' => $school->id,
                        'grade' => $grade,
                        'name' => $name,
                        'academic_year' => $targetYear,
                    ],
                    [
                        'term' => 'Term 1',
                    ]
                );
                $classCache->put($key, $created);
                return $created;
            };

            // Pre-compute clearance only for students moving to clearance/graduation
            $clearanceStudentIds = [];
            $clearanceBoardingMap = [];
            foreach ($items as $item) {
                $act = $item['proposed_action'] ?? 'promote';
                if (in_array($act, ['move_to_clearance', 'graduate'], true)) {
                    $sid = (int) ($item['student_id'] ?? 0);
                    $s = $studentsById->get($sid);
                    if ($s) {
                        $clearanceStudentIds[] = $sid;
                        $clearanceBoardingMap[$sid] = (bool) $s->is_boarding;
                    }
                }
            }
            $clearanceMap = $this->evaluateStudentClearanceBulk($school->id, $clearanceStudentIds, $clearanceBoardingMap);

            $completedSourceStudentIds = [];

            foreach ($items as $item) {
                $student = $studentsById->get((int) ($item['student_id'] ?? 0));

                if (! $student) {
                    continue;
                }

                $action = $item['proposed_action'] ?? 'promote';

                switch ($action) {
                    case 'promote':
                        $targetGrade = $item['target_grade'] ?: $student->grade;
                        $targetClassName = $item['target_class_name'] ?: ($student->class_name ?: $targetGrade);

                        $class = $resolveClass((string) $targetGrade, (string) $targetClassName);

                        $student->update([
                            'grade' => $targetGrade,
                            'class_name' => $targetClassName,
                            'status' => 'active',
                        ]);

                        Enrollment::updateOrCreate(
                            [
                                'school_id' => $school->id,
                                'student_id' => $student->id,
                                'academic_year' => $targetYear,
                            ],
                            [
                                'class_id' => $class->id,
                                'term' => 'Term 1',
                                'grade' => $targetGrade,
                                'class_name' => $targetClassName,
                                'is_boarding' => (bool) $student->is_boarding,
                                'has_transport' => (bool) $student->has_transport,
                                'student_type' => $student->is_boarding ? 'boarding' : 'day',
                                'enrollment_date' => now(),
                                'status' => 'active',
                            ]
                        );
                        $completedSourceStudentIds[] = $student->id;
                        break;

                    case 'repeat':
                    case 'retain':
                        $retainGrade = $item['current_grade'] ?: $student->grade;
                        $retainClass = $item['current_class_name'] ?: ($student->class_name ?: $retainGrade);
                        $class = $resolveClass((string) $retainGrade, (string) $retainClass);

                        Enrollment::updateOrCreate(
                            [
                                'school_id' => $school->id,
                                'student_id' => $student->id,
                                'academic_year' => $targetYear,
                            ],
                            [
                                'class_id' => $class->id,
                                'term' => 'Term 1',
                                'grade' => $retainGrade,
                                'class_name' => $retainClass,
                                'is_boarding' => (bool) $student->is_boarding,
                                'has_transport' => (bool) $student->has_transport,
                                'student_type' => $student->is_boarding ? 'boarding' : 'day',
                                'enrollment_date' => now(),
                                'status' => 'active',
                            ]
                        );
                        $completedSourceStudentIds[] = $student->id;
                        break;

                    case 'move_to_clearance':
                    case 'graduate':
                        $student->update([
                            'status' => 'pending_clearance',
                            'exit_type' => 'graduated',
                        ]);

                        $clearanceData = $clearanceMap[$student->id] ?? $this->evaluateStudentClearance($student);

                        StudentClearance::updateOrCreate(
                            [
                                'school_id' => $school->id,
                                'student_id' => $student->id,
                                'academic_year' => $sourceYear,
                            ],
                            [
                                'year_end_process_id' => $process->id,
                                'graduation_grade' => $item['current_grade'] ?: $student->grade,
                                'exit_type' => 'graduated',
                                'finance_status' => $clearanceData['finance_status'],
                                'finance_balance' => $clearanceData['finance_balance'],
                                'library_status' => $clearanceData['library_status'],
                                'unreturned_books_count' => $clearanceData['unreturned_books_count'],
                                'assets_status' => $clearanceData['assets_status'],
                                'unreturned_assets_count' => $clearanceData['unreturned_assets_count'],
                                'boarding_status' => $clearanceData['boarding_status'],
                                'status' => $clearanceData['is_fully_cleared'] ? 'fully_cleared' : 'pending_clearance',
                            ]
                        );
                        $completedSourceStudentIds[] = $student->id;
                        break;

                    case 'transfer_out':
                        $student->update([
                            'status' => 'transferred',
                            'exit_type' => 'transferred',
                            'exit_date' => now(),
                        ]);
                        $completedSourceStudentIds[] = $student->id;
                        break;

                    case 'exit_now':
                        $student->update([
                            'status' => 'graduated',
                            'exit_type' => 'graduated',
                            'exit_date' => now(),
                        ]);
                        $completedSourceStudentIds[] = $student->id;
                        break;
                }
            }

            // Mark prior-year (e.g. 2026) enrollments as completed so target-year (2027) active cohorts stay clean
            if (! empty($completedSourceStudentIds)) {
                Enrollment::where('school_id', $school->id)
                    ->where('academic_year', $sourceYear)
                    ->where('status', 'active')
                    ->whereIn('student_id', array_values(array_unique($completedSourceStudentIds)))
                    ->update(['status' => 'completed']);
            }

            // Mark process as executed
            $process->update([
                'status' => 'executed',
                'approved_by' => $adminUser->id,
                'executed_at' => now(),
            ]);
        });
    }

    /**
     * Finalize permanent exit and issue clearance certificate.
     */
    public function finalizeStudentExit(StudentClearance $clearance, User $adminUser, array $params = []): void
    {
        DB::transaction(function () use ($clearance, $adminUser, $params) {
            $student = $clearance->student;
            $school = $clearance->school;

            // Generate official certificate number if missing
            $certNumber = $clearance->certificate_number;
            if (!$certNumber) {
                $certNumber = 'CLR-' . strtoupper(substr($school->code ?? 'HHS', 0, 3)) . '-' . date('Y') . '-' . str_pad($clearance->id, 5, '0', STR_PAD_LEFT);
            }

            // Release any active bed assignments
            BedAssignment::where('student_id', $student->id)
                ->where('is_current', true)
                ->update([
                    'is_current' => false,
                    'released_date' => now(),
                ]);

            // Update clearance record
            $clearance->update([
                'status' => 'permanently_exited',
                'certificate_number' => $certNumber,
                'exited_at' => now(),
                'exited_by' => $adminUser->id,
                'general_remarks' => $params['remarks'] ?? $clearance->general_remarks ?? 'Cleared all obligations and permanently exited.',
            ]);

            // Update student record
            $student->update([
                'status' => 'graduated',
                'exit_type' => $clearance->exit_type ?? 'graduated',
                'exit_date' => now()->toDateString(),
                'exit_remarks' => "Graduated and cleared under Certificate #{$certNumber}.",
            ]);
        });
    }
}
