@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-5xl space-y-6">
    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
        <div>
            <a href="{{ route('admin.procurement.index') }}" class="text-xs text-indigo-300 hover:text-indigo-200">&larr; Procurement</a>
            <h1 class="mt-2 text-2xl font-bold text-slate-50">Requisition {{ $requisition->requisition_number }}</h1>
            <p class="mt-1 text-sm text-slate-400">{{ str_replace('_', ' ', ucfirst($requisition->status)) }} · Requested by {{ $requisition->requester->name }}</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @if(in_array($requisition->status, ['draft', 'returned', 'rejected'], true) && (int) $requisition->requested_by === (int) auth()->id())
                <a href="{{ route('admin.procurement.requisitions.edit', $requisition) }}" class="rounded-lg border border-indigo-500/50 bg-indigo-600/20 px-4 py-2.5 text-sm font-semibold text-indigo-200 hover:bg-indigo-600/35">
                    Edit &amp; Revise
                </a>
                <form method="POST" action="{{ route('admin.procurement.requisitions.submit', $requisition) }}">
                    @csrf
                    <button class="rounded-lg bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-indigo-500">
                        {{ $requisition->status === 'returned' ? 'Resubmit for approval' : 'Submit for approval' }}
                    </button>
                </form>
            @endif
            @if($requisition->status === 'approved' && !$requisition->purchaseOrder)
                <a href="{{ route('admin.procurement.requisitions.ai-quotes', $requisition) }}" class="rounded-lg bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-indigo-500">
                    ✨ Upload Quotes (AI Comparison)
                </a>
            @endif
            @can('procurement.purchase-orders.create')
                @if($requisition->status === 'approved' && !$requisition->purchaseOrder)
                    <a href="{{ route('admin.procurement.purchase-orders.create', $requisition) }}" class="rounded-lg bg-emerald-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-emerald-500">Create purchase order</a>
                @endif
            @endcan
        </div>
    </div>

    @if(session('success'))
        <div class="rounded-lg border border-emerald-700 bg-emerald-950/50 px-4 py-3 text-sm text-emerald-200">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="rounded-lg border border-rose-700 bg-rose-950/50 px-4 py-3 text-sm text-rose-200">{{ $errors->first() }}</div>
    @endif

    @if($requisition->status === 'submitted')
        <div class="rounded-xl border border-indigo-500/40 bg-indigo-950/35 px-4 py-3 text-xs text-indigo-200 flex flex-wrap items-center justify-between gap-2">
            <div>
                <strong>Sent for Superior Authorization:</strong> This requisition is now highlighted on the <strong>Headmaster Dashboard</strong>, <strong>Deputy Headmaster Dashboard</strong>, and <strong>Procurement Hub</strong> for review. You will receive a live bell notification as soon as a decision is made.
            </div>
            <span class="rounded-full bg-amber-500/20 border border-amber-500/40 px-2.5 py-0.5 font-semibold text-amber-300 shrink-0">Pending Approval</span>
        </div>
    @elseif($requisition->status === 'approved')
        <div class="rounded-xl border border-emerald-500/40 bg-emerald-950/35 px-4 py-3 text-xs text-emerald-200">
            <strong>Approved → Routed to Procurement Chair (Deputy Headmaster):</strong> This requisition has been authorized and now appears in the Deputy Headmaster's Procurement Chair queue for RFQ or Purchase Order execution.
        </div>
    @elseif($requisition->status === 'on_hold')
        <div class="rounded-xl border border-amber-500/40 bg-amber-950/35 px-4 py-3 text-xs text-amber-200">
            <strong>On Hold:</strong> This requisition has been temporarily paused by an approver. See the note in Approval history below. Superiors may resume and approve, send back, or decline it anytime.
        </div>
    @elseif($requisition->status === 'returned')
        <div class="rounded-xl border border-sky-500/40 bg-sky-950/35 px-4 py-3 text-xs text-sky-200">
            <strong>Sent Back for Review (Action Required):</strong> Please review the comments in Approval history below, click <strong>Edit &amp; Revise</strong> above to make the requested changes, and resubmit for approval.
        </div>
    @elseif(in_array($requisition->status, ['declined', 'rejected'], true))
        <div class="rounded-xl border border-rose-500/40 bg-rose-950/35 px-4 py-3 text-xs text-rose-200">
            <strong>Declined:</strong> This requisition was declined. Review the reason recorded in Approval history below.
        </div>
    @endif

    <section class="grid grid-cols-1 gap-4 rounded-2xl border border-slate-800 bg-slate-900/80 p-5 md:grid-cols-3">
        <div><p class="text-xs uppercase text-slate-500">Department</p><p class="mt-1 text-sm text-slate-200">{{ $requisition->department?->name ?? 'Not specified' }}</p></div>
        <div><p class="text-xs uppercase text-slate-500">Delivery warehouse</p><p class="mt-1 text-sm text-slate-200">{{ $requisition->deliveryWarehouse?->name ?? 'Stores to assign' }}</p></div>
        <div><p class="text-xs uppercase text-slate-500">Needed by</p><p class="mt-1 text-sm text-slate-200">{{ $requisition->needed_by?->format('d M Y') ?? 'Not specified' }}</p></div>
        <div class="md:col-span-3"><p class="text-xs uppercase text-slate-500">Purpose</p><p class="mt-1 whitespace-pre-wrap text-sm text-slate-200">{{ $requisition->purpose }}</p></div>
    </section>

    <section class="overflow-hidden rounded-2xl border border-slate-800 bg-slate-900/80">
        <div class="border-b border-slate-800 px-5 py-4"><h2 class="font-semibold text-slate-100">Requested items</h2></div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-950/60 text-xs uppercase text-slate-400"><tr><th class="px-5 py-3">Item</th><th class="px-5 py-3">Category</th><th class="px-5 py-3">Quantity</th><th class="px-5 py-3">Notes</th></tr></thead>
                <tbody class="divide-y divide-slate-800">
                    @foreach($requisition->items as $line)
                        <tr class="text-slate-300">
                            <td class="px-5 py-3">{{ $line->item->name }} <span class="text-xs text-slate-500">{{ $line->item->code }}</span></td>
                            <td class="px-5 py-3">{{ $line->item->category->name }}</td>
                            <td class="px-5 py-3">{{ number_format((float) $line->quantity, 4) }} {{ $line->item->unit_of_measure }}</td>
                            <td class="px-5 py-3">{{ $line->notes ?: '-' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    @can('procurement.approve')
        @if(in_array($requisition->status, ['submitted', 'on_hold'], true) && (int) $requisition->requested_by !== (int) auth()->id())
            <section class="rounded-2xl border border-amber-700/50 bg-amber-950/20 p-5">
                <h2 class="font-semibold text-amber-100">Superior Authorization Decision</h2>
                <p class="mt-1 text-xs text-slate-400">
                    <strong>Approve</strong> forwards to the Procurement Chair (Deputy Headmaster). <strong>On Hold</strong>, <strong>Send Back for Review</strong>, or <strong>Decline</strong> notifies the creator with your comments (comment required for non-approval actions).
                </p>
                <form method="POST" action="{{ route('admin.procurement.requisitions.review', $requisition) }}" class="mt-4 space-y-3">
                    @csrf
                    <textarea name="comments" rows="2" maxlength="2000" placeholder="Enter approval notes, hold reason, revision instructions, or decline reason…" class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100">{{ old('comments') }}</textarea>
                    <div class="flex flex-wrap gap-2.5">
                        <button name="decision" value="approved" class="rounded-lg bg-emerald-600 px-4 py-2 text-xs font-semibold text-white hover:bg-emerald-500 transition">
                            ✓ Approve (→ Procurement Chair)
                        </button>
                        <button name="decision" value="on_hold" class="rounded-lg border border-amber-500/60 bg-amber-500/20 px-4 py-2 text-xs font-semibold text-amber-200 hover:bg-amber-500/35 transition">
                            ⏸ Put On Hold
                        </button>
                        <button name="decision" value="returned" class="rounded-lg border border-sky-500/60 bg-sky-500/20 px-4 py-2 text-xs font-semibold text-sky-200 hover:bg-sky-500/35 transition">
                            ↩ Send Back for Review
                        </button>
                        <button name="decision" value="declined" class="rounded-lg border border-rose-700 bg-rose-950/50 px-4 py-2 text-xs font-semibold text-rose-200 hover:bg-rose-900/70 transition">
                            ✕ Decline
                        </button>
                    </div>
                </form>
            </section>
        @elseif(in_array($requisition->status, ['submitted', 'on_hold'], true) && (int) $requisition->requested_by === (int) auth()->id())
            <section class="rounded-2xl border border-slate-700/80 bg-slate-900/60 p-4 text-xs text-slate-300">
                <strong class="text-slate-100">Segregation of Duties Active:</strong> Because you created this requisition, the 4 authorization buttons (<strong>Approve</strong>, <strong>Put On Hold</strong>, <strong>Send Back for Review</strong>, and <strong>Decline</strong>) are only displayed when another authorized superior (Headmaster, Deputy Headmaster, Bursar, or another Super-Admin) opens this requisition.
            </section>
        @endif
    @endcan

    <section class="rounded-2xl border border-slate-800 bg-slate-900/80 p-5">
        <h2 class="font-semibold text-slate-100">Approval history</h2>
        <div class="mt-4 space-y-3">
            @forelse($requisition->reviews as $review)
                <div class="border-l-2 {{ $review->decision === 'approved' ? 'border-emerald-500' : 'border-rose-500' }} pl-3">
                    <p class="text-sm text-slate-200">{{ ucfirst(str_replace('_', ' ', $review->decision)) }} by {{ $review->reviewer->name }}</p>
                    <p class="text-xs text-slate-500">{{ $review->reviewed_at->format('d M Y H:i') }}{{ $review->comments ? ' · ' . $review->comments : '' }}</p>
                </div>
            @empty
                <p class="text-sm text-slate-500">No approval decisions recorded.</p>
            @endforelse
        </div>
    </section>

    {{-- Procurement Committee Meeting Minutes (Tracked by Minute Number) --}}
    <section class="rounded-2xl border border-indigo-500/35 bg-slate-900/80 p-5 space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="font-semibold text-slate-100">📋 Procurement Committee Meeting Minutes</h2>
                <p class="text-xs text-slate-400 mt-0.5">Record and attach numbered committee minutes (e.g. <span class="font-mono text-indigo-300">MIN-{{ date('Y') }}-0001</span>) documenting how this procurement decision was deliberated and approved.</p>
            </div>
            <button type="button" onclick="document.getElementById('recordMinuteForm').classList.toggle('hidden')"
                    class="rounded-lg bg-indigo-600 px-3.5 py-2 text-xs font-semibold text-white hover:bg-indigo-500 transition">
                + Record Meeting Minutes
            </button>
        </div>

        {{-- Collapsible Minutes Recording Form --}}
        <form id="recordMinuteForm" method="POST" action="{{ route('admin.procurement.requisitions.minutes.store', $requisition) }}" enctype="multipart/form-data"
              class="{{ $errors->hasAny(['meeting_date', 'meeting_title', 'deliberations', 'resolution', 'attachment']) ? '' : 'hidden' }} rounded-xl border border-slate-700 bg-slate-950/70 p-4 space-y-3 text-xs">
            @csrf
            <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                <div>
                    <label class="block text-slate-300 mb-1 font-medium">Meeting Date *</label>
                    <input type="date" name="meeting_date" value="{{ old('meeting_date', now()->toDateString()) }}" required
                           class="w-full rounded-lg border border-slate-700 bg-slate-900 px-3 py-2 text-slate-100">
                </div>
                <div class="md:col-span-2">
                    <label class="block text-slate-300 mb-1 font-medium">Meeting Title *</label>
                    <input type="text" name="meeting_title" value="{{ old('meeting_title', 'Procurement Committee Deliberation — ' . $requisition->requisition_number) }}" required maxlength="255"
                           class="w-full rounded-lg border border-slate-700 bg-slate-900 px-3 py-2 text-slate-100">
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                <div>
                    <label class="block text-slate-300 mb-1 font-medium">Chairperson</label>
                    <input type="text" name="chairperson" value="{{ old('chairperson', 'Deputy Headmaster (Procurement Chair)') }}" maxlength="150"
                           class="w-full rounded-lg border border-slate-700 bg-slate-900 px-3 py-2 text-slate-100">
                </div>
                <div>
                    <label class="block text-slate-300 mb-1 font-medium">Assigned Officer (RFQ / Quotes Task)</label>
                    <input type="text" name="assigned_officer" value="{{ old('assigned_officer') }}" maxlength="150" placeholder="Team member tasked with collecting quotes"
                           class="w-full rounded-lg border border-slate-700 bg-slate-900 px-3 py-2 text-slate-100">
                </div>
            </div>

            <div>
                <label class="block text-slate-300 mb-1 font-medium">Committee Members Present (Attendees)</label>
                <textarea name="attendees" rows="2" maxlength="2000" placeholder="e.g. Headmaster, Deputy Headmaster (Chair), Bursar, Procurement Officer, Stores Manager"
                          class="w-full rounded-lg border border-slate-700 bg-slate-900 px-3 py-2 text-slate-100">{{ old('attendees') }}</textarea>
            </div>

            <div>
                <label class="block text-slate-300 mb-1 font-medium">Deliberations &amp; Justification *</label>
                <textarea name="deliberations" rows="4" required maxlength="15000" placeholder="Record what the committee discussed: urgency, budget availability, specifications, vendor selection criteria…"
                          class="w-full rounded-lg border border-slate-700 bg-slate-900 px-3 py-2 text-slate-100">{{ old('deliberations') }}</textarea>
            </div>

            <div>
                <label class="block text-slate-300 mb-1 font-medium">Committee Resolution / Decision *</label>
                <textarea name="resolution" rows="2" required maxlength="5000" placeholder="e.g. Resolved to obtain at least 3 competitive quotations and reconvene to review the AI Comparison Schedule."
                          class="w-full rounded-lg border border-slate-700 bg-slate-900 px-3 py-2 text-slate-100">{{ old('resolution') }}</textarea>
            </div>

            <div>
                <label class="block text-slate-300 mb-1 font-medium">Optional Signed Minutes Scan / PDF Attachment</label>
                <input type="file" name="attachment" accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx"
                       class="w-full rounded-lg border border-slate-700 bg-slate-900 px-3 py-2 text-slate-100">
            </div>

            <div class="flex justify-end gap-2 pt-2 border-t border-slate-800">
                <button type="button" onclick="document.getElementById('recordMinuteForm').classList.add('hidden')" class="rounded-lg border border-slate-700 px-3 py-1.5 text-slate-300 hover:bg-slate-800">Cancel</button>
                <button type="submit" class="rounded-lg bg-emerald-600 px-4 py-1.5 font-semibold text-white hover:bg-emerald-500">Save &amp; Assign Minute Number</button>
            </div>
        </form>

        {{-- Attached Minutes List --}}
        <div class="space-y-3">
            @forelse($requisition->meetingMinutes as $minute)
                <div class="rounded-xl border border-slate-800 bg-slate-950/60 p-4 space-y-2 text-xs">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="rounded-md border border-emerald-500/40 bg-emerald-500/15 px-2 py-0.5 font-mono font-bold text-emerald-300">{{ $minute->minute_number }}</span>
                            <strong class="text-slate-100 text-sm">{{ $minute->meeting_title }}</strong>
                            <span class="text-slate-400">· {{ $minute->meeting_date?->format('d M Y') }}</span>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <a href="{{ route('admin.procurement.minutes.show', $minute) }}" target="_blank"
                               class="rounded-lg border border-slate-700 bg-slate-800 px-2.5 py-1 text-[11px] font-semibold text-slate-200 hover:bg-slate-700">
                                🖨 Print Official Minutes
                            </a>
                            @if($minute->attachment_path)
                                <a href="{{ route('admin.procurement.minutes.attachment', $minute) }}"
                                   class="rounded-lg border border-indigo-500/40 bg-indigo-600/20 px-2.5 py-1 text-[11px] font-semibold text-indigo-200 hover:bg-indigo-600/35">
                                    📎 {{ \Illuminate\Support\Str::limit($minute->attachment_name, 22) }}
                                </a>
                            @endif
                            @if((int) $minute->recorded_by === (int) auth()->id() || auth()->user()?->can('procurement.approve'))
                                <form method="POST" action="{{ route('admin.procurement.minutes.destroy', $minute) }}" class="inline" onsubmit="return confirm('Remove minutes {{ $minute->minute_number }}?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="text-[11px] text-rose-400 hover:text-rose-300">Remove</button>
                                </form>
                            @endif
                        </div>
                    </div>
                    <div class="flex flex-wrap gap-x-4 gap-y-1 text-[11px] text-slate-400">
                        @if($minute->chairperson)
                            <span><strong>Chair:</strong> {{ $minute->chairperson }}</span>
                        @endif
                        @if($minute->assigned_officer)
                            <span><strong>Assigned Officer:</strong> {{ $minute->assigned_officer }}</span>
                        @endif
                        <span><strong>Recorded by:</strong> {{ $minute->recorder?->name ?? 'Staff' }}</span>
                    </div>
                    @if($minute->attendees)
                        <div class="text-[11px] text-slate-400"><strong>Attendees:</strong> {{ $minute->attendees }}</div>
                    @endif
                    <div class="text-slate-300 whitespace-pre-line leading-relaxed border-t border-slate-800/80 pt-2">{{ $minute->deliberations }}</div>
                    <div class="rounded-lg border-l-2 border-emerald-500 bg-emerald-950/25 px-3 py-2 text-emerald-200">
                        <strong>Resolution:</strong> {{ $minute->resolution }}
                    </div>
                </div>
            @empty
                <p class="text-xs text-slate-500">No committee meeting minutes attached yet. Click <strong>+ Record Meeting Minutes</strong> above to log the committee deliberation with a tracked Minute Number.</p>
            @endforelse
        </div>
    </section>

    @if($requisition->purchaseOrder)
        <section class="flex flex-col justify-between gap-3 rounded-2xl border border-emerald-800/50 bg-emerald-950/20 p-5 sm:flex-row sm:items-center">
            <div><h2 class="font-semibold text-emerald-100">Purchase order created</h2><p class="mt-1 font-mono text-sm text-emerald-300">{{ $requisition->purchaseOrder->purchase_order_number }} · {{ ucfirst($requisition->purchaseOrder->status) }}</p></div>
            <a href="{{ route('admin.procurement.purchase-orders.show', $requisition->purchaseOrder) }}" class="text-sm font-semibold text-emerald-300 hover:text-emerald-200">View purchase order &rarr;</a>
        </section>
    @endif
</div>
@endsection
