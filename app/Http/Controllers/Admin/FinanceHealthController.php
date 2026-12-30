<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Invoice;
use App\Models\School;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class FinanceHealthController extends Controller
{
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

    public function index(Request $request)
    {
        $user = Auth::user();
        $school = $this->resolveSchool($user);

        if (! $school) {
            abort(400, 'No school context available for this user.');
        }

        $schoolId = (int) $school->id;

        // Available years & terms for the "Missing Term Invoices" diagnostic
        $yearOptions = DB::table('invoices')
            ->where('school_id', $schoolId)
            ->whereNotNull('academic_year')
            ->where('academic_year', '!=', '')
            ->distinct()
            ->orderByDesc('academic_year')
            ->pluck('academic_year')
            ->values();

        if ($yearOptions->isEmpty()) {
            $yearOptions = collect([date('Y')]);
        }

        $selectedYear = trim((string) $request->input('academic_year', (string) $yearOptions->first()));
        $termOptions = ['Term 1', 'Term 2', 'Term 3'];
        $selectedTerm = trim((string) $request->input('term', ''));
        if (! in_array($selectedTerm, $termOptions, true)) {
            $latestTerm = DB::table('invoices')
                ->where('school_id', $schoolId)
                ->where('academic_year', $selectedYear)
                ->whereIn('term', $termOptions)
                ->orderByDesc('id')
                ->value('term');
            $selectedTerm = $latestTerm ?: 'Term 1';
        }

        // 1. Unallocated Advance Credits vs Open Invoices
        $advanceCreditsSub = DB::table('payments')
            ->where('school_id', $schoolId)
            ->where('is_advance', true)
            ->where('advance_balance', '>', 0.005)
            ->groupBy('student_id')
            ->selectRaw('student_id, SUM(advance_balance) as advance_total, COUNT(*) as advance_count');

        $openInvoicesSub = DB::table('invoices')
            ->where('school_id', $schoolId)
            ->where('status', '!=', 'cancelled')
            ->where('balance', '>', 0.005)
            ->groupBy('student_id')
            ->selectRaw('student_id, SUM(balance) as open_balance, COUNT(*) as open_invoice_count');

        $advanceBase = DB::table('students as s')
            ->joinSub($advanceCreditsSub, 'adv', 'adv.student_id', '=', 's.id')
            ->joinSub($openInvoicesSub, 'inv', 'inv.student_id', '=', 's.id')
            ->where('s.school_id', $schoolId);

        $advanceSummary = (clone $advanceBase)
            ->selectRaw('COUNT(*) as student_count, COALESCE(SUM(adv.advance_total), 0) as total_credit')
            ->first();

        $advanceRows = (clone $advanceBase)
            ->select([
                's.id as student_id',
                's.first_name',
                's.last_name',
                's.admission_number',
                's.grade',
                's.class_name',
                'adv.advance_total',
                'adv.advance_count',
                'inv.open_balance',
                'inv.open_invoice_count',
            ])
            ->orderByDesc('adv.advance_total')
            ->limit(50)
            ->get();

        // 2. Invoice Balance Mismatches (stored balance vs total_amount - SUM(payment_allocations))
        $allocSumSub = DB::table('payment_allocations')
            ->groupBy('invoice_id')
            ->selectRaw('invoice_id, SUM(amount) as paid_sum');

        $mismatchBase = DB::table('invoices as i')
            ->leftJoinSub($allocSumSub, 'pa', 'pa.invoice_id', '=', 'i.id')
            ->leftJoin('students as s', 's.id', '=', 'i.student_id')
            ->where('i.school_id', $schoolId)
            ->where('i.status', '!=', 'cancelled')
            ->whereRaw('ABS(i.balance - GREATEST(0, i.total_amount - COALESCE(pa.paid_sum, 0))) > 0.01');

        $mismatchCount = (clone $mismatchBase)->count();
        $mismatchRows = (clone $mismatchBase)
            ->select([
                'i.id',
                'i.number',
                'i.student_id',
                'i.academic_year',
                'i.term',
                'i.status',
                'i.total_amount',
                'i.balance as stored_balance',
                DB::raw('COALESCE(pa.paid_sum, 0) as allocated_paid'),
                DB::raw('GREATEST(0, i.total_amount - COALESCE(pa.paid_sum, 0)) as expected_balance'),
                's.first_name',
                's.last_name',
            ])
            ->orderByDesc('i.id')
            ->limit(50)
            ->get();

        // 3. Enrolled Active Students Missing Term Invoice
        $missingInvoiceBase = DB::table('enrollments as e')
            ->join('students as s', function ($join) use ($schoolId) {
                $join->on('s.id', '=', 'e.student_id')
                    ->where('s.school_id', '=', $schoolId)
                    ->where('s.status', '=', 'active');
            })
            ->leftJoin('invoices as i', function ($join) use ($schoolId, $selectedYear, $selectedTerm) {
                $join->on('i.student_id', '=', 'e.student_id')
                    ->where('i.school_id', '=', $schoolId)
                    ->where('i.academic_year', '=', $selectedYear)
                    ->where('i.term', '=', $selectedTerm)
                    ->where('i.status', '!=', 'cancelled');
            })
            ->where('e.school_id', $schoolId)
            ->where('e.academic_year', $selectedYear)
            ->where(function ($q) use ($selectedTerm) {
                $q->where('e.term', $selectedTerm)
                    ->orWhereNull('e.term')
                    ->orWhere('e.term', '');
            })
            ->whereNull('i.id');

        $missingInvoiceCount = (clone $missingInvoiceBase)->distinct()->count('s.id');
        $missingInvoiceRows = (clone $missingInvoiceBase)
            ->select([
                's.id as student_id',
                's.first_name',
                's.last_name',
                's.admission_number',
                's.is_boarding',
                'e.grade',
                'e.class_name',
            ])
            ->distinct()
            ->orderBy('e.grade')
            ->orderBy('s.last_name')
            ->orderBy('s.first_name')
            ->limit(50)
            ->get();

        // 4. Unmatched Bank Statement Credits by Bank Account
        $unmatchedBankRows = DB::table('bank_transactions as bt')
            ->leftJoin('accounts as a', 'a.id', '=', 'bt.account_id')
            ->where('bt.school_id', $schoolId)
            ->where('bt.transaction_type', 'credit')
            ->where('bt.status', 'unmatched')
            ->groupBy('bt.account_id', 'a.code', 'a.name')
            ->selectRaw('bt.account_id, a.code as account_code, a.name as account_name, COUNT(*) as pending_count, COALESCE(SUM(bt.amount), 0) as pending_total, MIN(bt.transaction_date) as oldest_date')
            ->orderByDesc('pending_count')
            ->get();

        $totalUnmatchedBankCount = (int) $unmatchedBankRows->sum('pending_count');
        $totalUnmatchedBankAmount = (float) $unmatchedBankRows->sum('pending_total');

        // 5. Latest local backup & system runtime status
        $latestBackup = null;
        $backupDir = storage_path('app/backups');
        if (is_dir($backupDir)) {
            $files = glob($backupDir . DIRECTORY_SEPARATOR . '*.{sql,gz,zip}', GLOB_BRACE) ?: [];
            if (! empty($files)) {
                usort($files, fn ($a, $b) => filemtime($b) <=> filemtime($a));
                $newest = $files[0];
                $latestBackup = [
                    'name' => basename($newest),
                    'modified_at' => date('Y-m-d H:i', filemtime($newest)),
                    'size_kb' => round(filesize($newest) / 1024, 1),
                    'count' => count($files),
                ];
            }
        }

        $systemInfo = [
            'laravel' => app()->version(),
            'php' => PHP_VERSION,
            'queue' => config('queue.default'),
            'cache' => config('cache.default'),
        ];

        return view('admin.finance.health-check', [
            'school' => $school,
            'yearOptions' => $yearOptions,
            'termOptions' => $termOptions,
            'selectedYear' => $selectedYear,
            'selectedTerm' => $selectedTerm,
            'advanceStudentCount' => (int) ($advanceSummary->student_count ?? 0),
            'advanceTotalCredit' => (float) ($advanceSummary->total_credit ?? 0),
            'advanceRows' => $advanceRows,
            'mismatchCount' => $mismatchCount,
            'mismatchRows' => $mismatchRows,
            'missingInvoiceCount' => $missingInvoiceCount,
            'missingInvoiceRows' => $missingInvoiceRows,
            'unmatchedBankRows' => $unmatchedBankRows,
            'totalUnmatchedBankCount' => $totalUnmatchedBankCount,
            'totalUnmatchedBankAmount' => $totalUnmatchedBankAmount,
            'latestBackup' => $latestBackup,
            'systemInfo' => $systemInfo,
        ]);
    }

    public function recalculateInvoiceBalances(Request $request)
    {
        $user = Auth::user();
        $school = $this->resolveSchool($user);

        if (! $school) {
            abort(403);
        }

        $schoolId = (int) $school->id;

        $allocSumSub = DB::table('payment_allocations')
            ->groupBy('invoice_id')
            ->selectRaw('invoice_id, SUM(amount) as paid_sum');

        $mismatches = DB::table('invoices as i')
            ->leftJoinSub($allocSumSub, 'pa', 'pa.invoice_id', '=', 'i.id')
            ->where('i.school_id', $schoolId)
            ->where('i.status', '!=', 'cancelled')
            ->whereRaw('ABS(i.balance - GREATEST(0, i.total_amount - COALESCE(pa.paid_sum, 0))) > 0.01')
            ->select([
                'i.id',
                'i.number',
                'i.total_amount',
                'i.balance',
                'i.status',
                DB::raw('COALESCE(pa.paid_sum, 0) as paid_sum'),
                DB::raw('GREATEST(0, i.total_amount - COALESCE(pa.paid_sum, 0)) as expected_balance'),
            ])
            ->limit(250)
            ->get();

        if ($mismatches->isEmpty()) {
            return redirect()
                ->route('admin.finance.health-check', $request->only(['academic_year', 'term']))
                ->with('status', 'All invoice balances are already in sync with payment allocations.');
        }

        $updatedCount = 0;

        DB::transaction(function () use ($mismatches, $schoolId, $user, &$updatedCount) {
            foreach ($mismatches as $row) {
                $expectedBalance = round((float) $row->expected_balance, 2);
                $paidSum = round((float) $row->paid_sum, 2);

                $newStatus = $expectedBalance <= 0.005
                    ? 'paid'
                    : ($paidSum > 0.005 ? 'partial' : 'unpaid');

                Invoice::where('school_id', $schoolId)
                    ->where('id', $row->id)
                    ->update([
                        'balance' => $expectedBalance,
                        'status' => $newStatus,
                    ]);

                $updatedCount++;
            }

            AuditLog::create([
                'school_id' => $schoolId,
                'user_id' => $user?->id,
                'action' => 'recalculate_balances',
                'module' => 'accounting',
                'model_type' => Invoice::class,
                'model_id' => null,
                'description' => "Recalculated {$updatedCount} mismatched invoice balance(s) from Finance Health Check.",
                'new_values' => ['updated_count' => $updatedCount],
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
            ]);
        });

        return redirect()
            ->route('admin.finance.health-check', $request->only(['academic_year', 'term']))
            ->with('status', "Recalculated {$updatedCount} invoice balance(s) cleanly and logged to the Audit Trail.");
    }
}
