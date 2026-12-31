<?php

namespace App\Http\Controllers;

use App\Models\School;
use App\Models\User;
use App\Services\AIReportBuilderService;
use App\Services\PageGuideAIService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;

class PageGuideController extends Controller
{
    public function guide(
        Request $request,
        PageGuideAIService $guideService,
        AIReportBuilderService $reportBuilder,
    ): JsonResponse {
        $user = Auth::user();
        if (! $user) {
            abort(401);
        }

        $validated = $request->validate([
            'page_path' => ['required', 'string', 'max:255'],
            'page_title' => ['nullable', 'string', 'max:150'],
            'visible_actions' => ['nullable', 'array', 'max:25'],
            'visible_actions.*' => ['nullable', 'string', 'max:60'],
            'question' => ['nullable', 'string', 'max:400'],
        ]);

        $roles = method_exists($user, 'getRoleNames') ? $user->getRoleNames()->implode(', ') : 'User';
        $roleLabel = $roles !== '' ? ucwords(str_replace(['-', '_'], ' ', $roles)) : 'Staff Member';
        $permissions = method_exists($user, 'getAllPermissions')
            ? $user->getAllPermissions()->pluck('name')->values()->all()
            : [];
        $authorizedPages = $this->buildAuthorizedPages($user);
        $question = $validated['question'] ?? null;

        // If the user is requesting a live read-only report, build it strictly from real DB records
        $liveReport = null;
        if (filled($question)) {
            $school = $this->resolveSchool($user);
            $liveReport = $reportBuilder->detectAndBuild($user, $school, (string) $question);
        }

        $response = $guideService->guide(
            $validated['page_path'],
            (string) ($validated['page_title'] ?? ''),
            $roleLabel,
            (array) ($validated['visible_actions'] ?? []),
            $question,
            $permissions,
            $authorizedPages,
        );

        if (is_array($liveReport)) {
            if (! ($liveReport['authorized'] ?? false)) {
                $response['answer'] = (string) ($liveReport['message'] ?? 'You do not have permission to generate that report.');
            } else {
                $response['live_report'] = $liveReport;
                $response['answer'] = "I generated your live read-only \"{$liveReport['title']}\" ({$liveReport['subtitle']}) directly from the school database — {$liveReport['total_rows']} record(s) found. You can preview it below, open the branded printable/shareable report, or download the CSV file.";
            }
        }

        return response()->json($response);
    }

    /**
     * Render a clean, branded, print-ready & shareable read-only AI report.
     */
    public function showReport(string $token)
    {
        $user = Auth::user();
        if (! $user) {
            abort(401);
        }

        $report = Cache::get("ai_guide_report:{$token}");
        if (! is_array($report) || (int) ($report['user_id'] ?? 0) !== (int) $user->id) {
            abort(404, 'This report link has expired or belongs to another user. Please ask the AI Guide to generate a fresh report.');
        }

        $school = School::find($report['school_id'] ?? null);

        return view('assistant.report', [
            'report' => $report,
            'school' => $school,
            'csvUrl' => route('assistant.report.csv', ['token' => $token]),
        ]);
    }

