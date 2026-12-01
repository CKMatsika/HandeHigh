<?php

namespace App\Services;

use App\Models\Account;
use App\Models\JournalBatch;
use App\Models\JournalEntry;
use App\Models\AccountBalance;
use App\Models\School;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AccountingService
{
    private ?\App\Services\Finance\FinancialAccountResolver $financialAccountResolver = null;
    private ?\App\Services\Finance\FeeRevenueAccountResolver $feeRevenueResolver = null;

    /**
     * Create a journal batch with entries
     *
     * @param array $data
     * @return JournalBatch
     * @throws \Exception
     */
    public function createJournalBatch(array $data): JournalBatch
    {
        DB::beginTransaction();

        try {
            // Period Validation: ensure accounting period is open for transaction date
            app(\App\Services\Finance\AccountingPeriodService::class)->assertPeriodOpen(
                $data['transaction_date'],
                $data['school_id'],
                'create or post journal batch'
            );

            // Validate entries are balanced
            $debitTotal = collect($data['entries'])->where('entry_type', 'debit')->sum('amount');
            $creditTotal = collect($data['entries'])->where('entry_type', 'credit')->sum('amount');

            if (abs($debitTotal - $creditTotal) > 0.01) {
                throw new \Exception('Journal entries are not balanced. Debits: ' . $debitTotal . ', Credits: ' . $creditTotal);
            }

            // Validate all accounts are postable, active, and belong to the correct school tenant
            $accountIds = collect($data['entries'])->pluck('account_id')->unique();
            $accounts = Account::whereIn('id', $accountIds)->lockForUpdate()->get()->keyBy('id');

            foreach ($data['entries'] as $entryData) {
                $acc = $accounts->get($entryData['account_id']);
                if (! $acc) {
                    throw new \InvalidArgumentException("Account ID {$entryData['account_id']} not found.");
                }
                if (! $acc->is_postable) {
                    throw new \InvalidArgumentException("Cannot post journal entry to non-postable header account: {$acc->code} - {$acc->name}.");
                }
                if (! $acc->is_active) {
                    throw new \InvalidArgumentException("Cannot post journal entry to deactivated account: {$acc->code} - {$acc->name}.");
                }
                if ($acc->school_id !== (int) $data['school_id']) {
                    throw new \InvalidArgumentException("Cross-tenant violation: Account {$acc->code} does not belong to school {$data['school_id']}.");
                }
            }

            // Create batch with retry on rare concurrent batch_number collision
            $batch = null;
            for ($attempt = 1; $attempt <= 5; $attempt++) {
                $batchNumber = $this->generateBatchNumber();

                try {
                    $batch = JournalBatch::create([
                        'school_id' => $data['school_id'],
                        'batch_number' => $batchNumber,
                        'transaction_date' => $data['transaction_date'],
                        'reference_number' => $data['reference_number'] ?? null,
                        'description' => $data['description'],
                        'source_type' => $data['source_type'] ?? 'manual',
                        'source_id' => $data['source_id'] ?? null,
                        'status' => $data['status'] ?? 'draft',
                        'created_by' => $data['created_by'] ?? auth()->id(),
                        'notes' => $data['notes'] ?? null,
                    ]);
                    break;
                } catch (\Illuminate\Database\QueryException $e) {
                    $isDuplicateBatch = str_contains($e->getMessage(), 'journal_batches_batch_number_unique')
                        || (string) $e->getCode() === '23000' && str_contains($e->getMessage(), 'batch_number');

                    if (! $isDuplicateBatch || $attempt === 5) {
                        throw $e;
                    }
                }
            }

            // Create entries
            foreach ($data['entries'] as $entryData) {
                JournalEntry::create([
                    'journal_batch_id' => $batch->id,
                    'account_id' => $entryData['account_id'],
                    'entry_type' => $entryData['entry_type'],
                    'amount' => $entryData['amount'],
                    'memo' => $entryData['memo'] ?? null,
                    'cost_center_id' => $entryData['cost_center_id'] ?? null,
                    'project_id' => $entryData['project_id'] ?? null,
                    'reference' => $entryData['reference'] ?? null,
                ]);
            }

            // Post batch if status is posted and it wasn't created as posted
            if ($batch->status === 'posted' && !isset($data['status'])) {
                $this->postBatch($batch);
            } elseif ($batch->status === 'posted') {
                // If batch was created as posted, update account balances directly
                foreach ($batch->entries()->get() as $entry) {
                    $this->updateAccountBalance(
                        $entry->account_id,
                        $batch->school_id,
                        $batch->transaction_date,
                        $entry->entry_type,
                        $entry->amount
                    );
                }

                $batch->update([
                    'status' => 'posted',
                    'posted_at' => now(),
                ]);
            }

            DB::commit();

            return $batch;
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to create journal batch: ' . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Post a journal batch
     */
    public function postBatch(JournalBatch $batch): void
    {
        if ($batch->status === 'posted') {
            throw new \Exception('Batch is already posted');
        }

        if (!$batch->isBalanced()) {
            throw new \Exception('Batch is not balanced and cannot be posted');
        }

        // Assert accounting period is open for batch transaction date
        app(\App\Services\Finance\AccountingPeriodService::class)->assertPeriodOpen(
            $batch->transaction_date,
            $batch->school_id,
            'post journal batch'
        );

        DB::beginTransaction();

        try {
            $batch->update([
                'status' => 'posted',
                'posted_at' => now(),
            ]);

            // Update account balances
            foreach ($batch->entries as $entry) {
                $this->updateAccountBalance(
                    $entry->account_id,
                    $batch->school_id,
                    $batch->transaction_date,
                    $entry->entry_type,
                    $entry->amount
                );
            }

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Update account balance for a period
     */
    protected function updateAccountBalance(int $accountId, int $schoolId, $date, string $entryType, float $amount): void
    {
        $year = date('Y', strtotime($date));
        $month = (int)date('m', strtotime($date));

        $balance = AccountBalance::where([
            'school_id' => $schoolId,
            'account_id' => $accountId,
            'fiscal_year' => $year,
            'period' => $month,
        ])->lockForUpdate()->first();

        if (! $balance) {
            $balance = new AccountBalance([
                'school_id' => $schoolId,
                'account_id' => $accountId,
                'fiscal_year' => $year,
                'period' => $month,
                'debit_total' => 0,
                'credit_total' => 0,
                'balance' => 0,
            ]);
        }

        if ($entryType === 'debit') {
            $balance->debit_total += $amount;
        } else {
            $balance->credit_total += $amount;
        }

        // Calculate balance based on account type
        $account = Account::find($accountId);
        if ($account && in_array($account->type, ['asset', 'expense'])) {
            $balance->balance = $balance->debit_total - $balance->credit_total;
        } else {
            $balance->balance = $balance->credit_total - $balance->debit_total;
        }

        $balance->save();
    }

    /**
     * Safely remove a journal batch, reversing its AccountBalance impact if posted.
     */
    public function removePostedJournalBatch(JournalBatch $batch): void
    {
        $entries = $batch->entries()->get();

        if ($batch->status === 'posted' && $entries->isNotEmpty()) {
            $year = date('Y', strtotime((string) $batch->transaction_date));
            $month = (int) date('m', strtotime((string) $batch->transaction_date));

            $accountIds = $entries->pluck('account_id')->unique()->all();
            $accountsById = Account::whereIn('id', $accountIds)->get(['id', 'type'])->keyBy('id');

            foreach ($entries as $entry) {
                $balance = AccountBalance::where([
                    'school_id' => $batch->school_id,
                    'account_id' => $entry->account_id,
                    'fiscal_year' => $year,
                    'period' => $month,
                ])->first();

                if (! $balance) {
                    continue;
                }

                $amount = (float) $entry->amount;
                if ($entry->entry_type === 'debit') {
                    $balance->debit_total = max(0, (float) $balance->debit_total - $amount);
                } else {
                    $balance->credit_total = max(0, (float) $balance->credit_total - $amount);
                }

                $account = $accountsById->get($entry->account_id);
                if ($account && in_array($account->type, ['asset', 'expense'], true)) {
                    $balance->balance = (float) $balance->debit_total - (float) $balance->credit_total;
                } else {
                    $balance->balance = (float) $balance->credit_total - (float) $balance->debit_total;
                }

                $balance->save();
            }
        }

        $batch->entries()->delete();
        $batch->delete();
    }

    /**
     * Generate unique batch number
     */
    protected function generateBatchNumber(): string
    {
        $year = date('Y');
        $latestBatchNumber = JournalBatch::where('batch_number', 'like', "JB-{$year}-%")
            ->orderByDesc('id')
            ->value('batch_number');
        $sequence = 1;

        if ($latestBatchNumber && preg_match('/^JB-' . preg_quote($year, '/') . '-(\d+)$/', $latestBatchNumber, $matches)) {
            $sequence = (int) $matches[1] + 1;
        }

        do {
            $batchNumber = 'JB-' . $year . '-' . str_pad($sequence++, 6, '0', STR_PAD_LEFT);
        } while (JournalBatch::where('batch_number', $batchNumber)->exists());

        return $batchNumber;
    }

    /**
     * Post invoice to accounting with itemized revenue account allocation
     */
    public function postInvoice($invoice): JournalBatch
    {
        static $hasSponsorClaimsTable = null;
        if ($hasSponsorClaimsTable === null) {
            $hasSponsorClaimsTable = \Illuminate\Support\Facades\Schema::hasTable('sponsor_claims');
        }
        if ($hasSponsorClaimsTable) {
            $openingClaim=$invoice->sponsorClaims()->where('opening_inclusion','student_control')->whereNotNull('opening_journal_batch_id')->first();
            if($openingClaim){return JournalBatch::where('school_id',$invoice->school_id)->findOrFail($openingClaim->opening_journal_batch_id);}
        }
        $school = $invoice->school;

        $invoice->load(['items.feeStructure', 'student', 'school']);

        // Check if batch already exists for this invoice
        $existingBatch = JournalBatch::where('school_id', $school->id)
            ->where('source_type', 'invoice')
            ->where('source_id', $invoice->id)
            ->first();

        if ($existingBatch) {
            // Scholarship corrections have their own journals; never rebuild their original invoice posting.
            if ($invoice->scholarshipApplications()->exists()) {
                return $existingBatch;
            }
            // If items now exist and existing batch only had 1 un-itemized credit entry, update it
            if ($invoice->items && $invoice->items->count() > 1 && $existingBatch->entries()->where('entry_type', 'credit')->count() <= 1) {
                $existingBatch->entries()->delete();
                $repostExisting = true;
            } else {
                return $existingBatch;
            }
        }

        // Accounts Receivable Account resolved dynamically via FinancialAccountResolver (reused across batch)
        $this->financialAccountResolver ??= app(\App\Services\Finance\FinancialAccountResolver::class);
        $this->feeRevenueResolver ??= app(\App\Services\Finance\FeeRevenueAccountResolver::class);

        $feesReceivableAccount = $this->financialAccountResolver->getReceivableAccount($school);
        $resolver = $this->feeRevenueResolver;
        $creditEntries = [];
        $totalItemizedCredits = 0.0;

        if ($invoice->items && $invoice->items->count() > 0) {
            // Group items by resolved revenue account, project, and cost center
            $accountGroups = [];
            foreach ($invoice->items as $item) {
                $account = $resolver->resolveAccountForItem($school, $item);
                $amount = (float) $item->line_total;
                if ($amount <= 0) {
                    continue;
                }

                $itemProjectId = $item->project_id ?? $item->feeStructure?->project_id ?? $invoice->project_id ?? null;
                $itemCostCenterId = $item->cost_center_id ?? $item->feeStructure?->cost_center_id ?? $invoice->cost_center_id ?? null;
                $groupKey = "{$account->id}_{$itemProjectId}_{$itemCostCenterId}";

                if (! isset($accountGroups[$groupKey])) {
                    $accountGroups[$groupKey] = [
                        'account' => $account,
                        'total' => 0.0,
                        'project_id' => $itemProjectId,
                        'cost_center_id' => $itemCostCenterId,
                    ];
                }
                $accountGroups[$groupKey]['total'] += $amount;
            }

            foreach ($accountGroups as $group) {
                $creditEntries[] = [
                    'account_id' => $group['account']->id,
                    'entry_type' => 'credit',
                    'amount' => $group['total'],
                    'memo' => "Invoice {$invoice->number} - {$group['account']->name}",
                    'project_id' => $group['project_id'],
                    'cost_center_id' => $group['cost_center_id'],
                ];
                $totalItemizedCredits += $group['total'];
            }
        }

        // Fallback if no items or zero total items
        if (empty($creditEntries)) {
            $defaultRevenue = Account::where('school_id', $school->id)
                ->whereIn('code', ['5100', '4100'])
                ->first() ?? Account::create([
                    'school_id' => $school->id,
                    'code' => '5100',
                    'name' => 'Tuition Fees',
                    'type' => 'revenue',
                    'category' => 'tuition_revenue',
                    'is_active' => true,
                ]);

            $creditEntries[] = [
                'account_id' => $defaultRevenue->id,
                'entry_type' => 'credit',
                'amount' => $invoice->total_amount,
                'memo' => "Invoice {$invoice->number} - General Revenue",
                'project_id' => $invoice->project_id ?? null,
                'cost_center_id' => $invoice->cost_center_id ?? null,
            ];
            $totalItemizedCredits = (float) $invoice->total_amount;
        }

        // Handle any rounding difference between total_amount and items sum
        $invoiceTotal = (float) $invoice->total_amount;
        if (abs($invoiceTotal - $totalItemizedCredits) > 0.001) {
            $diff = $invoiceTotal - $totalItemizedCredits;
            $creditEntries[0]['amount'] += $diff;
        }

        $entries = array_merge([
            [
                'account_id' => $feesReceivableAccount->id,
                'entry_type' => 'debit',
                'amount' => $invoiceTotal,
                'memo' => 'Invoice ' . $invoice->number,
                'project_id' => $invoice->project_id ?? null,
                'cost_center_id' => $invoice->cost_center_id ?? null,
            ],
        ], $creditEntries);

        if (! empty($repostExisting) && $existingBatch) {
            foreach ($entries as $entryData) {
                JournalEntry::create([
                    'journal_batch_id' => $existingBatch->id,
                    'account_id' => $entryData['account_id'],
                    'entry_type' => $entryData['entry_type'],
                    'amount' => $entryData['amount'],
                    'memo' => $entryData['memo'] ?? null,
                    'cost_center_id' => $entryData['cost_center_id'] ?? null,
                    'project_id' => $entryData['project_id'] ?? null,
                    'reference' => $entryData['reference'] ?? null,
                ]);
            }
            return $existingBatch->fresh(['entries.account']);
        }


        return $this->createJournalBatch([
            'school_id' => $school->id,
            'transaction_date' => $invoice->issued_at ?? now()->toDateString(),
            'reference_number' => $invoice->number,
            'description' => 'Invoice ' . $invoice->number . ' for ' . ($invoice->student->full_name ?? 'Student'),
            'source_type' => 'invoice',
            'source_id' => $invoice->id,
            'status' => 'posted',
            'created_by' => auth()->id() ?? 1,
            'entries' => $entries,
        ]);
    }

    /**
     * Post a kiosk/canteen sale to accounting
     */
    public function postKioskSale($kioskSale): JournalBatch
    {
        $school = $kioskSale->school;

        $existingBatch = JournalBatch::where('school_id', $school->id)
            ->where('source_type', 'receipt')
            ->where('reference_number', $kioskSale->receipt_number)
            ->first();

        if ($existingBatch) {
            return $existingBatch;
        }

        $cashAccountCode = match($kioskSale->payment_method) {
            'cash' => '1102',
            'bank_transfer', 'card' => '1301',
            'mobile_money' => '1303',
            default => '1102',
        };

        $cashAccount = Account::where('school_id', $school->id)
            ->where('code', $cashAccountCode)
            ->first() ?? Account::where('school_id', $school->id)->whereIn('code', ['1100', '1301', '1010'])->first();

        $kioskRevenueAccount = Account::where('school_id', $school->id)
            ->where('code', '5803')
            ->first();

        if (! $kioskRevenueAccount) {
            $kioskRevenueAccount = Account::create([
                'school_id' => $school->id,
                'code' => '5803',
                'name' => 'Canteen / Kiosk Sales',
                'type' => 'revenue',
                'category' => 'other_revenue',
                'is_active' => true,
            ]);
        }

        if (! $cashAccount) {
            $cashAccount = Account::create([
                'school_id' => $school->id,
                'code' => '1102',
                'name' => 'Petty Cash',
                'type' => 'asset',
                'category' => 'cash',
                'is_active' => true,
                'is_postable' => true,
            ]);
        }

        $creditEntries = [];
        $kioskSale->loadMissing(['items.product.revenueAccount']);

        // Auto-resolve project or cost center for Kiosk if not explicitly tagged
        $projectId = $kioskSale->project_id;
        $costCenterId = $kioskSale->cost_center_id;
        if (! $projectId) {
            $kioskProject = \App\Models\Project::where('school_id', $school->id)
                ->where(function ($q) {
                    $q->where('name', 'LIKE', '%kiosk%')
                      ->orWhere('name', 'LIKE', '%tuckshop%')
                      ->orWhere('name', 'LIKE', '%canteen%');
                })
                ->first();
            $projectId = $kioskProject?->id;
        }
        if (! $costCenterId) {
            $canteenDept = \App\Models\Department::where('school_id', $school->id)
                ->where(function ($q) {
                    $q->where('name', 'LIKE', '%canteen%')
                      ->orWhere('name', 'LIKE', '%tuckshop%')
                      ->orWhere('name', 'LIKE', '%kiosk%')
                      ->orWhere('name', 'LIKE', '%catering%');
                })
                ->first();
            $costCenterId = $canteenDept?->id;
        }

        if (($projectId && $kioskSale->project_id !== $projectId) || ($costCenterId && $kioskSale->cost_center_id !== $costCenterId)) {
            $kioskSale->update([
                'project_id' => $projectId,
                'cost_center_id' => $costCenterId,
            ]);
        }

        if ($kioskSale->items && $kioskSale->items->count() > 0) {
            $accountGroups = [];
            foreach ($kioskSale->items as $item) {
                $revAcc = ($item->product && $item->product->revenue_account_id)
                    ? $item->product->revenueAccount
                    : null;

                if (! $revAcc) {
                    $revAcc = $kioskRevenueAccount;
                }

                if (! isset($accountGroups[$revAcc->id])) {
                    $accountGroups[$revAcc->id] = [
                        'account' => $revAcc,
                        'total' => 0.0,
                    ];
                }
                $accountGroups[$revAcc->id]['total'] += (float) $item->line_total;
            }

            foreach ($accountGroups as $group) {
                $creditEntries[] = [
                    'account_id' => $group['account']->id,
                    'entry_type' => 'credit',
                    'amount' => $group['total'],
                    'memo' => 'Kiosk Sale ' . $kioskSale->receipt_number . ' - ' . $group['account']->name,
                    'project_id' => $projectId,
                    'cost_center_id' => $costCenterId,
                ];
            }
        }

        if (empty($creditEntries)) {
            $creditEntries[] = [
                'account_id' => $kioskRevenueAccount->id,
                'entry_type' => 'credit',
                'amount' => $kioskSale->grand_total,
                'memo' => 'Kiosk Sale ' . $kioskSale->receipt_number,
                'project_id' => $projectId,
                'cost_center_id' => $costCenterId,
            ];
        }

        $journalBatch = $this->createJournalBatch([
            'school_id' => $school->id,
            'transaction_date' => $kioskSale->sale_date ?? now()->toDateString(),
            'reference_number' => $kioskSale->receipt_number,
            'description' => 'Kiosk Sale ' . $kioskSale->receipt_number,
            'source_type' => 'receipt',
            'source_id' => $kioskSale->id,
            'status' => 'posted',
            'created_by' => $kioskSale->cashier_id ?? auth()->id() ?? 1,
            'entries' => array_merge([
                [
                    'account_id' => $cashAccount->id,
                    'entry_type' => 'debit',
                    'amount' => $kioskSale->grand_total,
                    'memo' => 'Kiosk Sale ' . $kioskSale->receipt_number,
                    'project_id' => $projectId,
                    'cost_center_id' => $costCenterId,
                ],
            ], $creditEntries),
        ]);

        // Create cashbook entry
        $this->createCashbookEntryForKiosk($kioskSale, $cashAccount, $journalBatch);

        return $journalBatch;
    }

    /**
     * Create cashbook entry for kiosk sale
     */
    private function createCashbookEntryForKiosk($kioskSale, $cashAccount, $journalBatch = null): void
    {
        $school = $kioskSale->school;

        $lastBalance = \App\Models\Cashbook::where('school_id', $school->id)
            ->where('account_id', $cashAccount->id)
            ->orderBy('transaction_date', 'desc')
            ->orderBy('created_at', 'desc')
            ->value('balance_after') ?? 0;

        $newBalance = $lastBalance + $kioskSale->grand_total;

        \App\Models\Cashbook::create([
            'school_id' => $school->id,
            'account_id' => $cashAccount->id,
            'transaction_type' => 'income',
            'category' => 'kiosk_sales',
            'description' => 'Kiosk Sale ' . $kioskSale->receipt_number,
            'amount' => $kioskSale->grand_total,
            'balance_after' => $newBalance,
            'transaction_date' => $kioskSale->sale_date ?? now()->toDateString(),
            'reference_number' => $kioskSale->receipt_number,
            'payment_method' => $kioskSale->payment_method,
            'created_by' => $kioskSale->cashier_id ?? auth()->id(),
            'notes' => 'Kiosk / Canteen retail sale',
            'project_id' => $kioskSale->project_id,
            'cost_center_id' => $kioskSale->cost_center_id,
        ]);


        $debitEntryId = $journalBatch?->entries->firstWhere('account_id', $cashAccount->id)?->id;

        \App\Models\CashbookTransaction::create([
            'school_id' => $school->id,
            'account_id' => $cashAccount->id,
            'transaction_date' => $kioskSale->sale_date ?? now()->toDateString(),
            'reference_number' => $kioskSale->receipt_number,
            'description' => 'Kiosk Sale ' . $kioskSale->receipt_number,
            'amount' => $kioskSale->grand_total,
            'transaction_type' => 'debit',
            'category' => 'income',
            'journal_entry_id' => $debitEntryId,
            'status' => 'unmatched',
            'created_by' => $kioskSale->cashier_id ?? auth()->id(),
            'notes' => 'Kiosk / Canteen retail sale',
        ]);
    }

    /**
     * Post payment to accounting
     */
    public function postPayment($payment, $invoice, $selectedAccountId = null, ?float $appliedAmount = null): JournalBatch
    {
        $school = $payment->school;

        $existingBatch = JournalBatch::where('school_id', $school->id)
            ->where('source_type', 'payment')
            ->where('source_id', $payment->id)
            ->first();

        if ($existingBatch) {
            return $existingBatch;
        }

        $cashAccount = null;
        $targetAccountId = $selectedAccountId ?? $payment->account_id;
        if ($targetAccountId) {
            $cashAccount = Account::where('school_id', $school->id)
                ->where('id', $targetAccountId)
                ->first();
        }

        if (!$cashAccount) {
            $cashAccount = app(\App\Services\Finance\FinancialAccountResolver::class)->getPaymentMethodAccount($school, $payment->method ?? 'cash');
        }

        if (empty($payment->account_id) && $cashAccount) {
            $payment->updateQuietly(['account_id' => $cashAccount->id]);
        }

        $resolver = app(\App\Services\Finance\FinancialAccountResolver::class);
        $feesReceivableAccount = $resolver->getReceivableAccount($school);

        $paymentCents = (int) round((float) $payment->amount * 100);
        $appliedCents = $appliedAmount !== null
            ? min($paymentCents, max(0, (int) round($appliedAmount * 100)))
            : $paymentCents;
        $advanceCents = max(0, $paymentCents - $appliedCents);

        $entries = [
            [
                'account_id' => $cashAccount->id,
                'entry_type' => 'debit',
                'amount' => $paymentCents / 100,
                'memo' => 'Payment for invoice ' . $invoice->number,
            ],
        ];

        if ($appliedCents > 0) {
            $entries[] = [
                'account_id' => $feesReceivableAccount->id,
                'entry_type' => 'credit',
                'amount' => $appliedCents / 100,
                'memo' => 'Payment for invoice ' . $invoice->number,
            ];
        }

        if ($advanceCents > 0) {
            $prepaidFeesAccount = $resolver->getPrepaidFeesAccount($school);
            $entries[] = [
                'account_id' => $prepaidFeesAccount->id,
                'entry_type' => 'credit',
                'amount' => $advanceCents / 100,
                'memo' => 'Overpayment advance credit from invoice ' . $invoice->number,
            ];
        }

        // Create journal batch
        $journalBatch = $this->createJournalBatch([
            'school_id' => $school->id,
            'transaction_date' => $payment->paid_at,
            'reference_number' => $payment->reference ?? 'PAY-' . $payment->id,
            'description' => $advanceCents > 0
                ? 'Payment for invoice ' . $invoice->number . ' (includes overpayment advance credit)'
                : 'Payment for invoice ' . $invoice->number,
            'source_type' => 'payment',
            'source_id' => $payment->id,
            'status' => 'posted',
            'created_by' => auth()->id() ?? $payment->created_by,
            'entries' => $entries,
        ]);

        // Create cashbook entry
        $this->createCashbookEntry($payment, $invoice, $cashAccount, $journalBatch);

        return $journalBatch;
    }

    /**
     * Create cashbook entry for payment
     */
    private function createCashbookEntry($payment, $invoice, $cashAccount, $journalBatch = null): void
    {
        $school = $payment->school;

        // Get current balance for the account
        $lastBalance = \App\Models\Cashbook::where('school_id', $school->id)
            ->where('account_id', $cashAccount->id)
            ->orderBy('transaction_date', 'desc')
            ->orderBy('created_at', 'desc')
            ->value('balance_after') ?? 0;

        // Calculate new balance
        $newBalance = $lastBalance + $payment->amount;
        $studentName = $payment->student ? ($payment->student->first_name . ' ' . $payment->student->last_name) : 'Student';
        $desc = $invoice
            ? 'Payment for invoice ' . $invoice->number
            : 'Advance fee payment' . ($payment->mopse_receipt_number ? ' (MOPSE: ' . $payment->mopse_receipt_number . ')' : '') . ' - ' . $studentName;

        // Create cashbook entry (legacy cashbook model)
        \App\Models\Cashbook::create([
            'school_id' => $school->id,
            'account_id' => $cashAccount->id,
            'transaction_type' => 'income',
            'category' => 'fees',
            'description' => $desc,
            'amount' => $payment->amount,
            'balance_after' => $newBalance,
            'transaction_date' => $payment->paid_at,
            'reference_number' => $payment->mopse_receipt_number ?? ($payment->reference ?? 'PAY-' . $payment->id),
            'payment_method' => $payment->method,
            'related_invoice_id' => $invoice?->id,
            'related_payment_id' => $payment->id,
            'created_by' => auth()->id() ?? $payment->created_by,
            'notes' => 'Student fee receipt - ' . $studentName,
        ]);

        // Dual sync: Create CashbookTransaction entry for bank reconciliation
        $debitEntryId = $journalBatch?->entries->firstWhere('account_id', $cashAccount->id)?->id;

        \App\Models\CashbookTransaction::create([
            'school_id' => $school->id,
            'account_id' => $cashAccount->id,
            'transaction_date' => $payment->paid_at,
            'reference_number' => $payment->mopse_receipt_number ?? ($payment->reference ?? 'PAY-' . $payment->id),
            'description' => $desc,
            'amount' => $payment->amount,
            'transaction_type' => 'debit',
            'category' => 'income',
            'journal_entry_id' => $debitEntryId,
            'status' => 'unmatched',
            'created_by' => auth()->id() ?? $payment->created_by,
            'notes' => 'Payment method: ' . $payment->method,
        ]);
    }

    /**
     * Post student advance payment (prepayment received before invoice exists)
     */
    public function postAdvancePayment($payment, $selectedAccountId = null): JournalBatch
    {
        $school = $payment->school;

        $existingBatch = JournalBatch::where('school_id', $school->id)
            ->where('source_type', 'advance_payment')
            ->where('source_id', $payment->id)
            ->first();

        if ($existingBatch) {
            return $existingBatch;
        }

        $cashAccount = null;
        $targetAccountId = $selectedAccountId ?? $payment->account_id;
        if ($targetAccountId) {
            $cashAccount = Account::where('school_id', $school->id)
                ->where('id', $targetAccountId)
                ->first();
        }

        if (!$cashAccount) {
            $cashAccount = app(\App\Services\Finance\FinancialAccountResolver::class)->getPaymentMethodAccount($school, $payment->method ?? 'cash');
        }

        if (empty($payment->account_id) && $cashAccount) {
            $payment->updateQuietly(['account_id' => $cashAccount->id]);
        }

        // Prepaid fees liability account resolved dynamically
        $prepaidFeesAccount = app(\App\Services\Finance\FinancialAccountResolver::class)->getPrepaidFeesAccount($school);

        $studentName = $payment->student ? ($payment->student->first_name . ' ' . $payment->student->last_name) : 'Student';
        $ref = $payment->mopse_receipt_number ?? ($payment->reference ?? 'PAY-' . $payment->id);

        $journalBatch = $this->createJournalBatch([
            'school_id' => $school->id,
            'transaction_date' => $payment->paid_at,
            'reference_number' => $ref,
            'description' => 'Prepaid fee receipt for ' . $studentName . ' (MOPSE: ' . ($payment->mopse_receipt_number ?? 'N/A') . ')',
            'source_type' => 'payment',
            'source_id' => $payment->id,
            'status' => 'posted',
            'created_by' => auth()->id() ?? $payment->created_by,
            'entries' => [
                [
                    'account_id' => $cashAccount->id,
                    'entry_type' => 'debit',
                    'amount' => $payment->amount,
                    'memo' => 'Advance payment received from ' . $studentName,
                ],
                [
                    'account_id' => $prepaidFeesAccount->id,
                    'entry_type' => 'credit',
                    'amount' => $payment->amount,
                    'memo' => 'Prepaid fees unallocated credit for ' . $studentName,
                ],
            ],
        ]);

        $this->createCashbookEntry($payment, null, $cashAccount, $journalBatch);

        return $journalBatch;
    }

    /**
     * Post advance payment allocation to invoice
     */
    public function postAdvanceAllocation($payment, $invoice, float $amount): JournalBatch
    {
        $school = $payment->school;

        $prepaidFeesAccount = app(\App\Services\Finance\FinancialAccountResolver::class)->getPrepaidFeesAccount($school);
        $feesReceivableAccount = app(\App\Services\Finance\FinancialAccountResolver::class)->getReceivableAccount($school);

        $studentName = $payment->student ? ($payment->student->first_name . ' ' . $payment->student->last_name) : 'Student';

        return $this->createJournalBatch([
            'school_id' => $school->id,
            'transaction_date' => now()->toDateString(),
            'reference_number' => 'ALLOC-ADV-' . $payment->id . '-' . $invoice->id,
            'description' => 'Applied advance fees credit from PAY-' . $payment->id . ' to invoice ' . $invoice->number,
            'source_type' => 'payment',
            'source_id' => $payment->id,
            'status' => 'posted',
            'created_by' => auth()->id() ?? $payment->created_by,
            'entries' => [
                [
                    'account_id' => $prepaidFeesAccount->id,
                    'entry_type' => 'debit',
                    'amount' => $amount,
                    'memo' => 'Release prepaid fees for ' . $studentName . ' on invoice ' . $invoice->number,
                ],
                [
                    'account_id' => $feesReceivableAccount->id,
                    'entry_type' => 'credit',
                    'amount' => $amount,
                    'memo' => 'Clear fees receivable for ' . $studentName . ' on invoice ' . $invoice->number,
                ],
            ],
        ]);
    }

    /**
     * Post a generic receipt (non-student sale)
     */
    public function postReceipt($receipt): JournalBatch
    {
        $school = $receipt->school;

        $existingBatch = JournalBatch::where('school_id', $school->id)
            ->where('source_type', 'receipt')
            ->where('source_id', $receipt->id)
            ->first();

        if ($existingBatch) {
            return $existingBatch;
        }

        $cashAccount = null;
        if (!empty($receipt->account_id)) {
            $cashAccount = Account::where('school_id', $school->id)->find($receipt->account_id);
        } elseif (!empty($receipt->bank_account_id)) {
            $bankAcc = \App\Models\BankAccount::where('school_id', $school->id)->find($receipt->bank_account_id);
            if ($bankAcc && $bankAcc->account_id) {
                $cashAccount = Account::where('school_id', $school->id)->find($bankAcc->account_id);
            }
        }

        if (! $cashAccount) {
            $cashAccount = app(\App\Services\Finance\FinancialAccountResolver::class)->getPaymentMethodAccount($school, $receipt->payment_method ?? 'cash');
        }

        // Resolved revenue account via FinancialAccountResolver
        $revenueAccount = app(\App\Services\Finance\FinancialAccountResolver::class)->getMappedAccount($school, 'revenue_category', 'other_revenue');

        $receipt->loadMissing(['items']);
        $projectId = $receipt->project_id;
        $costCenterId = $receipt->cost_center_id;

        $creditEntries = [];
        if ($receipt->items && $receipt->items->count() > 0) {
            foreach ($receipt->items as $item) {
                $itemAccId = $item->account_id ?? $revenueAccount->id;
                $itemProjectId = $item->project_id ?? $projectId;
                $itemCostCenterId = $item->cost_center_id ?? $costCenterId;
                $creditEntries[] = [
                    'account_id' => $itemAccId,
                    'entry_type' => 'credit',
                    'amount' => (float) ($item->line_total ?? $item->total ?? $item->amount ?? 0),
                    'memo' => 'Receipt ' . $receipt->receipt_number . ($item->description ? ' - ' . $item->description : ''),
                    'project_id' => $itemProjectId,
                    'cost_center_id' => $itemCostCenterId,
                ];
            }
        }

        if (empty($creditEntries)) {
            $creditEntries[] = [
                'account_id' => $revenueAccount->id,
                'entry_type' => 'credit',
                'amount' => $receipt->grand_total,
                'memo' => 'Receipt ' . $receipt->receipt_number,
                'project_id' => $projectId,
                'cost_center_id' => $costCenterId,
            ];
        }

        // Create journal batch
        $journalBatch = $this->createJournalBatch([
            'school_id' => $school->id,
            'transaction_date' => $receipt->receipt_date,
            'reference_number' => $receipt->receipt_number,
            'description' => 'Receipt ' . $receipt->receipt_number,
            'source_type' => 'receipt',
            'source_id' => $receipt->id,
            'status' => 'posted',
            'created_by' => auth()->id(),
            'entries' => array_merge([
                [
                    'account_id' => $cashAccount->id,
                    'entry_type' => 'debit',
                    'amount' => $receipt->grand_total,
                    'memo' => 'Receipt ' . $receipt->receipt_number,
                    'project_id' => $projectId,
                    'cost_center_id' => $costCenterId,
                ],
            ], $creditEntries),
        ]);

        // Create cashbook entry for receipt
        $this->createCashbookEntryForReceipt($receipt, $cashAccount, $journalBatch);

        return $journalBatch;
    }

    /**
     * Create cashbook entry for receipt
     */
    private function createCashbookEntryForReceipt($receipt, $cashAccount, $journalBatch = null): void
    {
        $school = $receipt->school;

        // Get current balance for the account
        $lastBalance = \App\Models\Cashbook::where('school_id', $school->id)
            ->where('account_id', $cashAccount->id)
            ->orderBy('transaction_date', 'desc')
            ->orderBy('created_at', 'desc')
            ->value('balance_after') ?? 0;

        // Calculate new balance
        $newBalance = $lastBalance + $receipt->grand_total;

        // Create cashbook entry
        \App\Models\Cashbook::create([
            'school_id' => $school->id,
            'account_id' => $cashAccount->id,
            'transaction_type' => 'income',
            'category' => 'other_revenue',
            'description' => 'Receipt ' . $receipt->receipt_number,
            'amount' => $receipt->grand_total,
            'balance_after' => $newBalance,
            'transaction_date' => $receipt->receipt_date,
            'reference_number' => $receipt->receipt_number,
            'payment_method' => $receipt->payment_method,
            'created_by' => auth()->id(),
            'notes' => $receipt->notes ?? 'General receipt',
            'project_id' => $receipt->project_id,
            'cost_center_id' => $receipt->cost_center_id,
        ]);


        $debitEntryId = $journalBatch?->entries->firstWhere('account_id', $cashAccount->id)?->id;

        \App\Models\CashbookTransaction::create([
            'school_id' => $school->id,
            'account_id' => $cashAccount->id,
            'transaction_date' => $receipt->receipt_date,
            'reference_number' => $receipt->receipt_number,
            'description' => 'Receipt ' . $receipt->receipt_number . (!empty($receipt->customer_name) ? ' - ' . $receipt->customer_name : ''),
            'amount' => $receipt->grand_total,
            'transaction_type' => 'debit',
            'category' => 'income',
            'journal_entry_id' => $debitEntryId,
            'status' => 'unmatched',
            'created_by' => auth()->id(),
            'notes' => $receipt->notes ?? 'General receipt',
        ]);
    }

    /**
     * Post an inter-account transfer (e.g., Petty Cash to Bank Account)
     */
    public function postInterAccountTransfer($fromAccountCode, $toAccountCode, $amount, $description, $transactionDate = null): JournalBatch
    {
        $school = auth()->user()->school;
        $transactionDate = $transactionDate ?? now();

        // Get accounts
        $fromAccount = Account::where('school_id', $school->id)
            ->where('code', $fromAccountCode)
            ->firstOrFail();

        $toAccount = Account::where('school_id', $school->id)
            ->where('code', $toAccountCode)
            ->firstOrFail();

        // Create journal batch for the transfer
        $journalBatch = $this->createJournalBatch([
            'school_id' => $school->id,
            'transaction_date' => $transactionDate,
            'reference_number' => 'TRANSFER-' . date('YmdHis'),
            'description' => $description,
            'source_type' => 'transfer',
            'source_id' => null,
            'status' => 'posted',
            'created_by' => auth()->id(),
            'entries' => [
                [
                    'account_id' => $toAccount->id,      // Debit the receiving account
                    'entry_type' => 'debit',
                    'amount' => $amount,
                    'memo' => $description . ' - Transfer from ' . $fromAccount->name,
                ],
                [
                    'account_id' => $fromAccount->id,    // Credit the sending account
                    'entry_type' => 'credit',
                    'amount' => $amount,
                    'memo' => $description . ' - Transfer to ' . $toAccount->name,
                ],
            ],
        ]);

        // Create cashbook entries for both accounts
        $this->createTransferCashbookEntries($fromAccount, $toAccount, $amount, $description, $transactionDate, $journalBatch);

        return $journalBatch;
    }

    /**
     * Create cashbook entries for inter-account transfers
     */
    private function createTransferCashbookEntries($fromAccount, $toAccount, $amount, $description, $transactionDate, $journalBatch = null): void
    {
        $school = $fromAccount->school ?? auth()->user()?->school;

        $fromBalance = \App\Models\Cashbook::where('school_id', $school->id)
            ->where('account_id', $fromAccount->id)
            ->orderBy('transaction_date', 'desc')
            ->orderBy('created_at', 'desc')
            ->value('balance_after') ?? 0;

        $toBalance = \App\Models\Cashbook::where('school_id', $school->id)
            ->where('account_id', $toAccount->id)
            ->orderBy('transaction_date', 'desc')
            ->orderBy('created_at', 'desc')
            ->value('balance_after') ?? 0;

        $refOut = 'TRANSFER-OUT-' . date('YmdHis');
        $refIn = 'TRANSFER-IN-' . date('YmdHis');

        // Create cashbook entry for source account (money going out)
        \App\Models\Cashbook::create([
            'school_id' => $school->id,
            'account_id' => $fromAccount->id,
            'transaction_type' => 'expense',
            'category' => 'transfer',
            'description' => $description . ' - Transfer to ' . $toAccount->name,
            'amount' => $amount,
            'balance_after' => $fromBalance - $amount,
            'transaction_date' => $transactionDate,
            'reference_number' => $refOut,
            'payment_method' => 'transfer',
            'created_by' => auth()->id(),
            'notes' => 'Transfer out: ' . $description,
        ]);

        // Create cashbook entry for destination account (money coming in)
        \App\Models\Cashbook::create([
            'school_id' => $school->id,
            'account_id' => $toAccount->id,
            'transaction_type' => 'income',
            'category' => 'transfer',
            'description' => $description . ' - Transfer from ' . $fromAccount->name,
            'amount' => $amount,
            'balance_after' => $toBalance + $amount,
            'transaction_date' => $transactionDate,
            'reference_number' => $refIn,
            'payment_method' => 'transfer',
            'created_by' => auth()->id(),
            'notes' => 'Transfer in: ' . $description,
        ]);

        // Dual sync: Create CashbookTransaction entries for bank reconciliation
        $creditEntryId = $journalBatch?->entries->firstWhere('account_id', $fromAccount->id)?->id;
        $debitEntryId = $journalBatch?->entries->firstWhere('account_id', $toAccount->id)?->id;

        // Source account: credit (money outgoing from source)
        \App\Models\CashbookTransaction::create([
            'school_id' => $school->id,
            'account_id' => $fromAccount->id,
            'transaction_date' => $transactionDate,
            'reference_number' => $refOut,
            'description' => $description . ' - Transfer to ' . $toAccount->name,
            'amount' => $amount,
            'transaction_type' => 'credit',
            'category' => 'transfer',
            'journal_entry_id' => $creditEntryId,
            'status' => 'unmatched',
            'created_by' => auth()->id(),
            'notes' => 'Transfer out to ' . $toAccount->name,
        ]);

        // Destination account: debit (money incoming to destination)
        \App\Models\CashbookTransaction::create([
            'school_id' => $school->id,
            'account_id' => $toAccount->id,
            'transaction_date' => $transactionDate,
            'reference_number' => $refIn,
            'description' => $description . ' - Transfer from ' . $fromAccount->name,
            'amount' => $amount,
            'transaction_type' => 'debit',
            'category' => 'transfer',
            'journal_entry_id' => $debitEntryId,
            'status' => 'unmatched',
            'created_by' => auth()->id(),
            'notes' => 'Transfer in from ' . $fromAccount->name,
        ]);
    }

    /**
     * Post an interbank transfer
     */
    public function postInterbankTransfer($transfer): JournalBatch
    {
        $school = $transfer->school;

        $existingBatch = JournalBatch::where('school_id', $school->id)
            ->where('source_type', 'bank_transfer')
            ->where('source_id', $transfer->id)
            ->first();

        if ($existingBatch) {
            return $existingBatch;
        }

        $fromAccount = Account::where('school_id', $school->id)
            ->where('id', $transfer->from_bank_account_id)
            ->first() ?? Account::where('school_id', $school->id)->where('code', '1301')->firstOrFail();

        $toAccount = Account::where('school_id', $school->id)
            ->where('id', $transfer->to_bank_account_id)
            ->first() ?? Account::where('school_id', $school->id)->where('code', '1301')->firstOrFail();

        $journalBatch = $this->createJournalBatch([
            'school_id' => $school->id,
            'transaction_date' => $transfer->transfer_date,
            'reference_number' => $transfer->transfer_number,
            'description' => 'Interbank transfer ' . $transfer->transfer_number,
            'source_type' => 'bank_transfer',
            'source_id' => $transfer->id,
            'status' => 'posted',
            'created_by' => auth()->id(),
            'entries' => [
                [
                    'account_id' => $toAccount->id,
                    'entry_type' => 'debit',
                    'amount' => $transfer->amount,
                    'memo' => 'Transfer in',
                ],
                [
                    'account_id' => $fromAccount->id,
                    'entry_type' => 'credit',
                    'amount' => $transfer->amount,
                    'memo' => 'Transfer out',
                ],
            ],
        ]);

        $this->createTransferCashbookEntries(
            $fromAccount,
            $toAccount,
            $transfer->amount,
            'Interbank transfer ' . $transfer->transfer_number,
            $transfer->transfer_date,
            $journalBatch
        );

        return $journalBatch;
    }

    /**
     * Post a manually recorded Cashbook transaction to the general ledger
     * using the authoritative accounting posting matrix.
     */
    public function postManualCashbookTransaction($cashbook): JournalBatch
    {
        $school = $cashbook->school;

        // Idempotency: return existing batch if already posted
        if ($cashbook->journal_batch_id) {
            $existing = JournalBatch::find($cashbook->journal_batch_id);
            if ($existing) {
                return $existing;
            }
        }

        $existingBatch = JournalBatch::where('school_id', $school->id)
            ->where('source_type', 'cashbook')
            ->where('source_id', $cashbook->id)
            ->first();

        if ($existingBatch) {
            if (!$cashbook->journal_batch_id) {
                $cashbook->updateQuietly(['journal_batch_id' => $existingBatch->id, 'status' => 'posted']);
            }
            return $existingBatch;
        }

        // Cash/Bank account is the cashbook's primary account
        $cashAccount = $cashbook->account;
        if (!$cashAccount) {
            throw new \App\Exceptions\MissingAccountMappingException(
                "Cashbook transaction reference '{$cashbook->reference_number}' does not have a valid GL bank or cash account selected.",
                'bank_account',
                'cashbook_account',
                $school->id
            );
        }

        if (!$cashAccount->is_postable || !$cashAccount->is_active) {
            throw new \InvalidArgumentException("Cannot post to non-postable or inactive account {$cashAccount->code} - {$cashAccount->name}.");
        }

        // Resolve offsetting account dynamically based on accounting classification
        $resolver = app(\App\Services\Finance\FinancialAccountResolver::class);
        $offsetAccount = $resolver->resolveOffsetAccountForCashbook($cashbook);

        if (!$offsetAccount) {
            throw new \App\Exceptions\MissingAccountMappingException(
                "Required offsetting account mapping not found for cashbook transaction (Classification: {$cashbook->classification}, Category: {$cashbook->category}).",
                'cashbook_offset',
                $cashbook->category ?? 'general',
                $school->id
            );
        }

        // Determine whether cash account is debited (inflow) or credited (outflow)
        $classification = $cashbook->classification ?? match ($cashbook->category) {
            'fees', 'tuition' => 'debtor_receipt',
            'opening_balance' => 'opening_balance',
            'transfer' => 'bank_transfer',
            'salaries', 'supplies', 'maintenance', 'utilities', 'rent', 'bank_charge' => 'direct_expense',
            default => $cashbook->transaction_type === 'expense' ? 'direct_expense' : 'direct_revenue',
        };

        // Standard Double-Entry Matrix:
        // - debtor_receipt / student_advance / direct_revenue / opening_balance => Debit Bank, Credit Offset
        // - supplier_payment / direct_expense / refund => Debit Offset, Credit Bank
        // - bank_transfer => Handled via transfer flow
        $isCashInflow = in_array($classification, ['debtor_receipt', 'student_advance', 'direct_revenue', 'opening_balance'])
            || ($classification === 'clearing' && $cashbook->transaction_type === 'income')
            || ($cashbook->transaction_type === 'income');

        $debitAccountId = $isCashInflow ? $cashAccount->id : $offsetAccount->id;
        $creditAccountId = $isCashInflow ? $offsetAccount->id : $cashAccount->id;

        $batch = $this->createJournalBatch([
            'school_id' => $school->id,
            'transaction_date' => $cashbook->transaction_date,
            'reference_number' => $cashbook->reference_number ?? 'CSH-' . $cashbook->id,
            'description' => $cashbook->description,
            'source_type' => 'cashbook',
            'source_id' => $cashbook->id,
            'status' => 'posted',
            'created_by' => $cashbook->created_by ?? auth()->id(),
            'entries' => [
                [
                    'account_id' => $debitAccountId,
                    'entry_type' => 'debit',
                    'amount' => $cashbook->amount,
                    'memo' => $cashbook->description,
                    'project_id' => $cashbook->project_id ?? null,
                    'cost_center_id' => $cashbook->cost_center_id ?? null,
                ],
                [
                    'account_id' => $creditAccountId,
                    'entry_type' => 'credit',
                    'amount' => $cashbook->amount,
                    'memo' => $cashbook->description,
                    'project_id' => $cashbook->project_id ?? null,
                    'cost_center_id' => $cashbook->cost_center_id ?? null,
                ],
            ],
        ]);

        $cashbook->updateQuietly([
            'journal_batch_id' => $batch->id,
            'status' => 'posted',
            'offset_account_id' => $offsetAccount->id,
        ]);

        // Dual sync: Ensure CashbookTransaction exists for bank reconciliation
        $entry = $batch->entries->firstWhere('account_id', $cashAccount->id);
        \App\Models\CashbookTransaction::firstOrCreate([
            'school_id' => $school->id,
            'account_id' => $cashAccount->id,
            'reference_number' => $cashbook->reference_number ?? 'CSH-' . $cashbook->id,
        ], [
            'transaction_date' => $cashbook->transaction_date,
            'description' => $cashbook->description,
            'amount' => $cashbook->amount,
            'transaction_type' => $isCashInflow ? 'debit' : 'credit',
            'category' => in_array($cashbook->category, ['income', 'expense', 'transfer', 'bank_charge', 'interest', 'other'])
                ? $cashbook->category
                : ($isCashInflow ? 'income' : 'expense'),
            'journal_entry_id' => $entry?->id,
            'status' => 'unmatched',
            'created_by' => $cashbook->created_by ?? auth()->id(),
            'notes' => $cashbook->notes,
        ]);

        return $batch;
    }

    /**
     * Ensure chart of accounts exist for the given school.
     */
    public function ensureChartOfAccountsExist(School|int $school): void
    {
        $schoolModel = $school instanceof School ? $school : School::find($school);
        if (! $schoolModel) {
            return;
        }

        $accountCount = Account::where('school_id', $schoolModel->id)->count();
        if ($accountCount === 0) {
            app(\Database\Seeders\ChartOfAccountsSeeder::class)->seedAccountsForSchool($schoolModel);
        }
    }

    /**
     * Retroactively sync and post any unposted financial transactions for a school.
     */
    public function syncExistingTransactions(School|int $school): array
    {
        $schoolModel = $school instanceof School ? $school : School::find($school);
        if (! $schoolModel) {
            return ['invoices_posted' => 0, 'bills_posted' => 0, 'payments_posted' => 0];
        }

        $this->ensureChartOfAccountsExist($schoolModel);

        $invoicesPosted = 0;
        $billsPosted = 0;
        $paymentsPosted = 0;

        // 1. Sync Invoices
        $invoices = \App\Models\Invoice::where('school_id', $schoolModel->id)->with(['items', 'student'])->get();
        foreach ($invoices as $invoice) {
            $hasBatch = JournalBatch::where('school_id', $schoolModel->id)
                ->where('source_type', 'invoice')
                ->where('source_id', $invoice->id)
                ->exists();

            if (! $hasBatch && (float) $invoice->total_amount > 0) {
                try {
                    $this->postInvoice($invoice);
                    $invoicesPosted++;
                } catch (\Throwable $e) {
                    Log::warning("Could not auto-post invoice #{$invoice->number}: " . $e->getMessage());
                }
            }
        }

        // 2. Sync Bills
        $bills = \App\Models\Bill::where('school_id', $schoolModel->id)->with(['items', 'vendor', 'expenseAccount'])->get();
        foreach ($bills as $bill) {
            $hasBatch = JournalBatch::where('school_id', $schoolModel->id)
                ->where('source_type', 'bill')
                ->where('source_id', $bill->id)
                ->exists();

            if (! $hasBatch && (float) $bill->total_amount > 0) {
                try {
                    $this->postBill($bill);
                    $billsPosted++;
                } catch (\Throwable $e) {
                    Log::warning("Could not auto-post bill #{$bill->bill_number}: " . $e->getMessage());
                }
            }
        }

        // 3. Sync Payments
        $payments = \App\Models\Payment::where('school_id', $schoolModel->id)->with('invoice')->get();
        foreach ($payments as $payment) {
            if ($payment->invoice) {
                $hasBatch = JournalBatch::where('school_id', $schoolModel->id)
                    ->where('source_type', 'payment')
                    ->where('source_id', $payment->id)
                    ->exists();

                if (! $hasBatch && (float) $payment->amount > 0) {
                    try {
                        $this->postPayment($payment, $payment->invoice);
                        $paymentsPosted++;
                    } catch (\Throwable $e) {
                        Log::warning("Could not auto-post payment #{$payment->id}: " . $e->getMessage());
                    }
                }
            }
        }

        return [
            'invoices_posted' => $invoicesPosted,
            'bills_posted' => $billsPosted,
            'payments_posted' => $paymentsPosted,
        ];
    }

    /**
     * Post a vendor bill to the general ledger
     * Debit: Expense/Asset account, Credit: Accounts Payable
     */
    public function postBill($bill): JournalBatch
    {
        $school = $bill->school;
        $this->ensureChartOfAccountsExist($school);

        $existingBatch = JournalBatch::where('school_id', $school->id)
            ->where('source_type', 'bill')
            ->where('source_id', $bill->id)
            ->first();

        if ($existingBatch) {
            return $existingBatch;
        }

        $accountsPayable = app(\App\Services\Finance\FinancialAccountResolver::class)->getPayableAccount($school);

        $debitEntries = [];
        $bill->loadMissing(['items.expenseAccount', 'expenseAccount', 'vendor']);
        $totalItemizedDebits = 0.0;

        if ($bill->items && $bill->items->count() > 0) {
            $accountGroups = [];
            foreach ($bill->items as $item) {
                $expAcc = $item->expenseAccount ?? $bill->expenseAccount;
                if (! $expAcc && $item->category) {
                    $code = match (strtolower(trim($item->category))) {
                        'salaries', 'salary' => '6100',
                        'utilities', 'utility' => '6300',
                        'maintenance', 'repairs' => '6400',
                        'supplies', 'supply' => '6500',
                        'operations', 'operating', 'rent' => '6600',
                        'professional_services', 'services' => '6800',
                        default => '7200',
                    };
                    $expAcc = Account::where('school_id', $school->id)->where('code', $code)->first();
                }

                if (! $expAcc) {
                    $expAcc = Account::where('school_id', $school->id)->where('type', 'expense')->orderBy('code')->first();
                }

                if (! $expAcc) {
                    $expAcc = Account::create([
                        'school_id' => $school->id,
                        'code' => '6500',
                        'name' => 'General Supplies & Expenses',
                        'type' => 'expense',
                        'category' => 'supply_expense',
                        'is_active' => true,
                        'is_postable' => true,
                    ]);
                }

                $amount = (float) $item->line_total;
                $itemProjectId = $item->project_id ?? $bill->project_id ?? null;
                $itemCostCenterId = $item->cost_center_id ?? $bill->cost_center_id ?? null;
                $groupKey = "{$expAcc->id}_{$itemProjectId}_{$itemCostCenterId}";

                if (! isset($accountGroups[$groupKey])) {
                    $accountGroups[$groupKey] = [
                        'account' => $expAcc,
                        'total' => 0.0,
                        'project_id' => $itemProjectId,
                        'cost_center_id' => $itemCostCenterId,
                    ];
                }
                $accountGroups[$groupKey]['total'] += $amount;
            }

            foreach ($accountGroups as $group) {
                $debitEntries[] = [
                    'account_id' => $group['account']->id,
                    'entry_type' => 'debit',
                    'amount' => $group['total'],
                    'memo' => 'Bill ' . $bill->bill_number . ' - ' . $group['account']->name,
                    'project_id' => $group['project_id'],
                    'cost_center_id' => $group['cost_center_id'],
                ];
                $totalItemizedDebits += $group['total'];
            }
        }

        if (empty($debitEntries)) {
            $expenseAccount = $bill->expenseAccount ?? Account::where('school_id', $school->id)->where('type', 'expense')->orderBy('code')->first();
            if (! $expenseAccount) {
                $expenseAccount = Account::create([
                    'school_id' => $school->id,
                    'code' => '6500',
                    'name' => 'General Supplies & Expenses',
                    'type' => 'expense',
                    'category' => 'supply_expense',
                    'is_active' => true,
                    'is_postable' => true,
                ]);
            }

            $debitEntries[] = [
                'account_id' => $expenseAccount->id,
                'entry_type' => 'debit',
                'amount' => (float) $bill->total_amount,
                'memo' => 'Bill ' . $bill->bill_number . ' - ' . ($bill->description ?? $expenseAccount->name),
                'project_id' => $bill->project_id ?? null,
                'cost_center_id' => $bill->cost_center_id ?? null,
            ];
            $totalItemizedDebits = (float) $bill->total_amount;
        }

        // Adjust rounding
        $billTotal = (float) $bill->total_amount;
        if (abs($billTotal - $totalItemizedDebits) > 0.001) {
            $diff = $billTotal - $totalItemizedDebits;
            $debitEntries[0]['amount'] += $diff;
        }

        $entries = array_merge($debitEntries, [
            [
                'account_id' => $accountsPayable->id,
                'entry_type' => 'credit',
                'amount' => $billTotal,
                'memo' => 'Bill ' . $bill->bill_number . ' - ' . ($bill->vendor->name ?? 'Vendor'),
                'project_id' => $bill->project_id ?? null,
                'cost_center_id' => $bill->cost_center_id ?? null,
            ],
        ]);

        return $this->createJournalBatch([
            'school_id' => $school->id,
            'transaction_date' => $bill->bill_date ?? now()->toDateString(),
            'reference_number' => $bill->bill_number,
            'description' => 'Bill ' . $bill->bill_number . ' - ' . ($bill->vendor->name ?? 'Vendor'),
            'source_type' => 'bill',
            'source_id' => $bill->id,
            'status' => 'posted',
            'created_by' => $bill->created_by ?? auth()->id(),
            'entries' => $entries,
        ]);
    }

    /**
     * Post a bill payment to the general ledger
     * Debit: Accounts Payable, Credit: Cash/Bank
     */
    public function postBillPayment($payment): JournalBatch
    {
        $school = $payment->school;
        $bill = $payment->bill;
        $this->ensureChartOfAccountsExist($school);

        $existingBatch = JournalBatch::where('school_id', $school->id)
            ->where('source_type', 'bill_payment')
            ->where('source_id', $payment->id)
            ->first();

        if ($existingBatch) {
            return $existingBatch;
        }

        $cashAccount = null;
        if (!empty($payment->account_id)) {
            $cashAccount = Account::where('school_id', $school->id)->find($payment->account_id);
        } elseif (!empty($payment->bank_account_id)) {
            $bankAcc = BankAccount::where('school_id', $school->id)->find($payment->bank_account_id);
            if ($bankAcc) {
                $cashAccount = app(\App\Services\Finance\FinancialAccountResolver::class)->getBankAccountGLAccount($bankAcc);
            }
        }

        if (! $cashAccount) {
            $cashAccount = app(\App\Services\Finance\FinancialAccountResolver::class)->getPaymentMethodAccount($school, $payment->payment_method ?? 'cash');
        }

        if (empty($payment->account_id) && $cashAccount) {
            $payment->updateQuietly(['account_id' => $cashAccount->id]);
        }

        $accountsPayable = app(\App\Services\Finance\FinancialAccountResolver::class)->getPayableAccount($school);

        $journalBatch = $this->createJournalBatch([
            'school_id' => $school->id,
            'transaction_date' => $payment->payment_date ?? now()->toDateString(),
            'reference_number' => $payment->reference ?? 'BPAY-' . $payment->id,
            'description' => 'Payment for bill ' . ($bill ? $bill->bill_number : $payment->id),
            'source_type' => 'bill_payment',
            'source_id' => $payment->id,
            'status' => 'posted',
            'created_by' => $payment->created_by ?? auth()->id(),
            'entries' => [
                [
                    'account_id' => $accountsPayable->id,
                    'entry_type' => 'debit',
                    'amount' => (float) $payment->amount,
                    'memo' => 'Payment for bill ' . ($bill ? $bill->bill_number : $payment->id),
                    'project_id' => $bill?->project_id ?? null,
                    'cost_center_id' => $bill?->cost_center_id ?? null,
                ],
                [
                    'account_id' => $cashAccount->id,
                    'entry_type' => 'credit',
                    'amount' => (float) $payment->amount,
                    'memo' => 'Payment for bill ' . ($bill ? $bill->bill_number : $payment->id),
                    'project_id' => $bill?->project_id ?? null,
                    'cost_center_id' => $bill?->cost_center_id ?? null,
                ],
            ],
        ]);

        $payment->updateQuietly(['journal_batch_id' => $journalBatch->id]);

        // Dual sync: Create Cashbook and CashbookTransaction records
        $lastBalance = \App\Models\Cashbook::where('school_id', $school->id)
            ->where('account_id', $cashAccount->id)
            ->orderBy('transaction_date', 'desc')
            ->orderBy('created_at', 'desc')
            ->value('balance_after') ?? 0;

        $newBalance = $lastBalance - (float) $payment->amount;

        $vendorName = $bill?->vendor?->name ?? $bill?->supplier_name ?? ('Bill #' . $payment->bill_id);
        $desc = 'Supplier payment - ' . $vendorName;

        \App\Models\Cashbook::create([
            'school_id' => $school->id,
            'account_id' => $cashAccount->id,
            'transaction_type' => 'expense',
            'category' => 'supplies',
            'description' => $desc,
            'amount' => (float) $payment->amount,
            'balance_after' => $newBalance,
            'transaction_date' => $payment->payment_date ?? now()->toDateString(),
            'reference_number' => $payment->reference ?? 'BPAY-' . $payment->id,
            'voucher_number' => $payment->reference ?? 'BPAY-' . $payment->id,
            'payment_method' => $payment->payment_method ?? 'bank_transfer',
            'status' => 'active',
            'created_by' => $payment->created_by ?? auth()->id(),
            'notes' => $payment->notes ?? ('Bill payment for ' . ($bill?->bill_number ?? '')),
            'project_id' => $bill?->project_id,
            'cost_center_id' => $bill?->cost_center_id,
        ]);

        $creditEntryId = $journalBatch->entries->firstWhere('account_id', $cashAccount->id)?->id;

        \App\Models\CashbookTransaction::create([
            'school_id' => $school->id,
            'account_id' => $cashAccount->id,
            'transaction_date' => $payment->payment_date ?? now()->toDateString(),
            'reference_number' => $payment->reference ?? 'BPAY-' . $payment->id,
            'description' => $desc,
            'amount' => (float) $payment->amount,
            'transaction_type' => 'credit',
            'category' => 'expense',
            'journal_entry_id' => $creditEntryId,
            'status' => 'unmatched',
            'created_by' => $payment->created_by ?? auth()->id(),
            'notes' => $payment->notes ?? ('Bill payment for ' . ($bill?->bill_number ?? '')),
        ]);

        return $journalBatch;
    }

    /**
     * Post a credit note to the general ledger
     * Debit: Revenue/Accounts Receivable, Credit: Credit Notes (contra-revenue)
     */
    public function postCreditNote($creditNote): JournalBatch
    {
        $school = $creditNote->school;

        $existingBatch = JournalBatch::where('school_id', $school->id)
            ->where('source_type', 'credit_note')
            ->where('source_id', $creditNote->id)
            ->first();

        if ($existingBatch) {
            return $existingBatch;
        }

        $feesReceivable = app(\App\Services\Finance\FinancialAccountResolver::class)->getReceivableAccount($school);
        $revenueAccount = app(\App\Services\Finance\FinancialAccountResolver::class)->getFeeVoteRevenueAccount($school, 'TUITION');

        return $this->createJournalBatch([
            'school_id' => $school->id,
            'transaction_date' => $creditNote->credit_note_date,
            'reference_number' => $creditNote->credit_note_number,
            'description' => 'Credit Note ' . $creditNote->credit_note_number . ' - ' . ($creditNote->reason ?? 'Adjustment'),
            'source_type' => 'credit_note',
            'source_id' => $creditNote->id,
            'status' => 'posted',
            'created_by' => $creditNote->created_by ?? auth()->id(),
            'entries' => [
                [
                    'account_id' => $revenueAccount->id,
                    'entry_type' => 'debit',
                    'amount' => $creditNote->total_amount,
                    'memo' => 'Credit Note ' . $creditNote->credit_note_number . ' - Revenue reversal',
                ],
                [
                    'account_id' => $feesReceivable->id,
                    'entry_type' => 'credit',
                    'amount' => $creditNote->total_amount,
                    'memo' => 'Credit Note ' . $creditNote->credit_note_number . ' - AR reduction',
                ],
            ],
        ]);
    }

    /**
     * Post a completed payroll run to the General Ledger with Statutory Control Accounts.
     *
     * @param \App\Models\Payroll $payroll
     * @return JournalBatch
     */
    public function postPayroll(\App\Models\Payroll $payroll): JournalBatch
    {
        $school = $payroll->school;
        $payroll->load(['items', 'school']);

        $existingBatch = JournalBatch::where('school_id', $school->id)
            ->where('source_type', 'payroll')
            ->where('source_id', $payroll->id)
            ->first();

        if ($existingBatch) {
            return $existingBatch;
        }

        // 1. Resolve / Create Expense Accounts (Debits)
        $salariesExpense = Account::firstOrCreate(
            ['school_id' => $school->id, 'code' => '6100'],
            ['name' => 'Salaries & Allowances Expense', 'type' => 'expense', 'category' => 'salary_expense', 'is_active' => true, 'is_postable' => true]
        );

        $employerNssaExpense = Account::firstOrCreate(
            ['school_id' => $school->id, 'code' => '6110'],
            ['name' => 'Employer NSSA Pension Expense', 'type' => 'expense', 'category' => 'salary_expense', 'is_active' => true, 'is_postable' => true]
        );

        $employerNecExpense = Account::firstOrCreate(
            ['school_id' => $school->id, 'code' => '6120'],
            ['name' => 'Employer NEC Contribution Expense', 'type' => 'expense', 'category' => 'salary_expense', 'is_active' => true, 'is_postable' => true]
        );

        // 2. Resolve / Create Statutory & Liability Control Accounts (Credits)
        $netSalariesPayable = Account::firstOrCreate(
            ['school_id' => $school->id, 'code' => '2101'],
            ['name' => 'Net Salaries Payable', 'type' => 'liability', 'category' => 'payable', 'is_active' => true, 'is_postable' => true]
        );

        $zimraPayePayable = Account::firstOrCreate(
            ['school_id' => $school->id, 'code' => '2102'],
            ['name' => 'ZIMRA PAYE Tax Payable', 'type' => 'liability', 'category' => 'payable', 'is_active' => true, 'is_postable' => true]
        );

        $zimraAidsLevyPayable = Account::firstOrCreate(
            ['school_id' => $school->id, 'code' => '2103'],
            ['name' => 'ZIMRA AIDS Levy Payable', 'type' => 'liability', 'category' => 'payable', 'is_active' => true, 'is_postable' => true]
        );

        $nssaTotalPayable = Account::firstOrCreate(
            ['school_id' => $school->id, 'code' => '2104'],
            ['name' => 'NSSA Social Security Total Payable', 'type' => 'liability', 'category' => 'payable', 'is_active' => true, 'is_postable' => true]
        );

        $necTotalPayable = Account::firstOrCreate(
            ['school_id' => $school->id, 'code' => '2105'],
            ['name' => 'NEC Sector Total Payable', 'type' => 'liability', 'category' => 'payable', 'is_active' => true, 'is_postable' => true]
        );

        $tradeUnionPayable = Account::firstOrCreate(
            ['school_id' => $school->id, 'code' => '2106'],
            ['name' => 'Trade Union Dues Payable', 'type' => 'liability', 'category' => 'payable', 'is_active' => true, 'is_postable' => true]
        );

        $medicalAidPayable = Account::firstOrCreate(
            ['school_id' => $school->id, 'code' => '2107'],
            ['name' => 'Medical Aid Contributions Payable', 'type' => 'liability', 'category' => 'payable', 'is_active' => true, 'is_postable' => true]
        );

        $staffLoansClearing = Account::firstOrCreate(
            ['school_id' => $school->id, 'code' => '1105'],
            ['name' => 'Staff Loan Repayments Clearing', 'type' => 'asset', 'category' => 'receivable', 'is_active' => true, 'is_postable' => true]
        );

        $otherDeductionsPayable = Account::firstOrCreate(
            ['school_id' => $school->id, 'code' => '2108'],
            ['name' => 'Other Payroll Deductions Payable', 'type' => 'liability', 'category' => 'payable', 'is_active' => true, 'is_postable' => true]
        );

        // 3. Compute Aggregates across Items
        $totalGross = (float)($payroll->total_gross_usd + $payroll->total_gross_zwg) ?: (float)$payroll->total_gross;
        $totalNet = (float)($payroll->total_net_usd + $payroll->total_net_zwg) ?: (float)$payroll->total_net;
        $totalPaye = (float)($payroll->total_paye_usd + $payroll->total_paye_zwg);
        $totalAidsLevy = (float)($payroll->total_aids_levy_usd + $payroll->total_aids_levy_zwg);

        $totalEmployeeNssa = (float)($payroll->items->sum('nssa_employee_usd') + $payroll->items->sum('nssa_employee_zwg'));
        $totalEmployerNssa = (float)($payroll->total_employer_nssa_usd + $payroll->total_employer_nssa_zwg) ?: (float)$payroll->total_employer_nssa;
        $combinedNssa = round($totalEmployeeNssa + $totalEmployerNssa, 2);

        $totalEmployeeNec = (float)($payroll->items->sum('nec_employee_usd') + $payroll->items->sum('nec_employee_zwg'));
        $totalEmployerNec = (float)($payroll->total_employer_nec_usd + $payroll->total_employer_nec_zwg);
        $combinedNec = round($totalEmployeeNec + $totalEmployerNec, 2);

        $totalTradeUnion = (float)($payroll->items->sum('trade_union_usd') + $payroll->items->sum('trade_union_zwg'));
        $totalMedicalAid = (float)($payroll->items->sum('medical_aid_usd') + $payroll->items->sum('medical_aid_zwg'));
        $totalLoanRepayment = (float)($payroll->items->sum('loan_repayment_usd') + $payroll->items->sum('loan_repayment_zwg'));
        $totalOtherDeductions = (float)($payroll->items->sum('other_deductions_usd') + $payroll->items->sum('other_deductions_zwg'));

        $entries = [];

        // --- DEBITS (Expenses) ---
        if ($totalGross > 0) {
            $entries[] = [
                'account_id' => $salariesExpense->id,
                'entry_type' => 'debit',
                'amount' => $totalGross,
                'memo' => "Salaries & Allowances Expense - {$payroll->period_year}/{$payroll->period_month}",
            ];
        }
        if ($totalEmployerNssa > 0) {
            $entries[] = [
                'account_id' => $employerNssaExpense->id,
                'entry_type' => 'debit',
                'amount' => $totalEmployerNssa,
                'memo' => "Employer NSSA Contribution (4.5%) - {$payroll->period_year}/{$payroll->period_month}",
            ];
        }
        if ($totalEmployerNec > 0) {
            $entries[] = [
                'account_id' => $employerNecExpense->id,
                'entry_type' => 'debit',
                'amount' => $totalEmployerNec,
                'memo' => "Employer NEC Sector Contribution - {$payroll->period_year}/{$payroll->period_month}",
            ];
        }

        // --- CREDITS (Payables & Clearings) ---
        if ($totalNet > 0) {
            $entries[] = [
                'account_id' => $netSalariesPayable->id,
                'entry_type' => 'credit',
                'amount' => $totalNet,
                'memo' => "Net Salaries Payable - {$payroll->period_year}/{$payroll->period_month}",
            ];
        }
        if ($totalPaye > 0) {
            $entries[] = [
                'account_id' => $zimraPayePayable->id,
                'entry_type' => 'credit',
                'amount' => $totalPaye,
                'memo' => "ZIMRA PAYE Tax Payable - {$payroll->period_year}/{$payroll->period_month}",
            ];
        }
        if ($totalAidsLevy > 0) {
            $entries[] = [
                'account_id' => $zimraAidsLevyPayable->id,
                'entry_type' => 'credit',
                'amount' => $totalAidsLevy,
                'memo' => "ZIMRA AIDS Levy Payable (3%) - {$payroll->period_year}/{$payroll->period_month}",
            ];
        }
        if ($combinedNssa > 0) {
            $entries[] = [
                'account_id' => $nssaTotalPayable->id,
                'entry_type' => 'credit',
                'amount' => $combinedNssa,
                'memo' => "NSSA Social Security Total Payable (Employee + Employer) - {$payroll->period_year}/{$payroll->period_month}",
            ];
        }
        if ($combinedNec > 0) {
            $entries[] = [
                'account_id' => $necTotalPayable->id,
                'entry_type' => 'credit',
                'amount' => $combinedNec,
                'memo' => "NEC Council Total Payable (Employee + Employer) - {$payroll->period_year}/{$payroll->period_month}",
            ];
        }
        if ($totalTradeUnion > 0) {
            $entries[] = [
                'account_id' => $tradeUnionPayable->id,
                'entry_type' => 'credit',
                'amount' => $totalTradeUnion,
                'memo' => "Trade Union Dues Payable - {$payroll->period_year}/{$payroll->period_month}",
            ];
        }
        if ($totalMedicalAid > 0) {
            $entries[] = [
                'account_id' => $medicalAidPayable->id,
                'entry_type' => 'credit',
                'amount' => $totalMedicalAid,
                'memo' => "Medical Aid Contributions Payable - {$payroll->period_year}/{$payroll->period_month}",
            ];
        }
        if ($totalLoanRepayment > 0) {
            $entries[] = [
                'account_id' => $staffLoansClearing->id,
                'entry_type' => 'credit',
                'amount' => $totalLoanRepayment,
                'memo' => "Staff Loan Repayments Payroll Recovery - {$payroll->period_year}/{$payroll->period_month}",
            ];
        }
        if ($totalOtherDeductions > 0) {
            $entries[] = [
                'account_id' => $otherDeductionsPayable->id,
                'entry_type' => 'credit',
                'amount' => $totalOtherDeductions,
                'memo' => "Other Payroll Deductions Payable - {$payroll->period_year}/{$payroll->period_month}",
            ];
        }

        $batch = $this->createJournalBatch([
            'school_id' => $school->id,
            'transaction_date' => $payroll->processed_date ?? now()->toDateString(),
            'reference_number' => "PAY-{$payroll->period_year}-{$payroll->period_month}",
            'description' => "Monthly Staff Payroll Run & Statutory Remittance - {$payroll->period_year}/" . sprintf('%02d', $payroll->period_month),
            'source_type' => 'payroll',
            'source_id' => $payroll->id,
            'status' => 'posted',
            'created_by' => $payroll->created_by ?? auth()->id(),
            'entries' => $entries,
        ]);

        $payroll->update(['journal_batch_id' => $batch->id]);

        return $batch;
    }

    /**
     * Determine the offsite ledger account based on cashbook category and type dynamically.
     */
    public function determineOffsetAccount(int $schoolId, string $category, string $type): ?Account
    {
        $resolver = app(\App\Services\Finance\FinancialAccountResolver::class);
        try {
            if ($type === 'expense') {
                return $resolver->getExpenseAccount($schoolId, $category);
            } else {
                return $resolver->getMappedAccount($schoolId, 'revenue_category', $category);
            }
        } catch (\Exception $e) {
            return Account::where('school_id', $schoolId)
                ->where('type', $type === 'expense' ? 'expense' : 'revenue')
                ->where('is_postable', true)
                ->where('is_active', true)
                ->first();
        }
    }

    /**
     * Post authoritative opening balances as of cutover date (e.g. 2026-01-01).
     * Validates balance equality (Debits == Credits), prevents duplicates, and records to GL.
     */
    public function postOpeningBalances(
        School|int $school,
        array $glBalances,
        string $asOfDate = '2026-01-01',
        ?int $userId = null,
        ?string $reference = null
    ): JournalBatch {
        $schoolId = $school instanceof School ? $school->id : $school;
        $ref = $reference ?? "OPENING-{$asOfDate}-{$schoolId}";

        // Idempotency: prevent duplicate opening balance posting
        $existing = JournalBatch::where('school_id', $schoolId)
            ->where(function ($q) use ($ref, $asOfDate) {
                $q->where('reference_number', $ref)
                  ->orWhere(function ($sub) use ($asOfDate) {
                      $sub->where('source_type', 'opening_balance')
                          ->where('transaction_date', $asOfDate);
                  });
            })
            ->first();

        if ($existing) {
            return $existing;
        }

        $entries = [];
        $totalDebit = 0.0;
        $totalCredit = 0.0;

        foreach ($glBalances as $item) {
            $accountId = $item['account_id'];
            $debit = round((float) ($item['debit'] ?? 0), 2);
            $credit = round((float) ($item['credit'] ?? 0), 2);
            $memo = $item['memo'] ?? "Opening balance as of {$asOfDate}";

            if ($debit <= 0 && $credit <= 0) {
                continue;
            }

            if ($debit > 0) {
                $entries[] = [
                    'account_id' => $accountId,
                    'entry_type' => 'debit',
                    'amount' => $debit,
                    'memo' => $memo,
                ];
                $totalDebit += $debit;
            }

            if ($credit > 0) {
                $entries[] = [
                    'account_id' => $accountId,
                    'entry_type' => 'credit',
                    'amount' => $credit,
                    'memo' => $memo,
                ];
                $totalCredit += $credit;
            }
        }

        $diff = round($totalDebit - $totalCredit, 2);
        if ($diff != 0.0) {
            // Balance via Opening Balance Equity
            $resolver = app(\App\Services\Finance\FinancialAccountResolver::class);
            $equityAccount = $resolver->getOpeningBalanceEquityAccount($schoolId);

            if ($diff > 0) {
                // Debits exceed credits: Credit Equity
                $entries[] = [
                    'account_id' => $equityAccount->id,
                    'entry_type' => 'credit',
                    'amount' => abs($diff),
                    'memo' => 'Opening Balance Equity offset',
                ];
            } else {
                // Credits exceed debits: Debit Equity
                $entries[] = [
                    'account_id' => $equityAccount->id,
                    'entry_type' => 'debit',
                    'amount' => abs($diff),
                    'memo' => 'Opening Balance Equity offset',
                ];
            }
        }

        return $this->createJournalBatch([
            'school_id' => $schoolId,
            'transaction_date' => $asOfDate,
            'reference_number' => $ref,
            'description' => "Opening Balances as of {$asOfDate}",
            'source_type' => 'opening_balance',
            'source_id' => null,
            'status' => 'posted',
            'created_by' => $userId ?? auth()->id() ?? 1,
            'entries' => $entries,
        ]);
    }
}
