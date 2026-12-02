@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-7xl space-y-5">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <p class="text-xs text-slate-400"><a class="text-indigo-300 hover:text-indigo-200" href="{{ route('admin.bank-reconciliations.index') }}">Bank Reconciliations</a> / Student Payment Allocation</p>
            <h1 class="mt-1 text-xl font-semibold text-slate-50">{{ $deferredMode ? 'Deferred Student Payment Allocations' : 'Review Student Payment Allocations' }}</h1>
            <p class="mt-1 max-w-3xl text-sm text-slate-400">Review imported student-register credits, verify the student and 2026 invoice (Term 1, Term 2, or Term 3), then post up to five payments at a time. Posting creates the ERP receipt, allocation, journal and cashbook match.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @if($deferredMode)
                <a href="{{ route('admin.bank-reconciliations.student-payment-allocation', ['account_id' => $account?->id]) }}" class="rounded-lg border border-indigo-700 px-3 py-2 text-sm text-indigo-200 hover:bg-indigo-950">Active queue ({{ $activeCount }})</a>
            @else
                <a href="{{ route('admin.bank-reconciliations.student-payment-allocation.deferred', ['account_id' => $account?->id]) }}" class="rounded-lg border border-amber-700 px-3 py-2 text-sm text-amber-200 hover:bg-amber-950">Deferred for later ({{ $deferredCount }})</a>
            @endif
            <a href="{{ route('admin.bank-reconciliations.index') }}" class="rounded-lg border border-slate-700 px-3 py-2 text-sm text-slate-200 hover:bg-slate-800">Back to bank reconciliations</a>
        </div>
    </div>

    @if(session('allocation_posted'))
        <div class="rounded-lg border border-emerald-700 bg-emerald-950/50 p-4 text-sm text-emerald-100">
            <p class="font-semibold">{{ count(session('allocation_posted')) }} payment(s) posted.</p>
            <div class="mt-2 flex flex-wrap gap-3">
                @foreach(session('allocation_posted') as $posted)
                    <a class="underline" target="_blank" href="{{ $posted['receipt_url'] }}">Payment #{{ $posted['payment_id'] }} · ${{ number_format($posted['amount'], 2) }}@if(($posted['advance_balance'] ?? 0) > 0) (+ ${{ number_format($posted['advance_balance'], 2) }} advance credit)@endif · Print receipt</a>
                @endforeach
            </div>
        </div>
    @endif
    @if(session('allocation_errors'))
        <div class="rounded-lg border border-amber-700 bg-amber-950/40 p-4 text-sm text-amber-100">
            <p class="font-semibold">Some selected lines were held; their transactions were not posted.</p>
            <ul class="mt-2 list-inside list-disc">@foreach(session('allocation_errors') as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif
    @if(session('allocation_deferred_count'))
        <div class="rounded-lg border border-amber-700 bg-amber-950/40 p-4 text-sm text-amber-100">Moved {{ session('allocation_deferred_count') }} pending payment line(s) for this student to Deferred for later. No payment or accounting data was changed.</div>
    @endif
    @if(session('allocation_restored_count'))
        <div class="rounded-lg border border-indigo-700 bg-indigo-950/40 p-4 text-sm text-indigo-100">Returned {{ session('allocation_restored_count') }} payment line(s) for this student to the active queue.</div>
    @endif
    @if(!$deferralAvailable)
        <div class="rounded-lg border border-amber-700 bg-amber-950/40 p-4 text-sm text-amber-100">The separate deferred queue is not enabled yet. The additive database migration must be applied before you can move payments between queues. The active payment queue remains available.</div>
    @endif

    <form method="GET" class="flex flex-wrap items-end gap-3 rounded-xl border border-slate-800 bg-slate-900/60 p-4">
        <label class="min-w-64 flex-1 text-xs text-slate-300">Bank account
            <select name="account_id" class="mt-1 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white">
                @foreach($accounts as $option)<option value="{{ $option->id }}" @selected($account?->id === $option->id)>{{ $option->code }} · {{ $option->name }}</option>@endforeach
            </select>
        </label>
        <button class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-500">{{ $deferredMode ? 'Show deferred lines' : 'Show imported lines' }}</button>
    </form>

    <div class="rounded-xl border {{ $period?->isOpen() ? 'border-emerald-800 bg-emerald-950/30' : 'border-amber-700 bg-amber-950/30' }} p-4 text-sm">
        @if($period?->isOpen())
            <p class="font-semibold text-emerald-200">January 2026 posting period is open: {{ $period->name }} ({{ $period->start_date->format('d M Y') }} – {{ $period->end_date->format('d M Y') }}).</p>
            <p class="mt-1 text-emerald-100/80">Payment date is taken from each imported line. The review screen will block posting unless that date falls in an explicitly open accounting period.</p>
        @else
            <p class="font-semibold text-amber-200">Posting is disabled: no explicitly open accounting period covers 30 January 2026.</p>
            <p class="mt-1 text-amber-100/80">Have Finance configure or formally reopen the correct historical period, then refresh this page. This screen will not bypass period controls.</p>
        @endif
    </div>

    @if(!$account)
        <div class="rounded-xl border border-slate-800 bg-slate-900 p-8 text-center text-sm text-slate-400">No active bank account is available for this school.</div>
    @elseif(!$transactions || $transactions->isEmpty())
        <div class="rounded-xl border border-slate-800 bg-slate-900 p-8 text-center text-sm text-slate-300">{{ $deferredMode ? 'There are no deferred payment lines for '.$account->name.'.' : 'No active unmatched imported student-register credits remain for '.$account->name.'.' }}</div>
    @else
        @if(!$deferredMode)
            <section id="smart-ai-allocator"
                class="rounded-xl border border-indigo-800/70 bg-slate-900/90 p-4 space-y-4"
                data-account-id="{{ $account->id }}"
                data-scan-url="{{ route('admin.bank-reconciliations.student-payment-allocation.scan-exact') }}"
                data-ai-url="{{ route('admin.bank-reconciliations.student-payment-allocation.ai-match-chunk') }}"
                data-post-url="{{ route('admin.bank-reconciliations.student-payment-allocation.post-smart-chunk') }}"
                data-csrf="{{ csrf_token() }}"
                data-period-open="{{ $period?->isOpen() ? '1' : '0' }}">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 class="text-base font-semibold text-indigo-200">Smart Auto-Allocation &amp; Mistral AI Matcher</h2>
                        <p class="mt-1 text-xs text-slate-300">
                            <strong>Stage 1:</strong> Instantly auto-match all 100% exact students, allocate to the invoice matching each payment date (Jan–Apr = Term 1, May–Aug = Term 2, Sep–Dec = Term 3), and cascade any excess balance to other outstanding 2026 invoices.<br>
                            <strong>Stage 2:</strong> Run <strong>Mistral AI</strong> on the remaining unmatched names (typos, omitted middle names, spelling variants) for one-click review &amp; bulk posting.
                        </p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <button type="button" id="btn-scan-exact" class="rounded-lg bg-indigo-600 px-4 py-2 text-xs font-semibold text-white hover:bg-indigo-500">
                            1. Scan All Pending Lines ({{ $transactions->total() }})
                        </button>
                    </div>
                </div>

                <div id="smart-scan-summary" class="hidden space-y-3">
                    <div class="grid gap-3 md:grid-cols-3">
                        <div class="rounded-lg border border-emerald-800/70 bg-emerald-950/30 p-3">
                            <p class="text-xs text-emerald-300">Exact Matches Ready</p>
                            <p class="mt-1 text-lg font-semibold text-white"><span id="stat-exact-count">0</span> lines · $<span id="stat-exact-amount">0.00</span></p>
                            <p class="mt-0.5 text-[11px] text-emerald-200/80">Unique student + date-range invoice + auto overflow</p>
                        </div>
                        <div class="rounded-lg border border-violet-800/70 bg-violet-950/30 p-3">
                            <p class="text-xs text-violet-300">Unmatched (For Mistral AI)</p>
                            <p class="mt-1 text-lg font-semibold text-white"><span id="stat-unmatched-count">0</span> lines</p>
                            <p class="mt-0.5 text-[11px] text-violet-200/80" id="stat-mistral-status">Ready for AI fuzzy matching</p>
                        </div>
                        <div class="flex flex-col justify-center gap-2 rounded-lg border border-slate-800 bg-slate-950/60 p-3">
                            <button type="button" id="btn-post-exact" class="hidden rounded-lg bg-emerald-600 px-3 py-2 text-xs font-semibold text-white hover:bg-emerald-500 disabled:opacity-50" @disabled(!$period?->isOpen())>
                                Post All Exact Matches
                            </button>
                            <button type="button" id="btn-run-mistral" class="hidden rounded-lg bg-violet-600 px-3 py-2 text-xs font-semibold text-white hover:bg-violet-500 disabled:opacity-50">
                                2. Run Mistral AI on Unmatched Lines
                            </button>
                        </div>
                    </div>

                    <div id="smart-progress-wrap" class="hidden rounded-lg border border-slate-700 bg-slate-950 p-3 space-y-2">
                        <div class="flex items-center justify-between text-xs text-slate-200">
                            <span id="smart-progress-label">Processing…</span>
                            <span id="smart-progress-pct">0%</span>
                        </div>
                        <div class="h-2 w-full overflow-hidden rounded-full bg-slate-800">
                            <div id="smart-progress-bar" class="h-full bg-emerald-500 transition-all duration-200" style="width: 0%"></div>
                        </div>
                        <p id="smart-progress-detail" class="text-[11px] text-slate-400"></p>
                    </div>

                    <div id="smart-errors-wrap" class="hidden rounded-lg border border-amber-700 bg-amber-950/40 p-3 text-xs text-amber-100">
                        <p class="font-semibold">Some lines were skipped safely:</p>
                        <ul id="smart-errors-list" class="mt-1 max-h-36 list-inside list-disc overflow-y-auto space-y-0.5"></ul>
                    </div>

                    <details id="exact-preview-details" class="hidden rounded-lg border border-slate-800 bg-slate-950/60 p-3">
                        <summary class="cursor-pointer text-xs font-medium text-emerald-300">Preview Exact Matches &amp; Planned Invoice Allocations</summary>
                        <div class="mt-3 max-h-72 overflow-auto">
                            <table class="w-full text-left text-xs text-slate-200">
                                <thead class="border-b border-slate-800 text-[11px] uppercase text-slate-400">
                                    <tr>
                                        <th class="py-1.5 pr-3">Date &amp; Amount</th>
                                        <th class="py-1.5 pr-3">Bank Name</th>
                                        <th class="py-1.5 pr-3">Matched Student</th>
                                        <th class="py-1.5">Auto-Allocation Plan</th>
                                    </tr>
                                </thead>
                                <tbody id="exact-preview-body" class="divide-y divide-slate-800/70"></tbody>
                            </table>
                        </div>
                    </details>

                    <div id="ai-suggestions-wrap" class="hidden rounded-lg border border-violet-800/70 bg-slate-950/80 p-3 space-y-3">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <h3 class="text-sm font-semibold text-violet-200">Mistral AI Suggested Matches</h3>
                                <p class="text-[11px] text-slate-400">Matches with confidence ≥ 85% are pre-checked. Review and approve to post in chunks.</p>
                            </div>
                            <div class="flex flex-wrap items-center gap-2">
                                <button type="button" id="btn-ai-select-high" class="rounded border border-violet-700 px-2.5 py-1.5 text-xs text-violet-200 hover:bg-violet-950">Select ≥ 85%</button>
                                <button type="button" id="btn-ai-clear" class="rounded border border-slate-700 px-2.5 py-1.5 text-xs text-slate-300 hover:bg-slate-800">Uncheck all</button>
                                <button type="button" id="btn-post-ai" class="rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-emerald-500 disabled:opacity-50" @disabled(!$period?->isOpen())>
                                    Approve &amp; Post Selected AI Matches
                                </button>
                            </div>
                        </div>
                        <div class="max-h-96 overflow-auto">
                            <table class="w-full text-left text-xs text-slate-200">
                                <thead class="border-b border-slate-800 text-[11px] uppercase text-slate-400">
                                    <tr>
                                        <th class="py-1.5 pr-2">Use</th>
                                        <th class="py-1.5 pr-3">Date &amp; Amount</th>
                                        <th class="py-1.5 pr-3">Bank Name</th>
                                        <th class="py-1.5 pr-3">Mistral AI Match</th>
                                        <th class="py-1.5 pr-3">Conf.</th>
                                        <th class="py-1.5 pr-3">Reason</th>
                                        <th class="py-1.5">Allocation Plan</th>
                                    </tr>
                                </thead>
                                <tbody id="ai-suggestions-body" class="divide-y divide-slate-800/70"></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </section>
        @endif

        <form method="POST" action="{{ route('admin.bank-reconciliations.student-payment-allocation.post') }}" id="allocation-form" class="space-y-3">
            @csrf
            <input type="hidden" name="account_id" value="{{ $account->id }}">
            <input type="hidden" name="return_page" value="{{ $transactions->currentPage() }}">
            <input type="hidden" name="return_queue" value="{{ $deferredMode ? 'deferred' : 'active' }}">
            <input type="hidden" id="defer-transaction-id" name="defer_transaction_id" value="">
            <input type="hidden" id="defer-student-id" name="defer_student_id" value="">
            <div class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-slate-800 bg-slate-900 p-3 text-sm">
                <div class="text-slate-300">{{ $transactions->total() }} {{ $deferredMode ? 'deferred' : 'active pending' }} imported lines · Page {{ $transactions->currentPage() }} of {{ $transactions->lastPage() }} · Posting limit: 5 lines per batch</div>
                <div class="text-xs text-slate-400">Original imported bank lines are retained and matched to the payment cashbook entry.</div>
            </div>

            @foreach($transactions as $transaction)
                @php($review = $transaction->allocation_review)
                @php($source = $review['source'])
                @php($student = $review['student'])
                @php($invoice = $review['invoice'])
                <article class="rounded-xl border {{ $review['ready'] ? 'border-slate-700' : 'border-amber-800/70' }} bg-slate-900/80 p-4" data-line="{{ $transaction->id }}">
                    <div class="grid gap-4 xl:grid-cols-[minmax(0,1.2fr)_minmax(0,1.3fr)]">
                        <div class="space-y-2">
                            <div class="flex flex-wrap items-center gap-2">
                                <input type="checkbox" class="line-select rounded border-slate-600 bg-slate-950 text-indigo-500" name="selected_ids[]" value="{{ $transaction->id }}" aria-label="Select bank line {{ $transaction->id }}">
                                <span class="text-lg font-semibold text-white">${{ number_format((float) $transaction->amount, 2) }}</span>
                                <span class="rounded-full bg-slate-800 px-2 py-1 text-xs text-slate-300">{{ $transaction->transaction_date->format('d M Y') }}</span>
                                <span class="text-xs text-slate-500">Imported line #{{ $transaction->id }}</span>
                            </div>
                            <p class="text-sm text-slate-200">{{ $source['student_name'] ?? $transaction->description }}</p>
                            <p class="text-xs text-slate-400">Source student number: {{ $source['student_number'] ?? 'not parsed' }} · Source row: {{ $source['source_row'] ?? '—' }} · Payment part: {{ $source['installment'] ?? '—' }}</p>
                            <p class="text-xs text-slate-400">Bank reference: <span class="font-medium text-slate-200">{{ $transaction->reference_number ?: 'Blank' }}</span>
                                @if($review['reference_needs_review'])
                                    <span class="ml-1 rounded bg-amber-900/60 px-2 py-1 text-amber-200">{{ $transaction->reference_number ? 'Repeated reference (' . $review['reference_count'] . ' lines)' : 'No source reference' }}</span>
                                @endif
                            </p>
                            @if($review['match_basis'])<p class="text-xs text-indigo-300">Suggested match: {{ $review['match_basis'] }}. Check it before posting.</p>@endif
                            @if($review['reason'])<p class="review-reason text-xs text-amber-300">Review needed: {{ $review['reason'] }}</p>@endif
                            <p class="manual-match-note hidden text-xs text-amber-200">Manual student selected. Confirm the identity and invoice before posting.</p>
                        </div>

                        <div class="grid gap-3 md:grid-cols-2">
                            <div>
                                <label class="text-xs text-slate-300">Student (suggested value is not accepted until you select this line)</label>
                                <select class="student-select mt-1 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white" name="items[{{ $transaction->id }}][student_id]">
                                    <option value="">Choose student…</option>
                                    @foreach($review['candidates'] as $candidate)
                                        <option value="{{ $candidate->id }}" @selected($student?->id === $candidate->id)>{{ trim($candidate->first_name . ' ' . $candidate->other_names . ' ' . $candidate->last_name) }} · #{{ $candidate->admission_number ?: $candidate->registration_number ?: $candidate->id }}</option>
                                    @endforeach
                                </select>
                                <div class="mt-2 flex gap-2">
                                    <input type="search" class="student-search min-w-0 flex-1 rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white" placeholder="Search name or student number">
                                    <button type="button" class="student-search-button rounded-lg border border-slate-700 px-3 text-xs text-slate-200 hover:bg-slate-800" data-url="{{ route('admin.bank-reconciliations.student-payment-allocation.students') }}">Search</button>
                                </div>
                                <div class="mt-2 flex flex-wrap items-center justify-between gap-2">
                                    <button type="button"
                                        class="edit-student-name-btn inline-flex items-center gap-1 rounded-lg border border-sky-700/80 bg-sky-950/40 px-2.5 py-1.5 text-xs font-medium text-sky-200 hover:bg-sky-900/50 disabled:cursor-not-allowed disabled:opacity-40"
                                        data-bank-name="{{ $source['student_name'] ?? '' }}"
                                        @disabled(!$student)>
                                        ✎ Edit selected student name
                                    </button>
                                    <span class="student-name-saved-badge hidden text-xs font-medium text-emerald-300">Name updated in Student Management</span>
                                </div>
                                <p class="student-search-results mt-1 text-xs text-slate-400" aria-live="polite"></p>
                            </div>
                            <div>
                                <label class="text-xs text-slate-300">Selected Term 1 2026 invoice</label>
                                <select class="invoice-select mt-1 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white" name="items[{{ $transaction->id }}][invoice_id]" data-selected="{{ !empty($review['advance_only']) ? 'advance' : $invoice?->id }}">
                                    <option value="">Choose invoice…</option>
                                    @if(!empty($review['advance_only']))
                                        <option value="advance" selected>Advance payment (Prepaid Fees · no invoice)</option>
                                    @elseif($invoice)
                                        <option value="{{ $invoice->id }}" selected>{{ $invoice->number }} · balance ${{ number_format((float) $invoice->balance, 2) }}</option>
                                    @endif
                                </select>
                                <a href="#" class="invoice-picker-link mt-2 inline-flex rounded-lg border border-indigo-700 px-3 py-2 text-xs font-medium text-indigo-200 hover:bg-indigo-950" data-url="{{ route('admin.bank-reconciliations.student-payment-allocation.invoice-picker', ['transaction' => $transaction->id]) }}" data-account="{{ $account->id }}" data-page="{{ $transactions->currentPage() }}" data-queue="{{ $deferredMode ? 'deferred' : 'active' }}">Find this student’s invoice manually</a>
                                <p class="invoice-status mt-1 text-xs text-slate-400" aria-live="polite">Choose the student, then open the invoice finder to review and select their invoice.</p>
                                @if(!empty($review['advance_only']))
                                    <p class="mt-2 rounded-lg border border-indigo-700/70 bg-indigo-950/40 px-2.5 py-2 text-xs text-indigo-200">
                                        Advance payment: Full ${{ number_format((float) $transaction->amount, 2) }} will be recorded as student advance credit (Prepaid Fees) with no invoice linked.
                                    </p>
                                @elseif($invoice && ($review['overpayment_amount'] ?? 0) > 0)
                                    <p class="mt-2 rounded-lg border border-amber-700/70 bg-amber-950/40 px-2.5 py-2 text-xs text-amber-200">
                                        Overpayment split: ${{ number_format((float) ($review['applied_amount'] ?? 0), 2) }} clears {{ $invoice->number }} + ${{ number_format((float) $review['overpayment_amount'], 2) }} will be recorded as student advance credit (Prepaid Fees).
                                    </p>
                                @endif
                                @if($review['reference_needs_review'])
                                    <label class="mt-3 flex items-start gap-2 text-xs text-amber-200">
                                        <input type="checkbox" name="items[{{ $transaction->id }}][confirm_reference_review]" value="1" class="mt-0.5 rounded border-amber-700 bg-slate-950">
                                        I reviewed this blank or repeated source reference; keep its original value on the receipt.
                                    </label>
                                @endif
                                <button type="button" class="post-single-line mt-3 w-full rounded-lg bg-emerald-700 px-3 py-2 text-sm font-semibold text-white hover:bg-emerald-600 disabled:cursor-not-allowed disabled:opacity-50" @disabled(!$period?->isOpen())>
                                    Post this payment now
                                </button>
                                @if($deferredMode)
                                    @if($student)
                                        <button type="submit" name="student_id" value="{{ $student->id }}" formaction="{{ route('admin.bank-reconciliations.student-payment-allocation.restore') }}" formmethod="POST" data-queue-action="restore" class="mt-2 w-full rounded-lg border border-indigo-700 px-3 py-2 text-sm font-medium text-indigo-200 hover:bg-indigo-950">Return all this student’s deferred lines to active queue</button>
                                    @endif
                                @elseif($deferralAvailable)
                                    <button type="button" class="defer-student mt-2 w-full rounded-lg border border-amber-700 px-3 py-2 text-xs font-medium text-amber-200 hover:bg-amber-950">Move this student’s remaining payments to Deferred</button>
                                @endif
                            </div>
                        </div>
                    </div>
                </article>
            @endforeach

            <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-indigo-900 bg-indigo-950/30 p-4">
                <p class="text-sm text-slate-300">Each selected line is posted in its own database transaction. A failed line rolls back by itself and remains available for review.</p>
                <button type="submit" id="post-selected" @disabled(!$period?->isOpen()) class="rounded-lg bg-indigo-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-indigo-500 disabled:cursor-not-allowed disabled:opacity-50">Post selected payments</button>
            </div>
            <div class="flex justify-center">{{ $transactions->links() }}</div>
        </form>
    @endif
</div>

<script>
(() => {
    const form = document.getElementById('allocation-form');
    if (!form) return;

    form.querySelectorAll('.student-select').forEach(select => {
        const card = select.closest('[data-line]');
        const invoiceSelect = card.querySelector('.invoice-select');
        select.addEventListener('change', () => {
            invoiceSelect.dataset.selected = '';
            invoiceSelect.innerHTML = '<option value="">Choose invoice…</option>';
            card.querySelector('.invoice-status').textContent = 'Student changed. Open the invoice finder to choose an invoice for the new student.';
            card.querySelector('.review-reason')?.classList.add('hidden');
            card.querySelector('.manual-match-note')?.classList.toggle('hidden', !select.value);
        });
    });

    form.querySelectorAll('.defer-student').forEach(button => button.addEventListener('click', () => {
        const card = button.closest('[data-line]');
        const studentId = card.querySelector('.student-select').value;
        if (!studentId) { alert('Select and verify the student first.'); card.querySelector('.student-select').focus(); return; }
        if (!confirm('Move this student’s remaining matching payment lines to Deferred for later? Original bank lines and posted receipts will remain unchanged.')) return;
        form.querySelector('#defer-transaction-id').value = card.dataset.line;
        form.querySelector('#defer-student-id').value = studentId;
        button.dataset.queueAction = 'defer';
        button.setAttribute('type', 'submit');
        button.setAttribute('formaction', '{{ route('admin.bank-reconciliations.student-payment-allocation.defer') }}');
        button.setAttribute('formmethod', 'POST');
        form.requestSubmit(button);
    }));

    form.querySelectorAll('.invoice-picker-link').forEach(link => link.addEventListener('click', event => {
        event.preventDefault();
        const card = link.closest('[data-line]');
        const studentId = card.querySelector('.student-select').value;
        if (!studentId) { alert('Select and verify the student first.'); card.querySelector('.student-select').focus(); return; }
        const url = new URL(link.dataset.url, window.location.origin);
        url.searchParams.set('account_id', link.dataset.account);
        url.searchParams.set('page', link.dataset.page);
        url.searchParams.set('student_id', studentId);
        url.searchParams.set('queue', link.dataset.queue);
        window.location.assign(url.toString());
    }));

    form.querySelectorAll('.student-search-button').forEach(button => button.addEventListener('click', async () => {
        const card = button.closest('[data-line]');
        const search = card.querySelector('.student-search').value.trim();
        const resultText = card.querySelector('.student-search-results');
        if (search.length < 2) { resultText.textContent = 'Enter at least two characters.'; return; }
        resultText.textContent = 'Searching…';
        const url = new URL(button.dataset.url, window.location.origin); url.searchParams.set('q', search);
        const response = await fetch(url, {headers: {'Accept': 'application/json'}});
        if (!response.ok) { resultText.textContent = 'Student search failed. Refresh and try again.'; return; }
        const students = await response.json();
        const select = card.querySelector('.student-select');
        students.forEach(student => {
            if ([...select.options].some(option => option.value === String(student.id))) return;
            const option = document.createElement('option'); option.value = student.id;
            option.textContent = `${student.label} · #${student.admission_number || student.registration_number || student.id}`;
            select.append(option);
        });
        resultText.textContent = students.length ? `${students.length} student(s) found. Select the correct student above.` : 'No students found.';
    }));

    form.querySelectorAll('.line-select').forEach(box => box.addEventListener('change', () => {
        const selected = form.querySelectorAll('.line-select:checked').length;
        if (selected > 5) { box.checked = false; alert('Post no more than five payment lines in one batch.'); }
    }));

    form.querySelectorAll('.post-single-line').forEach(button => button.addEventListener('click', () => {
        const card = button.closest('[data-line]');
        const student = card.querySelector('.student-select');
        const invoice = card.querySelector('.invoice-select');
        if (!student.value) { alert('Select and verify the student first.'); student.focus(); return; }
        if (!invoice.value) { alert('Select this student’s Term 1 2026 invoice first.'); invoice.focus(); return; }
        const referenceReview = card.querySelector('input[name$="[confirm_reference_review]"]');
        if (referenceReview && !referenceReview.checked) { alert('Review and confirm the blank or repeated bank reference first.'); referenceReview.focus(); return; }
        form.querySelectorAll('.line-select').forEach(box => { box.checked = box.closest('[data-line]') === card; });
        form.requestSubmit();
    }));

    form.addEventListener('submit', event => {
        if (event.submitter?.dataset.queueAction) return;
        const selected = [...form.querySelectorAll('.line-select:checked')];
        if (selected.length < 1 || selected.length > 5) { event.preventDefault(); alert('Select between one and five payment lines.'); return; }
        const incomplete = selected.some(box => {
            const card = box.closest('[data-line]');
            return !card.querySelector('.student-select').value || !card.querySelector('.invoice-select').value;
        });
        if (incomplete) { event.preventDefault(); alert('Choose a student and Term 1 2026 invoice for every selected line.'); return; }
        if (!confirm(`Post ${selected.length} payment(s) through the ERP, create printable receipts and match each imported bank line?`)) event.preventDefault();
    });
})();

(() => {
    const root = document.getElementById('smart-ai-allocator');
    if (!root) return;

    const accountId = Number(root.dataset.accountId);
    const scanUrl = root.dataset.scanUrl;
    const aiUrl = root.dataset.aiUrl;
    const postUrl = root.dataset.postUrl;
    const csrf = root.dataset.csrf;
    const periodOpen = root.dataset.periodOpen === '1';

    const btnScan = document.getElementById('btn-scan-exact');
    const summaryWrap = document.getElementById('smart-scan-summary');
    const statExactCount = document.getElementById('stat-exact-count');
    const statExactAmount = document.getElementById('stat-exact-amount');
    const statUnmatchedCount = document.getElementById('stat-unmatched-count');
    const statMistralStatus = document.getElementById('stat-mistral-status');
    const btnPostExact = document.getElementById('btn-post-exact');
    const btnRunMistral = document.getElementById('btn-run-mistral');
    const progressWrap = document.getElementById('smart-progress-wrap');
    const progressLabel = document.getElementById('smart-progress-label');
    const progressPct = document.getElementById('smart-progress-pct');
    const progressBar = document.getElementById('smart-progress-bar');
    const progressDetail = document.getElementById('smart-progress-detail');
    const errorsWrap = document.getElementById('smart-errors-wrap');
    const errorsList = document.getElementById('smart-errors-list');
    const exactDetails = document.getElementById('exact-preview-details');
    const exactBody = document.getElementById('exact-preview-body');
    const aiWrap = document.getElementById('ai-suggestions-wrap');
    const aiBody = document.getElementById('ai-suggestions-body');
    const btnAiSelectHigh = document.getElementById('btn-ai-select-high');
    const btnAiClear = document.getElementById('btn-ai-clear');
    const btnPostAi = document.getElementById('btn-post-ai');

    let scanData = null;
    let aiSuggestions = [];

    const esc = (str) => String(str ?? '').replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]));
    const fmtMoney = (n) => Number(n || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    const setProgress = (label, done, total, detail = '') => {
        progressWrap.classList.remove('hidden');
        const pct = total > 0 ? Math.min(100, Math.round((done / total) * 100)) : 0;
        progressLabel.textContent = label;
        progressPct.textContent = `${pct}%`;
        progressBar.style.width = `${pct}%`;
        progressDetail.textContent = detail;
    };

    const showErrors = (errs) => {
        if (!errs.length) { errorsWrap.classList.add('hidden'); return; }
        errorsWrap.classList.remove('hidden');
        errorsList.innerHTML = errs.map(e => `<li>${esc(e)}</li>`).join('');
    };

    const setBusy = (busy) => {
        btnScan.disabled = busy;
        btnPostExact.disabled = busy || !periodOpen;
        btnRunMistral.disabled = busy;
        btnPostAi.disabled = busy || !periodOpen;
    };

    btnScan.addEventListener('click', async () => {
        setBusy(true);
        btnScan.textContent = 'Scanning all pending lines…';
        showErrors([]);
        try {
            const resp = await fetch(`${scanUrl}?account_id=${encodeURIComponent(accountId)}`, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            });
            if (!resp.ok) throw new Error(`Scan failed (HTTP ${resp.status})`);
            scanData = await resp.json();

            summaryWrap.classList.remove('hidden');
            statExactCount.textContent = scanData.exact_count;
            statExactAmount.textContent = fmtMoney(scanData.exact_total_amount);
            statUnmatchedCount.textContent = scanData.unmatched_count;

            if (scanData.exact_count > 0) {
                btnPostExact.classList.remove('hidden');
                btnPostExact.textContent = `Post All ${scanData.exact_count} Exact Matches ($${fmtMoney(scanData.exact_total_amount)})`;
                exactDetails.classList.remove('hidden');
                exactBody.innerHTML = scanData.exact_matches.slice(0, 200).map(m => `
                    <tr>
                        <td class="py-1.5 pr-3 whitespace-nowrap">${esc(m.date)} · <strong>$${fmtMoney(m.amount)}</strong></td>
                        <td class="py-1.5 pr-3">${esc(m.bank_name)}</td>
                        <td class="py-1.5 pr-3 text-emerald-200">${esc(m.student_name)} <span class="text-slate-400">(${esc(m.student_number)})</span></td>
                        <td class="py-1.5 text-slate-300">${esc(m.allocation_plan)}</td>
                    </tr>
                `).join('') + (scanData.exact_matches.length > 200
                    ? `<tr><td colspan="4" class="py-2 text-center text-slate-400">Showing first 200 of ${scanData.exact_matches.length} exact matches. All ${scanData.exact_matches.length} will be posted.</td></tr>`
                    : '');
            } else {
                btnPostExact.classList.add('hidden');
                exactDetails.classList.add('hidden');
            }

            if (scanData.unmatched_count > 0) {
                btnRunMistral.classList.remove('hidden');
                if (scanData.mistral_configured) {
                    statMistralStatus.textContent = 'Mistral AI ready for fuzzy student matching';
                    btnRunMistral.textContent = `2. Run Mistral AI on ${scanData.unmatched_count} Unmatched Line(s)`;
                } else {
                    statMistralStatus.textContent = 'Set MISTRAL_API_KEY in Environment Variables to enable AI';
                    btnRunMistral.textContent = '2. Run Mistral AI (API Key Missing)';
                }
            } else {
                btnRunMistral.classList.add('hidden');
                statMistralStatus.textContent = 'All pending lines matched exactly!';
            }
        } catch (err) {
            showErrors([err.message || 'Scan failed.']);
        } finally {
            btnScan.textContent = 'Re-scan All Pending Lines';
            setBusy(false);
        }
    });

    const postItemsChunked = async (items, sourceTag, labelPrefix) => {
        const chunkSize = 15;
        let done = 0;
        let totalPosted = 0;
        let totalAmount = 0;
        const allErrors = [];
        setBusy(true);
        showErrors([]);

        for (let i = 0; i < items.length; i += chunkSize) {
            const slice = items.slice(i, i + chunkSize);
            setProgress(`${labelPrefix}: posting ${Math.min(i + slice.length, items.length)} of ${items.length}…`, done, items.length, `Posted ${totalPosted} · $${fmtMoney(totalAmount)}`);
            try {
                const resp = await fetch(postUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrf,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify({ account_id: accountId, source_tag: sourceTag, items: slice }),
                });
                const data = await resp.json();
                if (!resp.ok) {
                    allErrors.push(data.message || `Chunk failed (HTTP ${resp.status})`);
                } else {
                    totalPosted += Number(data.posted_count || 0);
                    totalAmount += Number(data.posted_amount || 0);
                    if (Array.isArray(data.errors) && data.errors.length) {
                        allErrors.push(...data.errors);
                    }
                }
            } catch (err) {
                allErrors.push(err.message || 'Network error on chunk.');
            }
            done += slice.length;
            setProgress(`${labelPrefix}: processed ${done} of ${items.length}`, done, items.length, `Posted ${totalPosted} payment(s) · $${fmtMoney(totalAmount)} · ${allErrors.length} skipped`);
        }

        showErrors(allErrors);
        setBusy(false);

        if (totalPosted > 0) {
            setTimeout(() => window.location.reload(), allErrors.length ? 3000 : 1200);
        }
    };

    btnPostExact.addEventListener('click', async () => {
        if (!scanData || !scanData.exact_matches.length) return;
        if (!confirm(`Auto-post ${scanData.exact_count} exact-matched payment(s) totaling $${fmtMoney(scanData.exact_total_amount)}?\n\nEach line will allocate to the payment-date term invoice first, cascade any excess to older open 2026 invoices, and record full receipts, GL journals, and bank reconciliation matches.`)) {
            return;
        }
        const items = scanData.exact_matches.map(m => ({ transaction_id: m.transaction_id, student_id: m.student_id }));
        await postItemsChunked(items, 'exact_auto', 'Exact Auto-Allocation');
    });

    btnRunMistral.addEventListener('click', async () => {
        if (!scanData || !scanData.unmatched_ids.length) return;
        const ids = scanData.unmatched_ids;
        const chunkSize = 15;
        aiSuggestions = [];
        const allErrors = [];
        setBusy(true);
        showErrors([]);
        aiWrap.classList.remove('hidden');
        aiBody.innerHTML = '';

        let done = 0;
        for (let i = 0; i < ids.length; i += chunkSize) {
            const slice = ids.slice(i, i + chunkSize);
            setProgress(`Mistral AI matching ${Math.min(i + slice.length, ids.length)} of ${ids.length} unmatched line(s)…`, done, ids.length, `Matched so far: ${aiSuggestions.filter(s => s.student_id).length}`);
            try {
                const resp = await fetch(aiUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrf,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify({ account_id: accountId, transaction_ids: slice }),
                });
                const data = await resp.json();
                if (!resp.ok || !data.ok) {
                    allErrors.push(data.error || data.message || `Mistral AI failed (HTTP ${resp.status})`);
                    break;
                }
                if (data.notice && !allErrors.includes(data.notice)) {
                    allErrors.push(data.notice);
                }
                if (Array.isArray(data.suggestions)) {
                    aiSuggestions.push(...data.suggestions);
                }
            } catch (err) {
                allErrors.push(err.message || 'Network error calling Mistral AI.');
                break;
            }
            done += slice.length;
            setProgress(`Mistral AI analyzed ${done} of ${ids.length} line(s)`, done, ids.length, `Found ${aiSuggestions.filter(s => s.student_id).length} candidate match(es)`);
        }

        aiBody.innerHTML = aiSuggestions.map(s => {
            const hasMatch = Boolean(s.student_id);
            const highConf = hasMatch && s.confidence >= 85;
            const badgeClass = !hasMatch ? 'bg-slate-800 text-slate-400' : (s.confidence >= 85 ? 'bg-emerald-900/70 text-emerald-200' : 'bg-amber-900/70 text-amber-200');
            return `
                <tr>
                    <td class="py-1.5 pr-2">
                        ${hasMatch ? `<input type="checkbox" class="ai-row-check rounded border-slate-600 bg-slate-950 text-emerald-500" data-tx="${s.transaction_id}" data-student="${s.student_id}" data-conf="${s.confidence}" ${highConf ? 'checked' : ''}>` : '—'}
                    </td>
                    <td class="py-1.5 pr-3 whitespace-nowrap">${esc(s.date)} · <strong>$${fmtMoney(s.amount)}</strong></td>
                    <td class="py-1.5 pr-3">${esc(s.bank_name)}</td>
                    <td class="py-1.5 pr-3">${hasMatch ? `<span class="text-emerald-200 font-medium">${esc(s.student_name)}</span> <span class="text-slate-400">(${esc(s.student_number)})</span>` : '<span class="text-slate-500">No match</span>'}</td>
                    <td class="py-1.5 pr-3"><span class="rounded px-1.5 py-0.5 text-[11px] font-semibold ${badgeClass}">${s.confidence}%</span></td>
                    <td class="py-1.5 pr-3 text-slate-300">${esc(s.reason)}</td>
                    <td class="py-1.5 text-slate-300">${esc(s.allocation_plan)}</td>
                </tr>
            `;
        }).join('');

        showErrors(allErrors);
        setBusy(false);
    });

    btnAiSelectHigh.addEventListener('click', () => {
        aiBody.querySelectorAll('.ai-row-check').forEach(cb => { cb.checked = Number(cb.dataset.conf) >= 85; });
    });

    btnAiClear.addEventListener('click', () => {
        aiBody.querySelectorAll('.ai-row-check').forEach(cb => { cb.checked = false; });
    });

    btnPostAi.addEventListener('click', async () => {
        const checked = [...aiBody.querySelectorAll('.ai-row-check:checked')];
        if (!checked.length) {
            alert('Check at least one Mistral AI suggested match to post.');
            return;
        }
        if (!confirm(`Approve and post ${checked.length} Mistral AI matched payment(s)?\n\nEach line will allocate to the payment-date term invoice first and cascade any excess balance to other open 2026 invoices.`)) {
            return;
        }
        const items = checked.map(cb => ({ transaction_id: Number(cb.dataset.tx), student_id: Number(cb.dataset.student) }));
        await postItemsChunked(items, 'mistral_ai', 'Mistral AI Posting');
    });
})();

