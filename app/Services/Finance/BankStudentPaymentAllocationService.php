<?php

namespace App\Services\Finance;

use App\Models\Account;
use App\Models\AuditLog;
use App\Models\BankTransaction;
use App\Models\BankStudentPaymentReviewState;
use App\Models\CashbookTransaction;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\Student;
use App\Services\AccountingService;
use App\Services\BankReconciliationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class BankStudentPaymentAllocationService
{
    public const DESCRIPTION_PREFIX = 'Synthetic register import; Student ';

    private const TERM_ONE_VALUES = ['Term 1', 'Term1', 'First Term', '1'];

    private const ALLOWED_TERM_VALUES = [
        'Term 1', 'Term1', 'First Term', '1',
        'Term 2', 'Term2', 'Second Term', '2',
        'Term 3', 'Term3', 'Third Term', '3',
    ];

    private const TERM_VARIATIONS = [
        'Term 1' => ['Term 1', 'Term1', 'First Term', '1'],
        'Term 2' => ['Term 2', 'Term2', 'Second Term', '2'],
        'Term 3' => ['Term 3', 'Term3', 'Third Term', '3'],
    ];

    public function pendingQuery(int $schoolId, int $accountId)
    {
        $query = $this->reviewableQuery($schoolId, $accountId);
        if (! Schema::hasTable('bank_student_payment_review_states')) {
            return $query;
        }

        return $query
            ->whereNotExists(function ($query) {
                $query->selectRaw('1')->from('bank_student_payment_review_states as review_states')
                    ->whereColumn('review_states.bank_transaction_id', 'bank_transactions.id')
                    ->whereNotNull('review_states.deferred_at')
                    ->where(function ($active) {
                        $active->whereNull('review_states.restored_at')
                            ->orWhereColumn('review_states.deferred_at', '>', 'review_states.restored_at');
                    });
            });
    }

    public function deferredQuery(int $schoolId, int $accountId)
    {
        $query = $this->reviewableQuery($schoolId, $accountId);
        if (! Schema::hasTable('bank_student_payment_review_states')) {
            return $query->whereRaw('1 = 0');
        }

        return $query
            ->with(['paymentAllocationReview.student'])
            ->whereExists(function ($query) {
                $query->selectRaw('1')->from('bank_student_payment_review_states as review_states')
                    ->whereColumn('review_states.bank_transaction_id', 'bank_transactions.id')
                    ->whereNotNull('review_states.deferred_at')
                    ->where(function ($active) {
                        $active->whereNull('review_states.restored_at')
                            ->orWhereColumn('review_states.deferred_at', '>', 'review_states.restored_at');
                    });
            });
    }

    public function reviewableQuery(int $schoolId, int $accountId)
    {
        return BankTransaction::query()
            ->where('school_id', $schoolId)
            ->where('account_id', $accountId)
            ->where('source', 'bank_statement')
            ->where('transaction_type', 'credit')
            ->where('status', 'unmatched')
            ->where('description', 'like', self::DESCRIPTION_PREFIX . '%')
            ->orderBy('transaction_date')
            ->orderBy('id');
    }

    /** Defer all currently pending source lines in this account that can be tied to this student. */
    public function deferStudentLines(int $schoolId, int $accountId, int $transactionId, int $studentId, int $userId): int
    {
        if (! Schema::hasTable('bank_student_payment_review_states')) {
            throw ValidationException::withMessages(['queue' => 'The deferred payment queue is not enabled yet. Apply the additive queue migration first.']);
        }

        $current = $this->pendingQuery($schoolId, $accountId)->findOrFail($transactionId);
        $student = Student::query()->where('school_id', $schoolId)->findOrFail($studentId);
        $numbers = array_filter(array_map(static fn ($value) => trim((string) $value), [
            $student->admission_number,
            $student->registration_number,
        ]));
        $identifierRows = Student::query()->where('school_id', $schoolId)
            ->where(function ($query) use ($numbers) {
                if ($numbers) {
                    $query->whereIn('admission_number', $numbers)->orWhereIn('registration_number', $numbers);
                } else {
                    $query->whereRaw('1 = 0');
                }
            })->get(['id', 'admission_number', 'registration_number']);
        $numberOwners = [];
        foreach ($identifierRows as $row) {
            foreach ([$row->admission_number, $row->registration_number] as $number) {
                $number = trim((string) $number);
                if ($number !== '') $numberOwners[$number][] = (int) $row->id;
            }
        }
        $uniqueNumbers = array_values(array_filter($numbers, fn ($number) => count(array_unique($numberOwners[$number] ?? [])) === 1
            && (int) $numberOwners[$number][0] === (int) $student->id));
        $normalizedNames = $this->normalizeName(trim(implode(' ', array_filter([
            $student->first_name,
            $student->other_names,
        ]))));
        $surname = mb_strtolower(trim((string) $student->last_name));
        $sameNameStudents = Student::query()->where('school_id', $schoolId)
            ->whereRaw('LOWER(last_name) = ?', [$surname])
            ->get(['id', 'first_name', 'other_names'])
            ->filter(fn (Student $candidate) => $this->normalizeName(trim(implode(' ', array_filter([
                $candidate->first_name,
                $candidate->other_names,
            ])))) === $normalizedNames)
            ->values();
        $uniqueNameMatch = $sameNameStudents->count() === 1 && (int) $sameNameStudents->first()->id === (int) $student->id;
        $deferredCount = 0;

        DB::transaction(function () use ($current, $student, $uniqueNumbers, $normalizedNames, $surname, $uniqueNameMatch, $schoolId, $accountId, $userId, &$deferredCount) {
            $this->reviewableQuery($schoolId, $accountId)->select(['id', 'school_id', 'description'])->reorder()->orderBy('bank_transactions.id')
                ->chunkById(200, function ($transactions) use ($current, $student, $uniqueNumbers, $normalizedNames, $surname, $uniqueNameMatch, $schoolId, $userId, &$deferredCount) {
                    foreach ($transactions as $transaction) {
                        $source = $this->parseSourceDescription((string) $transaction->description);
                        $matches = (int) $transaction->id === (int) $current->id;

                        if (! $matches && $source) {
                            $sourceNumber = trim((string) $source['student_number']);
                            $numberMatches = $sourceNumber !== '' && $sourceNumber !== '[number blank]' && in_array($sourceNumber, $uniqueNumbers, true);
                            $nameMatches = $uniqueNameMatch && $source['surname'] !== ''
                                && mb_strtolower($source['surname']) === $surname
                                && $this->normalizeName($source['given_names']) === $normalizedNames;
                            $matches = $numberMatches || $nameMatches;
                        }

                        if (! $matches) continue;

                        BankStudentPaymentReviewState::updateOrCreate(
                            ['bank_transaction_id' => $transaction->id],
                            [
                                'school_id' => $schoolId,
                                'student_id' => $student->id,
                                'deferred_by' => $userId,
                                'deferred_at' => now(),
                                'restored_by' => null,
                                'restored_at' => null,
                            ]
                        );
                        $deferredCount++;
                    }
                }, 'bank_transactions.id', 'id');
        });

        return $deferredCount;
    }

    public function restoreStudentLines(int $schoolId, int $accountId, int $studentId, int $userId): int
    {
        if (! Schema::hasTable('bank_student_payment_review_states')) {
            throw ValidationException::withMessages(['queue' => 'The deferred payment queue is not enabled yet. Apply the additive queue migration first.']);
        }

        return BankStudentPaymentReviewState::query()
            ->where('school_id', $schoolId)
            ->where('student_id', $studentId)
            ->whereHas('bankTransaction', fn ($query) => $query->where('account_id', $accountId)
                ->where('status', 'unmatched')->where('source', 'bank_statement')
                ->where('transaction_type', 'credit')->where('description', 'like', self::DESCRIPTION_PREFIX.'%'))
            ->whereNotNull('deferred_at')
            ->where(function ($query) {
                $query->whereNull('restored_at')->orWhereColumn('deferred_at', '>', 'restored_at');
            })
            ->update(['restored_by' => $userId, 'restored_at' => now(), 'updated_at' => now()]);
    }

    public function suggest(BankTransaction $transaction, int $referenceCount = 1): array
    {
        $source = $this->parseSourceDescription($transaction->description);
        $candidates = $source ? $this->findStudentCandidates((int) $transaction->school_id, $source) : collect();
        $student = $candidates->count() === 1 ? $candidates->first() : null;
        $numberMatched = $student && $source && $source['student_number'] !== '' && $source['student_number'] !== '[number blank]'
            && in_array($source['student_number'], [$student->admission_number, $student->registration_number], true);

        $reason = null;
        if (! $source) {
            $reason = 'The imported line does not contain the expected student and source-row details.';
        } elseif ($candidates->isEmpty()) {
            $reason = 'No school student matched the imported admission or registration number, or exact name.';
        } elseif ($candidates->count() > 1) {
            $reason = 'More than one student matches. Choose the correct student manually.';
        }

        $reference = trim((string) $transaction->reference_number);
        $referenceNeedsReview = $reference === '' || $referenceCount > 1;

        return [
            'source' => $source,
            'candidates' => $candidates,
            'student' => $student,
            'invoice' => null,
            'reason' => $reason,
            'match_basis' => $source && $student
                ? ($numberMatched ? 'ERP admission/registration number match' : 'Exact name match; verify')
                : null,
            'reference_needs_review' => $referenceNeedsReview,
            'reference_count' => $referenceCount,
            'ready' => false,
        ];
    }

    public function searchStudents(int $schoolId, string $search)
    {
        $search = trim($search);
        if (mb_strlen($search) < 2) {
            return collect();
        }

        $like = '%' . addcslashes($search, '%_\\') . '%';

        return Student::query()
            ->select(['id', 'school_id', 'first_name', 'last_name', 'other_names', 'admission_number', 'registration_number'])
            ->where('school_id', $schoolId)
            ->where(function ($query) use ($like) {
                $query->where('first_name', 'like', $like)
                    ->orWhere('last_name', 'like', $like)
                    ->orWhere('other_names', 'like', $like)
                    ->orWhere('admission_number', 'like', $like)
                    ->orWhere('registration_number', 'like', $like);
            })
            ->orderBy('last_name')->orderBy('first_name')->limit(15)->get();
    }

    public function openTermOneInvoicesQuery(int $schoolId, int $studentId, ?string $term = null)
    {
        $terms = $term && isset(self::TERM_VARIATIONS[$term])
            ? self::TERM_VARIATIONS[$term]
            : self::ALLOWED_TERM_VALUES;

        return Invoice::query()
            ->select(['id', 'school_id', 'student_id', 'number', 'academic_year', 'term', 'total_amount', 'balance', 'status', 'issued_at'])
            ->where('school_id', $schoolId)
            ->where('student_id', $studentId)
            ->where('academic_year', '2026')
            ->whereIn('term', $terms)
            ->whereNotIn('status', ['cancelled', 'void', 'deleted'])
            ->where('balance', '>', 0)
            ->orderBy('issued_at')->orderBy('id');
    }

    public function paidTermOneInvoicesQuery(int $schoolId, int $studentId, ?string $term = null)
    {
        $terms = $term && isset(self::TERM_VARIATIONS[$term])
            ? self::TERM_VARIATIONS[$term]
            : self::ALLOWED_TERM_VALUES;

        return Invoice::query()
            ->select(['id', 'school_id', 'student_id', 'number', 'academic_year', 'term', 'total_amount', 'balance', 'status', 'issued_at'])
            ->where('school_id', $schoolId)
            ->where('student_id', $studentId)
            ->where('academic_year', '2026')
            ->whereIn('term', $terms)
            ->whereNotIn('status', ['cancelled', 'void', 'deleted'])
            ->where('balance', '<=', 0)
            ->orderByDesc('issued_at')->orderByDesc('id');
    }

    public function post(BankTransaction $transaction, int $studentId, ?int $invoiceId, bool $referenceReviewed, int $userId): Payment
    {
        return DB::transaction(function () use ($transaction, $studentId, $invoiceId, $referenceReviewed, $userId) {
            $transaction = BankTransaction::where('school_id', $transaction->school_id)
                ->lockForUpdate()->findOrFail($transaction->id);

            if ($transaction->source !== 'bank_statement'
                || ! str_starts_with((string) $transaction->description, self::DESCRIPTION_PREFIX)
                || $transaction->transaction_type !== 'credit') {
                throw ValidationException::withMessages(['transaction' => 'Only incoming student-register bank lines can be posted here.']);
            }
            if ($transaction->status !== 'unmatched' || $this->cents($transaction->matched_amount) !== 0) {
                throw ValidationException::withMessages(['transaction' => 'This bank line is already matched or partly processed. Refresh the review before continuing.']);
            }
            if ($this->cents($transaction->amount) <= 0) {
                throw ValidationException::withMessages(['transaction' => 'The imported amount must be greater than zero.']);
            }

            $student = Student::where('school_id', $transaction->school_id)->findOrFail($studentId);
            $invoice = null;
            if ($invoiceId !== null) {
                $invoice = Invoice::where('school_id', $transaction->school_id)
                    ->where('student_id', $student->id)->lockForUpdate()->findOrFail($invoiceId);

                if ((string) $invoice->academic_year !== '2026' || ! in_array($invoice->term, self::ALLOWED_TERM_VALUES, true)) {
                    throw ValidationException::withMessages(['invoice' => 'Only the selected student’s 2026 invoice (Term 1, Term 2, or Term 3) can be used.']);
                }
                if (in_array(strtolower((string) $invoice->status), ['cancelled', 'void', 'deleted'], true) || $this->cents($invoice->balance) <= 0) {
                    throw ValidationException::withMessages(['invoice' => 'The selected invoice is not open for payment.']);
                }
            } else {
                if ($this->openTermOneInvoicesQuery((int) $transaction->school_id, (int) $student->id)->exists()) {
                    throw ValidationException::withMessages(['invoice' => 'This student still has an open 2026 invoice. Select that invoice instead (any overpayment is automatically recorded as advance credit).']);
                }
            }

            $period = app(AccountingPeriodService::class)->getPeriodForDate($transaction->transaction_date, (int) $transaction->school_id);
            if (! $period || ! $period->isOpen()) {
                throw ValidationException::withMessages(['period' => 'An explicitly open accounting period covering ' . $transaction->transaction_date->format('Y-m-d') . ' is required before posting.']);
            }

            $account = Account::where('school_id', $transaction->school_id)
                ->whereKey($transaction->account_id)->where('type', 'asset')->active()->postable()->first();
            if (! $account) {
                throw ValidationException::withMessages(['account' => 'The selected bank account is not active and postable for this school.']);
            }

            $reference = trim((string) $transaction->reference_number);
            $referenceCount = BankTransaction::where('school_id', $transaction->school_id)
                ->where('account_id', $transaction->account_id)
                ->where('source', 'bank_statement')
                ->where('transaction_type', 'credit')
                ->where('description', 'like', self::DESCRIPTION_PREFIX . '%')
                ->when($reference === '', fn ($query) => $query->whereNull('reference_number'), fn ($query) => $query->where('reference_number', $reference))
                ->count();
            if (($reference === '' || $referenceCount > 1) && ! $referenceReviewed) {
                throw ValidationException::withMessages(['reference' => 'Confirm that you reviewed the blank or repeated source reference before posting.']);
            }

            $amountCents = $this->cents($transaction->amount);
            $amount = $amountCents / 100;

            if ($invoice === null) {
                $guardianId = $student->guardians()->orderByDesc('guardian_student.is_primary')->value('guardians.id');
                $payment = Payment::create([
                    'school_id' => $transaction->school_id,
                    'student_id' => $student->id,
                    'guardian_id' => $guardianId,
                    'created_by' => $userId,
                    'method' => 'bank',
                    'account_id' => $account->id,
                    'reference' => $reference !== '' ? $reference : null,
                    'mopse_receipt_number' => null,
                    'amount' => $amount,
                    'paid_at' => $transaction->transaction_date,
                    'status' => 'completed',
                    'is_advance' => true,
                    'advance_balance' => $amount,
                ]);

                $journal = app(AccountingService::class)->postAdvancePayment($payment, $account->id);
                $bankEntry = $journal->entries->firstWhere('account_id', $account->id);
                $cashbookTransaction = $bankEntry
                    ? CashbookTransaction::where('school_id', $transaction->school_id)
                        ->where('account_id', $account->id)
                        ->where('journal_entry_id', $bankEntry->id)
                        ->lockForUpdate()->first()
                    : null;

                if (! $cashbookTransaction) {
                    throw ValidationException::withMessages(['cashbook' => 'The advance payment did not create its matching bank cashbook entry; all changes were rolled back.']);
                }

                app(BankReconciliationService::class)->createMatch($transaction, $cashbookTransaction, $amount, 'manual');

                AuditLog::create([
                    'school_id' => $transaction->school_id,
                    'user_id' => $userId,
                    'action' => 'student_bank_advance_payment_posted',
                    'model_type' => Payment::class,
                    'model_id' => $payment->id,
                    'module' => 'finance',
                    'new_values' => [
                        'bank_transaction_id' => $transaction->id,
                        'student_id' => $student->id,
                        'invoice_id' => null,
                        'amount' => $amount,
                        'applied_amount' => 0.0,
                        'overpayment_advance_balance' => $amount,
                        'paid_at' => $transaction->transaction_date->toDateString(),
                        'reference' => $reference !== '' ? $reference : null,
                        'journal_batch_id' => $journal->id,
                    ],
                    'description' => 'Student advance bank payment accepted from imported bank transaction (Prepaid Fees, no invoice).',
                    'ip_address' => request()->ip(),
                    'user_agent' => request()->userAgent(),
                ]);

                return $payment->refresh();
            }

            $invoiceBalanceCents = $this->cents($invoice->balance);
            $appliedCents = min($amountCents, $invoiceBalanceCents);
            $overpaymentCents = max(0, $amountCents - $appliedCents);
            $appliedAmount = $appliedCents / 100;
            $overpaymentAmount = $overpaymentCents / 100;

            $allocations = $this->fifoItemAllocations($invoice, $appliedAmount);
            $allocations = app(ScholarshipService::class)->paymentAllocations($invoice, $allocations, $appliedAmount);

            $payment = Payment::create([
                'school_id' => $transaction->school_id,
                'student_id' => $student->id,
                'guardian_id' => $invoice->guardian_id,
                'created_by' => $userId,
                'method' => 'bank',
                'account_id' => $account->id,
                'reference' => $reference !== '' ? $reference : null,
                'mopse_receipt_number' => null,
                'amount' => $amount,
                'paid_at' => $transaction->transaction_date,
                'status' => 'completed',
                'is_advance' => $overpaymentCents > 0,
                'advance_balance' => $overpaymentAmount,
            ]);

            if ($allocations) {
                $items = $invoice->items()->with('feeStructure')->whereIn('id', array_keys($allocations))->get()->keyBy('id');
                foreach ($allocations as $itemId => $allocatedAmount) {
                    $item = $items->get($itemId);
                    PaymentAllocation::create([
                        'payment_id' => $payment->id,
                        'invoice_id' => $invoice->id,
                        'invoice_item_id' => $itemId,
                        'vote_code' => $item?->effective_vote_code,
                        'amount' => $allocatedAmount,
                    ]);
                }
            } else {
                PaymentAllocation::create(['payment_id' => $payment->id, 'invoice_id' => $invoice->id, 'amount' => $appliedAmount]);
            }

            $balance = max(0, $invoiceBalanceCents - $appliedCents) / 100;
            $invoice->update(['balance' => $balance, 'status' => $balance <= 0 ? 'paid' : 'partial']);

            $journal = app(AccountingService::class)->postPayment($payment, $invoice, $account->id, $appliedAmount);
            $bankEntry = $journal->entries->firstWhere('account_id', $account->id);
            $cashbookTransaction = $bankEntry
                ? CashbookTransaction::where('school_id', $transaction->school_id)
                    ->where('account_id', $account->id)
                    ->where('journal_entry_id', $bankEntry->id)
                    ->lockForUpdate()->first()
                : null;

            if (! $cashbookTransaction) {
                throw ValidationException::withMessages(['cashbook' => 'The payment did not create its matching bank cashbook entry; all changes were rolled back.']);
            }

            app(BankReconciliationService::class)->createMatch($transaction, $cashbookTransaction, $amount, 'manual');

            AuditLog::create([
                'school_id' => $transaction->school_id,
                'user_id' => $userId,
                'action' => 'student_bank_payment_posted',
                'model_type' => Payment::class,
                'model_id' => $payment->id,
                'module' => 'finance',
                'new_values' => [
                    'bank_transaction_id' => $transaction->id,
                    'student_id' => $student->id,
                    'invoice_id' => $invoice->id,
                    'amount' => $amount,
                    'applied_amount' => $appliedAmount,
                    'overpayment_advance_balance' => $overpaymentAmount,
                    'paid_at' => $transaction->transaction_date->toDateString(),
                    'reference' => $reference !== '' ? $reference : null,
                    'journal_batch_id' => $journal->id,
                ],
                'description' => $overpaymentCents > 0
                    ? 'Student bank payment accepted from imported bank transaction (includes overpayment advance credit).'
                    : 'Student bank payment accepted from imported bank transaction.',
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
            ]);

            return $payment->refresh();
        });
    }

    public function determineTermForDate(\Carbon\CarbonInterface $date): string
    {
        $month = (int) $date->month;

        if ($month <= 4) {
            return 'Term 1';
        }

        if ($month <= 8) {
            return 'Term 2';
        }

        return 'Term 3';
    }

    public function canonicalTerm(?string $term): ?string
    {
        $clean = trim((string) $term);
        foreach (self::TERM_VARIATIONS as $canonical => $variants) {
            if (in_array($clean, $variants, true)) {
                return $canonical;
            }
        }

        return null;
    }

    /**
     * Plan how a payment on $paymentDate should allocate across a student's open 2026 invoices:
     * 1) Open invoice(s) matching the payment date's term first.
     * 2) Any remaining balance cascades to other open 2026 invoices (oldest first).
     * 3) Any leftover after all open 2026 invoices are cleared stays as Advance Credit (Prepaid Fees).
     */
    public function planInvoiceAllocations(
        int $schoolId,
        int $studentId,
        float $paymentAmount,
        \Carbon\CarbonInterface $paymentDate,
        ?\Illuminate\Support\Collection $preloadedInvoices = null,
        array &$simulatedBalancesCents = []
    ): array {
        $targetTerm = $this->determineTermForDate($paymentDate);

        $openInvoices = $preloadedInvoices !== null
            ? $preloadedInvoices->values()
            : $this->openTermOneInvoicesQuery($schoolId, $studentId)->get();

        $ordered = $openInvoices->sortBy(function (Invoice $inv) use ($targetTerm) {
            $isTarget = $this->canonicalTerm($inv->term) === $targetTerm ? 0 : 1;
            $issued = $inv->issued_at ? $inv->issued_at->format('Y-m-d') : '9999-12-31';

            return sprintf('%d-%s-%010d', $isTarget, $issued, (int) $inv->id);
        })->values();

        $remainingCents = $this->cents($paymentAmount);
        $allocations = [];

        foreach ($ordered as $inv) {
            if ($remainingCents <= 0) {
                break;
            }
            $invId = (int) $inv->id;
            $balCents = array_key_exists($invId, $simulatedBalancesCents)
                ? (int) $simulatedBalancesCents[$invId]
                : $this->cents($inv->balance);

            if ($balCents <= 0) {
                continue;
            }

            $takeCents = min($remainingCents, $balCents);
            $allocations[] = [
                'invoice' => $inv,
                'invoice_id' => $invId,
                'number' => $inv->number,
                'term' => $this->canonicalTerm($inv->term) ?? (string) $inv->term,
                'amount' => $takeCents / 100,
                'remaining_after' => ($balCents - $takeCents) / 100,
            ];
            $remainingCents -= $takeCents;
            if (array_key_exists($invId, $simulatedBalancesCents)) {
                $simulatedBalancesCents[$invId] = $balCents - $takeCents;
            }
        }

        return [
            'target_term' => $targetTerm,
            'primary_invoice' => $allocations[0]['invoice'] ?? null,
            'allocations' => $allocations,
            'advance_amount' => $remainingCents / 100,
        ];
    }

    /**
     * Post a bank line using date-based primary invoice selection + automatic overflow cascade
     * to any other open 2026 invoices for the student.
     */
    public function postSmart(
        BankTransaction $transaction,
        int $studentId,
        bool $referenceReviewed,
        int $userId,
        string $sourceTag = 'exact_auto'
    ): array {
        $plan = $this->planInvoiceAllocations(
            (int) $transaction->school_id,
            $studentId,
            (float) $transaction->amount,
            $transaction->transaction_date
        );

        $primaryInvoice = $plan['primary_invoice'];
        $payment = $this->post(
            $transaction,
            $studentId,
            $primaryInvoice ? (int) $primaryInvoice->id : null,
            $referenceReviewed,
            $userId
        );

        $allocatedSummary = [];
        if ($primaryInvoice) {
            $primaryApplied = min((float) $transaction->amount, (float) $primaryInvoice->balance);
            $allocatedSummary[] = [
                'invoice_id' => (int) $primaryInvoice->id,
                'number' => $primaryInvoice->number,
                'term' => $this->canonicalTerm($primaryInvoice->term) ?? (string) $primaryInvoice->term,
                'amount' => round($primaryApplied, 2),
            ];
        }

        // Cascade any remaining advance_balance to additional open 2026 invoices (oldest first)
        if ($this->cents($payment->advance_balance) > 0) {
            $extraInvoices = $this->openTermOneInvoicesQuery((int) $transaction->school_id, $studentId)
                ->when($primaryInvoice, fn ($q) => $q->where('id', '!=', $primaryInvoice->id))
                ->get();

            foreach ($extraInvoices as $extraInvoice) {
                $payment->refresh();
                $advCents = $this->cents($payment->advance_balance);
                if ($advCents <= 0) {
                    break;
                }

                $appliedExtra = DB::transaction(function () use ($payment, $extraInvoice, $advCents, $userId, $sourceTag) {
                    $lockedPayment = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
                    $lockedInvoice = Invoice::whereKey($extraInvoice->id)->lockForUpdate()->firstOrFail();

                    $payAdvCents = $this->cents($lockedPayment->advance_balance);
                    $invBalCents = $this->cents($lockedInvoice->balance);
                    $takeCents = min($payAdvCents, $invBalCents, $advCents);
                    if ($takeCents <= 0) {
                        return 0.0;
                    }

                    $applyAmount = $takeCents / 100;
                    $itemAllocations = $this->fifoItemAllocations($lockedInvoice, $applyAmount);
                    $itemAllocations = app(ScholarshipService::class)->paymentAllocations($lockedInvoice, $itemAllocations, $applyAmount);

                    $lockedPayment->update([
                        'advance_balance' => max(0, $payAdvCents - $takeCents) / 100,
                    ]);

                    if ($itemAllocations) {
                        $items = $lockedInvoice->items()->with('feeStructure')->whereIn('id', array_keys($itemAllocations))->get()->keyBy('id');
                        foreach ($itemAllocations as $itemId => $allocAmt) {
                            $item = $items->get($itemId);
                            PaymentAllocation::create([
                                'payment_id' => $lockedPayment->id,
                                'invoice_id' => $lockedInvoice->id,
                                'invoice_item_id' => $itemId,
                                'vote_code' => $item?->effective_vote_code,
                                'amount' => $allocAmt,
                            ]);
                        }
                    } else {
                        PaymentAllocation::create([
                            'payment_id' => $lockedPayment->id,
                            'invoice_id' => $lockedInvoice->id,
                            'amount' => $applyAmount,
                        ]);
                    }

                    $newBal = max(0, $invBalCents - $takeCents) / 100;
                    $lockedInvoice->update([
                        'balance' => $newBal,
                        'status' => $newBal <= 0 ? 'paid' : 'partial',
                    ]);

                    app(AccountingService::class)->postAdvanceAllocation($lockedPayment, $lockedInvoice, $applyAmount);

                    AuditLog::create([
                        'school_id' => $lockedPayment->school_id,
                        'user_id' => $userId,
                        'action' => 'student_bank_payment_overflow_allocated',
                        'model_type' => Payment::class,
                        'model_id' => $lockedPayment->id,
                        'module' => 'finance',
                        'new_values' => [
                            'invoice_id' => $lockedInvoice->id,
                            'invoice_number' => $lockedInvoice->number,
                            'applied_amount' => $applyAmount,
                            'remaining_advance_balance' => (float) $lockedPayment->advance_balance,
                            'source_tag' => $sourceTag,
                        ],
                        'description' => "Automatically cascaded overpayment balance to outstanding invoice {$lockedInvoice->number} ({$sourceTag}).",
                        'ip_address' => request()->ip(),
                        'user_agent' => substr((string) request()->userAgent(), 0, 255),
                    ]);

                    return $applyAmount;
                });

                if ($appliedExtra > 0) {
                    $allocatedSummary[] = [
                        'invoice_id' => (int) $extraInvoice->id,
                        'number' => $extraInvoice->number,
                        'term' => $this->canonicalTerm($extraInvoice->term) ?? (string) $extraInvoice->term,
                        'amount' => round($appliedExtra, 2),
                    ];
                }
            }
        }

        $payment->refresh();

        return [
            'payment' => $payment,
            'allocated_invoices' => $allocatedSummary,
            'advance_balance' => (float) $payment->advance_balance,
        ];
    }

    /**
     * Fast single-pass scan of all active pending lines for an account to separate:
     * - 100% unique exact student matches (ready for bulk chunked auto-posting)
     * - Unmatched / ambiguous lines (ready for Mistral AI smart matching or manual review)
     */
    public function scanExactMatches(int $schoolId, int $accountId): array
    {
        $pending = $this->pendingQuery($schoolId, $accountId)
            ->select(['id', 'school_id', 'account_id', 'transaction_date', 'amount', 'description', 'reference_number'])
            ->get();

        $students = Student::query()
            ->where('school_id', $schoolId)
            ->select(['id', 'school_id', 'first_name', 'last_name', 'other_names', 'admission_number', 'registration_number'])
            ->orderBy('id')
            ->get();

        $byNumber = [];
        $byFullName = [];
        foreach ($students as $student) {
            foreach ([$student->admission_number, $student->registration_number] as $num) {
                $cleanNum = trim((string) $num);
                if ($cleanNum !== '') {
                    $byNumber[$cleanNum][$student->id] = $student;
                }
            }
            $surname = mb_strtolower(trim((string) $student->last_name));
            $given = $this->normalizeName(trim(implode(' ', array_filter([$student->first_name, $student->other_names]))));
            if ($surname !== '' && $given !== '') {
                $byFullName[$surname . '|' . $given][$student->id] = $student;
            }
        }

        $openInvoicesByStudent = Invoice::query()
            ->select(['id', 'school_id', 'student_id', 'number', 'academic_year', 'term', 'total_amount', 'balance', 'status', 'issued_at'])
            ->where('school_id', $schoolId)
            ->where('academic_year', '2026')
            ->whereIn('term', self::ALLOWED_TERM_VALUES)
            ->whereNotIn('status', ['cancelled', 'void', 'deleted'])
            ->where('balance', '>', 0)
            ->orderBy('issued_at')
            ->orderBy('id')
            ->get()
            ->groupBy('student_id');

        $simulatedBalancesCents = [];
        foreach ($openInvoicesByStudent as $studentInvoices) {
            foreach ($studentInvoices as $inv) {
                $simulatedBalancesCents[(int) $inv->id] = $this->cents($inv->balance);
            }
        }

        $exactMatches = [];
        $unmatched = [];
        $exactTotalCents = 0;

        foreach ($pending as $tx) {
            $source = $this->parseSourceDescription((string) $tx->description);
            $matchedStudent = null;
            $matchBasis = null;

            if ($source) {
                $num = $source['student_number'];
                if ($num !== '' && $num !== '[number blank]' && isset($byNumber[$num]) && count($byNumber[$num]) === 1) {
                    $matchedStudent = array_values($byNumber[$num])[0];
                    $matchBasis = 'Exact student number';
                } elseif ($source['surname'] !== '' && $source['given_names'] !== '') {
                    $key = mb_strtolower($source['surname']) . '|' . $this->normalizeName($source['given_names']);
                    if (isset($byFullName[$key]) && count($byFullName[$key]) === 1) {
                        $matchedStudent = array_values($byFullName[$key])[0];
                        $matchBasis = 'Exact full name';
                    }
                }
            }

            if ($matchedStudent) {
                $studentInvoices = $openInvoicesByStudent->get($matchedStudent->id, collect());
                $plan = $this->planInvoiceAllocations(
                    $schoolId,
                    (int) $matchedStudent->id,
                    (float) $tx->amount,
                    $tx->transaction_date,
                    $studentInvoices,
                    $simulatedBalancesCents
                );

                $allocText = collect($plan['allocations'])->map(
                    fn ($a) => $a['number'] . ' (' . $a['term'] . ': $' . number_format($a['amount'], 2) . ')'
                )->implode(' + ');

                if ($plan['advance_amount'] > 0.005) {
                    $allocText = trim($allocText . ($allocText !== '' ? ' + ' : '') . 'Advance: $' . number_format($plan['advance_amount'], 2));
                }

                $exactTotalCents += $this->cents($tx->amount);
                $exactMatches[] = [
                    'transaction_id' => (int) $tx->id,
                    'date' => $tx->transaction_date->format('d M Y'),
                    'amount' => round((float) $tx->amount, 2),
                    'bank_name' => $source['student_name'] ?? (string) $tx->description,
                    'student_id' => (int) $matchedStudent->id,
                    'student_name' => trim($matchedStudent->first_name . ' ' . $matchedStudent->other_names . ' ' . $matchedStudent->last_name),
                    'student_number' => $matchedStudent->admission_number ?: $matchedStudent->registration_number ?: ('#' . $matchedStudent->id),
                    'match_basis' => $matchBasis,
                    'target_term' => $plan['target_term'],
                    'allocation_plan' => $allocText ?: 'Advance Credit',
                    'advance_amount' => $plan['advance_amount'],
                ];
            } else {
                $unmatched[] = [
                    'transaction_id' => (int) $tx->id,
                    'date' => $tx->transaction_date->format('d M Y'),
                    'amount' => round((float) $tx->amount, 2),
                    'bank_name' => $source['student_name'] ?? (string) $tx->description,
                    'student_number' => $source['student_number'] ?? '',
                ];
            }
        }

        return [
            'total_pending' => $pending->count(),
            'exact_count' => count($exactMatches),
            'exact_total_amount' => $exactTotalCents / 100,
            'unmatched_count' => count($unmatched),
            'exact_matches' => $exactMatches,
            'unmatched_ids' => array_column($unmatched, 'transaction_id'),
        ];
    }

    public function parseSourceDescription(string $description): ?array
    {
        if (! preg_match('/^Synthetic register import; Student ([^;]*); (.*?); source row (\d+); payment (\d+)$/', $description, $matches)) {
            return null;
        }

        $studentName = trim($matches[2]);
        $nameParts = preg_split('/\s+/', $studentName, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return [
            'student_number' => trim($matches[1]),
            'student_name' => $studentName,
            'source_row' => (int) $matches[3],
            'installment' => (int) $matches[4],
            'given_names' => count($nameParts) > 1 ? implode(' ', array_slice($nameParts, 0, -1)) : '',
            'surname' => count($nameParts) > 1 ? end($nameParts) : '',
        ];
    }

    private function findStudentCandidates(int $schoolId, array $source)
    {
        $number = $source['student_number'];
        if ($number !== '' && $number !== '[number blank]') {
            $byNumber = Student::where('school_id', $schoolId)
                ->where(fn ($query) => $query->where('admission_number', $number)->orWhere('registration_number', $number))
                ->orderBy('id')->get();
            if ($byNumber->isNotEmpty()) {
                return $byNumber;
            }
        }

        if ($source['given_names'] === '' || $source['surname'] === '') {
            return collect();
        }

        $surname = mb_strtolower($source['surname']);
        $normalizedGivenNames = $this->normalizeName($source['given_names']);

        return Student::where('school_id', $schoolId)
            ->whereRaw('LOWER(last_name) = ?', [$surname])
            ->orderBy('id')->get()
            ->filter(fn (Student $student) => $this->normalizeName(trim(implode(' ', array_filter([
                $student->first_name,
                $student->other_names,
            ]))) ) === $normalizedGivenNames)
            ->values();
    }

    private function fifoItemAllocations(Invoice $invoice, float $amount): array
    {
        $items = $invoice->items()->with('feeStructure')->get();
        if ($items->isEmpty()) {
            return [];
        }

        $standardVotes = HandeFeeVotesService::getStandardVotes();
        $items = $items->sortBy(fn ($item) => (int) ($item->feeStructure?->allocation_priority
            ?? $standardVotes[$item->effective_vote_code]['priority'] ?? 10));
        $remaining = $this->cents($amount);
        $allocations = [];

        foreach ($items as $item) {
            $balance = $this->cents($item->balance);
            $take = min($remaining, $balance);
            if ($take > 0) {
                $allocations[$item->id] = $take / 100;
                $remaining -= $take;
            }
            if ($remaining === 0) {
                break;
            }
        }

        if ($remaining > 0) {
            throw ValidationException::withMessages(['allocations' => 'The invoice vote balances do not cover this payment. Review the invoice allocation before posting.']);
        }

        return $allocations;
    }

    public function normalizeName(string $value): string
    {
        return mb_strtolower(preg_replace('/[^\pL\pN]+/u', '', trim($value)) ?? '');
    }

    private function cents(mixed $amount): int
    {
        return (int) round((float) $amount * 100);
    }
}
