@extends('layouts.app')

@section('content')
@php
    $canEditInvoices = auth()->user()?->hasRole('super-admin') || auth()->user()?->can('invoices.edit');
    $canEditStudents = auth()->user()?->hasRole('super-admin') || auth()->user()?->can('students.edit');
@endphp
<div class="mx-auto max-w-7xl space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <p class="text-xs uppercase tracking-wider text-slate-400">REPORTS / FINANCE INTELLIGENCE</p>
            <h1 class="mt-1 text-2xl font-semibold text-slate-50">Student Invoice Register &amp; Fee Reconciliation</h1>
            <p class="mt-1 text-sm text-slate-400">View every invoiced student alphabetically (A–Z) with invoice counts, export to Excel (.xlsx), or upload your school Fee Register spreadsheet to compare and fix variances side by side with full backend audit logging.</p>
        </div>
        <div class="flex flex-wrap gap-2 print:hidden">
            <a href="{{ route('admin.reports.student-invoice-reconciliation.export', array_merge(['mode' => 'register'], $filters)) }}" class="rounded-xl border border-emerald-700 bg-emerald-950/50 px-4 py-2 text-xs font-semibold text-emerald-200 hover:bg-emerald-900/60 transition">
                Export A–Z Register (.xlsx)
            </a>
            <button type="button" onclick="window.print()" class="rounded-xl border border-slate-700 bg-slate-900 px-4 py-2 text-xs font-medium text-slate-200 hover:bg-slate-800 transition">
                Print / Save PDF
            </button>
        </div>
    </div>

    @if($uploadError)
        <div class="rounded-xl border border-rose-700 bg-rose-950/50 p-4 text-sm text-rose-200">{{ $uploadError }}</div>
    @endif

    <!-- Filters & Spreadsheet Upload -->
    <div class="grid grid-cols-1 gap-4 lg:grid-cols-2 print:hidden">
        <!-- Mode 1: Filter ERP Alphabetical Register -->
        <form method="GET" action="{{ route('admin.reports.student-invoice-reconciliation') }}" class="rounded-2xl border border-slate-800 bg-slate-900/75 p-4 space-y-3">
            <div class="text-xs font-semibold uppercase tracking-wider text-slate-300">1. Filter ERP Student Invoice Register (A–Z)</div>
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                <div>
                    <label class="mb-1 block text-[11px] text-slate-400">Academic Year</label>
                    <select name="academic_year" class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-slate-100">
                        <option value="all" @selected($filters['academic_year'] === 'all')>All years</option>
                        @foreach($availableYears as $yr)
                            <option value="{{ $yr }}" @selected($filters['academic_year'] === (string) $yr)>{{ $yr }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-[11px] text-slate-400">Term</label>
                    <select name="term" class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-slate-100">
                        <option value="all" @selected($filters['term'] === 'all')>All terms</option>
                        @foreach(['Term 1', 'Term 2', 'Term 3'] as $t)
                            <option value="{{ $t }}" @selected($filters['term'] === $t)>{{ $t }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-[11px] text-slate-400">Residency</label>
                    <select name="residency" class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-slate-100">
                        <option value="">All</option>
                        <option value="boarding" @selected($filters['residency'] === 'boarding')>Boarders</option>
                        <option value="day" @selected($filters['residency'] === 'day')>Day Scholars</option>
                    </select>
                </div>
            </div>
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 items-center">
                <input type="search" name="search" value="{{ $filters['search'] }}" placeholder="Search surname, name, or admission #"
                    class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-slate-100 placeholder:text-slate-500">
                <label class="flex items-center gap-2 text-xs text-amber-200">
                    <input type="checkbox" name="only_multiple" value="1" @checked($filters['only_multiple']) class="rounded border-slate-600 bg-slate-950">
                    Only students with &gt; 1 invoice
                </label>
            </div>
            <div class="flex justify-end gap-2 border-t border-slate-800 pt-2.5">
                <a href="{{ route('admin.reports.student-invoice-reconciliation') }}" class="rounded-xl border border-slate-700 px-3 py-1.5 text-xs text-slate-300 hover:bg-slate-800">Reset</a>
                <button type="submit" class="rounded-xl bg-indigo-600 px-4 py-1.5 text-xs font-semibold text-white hover:bg-indigo-500">Filter Register</button>
            </div>
        </form>

        <!-- Mode 2: Upload Fee Register Spreadsheet & Reconcile -->
        <form method="POST" action="{{ route('admin.reports.student-invoice-reconciliation') }}" enctype="multipart/form-data" class="rounded-2xl border border-sky-800/60 bg-slate-900/75 p-4 space-y-3">
            @csrf
            <input type="hidden" name="academic_year" value="{{ $filters['academic_year'] }}">
            <input type="hidden" name="term" value="{{ $filters['term'] }}">
            <div class="text-xs font-semibold uppercase tracking-wider text-sky-300">2. Upload Fee Register Spreadsheet &amp; Reconcile</div>
            <p class="text-[11px] text-slate-400">Upload your Term 1 (or Annual) Fee Schedule <code>.csv</code> / <code>.xlsx</code>. Your uploaded sheet stays active for 4 hours so every inline fix refreshes the variance live without re-uploading.</p>
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <div>
                    <label class="mb-1 block text-[11px] text-slate-400">Fee Register File (.csv, .xlsx)</label>
                    <input type="file" name="spreadsheet" accept=".csv,.txt,.xlsx,.xls" required
                        class="w-full rounded-xl border border-slate-700 bg-slate-950 px-2.5 py-1.5 text-xs text-slate-200 file:mr-2 file:rounded-lg file:border-0 file:bg-slate-800 file:px-2.5 file:py-1 file:text-xs file:text-slate-200">
                </div>
                <div>
                    <label class="mb-1 block text-[11px] text-slate-400">Spreadsheet Fee Column Type</label>
                    <select name="fee_mode" class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-slate-100">
                        <option value="direct" @selected($filters['fee_mode'] === 'direct')>Term Fees (Expected Total — e.g. $470 / $135)</option>
                        <option value="divide_by_3" @selected($filters['fee_mode'] === 'divide_by_3')>Annual Fees ÷ 3 (for comparing Annual sheet to 1 term)</option>
                    </select>
                </div>
            </div>
            <div class="flex justify-end border-t border-slate-800 pt-2.5">
                <button type="submit" class="rounded-xl bg-sky-600 px-4 py-1.5 text-xs font-semibold text-white hover:bg-sky-500">Upload &amp; Reconcile Now</button>
            </div>
        </form>
    </div>

    <!-- Mode 2 Output: Reconciliation Results (when spreadsheet uploaded/cached) -->
    @if($reconciliation)
        @php
            $rs = $reconciliation['summary'];
        @endphp
        <section class="space-y-4">
            <div class="rounded-2xl border border-sky-800/60 bg-slate-900/90 p-5">
                <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                    <div>
                        <h2 class="text-base font-semibold text-sky-300">Reconciliation Bridge — {{ $reconciliation['filename'] }}</h2>
                        <p class="text-xs text-slate-400">ERP ({{ $filters['academic_year'] }} · {{ $filters['term'] }}) vs Uploaded Fee Register · Every inline fix is logged in AuditLog</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2 print:hidden">
                        <a href="{{ route('admin.reports.student-invoice-reconciliation.export', array_merge(['mode' => 'reconciliation', 'status_filter' => 'variances'], $filters)) }}" class="rounded-xl border border-amber-700 bg-amber-950/50 px-3.5 py-2 text-xs font-semibold text-amber-200 hover:bg-amber-900/60">
                            Export Variances (.xlsx)
                        </a>
                        <a href="{{ route('admin.reports.student-invoice-reconciliation.export', array_merge(['mode' => 'reconciliation', 'status_filter' => 'all'], $filters)) }}" class="rounded-xl border border-emerald-700 bg-emerald-950/50 px-3.5 py-2 text-xs font-semibold text-emerald-200 hover:bg-emerald-900/60">
                            Export Full Report (.xlsx)
                        </a>
                        <form method="POST" action="{{ route('admin.reports.student-invoice-reconciliation.clear-sheet', $filters) }}">
                            @csrf
                            <button type="submit" class="rounded-xl border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-slate-300 hover:bg-slate-800">Clear Sheet</button>
                        </form>
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3 lg:grid-cols-6">
                    <div class="rounded-xl border border-slate-800 bg-slate-950/70 p-3.5">
                        <div class="text-[11px] text-slate-400">ERP Fees Raised</div>
                        <div class="mt-1 text-lg font-bold text-slate-100">${{ number_format($rs['erp_total'], 2) }}</div>
                    </div>
                    <div class="rounded-xl border border-slate-800 bg-slate-950/70 p-3.5">
                        <div class="text-[11px] text-slate-400">Spreadsheet Expected</div>
                        <div class="mt-1 text-lg font-bold text-sky-300">${{ number_format($rs['sheet_total'], 2) }}</div>
                    </div>
                    <div class="rounded-xl border {{ abs($rs['net_variance']) < 0.01 ? 'border-emerald-700 bg-emerald-950/30' : 'border-amber-700 bg-amber-950/30' }} p-3.5">
                        <div class="text-[11px] text-slate-300">Net Variance (ERP − Sheet)</div>
                        <div class="mt-1 text-lg font-bold {{ abs($rs['net_variance']) < 0.01 ? 'text-emerald-300' : 'text-amber-300' }}">
                            {{ $rs['net_variance'] >= 0 ? '+' : '-' }}${{ number_format(abs($rs['net_variance']), 2) }}
                        </div>
                    </div>
                    <div class="rounded-xl border border-slate-800 bg-slate-950/70 p-3.5">
                        <div class="text-[11px] text-rose-300">Duplicate Invoices ({{ $rs['duplicate_count'] }})</div>
                        <div class="mt-1 text-base font-bold text-rose-300">{{ $rs['duplicate_variance'] >= 0 ? '+' : '-' }}${{ number_format(abs($rs['duplicate_variance']), 2) }}</div>
                    </div>
                    <div class="rounded-xl border border-slate-800 bg-slate-950/70 p-3.5">
                        <div class="text-[11px] text-amber-300">Rate/Category Diff ({{ $rs['mismatch_count'] }})</div>
                        <div class="mt-1 text-base font-bold text-amber-300">{{ $rs['mismatch_variance'] >= 0 ? '+' : '-' }}${{ number_format(abs($rs['mismatch_variance']), 2) }}</div>
                    </div>
                    <div class="rounded-xl border border-slate-800 bg-slate-950/70 p-3.5">
                        <div class="text-[11px] text-indigo-300">ERP Only ({{ $rs['erp_only_count'] }}) / Sheet Only ({{ $rs['sheet_only_count'] }})</div>
                        <div class="mt-1 text-xs font-semibold text-indigo-200">+${{ number_format($rs['erp_only_variance'], 2) }} / -${{ number_format(abs($rs['sheet_only_variance']), 2) }}</div>
                    </div>
                </div>
            </div>

            <!-- Interactive Filter Pills + A-Z Reconciliation Table with Inline Fix Actions -->
            <div class="rounded-2xl border border-slate-800 bg-slate-900/80 overflow-hidden">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-800 px-4 py-3 print:hidden">
                    <div class="flex flex-wrap gap-1.5" id="reconFilterTabs">
                        <button type="button" data-filter="variances" class="recon-tab rounded-full bg-amber-600 px-3 py-1 text-xs font-semibold text-white">Variances Only ({{ $reconciliation['rows']->where('status', '!=', 'matched_exact')->count() }})</button>
                        <button type="button" data-filter="duplicate_in_erp" class="recon-tab rounded-full bg-slate-800 px-3 py-1 text-xs text-rose-300 hover:bg-slate-700">Duplicates ({{ $rs['duplicate_count'] }})</button>
                        <button type="button" data-filter="amount_mismatch" class="recon-tab rounded-full bg-slate-800 px-3 py-1 text-xs text-amber-300 hover:bg-slate-700">Rate / Category Diff ({{ $rs['mismatch_count'] }})</button>
                        <button type="button" data-filter="erp_only" class="recon-tab rounded-full bg-slate-800 px-3 py-1 text-xs text-indigo-300 hover:bg-slate-700">ERP Only ({{ $rs['erp_only_count'] }})</button>
                        <button type="button" data-filter="sheet_only" class="recon-tab rounded-full bg-slate-800 px-3 py-1 text-xs text-sky-300 hover:bg-slate-700">Sheet Only ({{ $rs['sheet_only_count'] }})</button>
                        <button type="button" data-filter="matched_exact" class="recon-tab rounded-full bg-slate-800 px-3 py-1 text-xs text-emerald-300 hover:bg-slate-700">Exact Match ({{ $rs['matched_exact_count'] }})</button>
                        <button type="button" data-filter="all" class="recon-tab rounded-full bg-slate-800 px-3 py-1 text-xs text-slate-200 hover:bg-slate-700">All ({{ $reconciliation['rows']->count() }})</button>
                    </div>
                    <input type="search" id="reconSearch" placeholder="Quick filter A–Z table..." class="w-56 rounded-xl border border-slate-700 bg-slate-950 px-3 py-1.5 text-xs text-slate-100 placeholder:text-slate-500">
                </div>

                <div class="overflow-x-auto">
                    <table class="min-w-full text-xs text-slate-200" id="reconTable">
                        <thead>
                            <tr class="border-b border-slate-800 bg-slate-950/60 text-left text-slate-400">
                                <th class="px-3 py-2.5 font-medium">Student (A–Z)</th>
                                <th class="px-3 py-2.5 font-medium">Category (ERP / Sheet)</th>
                                <th class="px-3 py-2.5 text-center font-medium">Inv #</th>
                                <th class="px-3 py-2.5 text-right font-medium">ERP Invoiced</th>
                                <th class="px-3 py-2.5 text-right font-medium">Sheet Expected</th>
                                <th class="px-3 py-2.5 text-right font-medium">Variance</th>
                                <th class="px-3 py-2.5 font-medium">Diagnosis</th>
                                <th class="px-3 py-2.5 text-right font-medium print:hidden">Side-by-Side Fix Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-800/70">
                            @foreach($reconciliation['rows'] as $row)
                                @php
                                    $primaryInvoice = count($row['invoices']) === 1 ? $row['invoices'][0] : null;
                                    $unpaidInvoice = collect($row['invoices'])->first(fn ($inv) => abs((float) $inv['total_amount'] - (float) $inv['balance']) < 0.01);
                                @endphp
                                <tr class="recon-row hover:bg-slate-800/40" data-status="{{ $row['status'] }}" data-search="{{ mb_strtolower($row['display_name'] . ' ' . $row['student_number'] . ' ' . $row['diagnosis']) }}">
                                    <td class="px-3 py-2 font-medium text-slate-100">
                                        {{ $row['display_name'] }}
                                        <span class="block text-[10px] text-slate-500">
                                            @if($row['student_id'])
                                                ERP ID #{{ $row['student_id'] }}
                                            @endif
                                            @if($row['student_number'])
                                                · {{ $row['student_number'] }}
                                            @endif
                                        </span>
                                    </td>
                                    <td class="px-3 py-2 text-slate-300">{{ $row['erp_category'] }} / {{ $row['sheet_category'] }}</td>
                                    <td class="px-3 py-2 text-center">
                                        <span class="inline-flex rounded-full px-2 py-0.5 font-semibold {{ $row['invoice_count'] > 1 ? 'bg-rose-500/20 text-rose-300' : ($row['invoice_count'] === 1 ? 'bg-slate-800 text-slate-200' : 'bg-slate-900 text-slate-500') }}">
                                            {{ $row['invoice_count'] }}
                                        </span>
                                    </td>
                                    <td class="px-3 py-2 text-right font-mono">${{ number_format($row['erp_invoiced'], 2) }}</td>
                                    <td class="px-3 py-2 text-right font-mono text-sky-300">${{ number_format($row['sheet_expected'], 2) }}</td>
                                    <td class="px-3 py-2 text-right font-mono font-semibold {{ abs($row['variance']) < 0.01 ? 'text-emerald-400' : ($row['variance'] > 0 ? 'text-amber-300' : 'text-rose-300') }}">
                                        {{ $row['variance'] >= 0 ? '+' : '-' }}${{ number_format(abs($row['variance']), 2) }}
                                    </td>
                                    <td class="px-3 py-2 text-[11px] text-slate-300 max-w-xs">{{ $row['diagnosis'] }}</td>
                                    <td class="px-3 py-2 text-right print:hidden">
                                        <div class="inline-flex flex-wrap items-center justify-end gap-1.5">
                                            @if($canEditInvoices && $primaryInvoice && abs($row['variance']) >= 0.01 && $row['sheet_expected'] > 0)
                                                <button type="button"
                                                    class="open-adjust-modal rounded-full border border-amber-500/60 bg-amber-500/15 px-2.5 py-1 text-[11px] font-medium text-amber-200 hover:bg-amber-500/30"
                                                    data-action="{{ route('admin.reports.student-invoice-reconciliation.adjust-invoice', array_merge(['invoice' => $primaryInvoice['id']], $filters)) }}"
                                                    data-student="{{ $row['display_name'] }}"
                                                    data-invoice="{{ $primaryInvoice['number'] }}"
                                                    data-current="{{ number_format($row['erp_invoiced'], 2, '.', '') }}"
                                                    data-target="{{ number_format($row['sheet_expected'], 2, '.', '') }}"
                                                    data-sheet-cat="{{ strtoupper(trim($row['sheet_category'])) }}">
                                                    Fix Amount
                                                </button>
                                            @endif
                                            @if($canEditInvoices && $unpaidInvoice && in_array($row['status'], ['duplicate_in_erp', 'erp_only'], true))
                                                <form method="POST" action="{{ route('admin.reports.student-invoice-reconciliation.cancel-invoice', array_merge(['invoice' => $unpaidInvoice['id']], $filters)) }}"
                                                    onsubmit="return confirm('Cancel unpaid invoice {{ $unpaidInvoice['number'] }} (${{ number_format($unpaidInvoice['total_amount'], 2) }}) for {{ addslashes($row['display_name']) }}? This reverses the ledger entry and logs to AuditLog.');">
                                                    @csrf
                                                    <button type="submit" class="rounded-full border border-rose-500/60 bg-rose-500/15 px-2.5 py-1 text-[11px] font-medium text-rose-200 hover:bg-rose-500/30">
                                                        Cancel Unpaid
                                                    </button>
                                                </form>
                                            @endif
                                            @if($canEditStudents && $row['student_id'])
                                                <button type="button"
                                                    class="open-student-modal rounded-full border border-indigo-500/60 bg-indigo-500/15 px-2.5 py-1 text-[11px] font-medium text-indigo-200 hover:bg-indigo-500/30"
                                                    data-action="{{ route('admin.reports.student-invoice-reconciliation.fix-student', array_merge(['student' => $row['student_id']], $filters)) }}"
                                                    data-surname="{{ $row['surname'] }}"
                                                    data-given="{{ $row['given_names'] }}"
                                                    data-number="{{ $row['student_number'] }}"
                                                    data-boarding="{{ $row['erp_category'] === 'BOARDER' ? '1' : '0' }}">
                                                    Fix Student
                                                </button>
                                            @endif
                                            @if($row['status'] === 'sheet_only' && $row['student_id'])
                                                <a href="{{ route('admin.invoices.create', ['student_id' => $row['student_id']]) }}" target="_blank" class="rounded-full bg-emerald-700 px-2.5 py-1 text-[11px] font-medium text-white hover:bg-emerald-600">Create Invoice</a>
                                            @endif
                                            @if($row['student_id'])
                                                <a href="{{ route('admin.students.show', ['student' => $row['student_id'], 'tab' => 'finance']) }}" target="_blank" class="rounded-full bg-slate-800 px-2.5 py-1 text-[11px] text-slate-200 hover:bg-slate-700">Finance</a>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    @endif

    <!-- Mode 1 Output: Alphabetical ERP Student Invoice Count Register -->
    <section class="space-y-4">
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
            <div class="rounded-2xl border border-slate-800 bg-slate-900/80 p-4">
                <div class="text-xs text-slate-400">Invoiced Students</div>
                <div class="mt-1 text-xl font-bold text-slate-100">{{ number_format($registerSummary['students_count']) }}</div>
            </div>
            <div class="rounded-2xl border border-slate-800 bg-slate-900/80 p-4">
                <div class="text-xs text-slate-400">Total Invoices Raised</div>
                <div class="mt-1 text-xl font-bold text-indigo-300">{{ number_format($registerSummary['total_invoices']) }}</div>
            </div>
            <div class="rounded-2xl border border-slate-800 bg-slate-900/80 p-4">
                <div class="text-xs text-slate-400">Students with &gt; 1 Invoice</div>
                <div class="mt-1 text-xl font-bold {{ $registerSummary['multiple_invoice_students'] > 0 ? 'text-rose-400' : 'text-emerald-300' }}">{{ number_format($registerSummary['multiple_invoice_students']) }}</div>
            </div>
            <div class="rounded-2xl border border-slate-800 bg-slate-900/80 p-4">
                <div class="text-xs text-slate-400">Total Fees Raised</div>
                <div class="mt-1 text-xl font-bold text-slate-100">${{ number_format($registerSummary['total_invoiced'], 2) }}</div>
            </div>
            <div class="rounded-2xl border border-slate-800 bg-slate-900/80 p-4">
                <div class="text-xs text-slate-400">Total Paid / Cleared</div>
                <div class="mt-1 text-xl font-bold text-emerald-300">${{ number_format($registerSummary['total_paid'], 2) }}</div>
            </div>
            <div class="rounded-2xl border border-slate-800 bg-slate-900/80 p-4">
                <div class="text-xs text-slate-400">Outstanding Balance</div>
                <div class="mt-1 text-xl font-bold text-amber-300">${{ number_format($registerSummary['total_balance'], 2) }}</div>
            </div>
        </div>

        <div class="rounded-2xl border border-slate-800 bg-slate-900/80 overflow-hidden">
            <div class="border-b border-slate-800 px-5 py-3.5 flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-sm font-semibold text-slate-100">Alphabetical Student Invoice Register (A–Z) — {{ $filters['academic_year'] }} · {{ $filters['term'] }}</h2>
                    <p class="text-[11px] text-slate-400">Sorted strictly A–Z by Surname, then First Name. Students with more than 1 active invoice are highlighted.</p>
                </div>
                <span class="text-xs text-slate-400">{{ number_format($registerRows->count()) }} student(s)</span>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full text-xs text-slate-200">
                    <thead>
                        <tr class="border-b border-slate-800 bg-slate-950/60 text-left text-slate-400">
                            <th class="px-3 py-2.5 font-medium">#</th>
                            <th class="px-3 py-2.5 font-medium">Student (Surname, Name)</th>
                            <th class="px-3 py-2.5 font-medium">Admission #</th>
                            <th class="px-3 py-2.5 font-medium">Class / Category</th>
                            <th class="px-3 py-2.5 text-center font-medium">Invoices Raised</th>
                            <th class="px-3 py-2.5 font-medium">Invoice Numbers</th>
                            <th class="px-3 py-2.5 text-right font-medium">Total Invoiced</th>
                            <th class="px-3 py-2.5 text-right font-medium">Paid</th>
                            <th class="px-3 py-2.5 text-right font-medium">Balance</th>
                            <th class="px-3 py-2.5 text-right font-medium print:hidden">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/60">
                        @forelse($registerRows as $idx => $row)
                            <tr class="hover:bg-slate-800/40 {{ $row['invoice_count'] > 1 ? 'bg-rose-950/20' : '' }}">
                                <td class="px-3 py-2 text-slate-500">{{ $idx + 1 }}</td>
                                <td class="px-3 py-2 font-medium text-slate-100">
                                    {{ $row['display_name'] }}
                                    <span class="block text-[10px] text-slate-500">
                                        ERP ID #{{ $row['student_id'] }}
                                        @if($row['student_status'] === 'archived')
                                            · <span class="text-rose-400">Archived</span>
                                        @endif
                                    </span>
                                </td>
                                <td class="px-3 py-2 font-mono text-slate-400">{{ $row['admission_number'] ?: ($row['registration_number'] ?: '—') }}</td>
                                <td class="px-3 py-2 text-slate-300">{{ $row['grade'] ?: '—' }} {{ $row['class_name'] }} · <span class="text-slate-400">{{ $row['residency'] }}</span></td>
                                <td class="px-3 py-2 text-center">
                                    <span class="inline-flex rounded-full px-2.5 py-0.5 font-semibold {{ $row['invoice_count'] > 1 ? 'bg-rose-500/20 text-rose-300' : 'bg-slate-800 text-slate-200' }}">
                                        {{ $row['invoice_count'] }}
                                    </span>
                                </td>
                                <td class="px-3 py-2">
                                    <div class="flex flex-wrap gap-1">
                                        @foreach($row['invoices'] as $inv)
                                            <a href="{{ route('admin.invoices.show', $inv['id']) }}" target="_blank" class="rounded bg-slate-800 px-1.5 py-0.5 font-mono text-[10px] text-sky-300 hover:bg-slate-700">
                                                {{ $inv['number'] }} (${{ number_format($inv['total_amount'], 0) }})
                                            </a>
                                        @endforeach
                                    </div>
                                </td>
                                <td class="px-3 py-2 text-right font-mono">${{ number_format($row['total_invoiced'], 2) }}</td>
                                <td class="px-3 py-2 text-right font-mono text-emerald-300">${{ number_format($row['total_paid'], 2) }}</td>
                                <td class="px-3 py-2 text-right font-mono text-amber-300">${{ number_format($row['total_balance'], 2) }}</td>
                                <td class="px-3 py-2 text-right print:hidden">
                                    @if($row['student_id'])
                                        <a href="{{ route('admin.students.show', ['student' => $row['student_id'], 'tab' => 'finance']) }}" target="_blank" class="rounded-full bg-slate-800 px-2.5 py-1 text-[11px] text-indigo-300 hover:bg-slate-700">Finance</a>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="10" class="px-4 py-8 text-center text-slate-400">No active invoices found for the selected filters.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </section>
</div>

<!-- Modal 1: Inline Invoice Amount Adjustment (Audited) -->
<div id="adjustInvoiceModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/80 p-4">
    <div class="w-full max-w-md rounded-2xl border border-slate-700 bg-slate-900 p-5 shadow-2xl">
        <h3 class="text-base font-semibold text-slate-100">Edit Invoice Amount (Audited)</h3>
        <p id="adjustModalSubtitle" class="mt-1 text-xs text-slate-400"></p>
        <form id="adjustInvoiceForm" method="POST" class="mt-4 space-y-3">
            @csrf
            <div>
                <label class="mb-1 block text-xs text-slate-300">New Invoice Total ($)</label>
                <input type="number" step="0.01" min="0" name="target_amount" id="adjustTargetAmount" required
                    class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white">
            </div>
            <div>
                <label class="mb-1 block text-xs text-slate-300">Also Sync Student Residency (Optional)</label>
                <select name="sync_residency" id="adjustSyncResidency" class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-slate-100">
                    <option value="">Leave residency unchanged</option>
                    <option value="boarding">Set Student &amp; Active Enrollment to Boarder</option>
                    <option value="day">Set Student &amp; Active Enrollment to Day Scholar</option>
                </select>
            </div>
            <div>
                <label class="mb-1 block text-xs text-slate-300">Audit Reason</label>
                <input type="text" name="edit_reason" value="Adjusted to match school Fee Register spreadsheet" required
                    class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-slate-100">
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="closeReconModals()" class="rounded-xl border border-slate-700 px-4 py-2 text-xs text-slate-300 hover:bg-slate-800">Cancel</button>
                <button type="submit" class="rounded-xl bg-amber-600 px-4 py-2 text-xs font-semibold text-white hover:bg-amber-500">Save Invoice Edit</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal 2: Inline Student Details Fix (Audited) -->
<div id="fixStudentModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/80 p-4">
    <div class="w-full max-w-md rounded-2xl border border-slate-700 bg-slate-900 p-5 shadow-2xl">
        <h3 class="text-base font-semibold text-slate-100">Fix Student Details in Student Management</h3>
        <p class="mt-1 text-xs text-slate-400">Updates name, admission #, and residency directly in Student Management &amp; logs to AuditLog.</p>
        <form id="fixStudentForm" method="POST" class="mt-4 space-y-3">
            @csrf
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="mb-1 block text-xs text-slate-300">First Name</label>
                    <input type="text" name="first_name" id="fixFirstName" required class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white">
                </div>
                <div>
                    <label class="mb-1 block text-xs text-slate-300">Surname</label>
                    <input type="text" name="last_name" id="fixLastName" required class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white">
                </div>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="mb-1 block text-xs text-slate-300">Other Names</label>
                    <input type="text" name="other_names" id="fixOtherNames" class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white">
                </div>
                <div>
                    <label class="mb-1 block text-xs text-slate-300">Admission #</label>
                    <input type="text" name="admission_number" id="fixAdmissionNumber" class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white">
                </div>
            </div>
            <div>
                <label class="mb-1 block text-xs text-slate-300">Residency</label>
                <select name="is_boarding" id="fixIsBoarding" class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white">
                    <option value="0">Day Scholar</option>
                    <option value="1">Boarder</option>
                </select>
            </div>
            <div>
                <label class="mb-1 block text-xs text-slate-300">Audit Reason</label>
                <input type="text" name="edit_reason" value="Updated student details during Fee Register reconciliation" class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-slate-100">
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="closeReconModals()" class="rounded-xl border border-slate-700 px-4 py-2 text-xs text-slate-300 hover:bg-slate-800">Cancel</button>
                <button type="submit" class="rounded-xl bg-indigo-600 px-4 py-2 text-xs font-semibold text-white hover:bg-indigo-500">Save Student Details</button>
            </div>
        </form>
    </div>
</div>

<script>
function closeReconModals() {
    document.getElementById('adjustInvoiceModal')?.classList.add('hidden');
    document.getElementById('adjustInvoiceModal')?.classList.remove('flex');
    document.getElementById('fixStudentModal')?.classList.add('hidden');
    document.getElementById('fixStudentModal')?.classList.remove('flex');
}

(() => {
    const rows = [...document.querySelectorAll('.recon-row')];
    const tabs = [...document.querySelectorAll('.recon-tab')];
    const searchInput = document.getElementById('reconSearch');
    let activeFilter = 'variances';

    function applyFilter() {
        const q = (searchInput?.value || '').trim().toLowerCase();
        rows.forEach(tr => {
            const status = tr.dataset.status;
            const hay = tr.dataset.search || '';
            const statusOk = activeFilter === 'all'
                || (activeFilter === 'variances' && status !== 'matched_exact')
                || status === activeFilter;
            const searchOk = q === '' || hay.includes(q);
            tr.style.display = (statusOk && searchOk) ? '' : 'none';
        });
    }

    tabs.forEach(btn => btn.addEventListener('click', () => {
        activeFilter = btn.dataset.filter;
        tabs.forEach(b => {
            b.classList.remove('bg-amber-600', 'text-white', 'font-semibold');
            b.classList.add('bg-slate-800');
        });
        btn.classList.remove('bg-slate-800');
        btn.classList.add('bg-amber-600', 'text-white', 'font-semibold');
        applyFilter();
    }));

    searchInput?.addEventListener('input', applyFilter);
    if (rows.length) applyFilter();

    document.querySelectorAll('.open-adjust-modal').forEach(btn => btn.addEventListener('click', () => {
        const modal = document.getElementById('adjustInvoiceModal');
        document.getElementById('adjustInvoiceForm').action = btn.dataset.action;
        document.getElementById('adjustModalSubtitle').textContent = `${btn.dataset.student} · ${btn.dataset.invoice} (Currently $${btn.dataset.current} → Sheet $${btn.dataset.target})`;
        document.getElementById('adjustTargetAmount').value = btn.dataset.target;
        const cat = btn.dataset.sheetCat || '';
        document.getElementById('adjustSyncResidency').value = cat.includes('BOARD') ? 'boarding' : (cat === 'DAY' || cat === 'D' ? 'day' : '');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
    }));

    document.querySelectorAll('.open-student-modal').forEach(btn => btn.addEventListener('click', () => {
        const modal = document.getElementById('fixStudentModal');
        document.getElementById('fixStudentForm').action = btn.dataset.action;
        const givenParts = (btn.dataset.given || '').trim().split(/\s+/);
        document.getElementById('fixFirstName').value = givenParts[0] || '';
        document.getElementById('fixOtherNames').value = givenParts.slice(1).join(' ');
        document.getElementById('fixLastName').value = btn.dataset.surname || '';
        document.getElementById('fixAdmissionNumber').value = btn.dataset.number || '';
        document.getElementById('fixIsBoarding').value = btn.dataset.boarding || '0';
        modal.classList.remove('hidden');
        modal.classList.add('flex');
    }));
})();
</script>
@endsection
