<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Bill;
use App\Models\Cashbook;
use App\Models\Account;
use App\Models\Project;
use App\Models\SchemeOfWork;
use App\Models\Teacher;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function headmaster()
    {
        $user = Auth::user();
        $school = $user?->school ?: ($user?->hasRole('super-admin') ? \App\Models\School::first() : null);

        if (!$school) {
            abort(403);
        }

        $projects = Project::where('school_id', $school->id)->get();

        $pendingRequisitions = \App\Models\ProcurementRequisition::with(['requester', 'department'])
            ->withCount('items')
            ->where('school_id', $school->id)
            ->whereIn('status', ['submitted', 'on_hold'])
            ->latest('submitted_at')
            ->limit(10)
            ->get();

        // Get statistics for headmaster dashboard (single source of truth: Student::operationalActive)
        $stats = [
            'total_students' => \App\Models\Student::operationalActive($school->id)->count(),
            'total_teachers' => $school->teachers()->count(),
            'total_classes' => $school->classes()->count(),
            'total_subjects' => $school->subjects()->count(),
            'pending_enrollments' => $school->enrollments()->where('status', 'pending')->count(),
            'today_attendance' => $school->attendances()->whereDate('attendance_date', now()->toDateString())->count(),
            'total_fees_collected' => $school->payments()->sum('amount'),
            'pending_procurement' => \App\Models\ProcurementRequisition::where('school_id', $school->id)->whereIn('status', ['submitted', 'on_hold'])->count(),
            'projects' => [
                'active' => $projects->whereIn('status', ['active', 'in_progress', 'approved'])->count(),
                'pending' => $projects->where('status', 'pending')->count(),
                'total_budget' => (float) $projects->sum('budget_amount'),
                'total_spent' => (float) $projects->sum('total_spent'),
                'completed_this_month' => $projects->where('status', 'completed')->where('updated_at', '>=', now()->startOfMonth())->count(),
                'overdue' => $projects->where('status', '!=', 'completed')->whereNotNull('end_date')->where('end_date', '<', now())->count(),
            ],
        ];

        // Schemes of work stats
        $schemesStats = [
            'total' => SchemeOfWork::where('school_id', $school->id)->count(),
            'submitted' => SchemeOfWork::where('school_id', $school->id)->where('status', 'submitted')->count(),
            'approved' => SchemeOfWork::where('school_id', $school->id)->where('status', 'approved')->count(),
        ];

        $recentSubmittedSchemes = SchemeOfWork::with(['teacher', 'subject', 'schoolClass'])
            ->where('school_id', $school->id)
            ->where('status', 'submitted')
            ->latest()
            ->limit(5)
            ->get();

        $reportService = app(\App\Services\LeadershipDashboardReportService::class);
        $enrollmentReport = $reportService->getEnrollmentReport($school);
        $teachersReport = $reportService->getTeachersReport($school);
        $employeesReport = $reportService->getEmployeesReport($school);
        $bankBalanceSummary = $reportService->getBankBalanceSummary($school);

        return view('admin.dashboard.headmaster', compact(
            'stats',
            'schemesStats',
            'recentSubmittedSchemes',
            'pendingRequisitions',
            'enrollmentReport',
            'teachersReport',
            'employeesReport',
            'bankBalanceSummary'
        ));
    }

    public function deputyHeadmaster()
    {
        $user = Auth::user();
        $school = $user?->school ?: ($user?->hasRole('super-admin') ? \App\Models\School::first() : null);

        if (!$school) {
            abort(403);
        }

        $projects = Project::where('school_id', $school->id)->get();

        // Get statistics for deputy headmaster dashboard
        $stats = [
            'academic_performance' => [
                'average_grade' => '75%',
                'pass_rate' => '92%',
                'top_performers' => 15,
            ],
            'teacher_performance' => [
                'total_teachers' => $school->teachers()->count(),
                'active_teachers' => $school->teachers()->where('status', true)->count(),
                'pending_evaluations' => 5,
            ],
            'curriculum_status' => [
                'total_subjects' => $school->subjects()->count(),
                'active_curriculum' => 1,
                'pending_updates' => 3,
            ],
            'discipline_cases' => [
                'total_cases' => 12,
                'resolved_cases' => 8,
                'pending_cases' => 4,
            ],
            'projects' => [
                'academic_active' => $projects->where('category', 'academic')->whereIn('status', ['active', 'in_progress', 'approved'])->count(),
                'academic_completed' => $projects->where('category', 'academic')->where('status', 'completed')->count(),
                'academic_total' => $projects->where('category', 'academic')->count(),
                'infrastructure_active' => $projects->where('category', 'infrastructure')->whereIn('status', ['active', 'in_progress', 'approved'])->count(),
                'infrastructure_budget' => (float) $projects->where('category', 'infrastructure')->sum('budget_amount'),
                'infrastructure_spent' => (float) $projects->where('category', 'infrastructure')->sum('total_spent'),
            ],
        ];

        // Schemes of work stats
        $schemesStats = [
            'total' => SchemeOfWork::where('school_id', $school->id)->count(),
            'submitted' => SchemeOfWork::where('school_id', $school->id)->where('status', 'submitted')->count(),
            'approved' => SchemeOfWork::where('school_id', $school->id)->where('status', 'approved')->count(),
        ];

        $recentSubmittedSchemes = SchemeOfWork::with(['teacher', 'subject', 'schoolClass'])
            ->where('school_id', $school->id)
            ->where('status', 'submitted')
            ->latest()
            ->limit(5)
            ->get();

        $approvedChairRequisitions = \App\Models\ProcurementRequisition::with(['requester', 'department'])
            ->withCount('items')
            ->where('school_id', $school->id)
            ->where('status', 'approved')
            ->whereDoesntHave('purchaseOrder')
            ->latest('updated_at')
            ->limit(10)
            ->get();

        $pendingApprovalRequisitions = \App\Models\ProcurementRequisition::with(['requester', 'department'])
            ->withCount('items')
            ->where('school_id', $school->id)
            ->whereIn('status', ['submitted', 'on_hold'])
            ->latest('submitted_at')
            ->limit(10)
            ->get();

        $reportService = app(\App\Services\LeadershipDashboardReportService::class);
        $enrollmentReport = $reportService->getEnrollmentReport($school);
        $teachersReport = $reportService->getTeachersReport($school);
        $employeesReport = $reportService->getEmployeesReport($school);
        $bankBalanceSummary = $reportService->getBankBalanceSummary($school);

        return view('admin.dashboard.deputy-headmaster', compact(
            'stats',
            'schemesStats',
            'recentSubmittedSchemes',
            'approvedChairRequisitions',
            'pendingApprovalRequisitions',
            'enrollmentReport',
            'teachersReport',
            'employeesReport',
            'bankBalanceSummary'
        ));
    }

    public function drilldown(Request $request)
    {
        $user = Auth::user();
        $school = $user?->school ?: ($user?->hasRole('super-admin') ? \App\Models\School::first() : null);

        if (!$school) {
            return response()->json(['success' => false, 'message' => 'School context not found.'], 403);
        }

        $type = (string) $request->input('type');
        $reportService = app(\App\Services\LeadershipDashboardReportService::class);
        $data = $reportService->getDrilldownData($school, $type, $request->all());

        return response()->json($data);
    }

    public function accountsClerk()
    {
        $user = Auth::user();
        $school = $user?->school ?: ($user?->hasRole('super-admin') ? \App\Models\School::first() : null);

        if (!$school) {
            abort(403);
        }

        // Get real data from the system using lightweight SQL aggregates (no full-table model hydration)
        $currentDate = now();
        $startOfMonth = $currentDate->copy()->startOfMonth();
        $startOfDay = $currentDate->copy()->startOfDay();

        $totalRevenue = (float) Invoice::where('school_id', $school->id)
            ->where('status', '!=', 'cancelled')
            ->where(function ($q) use ($startOfMonth) {
                $q->where('issued_at', '>=', $startOfMonth)
                  ->orWhere('created_at', '>=', $startOfMonth);
            })
            ->sum('total_amount');
        if ($totalRevenue == 0) {
            $totalRevenue = (float) Invoice::where('school_id', $school->id)
                ->where('status', '!=', 'cancelled')
                ->sum('total_amount');
        }

        $totalExpenses = (float) Bill::where('school_id', $school->id)
            ->where(function ($q) use ($startOfMonth) {
                $q->where('bill_date', '>=', $startOfMonth)
                  ->orWhere('created_at', '>=', $startOfMonth);
            })
            ->sum('total_amount');
        if ($totalExpenses == 0) {
            $totalExpenses = (float) Bill::where('school_id', $school->id)->sum('total_amount');
        }

        $netIncome = $totalRevenue - $totalExpenses;

        // Accounts receivable
        $outstandingBalance = (float) Invoice::where('school_id', $school->id)
            ->whereNotIn('status', ['paid', 'cancelled'])
            ->sum('balance');

        $collectedFees = (float) Payment::where('school_id', $school->id)
            ->where('paid_at', '>=', $startOfMonth)
            ->sum('amount');
        if ($collectedFees == 0) {
            $collectedFees = (float) Payment::where('school_id', $school->id)->sum('amount');
        }

        $totalFees = (float) Invoice::where('school_id', $school->id)
            ->where('status', '!=', 'cancelled')
            ->sum('total_amount');
        $collectionRate = $totalFees > 0 ? round(($collectedFees / $totalFees) * 100, 1) : 0;

        // Aging breakdown
        $over30Days = (float) Invoice::where('school_id', $school->id)
            ->whereNotIn('status', ['paid', 'cancelled'])
            ->where('due_date', '<', $currentDate->copy()->subDays(30))
            ->sum('balance');

        $over60Days = (float) Invoice::where('school_id', $school->id)
            ->whereNotIn('status', ['paid', 'cancelled'])
            ->where('due_date', '<', $currentDate->copy()->subDays(60))
            ->sum('balance');

        $over90Days = (float) Invoice::where('school_id', $school->id)
            ->whereNotIn('status', ['paid', 'cancelled'])
            ->where('due_date', '<', $currentDate->copy()->subDays(90))
            ->sum('balance');

        // Today's transactions
        $paymentsToday = Payment::where('school_id', $school->id)
            ->where('paid_at', '>=', $startOfDay)
            ->count();
        $invoicesToday = Invoice::where('school_id', $school->id)
            ->where('status', '!=', 'cancelled')
            ->where(function ($q) use ($startOfDay) {
                $q->where('issued_at', '>=', $startOfDay)
                  ->orWhere('created_at', '>=', $startOfDay);
            })
            ->count();
        $receiptsToday = Cashbook::where('school_id', $school->id)
            ->where('transaction_date', '>=', $startOfDay)
            ->count();

        // Get statistics for accounts clerk dashboard
        $stats = [
            'financial_overview' => [
                'total_revenue' => $totalRevenue,
                'total_expenses' => $totalExpenses,
                'net_income' => $netIncome,
            ],
            'fee_collection' => [
                'total_fees' => $totalFees,
                'collected_fees' => $collectedFees,
                'outstanding_fees' => $outstandingBalance,
                'collection_rate' => $collectionRate . '%',
            ],
            'recent_transactions' => [
                'payments_today' => $paymentsToday,
                'invoices_today' => $invoicesToday,
                'receipts_today' => $receiptsToday,
            ],
            'accounts_receivable' => [
                'total_arrears' => $outstandingBalance,
                'over_30_days' => $over30Days,
                'over_60_days' => $over60Days,
                'over_90_days' => $over90Days,
            ],
        ];

        return view('admin.dashboard.accounts-clerk', compact('stats'));
    }

    public function bursar()
    {
        $user = Auth::user();
        $school = $user?->school ?: ($user?->hasRole('super-admin') ? \App\Models\School::first() : null);

        if (!$school) {
            abort(403);
        }

        // Auto-sync unposted financial transactions into General Ledger
        try {
            app(\App\Services\AccountingService::class)->syncExistingTransactions($school);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning("Bursar dashboard accounting sync: " . $e->getMessage());
        }

        // Get real data from the system using lightweight SQL aggregates (no full-table model hydration)
        $currentDate = now();
        $startOfMonth = $currentDate->copy()->startOfMonth();
        $startOfDay = $currentDate->copy()->startOfDay();

        $currentMonthInvoicesExist = Invoice::where('school_id', $school->id)
            ->where('status', '!=', 'cancelled')
            ->where(function ($q) use ($startOfMonth) {
                $q->where('issued_at', '>=', $startOfMonth)
                  ->orWhere('created_at', '>=', $startOfMonth);
            })
            ->exists();

        $totalRevenue = $currentMonthInvoicesExist
            ? (float) Invoice::where('school_id', $school->id)
                ->where('status', '!=', 'cancelled')
                ->where(function ($q) use ($startOfMonth) {
                    $q->where('issued_at', '>=', $startOfMonth)
                      ->orWhere('created_at', '>=', $startOfMonth);
                })
                ->sum('total_amount')
            : (float) Invoice::where('school_id', $school->id)
                ->where('status', '!=', 'cancelled')
                ->sum('total_amount');

        $currentMonthBillsQuery = Bill::where('school_id', $school->id)
            ->where(function ($q) use ($startOfMonth) {
                $q->where('bill_date', '>=', $startOfMonth)
                  ->orWhere('created_at', '>=', $startOfMonth);
            });
        $currentMonthBillsExist = (clone $currentMonthBillsQuery)->exists();
        $currentBillsTotal = (float) (clone $currentMonthBillsQuery)->sum('total_amount');
        $currentBillsPendingCount = (clone $currentMonthBillsQuery)->where('status', 'pending')->count();
        $currentBillsApprovedCount = (clone $currentMonthBillsQuery)->where('status', 'approved')->count();

        $totalExpenses = $currentBillsTotal > 0
            ? $currentBillsTotal
            : (float) Bill::where('school_id', $school->id)->sum('total_amount');

        $todayPaymentsCount = Payment::where('school_id', $school->id)->where('paid_at', '>=', $startOfDay)->count();
        $todayPaymentsSum = (float) Payment::where('school_id', $school->id)->where('paid_at', '>=', $startOfDay)->sum('amount');
        $todayInvoicesQuery = Invoice::where('school_id', $school->id)
            ->where('status', '!=', 'cancelled')
            ->where(function ($q) use ($startOfDay) {
                $q->where('issued_at', '>=', $startOfDay)
                  ->orWhere('created_at', '>=', $startOfDay);
            });
        $todayInvoicesCount = (clone $todayInvoicesQuery)->count();
        $todayInvoicesSum = (float) (clone $todayInvoicesQuery)->sum('total_amount');

        $netIncome = $totalRevenue - $totalExpenses;
        $profitMargin = $totalRevenue > 0 ? ($netIncome / $totalRevenue) * 100 : 0;

        // Get cashbook balances (independent queries so filters never leak across clones)
        $cashbookBalance = (float) (Cashbook::where('school_id', $school->id)->orderBy('transaction_date', 'desc')->orderBy('created_at', 'desc')->value('balance_after') ?? 0);
        $openingBalance = (float) (Cashbook::where('school_id', $school->id)->where('transaction_date', '<', $startOfMonth)->orderBy('transaction_date', 'desc')->value('balance_after') ?? 0);
        $cashInflows = (float) Cashbook::where('school_id', $school->id)->where('transaction_type', 'income')->where('transaction_date', '>=', $startOfMonth)->sum('amount');
        $cashOutflows = (float) Cashbook::where('school_id', $school->id)->where('transaction_type', 'expense')->where('transaction_date', '>=', $startOfMonth)->sum('amount');
        $receiptsTodayBursar = Cashbook::where('school_id', $school->id)->where('transaction_date', '>=', $startOfDay)->count();
        $netCashFlow = $cashInflows - $cashOutflows;

        // Get accounts receivable
        $outstandingBalance = (float) Invoice::where('school_id', $school->id)->whereNotIn('status', ['paid', 'cancelled'])->sum('balance');
        $currentAr = (float) Invoice::where('school_id', $school->id)->whereNotIn('status', ['paid', 'cancelled'])->where('due_date', '>=', $currentDate)->sum('balance');
        $over30Days = (float) Invoice::where('school_id', $school->id)->whereNotIn('status', ['paid', 'cancelled'])->where('due_date', '<', $currentDate->copy()->subDays(30))->sum('balance');
        $over60Days = (float) Invoice::where('school_id', $school->id)->whereNotIn('status', ['paid', 'cancelled'])->where('due_date', '<', $currentDate->copy()->subDays(60))->sum('balance');
        $over90Days = (float) Invoice::where('school_id', $school->id)->whereNotIn('status', ['paid', 'cancelled'])->where('due_date', '<', $currentDate->copy()->subDays(90))->sum('balance');

        $collectionRate = $totalRevenue > 0 ? (max(0, $totalRevenue - $outstandingBalance) / $totalRevenue) * 100 : 0;

        // Get accounts payable
        $totalPayables = (float) Bill::where('school_id', $school->id)->where('status', '!=', 'paid')->sum('balance');
        $currentPayables = (float) Bill::where('school_id', $school->id)->where('status', '!=', 'paid')->where('due_date', '>=', $currentDate)->sum('balance');
        $payablesOver30Days = (float) Bill::where('school_id', $school->id)->where('status', '!=', 'paid')->where('due_date', '<', $currentDate->copy()->subDays(30))->sum('balance');
        $payablesOver60Days = (float) Bill::where('school_id', $school->id)->where('status', '!=', 'paid')->where('due_date', '<', $currentDate->copy()->subDays(60))->sum('balance');

        // Get bank accounts
        $bankAccounts = Account::where('school_id', $school->id)
            ->whereIn('type', ['asset'])
            ->where('is_active', true)
            ->get(['id', 'code', 'current_balance']);

        $totalBankBalance = (float) $bankAccounts->sum('current_balance');
        $mainAccount = (float) ($bankAccounts->where('code', '1301')->first()?->current_balance ?? 0);
        $savingsAccount = (float) ($bankAccounts->where('code', '1302')->first()?->current_balance ?? 0);

        // Get project data
        $activeProjects = Project::where('school_id', $school->id)
            ->whereIn('status', ['approved', 'in_progress'])
            ->get(['id', 'budget_amount', 'total_spent']);
        $totalProjectBudget = (float) $activeProjects->sum('budget_amount');
        $totalProjectSpent = (float) $activeProjects->sum('total_spent');

        // Calculate financial ratios safely
        $currentAssets = max($cashbookBalance, $totalBankBalance);
        $currentRatio = $totalPayables > 0 ? round($currentAssets / $totalPayables, 2) : 0;

        // Detailed Revenue Streams Calculation via single grouped SQL query (no N+1/OOM)
        $revItemsQuery = DB::table('invoice_items')
            ->join('invoices', 'invoice_items.invoice_id', '=', 'invoices.id')
            ->where('invoices.school_id', $school->id)
            ->where('invoices.status', '!=', 'cancelled');
        if ($currentMonthInvoicesExist) {
            $revItemsQuery->where(function ($q) use ($startOfMonth) {
                $q->where('invoices.issued_at', '>=', $startOfMonth)
                  ->orWhere('invoices.created_at', '>=', $startOfMonth);
            });
        }
        $revRows = $revItemsQuery
            ->selectRaw('LOWER(COALESCE(invoice_items.category, "")) as cat, LOWER(COALESCE(invoice_items.description, "")) as descr, SUM(invoice_items.line_total) as total')
            ->groupBy('cat', 'descr')
            ->get();

        $tuitionTotal = 0.0;
        $boardingTotal = 0.0;
        $extraCurricularTotal = 0.0;
        $donationsTotal = 0.0;
        $investmentsTotal = 0.0;
        foreach ($revRows as $row) {
            $cat = (string) $row->cat;
            $desc = (string) $row->descr;
            $amt = (float) $row->total;
            if (str_contains($cat, 'tuition') || str_contains($desc, 'tuition') || in_array($cat, ['fees', 'fee', 'tuition_fee', ''], true)) {
                $tuitionTotal += $amt;
            }
            if (str_contains($cat, 'boarding') || str_contains($desc, 'boarding') || str_contains($desc, 'hostel')) {
                $boardingTotal += $amt;
            }
            if (str_contains($cat, 'transport') || str_contains($cat, 'exam') || str_contains($cat, 'extra') || str_contains($desc, 'sport') || str_contains($desc, 'club')) {
                $extraCurricularTotal += $amt;
            }
            if (str_contains($cat, 'donation') || str_contains($cat, 'grant')) {
                $donationsTotal += $amt;
            }
            if (str_contains($cat, 'book') || str_contains($cat, 'uniform') || str_contains($cat, 'kiosk') || str_contains($cat, 'canteen') || str_contains($cat, 'levy') || str_contains($desc, 'levy')) {
                $investmentsTotal += $amt;
            }
        }

        // Fallback: If items were not itemized, assign entire revenue to Tuition Fees
        if ($tuitionTotal == 0 && $boardingTotal == 0 && $extraCurricularTotal == 0 && $donationsTotal == 0 && $investmentsTotal == 0 && $totalRevenue > 0) {
            $tuitionTotal = $totalRevenue;
        }

        // Detailed Expense Breakdown Calculation via single grouped SQL query
        $billItemsQuery = DB::table('bill_items')
            ->join('bills', 'bill_items.bill_id', '=', 'bills.id')
            ->where('bills.school_id', $school->id);
        if ($currentMonthBillsExist) {
            $billItemsQuery->where(function ($q) use ($startOfMonth) {
                $q->where('bills.bill_date', '>=', $startOfMonth)
                  ->orWhere('bills.created_at', '>=', $startOfMonth);
            });
        }
        $billRows = $billItemsQuery
            ->selectRaw('LOWER(COALESCE(bill_items.category, "")) as cat, SUM(bill_items.line_total) as total')
            ->groupBy('cat')
            ->get();

        $salariesExpense = 0.0;
        $operationsExpense = 0.0;
        $maintenanceExpense = 0.0;
        $utilitiesExpense = 0.0;
        $suppliesExpense = 0.0;
        $otherExpense = 0.0;
        foreach ($billRows as $row) {
            $cat = (string) $row->cat;
            $amt = (float) $row->total;
            if (str_contains($cat, 'salary') || str_contains($cat, 'wage') || str_contains($cat, 'payroll')) {
                $salariesExpense += $amt;
            }
            if (str_contains($cat, 'operation') || str_contains($cat, 'rent') || str_contains($cat, 'service')) {
                $operationsExpense += $amt;
            }
            if (str_contains($cat, 'maintain') || str_contains($cat, 'repair')) {
                $maintenanceExpense += $amt;
            }
            if (str_contains($cat, 'utilit') || str_contains($cat, 'electric') || str_contains($cat, 'water') || str_contains($cat, 'internet')) {
                $utilitiesExpense += $amt;
            }
            if (str_contains($cat, 'supply') || str_contains($cat, 'material') || str_contains($cat, 'stationery')) {
                $suppliesExpense += $amt;
            }
            if (! in_array($cat, ['salary', 'salaries', 'operations', 'maintenance', 'utilities', 'supplies'], true)) {
                $otherExpense += $amt;
            }
        }

        if ($salariesExpense == 0 && $operationsExpense == 0 && $maintenanceExpense == 0 && $utilitiesExpense == 0 && $suppliesExpense == 0 && $otherExpense == 0 && $totalExpenses > 0) {
            $operationsExpense = $totalExpenses;
        }

        // Get comprehensive statistics for bursar dashboard
        $stats = [
            // Financial Overview
            'financial_overview' => [
                'total_revenue' => $totalRevenue,
                'total_expenses' => $totalExpenses,
                'net_income' => $netIncome,
                'profit_margin' => round($profitMargin, 1) . '%',
                'revenue_growth' => '+12%',
                'expense_growth' => '+8%',
            ],
            
            // Budget Management
            'budget_management' => [
                'annual_budget' => $totalProjectBudget,
                'budget_used' => $totalProjectSpent,
                'budget_remaining' => $totalProjectBudget - $totalProjectSpent,
                'utilization_rate' => $totalProjectBudget > 0 ? round(($totalProjectSpent / $totalProjectBudget) * 100, 1) . '%' : '0%',
                'budget_variance' => $totalProjectBudget > 0 ? round((($totalProjectBudget - $totalProjectSpent) / $totalProjectBudget) * 100, 1) . '%' : '0%',
            ],
            
            // Cash Flow Management
            'cash_flow' => [
                'opening_balance' => $openingBalance,
                'cash_inflows' => $cashInflows,
                'cash_outflows' => $cashOutflows,
                'closing_balance' => $cashbookBalance,
                'net_cash_flow' => $netCashFlow,
            ],
            
            // Expense Tracking
            'expense_tracking' => [
                'total_expenses' => $totalExpenses,
                'salaries' => $salariesExpense,
                'operations' => $operationsExpense,
                'maintenance' => $maintenanceExpense,
                'utilities' => $utilitiesExpense,
                'supplies' => $suppliesExpense,
                'other_expenses' => $otherExpense,
            ],
            
            // Revenue Streams
            'revenue_streams' => [
                'tuition_fees' => $tuitionTotal,
                'boarding_fees' => $boardingTotal,
                'extra_curricular' => $extraCurricularTotal,
                'donations' => $donationsTotal,
                'investments' => $investmentsTotal,
            ],
            
            // Accounts Receivable
            'accounts_receivable' => [
                'total_arrears' => $outstandingBalance,
                'current' => $currentAr,
                'over_30_days' => $over30Days,
                'over_60_days' => $over60Days,
                'over_90_days' => $over90Days,
                'collection_rate' => round($collectionRate, 1) . '%',
            ],
            
            // Accounts Payable
            'accounts_payable' => [
                'total_payables' => $totalPayables,
                'current' => $currentPayables,
                'over_30_days' => $payablesOver30Days,
                'over_60_days' => $payablesOver60Days,
            ],
            
            // Bank Accounts
            'bank_accounts' => [
                'total_balance' => $totalBankBalance,
                'main_account' => $mainAccount,
                'savings_account' => $savingsAccount,
                'pending_deposits' => 0,
                'pending_withdrawals' => 0,
            ],
            
            // Procurement Status
            'procurement_status' => [
                'pending_requests' => $currentBillsPendingCount,
                'approved_requests' => $currentBillsApprovedCount,
                'total_value' => $currentBillsTotal,
                'monthly_spend' => $totalExpenses,
            ],
            
            // Financial Health
            'financial_health' => [
                'cash_balance' => $cashbookBalance,
                'bank_balance' => $totalBankBalance,
                'investments' => 0,
                'liabilities' => $totalPayables,
                'current_ratio' => $currentRatio,
                'debt_to_equity' => 0,
            ],
            
            // Recent Transactions
            'recent_transactions' => [
                'payments_today' => $todayPaymentsCount,
                'invoices_today' => $todayInvoicesCount,
                'receipts_today' => $receiptsTodayBursar,
                'total_transactions_today' => $todayPaymentsCount + $todayInvoicesCount,
                'transaction_value_today' => $todayPaymentsSum + $todayInvoicesSum,
            ],
            
            // Tax & Compliance
            'tax_compliance' => [
                'vat_collected' => 0,
                'vat_payable' => 0,
                'payroll_tax' => 0,
                'corporate_tax' => 0,
                'compliance_status' => 'Good',
            ],
            
            // Monthly Performance
            'monthly_performance' => [
                'current_month' => $currentDate->format('F Y'),
                'revenue_vs_budget' => 100,
                'expenses_vs_budget' => 100,
                'profit_margin' => round($profitMargin, 1),
                'cash_flow_positive' => $netCashFlow >= 0,
            ],
        ];

        return view('admin.dashboard.bursar', compact('stats'));
    }

    public function procurementOfficer()
    {
        $user = Auth::user();
        $school = $user?->school ?: ($user?->hasRole('super-admin') ? \App\Models\School::first() : null);

        if (!$school) {
            abort(403);
        }

        $schoolId = (int) $school->id;
        $monthStart = now()->startOfMonth();
        $currentYear = (int) now()->year;

        // 1. Real Procurement Requisitions
        $totalRequests = 0;
        $pendingApproval = 0;
        $inProgress = 0;
        $completed = 0;
        if (\Illuminate\Support\Facades\Schema::hasTable('procurement_requisitions')) {
            $reqBase = DB::table('procurement_requisitions')->where('school_id', $schoolId);
            $totalRequests = (clone $reqBase)->count();
            $pendingApproval = (clone $reqBase)->whereIn('status', ['draft', 'submitted', 'pending', 'pending_approval', 'under_review'])->count();
            $inProgress = (clone $reqBase)->whereIn('status', ['approved', 'in_progress', 'rfq_sent', 'ordered', 'partially_received'])->count();
            $completed = (clone $reqBase)->whereIn('status', ['completed', 'received', 'closed', 'fulfilled'])->count();
        }

        // 2. Real Vendors
        $totalVendors = 0;
        $activeVendors = 0;
        $newVendors = 0;
        $inactiveVendors = 0;
        if (\Illuminate\Support\Facades\Schema::hasTable('vendors')) {
            $vendorBase = DB::table('vendors')->where('school_id', $schoolId);
            $totalVendors = (clone $vendorBase)->count();
            if (\Illuminate\Support\Facades\Schema::hasColumn('vendors', 'is_active')) {
                $activeVendors = (clone $vendorBase)->where('is_active', true)->count();
                $inactiveVendors = (clone $vendorBase)->where('is_active', false)->count();
            } elseif (\Illuminate\Support\Facades\Schema::hasColumn('vendors', 'status')) {
                $activeVendors = (clone $vendorBase)->where('status', 'active')->count();
                $inactiveVendors = (clone $vendorBase)->where('status', '!=', 'active')->count();
            } else {
                $activeVendors = $totalVendors;
            }
            $newVendors = (clone $vendorBase)->where('created_at', '>=', $monthStart)->count();
        }

        // 3. Real Spending Analysis (YTD Bills vs Active Budgets)
        $ytdSpending = (float) Bill::where('school_id', $schoolId)
            ->whereYear('bill_date', $currentYear)
            ->where(function ($q) {
                $q->whereNull('status')->orWhereNotIn('status', ['cancelled', 'void']);
            })
            ->sum('total_amount');

        $budgetAllocated = 0.0;
        if (\Illuminate\Support\Facades\Schema::hasTable('budgets')) {
            $budgetAllocated = (float) DB::table('budgets')
                ->where('school_id', $schoolId)
                ->whereIn('status', ['active', 'approved'])
                ->sum('total_budgeted');
        }
        $remainingBudget = max(0.0, $budgetAllocated - $ytdSpending);

        // 4. Real Procurement Activities (Quotations, Purchase Orders, GRVs)
        $quotesReceived = \Illuminate\Support\Facades\Schema::hasTable('procurement_quotations')
            ? DB::table('procurement_quotations')->where('school_id', $schoolId)->count()
            : 0;
        $purchaseOrdersTotal = \Illuminate\Support\Facades\Schema::hasTable('purchase_orders')
            ? DB::table('purchase_orders')->where('school_id', $schoolId)->count()
            : 0;
        $pendingOrders = \Illuminate\Support\Facades\Schema::hasTable('purchase_orders')
            ? DB::table('purchase_orders')->where('school_id', $schoolId)->whereNotIn('status', ['received', 'completed', 'cancelled', 'closed'])->count()
            : 0;
        $deliveriesReceived = \Illuminate\Support\Facades\Schema::hasTable('goods_received_vouchers')
            ? DB::table('goods_received_vouchers')->where('school_id', $schoolId)->count()
            : 0;

        // 5. Real Projects Summary
        $projects = Project::where('school_id', $schoolId)->get();
        $activeProjects = $projects->whereIn('status', ['active', 'in_progress', 'approved']);

        $stats = [
            'procurement_overview' => [
                'total_requests' => $totalRequests,
                'pending_approval' => $pendingApproval,
                'in_progress' => $inProgress,
                'completed' => $completed,
            ],
            'vendor_management' => [
                'total_vendors' => $totalVendors,
                'active_vendors' => $activeVendors,
                'new_vendors' => $newVendors,
                'inactive_vendors' => $inactiveVendors,
            ],
            'spending_analysis' => [
                'ytd_spending' => $ytdSpending,
                'budget_allocated' => $budgetAllocated,
                'remaining_budget' => $remainingBudget,
            ],
            'recent_activities' => [
                'quotes_received' => $quotesReceived,
                'purchase_orders' => $purchaseOrdersTotal,
                'deliveries_received' => $deliveriesReceived,
                'pending_orders' => $pendingOrders,
            ],
            'projects' => [
                'active_count' => $activeProjects->count(),
                'procurement_needed' => $activeProjects->where('total_spent', '<', 1)->count(),
                'procurement_complete' => $projects->where('status', 'completed')->count(),
                'total_budget' => (float) $projects->sum('budget_amount'),
                'procurement_spent' => (float) $projects->sum('total_spent'),
            ],
        ];

        return view('admin.dashboard.procurement-officer', compact('stats'));
    }

    public function storesManager()
    {
        $user = Auth::user();
        if (! $user?->hasAnyRole(['super-admin', 'school-admin', 'stores-person', 'stores-manager', 'bursar', 'procurement-officer', 'headmaster', 'deputy-headmaster', 'accountant']) && ! $user?->can('inventory.view')) {
            abort(403);
        }

        return app(\App\Http\Controllers\Admin\InventoryController::class)->dashboard();
    }
}

