@extends('layouts.app')

@section('content')
<style>
    @media print {
        .no-print { display: none !important; }
        body, .erp-main, .erp-content { background: #ffffff !important; color: #0f172a !important; }
        .print-card { background: #ffffff !important; border-color: #cbd5e1 !important; color: #0f172a !important; box-shadow: none !important; }
        .print-card input, .print-card select { border: none !important; background: transparent !important; color: #0f172a !important; padding: 0 !important; }
    }
</style>

<div class="mx-auto max-w-7xl space-y-6">
    {{-- Header --}}
    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end no-print">
        <div>
            <div class="flex items-center gap-2 text-xs text-indigo-300">
                <a href="{{ route('admin.procurement.requisitions.show', $requisition) }}" class="hover:underline">&larr; Back to Requisition {{ $requisition->requisition_number }}</a>
                <span>·</span>
                <a href="{{ route('admin.procurement.index') }}" class="hover:underline">Procurement Hub</a>
            </div>
            <h1 class="mt-2 text-2xl font-bold text-slate-50">AI Supplier Quote Upload &amp; Provisional Comparison Schedule</h1>
            <p class="mt-1 text-xs text-slate-400">
                Linked to Approved Requisition <strong class="text-indigo-300">{{ $requisition->requisition_number }}</strong> ({{ $requisition->department?->name ?? 'General' }} · {{ $requisition->items->count() }} approved item{{ $requisition->items->count() === 1 ? '' : 's' }}).
                @if($requisition->meetingMinutes->isNotEmpty())
                    · Committee Minutes:
                    @foreach($requisition->meetingMinutes as $mm)
                        <a href="{{ route('admin.procurement.minutes.show', $mm) }}" target="_blank" class="ml-1 inline-flex rounded border border-emerald-500/40 bg-emerald-500/15 px-1.5 py-0.5 font-mono text-[10px] font-bold text-emerald-300 hover:bg-emerald-500/25">{{ $mm->minute_number }}</a>
                    @endforeach
                @endif
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @if(! empty($quotes))
                <button type="button" onclick="window.print()" class="rounded-lg border border-slate-700 bg-slate-800 px-3.5 py-2 text-xs font-semibold text-slate-200 hover:bg-slate-700 transition">
                    🖨 Print / Save PDF
                </button>
                <button type="button" id="shareScheduleBtn" onclick="shareProvisionalSchedule()" class="rounded-lg border border-indigo-500/50 bg-indigo-600/20 px-3.5 py-2 text-xs font-semibold text-indigo-200 hover:bg-indigo-600/35 transition">
                    📤 Share / Copy Summary
                </button>
            @endif
            @if($linkedRfq)
                <a href="{{ route('admin.procurement.rfq.comparison', $linkedRfq) }}" class="rounded-lg border border-emerald-500/50 bg-emerald-600/20 px-3.5 py-2 text-xs font-semibold text-emerald-200 hover:bg-emerald-600/35 transition">
                    Open Linked Official RFQ ({{ $linkedRfq->rfq_number }}) →
                </a>
            @endif
        </div>
    </div>

    {{-- Print-Only Official Header --}}
    <div class="hidden print:block border-b-2 border-slate-900 pb-3 mb-4">
        <div class="text-xs font-bold uppercase tracking-widest">{{ $school->name }}</div>
        <h2 class="text-xl font-bold mt-1">Provisional Supplier Quotation Comparison Schedule</h2>
        <div class="text-xs mt-1">
            Requisition: <strong>{{ $requisition->requisition_number }}</strong> · Department: {{ $requisition->department?->name ?? 'General' }} · Generated: {{ now()->format('d M Y H:i') }}
        </div>
    </div>

    @if(session('success'))
        <div class="rounded-xl border border-emerald-600/50 bg-emerald-950/40 px-4 py-3 text-xs text-emerald-200 no-print">{{ session('success') }}</div>
    @endif
    @if(session('quote_upload_errors') && count(session('quote_upload_errors')) > 0)
        <div class="rounded-xl border border-rose-600/50 bg-rose-950/40 px-4 py-3 text-xs text-rose-200 space-y-1 no-print">
            <div class="font-semibold">Some uploaded files could not be read:</div>
            <ul class="list-disc pl-5">
                @foreach(session('quote_upload_errors') as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Upload Supplier Quotations Card --}}
    <section class="rounded-2xl border border-indigo-500/40 bg-slate-900/80 p-5 space-y-3 no-print">
        <div class="flex flex-wrap items-start justify-between gap-2">
            <div>
                <h2 class="text-sm font-bold text-slate-100">✨ Upload Supplier Quotations (Picture, PDF, Excel, or CSV)</h2>
                <p class="text-xs text-slate-400 mt-0.5">
                    Upload 1 to 10 quotes at once. Gemini AI reads each quote, cross-checks every item &amp; quantity against <strong>{{ $requisition->requisition_number }}</strong>, flags any missing/extra/mismatched items, and ranks suppliers from <strong>Lowest → Highest Total Value</strong>.
                </p>
            </div>
        </div>

        <form method="POST" action="{{ route('admin.procurement.requisitions.ai-quotes.upload', $requisition) }}" enctype="multipart/form-data"
              onsubmit="this.querySelector('button[type=submit]').disabled=true; this.querySelector('button[type=submit]').textContent='Reading & Auditing Quotes with AI…';"
              class="flex flex-wrap items-center gap-3">
            @csrf
            <input type="file" name="quote_files[]" multiple required accept=".jpg,.jpeg,.png,.webp,.pdf,.xlsx,.xls,.csv,.txt"
                   class="flex-1 min-w-[260px] rounded-lg border border-slate-700 bg-slate-950/70 px-3 py-2 text-xs text-slate-100">
            <button type="submit" class="rounded-lg bg-indigo-600 px-4 py-2 text-xs font-semibold text-white hover:bg-indigo-500 transition">
                ✨ Read &amp; Compare Quotes
            </button>
        </form>
        @error('quote_files')<p class="text-xs text-rose-400">{{ $message }}</p>@enderror
        @error('quote_files.*')<p class="text-xs text-rose-400">{{ $message }}</p>@enderror
    </section>

    {{-- Approved Requisition Baseline Summary --}}
    <section class="rounded-2xl border border-slate-800 bg-slate-900/80 p-4 print-card">
        <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
            <h2 class="text-xs font-bold uppercase tracking-wider text-slate-400">Approved Requisition Baseline ({{ $requisition->requisition_number }})</h2>
            <span class="text-xs text-slate-400">Purpose: <strong class="text-slate-200">{{ \Illuminate\Support\Str::limit($requisition->purpose, 90) }}</strong></span>
        </div>
        <div class="flex flex-wrap gap-2 text-xs">
            @foreach($requisition->items as $rItem)
                <span class="rounded-lg border border-slate-700 bg-slate-950/60 px-2.5 py-1 text-slate-200">
                    <strong>{{ $rItem->item?->name }}</strong> · {{ rtrim(rtrim(number_format((float) $rItem->quantity, 4, '.', ''), '0'), '.') }} {{ $rItem->item?->unit_of_measure }}
                </span>
            @endforeach
        </div>
    </section>

    @if(! empty($quotes))
        {{-- Ranked Supplier Overview Cards (Lowest -> Highest Total Value) --}}
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
            @foreach($quotes as $rankIdx => $q)
                @php
                    $isLowest = $rankIdx === 0 && (float) ($q['total_value'] ?? 0) > 0;
                    $hasWarnings = ! empty($q['warnings']);
                @endphp
                <div class="rounded-2xl border {{ $isLowest ? 'border-emerald-500/70 bg-emerald-950/20' : 'border-slate-800 bg-slate-900/80' }} p-4 space-y-2.5 print-card">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <div class="flex flex-wrap items-center gap-1.5">
                                <span class="rounded bg-slate-800 px-1.5 py-0.5 text-[10px] font-bold text-slate-300">#{{ $rankIdx + 1 }}</span>
                                <h3 class="font-bold text-sm text-slate-100">{{ $q['supplier_name'] }}</h3>
                                @if($isLowest)
                                    <span class="rounded bg-emerald-600 px-1.5 py-0.5 text-[10px] font-bold uppercase text-white">Lowest Total</span>
                                @endif
                            </div>
                            <div class="text-[11px] font-mono text-slate-400 mt-0.5">Ref: {{ $q['quote_number'] ?: '—' }} · {{ $q['quote_date'] ?: '' }}</div>
                        </div>
                        <div class="text-right">
                            <div class="text-[10px] uppercase text-slate-400">Total Value</div>
                            <div class="text-lg font-black font-mono {{ $isLowest ? 'text-emerald-400' : 'text-slate-100' }}">
                                {{ $q['currency'] ?? 'USD' }} {{ number_format((float) ($q['total_value'] ?? 0), 2) }}
                            </div>
                        </div>
                    </div>

                    <div class="flex flex-wrap gap-x-3 gap-y-1 text-[11px] text-slate-400 border-t border-slate-800 pt-2">
                        <span>Lead: <strong class="text-slate-200">{{ $q['lead_time_days'] ?? 7 }}d</strong></span>
                        <span>Terms: <strong class="text-slate-200">{{ $q['payment_terms'] ?? 'Standard' }}</strong></span>
                        @if(($q['missing_count'] ?? 0) > 0)
                            <span class="text-rose-400 font-semibold">⚠ {{ $q['missing_count'] }} item(s) missing</span>
                        @else
                            <span class="text-emerald-400 font-semibold">✓ All items quoted</span>
                        @endif
                    </div>

                    @if($hasWarnings)
                        <div class="rounded-lg border border-amber-500/40 bg-amber-950/30 p-2.5 text-[11px] text-amber-200 space-y-1">
                            <div class="font-bold text-amber-300">AI Safeguard Advisories:</div>
                            <ul class="list-disc pl-4 space-y-0.5">
                                @foreach($q['warnings'] as $w)
                                    <li>{{ $w }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                </div>
            @endforeach
        </div>

        {{-- Editable Provisional Comparison Schedule Table --}}
        <form method="POST" action="{{ route('admin.procurement.requisitions.ai-quotes.save', $requisition) }}" id="provisionalScheduleForm" class="rounded-2xl border border-slate-800 bg-slate-900/80 overflow-hidden print-card">
            @csrf
            <div class="border-b border-slate-800 px-5 py-4 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="font-semibold text-slate-100">Editable Provisional Comparison Schedule</h2>
                    <p class="text-xs text-slate-400">Review or edit any supplier figure below — totals recalculate live. Save draft or sync directly into an Official RFQ &amp; Bid Comparison.</p>
                </div>
                <div class="flex flex-wrap items-center gap-2 no-print">
                    <button type="submit" class="rounded-lg border border-indigo-500/50 bg-indigo-600/20 px-3.5 py-1.5 text-xs font-semibold text-indigo-200 hover:bg-indigo-600/35 transition">
                        💾 Save Provisional Edits
                    </button>
                    <button type="submit" name="action" value="clear_all" onclick="return confirm('Clear all provisional quotes for this requisition?')"
                            class="rounded-lg border border-rose-500/40 bg-rose-500/10 px-3 py-1.5 text-xs font-medium text-rose-300 hover:bg-rose-500/20 transition">
                        Clear All
                    </button>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full text-xs text-slate-200">
                    <thead class="bg-slate-950/70 text-[11px] uppercase text-slate-400 border-b border-slate-800">
                        <tr>
                            <th class="px-4 py-3 text-left min-w-[200px]">Approved Item</th>
                            <th class="px-3 py-3 text-right">Req. Qty</th>
                            @foreach($quotes as $q)
                                <th class="px-3 py-3 text-left border-l border-slate-800 min-w-[210px]">
                                    <div class="space-y-1">
                                        <div class="flex items-center justify-between gap-1">
                                            <input type="text" name="quotes[{{ $q['id'] }}][supplier_name]" value="{{ $q['supplier_name'] }}"
                                                   class="w-full rounded border border-slate-700 bg-slate-900 px-2 py-1 text-xs font-bold text-slate-100">
                                            <button type="submit" name="remove_quote_id" value="{{ $q['id'] }}" title="Remove supplier"
                                                    onclick="return confirm('Remove {{ addslashes($q['supplier_name']) }} from schedule?')"
                                                    class="no-print rounded border border-rose-500/30 px-1.5 py-1 text-[10px] text-rose-300 hover:bg-rose-500/20">✕</button>
                                        </div>
                                        <div class="grid grid-cols-2 gap-1">
                                            <input type="text" name="quotes[{{ $q['id'] }}][quote_number]" value="{{ $q['quote_number'] }}" placeholder="Ref #"
                                                   class="rounded border border-slate-800 bg-slate-950/60 px-1.5 py-0.5 text-[10px] text-slate-300">
                                            <input type="number" name="quotes[{{ $q['id'] }}][lead_time_days]" value="{{ $q['lead_time_days'] ?? 7 }}" min="0" title="Lead time (days)"
                                                   class="rounded border border-slate-800 bg-slate-950/60 px-1.5 py-0.5 text-[10px] text-slate-300">
                                        </div>
                                        <input type="hidden" name="quotes[{{ $q['id'] }}][quote_date]" value="{{ $q['quote_date'] ?? now()->toDateString() }}">
                                        <input type="hidden" name="quotes[{{ $q['id'] }}][currency]" value="{{ $q['currency'] ?? 'USD' }}">
                                        <input type="text" name="quotes[{{ $q['id'] }}][payment_terms]" value="{{ $q['payment_terms'] ?? 'Standard' }}" placeholder="Payment terms"
                                               class="w-full rounded border border-slate-800 bg-slate-950/60 px-1.5 py-0.5 text-[10px] text-slate-300">
                                    </div>
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800">
                        @foreach($requisition->items as $reqItem)
                            @php
                                $rid = (int) $reqItem->id;
                                $reqQtyStr = rtrim(rtrim(number_format((float) $reqItem->quantity, 4, '.', ''), '0'), '.');
                            @endphp
                            <tr class="hover:bg-slate-800/30">
                                <td class="px-4 py-3 align-top">
                                    <div class="font-semibold text-slate-100">{{ $reqItem->item?->name }}</div>
                                    <div class="text-[10px] text-slate-400">{{ $reqItem->item?->code }} · {{ $reqItem->item?->unit_of_measure }}</div>
                                </td>
                                <td class="px-3 py-3 text-right align-top font-mono font-semibold text-slate-200">{{ $reqQtyStr }}</td>
                                @foreach($quotes as $q)
                                    @php
                                        $ln = $q['lines'][$rid] ?? ['quoted_qty' => 0, 'unit_price' => 0, 'line_total' => 0, 'match_status' => 'missing_from_quote', 'remarks' => ''];
                                        $st = $ln['match_status'] ?? 'matched';
                                        $cellTone = match($st) {
                                            'missing_from_quote' => 'bg-rose-950/25',
                                            'qty_mismatch', 'spec_difference' => 'bg-amber-950/25',
                                            default => '',
                                        };
                                    @endphp
                                    <td class="px-3 py-2.5 border-l border-slate-800 align-top {{ $cellTone }}">
                                        <div class="grid grid-cols-2 gap-1.5">
                                            <div>
                                                <label class="block text-[9px] text-slate-400">Qty</label>
                                                <input type="number" step="0.0001" min="0"
                                                       name="quotes[{{ $q['id'] }}][lines][{{ $rid }}][quoted_qty]"
                                                       value="{{ $ln['quoted_qty'] }}"
                                                       data-qid="{{ $q['id'] }}"
                                                       class="pq-qty w-full rounded border border-slate-700 bg-slate-950/70 px-1.5 py-1 font-mono text-xs text-slate-100">
                                            </div>
                                            <div>
                                                <label class="block text-[9px] text-slate-400">Unit Price</label>
                                                <input type="number" step="0.01" min="0"
                                                       name="quotes[{{ $q['id'] }}][lines][{{ $rid }}][unit_price]"
                                                       value="{{ number_format((float) $ln['unit_price'], 2, '.', '') }}"
                                                       data-qid="{{ $q['id'] }}"
                                                       class="pq-price w-full rounded border border-slate-700 bg-slate-950/70 px-1.5 py-1 font-mono text-xs text-slate-100">
                                            </div>
                                        </div>
                                        <div class="mt-1 flex items-center justify-between text-[11px]">
                                            <span class="text-slate-400">Line:</span>
                                            <span class="pq-line-total font-mono font-bold text-emerald-300" data-qid="{{ $q['id'] }}">{{ number_format((float) $ln['line_total'], 2) }}</span>
                                        </div>
                                        <input type="text"
                                               name="quotes[{{ $q['id'] }}][lines][{{ $rid }}][remarks]"
                                               value="{{ $ln['remarks'] ?? '' }}"
                                               placeholder="{{ $st === 'missing_from_quote' ? 'Not quoted' : 'Notes/spec…' }}"
                                               class="mt-1 w-full rounded border border-slate-800 bg-slate-950/50 px-1.5 py-0.5 text-[10px] text-slate-300">
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot class="bg-slate-950/80 border-t-2 border-slate-700">
                        <tr>
                            <td colspan="2" class="px-4 py-3 font-bold uppercase text-slate-300">Grand Total Value</td>
                            @foreach($quotes as $q)
                                <td class="px-3 py-3 border-l border-slate-800">
                                    <div class="text-base font-black font-mono text-emerald-400">
                                        {{ $q['currency'] ?? 'USD' }} <span class="pq-grand-total" data-qid="{{ $q['id'] }}">{{ number_format((float) ($q['total_value'] ?? 0), 2) }}</span>
                                    </div>
                                </td>
                            @endforeach
                        </tr>
                    </tfoot>
                </table>
            </div>
        </form>

        {{-- Sync to Official RFQ & Award Decision Bar --}}
        <section class="rounded-2xl border border-emerald-500/40 bg-emerald-950/20 p-5 flex flex-wrap items-center justify-between gap-4 no-print">
            <div>
                <h2 class="text-sm font-bold text-emerald-200">Ready to Finalize &amp; Decide?</h2>
                <p class="text-xs text-slate-300 mt-0.5">
                    Save any edits above first, then click <strong>Sync to Official RFQ &amp; Bid Comparison</strong> to commit these quotes directly to Requisition <strong>{{ $requisition->requisition_number }}</strong> so the committee can select the winning supplier and issue the Purchase Order.
                </p>
            </div>
            <form method="POST" action="{{ route('admin.procurement.requisitions.ai-quotes.sync', $requisition) }}"
                  onsubmit="return confirm('Commit these provisional quotes into an Official RFQ & Bid Comparison Schedule linked to {{ $requisition->requisition_number }}?');">
                @csrf
                <button type="submit" class="rounded-lg bg-emerald-600 px-5 py-2.5 text-xs font-bold text-white hover:bg-emerald-500 transition shadow">
                    ✓ Sync to Official RFQ &amp; Bid Comparison →
                </button>
            </form>
        </section>

        {{-- Print-Only Committee Sign-Off Block --}}
        <div class="hidden print:grid grid-cols-3 gap-8 pt-10 text-xs">
            <div class="border-t border-slate-700 pt-2"><strong>Procurement Chair (Deputy Head)</strong><br>Signature &amp; Date</div>
            <div class="border-t border-slate-700 pt-2"><strong>Bursar / Finance</strong><br>Signature &amp; Date</div>
            <div class="border-t border-slate-700 pt-2"><strong>Headmaster Approval</strong><br>Signature &amp; Date</div>
        </div>
    @else
        <div class="rounded-2xl border border-dashed border-slate-700 bg-slate-900/50 p-10 text-center space-y-2 no-print">
            <p class="text-sm font-semibold text-slate-200">No supplier quotations uploaded yet for {{ $requisition->requisition_number }}</p>
            <p class="text-xs text-slate-400">Upload supplier quotes (Photos, PDFs, Excel, or CSV) above and AI will automatically build your Provisional Comparison Schedule ranked by Total Value.</p>
        </div>
    @endif
</div>

<script>
    (function() {
        function recalcSupplier(qid) {
            var grand = 0;
            document.querySelectorAll('input.pq-qty[data-qid="' + qid + '"]').forEach(function(qtyEl) {
                var td = qtyEl.closest('td');
                if (!td) return;
                var priceEl = td.querySelector('input.pq-price');
                var lineEl = td.querySelector('.pq-line-total');
                var q = parseFloat(qtyEl.value || '0') || 0;
                var p = parseFloat(priceEl ? (priceEl.value || '0') : '0') || 0;
                var t = Math.round(q * p * 100) / 100;
                grand += t;
                if (lineEl) lineEl.textContent = t.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            });
            var gEl = document.querySelector('.pq-grand-total[data-qid="' + qid + '"]');
            if (gEl) gEl.textContent = grand.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        }

        document.addEventListener('input', function(e) {
            if (e.target && (e.target.classList.contains('pq-qty') || e.target.classList.contains('pq-price'))) {
                var qid = e.target.getAttribute('data-qid');
                if (qid) recalcSupplier(qid);
            }
        });
    })();

    function shareProvisionalSchedule() {
        var reqNum = @json($requisition->requisition_number);
        var school = @json($school->name);
        var quotes = @json($quotes);
        var lines = [school + ' — Provisional Comparison Schedule', 'Requisition: ' + reqNum, ''];
        quotes.forEach(function(q, idx) {
            lines.push((idx + 1) + '. ' + q.supplier_name + ' — ' + (q.currency || 'USD') + ' ' + Number(q.total_value || 0).toLocaleString(undefined, { minimumFractionDigits: 2 }) + ' (Lead: ' + (q.lead_time_days || 7) + 'd)');
            if (q.warnings && q.warnings.length) {
                lines.push('   ⚠ ' + q.warnings[0]);
            }
        });
        var text = lines.join('\n');
        if (navigator.share) {
            navigator.share({ title: 'Comparison Schedule — ' + reqNum, text: text }).catch(function() {});
            return;
        }
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(text).then(function() {
                var btn = document.getElementById('shareScheduleBtn');
                if (btn) {
                    btn.textContent = '✓ Schedule Copied!';
                    setTimeout(function() { btn.textContent = '📤 Share / Copy Summary'; }, 2200);
                }
            });
        }
    }
</script>
@endsection
