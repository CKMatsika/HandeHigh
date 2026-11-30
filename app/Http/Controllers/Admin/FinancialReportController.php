<?php

namespace App\Http\Controllers\Admin;

use App\Exports\DebtorsAgingExport;
use App\Exports\FeeCollectionsExport;
use App\Exports\IncomeExpenditureExport;
use App\Exports\OutstandingFeesExport;
use App\Exports\ProjectProfitAndLossExport;
use App\Exports\StudentInvoiceReconciliationExport;
use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Budget;
use App\Models\Department;
use App\Models\Enrollment;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\JournalEntry;
use App\Models\LedgerEntry;
use App\Models\Payment;
use App\Models\Project;
use App\Models\Student;
use App\Services\Finance\FinanceReportingService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;


class FinancialReportController extends Controller
{
    protected FinanceReportingService $reportingService;

    public function __construct(FinanceReportingService $reportingService)
    {
        $this->reportingService = $reportingService;
    }

    /**
     * Management Finance Dashboard
     */
    public function dashboard(Request $request)
    {
        $school = Auth::user()?->school;
        if (! $school) {
            abort(403);
        }

        $kpis = $this->reportingService->getFinanceDashboardKPIs($school);

        return view('admin.reports.finance-dashboard', compact('kpis'));
    }

    /**
     * Debtors Aging Matrix Report
     */
    public function debtorsAging(Request $request)
    {
        $school = Auth::user()?->school;
        if (! $school) {
            abort(403);
        }

        $filters = $request->only([
            'academic_year', 'term', 'form', 'class_name', 'student_id',
            'fee_type', 'min_balance', 'as_of_date', 'group_by', 'start_date', 'end_date'
        ]);

        $reportData = $this->reportingService->getDebtorsAging($school, $filters);

        return view('admin.reports.debtors-aging', $reportData);
    }

    /**
     * Export Debtors Aging to Excel/CSV
     */
    public function exportDebtorsAging(Request $request)
    {
        $school = Auth::user()?->school;
        if (! $school) {
            abort(403);
        }

        $filters = $request->only([
            'academic_year', 'term', 'form', 'class_name', 'student_id',
            'fee_type', 'min_balance', 'as_of_date', 'group_by', 'start_date', 'end_date'
        ]);

        $reportData = $this->reportingService->getDebtorsAging($school, $filters);
        $filename = 'debtors-aging-' . now()->format('Y-m-d') . '.xlsx';

        return Excel::download(new DebtorsAgingExport($reportData), $filename);
    }

    /**
     * Student Account Statement (Index / Selector)
     */
    public function studentStatement(Request $request)
    {
        $school = Auth::user()?->school;
        if (! $school) {
            abort(403);
        }

        $students = Student::where('school_id', $school->id)->orderBy('first_name')->get();
        $selectedStudentId = $request->input('student_id');
        $statementData = null;

        if ($selectedStudentId) {
            $student = Student::where('school_id', $school->id)->findOrFail($selectedStudentId);
            $filters = $request->only(['academic_year', 'term', 'start_date', 'end_date']);
            $statementData = $this->reportingService->getStudentStatement($school, $student, $filters);
        }

        $years = Invoice::where('school_id', $school->id)->distinct()->pluck('academic_year')->filter()->sortDesc()->values();

        return view('admin.reports.student-statement', compact('students', 'selectedStudentId', 'statementData', 'years'));
    }

    /**
     * Itemized Fee Collections Report
     */
    public function feeCollections(Request $request)
    {
        $school = Auth::user()?->school;
        if (! $school) {
            abort(403);
        }

        $filters = $request->only([
            'start_date', 'end_date', 'payment_method', 'form', 'class_name', 'academic_year', 'term'
        ]);

        $reportData = $this->reportingService->getFeeCollections($school, $filters);

        $availableForms = Student::where('school_id', $school->id)->distinct()->pluck('grade')->filter()->sort()->values();
        $availableClasses = Student::where('school_id', $school->id)->distinct()->pluck('class_name')->filter()->sort()->values();
        $availableYears = Invoice::where('school_id', $school->id)->distinct()->pluck('academic_year')->filter()->sortDesc()->values();

        return view('admin.reports.fee-collections', array_merge($reportData, [
            'available_forms' => $availableForms,
            'available_classes' => $availableClasses,
            'available_years' => $availableYears,
        ]));
    }

    /**
     * Export Fee Collections to Excel/CSV
     */
    public function exportFeeCollections(Request $request)
    {
        $school = Auth::user()?->school;
        if (! $school) {
            abort(403);
        }

        $filters = $request->only([
            'start_date', 'end_date', 'payment_method', 'form', 'class_name', 'academic_year', 'term'
        ]);

        $reportData = $this->reportingService->getFeeCollections($school, $filters);
        $filename = 'fee-collections-' . now()->format('Y-m-d') . '.xlsx';

        return Excel::download(new FeeCollectionsExport($reportData), $filename);
    }

    /**
     * Outstanding Fees Register
     */
    public function outstandingFees(Request $request)
    {
        $school = Auth::user()?->school;
        if (! $school) {
            abort(403);
        }

        $filters = $request->only([
            'academic_year', 'term', 'form', 'class_name', 'min_balance', 'group_by'
        ]);

        $reportData = $this->reportingService->getOutstandingFees($school, $filters);

        $availableForms = Student::where('school_id', $school->id)->distinct()->pluck('grade')->filter()->sort()->values();
        $availableClasses = Student::where('school_id', $school->id)->distinct()->pluck('class_name')->filter()->sort()->values();
        $availableYears = Invoice::where('school_id', $school->id)->distinct()->pluck('academic_year')->filter()->sortDesc()->values();

        return view('admin.reports.outstanding-fees', array_merge($reportData, [
            'available_forms' => $availableForms,
            'available_classes' => $availableClasses,
            'available_years' => $availableYears,
        ]));
    }

    /**
     * Export Outstanding Fees to Excel/CSV
     */
    public function exportOutstandingFees(Request $request)
    {
        $school = Auth::user()?->school;
        if (! $school) {
            abort(403);
        }

        $filters = $request->only([
            'academic_year', 'term', 'form', 'class_name', 'min_balance', 'group_by'
        ]);

        $reportData = $this->reportingService->getOutstandingFees($school, $filters);
        $filename = 'outstanding-fees-' . now()->format('Y-m-d') . '.xlsx';

        return Excel::download(new OutstandingFeesExport($reportData), $filename);
    }

    /**
     * Authoritative School Revenue Summary by Category & Period
     */
    public function schoolRevenueSummary(Request $request)
    {
        $school = Auth::user()?->school;
        if (! $school) {
            abort(403);
        }

        $filters = $request->only(['period', 'start_date', 'end_date']);
        $summary = $this->reportingService->getSchoolRevenueSummary($school, $filters);

        if ($request->wantsJson() || $request->is('api/*')) {
            return response()->json($summary);
        }

        return view('admin.reports.revenue-summary', compact('summary'));
    }

    /**
     * Accounting Reconciliation Matrix
     */
    public function accountingReconciliation(Request $request)
    {
        $school = Auth::user()?->school;
        if (! $school) {
            abort(403);
        }

        $filters = $request->only(['start_date', 'end_date']);
        $reconciliation = $this->reportingService->getAccountingReconciliation($school, $filters);

        if ($request->wantsJson() || $request->is('api/*')) {
            return response()->json($reconciliation);
        }

        return view('admin.reports.accounting-reconciliation', compact('reconciliation'));
    }

    /**
     * Fee Collection Periodic Summary
     */
    public function collectionSummary(Request $request)
    {
        $school = Auth::user()?->school;
        if (! $school) {
            abort(403);
        }

        $filters = $request->only(['year']);
        $reportData = $this->reportingService->getCollectionSummary($school, $filters);

        return view('admin.reports.collection-summary', $reportData);
    }

    /**
     * Income and Expenditure Report
     */
    public function incomeExpenditure(Request $request)
    {
        $school = Auth::user()?->school ?? \App\Models\School::first();
        if (! $school) {
            abort(403);
        }

        $filters = $request->only(['start_date', 'end_date', 'project_id', 'cost_center_id']);
        $reportData = $this->reportingService->getIncomeExpenditure($school, $filters);

        return view('admin.reports.income-statement', array_merge($reportData, [
            'totalRevenue' => $reportData['total_income'],
            'totalExpenses' => $reportData['total_expenditure'],
            'netIncome' => $reportData['net_surplus_deficit'],
            'revenueAccounts' => $reportData['revenue_accounts'],
            'expenseAccounts' => $reportData['expense_accounts'],
            'incomeByCategory' => $reportData['income_by_category'],
            'expenditureByCategory' => $reportData['expenditure_by_category'],
            'start' => $reportData['start_date'],
            'end' => $reportData['end_date'],
            'school' => $school,
        ]));
    }

    /**
     * Export Income and Expenditure to Excel/CSV
     */
    public function exportIncomeExpenditure(Request $request)
    {
        $school = Auth::user()?->school ?? \App\Models\School::first();
        if (! $school) {
            abort(403);
        }

        $filters = $request->only(['start_date', 'end_date', 'project_id', 'cost_center_id']);
        $reportData = $this->reportingService->getIncomeExpenditure($school, $filters);
        $filename = 'income-expenditure-' . ($reportData['start_date'] ?? now()->toDateString()) . '-to-' . ($reportData['end_date'] ?? now()->toDateString()) . '.xlsx';

        return Excel::download(new IncomeExpenditureExport($reportData, $school), $filename);
    }