    /**
     * Stream the cached read-only AI report as a UTF-8 CSV file for Excel / sharing.
     */
    public function downloadReportCsv(string $token)
    {
        $user = Auth::user();
        if (! $user) {
            abort(401);
        }

        $report = Cache::get("ai_guide_report:{$token}");
        if (! is_array($report) || (int) ($report['user_id'] ?? 0) !== (int) $user->id) {
            abort(404, 'This report link has expired or belongs to another user.');
        }

        $slug = preg_replace('/[^a-z0-9]+/i', '_', strtolower((string) ($report['title'] ?? 'report')));
        $filename = trim($slug, '_') . '_' . date('Ymd_Hi') . '.csv';

        return response()->streamDownload(function () use ($report) {
            $out = fopen('php://output', 'w');
            // UTF-8 BOM so Excel opens cleanly
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, (array) ($report['columns'] ?? []));
            foreach ((array) ($report['rows'] ?? []) as $row) {
                fputcsv($out, (array) $row);
            }
            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function resolveSchool(User $user): ?School
    {
        if ($user->school) {
            return $user->school;
        }
        if (method_exists($user, 'hasRole') && $user->hasRole('super-admin')) {
            return School::first();
        }

        return null;
    }

    /**
     * Build a server-verified catalog of pages that ONLY the logged-in user is permitted to access.
     *
     * @return array<int, array{key: string, label: string, url: string, description: string}>
     */
    private function buildAuthorizedPages(User $user): array
    {
        $isSuper = method_exists($user, 'hasRole') && $user->hasRole('super-admin');

        $catalog = [
            [
                'key' => 'students',
                'label' => 'Student Management',
                'route' => 'admin.students.index',
                'params' => [],
                'permissions' => ['students.view'],
                'roles' => ['admin', 'school-admin', 'headmaster', 'deputy-headmaster', 'registrar', 'accounts-clerk', 'bursar'],
                'description' => 'Search, filter by Form & Stream/Major, edit student profiles, add guardians, and check residency.',
            ],
            [
                'key' => 'hardcopy_reconciliation',
                'label' => 'Hardcopy Register Reconciliation',
                'route' => 'admin.student-reconciliation.hardcopy',
                'params' => [],
                'permissions' => ['student-reconciliation.view'],
                'roles' => ['admin', 'school-admin', 'headmaster', 'deputy-headmaster', 'registrar'],
                'description' => 'Tick students from paper class registers, use Shona phonetic search, upload DOB/Gender/Guardian CSVs, and manage Holding Area.',
            ],
            [
                'key' => 'holding_area',
                'label' => 'Unreconciled Holding Area',
                'route' => 'admin.student-reconciliation.hardcopy',
                'params' => ['view' => 'holding'],
                'permissions' => ['student-reconciliation.view'],
                'roles' => ['admin', 'school-admin', 'headmaster', 'deputy-headmaster', 'registrar'],
                'description' => 'Review, reallocate, deactivate, archive, or delete unreconciled students parked in Holding.',
            ],
            [
                'key' => 'guardians',
                'label' => 'Parents & Guardians Directory',
                'route' => 'admin.guardians.index',
                'params' => [],
                'permissions' => ['students.view'],
                'roles' => ['admin', 'school-admin', 'headmaster', 'deputy-headmaster', 'registrar', 'accounts-clerk', 'bursar'],
                'description' => 'Search parents directly by name or mobile number, update contact details, and reset Parent App access.',
            ],
            [
                'key' => 'invoices',
                'label' => 'Invoices & Payments',
                'route' => 'admin.invoices.index',
                'params' => [],
                'permissions' => ['invoices.view'],
                'roles' => ['admin', 'school-admin', 'bursar', 'accounts-clerk', 'headmaster'],
                'description' => 'Create, edit, auto-generate term invoices, record fee payments, print statements, and send reminders.',
            ],
            [
                'key' => 'finance_health',
                'label' => 'Finance Health Check',
                'route' => 'admin.finance.health-check',
                'params' => [],
                'permissions' => ['invoices.view', 'finance.view'],
                'roles' => ['admin', 'school-admin', 'bursar', 'accounts-clerk', 'headmaster'],
                'description' => 'Spot unallocated advance credits, balance mismatches, unmatched bank credits, and missing term invoices.',
            ],
            [
                'key' => 'bank_allocation',
                'label' => 'Bank Statement Student Allocation',
                'route' => 'admin.bank-reconciliations.student-payment-allocation',
                'params' => [],
                'permissions' => ['finance.view', 'invoices.view'],
                'roles' => ['admin', 'school-admin', 'bursar', 'accounts-clerk'],
                'description' => 'Match bank statement deposits to students and allocate payments to invoices.',
            ],
            [
                'key' => 'year_end',
                'label' => 'Year-End Promotions & Rollover',
                'route' => 'admin.year-end.index',
                'params' => [],
                'permissions' => ['students.edit'],
                'roles' => ['admin', 'school-admin', 'headmaster', 'deputy-headmaster'],
                'description' => 'Promote students to the next academic year, manage Form 4/Upper 6 clearance, and generate Term 1 invoices.',
            ],
            [
                'key' => 'app_access',
                'label' => 'Parent & Teacher App QR Codes',
                'route' => 'admin.app-access.index',
                'params' => [],
                'permissions' => ['students.view'],
                'roles' => ['admin', 'school-admin', 'headmaster', 'deputy-headmaster'],
                'description' => 'Download and print Parent & Teacher Mobile App install links and QR codes.',
            ],
            [
                'key' => 'headmaster_dashboard',
                'label' => 'Headmaster Dashboard',
                'route' => 'admin.dashboard.headmaster',
                'params' => [],
                'permissions' => ['dashboard.headmaster'],
                'roles' => ['headmaster', 'admin'],
                'description' => 'Executive school overview, enrollment by class/stream/gender, staff counts, and bank balances.',
            ],
            [
                'key' => 'deputy_dashboard',
                'label' => 'Deputy Headmaster Dashboard',
                'route' => 'admin.dashboard.deputy-headmaster',
                'params' => [],
                'permissions' => ['dashboard.deputy-headmaster'],
                'roles' => ['deputy-headmaster', 'headmaster', 'admin'],
                'description' => 'Academic overview, enrollment distribution, streams aggregate, and teacher directory.',
            ],
            [
                'key' => 'accounts_clerk_dashboard',
                'label' => 'Accounts Clerk Dashboard',
                'route' => 'admin.dashboard.accounts-clerk',
                'params' => [],
                'permissions' => ['dashboard.accounts-clerk'],
                'roles' => ['accounts-clerk', 'bursar', 'admin'],
                'description' => 'Daily fee collections, receipts, outstanding balances, and billing shortcuts.',
            ],
            [
                'key' => 'parent_portal',
                'label' => 'Parent Portal Dashboard',
                'route' => 'parent.dashboard',
                'params' => [],
                'permissions' => [],
                'roles' => ['parent'],
                'description' => 'View your children, fee balances, downloadable fee statements, and published results.',
            ],
            [
                'key' => 'teacher_portal',
                'label' => 'Teacher Portal Dashboard',
                'route' => 'teacher.dashboard',
                'params' => [],
                'permissions' => [],
                'roles' => ['teacher'],
                'description' => 'View assigned classes, weekly timetable, schemes of work, and enter end-of-term marks.',
            ],
        ];

        $allowed = [];
        foreach ($catalog as $item) {
            if (! Route::has($item['route'])) {
                continue;
            }

            $permitted = false;
            if ($isSuper && ! in_array($item['key'], ['parent_portal', 'teacher_portal'], true)) {
                $permitted = true;
            } else {
                foreach ($item['permissions'] as $perm) {
                    if (method_exists($user, 'can') && $user->can($perm)) {
                        $permitted = true;
                        break;
                    }
                }
                if (! $permitted && ! empty($item['roles']) && method_exists($user, 'hasAnyRole') && $user->hasAnyRole($item['roles'])) {
                    $permitted = true;
                }
            }

            if ($permitted) {
                $allowed[] = [
                    'key' => $item['key'],
                    'label' => $item['label'],
                    'url' => route($item['route'], $item['params']),
                    'description' => $item['description'],
                ];
            }
        }

        return $allowed;
    }
}