document.addEventListener('DOMContentLoaded', () => {
    const modal = document.getElementById('editStudentNameModal');
    if (!modal) return;

    const detailUrlTemplate = modal.dataset.detailUrl;
    const updateUrlTemplate = modal.dataset.updateUrl;
    const csrf = modal.dataset.csrf;

    const elBankName = document.getElementById('edit-name-bank-display');
    const elFirst = document.getElementById('edit-name-first');
    const elOther = document.getElementById('edit-name-other');
    const elLast = document.getElementById('edit-name-last');
    const elError = document.getElementById('edit-name-error');
    const btnUseBank = document.getElementById('btn-use-bank-name');
    const btnCancel = document.getElementById('btn-edit-name-cancel');
    const btnClose = document.getElementById('btn-edit-name-close');
    const formEdit = document.getElementById('editStudentNameForm');
    const btnSave = document.getElementById('btn-edit-name-save');

    let activeStudentId = null;
    let activeCard = null;
    let activeBankName = '';

    const toTitleCase = (str) => str.toLowerCase().replace(/(^|[\s\-'])(\p{L})/gu, (m, p1, p2) => p1 + p2.toUpperCase());

    const syncEditButtons = () => {
        document.querySelectorAll('[data-line]').forEach(card => {
            const sel = card.querySelector('.student-select');
            const btn = card.querySelector('.edit-student-name-btn');
            if (sel && btn) {
                btn.disabled = !sel.value;
            }
        });
    };

    document.addEventListener('change', (e) => {
        if (e.target.matches('.student-select')) {
            syncEditButtons();
        }
    });

    // Also observe option additions from the student search button
    document.querySelectorAll('.student-select').forEach(sel => {
        new MutationObserver(syncEditButtons).observe(sel, { childList: true });
    });
    syncEditButtons();

    const closeModal = () => {
        modal.classList.add('hidden');
        modal.classList.remove('flex');
        elError.classList.add('hidden');
        elError.textContent = '';
        activeStudentId = null;
        activeCard = null;
    };

    const openModal = async (card, studentId, bankName) => {
        activeStudentId = studentId;
        activeCard = card;
        activeBankName = (bankName || '').trim();
        elBankName.textContent = activeBankName || '—';
        btnUseBank.classList.toggle('hidden', !activeBankName);
        elFirst.value = '';
        elOther.value = '';
        elLast.value = '';
        elError.classList.add('hidden');
        btnSave.disabled = true;
        btnSave.textContent = 'Loading…';
        modal.classList.remove('hidden');
        modal.classList.add('flex');

        try {
            const url = detailUrlTemplate.replace('__STUDENT__', encodeURIComponent(studentId));
            const resp = await fetch(url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
            if (!resp.ok) throw new Error(`Could not load student details (HTTP ${resp.status})`);
            const data = await resp.json();
            elFirst.value = data.first_name || '';
            elOther.value = data.other_names || '';
            elLast.value = data.last_name || '';
            btnSave.disabled = false;
            btnSave.textContent = 'Save to Student Management';
            elFirst.focus();
        } catch (err) {
            elError.textContent = err.message || 'Failed to load student details.';
            elError.classList.remove('hidden');
            btnSave.textContent = 'Save to Student Management';
        }
    };

    document.addEventListener('click', (e) => {
        const btn = e.target.closest('.edit-student-name-btn');
        if (!btn) return;
        const card = btn.closest('[data-line]');
        const sel = card?.querySelector('.student-select');
        if (!sel || !sel.value) return;
        openModal(card, sel.value, btn.dataset.bankName || '');
    });

    btnUseBank.addEventListener('click', () => {
        const parts = activeBankName.split(/\s+/).filter(Boolean);
        if (!parts.length) return;
        if (parts.length === 1) {
            elFirst.value = toTitleCase(parts[0]);
            elOther.value = '';
        } else if (parts.length === 2) {
            elFirst.value = toTitleCase(parts[0]);
            elOther.value = '';
            elLast.value = toTitleCase(parts[1]);
        } else {
            elFirst.value = toTitleCase(parts[0]);
            elOther.value = toTitleCase(parts.slice(1, -1).join(' '));
            elLast.value = toTitleCase(parts[parts.length - 1]);
        }
    });

    btnCancel.addEventListener('click', closeModal);
    btnClose.addEventListener('click', closeModal);
    modal.addEventListener('click', (e) => { if (e.target === modal) closeModal(); });

    formEdit.addEventListener('submit', async (e) => {
        e.preventDefault();
        if (!activeStudentId) return;
        elError.classList.add('hidden');
        btnSave.disabled = true;
        btnSave.textContent = 'Saving…';

        try {
            const url = updateUrlTemplate.replace('__STUDENT__', encodeURIComponent(activeStudentId));
            const resp = await fetch(url, {
                method: 'PATCH',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({
                    first_name: elFirst.value.trim(),
                    other_names: elOther.value.trim(),
                    last_name: elLast.value.trim(),
                }),
            });
            const data = await resp.json();
            if (!resp.ok || !data.ok) {
                const msg = data.message || (data.errors ? Object.values(data.errors).flat()[0] : 'Failed to update student name.');
                throw new Error(msg);
            }

            // Update every dropdown option on the page matching this student ID
            document.querySelectorAll(`.student-select option[value="${activeStudentId}"]`).forEach(opt => {
                opt.textContent = data.option_label;
            });

            if (activeCard) {
                const badge = activeCard.querySelector('.student-name-saved-badge');
                if (badge) {
                    badge.classList.remove('hidden');
                    setTimeout(() => badge.classList.add('hidden'), 5000);
                }
            }
            closeModal();
        } catch (err) {
            elError.textContent = err.message || 'Could not save student name.';
            elError.classList.remove('hidden');
        } finally {
            btnSave.disabled = false;
            btnSave.textContent = 'Save to Student Management';
        }
    });
});
</script>

<div id="editStudentNameModal"
    class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/80 p-4 backdrop-blur-sm"
    data-detail-url="{{ route('admin.bank-reconciliations.student-payment-allocation.student-detail', ['student' => '__STUDENT__']) }}"
    data-update-url="{{ route('admin.bank-reconciliations.student-payment-allocation.student-update-name', ['student' => '__STUDENT__']) }}"
    data-csrf="{{ csrf_token() }}">
    <div class="w-full max-w-md rounded-xl border border-slate-700 bg-slate-900 p-5 shadow-2xl">
        <div class="flex items-start justify-between gap-3">
            <div>
                <h3 class="text-base font-semibold text-white">Edit Student Name</h3>
                <p class="mt-0.5 text-xs text-slate-400">Updates Student Management, invoices, receipts, and future bank matching.</p>
            </div>
            <button type="button" id="btn-edit-name-close" class="rounded-lg p-1 text-slate-400 hover:bg-slate-800 hover:text-white" aria-label="Close">✕</button>
        </div>

        <div class="mt-4 flex flex-wrap items-center justify-between gap-2 rounded-lg border border-slate-800 bg-slate-950/70 px-3 py-2">
            <div class="text-xs">
                <span class="text-slate-400">Bank statement name:</span>
                <span id="edit-name-bank-display" class="ml-1 font-semibold text-amber-200">—</span>
            </div>
            <button type="button" id="btn-use-bank-name" class="rounded border border-sky-700 bg-sky-950/60 px-2 py-1 text-[11px] font-medium text-sky-200 hover:bg-sky-900/60">Use bank name</button>
        </div>

        <form id="editStudentNameForm" class="mt-4 space-y-3">
            <div>
                <label for="edit-name-first" class="block text-xs font-medium text-slate-300">First Name <span class="text-rose-400">*</span></label>
                <input type="text" id="edit-name-first" required maxlength="255" class="mt-1 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white focus:border-sky-500 focus:outline-none">
            </div>
            <div>
                <label for="edit-name-other" class="block text-xs font-medium text-slate-300">Other / Middle Names</label>
                <input type="text" id="edit-name-other" maxlength="255" class="mt-1 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white focus:border-sky-500 focus:outline-none">
            </div>
            <div>
                <label for="edit-name-last" class="block text-xs font-medium text-slate-300">Last Name (Surname) <span class="text-rose-400">*</span></label>
                <input type="text" id="edit-name-last" required maxlength="255" class="mt-1 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white focus:border-sky-500 focus:outline-none">
            </div>

            <p id="edit-name-error" class="hidden rounded-lg border border-rose-700 bg-rose-950/50 px-3 py-2 text-xs text-rose-200"></p>

            <div class="flex items-center justify-end gap-2 pt-2">
                <button type="button" id="btn-edit-name-cancel" class="rounded-lg border border-slate-700 px-3.5 py-2 text-xs font-medium text-slate-300 hover:bg-slate-800">Cancel</button>
                <button type="submit" id="btn-edit-name-save" class="rounded-lg bg-sky-600 px-4 py-2 text-xs font-semibold text-white hover:bg-sky-500 disabled:opacity-50">Save to Student Management</button>
            </div>
        </form>
    </div>
</div>
@endsection