    /**
     * Profit & Loss Statement for Projects & Cost Centers
     * (e.g. Bus, Tuckshop / Kiosk, Truck Hire, Poultry, Canteen)
     */
    public function projectProfitAndLoss(Request $request)
    {
        $school = Auth::user()?->school ?? \App\Models\School::first();
        if (! $school) {
            abort(403);
        }

        $filters = $request->only([
            'project_id', 'cost_center_id', 'period', 'year', 'start_date', 'end_date'
        ]);

        $reportData = $this->reportingService->getProjectProfitAndLoss($school, $filters);

        $projects = Project::where('school_id', $school->id)->orderBy('name')->get();
        $costCenters = Department::where('school_id', $school->id)->orderBy('name')->get();

        return view('admin.reports.profit-and-loss', array_merge($reportData, [
            'projects' => $projects,
            'costCenters' => $costCenters,
            'selectedProjectId' => $filters['project_id'] ?? null,
            'selectedCostCenterId' => $filters['cost_center_id'] ?? null,
            'selectedPeriod' => $filters['period'] ?? 'this_year',
            'school' => $school,
        ]));
    }

    /**
     * Export Project Profit & Loss Statement to Excel/CSV
     */
    public function exportProjectProfitAndLoss(Request $request)
    {
        $school = Auth::user()?->school ?? \App\Models\School::first();
        if (! $school) {
            abort(403);
        }

        $filters = $request->only([
            'project_id', 'cost_center_id', 'period', 'year', 'start_date', 'end_date'
        ]);

        $reportData = $this->reportingService->getProjectProfitAndLoss($school, $filters);
        $filename = 'profit-and-loss-' . ($reportData['start_date'] ?? now()->toDateString()) . '-to-' . ($reportData['end_date'] ?? now()->toDateString()) . '.xlsx';

        return Excel::download(new ProjectProfitAndLossExport($reportData, $school), $filename);
    }


    /**
     * Cashbook and Bank Accounts Summary
     */
    public function cashbookSummary(Request $request)
    {
        $school = Auth::user()?->school;
        if (! $school) {
            abort(403);
        }

        $reportData = $this->reportingService->getCashbookBankSummary($school);

        return view('admin.reports.cashbook-summary', $reportData);
    }

    // ==========================================
    // Backwards-Compatible Financial Reports
    // ==========================================

    public function trialBalance(Request $request)
    {
        $school = Auth::user()?->school;
        if (! $school) {
            abort(403);
        }

        $asOf = $request->input('date', now()->toDateString());

        $accounts = Account::where('school_id', $school->id)
            ->with(['journalEntries' => function ($q) use ($asOf) {
                $q->whereHas('batch', function ($bq) use ($asOf) {
                    $bq->where('status', 'posted')
                       ->whereDate('transaction_date', '<=', $asOf);
                });
            }])
            ->orderBy('code')
            ->get();

        $rows = $accounts->map(function ($account) {
            $debits = $account->journalEntries->where('entry_type', 'debit')->sum('amount');
            $credits = $account->journalEntries->where('entry_type', 'credit')->sum('amount');
            $balance = in_array($account->type, ['asset', 'expense']) ? ($debits - $credits) : ($credits - $debits);

            return [
                'account' => $account,
                'debit' => $balance > 0 ? $balance : 0,
                'credit' => $balance < 0 ? abs($balance) : 0,
            ];
        });

        $totalDebit = $rows->sum('debit');
        $totalCredit = $rows->sum('credit');

        return view('admin.reports.trial-balance', compact('rows', 'totalDebit', 'totalCredit', 'asOf'));
    }

    public function incomeStatement(Request $request)
    {
        return $this->incomeExpenditure($request);
    }

    public function balanceSheet(Request $request)
    {
        $school = Auth::user()?->school;
        if (! $school) {
            abort(403);
        }

        $asOf = $request->input('date', now()->toDateString());

        $assets = $this->accountsWithBalances($school->id, 'asset', null, $asOf);
        $liabilities = $this->accountsWithBalances($school->id, 'liability', null, $asOf);
        $equity = $this->accountsWithBalances($school->id, 'equity', null, $asOf);

        $totalAssets = $assets->sum('balance');
        $totalLiabilities = $liabilities->sum('balance');
        $totalEquity = $equity->sum('balance');

        return view('admin.reports.balance-sheet', compact(
            'assets',
            'liabilities',
            'equity',
            'totalAssets',
            'totalLiabilities',
            'totalEquity',
            'asOf'
        ));
    }

    public function budgetVsActual(Request $request)
    {
        $school = Auth::user()?->school;
        if (! $school) {
            abort(403);
        }

        $fiscalYear = (int) $request->input('fiscal_year', now()->year);

        // Auto-sync Chart of Accounts and unposted transactions into General Ledger
        try {
            app(\App\Services\AccountingService::class)->ensureChartOfAccountsExist($school);
            app(\App\Services\AccountingService::class)->syncExistingTransactions($school);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning("Budget vs Actual sync: " . $e->getMessage());
        }

        $budgets = Budget::where('school_id', $school->id)
            ->where('fiscal_year', $fiscalYear)
            ->with(['lines.account', 'lines.costCenter'])
            ->get();

        $budgetLinesByAccount = $budgets->flatMap->lines->groupBy('account_id');

        // Fetch all active postable revenue and expense accounts
        $accounts = Account::where('school_id', $school->id)
            ->where('is_active', true)
            ->where('is_postable', true)
            ->whereIn('type', ['revenue', 'expense'])
            ->orderBy('code')
            ->get();

        $revenueComparison = [];
        $expenseComparison = [];
        $budgetComparison = [];

        $totalBudgetedRevenue = 0.0;
        $totalActualRevenue = 0.0;
        $totalBudgetedExpense = 0.0;
        $totalActualExpense = 0.0;

        foreach ($accounts as $account) {
            $isRevenue = ($account->type === 'revenue' || str_starts_with($account->code, '5'));
            $actualAmount = $this->getActualAccountBalance($school->id, $account->id, $fiscalYear, $isRevenue);

            $lines = $budgetLinesByAccount->get($account->id, collect());
            $budgetedAmount = (float) $lines->sum('budgeted_amount');
            $budgetName = $lines->first()?->budget?->name ?? ($budgets->first()?->name ?? 'General Budget');

            // Skip accounts with zero budget and zero actual unless it is a standard primary account
            if ($budgetedAmount == 0 && $actualAmount == 0 && !in_array($account->code, ['5100', '5200', '5300', '6100', '6300', '6400', '6500', '6600'])) {
                continue;
            }

            if ($isRevenue) {
                // For Revenue: Positive variance means actual exceeded budget (favorable)
                $variance = $actualAmount - $budgetedAmount;
                $variancePercent = $budgetedAmount > 0 ? ($variance / $budgetedAmount) * 100 : ($actualAmount > 0 ? 100 : 0);
                $status = ($actualAmount >= $budgetedAmount && $actualAmount > 0) ? 'Target Met' : 'In Progress';

                $item = [
                    'budget_name' => $budgetName,
                    'account' => $account,
                    'type' => 'revenue',
                    'budgeted' => $budgetedAmount,
                    'actual' => $actualAmount,
                    'variance' => $variance,
                    'variance_percent' => $variancePercent,
                    'status' => $status,
                ];

                $revenueComparison[] = $item;
                $budgetComparison[] = $item;
                $totalBudgetedRevenue += $budgetedAmount;
                $totalActualRevenue += $actualAmount;
            } else {
                // For Expense: Positive variance means actual was below budget (savings/under budget)
                $variance = $budgetedAmount - $actualAmount;
                $variancePercent = $budgetedAmount > 0 ? ($variance / $budgetedAmount) * 100 : 0;
                $status = ($actualAmount <= $budgetedAmount || $budgetedAmount == 0 && $actualAmount == 0) ? 'Under Budget' : 'Over Budget';

                $item = [
                    'budget_name' => $budgetName,
                    'account' => $account,
                    'type' => 'expense',
                    'budgeted' => $budgetedAmount,
                    'actual' => $actualAmount,
                    'variance' => $variance,
                    'variance_percent' => $variancePercent,
                    'status' => $status,
                ];

                $expenseComparison[] = $item;
                $budgetComparison[] = $item;
                $totalBudgetedExpense += $budgetedAmount;
                $totalActualExpense += $actualAmount;
            }
        }

        $totalBudget = $totalBudgetedRevenue + $totalBudgetedExpense;
        $totalActual = $totalActualRevenue + $totalActualExpense;
        $totalVariance = ($totalActualRevenue - $totalBudgetedRevenue) + ($totalBudgetedExpense - $totalActualExpense);
        $totalVariancePercent = $totalBudget > 0 ? ($totalVariance / $totalBudget) * 100 : 0;
        $netOperatingSurplus = $totalActualRevenue - $totalActualExpense;

        return view('admin.reports.budget-vs-actual', compact(
            'budgetComparison',
            'revenueComparison',
            'expenseComparison',
            'totalBudget',
            'totalActual',
            'totalVariance',
            'totalVariancePercent',
            'totalBudgetedRevenue',
            'totalActualRevenue',
            'totalBudgetedExpense',
            'totalActualExpense',
            'netOperatingSurplus',
            'fiscalYear',
            'budgets'
        ));
    }

