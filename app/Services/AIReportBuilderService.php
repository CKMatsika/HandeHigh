<?php

namespace App\Services;

use App\Models\School;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AIReportBuilderService
{
    public function __construct(
        private StudentClassMappingService $classMapping,
    ) {}

    /**
     * Detect if the user's question is asking for a read-only live system report,
     * enforce strict role/permission checks, query live DB data (read-only),
     * and return a cached report descriptor for viewing, printing, sharing, or CSV download.
     *
     * @return array<string, mixed>|null
     */
    public function detectAndBuild(User $user, ?School $school, string $question): ?array
    {
        $q = mb_strtolower(trim($question), 'UTF-8');
        if ($q === '') {
            return null;
        }

        // Detect report/listing intent
        $isReportAsk = (bool) preg_match(
            '/\b(report|listing|list of|list all|student list|students list|export|download|print|summary|debtors|arrears|owing|unpaid|balances|guardians list|parent contacts|missing guardian|without guardian|enrollment breakdown|headcount)\b/i',
            $q
        );

        if (! $isReportAsk) {
            return null;
        }

        if (! $school) {
            return [
                'authorized' => false,
                'message' => 'No active school profile is linked to your account to generate live reports.',
            ];
        }

        // Determine report type
        $reportType = 'student_listing';
        if (preg_match('/\b(debtor|debtors|arrears|owing|unpaid|fee balance|balances|outstanding)\b/i', $q)) {
            $reportType = 'fee_balances';
        } elseif (preg_match('/\b(missing guardian|without guardian|no guardian|no parent|missing parent)\b/i', $q)) {
            $reportType = 'missing_guardians';
        } elseif (preg_match('/\b(guardian|guardians|parent contact|parents list|phone number|contact list)\b/i', $q)) {
            $reportType = 'guardian_contacts';
        } elseif (preg_match('/\b(enrollment summary|headcount|breakdown|statistics|totals by form)\b/i', $q)) {
            $reportType = 'enrollment_summary';
        }

        // Strict permission checks (Read-Only, Role & Permission Gated)
        $isSuper = method_exists($user, 'hasRole') && $user->hasRole('super-admin');
        $canViewStudents = $isSuper
            || (method_exists($user, 'can') && $user->can('students.view'))
            || (method_exists($user, 'hasAnyRole') && $user->hasAnyRole(['admin', 'school-admin', 'headmaster', 'deputy-headmaster', 'registrar', 'bursar', 'accounts-clerk']));
        $canViewFinance = $isSuper
            || (method_exists($user, 'can') && ($user->can('invoices.view') || $user->can('finance.view')))
            || (method_exists($user, 'hasAnyRole') && $user->hasAnyRole(['admin', 'school-admin', 'headmaster', 'bursar', 'accounts-clerk']));

        if ($reportType === 'fee_balances' && ! $canViewFinance) {
            return [
                'authorized' => false,
                'message' => 'Your current role does not have Finance / Invoices viewing permissions to generate fee balance reports. Please contact the Bursar or School Administrator if you need this report.',
            ];
        }

        if ($reportType !== 'fee_balances' && ! $canViewStudents) {
            return [
                'authorized' => false,
                'message' => 'Your current role does not have Student Directory viewing permissions to generate school-wide student listing reports.',
            ];
        }

        // Extract safe filter parameters from natural language
        $filters = $this->extractFilters($q);
        $schoolId = (int) $school->id;

        $reportData = match ($reportType) {
            'fee_balances' => $this->buildFeeBalancesReport($schoolId, $filters),
            'guardian_contacts' => $this->buildStudentListingReport($schoolId, $filters, includeGuardians: true, missingGuardiansOnly: false),
            'missing_guardians' => $this->buildStudentListingReport($schoolId, $filters, includeGuardians: true, missingGuardiansOnly: true),
            'enrollment_summary' => $this->buildEnrollmentSummaryReport($schoolId, $filters),
            default => $this->buildStudentListingReport($schoolId, $filters, includeGuardians: true, missingGuardiansOnly: false),
        };

        $token = Str::random(32);
        $payload = [
            'token' => $token,
            'user_id' => (int) $user->id,
            'school_id' => $schoolId,
            'school_name' => (string) $school->name,
            'generated_by' => (string) $user->name,
            'generated_at' => now()->format('d M Y, H:i'),
            'report_type' => $reportType,
            'title' => $reportData['title'],
            'subtitle' => $reportData['subtitle'],
            'metrics' => $reportData['metrics'],
            'columns' => $reportData['columns'],
            'rows' => $reportData['rows'],
        ];

        Cache::put("ai_guide_report:{$token}", $payload, now()->addHours(2));

        return [
            'authorized' => true,
            'token' => $token,
            'title' => $payload['title'],
            'subtitle' => $payload['subtitle'],
            'total_rows' => count($payload['rows']),
            'metrics' => $payload['metrics'],
            'columns' => $payload['columns'],
            'preview_rows' => array_slice($payload['rows'], 0, 5),
            'view_url' => route('assistant.report.show', ['token' => $token]),
            'csv_url' => route('assistant.report.csv', ['token' => $token]),
        ];
    }

    /**
     * @return array{grade: ?string, stream: ?string, gender: ?string, residency: ?string, reconciled_only: bool, year: string}
     */
    private function extractFilters(string $q): array
    {
        $grade = null;
        if (preg_match('/\b(form\s*[1-4]|grade\s*[1-4])\b/i', $q, $m)) {
            $num = preg_replace('/\D+/', '', $m[1]);
            $grade = 'Form ' . $num;
        } elseif (preg_match('/\b(lower\s*6|lower\s*six|form\s*5|l6)\b/i', $q)) {
            $grade = 'Lower 6';
        } elseif (preg_match('/\b(upper\s*6|upper\s*six|form\s*6|u6)\b/i', $q)) {
            $grade = 'Upper 6';
        }

        $stream = null;
        foreach (['North', 'East', 'South', 'West', 'Arts', 'Commercials', 'Sciences'] as $st) {
            if (preg_match('/\b' . preg_quote(strtolower($st), '/') . '\b/i', $q)) {
                $stream = $st;
                break;
            }
        }
        if ($stream === null && preg_match('/\bcommercial\b/i', $q)) {
            $stream = 'Commercials';
        } elseif ($stream === null && preg_match('/\bscience\b/i', $q)) {
            $stream = 'Sciences';
        }

        $gender = null;
        if (preg_match('/\b(female|females|girls|girl)\b/i', $q)) {
            $gender = 'female';
        } elseif (preg_match('/\b(male|males|boys|boy)\b/i', $q)) {
            $gender = 'male';
        }

        $residency = null;
        if (preg_match('/\b(boarding|boarders|boarder)\b/i', $q)) {
            $residency = 'boarding';
        } elseif (preg_match('/\b(day\s*scholar|day\s*scholars|day\s*students|day\s*only)\b/i', $q)) {
            $residency = 'day';
        }

        $reconciledOnly = (bool) preg_match('/\b(reconciled|confirmed)\b/i', $q);

        $year = date('Y');
        if (preg_match('/\b(202[4-9])\b/', $q, $ym)) {
            $year = $ym[1];
        }

        return [
            'grade' => $grade,
            'stream' => $stream,
            'gender' => $gender,
            'residency' => $residency,
            'reconciled_only' => $reconciledOnly,
            'year' => $year,
        ];
    }

    /**
     * Load active operational students (matching unified Student Management headcount) with safe filters.
     */
    private function loadFilteredStudents(int $schoolId, array $filters)
    {
        $query = Student::operationalActive($schoolId)
            ->with(['currentEnrollment.class', 'guardians']);

        if ($filters['gender'] !== null) {
            $query->where('gender', $filters['gender']);
        }

        if ($filters['residency'] === 'boarding') {
            $query->where('is_boarding', true);
        } elseif ($filters['residency'] === 'day') {
            $query->where(function ($q) {
                $q->where('is_boarding', false)->orWhereNull('is_boarding');
            });
        }

        if ($filters['reconciled_only']) {
            $recIds = DB::table('student_register_reconciliations')
                ->where('school_id', $schoolId)
                ->where('academic_year', $filters['year'])
                ->where('status', 'reconciled')
                ->pluck('student_id')
                ->all();
            $query->whereIn('students.id', empty($recIds) ? [-1] : $recIds);
        }

        $students = $query->orderBy('last_name')->orderBy('first_name')->get();

        // Filter grade & stream canonically using StudentClassMappingService so Form 1 West / West both match accurately
        if ($filters['grade'] !== null || $filters['stream'] !== null) {
            $students = $students->filter(function (Student $s) use ($filters) {
                $enr = $s->currentEnrollment;
                $rawGrade = $enr?->class?->grade ?? $enr?->grade ?? $s->getRawOriginal('grade');
                $rawClass = $enr?->class?->name ?? $enr?->class_name ?? $s->getRawOriginal('class_name');

                if ($filters['grade'] !== null) {
                    $canonGrade = $this->classMapping->canonicalDisplayGrade($rawGrade ?: $rawClass);
                    if (! $canonGrade || strcasecmp($canonGrade, $filters['grade']) !== 0) {
                        return false;
                    }
                }

                if ($filters['stream'] !== null) {
                    $canonStream = $this->classMapping->canonicalStreamName($rawClass);
                    if (! $canonStream || strcasecmp($canonStream, $filters['stream']) !== 0) {
                        return false;
                    }
                }

                return true;
            })->values();
        }

        return $students;
    }

    private function filterSubtitle(array $filters): string
    {
        $parts = [];
        $parts[] = $filters['grade'] ?? 'All Forms';
        if ($filters['stream']) {
            $parts[] = $filters['stream'] . ' Stream';
        }
        if ($filters['gender']) {
            $parts[] = $filters['gender'] === 'female' ? 'Girls Only' : 'Boys Only';
        }
        if ($filters['residency']) {
            $parts[] = $filters['residency'] === 'boarding' ? 'Boarders Only' : 'Day Scholars Only';
        }
        if ($filters['reconciled_only']) {
            $parts[] = "Reconciled ({$filters['year']})";
        }

        return implode(' · ', $parts);
    }

    private function buildStudentListingReport(
        int $schoolId,
        array $filters,
        bool $includeGuardians = true,
        bool $missingGuardiansOnly = false
    ): array {
        $students = $this->loadFilteredStudents($schoolId, $filters);

        if ($missingGuardiansOnly) {
            $students = $students->filter(fn (Student $s) => $s->guardians->isEmpty())->values();
        }

        $boys = 0;
        $girls = 0;
        $boarders = 0;
        $day = 0;
        $withGuardian = 0;
        $rows = [];

        foreach ($students as $idx => $s) {
            $enr = $s->currentEnrollment;
            $rawGrade = $enr?->class?->grade ?? $enr?->grade ?? $s->getRawOriginal('grade');
            $rawClass = $enr?->class?->name ?? $enr?->class_name ?? $s->getRawOriginal('class_name');
            $displayGrade = $this->classMapping->canonicalDisplayGrade($rawGrade ?: $rawClass) ?? ($rawGrade ?: '—');
            $displayStream = $this->classMapping->canonicalStreamName($rawClass) ?? ($rawClass ?: '—');

            $g = strtolower((string) $s->gender);
            if ($g === 'male') {
                $boys++;
            } elseif ($g === 'female') {
                $girls++;
            }

            if ($s->is_boarding) {
                $boarders++;
            } else {
                $day++;
            }

            $primaryGuardian = $s->guardians->sortByDesc(fn ($gu) => (int) ($gu->pivot->is_primary ?? 0))->first();
            if ($primaryGuardian) {
                $withGuardian++;
            }

            $guardianName = $primaryGuardian ? trim($primaryGuardian->first_name . ' ' . $primaryGuardian->last_name) : '—';
            $guardianPhone = $primaryGuardian?->phone ?: '—';

            $rows[] = [
                $idx + 1,
                trim($s->last_name . ', ' . $s->first_name),
                $s->admission_number ?: ('ID-' . $s->id),
                $displayGrade,
                $displayStream,
                $s->gender ? ucfirst($s->gender) : '—',
                $s->date_of_birth ? \Carbon\Carbon::parse($s->date_of_birth)->format('d/m/Y') : '—',
                $s->birth_entry_number ?: '—',
                $s->is_boarding ? 'Boarding' : 'Day',
                $guardianName,
                $guardianPhone,
            ];
        }

        $title = $missingGuardiansOnly
            ? 'Students Missing Guardian Contacts Report'
            : 'Student Listing Report';

        return [
            'title' => $title,
            'subtitle' => $this->filterSubtitle($filters),
            'metrics' => [
                ['label' => 'Total Students', 'value' => number_format(count($rows))],
                ['label' => 'Boys / Girls', 'value' => "{$boys} / {$girls}"],
                ['label' => 'Boarding / Day', 'value' => "{$boarders} / {$day}"],
                ['label' => 'With Guardian', 'value' => number_format($withGuardian)],
            ],
            'columns' => ['#', 'Student Name', 'Admission #', 'Form', 'Stream', 'Gender', 'DOB', 'Birth Entry #', 'Residency', 'Guardian', 'Guardian Phone'],
            'rows' => $rows,
        ];
    }

    private function buildFeeBalancesReport(int $schoolId, array $filters): array
    {
        $students = $this->loadFilteredStudents($schoolId, $filters);
        $studentIds = $students->pluck('id')->all();

        $invoiceTotals = empty($studentIds)
            ? collect()
            : DB::table('invoices')
                ->where('school_id', $schoolId)
                ->whereIn('student_id', $studentIds)
                ->where('status', '!=', 'cancelled')
                ->groupBy('student_id')
                ->selectRaw('student_id, SUM(total_amount) as billed, SUM(paid_amount) as paid, SUM(balance) as balance')
                ->get()
                ->keyBy('student_id');

        $rows = [];
        $totalBilled = 0.0;
        $totalPaid = 0.0;
        $totalBalance = 0.0;

        foreach ($students as $s) {
            $inv = $invoiceTotals->get($s->id);
            $billed = (float) ($inv->billed ?? 0);
            $paid = (float) ($inv->paid ?? 0);
            $bal = (float) ($inv->balance ?? 0);

            if ($bal <= 0.01) {
                continue;
            }

            $totalBilled += $billed;
            $totalPaid += $paid;
            $totalBalance += $bal;

            $enr = $s->currentEnrollment;
            $rawGrade = $enr?->class?->grade ?? $enr?->grade ?? $s->getRawOriginal('grade');
            $rawClass = $enr?->class?->name ?? $enr?->class_name ?? $s->getRawOriginal('class_name');
            $displayGrade = $this->classMapping->canonicalDisplayGrade($rawGrade ?: $rawClass) ?? ($rawGrade ?: '—');
            $displayStream = $this->classMapping->canonicalStreamName($rawClass) ?? ($rawClass ?: '—');
            $primaryGuardian = $s->guardians->sortByDesc(fn ($gu) => (int) ($gu->pivot->is_primary ?? 0))->first();

            $rows[] = [
                'sort_bal' => $bal,
                'data' => [
                    0,
                    trim($s->last_name . ', ' . $s->first_name),
                    $displayGrade . ' ' . $displayStream,
                    $s->is_boarding ? 'Boarding' : 'Day',
                    '$' . number_format($billed, 2),
                    '$' . number_format($paid, 2),
                    '$' . number_format($bal, 2),
                    $primaryGuardian?->phone ?: '—',
                ],
            ];
        }

        usort($rows, fn ($a, $b) => $b['sort_bal'] <=> $a['sort_bal']);
        $finalRows = [];
        foreach ($rows as $i => $r) {
            $r['data'][0] = $i + 1;
            $finalRows[] = $r['data'];
        }

        return [
            'title' => 'Student Fee Balances & Debtors Report',
            'subtitle' => $this->filterSubtitle($filters),
            'metrics' => [
                ['label' => 'Students Owing', 'value' => number_format(count($finalRows))],
                ['label' => 'Total Billed', 'value' => '$' . number_format($totalBilled, 2)],
                ['label' => 'Total Paid', 'value' => '$' . number_format($totalPaid, 2)],
                ['label' => 'Outstanding', 'value' => '$' . number_format($totalBalance, 2)],
            ],
            'columns' => ['#', 'Student Name', 'Class', 'Residency', 'Total Billed', 'Total Paid', 'Balance Owing', 'Guardian Phone'],
            'rows' => $finalRows,
        ];
    }

    private function buildEnrollmentSummaryReport(int $schoolId, array $filters): array
    {
        $students = $this->loadFilteredStudents($schoolId, $filters);
        $grouped = [];

        foreach ($students as $s) {
            $enr = $s->currentEnrollment;
            $rawGrade = $enr?->class?->grade ?? $enr?->grade ?? $s->getRawOriginal('grade');
            $rawClass = $enr?->class?->name ?? $enr?->class_name ?? $s->getRawOriginal('class_name');
            $g = $this->classMapping->canonicalDisplayGrade($rawGrade ?: $rawClass) ?? ($rawGrade ?: 'Unplaced');
            $st = $this->classMapping->canonicalStreamName($rawClass) ?? 'Unspecified';
            $key = "{$g} — {$st}";

            if (! isset($grouped[$key])) {
                $grouped[$key] = ['grade' => $g, 'stream' => $st, 'total' => 0, 'boys' => 0, 'girls' => 0, 'boarding' => 0, 'day' => 0, 'guardians' => 0];
            }

            $grouped[$key]['total']++;
            if (strtolower((string) $s->gender) === 'male') {
                $grouped[$key]['boys']++;
            } elseif (strtolower((string) $s->gender) === 'female') {
                $grouped[$key]['girls']++;
            }
            if ($s->is_boarding) {
                $grouped[$key]['boarding']++;
            } else {
                $grouped[$key]['day']++;
            }
            if ($s->guardians->isNotEmpty()) {
                $grouped[$key]['guardians']++;
            }
        }

        ksort($grouped);
        $rows = [];
        $idx = 1;
        foreach ($grouped as $item) {
            $rows[] = [
                $idx++,
                $item['grade'],
                $item['stream'],
                $item['total'],
                $item['boys'],
                $item['girls'],
                $item['boarding'],
                $item['day'],
                $item['guardians'],
            ];
        }

        return [
            'title' => 'School Enrollment Breakdown Report',
            'subtitle' => $this->filterSubtitle($filters),
            'metrics' => [
                ['label' => 'Active Students', 'value' => number_format($students->count())],
                ['label' => 'Classes / Streams', 'value' => number_format(count($rows))],
                ['label' => 'Boarders', 'value' => number_format($students->where('is_boarding', true)->count())],
                ['label' => 'Day Scholars', 'value' => number_format($students->where('is_boarding', false)->count())],
            ],
            'columns' => ['#', 'Form / Grade', 'Stream / Major', 'Total', 'Boys', 'Girls', 'Boarding', 'Day', 'With Guardian'],
            'rows' => $rows,
        ];
    }
}
