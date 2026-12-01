@extends('layouts.app')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/management-preview.css') }}">
@endpush

@section('content')
    <div class="management-screen invoices-screen">
    <div class="ms-page-header">
        <div>
            <p class="ms-eyebrow">FINANCE / RECEIVABLES</p>
            <h1 class="ms-title">Invoices</h1>
            <p class="ms-description">Track student charges, outstanding balances and payment status.</p>
        </div>
        <div class="ms-actions">
            <a href="{{ route('admin.school-setup.logs', ['module' => 'accounting']) }}" class="ms-button ms-button-secondary" title="View invoice deletion and activity logs">
                <svg class="w-3.5 h-3.5 mr-1 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                </svg>
                Audit Trail
            </a>
            <a href="{{ route('admin.payments.advance.create') }}" class="ms-button ms-button-secondary" title="Receipt advance payment from parents without an existing invoice">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"></path></svg>
                Receive Advance Payment
            </a>
            <a href="{{ route('admin.invoices.create') }}" class="ms-button ms-button-primary">
                <svg class="w-3 h-3 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path>
                </svg>
                Create
            </a>
            <a href="{{ route('admin.invoices.bulk.create') }}" class="ms-button ms-button-secondary">
                Bulk Create
            </a>
            <a href="{{ route('admin.invoices.bulk-print') }}" class="ms-button ms-button-secondary">
                Bulk Print Invoices & Statements
            </a>
            <a href="{{ route('admin.invoices.auto-generate') }}" class="ms-button ms-button-secondary">
                Auto Generate
            </a>
        </div>
    </div>

    @if(session('status'))
        <div class="bg-emerald-900/50 border border-emerald-700 text-emerald-200 rounded-lg p-4 text-sm mb-4">
            {{ session('status') }}
        </div>
    @endif

    @if($errors->any())
        <div class="bg-rose-900/50 border border-rose-700 text-rose-200 rounded-lg p-4 text-sm mb-4">
            <ul class="list-disc pl-5 space-y-1">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="GET" action="{{ route('admin.invoices.index') }}" class="ms-filter">
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-5">
            <div class="lg:col-span-2">
                <label class="block text-[11px] font-medium mb-1 text-slate-300" for="invoice-search">Search invoices</label>
                <input id="invoice-search" type="search" name="search" value="{{ $search }}"
                    placeholder="Student name, admission number, invoice number or guardian"
                    class="w-full rounded-lg border border-slate-700 bg-slate-950/60 px-3 py-2 text-xs text-slate-100 placeholder:text-slate-500">
            </div>
            <div>
                <label class="block text-[11px] font-medium mb-1 text-slate-300" for="invoice-academic-year">Academic year</label>
                <select id="invoice-academic-year" name="academic_year" class="w-full rounded-lg border border-slate-700 bg-slate-950/60 px-3 py-2 text-xs">
                    <option value="">All years</option>
                    @foreach($academicYearOptions as $year)
                        <option value="{{ $year }}" @selected($academicYear === (string) $year)>{{ $year }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-[11px] font-medium mb-1 text-slate-300" for="invoice-term">Term</label>
                <select id="invoice-term" name="term" class="w-full rounded-lg border border-slate-700 bg-slate-950/60 px-3 py-2 text-xs">
                    <option value="">All terms</option>
                    @foreach($termOptions as $termOption)
                        <option value="{{ $termOption }}" @selected($term === (string) $termOption)>{{ $termOption }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-[11px] font-medium mb-1 text-slate-300" for="invoice-status">Status</label>
                <select id="invoice-status" name="status" class="w-full rounded-lg border border-slate-700 bg-slate-950/60 px-3 py-2 text-xs">
                    <option value="">All statuses</option>
                    @foreach($statusOptions as $s)
                        <option value="{{ $s }}" @selected($status === $s)>{{ ucfirst($s) }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4 mt-3">
            <div>
                <label class="block text-[11px] font-medium mb-1 text-slate-300" for="invoice-min-amount">Min invoice amount ($)</label>
                <input id="invoice-min-amount" type="number" step="0.01" min="0" name="min_amount"
                    value="{{ $minAmount !== null ? $minAmount : '' }}"
                    placeholder="e.g. 605"
                    class="w-full rounded-lg border border-slate-700 bg-slate-950/60 px-3 py-2 text-xs text-slate-100 placeholder:text-slate-500">
            </div>
            <div>
                <label class="block text-[11px] font-medium mb-1 text-slate-300" for="invoice-max-amount">Max invoice amount ($)</label>
                <input id="invoice-max-amount" type="number" step="0.01" min="0" name="max_amount"
                    value="{{ $maxAmount !== null ? $maxAmount : '' }}"
                    placeholder="e.g. 605"
                    class="w-full rounded-lg border border-slate-700 bg-slate-950/60 px-3 py-2 text-xs text-slate-100 placeholder:text-slate-500">
            </div>
            <div>
                <label class="block text-[11px] font-medium mb-1 text-slate-300" for="invoice-sort">Sort by</label>
                <select id="invoice-sort" name="sort" class="w-full rounded-lg border border-slate-700 bg-slate-950/60 px-3 py-2 text-xs">
                    @foreach($sortOptions as $sortKey => $sortLabel)
                        <option value="{{ $sortKey }}" @selected($sort === $sortKey)>{{ $sortLabel }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-[11px] font-medium mb-1 text-slate-300" for="invoice-per-page">Rows per page</label>
                <select id="invoice-per-page" name="per_page" class="w-full rounded-lg border border-slate-700 bg-slate-950/60 px-3 py-2 text-xs">
                    @foreach($perPageOptions as $pp)
                        <option value="{{ $pp }}" @selected((int) $perPage === (int) $pp)>{{ $pp }} per page</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="mt-3 flex flex-wrap items-center justify-between gap-2 border-t border-slate-800 pt-3">
            <p class="text-[11px] text-slate-400">{{ number_format($invoices->total()) }} invoice{{ $invoices->total() === 1 ? '' : 's' }} found</p>
            <div class="flex gap-2">
                <a href="{{ route('admin.invoices.index') }}" class="rounded-full border border-slate-700 px-4 py-1.5 text-xs font-medium text-slate-300 hover:bg-slate-800 transition">Clear filters</a>
                <button type="submit" class="inline-flex items-center rounded-full bg-indigo-500 px-4 py-1.5 text-xs font-medium text-white hover:bg-indigo-600 transition">
                    Search / Filter
                </button>
            </div>
        </div>
    </form>

    <div class="ms-table-card">
        @if($invoices->count())
            {{-- Bulk Selection Action Bar --}}
            <div id="bulkDeleteBar" class="hidden mb-3 rounded-xl border border-rose-500/40 bg-rose-950/30 px-4 py-3 flex flex-wrap items-center justify-between gap-3 text-xs">
                <div class="flex flex-wrap items-center gap-3 text-slate-200">
                    <span id="bulkSelectedSummary" class="font-semibold text-rose-200">0 selected</span>
                    @if(($deletableMatchingCount ?? 0) > 0)
                        <button type="button" id="selectAllMatchingBtn" onclick="toggleSelectAllMatching()"
                                class="hidden rounded-full border border-amber-400/50 bg-amber-500/15 px-3 py-1 text-[11px] font-medium text-amber-200 hover:bg-amber-500/25 transition">
                            Select all {{ number_format($deletableMatchingCount) }} unpaid invoices matching current filter
                        </button>
                    @endif
                    <button type="button" onclick="clearBulkSelection()" class="text-[11px] text-slate-400 hover:text-slate-200 underline">
                        Clear selection
                    </button>
                </div>
                <button type="button" onclick="openBulkDeleteModal()"
                        class="inline-flex items-center gap-1.5 rounded-full bg-rose-600 px-4 py-1.5 text-xs font-semibold text-white hover:bg-rose-500 transition">
                    Delete Selected Invoices
                </button>
            </div>

            <div class="ms-table-scroll"><table class="min-w-full text-xs text-slate-100 ms-table">
                <thead>
                    <tr class="border-b border-slate-800 text-slate-400">
                        <th class="py-2 pr-2 w-8 text-left">
                            <input type="checkbox" id="selectAllPageCheckbox" onclick="toggleSelectAllPage(this)"
                                   title="Select all unpaid invoices on this page"
                                   class="rounded border-slate-600 bg-slate-800 text-rose-500 focus:ring-rose-500">
                        </th>
                        <th class="text-left py-2 font-medium">Invoice</th>
                        <th class="text-left py-2 font-medium">Student</th>
                        <th class="text-left py-2 font-medium">Guardian</th>
                        <th class="text-left py-2 font-medium">Year / Term</th>
                        <th class="text-left py-2 font-medium">Amounts</th>
                        <th class="text-left py-2 font-medium">Status</th>
                        <th class="text-left py-2 font-medium">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($invoices as $invoice)
                        @php
                            $rowPaidTotal = (float) ($invoice->allocated_paid_sum ?? 0);
                            $rowCanDelete = $rowPaidTotal <= 0.0001;
                        @endphp
                        <tr class="border-b border-slate-800/70">
                            <td class="py-2 pr-2 align-middle">
                                @if($rowCanDelete)
                                    <input type="checkbox" value="{{ $invoice->id }}"
                                           class="invoice-row-checkbox rounded border-slate-600 bg-slate-800 text-rose-500 focus:ring-rose-500"
                                           onchange="updateBulkSelectionUI()">
                                @else
                                    <input type="checkbox" disabled title="Cannot bulk delete: payment recorded"
                                           class="rounded border-slate-800 bg-slate-900 opacity-30 cursor-not-allowed">
                                @endif
                            </td>
                            <td class="py-2 align-middle">
                                <div class="font-medium">{{ $invoice->number }}</div>
                                <div class="text-[11px] text-slate-400">Issued {{ $invoice->issued_at?->format('Y-m-d') }}</div>
                            </td>
                            <td class="py-2 align-middle">
                                <div class="font-medium">{{ $invoice->student?->first_name }} {{ $invoice->student?->last_name }}</div>
                                <div class="text-[11px] text-slate-400">
                                    {{ $invoice->student?->getRawOriginal('grade') ?: ($invoice->enrollment?->grade ?? '') }}
                                    {{ $invoice->student?->getRawOriginal('class_name') ?: ($invoice->enrollment?->class_name ?? '') }}
                                </div>
                            </td>
                            <td class="py-2 align-middle">
                                @if($invoice->guardian)
                                    <div class="font-medium">{{ $invoice->guardian->first_name }} {{ $invoice->guardian->last_name }}</div>
                                    <div class="text-[11px] text-slate-400">{{ $invoice->guardian->email }}</div>
                                @else
                                    <span class="text-[11px] text-slate-500">—</span>
                                @endif
                            </td>
                            <td class="py-2 align-middle">
                                <div>{{ $invoice->academic_year }}</div>
                                <div class="text-[11px] text-slate-400">{{ $invoice->term }}</div>
                            </td>
                            <td class="py-2 align-middle">
                                <div>Total: {{ number_format($invoice->total_amount, 2) }}</div>
                                <div class="text-[11px] text-slate-400">Balance: {{ number_format($invoice->balance, 2) }}</div>
                            </td>
                            <td class="py-2 align-middle">
                                @php
                                    $statusColor = [
                                        'unpaid' => 'border-rose-500/60 bg-rose-500/10 text-rose-200',
                                        'partial' => 'border-amber-500/60 bg-amber-500/10 text-amber-200',
                                        'paid' => 'border-emerald-500/60 bg-emerald-500/10 text-emerald-200',
                                        'cancelled' => 'border-slate-600 bg-slate-800 text-slate-200',
                                    ][$invoice->status] ?? 'border-slate-600 bg-slate-800 text-slate-200';
                                @endphp
                                <span class="inline-flex items-center rounded-full border px-2 py-0.5 text-[11px] capitalize {{ $statusColor }}">
                                    {{ $invoice->status }}
                                </span>
                            </td>
                            <td class="py-2 align-middle">
                                <div class="flex flex-wrap gap-2">
                                    <a href="{{ route('admin.invoices.show', $invoice) }}" class="rounded-full bg-slate-800 px-3 py-1 text-[11px] font-medium text-slate-100 hover:bg-slate-700 transition">
                                        View
                                    </a>
                                    @if($invoice->status !== 'cancelled')
                                        <a href="{{ route('admin.invoices.edit', ['invoice' => $invoice, 'return_to' => request()->getRequestUri()]) }}" class="rounded-full bg-indigo-500 px-3 py-1 text-[11px] font-medium text-white hover:bg-indigo-600 transition">
                                            Edit
                                        </a>
                                    @endif
                                    <a href="{{ route('admin.invoices.print', $invoice) }}" class="rounded-full border border-slate-700 bg-slate-950/60 px-3 py-1 text-[11px] font-medium text-slate-200 hover:bg-slate-800 transition">
                                        Print
                                    </a>
                                    @if($invoice->student)
                                        <a href="{{ route('admin.students.statement.create', $invoice->student) }}" class="rounded-full border border-slate-700 bg-slate-950/60 px-3 py-1 text-[11px] font-medium text-slate-200 hover:bg-slate-800 transition">
                                            Statement
                                        </a>
                                    @endif
                                    @if($invoice->balance > 0 && $invoice->status !== 'cancelled')
                                        <a href="{{ route('admin.payments.create', $invoice) }}" class="rounded-full bg-emerald-500 px-3 py-1 text-[11px] font-medium text-white hover:bg-emerald-600 transition">
                                            Record payment
                                        </a>
                                    @endif
                                    @if($invoice->status !== 'cancelled')
                                        <form action="{{ route('admin.invoices.cancel', $invoice) }}" method="POST" class="inline" onsubmit="return confirm('Are you sure you want to cancel this invoice?')">
                                            @csrf
                                            <button type="submit" class="rounded-full bg-amber-500 px-3 py-1 text-[11px] font-medium text-white hover:bg-amber-600 transition">
                                                Cancel
                                            </button>
                                        </form>
                                    @endif
                                    @php
                                        $paidTotal = (float) ($invoice->allocated_paid_sum ?? 0);
                                        $canDelete = $paidTotal <= 0.0001;
                                    @endphp
                                    @if($canDelete)
                                        <button type="button" 
                                                onclick="openDeleteInvoiceModal('{{ route('admin.invoices.destroy', $invoice) }}', '{{ $invoice->number }}', '{{ addslashes(($invoice->student?->first_name ?? '') . ' ' . ($invoice->student?->last_name ?? '')) }}', '{{ number_format($invoice->total_amount, 2) }}', '{{ $invoice->academic_year }} - {{ $invoice->term }}')"
                                                class="rounded-full bg-rose-500/20 border border-rose-500/30 px-3 py-1 text-[11px] font-medium text-rose-300 hover:bg-rose-600 hover:text-white transition">
                                            Delete
                                        </button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>

            <div class="mt-4">
                {{ $invoices->links() }}
            </div>
        @else
            <div class="text-center py-8">
                <p class="text-xs text-slate-400 mb-4">No invoices found yet.</p>
                <a href="{{ route('admin.invoices.create') }}" class="inline-flex items-center rounded-full bg-blue-500 px-4 py-1.5 text-xs font-medium text-white hover:bg-blue-600 transition">
                    Create your first invoice
                </a>
            </div>
        @endif
    </div>

    <!-- Delete Invoice Modal with Audit Reason -->
    <div id="deleteInvoiceModal" class="fixed inset-0 z-50 hidden overflow-y-auto" aria-labelledby="modal-title" role="dialog" aria-modal="true">
        <div class="flex items-center justify-center min-h-screen px-4 pt-4 pb-20 text-center sm:block sm:p-0">
            <!-- Backdrop -->
            <div class="fixed inset-0 bg-slate-950/80 backdrop-blur-sm transition-opacity" onclick="closeDeleteInvoiceModal()"></div>
            <span class="hidden sm:inline-block sm:align-middle sm:h-screen" aria-hidden="true">&#8203;</span>

            <!-- Modal Content -->
            <div class="relative inline-block align-bottom bg-slate-900 border border-slate-800 rounded-2xl text-left overflow-hidden shadow-2xl transform transition-all sm:my-8 sm:align-middle sm:max-w-lg sm:w-full">
                <form id="deleteInvoiceForm" method="POST" action="">
                    @csrf
                    @method('DELETE')
                    <div class="p-6">
                        <div class="flex items-center gap-3 mb-4">
                            <div class="w-10 h-10 rounded-full bg-rose-500/20 border border-rose-500/30 flex items-center justify-center text-rose-400 shrink-0">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path>
                                </svg>
                            </div>
                            <div>
                                <h3 class="text-base font-semibold text-slate-100" id="modal-title">Delete Invoice Permanently</h3>
                                <p class="text-xs text-slate-400">Remove from active listings with recorded audit tracking</p>
                            </div>
                        </div>

                        <!-- Invoice info pill box -->
                        <div class="rounded-xl bg-slate-950/60 border border-slate-800 p-3 mb-4 text-xs space-y-1.5">
                            <div class="flex justify-between">
                                <span class="text-slate-400">Invoice:</span>
                                <span id="modalInvoiceNumber" class="font-mono font-medium text-slate-200">INV-XXXX</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-slate-400">Student:</span>
                                <span id="modalStudentName" class="font-medium text-slate-200">—</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-slate-400">Period:</span>
                                <span id="modalPeriod" class="text-slate-300">—</span>
                            </div>
                            <div class="flex justify-between border-t border-slate-800 pt-1.5">
                                <span class="text-slate-400">Total Billed:</span>
                                <span id="modalAmount" class="font-semibold text-emerald-400">$0.00</span>
                            </div>
                        </div>

                        <div class="mb-4">
                            <label for="deletion_reason" class="block text-xs font-medium text-slate-300 mb-1.5">
                                Reason for Deletion <span class="text-rose-400">*</span>
                            </label>
                            <textarea id="deletion_reason" 
                                      name="deletion_reason" 
                                      rows="3" 
                                      required
                                      placeholder="e.g., Mistakes on dates and fee structure lines during bulk generation, re-invoicing correctly..." 
                                      class="w-full rounded-xl border border-slate-700 bg-slate-950/70 px-3 py-2 text-xs text-slate-100 placeholder-slate-500 focus:border-rose-500 focus:outline-none focus:ring-1 focus:ring-rose-500"></textarea>
                            <p class="text-[11px] text-slate-400 mt-1.5">
                                🔒 This deletion and your reason will be permanently recorded in the audit trail for administrative review and compliance.
                            </p>
                        </div>
                    </div>

                    <div class="bg-slate-950/50 px-6 py-3 border-t border-slate-800 flex justify-end gap-2">
                        <button type="button" 
                                onclick="closeDeleteInvoiceModal()" 
                                class="rounded-full border border-slate-700 bg-slate-800 px-4 py-1.5 text-xs font-medium text-slate-300 hover:bg-slate-700 hover:text-white transition">
                            Cancel
                        </button>
                        <button type="submit" 
                                class="rounded-full bg-rose-600 px-4 py-1.5 text-xs font-medium text-white hover:bg-rose-700 transition">
                            Confirm & Delete Invoice
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- Bulk Delete Confirmation Modal --}}
    <div id="bulkDeleteModal" class="fixed inset-0 z-50 hidden overflow-y-auto" aria-labelledby="bulk-modal-title" role="dialog" aria-modal="true">
        <div class="flex items-center justify-center min-h-screen px-4 pt-4 pb-20 text-center sm:block sm:p-0">
            <div class="fixed inset-0 bg-slate-950/80 backdrop-blur-sm transition-opacity" onclick="closeBulkDeleteModal()"></div>
            <span class="hidden sm:inline-block sm:align-middle sm:h-screen" aria-hidden="true">&#8203;</span>

            <div class="relative inline-block align-bottom bg-slate-900 border border-rose-500/40 rounded-2xl text-left overflow-hidden shadow-2xl transform transition-all sm:my-8 sm:align-middle sm:max-w-lg sm:w-full">
                <div class="p-6">
                    <div class="flex items-center gap-3 mb-3">
                        <div class="w-10 h-10 rounded-full bg-rose-500/20 border border-rose-500/30 flex items-center justify-center text-rose-400 shrink-0">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path>
                            </svg>
                        </div>
                        <div>
                            <h3 class="text-sm font-semibold text-slate-100" id="bulk-modal-title">Bulk Delete Unpaid Invoices</h3>
                            <p id="bulkModalCountText" class="text-xs text-rose-300 mt-0.5">—</p>
                        </div>
                    </div>

                    <div class="rounded-xl border border-slate-800 bg-slate-950/60 p-3 text-[11px] text-slate-300 space-y-1 mb-4">
                        <p>• Permanently deletes the selected <strong>unpaid</strong> invoices and their line items.</p>
                        <p>• Removes all linked <strong>Journal Batches, Journal Entries, Ledger Entries</strong>, and reverses <strong>Account Balances</strong> so your General Ledger stays balanced.</p>
                        <p>• Invoices with any <strong>payments or scholarships</strong> are automatically protected and skipped.</p>
                        <p>• A complete record is saved to the <strong>Audit Trail</strong>.</p>
                    </div>

                    <div class="mb-3">
                        <label for="bulk_deletion_reason" class="block text-xs font-medium text-slate-300 mb-1">
                            Reason for Bulk Deletion <span class="text-rose-400">*</span>
                        </label>
                        <textarea id="bulk_deletion_reason" rows="2" required
                                  placeholder="e.g., Re-invoicing Term 2 with corrected Form 1-2, Form 3-4 Science, and Form 5-6 stream fee structures"
                                  class="w-full rounded-xl border border-slate-700 bg-slate-950/70 px-3 py-2 text-xs text-slate-100 placeholder-slate-500 focus:border-rose-500 focus:outline-none"></textarea>
                    </div>

                    <div class="mb-3">
                        <label for="bulk_confirm_word" class="block text-xs font-medium text-slate-300 mb-1">
                            Type <span class="font-mono font-bold text-rose-400">DELETE</span> to confirm <span class="text-rose-400">*</span>
                        </label>
                        <input id="bulk_confirm_word" type="text" autocomplete="off" placeholder="Type DELETE"
                               class="w-full rounded-xl border border-slate-700 bg-slate-950/70 px-3 py-2 text-xs text-slate-100 placeholder-slate-500 focus:border-rose-500 focus:outline-none">
                    </div>

                    <div id="bulkDeleteProgress" class="hidden rounded-xl border border-slate-800 bg-slate-950/70 p-3 space-y-2 mt-3">
                        <div class="flex items-center justify-between text-[11px]">
                            <span id="bulkProgressLabel" class="text-rose-300 font-medium">Deleting in batches...</span>
                            <span id="bulkProgressStats" class="font-mono text-slate-300">0 / 0</span>
                        </div>
                        <div class="w-full h-2 rounded-full bg-slate-800 overflow-hidden">
                            <div id="bulkProgressBar" class="h-full bg-rose-500 transition-all duration-300" style="width: 0%"></div>
                        </div>
                    </div>

                    <div id="bulkDeleteError" class="hidden mt-3 rounded-lg border border-rose-500/40 bg-rose-500/10 px-3 py-2 text-xs text-rose-200"></div>
                </div>

                <div class="bg-slate-950/50 px-6 py-3 border-t border-slate-800 flex justify-end gap-2">
                    <button type="button" id="bulkCancelBtn" onclick="closeBulkDeleteModal()"
                            class="rounded-full border border-slate-700 bg-slate-800 px-4 py-1.5 text-xs font-medium text-slate-300 hover:bg-slate-700 hover:text-white transition">
                        Cancel
                    </button>
                    <button type="button" id="bulkConfirmBtn" onclick="runBulkDelete()"
                            class="rounded-full bg-rose-600 px-4 py-1.5 text-xs font-semibold text-white hover:bg-rose-500 transition">
                        Confirm &amp; Bulk Delete
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script>
        function openDeleteInvoiceModal(actionUrl, invoiceNumber, studentName, amount, period) {
            const form = document.getElementById('deleteInvoiceForm');
            form.action = actionUrl;
            document.getElementById('modalInvoiceNumber').innerText = invoiceNumber;
            document.getElementById('modalStudentName').innerText = studentName;
            document.getElementById('modalAmount').innerText = '$' + amount;
            document.getElementById('modalPeriod').innerText = period;
            document.getElementById('deletion_reason').value = '';
            document.getElementById('deleteInvoiceModal').classList.remove('hidden');
        }

        function closeDeleteInvoiceModal() {
            document.getElementById('deleteInvoiceModal').classList.add('hidden');
        }

        // Bulk Select & Delete state
        const deletableMatchingTotal = {{ (int) ($deletableMatchingCount ?? 0) }};
        const currentFilters = {!! \Illuminate\Support\Js::from([
            'search' => $search,
            'status' => $status,
            'academic_year' => $academicYear,
            'term' => $term,
            'min_amount' => $minAmount,
            'max_amount' => $maxAmount,
        ]) !!};
        let selectAllMatching = false;
        let bulkDeleteRunning = false;

        function getSelectedRowIds() {
            return Array.from(document.querySelectorAll('.invoice-row-checkbox:checked')).map(cb => Number(cb.value));
        }

        function toggleSelectAllPage(masterCheckbox) {
            selectAllMatching = false;
            document.querySelectorAll('.invoice-row-checkbox').forEach(cb => {
                cb.checked = masterCheckbox.checked;
            });
            updateBulkSelectionUI();
        }

        function toggleSelectAllMatching() {
            selectAllMatching = !selectAllMatching;
            updateBulkSelectionUI();
        }

        function clearBulkSelection() {
            selectAllMatching = false;
            const master = document.getElementById('selectAllPageCheckbox');
            if (master) master.checked = false;
            document.querySelectorAll('.invoice-row-checkbox').forEach(cb => {
                cb.checked = false;
            });
            updateBulkSelectionUI();
        }

        function updateBulkSelectionUI() {
            const allBoxes = Array.from(document.querySelectorAll('.invoice-row-checkbox'));
            const checkedIds = getSelectedRowIds();
            const bar = document.getElementById('bulkDeleteBar');
            const summary = document.getElementById('bulkSelectedSummary');
            const master = document.getElementById('selectAllPageCheckbox');
            const matchBtn = document.getElementById('selectAllMatchingBtn');

            if (checkedIds.length === 0) {
                selectAllMatching = false;
                if (bar) bar.classList.add('hidden');
                if (master) master.checked = false;
                return;
            }

            if (bar) bar.classList.remove('hidden');
            if (master) master.checked = allBoxes.length > 0 && checkedIds.length === allBoxes.length;

            if (selectAllMatching) {
                if (summary) summary.textContent = 'All ' + deletableMatchingTotal.toLocaleString() + ' unpaid invoices matching current filter selected';
                if (matchBtn) {
                    matchBtn.classList.remove('hidden');
                    matchBtn.textContent = 'Switch back to ' + checkedIds.length + ' on this page only';
                }
            } else {
                if (summary) summary.textContent = checkedIds.length.toLocaleString() + ' unpaid invoice(s) selected on this page';
                if (matchBtn) {
                    if (allBoxes.length > 0 && checkedIds.length === allBoxes.length && deletableMatchingTotal > checkedIds.length) {
                        matchBtn.classList.remove('hidden');
                        matchBtn.textContent = 'Select all ' + deletableMatchingTotal.toLocaleString() + ' unpaid invoices matching current filter';
                    } else {
                        matchBtn.classList.add('hidden');
                    }
                }
            }
        }

        function openBulkDeleteModal() {
            const checkedIds = getSelectedRowIds();
            if (!selectAllMatching && checkedIds.length === 0) return;

            const count = selectAllMatching ? deletableMatchingTotal : checkedIds.length;
            const filterBits = [];
            if (currentFilters.academic_year) filterBits.push('Year: ' + currentFilters.academic_year);
            if (currentFilters.term) filterBits.push('Term: ' + currentFilters.term);
            if (currentFilters.status) filterBits.push('Status: ' + currentFilters.status);
            if (currentFilters.min_amount !== null && currentFilters.min_amount !== '') filterBits.push('Min: $' + currentFilters.min_amount);
            if (currentFilters.max_amount !== null && currentFilters.max_amount !== '') filterBits.push('Max: $' + currentFilters.max_amount);
            if (currentFilters.search) filterBits.push('Search: "' + currentFilters.search + '"');

            const scopeLabel = selectAllMatching
                ? 'All ' + count.toLocaleString() + ' unpaid invoice(s)' + (filterBits.length ? ' (' + filterBits.join(', ') + ')' : ' (ALL FILTERS OPEN!)')
                : count.toLocaleString() + ' selected unpaid invoice(s) on this page';

            document.getElementById('bulkModalCountText').textContent = scopeLabel;
            document.getElementById('bulk_deletion_reason').value = '';
            document.getElementById('bulk_confirm_word').value = '';
            document.getElementById('bulkDeleteError').classList.add('hidden');
            document.getElementById('bulkDeleteProgress').classList.add('hidden');
            document.getElementById('bulkConfirmBtn').disabled = false;
            document.getElementById('bulkConfirmBtn').textContent = 'Confirm & Bulk Delete';
            document.getElementById('bulkDeleteModal').classList.remove('hidden');
        }

        function closeBulkDeleteModal() {
            if (bulkDeleteRunning) return;
            document.getElementById('bulkDeleteModal').classList.add('hidden');
        }

        async function runBulkDelete() {
            if (bulkDeleteRunning) return;

            const reason = (document.getElementById('bulk_deletion_reason').value || '').trim();
            const confirmWord = (document.getElementById('bulk_confirm_word').value || '').trim();
            const errBox = document.getElementById('bulkDeleteError');

            if (reason.length < 3) {
                errBox.textContent = 'Please enter a brief reason for bulk deletion (at least 3 characters).';
                errBox.classList.remove('hidden');
                return;
            }
            if (confirmWord !== 'DELETE') {
                errBox.textContent = 'Please type DELETE in all caps to confirm.';
                errBox.classList.remove('hidden');
                return;
            }

            errBox.classList.add('hidden');
            bulkDeleteRunning = true;

            const confirmBtn = document.getElementById('bulkConfirmBtn');
            const cancelBtn = document.getElementById('bulkCancelBtn');
            const progressBox = document.getElementById('bulkDeleteProgress');
            const progressLabel = document.getElementById('bulkProgressLabel');
            const progressStats = document.getElementById('bulkProgressStats');
            const progressBar = document.getElementById('bulkProgressBar');

            confirmBtn.disabled = true;
            cancelBtn.disabled = true;
            confirmBtn.textContent = 'Deleting...';
            progressBox.classList.remove('hidden');

            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            const endpoint = @json(route('admin.invoices.bulk-destroy'));
            let pendingIds = selectAllMatching ? [] : getSelectedRowIds();
            const totalTarget = selectAllMatching ? deletableMatchingTotal : pendingIds.length;
            let totalDeleted = 0;
            let totalAmount = 0;

            try {
                while (true) {
                    const payload = {
                        deletion_reason: reason,
                        select_all_matching: selectAllMatching ? 1 : 0,
                        batch_limit: 50,
                        search: currentFilters.search || '',
                        status: currentFilters.status || '',
                        academic_year: currentFilters.academic_year || '',
                        term: currentFilters.term || '',
                        min_amount: currentFilters.min_amount !== null ? currentFilters.min_amount : '',
                        max_amount: currentFilters.max_amount !== null ? currentFilters.max_amount : '',
                    };

                    if (!selectAllMatching) {
                        if (pendingIds.length === 0) break;
                        payload.invoice_ids = pendingIds.slice(0, 50);
                    }

                    const res = await fetch(endpoint, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrfToken,
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                        credentials: 'same-origin',
                        body: JSON.stringify(payload),
                    });

                    if (!res.ok) {
                        let msg = 'Server returned HTTP ' + res.status;
                        try {
                            const j = await res.json();
                            if (j.message) msg = j.message;
                        } catch (_) {}
                        throw new Error(msg);
                    }

                    const data = await res.json();
                    const batchDeleted = Number(data.deleted || 0);
                    totalDeleted += batchDeleted;
                    totalAmount += Number(data.deleted_amount || 0);

                    if (!selectAllMatching) {
                        const doneSet = new Set((data.deleted_ids || []).map(Number));
                        pendingIds = pendingIds.filter(id => !doneSet.has(Number(id)));
                    }

                    const remaining = selectAllMatching ? Number(data.remaining || 0) : pendingIds.length;
                    const pct = totalTarget > 0 ? Math.min(100, Math.round((totalDeleted / totalTarget) * 100)) : 100;
                    progressBar.style.width = pct + '%';
                    progressStats.textContent = totalDeleted.toLocaleString() + ' / ' + totalTarget.toLocaleString() + ' (' + pct + '%)';
                    progressLabel.textContent = remaining > 0
                        ? 'Deleted ' + totalDeleted.toLocaleString() + ' invoice(s) ($' + totalAmount.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ') — ' + remaining.toLocaleString() + ' remaining...'
                        : 'Done! Deleted ' + totalDeleted.toLocaleString() + ' invoice(s) totaling $' + totalAmount.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + '. Refreshing...';

                    if (remaining <= 0 || batchDeleted === 0) {
                        break;
                    }
                }

                setTimeout(function () {
                    window.location.reload();
                }, 900);
            } catch (err) {
                bulkDeleteRunning = false;
                confirmBtn.disabled = false;
                cancelBtn.disabled = false;
                confirmBtn.textContent = 'Retry Remaining';
                errBox.textContent = 'Bulk delete interrupted after deleting ' + totalDeleted + ' invoice(s): ' + (err && err.message ? err.message : 'Network error');
                errBox.classList.remove('hidden');
            }
        }

        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeDeleteInvoiceModal();
                closeBulkDeleteModal();
            }
        });
    </script>
    </div>
@endsection