    protected function getActualAccountBalance(int $schoolId, int $accountId, int $fiscalYear, bool $isRevenue = false): float
    {
        $query = JournalEntry::whereHas('account', function ($q) use ($schoolId, $accountId) {
                $q->where('school_id', $schoolId)
                  ->where('id', $accountId);
            })
            ->whereHas('batch', function ($q) use ($schoolId, $fiscalYear) {
                $q->where('school_id', $schoolId)
                  ->where('status', 'posted')
                  ->whereYear('transaction_date', $fiscalYear);
            });

        if ($isRevenue) {
            $credits = (float) (clone $query)->where('entry_type', 'credit')->sum('amount');
            $debits = (float) (clone $query)->where('entry_type', 'debit')->sum('amount');
            return max(0, $credits - $debits);
        } else {
            $debits = (float) (clone $query)->where('entry_type', 'debit')->sum('amount');
            $credits = (float) (clone $query)->where('entry_type', 'credit')->sum('amount');
            return max(0, $debits - $credits);
        }
    }

    protected function getActualExpense(int $schoolId, int $accountId, int $fiscalYear): float
    {
        return $this->getActualAccountBalance($schoolId, $accountId, $fiscalYear, false);
    }

    public function departmentalPerformance(Request $request)
    {
        $school = Auth::user()?->school;
        if (! $school) {
            abort(403);
        }

        $fiscalYear = $request->input('fiscal_year', now()->year);

        $departments = Department::where('school_id', $school->id)
            ->where('is_active', true)
            ->get();

        $departmentPerformance = [];
        $totalBudget = 0;
        $totalExpenses = 0;
        $totalRevenue = 0;

        foreach ($departments as $department) {
            $budgetAmount = $department->budget ?? 0;
            $expenses = $this->getDepartmentExpenses($school->id, $department->id, $fiscalYear);
            $revenue = $this->getDepartmentRevenue($school->id, $department->id, $fiscalYear);

            $budgetUtilization = $budgetAmount > 0 ? ($expenses / $budgetAmount) * 100 : 0;
            $netPerformance = $revenue - $expenses;
            $efficiencyRatio = $expenses > 0 ? ($revenue / $expenses) * 100 : 0;

            $departmentPerformance[] = [
                'department' => $department,
                'budget' => $budgetAmount,
                'expenses' => $expenses,
                'revenue' => $revenue,
                'budget_utilization' => $budgetUtilization,
                'net_performance' => $netPerformance,
                'efficiency_ratio' => $efficiencyRatio,
            ];

            $totalBudget += $budgetAmount;
            $totalExpenses += $expenses;
            $totalRevenue += $revenue;
        }

        $overallBudgetUtilization = $totalBudget > 0 ? ($totalExpenses / $totalBudget) * 100 : 0;
        $overallNetPerformance = $totalRevenue - $totalExpenses;
        $overallEfficiencyRatio = $totalExpenses > 0 ? ($totalRevenue / $totalExpenses) * 100 : 0;

        return view('admin.reports.departmental-performance', compact(
            'departmentPerformance',
            'totalBudget',
            'totalExpenses',
            'totalRevenue',
            'overallBudgetUtilization',
            'overallNetPerformance',
            'overallEfficiencyRatio',
            'fiscalYear'
        ));
    }

    protected function getDepartmentExpenses(int $schoolId, int $departmentId, int $fiscalYear): float
    {
        return JournalEntry::whereHas('batch', function ($q) use ($schoolId, $fiscalYear) {
                $q->where('school_id', $schoolId)
                  ->whereYear('transaction_date', $fiscalYear);
            })
            ->where('cost_center_id', $departmentId)
            ->where('entry_type', 'debit')
            ->sum('amount');
    }

    protected function getDepartmentRevenue(int $schoolId, int $departmentId, int $fiscalYear): float
    {
        return JournalEntry::whereHas('batch', function ($q) use ($schoolId, $fiscalYear) {
                $q->where('school_id', $schoolId)
                  ->whereYear('transaction_date', $fiscalYear);
            })
            ->where('cost_center_id', $departmentId)
            ->where('entry_type', 'credit')
            ->sum('amount');
    }

    public function expenseAnalysis(Request $request)
    {
        $school = Auth::user()?->school;
        if (! $school) {
            abort(403);
        }

        $start = $request->input('start_date', now()->startOfMonth()->toDateString());
        $end = $request->input('end_date', now()->toDateString());
        $groupBy = $request->input('group_by', 'category');

        $expenseAccounts = Account::where('school_id', $school->id)
            ->where('type', 'expense')
            ->with(['journalEntries' => function ($q) use ($school, $start, $end) {
                $q->whereHas('batch', function ($subQ) use ($school, $start, $end) {
                    $subQ->where('school_id', $school->id)
                          ->whereBetween('transaction_date', [$start, $end]);
                });
            }])
            ->get();

        if ($groupBy === 'category') {
            $expenses = $expenseAccounts->groupBy('category')
                ->map(function ($categoryAccounts) {
                    $total = $categoryAccounts->sum(function ($account) {
                        return $account->journalEntries->where('entry_type', 'debit')->sum('amount');
                    });

                    return [
                        'total' => $total,
                        'count' => $categoryAccounts->count(),
                        'accounts' => $categoryAccounts,
                    ];
                })
                ->sortByDesc('total');
        } elseif ($groupBy === 'month') {
            $expenses = collect();
            $expenseAccounts->each(function ($account) use (&$expenses) {
                $account->journalEntries->where('entry_type', 'debit')
                    ->each(function ($entry) use (&$expenses, $account) {
                        $month = $entry->batch->transaction_date->format('Y-m');
                        if (!$expenses->has($month)) {
                            $expenses->put($month, collect());
                        }
                        $expenses[$month]->push($entry);
                    });
            });

            $expenses = $expenses->map(function ($monthEntries) {
                return [
                    'total' => $monthEntries->sum('amount'),
                    'count' => $monthEntries->count(),
                    'entries' => $monthEntries,
                ];
            })->sortByDesc(function ($item) {
                return $item['total'];
            });
        } else {
            $expenses = $expenseAccounts->map(function ($account) {
                $total = $account->journalEntries->where('entry_type', 'debit')->sum('amount');

                return [
                    'account' => $account,
                    'total' => $total,
                    'count' => $account->journalEntries->where('entry_type', 'debit')->count(),
                ];
            })->sortByDesc('total');
        }

        $totalExpenses = $expenses->sum('total');
        $topExpense = $expenses->first();
        $averageExpense = $expenses->isNotEmpty() ? $totalExpenses / $expenses->count() : 0;

        return view('admin.reports.expense-analysis', compact(
            'expenses',
            'totalExpenses',
            'topExpense',
            'averageExpense',
            'groupBy',
            'start',
            'end'
        ));
    }

    public function studentFeeCollection(Request $request)
    {
        return $this->feeCollections($request);
    }

    public function agedReceivables(Request $request)
    {
        return $this->debtorsAging($request);
    }

