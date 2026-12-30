@extends('layouts.app')

@section('content')
    <div class="space-y-6">
        <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-4">
            <div>
                <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Finance / Reconciliation</p>
                <h1 class="text-2xl font-bold text-slate-100 mt-0.5">Finance Health Check</h1>
                <p class="text-xs text-slate-400 mt-1">Spot unallocated advance credits, invoice balance mismatches, missing term invoices, and unmatched bank credits in one place.</p>
            </div>
            <form method="GET" action="{{ route('admin.finance.health-check') }}" class="flex flex-wrap items-center gap-2">
                <select name="academic_year" class="rounded-lg border border-slate-700 bg-slate-900 px-3 py-1.5 text-xs text-slate-100">
                    @foreach($yearOptions as $y)
                        <option value="{{ $y }}" @selected($selectedYear === (string) $y)>{{ $y }}</option>
                    @endforeach
                </select>
                <select name="term" class="rounded-lg border border-slate-700 bg-slate-900 px-3 py-1.5 text-xs text-slate-100">
                    @foreach($termOptions as $t)
                        <option value="{{ $t }}" @selected($selectedTerm === $t)>{{ $t }}</option>
                    @endforeach
                </select>
                <button type="submit" class="rounded-lg bg-indigo-600 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-indigo-500 transition">
                    Refresh Check
                </button>
            </form>
        </div>

        {{-- 4 KPI Summary Cards --}}
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <a href="#section-advance" class="rounded-2xl border border-slate-800 bg-slate-900/80 p-4 hover:border-slate-600 transition">
                <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Unallocated Credits</div>
                <div class="mt-2 flex items-baseline justify-between gap-2">
                    <span class="text-2xl font-bold {{ $advanceStudentCount > 0 ? 'text-amber-300' : 'text-emerald-400' }}">{{ number_format($advanceStudentCount) }}</span>
                    <span class="text-xs text-slate-400">${{ number_format($advanceTotalCredit, 2) }}</span>
                </div>
                <p class="mt-1 text-[11px] text-slate-400">{{ $advanceStudentCount > 0 ? 'Students with credit & open invoices' : 'All advance credits applied' }}</p>
            </a>

            <a href="#section-mismatches" class="rounded-2xl border border-slate-800 bg-slate-900/80 p-4 hover:border-slate-600 transition">
                <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Balance Mismatches</div>
                <div class="mt-2 flex items-baseline justify-between gap-2">
                    <span class="text-2xl font-bold {{ $mismatchCount > 0 ? 'text-rose-400' : 'text-emerald-400' }}">{{ number_format($mismatchCount) }}</span>
                    <span class="text-xs text-slate-400">{{ $mismatchCount > 0 ? 'Needs sync' : 'All clear' }}</span>
                </div>
                <p class="mt-1 text-[11px] text-slate-400">Stored balance vs payment allocations</p>
            </a>

            <a href="#section-missing" class="rounded-2xl border border-slate-800 bg-slate-900/80 p-4 hover:border-slate-600 transition">
                <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Missing {{ $selectedYear }} {{ $selectedTerm }}</div>
                <div class="mt-2 flex items-baseline justify-between gap-2">
                    <span class="text-2xl font-bold {{ $missingInvoiceCount > 0 ? 'text-sky-300' : 'text-emerald-400' }}">{{ number_format($missingInvoiceCount) }}</span>
                    <span class="text-xs text-slate-400">Enrolled</span>
                </div>
                <p class="mt-1 text-[11px] text-slate-400">Active enrolled students without invoice</p>
            </a>

            <a href="#section-bank" class="rounded-2xl border border-slate-800 bg-slate-900/80 p-4 hover:border-slate-600 transition">
                <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Unmatched Bank Credits</div>
                <div class="mt-2 flex items-baseline justify-between gap-2">
                    <span class="text-2xl font-bold {{ $totalUnmatchedBankCount > 0 ? 'text-indigo-300' : 'text-emerald-400' }}">{{ number_format($totalUnmatchedBankCount) }}</span>
                    <span class="text-xs text-slate-400">${{ number_format($totalUnmatchedBankAmount, 2) }}</span>
                </div>
                <p class="mt-1 text-[11px] text-slate-400">Pending student bank allocations</p>
            </a>
        </div>

        {{-- Section 1: Unallocated Advance Credits --}}
        <section id="section-advance" class="rounded-2xl border border-slate-800 bg-slate-900/80 p-5 space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-base font-semibold text-slate-100">1. Students with Unallocated Advance Credits &amp; Open Invoices</h2>
                    <p class="text-xs text-slate-400">Open the student's Finance tab to allocate their available credit straight onto unpaid invoices.</p>
                </div>
                <span class="rounded-full border border-slate-700 bg-slate-800 px-3 py-1 text-xs font-medium text-slate-200">{{ number_format($advanceStudentCount) }} student(s)</span>
            </div>

            @if($advanceRows->count())
                <div class="overflow-x-auto">
                    <table class="min-w-full text-xs text-slate-200">
                        <thead>
                            <tr class="border-b border-slate-800 text-slate-400 text-left">
                                <th class="py-2 pr-3">Student</th>
                                <th class="py-2 pr-3">Class</th>
                                <th class="py-2 pr-3 text-right">Available Credit</th>
                                <th class="py-2 pr-3 text-right">Open Invoices Balance</th>
                                <th class="py-2 text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($advanceRows as $row)
                                <tr class="border-b border-slate-800/60">
                                    <td class="py-2.5 pr-3 font-medium">
                                        {{ $row->first_name }} {{ $row->last_name }}
                                        @if($row->admission_number)
                                            <span class="text-[11px] text-slate-400 ml-1">#{{ $row->admission_number }}</span>
                                        @endif
                                    </td>
                                    <td class="py-2.5 pr-3 text-slate-400">{{ trim(($row->grade ?? '') . ' ' . ($row->class_name ?? '')) ?: '—' }}</td>
                                    <td class="py-2.5 pr-3 text-right font-semibold text-emerald-400">${{ number_format((float) $row->advance_total, 2) }}</td>
                                    <td class="py-2.5 pr-3 text-right font-semibold text-amber-300">${{ number_format((float) $row->open_balance, 2) }} ({{ $row->open_invoice_count }})</td>
                                    <td class="py-2.5 text-right">
                                        <a href="{{ route('admin.students.show', ['student' => $row->student_id, 'tab' => 'finance']) }}"
                                           class="inline-flex items-center rounded-lg bg-indigo-600 px-3 py-1 text-[11px] font-semibold text-white hover:bg-indigo-500 transition">
                                            Allocate Credit →
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <p class="rounded-xl border border-emerald-500/30 bg-emerald-950/30 px-4 py-3 text-xs text-emerald-300">
                    All clear — no students currently have unallocated advance credits sitting beside unpaid invoices.
                </p>
            @endif
        </section>

        {{-- Section 2: Invoice Balance Mismatches --}}
        <section id="section-mismatches" class="rounded-2xl border border-slate-800 bg-slate-900/80 p-5 space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="text-base font-semibold text-slate-100">2. Invoice Balance vs Allocation Mismatches</h2>
                    <p class="text-xs text-slate-400">Invoices where the stored balance disagrees with <code>total_amount - SUM(payment_allocations)</code>. Recalculating only updates balance/status and never alters payments or journals.</p>
                </div>
                @if($mismatchCount > 0)
                    <form method="POST" action="{{ route('admin.finance.health-check.recalculate') }}" onsubmit="return confirm('Recalculate stored balances and statuses for up to 250 mismatched invoices? Posted payments and journals are untouched.');">
                        @csrf
                        <input type="hidden" name="academic_year" value="{{ $selectedYear }}">
                        <input type="hidden" name="term" value="{{ $selectedTerm }}">
                        <button type="submit" class="rounded-lg bg-emerald-600 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-emerald-500 transition">
                            Recalculate Mismatched Balances
                        </button>
                    </form>
                @endif
            </div>

            @if($mismatchRows->count())
                <div class="overflow-x-auto">
                    <table class="min-w-full text-xs text-slate-200">
                        <thead>
                            <tr class="border-b border-slate-800 text-slate-400 text-left">
                                <th class="py-2 pr-3">Invoice</th>
                                <th class="py-2 pr-3">Student</th>
                                <th class="py-2 pr-3">Period</th>
                                <th class="py-2 pr-3 text-right">Total</th>
                                <th class="py-2 pr-3 text-right">Allocated</th>
                                <th class="py-2 pr-3 text-right">Stored Balance</th>
                                <th class="py-2 pr-3 text-right">Expected Balance</th>
                                <th class="py-2 text-right">View</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($mismatchRows as $row)
                                <tr class="border-b border-slate-800/60">
                                    <td class="py-2.5 pr-3 font-mono font-medium">{{ $row->number }}</td>
                                    <td class="py-2.5 pr-3">{{ trim(($row->first_name ?? '') . ' ' . ($row->last_name ?? '')) ?: ('Student #' . $row->student_id) }}</td>
                                    <td class="py-2.5 pr-3 text-slate-400">{{ $row->academic_year }} {{ $row->term }}</td>
                                    <td class="py-2.5 pr-3 text-right">${{ number_format((float) $row->total_amount, 2) }}</td>
                                    <td class="py-2.5 pr-3 text-right text-emerald-400">${{ number_format((float) $row->allocated_paid, 2) }}</td>
                                    <td class="py-2.5 pr-3 text-right text-rose-400 font-semibold">${{ number_format((float) $row->stored_balance, 2) }}</td>
                                    <td class="py-2.5 pr-3 text-right text-sky-300 font-semibold">${{ number_format((float) $row->expected_balance, 2) }}</td>
                                    <td class="py-2.5 text-right">
                                        <a href="{{ route('admin.invoices.show', $row->id) }}" class="rounded-lg border border-slate-700 bg-slate-800 px-2.5 py-1 text-[11px] font-medium text-slate-100 hover:bg-slate-700">Open</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <p class="rounded-xl border border-emerald-500/30 bg-emerald-950/30 px-4 py-3 text-xs text-emerald-300">
                    All clear — every active invoice balance matches its recorded payment allocations.
                </p>
            @endif
        </section>

        {{-- Section 3: Unmatched Bank Statement Credits --}}
        <section id="section-bank" class="rounded-2xl border border-slate-800 bg-slate-900/80 p-5 space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-base font-semibold text-slate-100">3. Pending Unmatched Bank Statement Credits</h2>
                    <p class="text-xs text-slate-400">Imported student-fee credits waiting to be matched and posted to invoices.</p>
                </div>
            </div>

            @if($unmatchedBankRows->count())
                <div class="overflow-x-auto">
                    <table class="min-w-full text-xs text-slate-200">
                        <thead>
                            <tr class="border-b border-slate-800 text-slate-400 text-left">
                                <th class="py-2 pr-3">Bank Account</th>
                                <th class="py-2 pr-3 text-right">Pending Lines</th>
                                <th class="py-2 pr-3 text-right">Total Value</th>
                                <th class="py-2 pr-3">Oldest Unmatched Date</th>
                                <th class="py-2 text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($unmatchedBankRows as $row)
                                <tr class="border-b border-slate-800/60">
                                    <td class="py-2.5 pr-3 font-medium">{{ trim(($row->account_code ?? '') . ' · ' . ($row->account_name ?? ('Account #' . $row->account_id))) }}</td>
                                    <td class="py-2.5 pr-3 text-right font-semibold">{{ number_format((int) $row->pending_count) }}</td>
                                    <td class="py-2.5 pr-3 text-right font-semibold text-indigo-300">${{ number_format((float) $row->pending_total, 2) }}</td>
                                    <td class="py-2.5 pr-3 text-slate-400">{{ $row->oldest_date ?? '—' }}</td>
                                    <td class="py-2.5 text-right">
                                        <a href="{{ route('admin.bank-reconciliations.student-payment-allocation', ['account_id' => $row->account_id]) }}"
                                           class="inline-flex items-center rounded-lg bg-indigo-600 px-3 py-1 text-[11px] font-semibold text-white hover:bg-indigo-500 transition">
                                            Review &amp; Allocate →
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <p class="rounded-xl border border-emerald-500/30 bg-emerald-950/30 px-4 py-3 text-xs text-emerald-300">
                    All clear — no unmatched imported bank credits remain.
                </p>
            @endif
        </section>

        {{-- Section 4: Enrolled Students Missing Term Invoice --}}
        <section id="section-missing" class="rounded-2xl border border-slate-800 bg-slate-900/80 p-5 space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="text-base font-semibold text-slate-100">4. Enrolled Active Students Missing {{ $selectedYear }} {{ $selectedTerm }} Invoice</h2>
                    <p class="text-xs text-slate-400">Showing up to 50 of {{ number_format($missingInvoiceCount) }} active enrolled student(s) with no invoice for this period.</p>
                </div>
                <a href="{{ route('admin.invoices.auto-generate') }}" class="rounded-lg border border-slate-700 bg-slate-800 px-3 py-1.5 text-xs font-semibold text-slate-100 hover:bg-slate-700 transition">
                    Open Auto Generate Invoices
                </a>
            </div>

            @if($missingInvoiceRows->count())
                <div class="overflow-x-auto">
                    <table class="min-w-full text-xs text-slate-200">
                        <thead>
                            <tr class="border-b border-slate-800 text-slate-400 text-left">
                                <th class="py-2 pr-3">Student</th>
                                <th class="py-2 pr-3">Class</th>
                                <th class="py-2 pr-3">Residency</th>
                                <th class="py-2 text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($missingInvoiceRows as $row)
                                <tr class="border-b border-slate-800/60">
                                    <td class="py-2.5 pr-3 font-medium">
                                        {{ $row->first_name }} {{ $row->last_name }}
                                        @if($row->admission_number)
                                            <span class="text-[11px] text-slate-400 ml-1">#{{ $row->admission_number }}</span>
                                        @endif
                                    </td>
                                    <td class="py-2.5 pr-3 text-slate-400">{{ trim(($row->grade ?? '') . ' ' . ($row->class_name ?? '')) ?: '—' }}</td>
                                    <td class="py-2.5 pr-3 text-slate-400">{{ $row->is_boarding ? 'Boarding' : 'Day' }}</td>
                                    <td class="py-2.5 text-right space-x-1.5">
                                        <a href="{{ route('admin.invoices.create', ['student_id' => $row->student_id]) }}"
                                           class="inline-flex items-center rounded-lg bg-indigo-600 px-2.5 py-1 text-[11px] font-semibold text-white hover:bg-indigo-500 transition">
                                            + Create Invoice
                                        </a>
                                        <a href="{{ route('admin.students.show', ['student' => $row->student_id, 'tab' => 'finance']) }}"
                                           class="inline-flex items-center rounded-lg border border-slate-700 bg-slate-800 px-2.5 py-1 text-[11px] font-medium text-slate-100 hover:bg-slate-700 transition">
                                            Profile
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <p class="rounded-xl border border-emerald-500/30 bg-emerald-950/30 px-4 py-3 text-xs text-emerald-300">
                    All clear — every active student enrolled for {{ $selectedYear }} {{ $selectedTerm }} has an invoice.
                </p>
            @endif
        </section>

        {{-- Section 5: System & Backup Status --}}
        <section class="rounded-2xl border border-slate-800 bg-slate-900/80 p-5">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h2 class="text-base font-semibold text-slate-100">5. System Runtime &amp; Backup Status</h2>
                    <p class="text-xs text-slate-400 mt-0.5">
                        @if($latestBackup)
                            Latest local backup: <strong class="text-slate-200">{{ $latestBackup['name'] }}</strong> ({{ $latestBackup['modified_at'] }}, {{ number_format($latestBackup['size_kb'], 1) }} KB · {{ $latestBackup['count'] }} archive(s) retained).
                        @else
                            No local file backup found in <code>storage/app/backups</code> (managed database backups are handled by Laravel Cloud; you can also run <code>php artisan backup:database --compress</code> anytime).
                        @endif
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-2 text-[11px] text-slate-300">
                    <span class="rounded-full border border-slate-700 bg-slate-800 px-3 py-1">Laravel {{ $systemInfo['laravel'] }}</span>
                    <span class="rounded-full border border-slate-700 bg-slate-800 px-3 py-1">PHP {{ $systemInfo['php'] }}</span>
                    <span class="rounded-full border border-slate-700 bg-slate-800 px-3 py-1">Queue: {{ $systemInfo['queue'] }}</span>
                    <span class="rounded-full border border-slate-700 bg-slate-800 px-3 py-1">Cache: {{ $systemInfo['cache'] }}</span>
                </div>
            </div>
        </section>
    </div>
@endsection
