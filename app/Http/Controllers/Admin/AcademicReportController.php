<?php

namespace App\Http\Controllers\Admin;

use App\Exports\AttendanceRegisterExport;
use App\Exports\EnrollmentSummaryExport;
use App\Exports\ExamResultsExport;
use App\Exports\StudentRegisterExport;
use App\Exports\SubjectPerformanceExport;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Enrollment;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Subject;
use App\Services\Academic\AcademicReportingService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;

class AcademicReportController extends Controller
{
    public function __construct(
        protected AcademicReportingService $reportingService
    ) {}

    protected function getTenantSchool(Request $request): School
    {
        $school = app(TenantContext::class)->school() ?? $request->user()?->school;

        if (!$school) {
            abort(403, 'A valid school tenant context is required.');
        }

        return $school;
    }

    /**
     * Report 10: Executive Academic Dashboard
     */
    public function academicDashboard(Request $request)
    {
        $school = $this->getTenantSchool($request);
        $kpis = $this->reportingService->getAcademicDashboardKPIs($school);

        return view('admin.reports.academic-dashboard', compact('kpis', 'school'));
    }

    /**
     * Report 1: Enrollment Summary
     */
    public function enrollmentSummary(Request $request)
    {
        $school = $this->getTenantSchool($request);
        $filters = $request->only(['grade', 'form', 'class_name', 'gender', 'status', 'is_boarding']);
        $report = $this->reportingService->getEnrollmentSummary($school, $filters);

        $availableGrades = Student::where('school_id', $school->id)->where('status', '!=', 'archived')->distinct()->pluck('grade')->filter()->sort()->values();
        $availableClasses = Student::where('school_id', $school->id)->where('status', '!=', 'archived')->distinct()->pluck('class_name')->filter()->sort()->values();

        return view('admin.reports.enrollment-summary', array_merge($report, [
            'school' => $school,
            'available_grades' => $availableGrades,
            'available_classes' => $availableClasses,
            'filters' => $filters,
        ]));
    }

    public function exportEnrollmentSummary(Request $request)
    {
        $school = $this->getTenantSchool($request);
        $filters = $request->only(['grade', 'form', 'class_name', 'gender', 'status', 'is_boarding']);
        $report = $this->reportingService->getEnrollmentSummary($school, $filters);

        $filename = 'enrollment-summary-' . ($school->code ?: $school->id) . '-' . date('Ymd') . '.xlsx';
        return Excel::download(new EnrollmentSummaryExport($report), $filename);
    }

    /**
     * Report 2: Enrollment by Form / Class
     */
    public function enrollmentByClass(Request $request)
    {
        $school = $this->getTenantSchool($request);
        $filters = $request->only(['grade', 'status']);
        $report = $this->reportingService->getEnrollmentByClass($school, $filters);

        $availableGrades = Student::where('school_id', $school->id)->where('status', '!=', 'archived')->distinct()->pluck('grade')->filter()->sort()->values();

        return view('admin.reports.enrollment-by-class', array_merge($report, [
            'school' => $school,
            'available_grades' => $availableGrades,
            'filters' => $filters,
        ]));
    }

    /**
     * Report 3: Student Register
     */
    public function studentRegister(Request $request)
    {
        $school = $this->getTenantSchool($request);
        $filters = $request->only(['grade', 'form', 'class_name', 'gender', 'status', 'is_boarding', 'funding_status', 'search']);
        $report = $this->reportingService->getStudentRegister($school, $filters, 25);

        $availableGrades = Student::where('school_id', $school->id)->where('status', '!=', 'archived')->distinct()->pluck('grade')->filter()->sort()->values();
        $availableClasses = Student::where('school_id', $school->id)->where('status', '!=', 'archived')->distinct()->pluck('class_name')->filter()->sort()->values();

        return view('admin.reports.student-register', array_merge($report, [
            'school' => $school,
            'available_grades' => $availableGrades,
            'available_classes' => $availableClasses,
            'filters' => $filters,
        ]));
    }

    /** Printable class and student-category listing for active students. */
    public function classCategoryRegister(Request $request)
    {
        $school = $this->getTenantSchool($request);
        $filters = $request->validate([
            'grade' => ['nullable', 'string', 'max:50'],
            'class_name' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'in:day,boarding,scholarship'],
        ]);

        $allStudents = $this->getClassCategoryStudents($school);