    public function generalLedger(Request $request)
    {
        $school = Auth::user()?->school;
        if (! $school) {
            abort(403);
        }

        $start = $request->input('start_date', $request->filled('search') ? now()->subYears(2)->toDateString() : now()->startOfMonth()->toDateString());
        $end = $request->input('end_date', now()->toDateString());
        $accountId = $request->input('account_id');
        $search = $request->input('search');

        $query = JournalEntry::with(['account', 'batch'])
            ->whereHas('batch', function ($q) use ($school, $start, $end) {
                $q->where('school_id', $school->id)
                  ->whereBetween('transaction_date', [$start, $end]);
            });

        if ($accountId) {
            $query->where('account_id', $accountId);
        }

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('memo', 'like', "%{$search}%")
                  ->orWhereHas('batch', function ($bq) use ($search) {
                      $bq->where('reference_number', 'like', "%{$search}%")
                         ->orWhere('description', 'like', "%{$search}%")
                         ->orWhere('batch_number', 'like', "%{$search}%");
                  });
            });
        }

        $entries = $query->orderBy('created_at', 'desc')->paginate(50)->withQueryString();

        $accounts = Account::where('school_id', $school->id)
            ->orderBy('code')
            ->pluck('name', 'id');

        return view('admin.reports.general-ledger', compact(
            'entries',
            'accounts',
            'accountId',
            'start',
            'end',
            'search'
        ));
    }

    public function cashFlowStatement(Request $request)
    {
        $school = Auth::user()?->school;
        if (! $school) {
            abort(403);
        }

        $start = $request->input('start_date', now()->startOfYear()->toDateString());
        $end = $request->input('end_date', now()->toDateString());

        $operatingInflows = $this->getCashFlowByCategory($school->id, 'operating', 'inflow', $start, $end);
        $operatingOutflows = $this->getCashFlowByCategory($school->id, 'operating', 'outflow', $start, $end);
        $netOperating = $operatingInflows - $operatingOutflows;

        $investingInflows = $this->getCashFlowByCategory($school->id, 'investing', 'inflow', $start, $end);
        $investingOutflows = $this->getCashFlowByCategory($school->id, 'investing', 'outflow', $start, $end);
        $netInvesting = $investingInflows - $investingOutflows;

        $financingInflows = $this->getCashFlowByCategory($school->id, 'financing', 'inflow', $start, $end);
        $financingOutflows = $this->getCashFlowByCategory($school->id, 'financing', 'outflow', $start, $end);
        $netFinancing = $financingInflows - $financingOutflows;

        $netCashFlow = $netOperating + $netInvesting + $netFinancing;

        return view('admin.reports.cash-flow', compact(
            'operatingInflows',
            'operatingOutflows',
            'netOperating',
            'investingInflows',
            'investingOutflows',
            'netInvesting',
            'financingInflows',
            'financingOutflows',
            'netFinancing',
            'netCashFlow',
            'start',
            'end'
        ));
    }

    protected function getCashFlowByCategory(int $schoolId, string $activity, string $flowType, string $startDate, string $endDate): float
    {
        $cashAccountCodes = ['1100', '1301', '1302', '1303'];

        $query = JournalEntry::whereHas('account', function ($q) use ($schoolId, $cashAccountCodes) {
                $q->where('school_id', $schoolId)
                  ->whereIn('code', $cashAccountCodes);
            })
            ->whereHas('batch', function ($q) use ($schoolId, $startDate, $endDate) {
                $q->where('school_id', $schoolId)
                  ->whereBetween('transaction_date', [$startDate, $endDate]);
            });

        if ($flowType === 'inflow') {
            $query->where('entry_type', 'debit');
        } else {
            $query->where('entry_type', 'credit');
        }

        return $query->sum('amount');
    }

    protected function accountsWithBalances(int $schoolId, string $type, ?string $startDate, ?string $endDate)
    {
        return Account::where('school_id', $schoolId)
            ->where('type', $type)
            ->with(['journalEntries' => function ($q) use ($startDate, $endDate) {
                $q->whereHas('batch', function ($bq) use ($startDate, $endDate) {
                    $bq->where('status', 'posted');
                    if ($startDate) {
                        $bq->whereDate('transaction_date', '>=', $startDate);
                    }
                    if ($endDate) {
                        $bq->whereDate('transaction_date', '<=', $endDate);
                    }
                });
            }])
            ->orderBy('code')
            ->get()
            ->map(function ($account) {
                $debits = $account->journalEntries->where('entry_type', 'debit')->sum('amount');
                $credits = $account->journalEntries->where('entry_type', 'credit')->sum('amount');
                $balance = in_array($account->type, ['asset', 'expense']) ? ($debits - $credits) : ($credits - $debits);
                $account->calculated_balance = $balance;
                return (object) [
                    'account' => $account,
                    'balance' => $balance,
                ];
            });
    }

    /**
     * Daily Cash Collection & Banking Handover Report
     * Accounts clerk handover of cash received to senior person for bank deposit
     */
    public function dailyBankingHandover(Request $request)
    {
        $school = Auth::user()?->school ?? \App\Models\School::first();
        if (! $school) {
            abort(403);
        }

        $date = $request->input('date', now()->toDateString());
        $method = $request->input('method', 'cash');
        $bankingRef = $request->input('banking_ref', '');
        $bankAccountId = $request->input('bank_account_id');

        $query = Payment::where('school_id', $school->id)
            ->whereDate('paid_at', $date);

        if ($method !== 'all') {
            $query->where('method', $method);
        }

        $payments = $query->with([
            'student',
            'creator',
            'account',
            'allocations.invoiceItem.feeStructure',
        ])->orderBy('id')->get();

        $standardVotes = \App\Services\Finance\HandeFeeVotesService::getStandardVotes();
        $voteCategories = [];
        foreach ($standardVotes as $code => $info) {
            $voteCategories[$code] = [
                'name' => $info['name'],
                'label' => $info['name'],
                'category' => $info['category'] ?? 'levy',
                'amount' => 0.0,
            ];
        }

        foreach ($payments as $payment) {
            $allocated = false;
            foreach ($payment->allocations as $alloc) {
                $code = $alloc->vote_code ?? $alloc->invoiceItem?->feeStructure?->vote_code;
                if (!$code) {
                    $desc = strtolower($alloc->invoiceItem?->description ?? '');
                    if (str_contains($desc, 'tuition')) $code = 'TUITION';
                    elseif (str_contains($desc, 'bld') || str_contains($desc, 'building')) $code = 'BUILDING_FUND';
                    elseif (str_contains($desc, 'sport')) $code = 'SPORTS';
                    elseif (str_contains($desc, 'ict') || str_contains($desc, 'practic')) $code = 'PRACTICALS_ICT';
                    elseif (str_contains($desc, 'general') || str_contains($desc, 'gpf') || str_contains($desc, 'admin')) $code = 'GPF_ADMIN';
                    elseif (str_contains($desc, 'board')) $code = 'BOARDING_FEES';
                    elseif (str_contains($desc, 'food') || str_contains($desc, 'lunch')) $code = 'FOOD';
                    elseif (str_contains($desc, 'science')) $code = 'SCIENCE_LEVY';
                }

                if ($code && isset($voteCategories[$code])) {
                    $voteCategories[$code]['amount'] += (float) $alloc->amount;
                    $allocated = true;
                }
            }

            if (!$allocated) {
                // If not item-allocated, map to general categories
                if ($payment->student?->is_boarding) {
                    $voteCategories['BOARDING_FEES']['amount'] += (float) $payment->amount;
                } else {
                    $voteCategories['TUITION']['amount'] += (float) $payment->amount;
                }
            }
        }

        $totalCash = (float) $payments->sum('amount');
        $totalInWords = \App\Services\Finance\CurrencyWordsService::toWords($totalCash);

        $bankAccounts = Account::where('school_id', $school->id)
            ->where('type', 'asset')
            ->where(function ($query) {
                $query->whereIn('category', ['bank', 'cash'])
                    ->orWhere('code', 'like', '13%')
                    ->orWhereIn('code', ['1100', '1101', '1102']);
            })
            ->active()
            ->orderBy('code')
            ->get();

        $selectedBankAccount = $bankAccountId ? $bankAccounts->firstWhere('id', (int) $bankAccountId) : $bankAccounts->firstWhere('category', 'bank');

        return view('admin.reports.daily-banking-handover', [
            'school' => $school,
            'date' => $date,
            'method' => $method,
            'bankingRef' => $bankingRef,
            'payments' => $payments,
            'voteCategories' => $voteCategories,
            'totalCash' => $totalCash,
            'totalInWords' => $totalInWords,
            'bankAccounts' => $bankAccounts,
            'selectedBankAccount' => $selectedBankAccount,
            'clerkUser' => Auth::user(),
        ]);
    }

    /**
     * Export Daily Banking Handover to CSV
     */
    public function exportDailyBankingHandover(Request $request)
    {
        $school = Auth::user()?->school ?? \App\Models\School::first();
        if (! $school) {
            abort(403);
        }

        $date = $request->input('date', now()->toDateString());
        $method = $request->input('method', 'cash');

        $query = Payment::where('school_id', $school->id)
            ->whereDate('paid_at', $date);

        if ($method !== 'all') {
            $query->where('method', $method);
        }

        $payments = $query->with(['student', 'creator', 'account'])->orderBy('id')->get();

        $filename = "daily-banking-handover-{$date}.csv";
        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        $callback = function () use ($school, $date, $payments) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['HANDE SECONDARY SCHOOL - DAILY CASH BANKING HANDOVER REPORT']);
            fputcsv($out, ['Date:', $date]);
            fputcsv($out, ['Total Receipts:', $payments->count()]);
            fputcsv($out, ['Total Amount ($):', number_format($payments->sum('amount'), 2)]);
            fputcsv($out, []);
            fputcsv($out, ['Receipt ID', 'MOPSE Serial #', 'Time', 'Student Name', 'Admission #', 'Form / Grade', 'Method', 'Account', 'Amount ($)']);

            foreach ($payments as $p) {
                fputcsv($out, [
                    'PAY-' . $p->id,
                    $p->mopse_receipt_number ?? 'N/A',
                    $p->created_at?->format('H:i') ?? '—',
                    ($p->student?->last_name ?? '') . ' ' . ($p->student?->first_name ?? ''),
                    $p->student?->admission_number ?? '—',
                    ($p->student?->grade ?? '') . ' ' . ($p->student?->class_name ?? ''),
                    ucfirst(str_replace('_', ' ', $p->method)),
                    $p->account?->name ?? 'Cash/Bank',
                    number_format($p->amount, 2),
                ]);
            }
            fclose($out);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Alphabetical Student Invoice Count Register & Fee Register Spreadsheet Reconciliation
     */
    public function studentInvoiceReconciliation(Request $request)
    {
        $school = Auth::user()?->school;
        if (! $school) {
            abort(403);
        }

        $cacheKey = $this->reconciliationCacheKey($school->id, (int) Auth::id());
        $uploadError = null;

        if ($request->isMethod('post') && $request->hasFile('spreadsheet')) {
            $request->validate([
                'spreadsheet' => ['required', 'file', 'max:10240', 'mimes:csv,txt,xlsx,xls'],
            ]);

            $feeMode = in_array($request->input('fee_mode'), ['direct', 'divide_by_3'], true)
                ? (string) $request->input('fee_mode')
                : 'direct';
            $academicYear = trim((string) $request->input('academic_year', date('Y')));
            $term = trim((string) $request->input('term', 'Term 1'));

            try {
                $file = $request->file('spreadsheet');
                $sheetRows = $this->parseFeeRegisterFile($file->getRealPath(), strtolower((string) $file->getClientOriginalExtension()), $feeMode);
                Cache::put($cacheKey, [
                    'filename' => $file->getClientOriginalName(),
                    'fee_mode' => $feeMode,
                    'academic_year' => $academicYear,
                    'term' => $term,
                    'rows' => $sheetRows,
                ], now()->addHours(4));

                return redirect()->route('admin.reports.student-invoice-reconciliation', [
                    'academic_year' => $academicYear,
                    'term' => $term,
                    'fee_mode' => $feeMode,
                ])->with('status', 'Spreadsheet loaded (' . count($sheetRows) . ' rows). Your reconciliation stays active for 4 hours while you apply fixes.');
            } catch (\Throwable $e) {
                $uploadError = 'Could not parse the uploaded spreadsheet: ' . $e->getMessage();
            }
        }

        $payload = $this->buildStudentInvoiceReconciliationData($request, $school, $cacheKey);
        $payload['uploadError'] = $uploadError;

        return view('admin.reports.student-invoice-reconciliation', $payload);
    }

    public function exportStudentInvoiceReconciliation(Request $request)
    {
        $school = Auth::user()?->school;
        if (! $school) {
            abort(403);
        }

        $cacheKey = $this->reconciliationCacheKey($school->id, (int) Auth::id());
        $payload = $this->buildStudentInvoiceReconciliationData($request, $school, $cacheKey);
        $mode = $request->input('mode') === 'reconciliation' && ! empty($payload['reconciliation'])
            ? 'reconciliation'
            : 'register';

        if ($mode === 'reconciliation') {
            $rows = $payload['reconciliation']['rows'];
            $statusFilter = (string) $request->input('status_filter', 'all');
            if ($statusFilter === 'variances') {
                $rows = $rows->where('status', '!=', 'matched_exact')->values();
            } elseif ($statusFilter !== 'all' && $statusFilter !== '') {
                $rows = $rows->where('status', $statusFilter)->values();
            }
            $filename = 'fee-reconciliation-' . $payload['filters']['academic_year'] . '-' . preg_replace('/[^a-z0-9]+/i', '-', $payload['filters']['term']) . '-' . now()->format('Ymd') . '.xlsx';
            return Excel::download(new StudentInvoiceReconciliationExport('reconciliation', $rows), $filename);
        }

        $filename = 'student-invoice-register-az-' . $payload['filters']['academic_year'] . '-' . preg_replace('/[^a-z0-9]+/i', '-', $payload['filters']['term']) . '-' . now()->format('Ymd') . '.xlsx';
        return Excel::download(new StudentInvoiceReconciliationExport('register', $payload['registerRows']), $filename);
    }

    public function clearReconciliationSheet(Request $request)
    {
        $school = Auth::user()?->school;
        if (! $school) {
            abort(403);
        }

        Cache::forget($this->reconciliationCacheKey($school->id, (int) Auth::id()));

        return redirect()->route('admin.reports.student-invoice-reconciliation', $request->only(['academic_year', 'term']))
            ->with('status', 'Uploaded fee register cleared.');
    }

    public function reconcileUpdateStudent(Request $request, Student $student)
    {
        $user = Auth::user();
        $school = $user?->school;
        if (! $school || $student->school_id !== $school->id) {
            abort(403);
        }

        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:120'],
            'other_names' => ['nullable', 'string', 'max:120'],
            'last_name' => ['required', 'string', 'max:120'],
            'admission_number' => ['nullable', 'string', 'max:60'],
            'is_boarding' => ['required', 'boolean'],
            'edit_reason' => ['nullable', 'string', 'max:300'],
        ]);

        DB::transaction(function () use ($student, $school, $user, $validated, $request) {
            $locked = Student::where('school_id', $school->id)->whereKey($student->id)->lockForUpdate()->firstOrFail();
            $oldValues = $locked->only(['first_name', 'other_names', 'last_name', 'admission_number', 'is_boarding']);
            $newValues = [
                'first_name' => trim($validated['first_name']),
                'other_names' => filled($validated['other_names'] ?? null) ? trim($validated['other_names']) : null,
                'last_name' => trim($validated['last_name']),
                'admission_number' => filled($validated['admission_number'] ?? null) ? trim($validated['admission_number']) : null,
                'is_boarding' => (bool) $validated['is_boarding'],
            ];

            $locked->update($newValues);

            $currentEnrollment = Enrollment::where('school_id', $school->id)
                ->where('student_id', $locked->id)
                ->where('status', 'active')
                ->orderByDesc('id')
                ->first();
            if ($currentEnrollment) {
                $currentEnrollment->update([
                    'is_boarding' => $newValues['is_boarding'],
                    'student_type' => $newValues['is_boarding'] ? 'boarding' : 'day',
                ]);
            }

            AuditLog::create([
                'school_id' => $school->id,
                'user_id' => $user->id,
                'action' => 'reconciliation_student_updated',
                'module' => 'academic',
                'model_type' => Student::class,
                'model_id' => $locked->id,
                'old_values' => $oldValues,
                'new_values' => array_merge($newValues, ['reason' => $validated['edit_reason'] ?? 'Updated via Fee Register Reconciliation']),
                'description' => 'Student profile updated from Fee Register Reconciliation report.',
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 255),
            ]);
        });

        return redirect()->route('admin.reports.student-invoice-reconciliation', $request->only(['academic_year', 'term', 'fee_mode']))
            ->with('status', 'Student profile updated and synced to Student Management.');
    }

    public function reconcileAdjustInvoice(Request $request, Invoice $invoice)
    {
        $user = Auth::user();
        $school = $user?->school;
        if (! $school || $invoice->school_id !== $school->id) {
            abort(403);
        }

        $validated = $request->validate([
            'target_amount' => ['required', 'numeric', 'min:0'],
            'sync_residency' => ['nullable', 'in:boarding,day'],
            'edit_reason' => ['nullable', 'string', 'max:300'],
        ]);

        $newTotal = round((float) $validated['target_amount'], 2);

        try {
            $invoiceNumber = DB::transaction(function () use ($invoice, $school, $user, $validated, $newTotal, $request) {
                $lockedInvoice = Invoice::where('school_id', $school->id)->whereKey($invoice->id)->lockForUpdate()->firstOrFail();

                if ($lockedInvoice->status === 'cancelled') {
                    throw ValidationException::withMessages(['invoice' => 'Cancelled invoices cannot be edited.']);
                }

                $lockedInvoice->load(['items.allocations']);
                $totalPaid = round((float) $lockedInvoice->allocations()->sum('amount'), 2);
                if ($newTotal + 0.00001 < $totalPaid) {
                    throw ValidationException::withMessages([
                        'target_amount' => 'Target invoice amount ($' . number_format($newTotal, 2) . ') cannot be lower than the amount already paid ($' . number_format($totalPaid, 2) . ').',
                    ]);
                }

                $oldTotal = round((float) $lockedInvoice->total_amount, 2);
                $oldBalance = round((float) $lockedInvoice->balance, 2);
                $oldStatus = (string) $lockedInvoice->status;
                $delta = round($newTotal - $oldTotal, 2);

                if (abs($delta) >= 0.005) {
                    if ($delta > 0) {
                        $lockedInvoice->items()->create([
                            'fee_structure_id' => null,
                            'vote_code' => null,
                            'description' => 'Fee register reconciliation adjustment (+)',
                            'category' => 'fees',
                            'quantity' => 1,
                            'unit_amount' => $delta,
                            'line_total' => $delta,
                        ]);
                    } else {
                        $remainingCut = round(abs($delta), 2);
                        $items = $lockedInvoice->items->sortByDesc('line_total');
                        foreach ($items as $item) {
                            if ($remainingCut < 0.005) {
                                break;
                            }
                            $itemPaid = round((float) $item->allocations->sum('amount'), 2);
                            $itemTotal = round((float) $item->line_total, 2);
                            $reducible = max(0.0, round($itemTotal - $itemPaid, 2));
                            if ($reducible < 0.005) {
                                continue;
                            }
                            $cut = min($remainingCut, $reducible);
                            $updatedLineTotal = round($itemTotal - $cut, 2);
                            $qty = max(1, (int) $item->quantity);
                            $item->update([
                                'unit_amount' => round($updatedLineTotal / $qty, 2),
                                'line_total' => $updatedLineTotal,
                            ]);
                            $remainingCut = round($remainingCut - $cut, 2);
                        }
                    }

                    $newBalance = max(0.0, round($newTotal - $totalPaid, 2));
                    $newStatus = $newBalance <= 0.005 ? 'paid' : ($totalPaid > 0 ? 'partial' : 'unpaid');
                    $lockedInvoice->update([
                        'total_amount' => $newTotal,
                        'balance' => $newBalance,
                        'status' => $newStatus,
                    ]);

                    $entryDate = now()->toDateString();
                    $absDelta = abs($delta);
                    if ($delta > 0) {
                        LedgerEntry::create([
                            'school_id' => $lockedInvoice->school_id,
                            'student_id' => $lockedInvoice->student_id,
                            'invoice_id' => $lockedInvoice->id,
                            'entry_date' => $entryDate,
                            'account_code' => 'FEES_RECEIVABLE',
                            'type' => 'debit',
                            'amount' => $absDelta,
                            'description' => 'Reconciliation invoice adjustment (increase) for ' . $lockedInvoice->number,
                        ]);
                        LedgerEntry::create([
                            'school_id' => $lockedInvoice->school_id,
                            'student_id' => $lockedInvoice->student_id,
                            'invoice_id' => $lockedInvoice->id,
                            'entry_date' => $entryDate,
                            'account_code' => 'FEES_REVENUE',
                            'type' => 'credit',
                            'amount' => $absDelta,
                            'description' => 'Reconciliation invoice adjustment (increase) for ' . $lockedInvoice->number,
                        ]);
                    } else {
                        LedgerEntry::create([
                            'school_id' => $lockedInvoice->school_id,
                            'student_id' => $lockedInvoice->student_id,
                            'invoice_id' => $lockedInvoice->id,
                            'entry_date' => $entryDate,
                            'account_code' => 'FEES_RECEIVABLE',
                            'type' => 'credit',
                            'amount' => $absDelta,
                            'description' => 'Reconciliation invoice adjustment (decrease) for ' . $lockedInvoice->number,
                        ]);
                        LedgerEntry::create([
                            'school_id' => $lockedInvoice->school_id,
                            'student_id' => $lockedInvoice->student_id,
                            'invoice_id' => $lockedInvoice->id,
                            'entry_date' => $entryDate,
                            'account_code' => 'FEES_REVENUE',
                            'type' => 'debit',
                            'amount' => $absDelta,
                            'description' => 'Reconciliation invoice adjustment (decrease) for ' . $lockedInvoice->number,
                        ]);
                    }
                }

                // Optional residency sync
                $residencySynced = null;
                if (! empty($validated['sync_residency']) && $lockedInvoice->student_id) {
                    $isBoarding = $validated['sync_residency'] === 'boarding';
                    Student::where('school_id', $school->id)->whereKey($lockedInvoice->student_id)->update(['is_boarding' => $isBoarding]);
                    Enrollment::where('school_id', $school->id)
                        ->where('student_id', $lockedInvoice->student_id)
                        ->where('status', 'active')
                        ->update(['is_boarding' => $isBoarding, 'student_type' => $isBoarding ? 'boarding' : 'day']);
                    $residencySynced = $validated['sync_residency'];
                }

                AuditLog::create([
                    'school_id' => $school->id,
                    'user_id' => $user->id,
                    'action' => 'reconciliation_invoice_adjusted',
                    'module' => 'accounting',
                    'model_type' => Invoice::class,
                    'model_id' => $lockedInvoice->id,
                    'old_values' => [
                        'total_amount' => $oldTotal,
                        'balance' => $oldBalance,
                        'status' => $oldStatus,
                    ],
                    'new_values' => [
                        'total_amount' => $newTotal,
                        'balance' => (float) $lockedInvoice->balance,
                        'status' => $lockedInvoice->status,
                        'delta' => $delta,
                        'residency_synced' => $residencySynced,
                        'reason' => $validated['edit_reason'] ?? 'Adjusted to match Fee Register spreadsheet',
                    ],
                    'description' => 'Invoice ' . $lockedInvoice->number . ' adjusted from $' . number_format($oldTotal, 2) . ' to $' . number_format($newTotal, 2) . ' via Fee Register Reconciliation.',
                    'ip_address' => $request->ip(),
                    'user_agent' => substr((string) $request->userAgent(), 0, 255),
                ]);

                return $lockedInvoice->number;
            });
        } catch (ValidationException $e) {
            return redirect()->route('admin.reports.student-invoice-reconciliation', $request->only(['academic_year', 'term', 'fee_mode']))
                ->with('error', collect($e->errors())->flatten()->first() ?? 'Could not adjust invoice.');
        }

        return redirect()->route('admin.reports.student-invoice-reconciliation', $request->only(['academic_year', 'term', 'fee_mode']))
            ->with('status', "Invoice {$invoiceNumber} updated to $" . number_format($newTotal, 2) . ' and logged to Audit Log.');
    }

    public function reconcileCancelInvoice(Request $request, Invoice $invoice)
    {
        $user = Auth::user();
        $school = $user?->school;
        if (! $school || $invoice->school_id !== $school->id) {
            abort(403);
        }

        try {
            $invoiceNumber = DB::transaction(function () use ($invoice, $school, $user, $request) {
                $locked = Invoice::where('school_id', $school->id)->whereKey($invoice->id)->lockForUpdate()->firstOrFail();

                if ($locked->status === 'cancelled') {
                    throw ValidationException::withMessages(['invoice' => 'Invoice is already cancelled.']);
                }

                $totalPaid = round((float) $locked->allocations()->sum('amount'), 2);
                if ($totalPaid > 0.005) {
                    throw ValidationException::withMessages([
                        'invoice' => 'Invoice ' . $locked->number . ' has $' . number_format($totalPaid, 2) . ' in allocated payments and cannot be cancelled inline. Review its Finance tab first.',
                    ]);
                }

                $oldValues = $locked->only(['status', 'total_amount', 'balance']);
                $cancelAmount = round((float) $locked->balance, 2);

                $locked->update(['status' => 'cancelled', 'balance' => 0]);

                if ($cancelAmount > 0.005) {
                    $entryDate = now()->toDateString();
                    LedgerEntry::create([
                        'school_id' => $locked->school_id,
                        'student_id' => $locked->student_id,
                        'invoice_id' => $locked->id,
                        'entry_date' => $entryDate,
                        'account_code' => 'FEES_RECEIVABLE',
                        'type' => 'credit',
                        'amount' => $cancelAmount,
                        'description' => 'Reconciliation invoice cancellation for ' . $locked->number,
                    ]);
                    LedgerEntry::create([
                        'school_id' => $locked->school_id,
                        'student_id' => $locked->student_id,
                        'invoice_id' => $locked->id,
                        'entry_date' => $entryDate,
                        'account_code' => 'FEES_REVENUE',
                        'type' => 'debit',
                        'amount' => $cancelAmount,
                        'description' => 'Reconciliation invoice cancellation for ' . $locked->number,
                    ]);
                }

                AuditLog::create([
                    'school_id' => $school->id,
                    'user_id' => $user->id,
                    'action' => 'reconciliation_invoice_cancelled',
                    'module' => 'accounting',
                    'model_type' => Invoice::class,
                    'model_id' => $locked->id,
                    'old_values' => $oldValues,
                    'new_values' => ['status' => 'cancelled', 'balance' => 0, 'reason' => trim((string) $request->input('edit_reason', 'Cancelled duplicate/extra unpaid invoice via Fee Register Reconciliation'))],
                    'description' => 'Unpaid invoice ' . $locked->number . ' cancelled via Fee Register Reconciliation.',
                    'ip_address' => $request->ip(),
                    'user_agent' => substr((string) $request->userAgent(), 0, 255),
                ]);

                return $locked->number;
            });
        } catch (ValidationException $e) {
            return redirect()->route('admin.reports.student-invoice-reconciliation', $request->only(['academic_year', 'term', 'fee_mode']))
                ->with('error', collect($e->errors())->flatten()->first() ?? 'Could not cancel invoice.');
        }

        return redirect()->route('admin.reports.student-invoice-reconciliation', $request->only(['academic_year', 'term', 'fee_mode']))
            ->with('status', "Unpaid invoice {$invoiceNumber} cancelled and logged to Audit Log.");
    }

    private function reconciliationCacheKey(int $schoolId, int $userId): string
    {
        return "fee_register_recon:{$schoolId}:{$userId}";
    }

    private function buildStudentInvoiceReconciliationData(Request $request, $school, string $cacheKey): array
    {
        $cachedSheet = Cache::get($cacheKey);
        $academicYear = trim((string) $request->input('academic_year', $cachedSheet['academic_year'] ?? date('Y')));
        $term = trim((string) $request->input('term', $cachedSheet['term'] ?? 'Term 1'));
        $residency = trim((string) $request->input('residency', ''));
        $onlyMultiple = $request->boolean('only_multiple');
        $search = trim((string) $request->input('search', ''));
        $feeMode = in_array($request->input('fee_mode'), ['direct', 'divide_by_3'], true)
            ? (string) $request->input('fee_mode')
            : ($cachedSheet['fee_mode'] ?? 'direct');

        $availableYears = DB::table('invoices')
            ->where('school_id', $school->id)
            ->whereNotNull('academic_year')
            ->where('academic_year', '!=', '')
            ->distinct()
            ->orderByDesc('academic_year')
            ->pluck('academic_year');

        // 1. Lightweight query for all non-cancelled ERP invoices in the selected year/term
        $invoiceQuery = DB::table('invoices')
            ->leftJoin('students', 'students.id', '=', 'invoices.student_id')
            ->where('invoices.school_id', $school->id)
            ->whereNotIn('invoices.status', ['cancelled', 'void', 'deleted'])
            ->select([
                'invoices.id',
                'invoices.number',
                'invoices.student_id',
                'invoices.academic_year',
                'invoices.term',
                'invoices.total_amount',
                'invoices.balance',
                'invoices.status as invoice_status',
                'students.first_name',
                'students.other_names',
                'students.last_name',
                'students.admission_number',
                'students.registration_number',
                'students.grade',
                'students.class_name',
                'students.is_boarding',
                'students.status as student_status',
            ]);

        if ($academicYear !== '' && $academicYear !== 'all') {
            $invoiceQuery->where('invoices.academic_year', $academicYear);
        }
        if ($term !== '' && $term !== 'all') {
            $invoiceQuery->whereIn('invoices.term', $this->reconciliationTermLabels($term));
        }

        $erpByStudent = [];
        foreach ($invoiceQuery->orderBy('invoices.id')->cursor() as $inv) {
            $sid = (int) ($inv->student_id ?? 0);
            if (! isset($erpByStudent[$sid])) {
                $surname = trim((string) ($inv->last_name ?? ''));
                $given = trim(implode(' ', array_filter([$inv->first_name ?? '', $inv->other_names ?? ''])));
                $erpByStudent[$sid] = [
                    'student_id' => $sid,
                    'surname' => $surname,
                    'given_names' => $given,
                    'display_name' => $surname !== '' ? "{$surname}, {$given}" : ($given !== '' ? $given : "Student #{$sid}"),
                    'admission_number' => trim((string) ($inv->admission_number ?? '')),
                    'registration_number' => trim((string) ($inv->registration_number ?? '')),
                    'grade' => trim((string) ($inv->grade ?? '')),
                    'class_name' => trim((string) ($inv->class_name ?? '')),
                    'is_boarding' => (bool) ($inv->is_boarding ?? false),
                    'residency' => ! empty($inv->is_boarding) ? 'BOARDER' : 'DAY',
                    'student_status' => (string) ($inv->student_status ?? 'unknown'),
                    'invoice_count' => 0,
                    'total_invoiced' => 0.0,
                    'total_balance' => 0.0,
                    'total_paid' => 0.0,
                    'invoices' => [],
                ];
            }
            $invoiced = (float) $inv->total_amount;
            $balance = (float) $inv->balance;
            $erpByStudent[$sid]['invoice_count']++;
            $erpByStudent[$sid]['total_invoiced'] += $invoiced;
            $erpByStudent[$sid]['total_balance'] += $balance;
            $erpByStudent[$sid]['total_paid'] += max(0.0, $invoiced - $balance);
            $erpByStudent[$sid]['invoices'][] = [
                'id' => (int) $inv->id,
                'number' => (string) $inv->number,
                'term' => (string) $inv->term,
                'total_amount' => $invoiced,
                'balance' => $balance,
                'status' => (string) $inv->invoice_status,
            ];
        }

        // Sort strictly alphabetically A-Z by surname, then given_names, then student_id
        uasort($erpByStudent, function ($a, $b) {
            $cmp = strcasecmp($a['surname'], $b['surname']);
            if ($cmp !== 0) {
                return $cmp;
            }
            $cmp = strcasecmp($a['given_names'], $b['given_names']);
            return $cmp !== 0 ? $cmp : ($a['student_id'] <=> $b['student_id']);
        });

        // Filtered alphabetical register for Mode 1
        $registerRows = collect(array_values($erpByStudent))->filter(function ($row) use ($residency, $onlyMultiple, $search) {
            if ($residency === 'boarding' && ! $row['is_boarding']) {
                return false;
            }
            if ($residency === 'day' && $row['is_boarding']) {
                return false;
            }
            if ($onlyMultiple && $row['invoice_count'] <= 1) {
                return false;
            }
            if ($search !== '') {
                $needle = mb_strtolower($search);
                $haystack = mb_strtolower(implode(' ', [
                    $row['student_id'],
                    $row['surname'],
                    $row['given_names'],
                    $row['admission_number'],
                    $row['registration_number'],
                    $row['grade'],
                    $row['class_name'],
                ]));
                if (! str_contains($haystack, $needle)) {
                    return false;
                }
            }
            return true;
        })->values();

        $registerSummary = [
            'students_count' => $registerRows->count(),
            'total_invoices' => $registerRows->sum('invoice_count'),
            'multiple_invoice_students' => $registerRows->where('invoice_count', '>', 1)->count(),
            'total_invoiced' => $registerRows->sum('total_invoiced'),
            'total_paid' => $registerRows->sum('total_paid'),
            'total_balance' => $registerRows->sum('total_balance'),
        ];

        // 2. Mode 2: Cached Spreadsheet Reconciliation (re-evaluated live against ERP on every load)
        $reconciliation = null;
        if (! empty($cachedSheet['rows'])) {
            $sheetRows = $cachedSheet['rows'];

            // Build lookup indices on ERP invoiced students
                $byNumber = [];
                $byFullName = [];
                $byShortName = [];
                foreach ($erpByStudent as $sid => $row) {
                    foreach ([$row['admission_number'], $row['registration_number']] as $num) {
                        $tok = $this->normalizeReconciliationToken($num);
                        if ($tok !== '' && strlen($tok) >= 3) {
                            $byNumber[$tok][] = $sid;
                        }
                    }
                    $fullTok = $this->normalizeReconciliationToken($row['surname'] . ' ' . $row['given_names']);
                    if ($fullTok !== '') {
                        $byFullName[$fullTok][] = $sid;
                    }
                    $firstOnly = trim(explode(' ', $row['given_names'])[0] ?? '');
                    $shortTok = $this->normalizeReconciliationToken($row['surname'] . ' ' . $firstOnly);
                    if ($shortTok !== '') {
                        $byShortName[$shortTok][] = $sid;
                    }
                }

                // Also build a lightweight lookup of ALL active school students (for Sheet-Only students so we can link to their Finance tab!)
                $allSchoolStudentsByName = [];
                $allSchoolStudentsByNumber = [];
                foreach (DB::table('students')->where('school_id', $school->id)->where('status', '!=', 'archived')->select(['id', 'first_name', 'other_names', 'last_name', 'admission_number', 'registration_number'])->cursor() as $st) {
                    foreach ([$st->admission_number, $st->registration_number] as $num) {
                        $tok = $this->normalizeReconciliationToken((string) $num);
                        if ($tok !== '' && strlen($tok) >= 3) {
                            $allSchoolStudentsByNumber[$tok] = (int) $st->id;
                        }
                    }
                    $tokFull = $this->normalizeReconciliationToken(($st->last_name ?? '') . ' ' . ($st->first_name ?? '') . ' ' . ($st->other_names ?? ''));
                    if ($tokFull !== '') {
                        $allSchoolStudentsByName[$tokFull] = (int) $st->id;
                    }
                    $tokShort = $this->normalizeReconciliationToken(($st->last_name ?? '') . ' ' . ($st->first_name ?? ''));
                    if ($tokShort !== '' && ! isset($allSchoolStudentsByName[$tokShort])) {
                        $allSchoolStudentsByName[$tokShort] = (int) $st->id;
                    }
                }

                $matchedErpIds = [];
                $reconRows = [];

                foreach ($sheetRows as $sRow) {
                    $matchedSid = null;
                    $numTok = $this->normalizeReconciliationToken($sRow['student_number']);
                    if ($numTok !== '' && isset($byNumber[$numTok])) {
                        foreach ($byNumber[$numTok] as $candidateSid) {
                            if (! isset($matchedErpIds[$candidateSid])) {
                                $matchedSid = $candidateSid;
                                break;
                            }
                        }
                    }
                    if ($matchedSid === null) {
                        $fullTok = $this->normalizeReconciliationToken($sRow['surname'] . ' ' . $sRow['given_names']);
                        if ($fullTok !== '' && isset($byFullName[$fullTok])) {
                            foreach ($byFullName[$fullTok] as $candidateSid) {
                                if (! isset($matchedErpIds[$candidateSid])) {
                                    $matchedSid = $candidateSid;
                                    break;
                                }
                            }
                        }
                    }
                    if ($matchedSid === null) {
                        $firstOnly = trim(explode(' ', $sRow['given_names'])[0] ?? '');
                        $shortTok = $this->normalizeReconciliationToken($sRow['surname'] . ' ' . $firstOnly);
                        if ($shortTok !== '' && isset($byShortName[$shortTok])) {
                            foreach ($byShortName[$shortTok] as $candidateSid) {
                                if (! isset($matchedErpIds[$candidateSid])) {
                                    $matchedSid = $candidateSid;
                                    break;
                                }
                            }
                        }
                    }

                    $sheetFee = round((float) $sRow['expected_fee'], 2);

                    if ($matchedSid !== null) {
                        $matchedErpIds[$matchedSid] = true;
                        $erp = $erpByStudent[$matchedSid];
                        $erpFee = round((float) $erp['total_invoiced'], 2);
                        $variance = round($erpFee - $sheetFee, 2);

                        $sheetCatNorm = strtoupper(trim($sRow['category']));
                        $sheetIsBoarder = str_contains($sheetCatNorm, 'BOARD');
                        $sheetIsDay = $sheetCatNorm === 'DAY' || $sheetCatNorm === 'D';

                        if ($erp['invoice_count'] > 1) {
                            $status = 'duplicate_in_erp';
                            $diagnosis = "Duplicate invoicing: {$erp['invoice_count']} active invoices raised in ERP. Cancel/credit the duplicate invoice.";
                        } elseif (abs($variance) < 0.01) {
                            $status = 'matched_exact';
                            $diagnosis = 'Matched exactly ($0.00 variance).';
                        } else {
                            $status = 'amount_mismatch';
                            if ($erp['is_boarding'] && $sheetIsDay) {
                                $diagnosis = 'Residency mismatch: ERP billed as BOARDER, spreadsheet shows DAY. Update residency & issue Credit Note.';
                            } elseif (! $erp['is_boarding'] && $sheetIsBoarder) {
                                $diagnosis = 'Residency mismatch: ERP billed as DAY, spreadsheet shows BOARDER. Update residency & adjust invoice.';
                            } elseif ($variance > 0) {
                                $diagnosis = 'ERP raised $' . number_format($variance, 2) . ' more than spreadsheet (check form rate, levies, or scholarship).';
                            } else {
                                $diagnosis = 'ERP raised $' . number_format(abs($variance), 2) . ' less than spreadsheet (check form rate or levies).';
                            }
                        }

                        $reconRows[] = [
                            'status' => $status,
                            'surname' => $erp['surname'] ?: $sRow['surname'],
                            'given_names' => $erp['given_names'] ?: $sRow['given_names'],
                            'display_name' => $erp['display_name'],
                            'student_id' => $erp['student_id'],
                            'student_number' => $sRow['student_number'] ?: ($erp['admission_number'] ?: $erp['registration_number']),
                            'erp_category' => $erp['residency'],
                            'sheet_category' => $sRow['category'] ?: '—',
                            'invoice_count' => $erp['invoice_count'],
                            'invoices' => $erp['invoices'],
                            'erp_invoiced' => $erpFee,
                            'sheet_expected' => $sheetFee,
                            'variance' => $variance,
                            'diagnosis' => $diagnosis,
                        ];
                    } else {
                        // In Spreadsheet Only (not invoiced in ERP)
                        if ($sheetFee <= 0) {
                            continue; // Skip 0-billed placeholder rows in spreadsheet
                        }
                        $linkedSid = null;
                        if ($numTok !== '' && isset($allSchoolStudentsByNumber[$numTok])) {
                            $linkedSid = $allSchoolStudentsByNumber[$numTok];
                        } else {
                            $fullTok = $this->normalizeReconciliationToken($sRow['surname'] . ' ' . $sRow['given_names']);
                            $firstOnly = trim(explode(' ', $sRow['given_names'])[0] ?? '');
                            $shortTok = $this->normalizeReconciliationToken($sRow['surname'] . ' ' . $firstOnly);
                            $linkedSid = $allSchoolStudentsByName[$fullTok] ?? $allSchoolStudentsByName[$shortTok] ?? null;
                        }

                        $reconRows[] = [
                            'status' => 'sheet_only',
                            'surname' => $sRow['surname'],
                            'given_names' => $sRow['given_names'],
                            'display_name' => trim($sRow['surname'] . ', ' . $sRow['given_names'], ', '),
                            'student_id' => $linkedSid,
                            'student_number' => $sRow['student_number'],
                            'erp_category' => '—',
                            'sheet_category' => $sRow['category'] ?: '—',
                            'invoice_count' => 0,
                            'invoices' => [],
                            'erp_invoiced' => 0.0,
                            'sheet_expected' => $sheetFee,
                            'variance' => round(-$sheetFee, 2),
                            'diagnosis' => $linkedSid
                                ? 'Student exists in ERP (ID #' . $linkedSid . ') with 0 invoices for this term — raise invoice or check spelling.'
                                : 'In spreadsheet only — not matched to any invoiced ERP student (check spelling or create student & invoice).',
                        ];
                    }
                }

                // Remaining ERP invoiced students not found on the spreadsheet
                foreach ($erpByStudent as $sid => $erp) {
                    if (isset($matchedErpIds[$sid])) {
                        continue;
                    }
                    $erpFee = round((float) $erp['total_invoiced'], 2);
                    $status = $erp['invoice_count'] > 1 ? 'duplicate_in_erp' : 'erp_only';
                    $diagnosis = $erp['student_status'] === 'archived'
                        ? 'Archived student still has active invoice(s) in ERP — cancel/credit invoice.'
                        : ($erp['invoice_count'] > 1
                            ? "Not matched on spreadsheet AND has {$erp['invoice_count']} invoices in ERP — verify duplicate profile/invoice."
                            : 'Invoiced in ERP but not matched on spreadsheet (check spelling difference, duplicate profile, or transferred student).');

                    $reconRows[] = [
                        'status' => $status,
                        'surname' => $erp['surname'],
                        'given_names' => $erp['given_names'],
                        'display_name' => $erp['display_name'],
                        'student_id' => $erp['student_id'],
                        'student_number' => $erp['admission_number'] ?: $erp['registration_number'],
                        'erp_category' => $erp['residency'],
                        'sheet_category' => '—',
                        'invoice_count' => $erp['invoice_count'],
                        'invoices' => $erp['invoices'],
                        'erp_invoiced' => $erpFee,
                        'sheet_expected' => 0.0,
                        'variance' => $erpFee,
                        'diagnosis' => $diagnosis,
                    ];
                }

                // Sort reconciliation rows strictly A-Z by surname, then given_names
                usort($reconRows, function ($a, $b) {
                    $cmp = strcasecmp($a['surname'], $b['surname']);
                    return $cmp !== 0 ? $cmp : strcasecmp($a['given_names'], $b['given_names']);
                });

                $reconCollection = collect($reconRows);
                $erpTotal = round((float) $reconCollection->sum('erp_invoiced'), 2);
                $sheetTotal = round((float) $reconCollection->sum('sheet_expected'), 2);

                $reconciliation = [
                    'filename' => $cachedSheet['filename'] ?? 'Uploaded Fee Register',
                    'fee_mode' => $cachedSheet['fee_mode'] ?? $feeMode,
                    'rows' => $reconCollection,
                    'summary' => [
                        'erp_total' => $erpTotal,
                        'sheet_total' => $sheetTotal,
                        'net_variance' => round($erpTotal - $sheetTotal, 2),
                        'matched_exact_count' => $reconCollection->where('status', 'matched_exact')->count(),
                        'duplicate_count' => $reconCollection->where('status', 'duplicate_in_erp')->count(),
                        'duplicate_variance' => round((float) $reconCollection->where('status', 'duplicate_in_erp')->sum('variance'), 2),
                        'mismatch_count' => $reconCollection->where('status', 'amount_mismatch')->count(),
                        'mismatch_variance' => round((float) $reconCollection->where('status', 'amount_mismatch')->sum('variance'), 2),
                        'erp_only_count' => $reconCollection->where('status', 'erp_only')->count(),
                        'erp_only_variance' => round((float) $reconCollection->where('status', 'erp_only')->sum('variance'), 2),
                        'sheet_only_count' => $reconCollection->where('status', 'sheet_only')->count(),
                        'sheet_only_variance' => round((float) $reconCollection->where('status', 'sheet_only')->sum('variance'), 2),
                    ],
                ];
        }

        return [
            'school' => $school,
            'availableYears' => $availableYears,
            'registerRows' => $registerRows,
            'registerSummary' => $registerSummary,
            'reconciliation' => $reconciliation,
            'filters' => [
                'academic_year' => $academicYear,
                'term' => $term,
                'residency' => $residency,
                'only_multiple' => $onlyMultiple,
                'search' => $search,
                'fee_mode' => $feeMode,
            ],
        ];
    }

    private function parseFeeRegisterFile(string $path, string $extension, string $feeMode): array
    {
        $rawRows = [];
        if (in_array($extension, ['csv', 'txt'], true)) {
            $handle = fopen($path, 'r');
            if ($handle === false) {
                throw new \RuntimeException('Unable to open uploaded CSV file.');
            }
            while (($data = fgetcsv($handle)) !== false) {
                $rawRows[] = $data;
            }
            fclose($handle);
        } else {
            $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($path);
            $rawRows = $spreadsheet->getActiveSheet()->toArray(null, true, false, false);
        }

        // Auto-detect header row containing SURNAME and NAME
        $headerIdx = null;
        $surnameCol = 1;
        $nameCol = 2;
        $studentNoCol = 0;
        $categoryCol = 4;
        $expectedFeeCol = 5;

        foreach ($rawRows as $idx => $row) {
            if ($idx > 25) {
                break;
            }
            $upper = array_map(static fn ($v) => strtoupper(trim((string) $v)), $row);
            $sPos = array_search('SURNAME', $upper, true);
            $nPos = array_search('NAME', $upper, true);
            if ($sPos !== false && $nPos !== false) {
                $headerIdx = $idx;
                $surnameCol = (int) $sPos;
                $nameCol = (int) $nPos;
                $studentNoCol = max(0, $surnameCol - 1);
                $catPos = array_search('CATEGORY', $upper, true);
                $categoryCol = $catPos !== false ? (int) $catPos : ($nameCol + 2);
                $expectedFeeCol = $categoryCol + 1;
                break;
            }
        }

        $startIdx = $headerIdx !== null ? ($headerIdx + 1) : 0;
        $parsed = [];

        for ($i = $startIdx; $i < count($rawRows); $i++) {
            $row = $rawRows[$i];
            $col0 = trim((string) ($row[$studentNoCol] ?? ''));
            $surname = trim((string) ($row[$surnameCol] ?? ''));
            $given = trim((string) ($row[$nameCol] ?? ''));
            $category = trim((string) ($row[$categoryCol] ?? ''));
            $rawFee = trim((string) ($row[$expectedFeeCol] ?? ''));

            // Skip sub-header / blank / totals rows
            $upperSurname = strtoupper($surname);
            $upperCol0 = strtoupper($col0);
            if ($upperSurname === 'TOTALS' || $upperSurname === 'TOTAL' || $upperCol0 === 'TOTALS' || $upperCol0 === 'NUMBER' || str_contains($upperSurname, 'SURNAME')) {
                continue;
            }
            if ($surname === '' && $given === '') {
                continue;
            }
            // Skip multi-line header continuations (e.g. "TERM 1 - 2026" in fee col with blank surname)
            if ($rawFee !== '' && ! is_numeric(str_replace([',', '$', ' '], '', $rawFee)) && strtoupper($rawFee) !== 'NAN') {
                continue;
            }

            $fee = $this->parseFeeAmount($rawFee);
            if ($feeMode === 'divide_by_3' && $fee > 0) {
                $fee = round($fee / 3, 2);
            }

            // Treat col0 as student_number only if it looks like a code (e.g. H26/1/002), not just a plain sequential line number
            $studentNumber = (str_contains($col0, '/') || preg_match('/[A-Za-z]/', $col0)) ? $col0 : '';

            $parsed[] = [
                'student_number' => $studentNumber,
                'surname' => $surname,
                'given_names' => $given,
                'category' => $category,
                'expected_fee' => $fee,
            ];
        }

        return $parsed;
    }

    private function parseFeeAmount(string $value): float
    {
        $clean = str_replace([',', '$', ' '], '', trim($value));
        if ($clean === '' || ! is_numeric($clean)) {
            return 0.0;
        }
        return round((float) $clean, 2);
    }

    private function normalizeReconciliationToken(string $value): string
    {
        return mb_strtolower(preg_replace('/[^\pL\pN]+/u', '', trim($value)) ?? '');
    }

    private function reconciliationTermLabels(string $term): array
    {
        $normalized = preg_replace('/[^a-z0-9]/', '', mb_strtolower(trim($term)));

        return match ($normalized) {
            '1', 'term1', 'firstterm' => ['1', 'Term 1', 'Term1', 'First Term'],
            '2', 'term2', 'secondterm' => ['2', 'Term 2', 'Term2', 'Second Term'],
            '3', 'term3', 'thirdterm' => ['3', 'Term 3', 'Term3', 'Third Term'],
            default => [$term],
        };
    }
}
