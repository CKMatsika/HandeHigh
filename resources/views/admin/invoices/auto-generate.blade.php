@extends('layouts.app')

@section('content')
    <div class="flex flex-wrap items-center justify-between gap-3 mb-5">
        <div>
            <h1 class="text-lg font-semibold text-slate-50">Auto-Generate Invoices</h1>
            <p class="text-xs text-slate-400 mt-1">
                Raise all invoices for a term at once — automatically applying Day or Boarding fee structures per student, with a full preview before posting.
            </p>
        </div>
        <div class="flex items-center gap-2">
            <a href="{{ route('admin.invoices.bulk.create') }}"
               class="inline-flex items-center rounded-full border border-slate-700 bg-slate-950/60 px-4 py-1.5 text-xs font-medium text-slate-200 hover:bg-slate-800 transition">
                Bulk Create (By Class)
            </a>
            <a href="{{ route('admin.invoices.index') }}"
               class="inline-flex items-center rounded-full border border-slate-700 bg-slate-950/60 px-4 py-1.5 text-xs font-medium text-slate-200 hover:bg-slate-800 transition">
                ← Back to Invoices
            </a>
        </div>
    </div>

    @if ($errors->any())
        <div class="mb-4 rounded-xl border border-rose-500/40 bg-rose-500/10 px-4 py-3 text-xs text-rose-200">
            <ul class="list-disc pl-4 space-y-1">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if (session('status'))
        <div class="mb-4 rounded-xl border border-emerald-500/40 bg-emerald-500/10 px-4 py-3 text-xs text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

    {{-- Step 1: Configuration & Preview Filter (GET) --}}
    <form method="GET" action="{{ route('admin.invoices.auto-generate') }}" class="rounded-2xl border border-slate-800 bg-slate-900/80 px-5 py-4 mb-5 space-y-4">
        <input type="hidden" name="preview" value="1">

        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-800 pb-3">
            <div>
                <h2 class="text-sm font-semibold text-slate-50">1. Configure Cohort &amp; Target Term</h2>
                <p class="text-[11px] text-slate-400">Adjust the filters below and click <strong>Refresh Preview</strong> to inspect every student before generating.</p>
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="md:col-span-2">
                <label class="block text-[11px] font-medium mb-1 text-slate-300" for="cohort_mode">Cohort Selection Mode</label>
                <select id="cohort_mode" name="cohort_mode"
                        class="w-full rounded-lg border border-slate-700 bg-slate-950/60 px-3 py-2 text-xs text-slate-100">
                    <option value="prior_term_invoiced" {{ $cohortMode === 'prior_term_invoiced' ? 'selected' : '' }}>
                        All Prior-Term Invoiced Students (Paid &amp; Unpaid — Exact Cohort)
                    </option>
                    <option value="prior_term_paid" {{ $cohortMode === 'prior_term_paid' ? 'selected' : '' }}>
                        Prior-Term Paid Rollover (Only Students Who Paid in Previous Term)
                    </option>
                    <option value="all_active" {{ $cohortMode === 'all_active' ? 'selected' : '' }}>
                        All Active Enrolled Students (School-Wide)
                    </option>
                </select>
            </div>

            <div>
                <label class="block text-[11px] font-medium mb-1 text-slate-300" for="target_academic_year">Target Academic Year</label>
                <select id="target_academic_year" name="target_academic_year"
                        class="w-full rounded-lg border border-slate-700 bg-slate-950/60 px-3 py-2 text-xs text-slate-100">
                    @foreach ($academicYears as $yearOption)
                        <option value="{{ $yearOption }}" {{ (string) $targetYear === (string) $yearOption ? 'selected' : '' }}>
                            {{ $yearOption }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-[11px] font-medium mb-1 text-slate-300" for="target_term">Target Term to Invoice</label>
                <select id="target_term" name="target_term"
                        class="w-full rounded-lg border border-slate-700 bg-slate-950/60 px-3 py-2 text-xs text-slate-100">
                    @foreach ($terms as $termOption)
                        <option value="{{ $termOption }}" {{ $targetTerm === $termOption ? 'selected' : '' }}>
                            {{ $termOption }}
                        </option>
                    @endforeach
                </select>
            </div>
        </div>

        <div id="prior-term-fields" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 {{ in_array($cohortMode, ['prior_term_paid', 'prior_term_invoiced'], true) ? '' : 'hidden' }}">
            <div>
                <label class="block text-[11px] font-medium mb-1 text-sky-300" for="source_academic_year">Check Previous Year</label>
                <select id="source_academic_year" name="source_academic_year"
                        class="w-full rounded-lg border border-sky-500/40 bg-slate-950/60 px-3 py-2 text-xs text-slate-100">
                    @foreach ($academicYears as $yearOption)
                        <option value="{{ $yearOption }}" {{ (string) $sourceYear === (string) $yearOption ? 'selected' : '' }}>
                            {{ $yearOption }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-[11px] font-medium mb-1 text-sky-300" for="source_term">Check Previous Term (Source Cohort)</label>
                <select id="source_term" name="source_term"
                        class="w-full rounded-lg border border-sky-500/40 bg-slate-950/60 px-3 py-2 text-xs text-slate-100">
                    @foreach ($terms as $termOption)
                        <option value="{{ $termOption }}" {{ $sourceTerm === $termOption ? 'selected' : '' }}>
                            {{ $termOption }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-[11px] font-medium mb-1 text-slate-300" for="generation_date">Invoice Issue Date</label>
                <input type="date" id="generation_date" name="generation_date" required
                       value="{{ $generationDate }}"
                       class="w-full rounded-lg border border-slate-700 bg-slate-950/60 px-3 py-2 text-xs text-slate-100">
            </div>

            <div>
                <label class="block text-[11px] font-medium mb-1 text-slate-300" for="due_date">Invoice Due Date</label>
                <input type="date" id="due_date" name="due_date"
                       value="{{ $dueDate }}"
                       class="w-full rounded-lg border border-slate-700 bg-slate-950/60 px-3 py-2 text-xs text-slate-100">
            </div>
        </div>

        <div id="legacy-date-fields" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 {{ in_array($cohortMode, ['prior_term_paid', 'prior_term_invoiced'], true) ? 'hidden' : '' }}">
            <div>
                <label class="block text-[11px] font-medium mb-1 text-slate-300" for="generation_date_legacy">Invoice Issue Date</label>
                <input type="date" id="generation_date_legacy" name="generation_date"
                       value="{{ $generationDate }}" {{ in_array($cohortMode, ['prior_term_paid', 'prior_term_invoiced'], true) ? 'disabled' : '' }}
                       class="w-full rounded-lg border border-slate-700 bg-slate-950/60 px-3 py-2 text-xs text-slate-100">
            </div>

            <div>
                <label class="block text-[11px] font-medium mb-1 text-slate-300" for="due_date_legacy">Invoice Due Date</label>
                <input type="date" id="due_date_legacy" name="due_date"
                       value="{{ $dueDate }}" {{ in_array($cohortMode, ['prior_term_paid', 'prior_term_invoiced'], true) ? 'disabled' : '' }}
                       class="w-full rounded-lg border border-slate-700 bg-slate-950/60 px-3 py-2 text-xs text-slate-100">
            </div>
        </div>

        <div class="rounded-xl border border-indigo-500/30 bg-indigo-950/20 px-4 py-3 space-y-3">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 items-center">
                <div>
                    <label class="block text-[11px] font-medium mb-1 text-indigo-300" for="pricing_mode">Fee Pricing Mode</label>
                    <select id="pricing_mode" name="pricing_mode"
                            class="w-full rounded-lg border border-indigo-500/40 bg-slate-950/70 px-3 py-2 text-xs text-slate-100">
                        <option value="carry_forward_all" {{ $pricingMode === 'carry_forward_all' ? 'selected' : '' }}>
                            Exact Carry-Forward All Forms (Copy {{ $sourceTerm }} Invoice 1:1 — No Changes)
                        </option>
                        <option value="hybrid_carry_forward" {{ $pricingMode === 'hybrid_carry_forward' ? 'selected' : '' }}>
                            Hybrid Carry-Forward (Copy {{ $sourceTerm }} exact fees for selected forms; use {{ $targetTerm }} schedule for others)
                        </option>
                        <option value="term_schedule_only" {{ $pricingMode === 'term_schedule_only' ? 'selected' : '' }}>
                            Use {{ $targetTerm }} Fee Structures Only (All Forms)
                        </option>
                    </select>
                </div>

                <div id="carry-forward-forms-box" class="{{ $pricingMode === 'hybrid_carry_forward' ? '' : 'hidden' }}">
                    <div class="text-[11px] font-medium text-indigo-300 mb-1.5">
                        Forms to Carry Forward Exact {{ $sourceTerm }} Invoice (e.g. Form 3, 4 &amp; 6):
                    </div>
                    <div class="flex flex-wrap gap-3 text-xs text-slate-200">
                        @foreach ($allCarryForwardFormOptions as $formOpt)
                            <label class="inline-flex items-center gap-1.5 cursor-pointer">
                                <input type="checkbox" name="carry_forward_forms[]" value="{{ $formOpt }}"
                                       {{ in_array($formOpt, $carryForwardForms, true) ? 'checked' : '' }}
                                       class="rounded border-indigo-500/50 bg-slate-900 text-indigo-500">
                                <span>{{ $formOpt === 'Form 5' ? 'Form 5 (L6)' : ($formOpt === 'Form 6' ? 'Form 6 (U6)' : $formOpt) }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-4 pt-2 border-t border-slate-800">
            <div class="flex flex-wrap items-center gap-5 text-xs text-slate-300">
                <label class="inline-flex items-center gap-2 cursor-pointer">
                    <input type="checkbox" name="include_boarding" value="1" {{ $includeBoarding ? 'checked' : '' }}
                           class="rounded border-slate-600 bg-slate-800 text-indigo-500">
                    <span>Apply Boarding fees for Boarders</span>
                </label>
                <label class="inline-flex items-center gap-2 cursor-pointer">
                    <input type="checkbox" name="include_transport" value="1" {{ $includeTransport ? 'checked' : '' }}
                           class="rounded border-slate-600 bg-slate-800 text-indigo-500">
                    <span>Apply Transport fees where registered</span>
                </label>
                <label class="inline-flex items-center gap-2 cursor-pointer">
                    <input type="checkbox" name="include_optional_fees" value="1" {{ $includeOptional ? 'checked' : '' }}
                           class="rounded border-slate-600 bg-slate-800 text-indigo-500">
                    <span>Include Optional fees</span>
                </label>
            </div>

            <button type="submit"
                    class="rounded-full bg-sky-600 px-5 py-2 text-xs font-medium text-white hover:bg-sky-500 transition">
                Refresh Preview
            </button>
        </div>
    </form>

    {{-- Warning if Target Term Fee Structures are missing --}}
    @if ($feeStructures->isEmpty())
        <div class="mb-5 rounded-2xl border border-amber-500/40 bg-amber-500/10 px-5 py-4 flex flex-wrap items-center justify-between gap-3">
            <div class="text-xs text-amber-200 space-y-1">
                <p class="font-semibold text-sm text-amber-100">
                    No Fee Structures found for {{ $targetYear }} — {{ $targetTerm }}
                </p>
                <p>
                    Please set up your <strong>{{ $targetTerm }} Day</strong> and <strong>{{ $targetTerm }} Boarding</strong> fee structures first so Auto-Generate knows what fees to bill each student.
                </p>
            </div>
            <a href="{{ route('admin.fees.index', ['academic_year' => $targetYear, 'term' => $targetTerm]) }}"
               class="inline-flex items-center rounded-full bg-amber-500 px-4 py-2 text-xs font-semibold text-slate-950 hover:bg-amber-400 transition">
                Configure {{ $targetTerm }} Fee Structures →
            </a>
        </div>
    @endif

    {{-- Summary KPI Cards --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-5">
        <div class="rounded-xl border border-emerald-500/30 bg-slate-900/80 px-4 py-3.5">
            <div class="text-[11px] uppercase tracking-wider text-slate-400">Ready to Invoice ({{ $targetTerm }})</div>
            <div class="text-2xl font-bold text-emerald-400 mt-1">{{ number_format($summary['ready_count']) }}</div>
            <div class="text-[11px] text-slate-400 mt-1">
                Day: <strong class="text-slate-200">{{ number_format($summary['ready_day']) }}</strong> ·
                Boarding: <strong class="text-slate-200">{{ number_format($summary['ready_boarders']) }}</strong>
            </div>
        </div>

        <div class="rounded-xl border border-sky-500/30 bg-slate-900/80 px-4 py-3.5">
            <div class="text-[11px] uppercase tracking-wider text-slate-400">Estimated Batch Total</div>
            <div class="text-2xl font-bold text-sky-400 mt-1">${{ number_format($summary['estimated_total'], 2) }}</div>
            <div class="text-[11px] text-slate-400 mt-1">
                Carry-Forward: <strong class="text-indigo-300">{{ number_format($summary['carry_forward_count'] ?? 0) }}</strong> ·
                {{ $targetTerm }} Schedule: <strong class="text-emerald-300">{{ number_format($summary['schedule_count'] ?? 0) }}</strong>
            </div>
        </div>

        <div class="rounded-xl border border-slate-700 bg-slate-900/80 px-4 py-3.5">
            <div class="text-[11px] uppercase tracking-wider text-slate-400">Already Invoiced (Skipped)</div>
            <div class="text-2xl font-bold text-slate-200 mt-1">{{ number_format($summary['already_invoiced_count']) }}</div>
            <div class="text-[11px] text-slate-400 mt-1">Protected against duplicates</div>
        </div>

        @if ($cohortMode === 'prior_term_paid')
            <div class="rounded-xl border border-amber-500/30 bg-slate-900/80 px-4 py-3.5">
                <div class="text-[11px] uppercase tracking-wider text-slate-400">Excluded ({{ $sourceTerm }} $0 Paid)</div>
                <div class="text-2xl font-bold text-amber-400 mt-1">{{ number_format($summary['excluded_unpaid_count']) }}</div>
                <div class="text-[11px] text-slate-400 mt-1">
                    Invoiced in {{ $sourceTerm }} with no payment yet
                </div>
            </div>
        @else
            <div class="rounded-xl border border-rose-500/30 bg-slate-900/80 px-4 py-3.5">
                <div class="text-[11px] uppercase tracking-wider text-slate-400">Missing Matching Fee</div>
                <div class="text-2xl font-bold text-rose-400 mt-1">{{ number_format($summary['missing_fee_count']) }}</div>
                <div class="text-[11px] text-slate-400 mt-1">No matching {{ $targetTerm }} fee rule</div>
            </div>
        @endif
    </div>

    @if ($summary['missing_fee_count'] > 0 && $feeStructures->isNotEmpty())
        <div class="mb-5 rounded-xl border border-rose-500/40 bg-rose-500/10 px-4 py-3 text-xs text-rose-200">
            <strong>{{ $summary['missing_fee_count'] }}</strong> eligible student(s) had no matching <strong>{{ $targetTerm }}</strong> fee structure for their grade/residency and were skipped. Check your Fee Structure grade &amp; residency settings under
            <a href="{{ route('admin.fees.index', ['academic_year' => $targetYear, 'term' => $targetTerm]) }}" class="underline font-medium text-rose-100">Finance → Fee Structure</a>.
        </div>
    @endif

    {{-- Step 2: Confirm & Execute POST Form --}}
    <div class="rounded-2xl border border-slate-800 bg-slate-900/80 overflow-hidden mb-5">
        <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-4 border-b border-slate-800">
            <div>
                <h2 class="text-sm font-semibold text-slate-50">
                    2. Ready to Invoice for {{ $targetYear }} {{ $targetTerm }} ({{ number_format($summary['ready_count']) }})
                </h2>
                <p class="text-[11px] text-slate-400 mt-0.5">
                    @if ($cohortMode === 'prior_term_paid')
                        Showing active students invoiced in <strong>{{ $sourceYear }} {{ $sourceTerm }}</strong> with a payment recorded (including partial payments), matched to their <strong>{{ $targetTerm }}</strong> Day or Boarding fee structure.
                    @else
                        Showing all active enrolled students matched to their <strong>{{ $targetTerm }}</strong> Day or Boarding fee structure.
                    @endif
                </p>
            </div>

            <form id="auto-generate-post-form" method="POST" action="{{ route('admin.invoices.process-auto-generate') }}">
                @csrf
                <input type="hidden" name="cohort_mode" value="{{ $cohortMode }}">
                <input type="hidden" name="pricing_mode" value="{{ $pricingMode }}">
                @foreach ($carryForwardForms as $cfForm)
                    <input type="hidden" name="carry_forward_forms[]" value="{{ $cfForm }}">
                @endforeach
                <input type="hidden" name="target_academic_year" value="{{ $targetYear }}">
                <input type="hidden" name="target_term" value="{{ $targetTerm }}">
                <input type="hidden" name="source_academic_year" value="{{ $sourceYear }}">
                <input type="hidden" name="source_term" value="{{ $sourceTerm }}">
                <input type="hidden" id="post_generation_date" name="generation_date" value="{{ $generationDate }}">
                <input type="hidden" id="post_due_date" name="due_date" value="{{ $dueDate }}">
                <input type="hidden" name="include_boarding" value="{{ $includeBoarding ? '1' : '0' }}">
                <input type="hidden" name="include_transport" value="{{ $includeTransport ? '1' : '0' }}">
                <input type="hidden" name="include_optional_fees" value="{{ $includeOptional ? '1' : '0' }}">
                <input type="hidden" name="batch_limit" value="25">

                <div class="flex flex-wrap items-center gap-3">
                    <span id="post-dates-badge" class="inline-flex items-center rounded-full border border-sky-500/30 bg-sky-500/10 px-3 py-1 text-[11px] font-medium text-sky-200">
                        Issue: {{ $generationDate }} · Due: {{ $dueDate ?: 'None' }}
                    </span>
                    <button id="auto-generate-submit-btn" type="submit"
                            {{ $summary['ready_count'] === 0 ? 'disabled' : '' }}
                            class="rounded-full px-6 py-2 text-xs font-semibold transition {{ $summary['ready_count'] > 0 ? 'bg-emerald-500 text-white hover:bg-emerald-400' : 'bg-slate-800 text-slate-500 cursor-not-allowed' }}">
                        Generate {{ number_format($summary['ready_count']) }} {{ $targetTerm }} Invoice(s) Now
                    </button>
                </div>
            </form>
        </div>

        {{-- Live Chunked Progress Panel (prevents 504 gateway timeouts on large batches) --}}
        <div id="auto-generate-progress" class="hidden px-5 py-4 border-b border-slate-800 bg-slate-950/70 space-y-2.5">
            <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                <span id="auto-generate-progress-label" class="font-medium text-emerald-300">
                    Starting invoice generation...
                </span>
                <span id="auto-generate-progress-stats" class="font-mono text-slate-300">
                    0 / {{ $summary['ready_count'] }} (0%)
                </span>
            </div>
            <div class="w-full h-2.5 rounded-full bg-slate-800 overflow-hidden">
                <div id="auto-generate-progress-bar" class="h-full bg-emerald-500 transition-all duration-300" style="width: 0%"></div>
            </div>
            <div id="auto-generate-progress-note" class="text-[11px] text-slate-400">
                Processing directly in fast lock-free batches of 25 students per request (with automatic retry on network hiccups). Please keep this tab open until complete.
            </div>
            <div id="auto-generate-progress-errors" class="hidden rounded-lg border border-rose-500/40 bg-rose-500/10 px-3 py-2 text-[11px] text-rose-200"></div>
        </div>

        @if (empty($readyRows))
            <div class="px-5 py-8 text-center text-xs text-slate-400">
                No students are currently ready to invoice for <strong>{{ $targetYear }} {{ $targetTerm }}</strong> under the selected settings.
            </div>
        @else
            <div class="overflow-x-auto max-h-[540px] overflow-y-auto">
                <table class="min-w-full divide-y divide-slate-800 text-xs">
                    <thead class="bg-slate-950/90 sticky top-0 z-10 text-[11px] uppercase tracking-wider text-slate-400">
                        <tr>
                            <th class="px-4 py-2.5 text-left">#</th>
                            <th class="px-4 py-2.5 text-left">Student</th>
                            <th class="px-4 py-2.5 text-left">Grade / Class</th>
                            <th class="px-4 py-2.5 text-left">Residency</th>
                            @if (in_array($cohortMode, ['prior_term_paid', 'prior_term_invoiced'], true))
                                <th class="px-4 py-2.5 text-right">{{ $sourceTerm }} Invoiced</th>
                                <th class="px-4 py-2.5 text-right">{{ $sourceTerm }} Paid</th>
                                <th class="px-4 py-2.5 text-right">{{ $sourceTerm }} Balance</th>
                            @endif
                            <th class="px-4 py-2.5 text-left">{{ $targetTerm }} Fees Applied</th>
                            <th class="px-4 py-2.5 text-right">{{ $targetTerm }} Total</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/70 text-slate-200">
                        @foreach ($readyRows as $idx => $row)
                            <tr class="hover:bg-slate-800/40">
                                <td class="px-4 py-2 text-slate-500">{{ $idx + 1 }}</td>
                                <td class="px-4 py-2">
                                    <div class="font-medium text-slate-100">
                                        {{ $row['student']->last_name }}, {{ $row['student']->first_name }}
                                    </div>
                                    <div class="text-[11px] text-slate-400">{{ $row['student']->admission_number ?? 'No Adm #' }}</div>
                                </td>
                                <td class="px-4 py-2">
                                    <div>{{ $row['grade'] }}</div>
                                    <div class="text-[11px] text-slate-400">{{ $row['class_name'] }}</div>
                                </td>
                                <td class="px-4 py-2">
                                    @if ($row['is_boarder'])
                                        <span class="inline-flex items-center rounded-full bg-indigo-500/20 border border-indigo-400/30 px-2.5 py-0.5 text-[11px] font-medium text-indigo-300">
                                            Boarding
                                        </span>
                                    @else
                                        <span class="inline-flex items-center rounded-full bg-emerald-500/15 border border-emerald-400/30 px-2.5 py-0.5 text-[11px] font-medium text-emerald-300">
                                            Day
                                        </span>
                                    @endif
                                </td>
                                @if (in_array($cohortMode, ['prior_term_paid', 'prior_term_invoiced'], true))
                                    <td class="px-4 py-2 text-right font-mono">${{ number_format($row['source_invoiced'], 2) }}</td>
                                    <td class="px-4 py-2 text-right font-mono text-emerald-400">${{ number_format($row['source_paid'], 2) }}</td>
                                    <td class="px-4 py-2 text-right font-mono {{ $row['source_balance'] > 0.005 ? 'text-amber-300' : 'text-slate-400' }}">
                                        ${{ number_format($row['source_balance'], 2) }}
                                    </td>
                                @endif
                                <td class="px-4 py-2">
                                    <div class="mb-1">
                                        @if (($row['pricing_source'] ?? 'term_schedule') === 'carry_forward')
                                            <span class="inline-flex items-center rounded-full bg-indigo-500/15 border border-indigo-400/30 px-2 py-0.5 text-[10px] font-medium text-indigo-300">
                                                Carry-Forward ({{ $sourceTerm }})
                                            </span>
                                        @else
                                            <span class="inline-flex items-center rounded-full bg-emerald-500/15 border border-emerald-400/30 px-2 py-0.5 text-[10px] font-medium text-emerald-300">
                                                {{ $targetTerm }} Schedule
                                            </span>
                                        @endif
                                    </div>
                                    <div class="flex flex-wrap gap-1">
                                        @foreach ($row['line_items'] as $feeItem)
                                            <span class="inline-flex items-center rounded bg-slate-800 px-2 py-0.5 text-[11px] text-slate-300">
                                                {{ $feeItem['label'] }} (${{ number_format((float) $feeItem['line_total'], 2) }})
                                            </span>
                                        @endforeach
                                    </div>
                                </td>
                                <td class="px-4 py-2 text-right font-mono font-semibold text-sky-300">
                                    ${{ number_format($row['total_amount'], 2) }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    {{-- Collapsible Excluded (Source Term $0 Paid) list for transparency --}}
    @if ($cohortMode === 'prior_term_paid' && !empty($excludedUnpaidRows))
        <details class="rounded-2xl border border-amber-500/30 bg-slate-900/70 mb-5 overflow-hidden">
            <summary class="cursor-pointer px-5 py-3.5 text-xs font-semibold text-amber-300 hover:bg-slate-800/50 select-none">
                View Excluded Students — Invoiced in {{ $sourceYear }} {{ $sourceTerm }} with $0.00 Paid ({{ number_format(count($excludedUnpaidRows)) }})
            </summary>
            <div class="overflow-x-auto max-h-[380px] overflow-y-auto border-t border-slate-800">
                <table class="min-w-full divide-y divide-slate-800 text-xs">
                    <thead class="bg-slate-950/90 sticky top-0 text-[11px] uppercase tracking-wider text-slate-400">
                        <tr>
                            <th class="px-4 py-2 text-left">Student</th>
                            <th class="px-4 py-2 text-left">Grade / Class</th>
                            <th class="px-4 py-2 text-left">Residency</th>
                            <th class="px-4 py-2 text-right">{{ $sourceTerm }} Invoiced</th>
                            <th class="px-4 py-2 text-right">{{ $sourceTerm }} Paid</th>
                            <th class="px-4 py-2 text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/70 text-slate-300">
                        @foreach ($excludedUnpaidRows as $ex)
                            <tr class="hover:bg-slate-800/30">
                                <td class="px-4 py-2 font-medium text-slate-100">
                                    {{ $ex['student']->last_name }}, {{ $ex['student']->first_name }}
                                    <span class="text-[11px] text-slate-500 ml-1">{{ $ex['student']->admission_number ?? '' }}</span>
                                </td>
                                <td class="px-4 py-2">{{ $ex['grade'] }} · {{ $ex['class_name'] }}</td>
                                <td class="px-4 py-2">{{ $ex['is_boarder'] ? 'Boarding' : 'Day' }}</td>
                                <td class="px-4 py-2 text-right font-mono">${{ number_format($ex['source_invoiced'], 2) }}</td>
                                <td class="px-4 py-2 text-right font-mono text-rose-400">$0.00</td>
                                <td class="px-4 py-2 text-right">
                                    <a href="{{ route('admin.invoices.create', ['student_id' => $ex['student']->id]) }}"
                                       class="text-sky-400 hover:text-sky-300 underline">
                                        Invoice Individually
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </details>
    @endif

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const modeEl = document.getElementById('cohort_mode');
            const priorFields = document.getElementById('prior-term-fields');
            const legacyFields = document.getElementById('legacy-date-fields');
            const targetTermEl = document.getElementById('target_term');
            const sourceTermEl = document.getElementById('source_term');

            function syncModeVisibility() {
                const isPrior = modeEl && (modeEl.value === 'prior_term_paid' || modeEl.value === 'prior_term_invoiced');
                if (priorFields) {
                    priorFields.classList.toggle('hidden', !isPrior);
                    priorFields.querySelectorAll('input, select').forEach(function (el) {
                        el.disabled = !isPrior;
                    });
                }
                if (legacyFields) {
                    legacyFields.classList.toggle('hidden', isPrior);
                    legacyFields.querySelectorAll('input, select').forEach(function (el) {
                        el.disabled = isPrior;
                    });
                }
            }

            if (modeEl) {
                modeEl.addEventListener('change', syncModeVisibility);
                syncModeVisibility();
            }

            const pricingModeEl = document.getElementById('pricing_mode');
            const carryForwardBox = document.getElementById('carry-forward-forms-box');
            if (pricingModeEl && carryForwardBox) {
                pricingModeEl.addEventListener('change', function () {
                    carryForwardBox.classList.toggle('hidden', pricingModeEl.value !== 'hybrid_carry_forward');
                });
            }

            if (targetTermEl && sourceTermEl) {
                targetTermEl.addEventListener('change', function () {
                    if (targetTermEl.value === 'Term 2') {
                        sourceTermEl.value = 'Term 1';
                    } else if (targetTermEl.value === 'Term 3') {
                        sourceTermEl.value = 'Term 2';
                    }
                });
            }

            // Keep POST hidden dates strictly synced with whichever visible date pickers are active
            const postGenDateEl = document.getElementById('post_generation_date');
            const postDueDateEl = document.getElementById('post_due_date');
            const postDatesBadge = document.getElementById('post-dates-badge');
            const genDatePrimary = document.getElementById('generation_date');
            const dueDatePrimary = document.getElementById('due_date');
            const genDateLegacy = document.getElementById('generation_date_legacy');
            const dueDateLegacy = document.getElementById('due_date_legacy');

            function syncSelectedDatesToPostForm() {
                const isPrior = modeEl && (modeEl.value === 'prior_term_paid' || modeEl.value === 'prior_term_invoiced');
                const activeGen = isPrior ? genDatePrimary : genDateLegacy;
                const activeDue = isPrior ? dueDatePrimary : dueDateLegacy;
                const genVal = activeGen && activeGen.value ? activeGen.value : (postGenDateEl ? postGenDateEl.value : '');
                const dueVal = activeDue ? activeDue.value : (postDueDateEl ? postDueDateEl.value : '');

                if (postGenDateEl && genVal) postGenDateEl.value = genVal;
                if (postDueDateEl) postDueDateEl.value = dueVal;
                if (genDatePrimary && genVal && genDatePrimary.value !== genVal) genDatePrimary.value = genVal;
                if (genDateLegacy && genVal && genDateLegacy.value !== genVal) genDateLegacy.value = genVal;
                if (dueDatePrimary && dueDatePrimary.value !== dueVal) dueDatePrimary.value = dueVal;
                if (dueDateLegacy && dueDateLegacy.value !== dueVal) dueDateLegacy.value = dueVal;

                if (postDatesBadge) {
                    postDatesBadge.textContent = 'Issue: ' + (genVal || 'Not set') + ' · Due: ' + (dueVal || 'None');
                }
            }

            [genDatePrimary, dueDatePrimary, genDateLegacy, dueDateLegacy].forEach(function (el) {
                if (el) {
                    el.addEventListener('change', syncSelectedDatesToPostForm);
                    el.addEventListener('input', syncSelectedDatesToPostForm);
                }
            });
            if (modeEl) {
                modeEl.addEventListener('change', syncSelectedDatesToPostForm);
            }
            syncSelectedDatesToPostForm();

            // Chunked AJAX batch runner (25 invoices per request) to prevent 504 timeouts
            const postForm = document.getElementById('auto-generate-post-form');
            const submitBtn = document.getElementById('auto-generate-submit-btn');
            const progressBox = document.getElementById('auto-generate-progress');
            const progressLabel = document.getElementById('auto-generate-progress-label');
            const progressStats = document.getElementById('auto-generate-progress-stats');
            const progressBar = document.getElementById('auto-generate-progress-bar');
            const progressNote = document.getElementById('auto-generate-progress-note');
            const progressErrors = document.getElementById('auto-generate-progress-errors');

            if (postForm && submitBtn) {
                const allStudentIds = @json(array_values(array_map(fn ($r) => (int) $r['student']->id, $readyRows)));
                const totalToGenerate = allStudentIds.length;
                const estimatedTotalFmt = @json(number_format($summary['estimated_total'], 2));
                const targetLabel = @json($targetYear . ' ' . $targetTerm);
                const chunkSize = 25;
                let isRunning = false;
                let pendingIds = allStudentIds.slice();

                postForm.addEventListener('submit', async function (e) {
                    e.preventDefault();
                    if (isRunning || pendingIds.length <= 0) {
                        return;
                    }

                    syncSelectedDatesToPostForm();
                    const chosenIssueDate = postGenDateEl ? postGenDateEl.value : '';
                    const chosenDueDate = postDueDateEl ? postDueDateEl.value : '';

                    if (!chosenIssueDate) {
                        window.alert('Please select an Invoice Issue Date before generating invoices.');
                        return;
                    }
                    if (chosenDueDate && chosenDueDate < chosenIssueDate) {
                        window.alert('Invoice Due Date (' + chosenDueDate + ') cannot be earlier than Invoice Issue Date (' + chosenIssueDate + ').');
                        return;
                    }

                    const isResume = pendingIds.length < totalToGenerate;
                    const ok = window.confirm(
                        (isResume ? 'Resume generating the remaining ' + pendingIds.length.toLocaleString() : 'Generate ' + totalToGenerate.toLocaleString()) +
                        ' invoice(s) for ' + targetLabel + (isResume ? '' : ' totaling $' + estimatedTotalFmt) +
                        '?\n\nInvoice Issue Date: ' + chosenIssueDate +
                        '\nInvoice Due Date: ' + (chosenDueDate || 'None') +
                        '\n\nAll invoices and General Ledger journal entries will be posted using this exact Issue Date.'
                    );
                    if (!ok) {
                        return;
                    }

                    isRunning = true;
                    submitBtn.disabled = true;
                    submitBtn.classList.add('opacity-60', 'cursor-not-allowed');
                    submitBtn.textContent = 'Generating in batches...';
                    if (progressBox) progressBox.classList.remove('hidden');
                    if (progressErrors) progressErrors.classList.add('hidden');
                    if (progressLabel) {
                        progressLabel.classList.remove('text-amber-300');
                        progressLabel.classList.add('text-emerald-300');
                    }

                    let totalCreated = 0;
                    let totalSkipped = 0;
                    let totalAmount = 0;
                    let collectedErrors = [];
                    let consecutiveFailures = 0;
                    let redirectUrl = @json(route('admin.invoices.index', ['academic_year' => $targetYear, 'term' => $targetTerm]));

                    try {
                        while (pendingIds.length > 0) {
                            const batchIds = pendingIds.slice(0, chunkSize);
                            const formData = new FormData(postForm);
                            batchIds.forEach(function (sid) {
                                formData.append('student_ids[]', String(sid));
                            });

                            let response;
                            try {
                                response = await fetch(postForm.action, {
                                    method: 'POST',
                                    body: formData,
                                    headers: {
                                        'Accept': 'application/json',
                                        'X-Requested-With': 'XMLHttpRequest',
                                    },
                                    credentials: 'same-origin',
                                });
                            } catch (netErr) {
                                consecutiveFailures++;
                                if (consecutiveFailures <= 3) {
                                    if (progressLabel) {
                                        progressLabel.textContent = 'Temporary network hiccup — retrying batch (' + consecutiveFailures + '/3)...';
                                    }
                                    await new Promise(function (res) { setTimeout(res, 2000); });
                                    continue;
                                }
                                throw netErr;
                            }

                            if (!response.ok) {
                                if ((response.status === 504 || response.status === 502 || response.status === 503) && consecutiveFailures < 3) {
                                    consecutiveFailures++;
                                    if (progressLabel) {
                                        progressLabel.textContent = 'Server busy (HTTP ' + response.status + ') — automatically retrying remaining students (' + consecutiveFailures + '/3)...';
                                    }
                                    await new Promise(function (res) { setTimeout(res, 2000); });
                                    continue;
                                }
                                let errText = 'Server returned HTTP ' + response.status;
                                try {
                                    const errJson = await response.json();
                                    if (errJson.message) errText = errJson.message;
                                } catch (_) {}
                                throw new Error(errText);
                            }

                            consecutiveFailures = 0;
                            const data = await response.json();
                            totalCreated += Number(data.created || 0);
                            totalSkipped += Number(data.skipped || 0);
                            totalAmount += Number(data.batch_amount || 0);
                            if (Array.isArray(data.errors) && data.errors.length > 0) {
                                collectedErrors = collectedErrors.concat(data.errors);
                            }
                            if (data.redirect_url) {
                                redirectUrl = data.redirect_url;
                            }

                            const doneSet = new Set(Array.isArray(data.processed_student_ids) ? data.processed_student_ids.map(Number) : batchIds);
                            pendingIds = pendingIds.filter(function (sid) { return !doneSet.has(Number(sid)); });

                            const remaining = pendingIds.length;
                            const completed = totalToGenerate - remaining;
                            const pct = totalToGenerate > 0 ? Math.min(100, Math.round((completed / totalToGenerate) * 100)) : 100;

                            if (progressBar) progressBar.style.width = pct + '%';
                            if (progressStats) {
                                progressStats.textContent = completed.toLocaleString() + ' / ' + totalToGenerate.toLocaleString() + ' (' + pct + '%) · $' + totalAmount.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                            }
                            if (progressLabel) {
                                progressLabel.textContent = remaining > 0
                                    ? 'Generated ' + totalCreated.toLocaleString() + ' invoice(s) so far (' + remaining.toLocaleString() + ' remaining)...'
                                    : 'Completed! Generated ' + totalCreated.toLocaleString() + ' invoice(s) totaling $' + totalAmount.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + '.';
                            }
                        }

                        if (collectedErrors.length > 0 && progressErrors) {
                            progressErrors.classList.remove('hidden');
                            progressErrors.textContent = 'Completed with ' + collectedErrors.length + ' error(s): ' + collectedErrors.slice(0, 5).join('; ');
                        }

                        if (progressNote) {
                            progressNote.textContent = 'All invoices have been created and posted to the General Ledger. Redirecting to Invoices & Payments...';
                        }
                        submitBtn.textContent = 'Done! Redirecting...';

                        setTimeout(function () {
                            window.location.href = redirectUrl;
                        }, collectedErrors.length > 0 ? 3500 : 1200);
                    } catch (err) {
                        isRunning = false;
                        submitBtn.disabled = false;
                        submitBtn.classList.remove('opacity-60', 'cursor-not-allowed');
                        submitBtn.textContent = 'Resume Remaining (' + pendingIds.length.toLocaleString() + ') Invoices';
                        if (progressLabel) {
                            progressLabel.textContent = 'Paused after creating ' + totalCreated.toLocaleString() + ' invoice(s). Already-created invoices are safely saved.';
                            progressLabel.classList.remove('text-emerald-300');
                            progressLabel.classList.add('text-amber-300');
                        }
                        if (progressErrors) {
                            progressErrors.classList.remove('hidden');
                            progressErrors.textContent = 'Batch interrupted: ' + (err && err.message ? err.message : 'Network error') + '. Click "Resume Remaining" or refresh the page to continue safely without duplicates.';
                        }
                    }
                });
            }
        });
    </script>
@endsection