        $availableGrades = $allStudents->pluck('report_grade')->filter()->unique()->sort()->values();
        $availableClasses = $allStudents
            ->when(!empty($filters['grade']), fn ($rows) => $rows->where('report_grade', $filters['grade']))
            ->pluck('report_class_name')->filter()->unique()->sort()->values();

        $students = $this->filterClassCategoryStudents($allStudents, $filters);

        return view('admin.reports.class-category-register', compact('school', 'filters', 'students', 'availableGrades', 'availableClasses'));
    }

    public function exportClassCategoryRegister(Request $request)
    {
        $school = $this->getTenantSchool($request);
        $filters = $request->validate([
            'grade' => ['nullable', 'string', 'max:50'],
            'class_name' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'in:day,boarding,scholarship'],
        ]);

        $students = $this->filterClassCategoryStudents($this->getClassCategoryStudents($school), $filters);
        $filename = 'class-category-register-' . ($school->code ?: $school->id) . '-' . now()->format('Ymd-His') . '.xlsx';

        return Excel::download(new \App\Exports\ClassCategoryRegisterExport($students), $filename);
    }

    private function filterClassCategoryStudents($students, array $filters)
    {
        return $students
            ->when(!empty($filters['grade']), fn ($rows) => $rows->where('report_grade', $filters['grade']))
            ->when(!empty($filters['class_name']), fn ($rows) => $rows->where('report_class_name', $filters['class_name']))
            ->when(($filters['category'] ?? null) === 'scholarship', fn ($rows) => $rows->where('funding_status', 'scholarship'))
            ->when(($filters['category'] ?? null) === 'boarding', fn ($rows) => $rows->filter(fn ($student) => $student->funding_status !== 'scholarship' && (bool) $student->report_is_boarding))
            ->when(($filters['category'] ?? null) === 'day', fn ($rows) => $rows->filter(fn ($student) => $student->funding_status !== 'scholarship' && ! (bool) $student->report_is_boarding))
            ->sortBy(fn ($student) => sprintf('%s|%s|%s|%s', $student->report_grade, $student->report_class_name, $student->last_name, $student->first_name))
            ->values();
    }

    private function getClassCategoryStudents(School $school)
    {
        return Student::query()
            ->where('school_id', $school->id)
            ->where('status', 'active')
            ->with([
                // latestOfMany joins enrollments to an aggregate subquery, so qualify
                // the selected columns to avoid MySQL's ambiguous student_id error.
                'currentEnrollment' => fn ($q) => $q->select(
                    'enrollments.id',
                    'enrollments.student_id',
                    'enrollments.class_id',
                    'enrollments.grade',
                    'enrollments.class_name',
                    'enrollments.is_boarding'
                ),
                'currentEnrollment.class:id,name,grade',
            ])
            ->get(['id', 'first_name', 'other_names', 'last_name', 'admission_number', 'registration_number', 'grade', 'class_name', 'is_boarding', 'funding_status', 'gender'])
            ->map(function (Student $student) {
                $enrollment = $student->currentEnrollment;
                $student->report_grade = $enrollment?->grade ?: $enrollment?->class?->grade ?: $student->getRawOriginal('grade');
                $student->report_class_name = $enrollment?->class_name ?: $enrollment?->class?->name ?: $student->getRawOriginal('class_name');
                $student->report_is_boarding = $enrollment?->is_boarding ?? (bool) $student->getRawOriginal('is_boarding');
                return $student;
            });
    }

    public function exportStudentRegister(Request $request)
    {
        $school = $this->getTenantSchool($request);
        $filters = $request->only(['grade', 'form', 'class_name', 'gender', 'status', 'is_boarding', 'funding_status', 'search']);
        $report = $this->reportingService->getStudentRegister($school, $filters, 0);

        $filename = 'student-register-' . ($school->code ?: $school->id) . '-' . date('Ymd') . '.xlsx';
        return Excel::download(new StudentRegisterExport($report), $filename);
    }

    /**
     * Report 4: Academic Performance Summary
     */
    public function academicPerformance(Request $request)
    {
        $school = $this->getTenantSchool($request);
        $filters = $request->only(['academic_year', 'term', 'class_id', 'subject_id']);
        $report = $this->reportingService->getAcademicPerformanceSummary($school, $filters);

        $availableClasses = SchoolClass::where('school_id', $school->id)->orderBy('name')->get();
        $availableSubjects = Subject::where('school_id', $school->id)->orderBy('name')->get();

        return view('admin.reports.academic-performance', array_merge($report, [
            'school' => $school,
            'available_classes' => $availableClasses,
            'available_subjects' => $availableSubjects,
            'filters' => $filters,
        ]));
    }

    /**
     * Report 5: Subject Performance
     */
    public function subjectPerformance(Request $request)
    {
        $school = $this->getTenantSchool($request);
        $filters = $request->only(['academic_year', 'term', 'subject_id', 'class_id']);
        $report = $this->reportingService->getSubjectPerformance($school, $filters);

        $availableClasses = SchoolClass::where('school_id', $school->id)->orderBy('name')->get();
        $availableSubjects = Subject::where('school_id', $school->id)->orderBy('name')->get();

        return view('admin.reports.subject-performance', array_merge($report, [
            'school' => $school,
            'available_classes' => $availableClasses,
            'available_subjects' => $availableSubjects,
            'filters' => $filters,
        ]));
    }

    public function exportSubjectPerformance(Request $request)
    {
        $school = $this->getTenantSchool($request);
        $filters = $request->only(['academic_year', 'term', 'subject_id', 'class_id']);
        $report = $this->reportingService->getSubjectPerformance($school, $filters);

        $filename = 'subject-performance-' . ($school->code ?: $school->id) . '-' . date('Ymd') . '.xlsx';
        return Excel::download(new SubjectPerformanceExport($report), $filename);
    }

    /**
     * Report 6: Student Academic Profile
     */
    public function studentAcademicProfile(Request $request)
    {
        $school = $this->getTenantSchool($request);
        $studentId = $request->get('student_id');
        $filters = $request->only(['academic_year', 'term']);

        $students = Student::where('school_id', $school->id)
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get();

        $selectedStudent = null;
        $profile = null;

        if ($studentId) {
            $selectedStudent = Student::where('school_id', $school->id)->where('id', $studentId)->first();
            if (!$selectedStudent) {
                abort(404, 'Student not found in current school.');
            }
            $profile = $this->reportingService->getStudentAcademicProfile($school, $selectedStudent, $filters);
        } elseif ($students->isNotEmpty()) {
            $selectedStudent = $students->first();
            $profile = $this->reportingService->getStudentAcademicProfile($school, $selectedStudent, $filters);
        }

        return view('admin.reports.student-academic-profile', [
            'school' => $school,
            'students' => $students,
            'selected_student' => $selectedStudent,
            'profile' => $profile,
            'filters' => $filters,
        ]);
    }

    /**
     * Report 7: Attendance Summary
     */
    public function attendanceSummary(Request $request)
    {
        $school = $this->getTenantSchool($request);
        $filters = $request->only(['start_date', 'end_date', 'grade', 'form', 'class_name', 'gender']);
        $report = $this->reportingService->getAttendanceSummary($school, $filters);

        $availableGrades = Student::where('school_id', $school->id)->distinct()->pluck('grade')->filter()->sort()->values();
        $availableClasses = Student::where('school_id', $school->id)->distinct()->pluck('class_name')->filter()->sort()->values();

        return view('admin.reports.attendance-summary', array_merge($report, [
            'school' => $school,
            'available_grades' => $availableGrades,
            'available_classes' => $availableClasses,
            'filters' => $filters,
        ]));
    }

    /**
     * Report 8: Student Attendance Register
     */
    public function attendanceRegister(Request $request)
    {
        $school = $this->getTenantSchool($request);
        $filters = $request->only(['start_date', 'end_date', 'status', 'grade', 'form', 'class_name', 'student_id']);
        $report = $this->reportingService->getAttendanceRegister($school, $filters, 25);

        $availableGrades = Student::where('school_id', $school->id)->distinct()->pluck('grade')->filter()->sort()->values();
        $availableClasses = Student::where('school_id', $school->id)->distinct()->pluck('class_name')->filter()->sort()->values();

        return view('admin.reports.attendance-register', array_merge($report, [
            'school' => $school,
            'available_grades' => $availableGrades,
            'available_classes' => $availableClasses,
            'filters' => $filters,
        ]));
    }

    public function exportAttendanceRegister(Request $request)
    {
        $school = $this->getTenantSchool($request);
        $filters = $request->only(['start_date', 'end_date', 'status', 'grade', 'form', 'class_name', 'student_id']);
        $report = $this->reportingService->getAttendanceRegister($school, $filters, 0);

        $filename = 'attendance-register-' . ($school->code ?: $school->id) . '-' . date('Ymd') . '.xlsx';
        return Excel::download(new AttendanceRegisterExport($report), $filename);
    }

    /**
     * Report 9: Examination Results Register
     */
    public function examResultsRegister(Request $request)
    {
        $school = $this->getTenantSchool($request);
        $filters = $request->only(['academic_year', 'term', 'class_id', 'subject_id', 'student_id', 'grade']);
        $report = $this->reportingService->getExamResultsRegister($school, $filters, 25);

        $availableClasses = SchoolClass::where('school_id', $school->id)->orderBy('name')->get();
        $availableSubjects = Subject::where('school_id', $school->id)->orderBy('name')->get();

        return view('admin.reports.exam-results', array_merge($report, [
            'school' => $school,
            'available_classes' => $availableClasses,
            'available_subjects' => $availableSubjects,
            'filters' => $filters,
        ]));
    }

    public function exportExamResultsRegister(Request $request)
    {
        $school = $this->getTenantSchool($request);
        $filters = $request->only(['academic_year', 'term', 'class_id', 'subject_id', 'student_id', 'grade']);
        $report = $this->reportingService->getExamResultsRegister($school, $filters, 0);

        $filename = 'exam-results-' . ($school->code ?: $school->id) . '-' . date('Ymd') . '.xlsx';
        return Excel::download(new ExamResultsExport($report), $filename);
    }

    /**
     * Report 11: Duplicate Enrollments & Possible Duplicate Students Audit
     */
    public function duplicateRecords(Request $request)
    {
        $school = $this->getTenantSchool($request);
        $academicYear = trim((string) $request->input('academic_year', ''));
        $term = trim((string) $request->input('term', ''));
        $search = trim((string) $request->input('search', ''));
        $tab = in_array($request->input('tab'), ['all', 'enrollments', 'students'], true)
            ? (string) $request->input('tab')
            : 'all';

        // 1. Duplicate Enrollments — Step 1: lightweight raw scan to find ONLY duplicate enrollment IDs
        $rawEnrollmentsQuery = DB::table('enrollments')
            ->join('students', 'students.id', '=', 'enrollments.student_id')
            ->where('enrollments.school_id', $school->id)
            ->where('students.school_id', $school->id)
            ->where('students.status', '!=', 'archived')
            ->select(['enrollments.id', 'enrollments.student_id', 'enrollments.academic_year', 'enrollments.term']);

        if ($academicYear !== '') {
            $rawEnrollmentsQuery->where('enrollments.academic_year', $academicYear);
        }
        if ($term !== '') {
            $rawEnrollmentsQuery->whereIn('enrollments.term', $this->equivalentTermLabels($term));
        }

        $groupedEnrollmentIds = [];
        foreach ($rawEnrollmentsQuery->cursor() as $row) {
            $key = $this->duplicateEnrollmentKey($row->student_id, $row->academic_year, $row->term);
            $groupedEnrollmentIds[$key][] = (int) $row->id;
        }

        $duplicateEnrollmentIds = [];
        foreach ($groupedEnrollmentIds as $ids) {
            if (count($ids) > 1) {
                foreach ($ids as $id) {
                    $duplicateEnrollmentIds[] = $id;
                }
            }
        }
        unset($groupedEnrollmentIds);

        // Step 2: Hydrate ONLY the actual duplicate enrollments (minimal columns)
        $duplicateEnrollmentGroups = collect();
        if (! empty($duplicateEnrollmentIds)) {
            $duplicateEnrollmentGroups = Enrollment::with([
                'student:id,school_id,first_name,other_names,last_name,admission_number,registration_number,status',
                'class:id,grade,name',
                'invoices:id,enrollment_id,number,status,total_amount,balance',
            ])
                ->where('school_id', $school->id)
                ->whereIn('id', $duplicateEnrollmentIds)
                ->orderBy('student_id')
                ->orderByDesc('academic_year')
                ->orderBy('id')
                ->get()
                ->groupBy(fn (Enrollment $row) => $this->duplicateEnrollmentKey($row->student_id, $row->academic_year, $row->term))
                ->filter(fn ($rows) => $rows->count() > 1)
                ->map(function ($rows) {
                    $student = $rows->first()->student;
                    $items = $rows->map(function (Enrollment $enrollment) {
                        $allInvoices = $enrollment->invoices;
                        $activeInvoices = $allInvoices->filter(fn ($inv) => ! in_array(strtolower((string) $inv->status), ['cancelled', 'void', 'deleted'], true));
                        $totalInvoiced = (float) $activeInvoices->sum('total_amount');
                        $totalBalance = (float) $activeInvoices->sum('balance');
                        $totalPaid = max(0.0, $totalInvoiced - $totalBalance);

                        return [
                            'enrollment' => $enrollment,
                            'invoices_count' => $allInvoices->count(),
                            'active_invoices_count' => $activeInvoices->count(),
                            'invoice_numbers' => $allInvoices->pluck('number')->filter()->values()->all(),
                            'total_invoiced' => $totalInvoiced,
                            'total_paid' => $totalPaid,
                            'total_balance' => $totalBalance,
                            'can_delete' => $allInvoices->isEmpty(),
                        ];
                    })->values();

                    return [
                        'student' => $student,
                        'academic_year' => $rows->first()->academic_year,
                        'term' => $rows->first()->term,
                        'rows' => $items,
                        'has_any_invoice' => $items->contains(fn ($item) => $item['invoices_count'] > 0),
                    ];
                })
                ->values();
        }

        if ($search !== '') {
            $needle = mb_strtolower($search);
            $duplicateEnrollmentGroups = $duplicateEnrollmentGroups->filter(function ($group) use ($needle) {
                $s = $group['student'];
                if (! $s) {
                    return false;
                }
                $haystack = mb_strtolower(implode(' ', array_filter([
                    $s->id,
                    $s->first_name,
                    $s->other_names,
                    $s->last_name,
                    $s->admission_number,
                    $s->registration_number,
                ])));
                return str_contains($haystack, $needle);
            })->values();
        }

        // 2. Possible Duplicate Students — Step 1: lightweight raw scan for duplicate student IDs only
        $byIdentifier = [];
        $byName = [];
        $rawStudents = DB::table('students')
            ->where('school_id', $school->id)
            ->where('status', '!=', 'archived')
            ->select(['id', 'first_name', 'other_names', 'last_name', 'admission_number', 'registration_number'])
            ->orderBy('id');

        foreach ($rawStudents->cursor() as $row) {
            $id = (int) $row->id;
            foreach ([$row->admission_number, $row->registration_number] as $identifier) {
                $token = $this->normalizeDuplicateToken((string) $identifier);
                if ($token !== '' && strlen($token) >= 2) {
                    $byIdentifier[$token][$id] = trim((string) $identifier);
                }
            }
            $fullName = trim(implode(' ', array_filter([$row->first_name, $row->other_names, $row->last_name])));
            $nameToken = $this->normalizeDuplicateToken($fullName);
            if ($nameToken !== '' && strlen($nameToken) >= 4) {
                $byName[$nameToken][$id] = $fullName;
            }
        }

        $candidateGroups = [];
        $seenMemberSets = [];
        $duplicateStudentIds = [];

        foreach ($byIdentifier as $membersMap) {
            if (count($membersMap) < 2) {
                continue;
            }
            $ids = array_keys($membersMap);
            sort($ids);
            $setKey = implode(',', $ids);
            if (isset($seenMemberSets[$setKey])) {
                continue;
            }
            $seenMemberSets[$setKey] = true;
            foreach ($ids as $id) {
                $duplicateStudentIds[$id] = true;
            }
            $candidateGroups[] = [
                'match_reason' => 'Same admission / registration number',
                'match_value' => (string) reset($membersMap),
                'member_ids' => $ids,
            ];
        }
        unset($byIdentifier);

        foreach ($byName as $membersMap) {
            if (count($membersMap) < 2) {
                continue;
            }
            $ids = array_keys($membersMap);
            sort($ids);
            $setKey = implode(',', $ids);
            if (isset($seenMemberSets[$setKey])) {
                continue;
            }
            $seenMemberSets[$setKey] = true;
            foreach ($ids as $id) {
                $duplicateStudentIds[$id] = true;
            }
            $candidateGroups[] = [
                'match_reason' => 'Same full name',
                'match_value' => (string) reset($membersMap),
                'member_ids' => $ids,
            ];
        }
        unset($byName, $seenMemberSets);

        $duplicateStudentIdList = array_keys($duplicateStudentIds);

        // Step 2: Hydrate ONLY the matched duplicate students and their financial aggregates
        $duplicateStudentGroups = collect();
        if (! empty($duplicateStudentIdList)) {
            $matchedStudents = Student::select(['id', 'school_id', 'first_name', 'other_names', 'last_name', 'admission_number', 'registration_number', 'grade', 'class_name', 'status'])
                ->with(['currentEnrollment:id,student_id,class_id,grade,class_name,status', 'currentEnrollment.class:id,grade,name'])
                ->withCount('enrollments')
                ->where('school_id', $school->id)
                ->whereIn('id', $duplicateStudentIdList)
                ->get()
                ->keyBy('id');

            $invoiceStats = Invoice::where('school_id', $school->id)
                ->whereIn('student_id', $duplicateStudentIdList)
                ->whereNotIn('status', ['cancelled', 'void', 'deleted'])
                ->selectRaw('student_id, COUNT(*) as invoice_count, COALESCE(SUM(total_amount), 0) as total_invoiced, COALESCE(SUM(balance), 0) as total_balance')
                ->groupBy('student_id')
                ->get()
                ->keyBy('student_id');

            $paymentStats = Payment::where('school_id', $school->id)
                ->whereIn('student_id', $duplicateStudentIdList)
                ->where('status', 'completed')
                ->selectRaw('student_id, COUNT(*) as payment_count, COALESCE(SUM(amount), 0) as total_paid, COALESCE(SUM(advance_balance), 0) as advance_balance')
                ->groupBy('student_id')
                ->get()
                ->keyBy('student_id');

            $duplicateStudentGroups = collect($candidateGroups)->map(function ($group) use ($matchedStudents, $invoiceStats, $paymentStats) {
                $members = collect($group['member_ids'])
                    ->map(fn ($id) => $matchedStudents->get($id))
                    ->filter()
                    ->map(function (Student $student) use ($invoiceStats, $paymentStats) {
                        $inv = $invoiceStats->get($student->id);
                        $pay = $paymentStats->get($student->id);
                        $invoiceCount = (int) ($inv->invoice_count ?? 0);
                        $totalInvoiced = (float) ($inv->total_invoiced ?? 0);
                        $totalBalance = (float) ($inv->total_balance ?? 0);
                        $paymentCount = (int) ($pay->payment_count ?? 0);
                        $totalPaid = (float) ($pay->total_paid ?? 0);
                        $advanceBalance = (float) ($pay->advance_balance ?? 0);
                        $hasFinancialRecords = $invoiceCount > 0 || $paymentCount > 0;

                        return [
                            'student' => $student,
                            'enrollments_count' => (int) ($student->enrollments_count ?? 0),
                            'invoice_count' => $invoiceCount,
                            'total_invoiced' => $totalInvoiced,
                            'total_paid' => $totalPaid,
                            'total_balance' => $totalBalance,
                            'advance_balance' => $advanceBalance,
                            'payment_count' => $paymentCount,
                            'has_financial_records' => $hasFinancialRecords,
                            'can_archive' => ! $hasFinancialRecords,
                        ];
                    })->values();

                return [
                    'match_reason' => $group['match_reason'],
                    'match_value' => $group['match_value'],
                    'members' => $members,
                    'any_invoiced' => $members->contains(fn ($m) => $m['invoice_count'] > 0),
                ];
            })->filter(fn ($group) => $group['members']->count() > 1)->values();
        }

        if ($search !== '') {
            $needle = mb_strtolower($search);
            $duplicateStudentGroups = $duplicateStudentGroups->filter(function ($group) use ($needle) {
                return $group['members']->contains(function ($m) use ($needle) {
                    $s = $m['student'];
                    $haystack = mb_strtolower(implode(' ', array_filter([
                        $s->id,
                        $s->first_name,
                        $s->other_names,
                        $s->last_name,
                        $s->admission_number,
                        $s->registration_number,
                    ])));
                    return str_contains($haystack, $needle);
                });
            })->values();
        }

        $academicYearOptions = Enrollment::where('school_id', $school->id)
            ->whereNotNull('academic_year')
            ->where('academic_year', '!=', '')
            ->distinct()
            ->orderByDesc('academic_year')
            ->pluck('academic_year');

        $summary = [
            'duplicate_enrollment_groups' => $duplicateEnrollmentGroups->count(),
            'duplicate_enrollment_rows' => $duplicateEnrollmentGroups->sum(fn ($g) => $g['rows']->count()),
            'fixable_duplicate_enrollments' => $duplicateEnrollmentGroups->sum(fn ($g) => $g['rows']->where('can_delete', true)->count()),
            'duplicate_student_groups' => $duplicateStudentGroups->count(),
            'duplicate_student_profiles' => $duplicateStudentGroups->sum(fn ($g) => $g['members']->count()),
            'archivable_duplicate_students' => $duplicateStudentGroups->sum(fn ($g) => $g['members']->where('can_archive', true)->count()),
        ];

        return view('admin.reports.duplicate-records', [
            'school' => $school,
            'duplicateEnrollmentGroups' => $duplicateEnrollmentGroups,
            'duplicateStudentGroups' => $duplicateStudentGroups,
            'academicYearOptions' => $academicYearOptions,
            'summary' => $summary,
            'filters' => [
                'academic_year' => $academicYear,
                'term' => $term,
                'search' => $search,
                'tab' => $tab,
            ],
        ]);
    }

    public function deleteDuplicateEnrollment(Request $request, Enrollment $enrollment)
    {
        $school = $this->getTenantSchool($request);
        $user = $request->user();

        if ($enrollment->school_id !== $school->id) {
            abort(403);
        }

        $redirectParams = $request->only(['academic_year', 'term', 'search', 'tab']);

        try {
            $studentName = DB::transaction(function () use ($enrollment, $school, $user, $request) {
                $target = Enrollment::where('school_id', $school->id)
                    ->whereKey($enrollment->id)
                    ->lockForUpdate()
                    ->first();

                if (! $target) {
                    throw ValidationException::withMessages(['enrollment' => 'This enrollment has already been removed.']);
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
                    throw ValidationException::withMessages(['enrollment' => 'Only duplicate enrollments can be deleted. This is the only enrollment for that student in this year and term.']);
                }

                if ($target->invoices()->exists()) {
                    throw ValidationException::withMessages(['enrollment' => 'This duplicate enrollment has linked invoices and cannot be deleted.']);
                }

                $remainingForPeriod = $otherSiblings->firstWhere('status', 'active') ?? $otherSiblings->first();

                if (Schema::hasTable('admission_applications')) {
                    DB::table('admission_applications')
                        ->where('school_id', $school->id)
                        ->where('enrollment_id', $target->id)
                        ->update(['enrollment_id' => $remainingForPeriod->id]);
                }

                $deletedSnapshot = $target->only(['id', 'student_id', 'class_id', 'academic_year', 'term', 'grade', 'class_name', 'is_boarding', 'student_type', 'has_transport', 'status']);
                $studentId = $target->student_id;
                $target->delete();

                $student = Student::where('school_id', $school->id)->whereKey($studentId)->lockForUpdate()->first();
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
                    'user_id' => $user?->id,
                    'action' => 'duplicate_enrollment_deleted',
                    'model_type' => Enrollment::class,
                    'model_id' => $deletedSnapshot['id'],
                    'module' => 'academic',
                    'old_values' => $deletedSnapshot,
                    'new_values' => [
                        'kept_enrollment_id' => $remainingForPeriod->id,
                        'student_id' => $studentId,
                        'source' => 'duplicate_records_report',
                    ],
                    'description' => 'Deleted duplicate enrollment from Duplicate Records Audit report and synced Student Management.',
                    'ip_address' => $request->ip(),
                    'user_agent' => substr((string) $request->userAgent(), 0, 255),
                ]);

                return $student ? trim($student->first_name . ' ' . $student->last_name) : 'Student';
            });
        } catch (ValidationException $e) {
            return redirect()->route('admin.reports.duplicate-records', $redirectParams)
                ->with('error', collect($e->errors())->flatten()->first() ?? 'Could not delete duplicate enrollment.');
        }

        return redirect()->route('admin.reports.duplicate-records', $redirectParams)
            ->with('status', "Duplicate enrollment removed for {$studentName}. Their remaining enrollment was synced to Student Management.");
    }

    public function archiveDuplicateStudent(Request $request, Student $student)
    {
        $school = $this->getTenantSchool($request);
        $user = $request->user();

        if ($student->school_id !== $school->id) {
            abort(403);
        }

        $redirectParams = $request->only(['academic_year', 'term', 'search', 'tab']);

        try {
            $studentName = DB::transaction(function () use ($student, $school, $user, $request) {
                $target = Student::where('school_id', $school->id)
                    ->whereKey($student->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($target->status === 'archived') {
                    throw ValidationException::withMessages(['student' => 'This student is already archived.']);
                }

                $hasInvoices = Invoice::where('school_id', $school->id)
                    ->where('student_id', $target->id)
                    ->whereNotIn('status', ['cancelled', 'void', 'deleted'])
                    ->exists();
                $hasPayments = Payment::where('school_id', $school->id)
                    ->where('student_id', $target->id)
                    ->where('status', 'completed')
                    ->exists();

                if ($hasInvoices || $hasPayments) {
                    throw ValidationException::withMessages([
                        'student' => 'This student profile has active invoices or completed payments and cannot be archived from the duplicate report. Review their Finance tab first.',
                    ]);
                }

                // Verify another non-archived student matches by full name or admission/registration number
                $targetNameToken = $this->normalizeDuplicateToken(implode(' ', array_filter([
                    $target->first_name,
                    $target->other_names,
                    $target->last_name,
                ])));
                $targetIds = array_values(array_filter([
                    $this->normalizeDuplicateToken((string) $target->admission_number),
                    $this->normalizeDuplicateToken((string) $target->registration_number),
                ]));

                $hasSibling = false;
                $otherRows = DB::table('students')
                    ->where('school_id', $school->id)
                    ->where('status', '!=', 'archived')
                    ->where('id', '!=', $target->id)
                    ->select(['id', 'first_name', 'other_names', 'last_name', 'admission_number', 'registration_number'])
                    ->cursor();

                foreach ($otherRows as $other) {
                    $otherNameToken = $this->normalizeDuplicateToken(implode(' ', array_filter([
                        $other->first_name,
                        $other->other_names,
                        $other->last_name,
                    ])));
                    if ($targetNameToken !== '' && $otherNameToken === $targetNameToken) {
                        $hasSibling = true;
                        break;
                    }
                    foreach ([$other->admission_number, $other->registration_number] as $idVal) {
                        $tok = $this->normalizeDuplicateToken((string) $idVal);
                        if ($tok !== '' && in_array($tok, $targetIds, true)) {
                            $hasSibling = true;
                            break 2;
                        }
                    }
                }

                if (! $hasSibling) {
                    throw ValidationException::withMessages([
                        'student' => 'No matching duplicate student profile remains for this record. It was not archived.',
                    ]);
                }

                Enrollment::where('school_id', $school->id)
                    ->where('student_id', $target->id)
                    ->where('status', 'active')
                    ->update(['status' => 'archived', 'updated_at' => now()]);

                $previousStatus = $target->status;
                $target->update([
                    'status_before_archive' => $previousStatus,
                    'status' => 'archived',
                    'archived_at' => now(),
                    'archived_by' => $user?->id,
                    'archive_reason' => 'Archived as duplicate student from Duplicate Records Audit report.',
                ]);

                AuditLog::create([
                    'school_id' => $school->id,
                    'user_id' => $user?->id,
                    'action' => 'duplicate_student_archived',
                    'model_type' => Student::class,
                    'model_id' => $target->id,
                    'module' => 'academic',
                    'old_values' => ['status' => $previousStatus],
                    'new_values' => ['status' => 'archived', 'source' => 'duplicate_records_report'],
                    'description' => 'Archived un-invoiced duplicate student profile from Duplicate Records Audit report.',
                    'ip_address' => $request->ip(),
                    'user_agent' => substr((string) $request->userAgent(), 0, 255),
                ]);

                return trim($target->first_name . ' ' . $target->last_name) . ' (ERP ID ' . $target->id . ')';
            });
        } catch (ValidationException $e) {
            return redirect()->route('admin.reports.duplicate-records', $redirectParams)
                ->with('error', collect($e->errors())->flatten()->first() ?? 'Could not archive duplicate student.');
        }

        return redirect()->route('admin.reports.duplicate-records', $redirectParams)
            ->with('status', "Archived duplicate student profile {$studentName}. You can restore it anytime under Student Management → Archived Students.");
    }

    private function duplicateEnrollmentKey(int|string $studentId, ?string $academicYear, ?string $term): string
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

    private function normalizeDuplicateToken(string $value): string
    {
        return mb_strtolower(preg_replace('/[^\pL\pN]+/u', '', trim($value)) ?? '');
    }
}
