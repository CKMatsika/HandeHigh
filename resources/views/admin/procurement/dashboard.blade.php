@extends('layouts.app')

@section('content')
<div class="space-y-6">
    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
        <div>
            <h1 class="text-2xl font-bold text-slate-50">Procurement & Tender Hub</h1>
            <p class="mt-1 text-sm text-slate-400">{{ $school->name }} · End-to-end procurement lifecycle from RFQ to Purchase Orders & GRN</p>
        </div>
        <div class="flex flex-wrap items-center gap-3">
            <a href="{{ route('admin.dashboard.stores-manager') }}" class="rounded-lg border border-slate-700 bg-slate-800 px-4 py-2.5 text-sm font-semibold text-slate-200 hover:bg-slate-700">
                Stores Manager Desk &rarr;
            </a>
            <a href="{{ route('admin.procurement.rfq.index') }}" class="rounded-lg border border-indigo-700/60 bg-indigo-950/60 px-4 py-2.5 text-sm font-semibold text-indigo-200 hover:bg-indigo-900/60">
                RFQs & Bids
            </a>
            @can('procurement.requisitions.create')
                <a href="{{ route('admin.procurement.requisitions.create') }}" class="rounded-lg bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-indigo-500">
                    + New Requisition
                </a>
            @endcan
        </div>
    </div>

    {{-- Stats Cards --}}
    <div class="grid grid-cols-2 gap-4 xl:grid-cols-6">
        <a href="{{ route('admin.procurement.index', ['status' => ($statusFilter ?? '') === 'submitted' ? null : 'submitted']) }}"
           class="rounded-2xl border {{ ($statusFilter ?? '') === 'submitted' ? 'border-amber-500 bg-amber-950/30' : 'border-slate-800 bg-slate-900/80 hover:border-amber-500/60' }} p-5 transition block">
            <p class="text-xs font-semibold uppercase tracking-wider text-slate-400">Requisitions Pending</p>
            <p class="mt-2 text-2xl font-bold text-amber-300">{{ number_format($stats['awaiting_review']) }}</p>
            <p class="mt-1 text-[11px] text-amber-300/80">{{ ($statusFilter ?? '') === 'submitted' ? 'Showing pending · click to show all' : 'Click to filter pending review →' }}</p>
        </a>
        <div class="rounded-2xl border border-slate-800 bg-slate-900/80 p-5">
            <p class="text-xs font-semibold uppercase tracking-wider text-slate-400">Approved Requisitions</p>
            <p class="mt-2 text-2xl font-bold text-emerald-400">{{ number_format($stats['approved']) }}</p>
            <p class="mt-1 text-[11px] text-slate-500">Ready for RFQ or PO</p>
        </div>
        <div class="rounded-2xl border border-slate-800 bg-slate-900/80 p-5">
            <p class="text-xs font-semibold uppercase tracking-wider text-slate-400">Active RFQs</p>
            <p class="mt-2 text-2xl font-bold text-indigo-400">{{ number_format($stats['open_rfqs'] ?? 0) }}</p>
            <p class="mt-1 text-[11px] text-slate-500">Open for bidding</p>
        </div>
        <div class="rounded-2xl border border-slate-800 bg-slate-900/80 p-5">
            <p class="text-xs font-semibold uppercase tracking-wider text-slate-400">Pending Awards</p>
            <p class="mt-2 text-2xl font-bold text-amber-400">{{ number_format($stats['pending_comparisons'] ?? 0) }}</p>
            <p class="mt-1 text-[11px] text-slate-500">Evaluation submitted</p>
        </div>
        <div class="rounded-2xl border border-slate-800 bg-slate-900/80 p-5">
            <p class="text-xs font-semibold uppercase tracking-wider text-slate-400">Draft POs</p>
            <p class="mt-2 text-2xl font-bold text-slate-200">{{ number_format($stats['draft_orders']) }}</p>
            <p class="mt-1 text-[11px] text-slate-500">Awaiting issue</p>
        </div>
        <div class="rounded-2xl border border-slate-800 bg-slate-900/80 p-5">
            <p class="text-xs font-semibold uppercase tracking-wider text-slate-400">Issued POs</p>
            <p class="mt-2 text-2xl font-bold text-sky-400">{{ number_format($stats['issued_orders']) }}</p>
            <p class="mt-1 text-[11px] text-slate-500">Dispatched to vendor</p>
        </div>
    </div>

    {{-- Requisitions Table --}}
    <section class="overflow-hidden rounded-2xl border border-slate-800 bg-slate-900/80">
        <div class="border-b border-slate-800 px-5 py-4 space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="font-semibold text-slate-100">
                        Department Requisitions
                        @if(! empty($mineOnly))
                            <span class="ml-2 rounded-full bg-indigo-500/20 px-2 py-0.5 text-[11px] font-semibold text-indigo-300">My Requisitions</span>
                        @endif
                        @if(! empty($statusFilter))
                            <span class="ml-2 rounded-full bg-amber-500/20 px-2 py-0.5 text-[11px] font-semibold text-amber-300 capitalize">Status: {{ str_replace('_', ' ', $statusFilter) }}</span>
                        @endif
                    </h2>
                    <p class="text-xs text-slate-400">Track every requisition you created and its live authorization status</p>
                </div>
                <span class="rounded-full bg-slate-800 px-2.5 py-0.5 text-xs text-slate-300">{{ $requisitions->total() }} shown</span>
            </div>
            <div class="flex flex-wrap items-center gap-1.5 text-[11px]">
                <a href="{{ route('admin.procurement.index') }}" class="rounded-full px-3 py-1 font-medium transition {{ empty($statusFilter) && empty($mineOnly) ? 'bg-indigo-600 text-white' : 'border border-slate-700 bg-slate-800/70 text-slate-300 hover:bg-slate-700' }}">All</a>
                <a href="{{ route('admin.procurement.index', ['mine' => 1]) }}" class="rounded-full px-3 py-1 font-medium transition {{ ! empty($mineOnly) && empty($statusFilter) ? 'bg-indigo-600 text-white' : 'border border-indigo-500/40 bg-indigo-950/40 text-indigo-200 hover:bg-indigo-900/50' }}">My Requisitions ({{ $stats['my_requisitions'] ?? 0 }})</a>
                <a href="{{ route('admin.procurement.index', ['status' => 'submitted', 'mine' => ! empty($mineOnly) ? 1 : null]) }}" class="rounded-full px-3 py-1 font-medium transition {{ ($statusFilter ?? '') === 'submitted' ? 'bg-amber-500 text-slate-950 font-semibold' : 'border border-slate-700 bg-slate-800/70 text-amber-300 hover:bg-slate-700' }}">Pending Review</a>
                <a href="{{ route('admin.procurement.index', ['status' => 'approved', 'mine' => ! empty($mineOnly) ? 1 : null]) }}" class="rounded-full px-3 py-1 font-medium transition {{ ($statusFilter ?? '') === 'approved' ? 'bg-emerald-600 text-white' : 'border border-slate-700 bg-slate-800/70 text-emerald-300 hover:bg-slate-700' }}">Approved</a>
                <a href="{{ route('admin.procurement.index', ['status' => 'on_hold', 'mine' => ! empty($mineOnly) ? 1 : null]) }}" class="rounded-full px-3 py-1 font-medium transition {{ ($statusFilter ?? '') === 'on_hold' ? 'bg-amber-600 text-white' : 'border border-slate-700 bg-slate-800/70 text-amber-200 hover:bg-slate-700' }}">On Hold</a>
                <a href="{{ route('admin.procurement.index', ['status' => 'returned', 'mine' => ! empty($mineOnly) ? 1 : null]) }}" class="rounded-full px-3 py-1 font-medium transition {{ ($statusFilter ?? '') === 'returned' ? 'bg-sky-600 text-white' : 'border border-slate-700 bg-slate-800/70 text-sky-300 hover:bg-slate-700' }}">Sent Back</a>
                <a href="{{ route('admin.procurement.index', ['status' => 'declined', 'mine' => ! empty($mineOnly) ? 1 : null]) }}" class="rounded-full px-3 py-1 font-medium transition {{ ($statusFilter ?? '') === 'declined' ? 'bg-rose-600 text-white' : 'border border-slate-700 bg-slate-800/70 text-rose-300 hover:bg-slate-700' }}">Declined</a>
                <a href="{{ route('admin.procurement.index', ['status' => 'draft', 'mine' => ! empty($mineOnly) ? 1 : null]) }}" class="rounded-full px-3 py-1 font-medium transition {{ ($statusFilter ?? '') === 'draft' ? 'bg-slate-600 text-white' : 'border border-slate-700 bg-slate-800/70 text-slate-300 hover:bg-slate-700' }}">Drafts</a>
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-950/60 text-xs uppercase text-slate-400">
                    <tr>
                        <th class="px-5 py-3">Reference</th>
                        <th class="px-5 py-3">Requester</th>
                        <th class="px-5 py-3">Department</th>
                        <th class="px-5 py-3">Needed by</th>
                        <th class="px-5 py-3">Status</th>
                        <th class="px-5 py-3 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-800">
                    @forelse($requisitions as $requisition)
                        <tr class="text-slate-300 hover:bg-slate-800/40">
                            <td class="px-5 py-3 font-mono text-xs font-semibold text-indigo-300">
                                <a href="{{ route('admin.procurement.requisitions.show', $requisition) }}" class="hover:underline">
                                    {{ $requisition->requisition_number }}
                                </a>
                            </td>
                            <td class="px-5 py-3">{{ $requisition->requester->name }}</td>
                            <td class="px-5 py-3">{{ $requisition->department?->name ?? 'General' }}</td>
                            <td class="px-5 py-3">{{ $requisition->needed_by?->format('d M Y') ?? '-' }}</td>
                            <td class="px-5 py-3">
                                @php
                                    [$reqBadge, $reqLabel] = match($requisition->status) {
                                        'approved' => ['bg-emerald-950/60 text-emerald-400 border-emerald-800/60', 'Approved'],
                                        'submitted' => ['bg-amber-950/60 text-amber-300 border-amber-800/60', 'Pending Review'],
                                        'on_hold' => ['bg-amber-950/60 text-amber-200 border-amber-600/60', 'On Hold'],
                                        'returned' => ['bg-sky-950/60 text-sky-300 border-sky-700/60', 'Sent Back'],
                                        'declined', 'rejected' => ['bg-rose-950/60 text-rose-400 border-rose-800/60', 'Declined'],
                                        default => ['bg-slate-800 text-slate-300 border-slate-700', 'Draft'],
                                    };
                                @endphp
                                <span class="rounded-full border px-2.5 py-0.5 text-xs font-semibold {{ $reqBadge }}">
                                    {{ $reqLabel }}
                                </span>
                            </td>
                            <td class="px-5 py-3 text-right">
                                <div class="flex items-center justify-end gap-2">
                                    @if(in_array($requisition->status, ['draft', 'returned'], true) && (int) $requisition->requested_by === (int) auth()->id())
                                        <a href="{{ route('admin.procurement.requisitions.edit', $requisition) }}"
                                           class="rounded bg-sky-600 px-2.5 py-1 text-xs font-semibold text-white hover:bg-sky-500 transition">
                                            {{ $requisition->status === 'returned' ? 'Revise & Resubmit' : 'Edit Draft' }}
                                        </a>
                                    @endif
                                    @can('procurement.approve')
                                        @if(in_array($requisition->status, ['submitted', 'on_hold'], true) && (int) $requisition->requested_by !== (int) auth()->id())
                                            <a href="{{ route('admin.procurement.requisitions.show', $requisition) }}"
                                               class="rounded bg-amber-500 px-2.5 py-1 text-xs font-semibold text-slate-950 hover:bg-amber-400 transition">
                                                Review &amp; Approve
                                            </a>
                                        @endif
                                    @endcan
                                    @if($requisition->status === 'approved' && !$requisition->purchaseOrder)
                                        <a href="{{ route('admin.procurement.requisitions.ai-quotes', $requisition) }}" class="rounded bg-indigo-600 px-2.5 py-1 text-xs font-semibold text-white hover:bg-indigo-500" title="Upload supplier quotes (Photo, PDF, Excel) for AI comparison">
                                            ✨ AI Quotes
                                        </a>
                                        <a href="{{ route('admin.procurement.rfq.create') }}?requisition_id={{ $requisition->id }}" class="rounded bg-indigo-600/80 px-2 py-1 text-xs font-medium text-white hover:bg-indigo-600" title="Invite competitive supplier quotes">
                                            Issue RFQ
                                        </a>
                                        <a href="{{ route('admin.procurement.purchase-orders.create', $requisition) }}" class="rounded bg-slate-800 px-2 py-1 text-xs font-medium text-slate-200 hover:bg-slate-700" title="Direct Purchase Order without tender">
                                            Direct PO
                                        </a>
                                    @endif
                                    <a href="{{ route('admin.procurement.requisitions.show', $requisition) }}" class="text-xs text-indigo-300 hover:text-indigo-200 hover:underline">
                                        View
                                    </a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-5 py-8 text-center text-slate-500">No requisitions found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-slate-800 px-5 py-3">{{ $requisitions->links() }}</div>
    </section>

    {{-- Purchase Orders Table --}}
    <section class="overflow-hidden rounded-2xl border border-slate-800 bg-slate-900/80">
        <div class="border-b border-slate-800 px-5 py-4 flex items-center justify-between">
            <div>
                <h2 class="font-semibold text-slate-100">Recent Purchase Orders</h2>
                <p class="text-xs text-slate-400">Contracts issued to suppliers awaiting delivery & GRN</p>
            </div>
            <a href="{{ route('admin.dashboard.stores-manager') }}" class="text-xs text-indigo-300 hover:underline">Stores Receiving Desk &rarr;</a>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-950/60 text-xs uppercase text-slate-400">
                    <tr>
                        <th class="px-5 py-3">PO Number</th>
                        <th class="px-5 py-3">Supplier</th>
                        <th class="px-5 py-3">Requisition</th>
                        <th class="px-5 py-3">Date</th>
                        <th class="px-5 py-3">Status</th>
                        <th class="px-5 py-3 text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-800">
                    @forelse($purchaseOrders as $purchaseOrder)
                        <tr class="text-slate-300 hover:bg-slate-800/40">
                            <td class="px-5 py-3 font-mono text-xs font-semibold text-indigo-300">
                                <a href="{{ route('admin.procurement.purchase-orders.show', $purchaseOrder) }}" class="hover:underline">
                                    {{ $purchaseOrder->purchase_order_number }}
                                </a>
                            </td>
                            <td class="px-5 py-3 font-medium text-slate-200">{{ $purchaseOrder->vendor->name }}</td>
                            <td class="px-5 py-3 font-mono text-xs text-slate-400">{{ $purchaseOrder->requisition?->requisition_number ?? 'Direct' }}</td>
                            <td class="px-5 py-3">{{ $purchaseOrder->order_date?->format('d M Y') }}</td>
                            <td class="px-5 py-3">
                                @php
                                    $poBadge = match($purchaseOrder->status) {
                                        'issued' => 'bg-sky-950/60 text-sky-400 border-sky-800/60',
                                        'received' => 'bg-emerald-950/60 text-emerald-400 border-emerald-800/60',
                                        'partially_received' => 'bg-amber-950/60 text-amber-400 border-amber-800/60',
                                        default => 'bg-slate-800 text-slate-300 border-slate-700',
                                    };
                                @endphp
                                <span class="rounded-full border px-2.5 py-0.5 text-xs font-semibold capitalize {{ $poBadge }}">
                                    {{ ucfirst($purchaseOrder->status) }}
                                </span>
                            </td>
                            <td class="px-5 py-3 text-right">
                                <div class="flex items-center justify-end gap-2">
                                    @if(in_array($purchaseOrder->status, ['issued', 'partially_received']))
                                        <a href="{{ route('admin.procurement.goods-received-vouchers.create', $purchaseOrder) }}" class="rounded bg-indigo-600 px-2 py-1 text-xs font-medium text-white hover:bg-indigo-500">
                                            Receive Goods (GRN)
                                        </a>
                                    @endif
                                    <a href="{{ route('admin.procurement.purchase-orders.show', $purchaseOrder) }}" class="text-xs text-indigo-300 hover:text-indigo-200 hover:underline">
                                        View
                                    </a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-5 py-8 text-center text-slate-500">No purchase orders created yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
@endsection
