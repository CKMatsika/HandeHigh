@extends('layouts.app')

@section('content')
    <div class="mx-auto max-w-7xl space-y-5">
        {{-- Header --}}
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <div class="text-xs font-semibold uppercase tracking-widest text-indigo-300">Academic / Student Reconciliation</div>
                <h1 class="mt-1 text-2xl font-bold text-slate-50">Hardcopy Class Register Checklist</h1>
                <p class="mt-1 text-xs text-slate-400">
                    Tick students present on your paper register, fix streams/majors inline, find missing students with Shona-aware phonetic search, and park unticked students in the Holding Area.
                </p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('admin.student-reconciliation.index') }}" class="rounded-lg border border-slate-700 bg-slate-800 px-3.5 py-2 text-xs font-medium text-slate-200 hover:bg-slate-700 transition">
                    ← Back to Reconciliation
                </a>
                <button type="button" onclick="openCsvEnrichmentModal()" class="rounded-lg border border-indigo-500/60 bg-indigo-600/20 px-3.5 py-2 text-xs font-semibold text-indigo-200 hover:bg-indigo-600/35 transition">
                    Upload Class Register CSV (DOB / Gender / Guardians)
                </button>
                <button type="button" onclick="openQuickAddModal()" class="rounded-lg bg-emerald-600 px-3.5 py-2 text-xs font-semibold text-white hover:bg-emerald-500 transition">
                    + Quick-Add Missing Student
                </button>
            </div>
        </div>

        @if(! empty($pendingEnrichmentRows))
            <section id="enrichmentReviewPanel" class="rounded-2xl border border-amber-500/40 bg-amber-950/20 p-4 space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-amber-500/20 pb-2.5">
                    <div>
                        <h2 class="text-sm font-semibold text-amber-200">
                            Safely Skipped CSV Rows — Verify &amp; Accept 1-by-1 (<span id="enrichmentRemainingCount">{{ count($pendingEnrichmentRows) }}</span> remaining)
                        </h2>
                        <p class="text-[11px] text-amber-200/80 mt-0.5">
                            Pick the matching already-reconciled student for each skipped row and click <strong>Accept &amp; Apply ✓</strong> to save their DOB, Gender &amp; Guardian details.
                        </p>
                    </div>
                    <button type="button" onclick="dismissEnrichmentRow('all')" class="rounded-lg border border-amber-500/40 px-3 py-1 text-[11px] font-medium text-amber-200 hover:bg-amber-500/20 transition">
                        Clear All
                    </button>
                </div>

                <div class="space-y-2.5" id="enrichmentReviewList">
                    @foreach($pendingEnrichmentRows as $item)
                        @php
                            $p = $item['payload'] ?? [];
                            $suggs = $item['suggestions'] ?? [];
                            $suggIds = array_column($suggs, 'student_id');
                            $topSuggId = (! empty($suggs) && ($suggs[0]['score'] ?? 0) >= 50) ? $suggs[0]['student_id'] : null;
                        @endphp
                        <div class="enrichment-review-card rounded-xl border border-slate-700/80 bg-slate-900/90 p-3 flex flex-wrap items-center justify-between gap-3 text-xs"
                             data-row-id="{{ $item['id'] }}">
                            <div class="min-w-0 flex-1 space-y-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="rounded bg-amber-500/20 px-1.5 py-0.5 font-mono text-[10px] font-semibold text-amber-300">Row {{ $item['row_num'] }}</span>
                                    <strong class="text-slate-100">{{ $item['csv_name'] }}</strong>
                                    @if(! empty($p['other_names']))
                                        <span class="text-[11px] text-slate-400">({{ $p['other_names'] }})</span>
                                    @endif
                                    <span class="text-[11px] text-amber-300/90">· {{ $item['reason'] }}</span>
                                </div>
                                <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-[11px] text-slate-300">
                                    @if(! empty($p['gender']))
                                        <span>Gender: <strong>{{ ucfirst($p['gender']) }}</strong></span>
                                    @endif
                                    @if(! empty($p['dob']))
                                        <span>DOB: <strong>{{ $p['dob'] }}</strong></span>
                                    @endif
                                    @if(! empty($p['guardian_name']) || ! empty($p['guardian_phone']))
                                        <span>Guardian: <strong>{{ $p['guardian_name'] ?: 'Parent' }}</strong> ({{ $p['relationship'] ?: 'Guardian' }}{{ ! empty($p['guardian_phone']) ? ' · ' . $p['guardian_phone'] : '' }})</span>
                                    @endif
                                </div>
                            </div>

                            <div class="flex flex-wrap items-center gap-2">
                                <select class="enrichment-student-select max-w-xs rounded-lg border border-slate-700 bg-slate-950/70 px-2.5 py-1.5 text-xs text-slate-100">
                                    <option value="">Select reconciled student…</option>
                                    @if(! empty($suggs))
                                        <optgroup label="Closest Shona-Phonetic Matches">
                                            @foreach($suggs as $sg)
                                                <option value="{{ $sg['student_id'] }}" @selected($topSuggId === $sg['student_id'])>
                                                    {{ $sg['name'] }} ({{ $sg['class_name'] }} · {{ $sg['score'] }}% match)
                                                </option>
                                            @endforeach
                                        </optgroup>
                                    @endif
                                    @if(! empty($reconciledFormOptions))
                                        <optgroup label="All Reconciled Students in {{ $selectedGrade }}">
                                            @foreach($reconciledFormOptions as $opt)
                                                @if(! in_array($opt['id'], $suggIds, true))
                                                    <option value="{{ $opt['id'] }}">{{ $opt['label'] }}</option>
                                                @endif
                                            @endforeach
                                        </optgroup>
                                    @endif
                                </select>

                                <label class="inline-flex items-center gap-1.5 text-[11px] text-slate-300 cursor-pointer" title="Replace the student's First/Last name in Student Management with the CSV spelling">
                                    <input type="checkbox" class="enrichment-update-name rounded border-slate-600 bg-slate-900 text-emerald-500">
                                    <span>Fix spelling</span>
                                </label>

                                <button type="button" onclick="acceptEnrichmentRow(this)"
                                        class="rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-emerald-500 transition">
                                    Accept &amp; Apply ✓
                                </button>
                                <button type="button" onclick="dismissEnrichmentRow('{{ $item['id'] }}', this)"
                                        class="rounded-lg border border-slate-700 bg-slate-800 px-2.5 py-1.5 text-xs text-slate-300 hover:bg-slate-700 transition">
                                    Dismiss
                                </button>
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>
        @endif

        {{-- Form & Stream Selector Bar --}}
        <form method="GET" action="{{ route('admin.student-reconciliation.hardcopy') }}" id="hardcopyFilterForm" class="rounded-2xl border border-slate-800 bg-slate-900/80 p-4 flex flex-wrap items-end gap-3">
            <input type="hidden" name="view" value="{{ $viewMode === 'holding' ? 'all' : $viewMode }}">
            <div>
                <label class="block text-[11px] font-medium text-slate-400 mb-1">Academic Year</label>
                <select name="academic_year" class="rounded-lg border border-slate-700 bg-slate-950/60 px-3 py-2 text-xs text-slate-100">
                    @foreach($yearOptions as $y)
                        <option value="{{ $y }}" @selected($academicYear === (string) $y)>{{ $y }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-[11px] font-medium text-slate-400 mb-1">Grade / Form</label>
                <select name="grade" id="filterGradeSelect" onchange="onFilterGradeChange(this)" class="rounded-lg border border-slate-700 bg-slate-950/60 px-3 py-2 text-xs text-slate-100">
                    @foreach($grades as $g)
                        <option value="{{ $g }}" @selected($selectedGrade === $g)>{{ $g }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-[11px] font-medium text-slate-400 mb-1">Stream / Major</label>
                <select name="stream" id="filterStreamSelect" class="rounded-lg border border-slate-700 bg-slate-950/60 px-3 py-2 text-xs text-slate-100">
                    <option value="">All Streams in {{ $selectedGrade }}</option>
                    @foreach($streamOptions as $st)
                        <option value="{{ $st }}" @selected($selectedStream === $st)>{{ $st }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="rounded-lg bg-indigo-600 px-4 py-2 text-xs font-semibold text-white hover:bg-indigo-500 transition">
                Load Register
            </button>
        </form>

        {{-- 4 Clickable Status Tabs --}}
        @php
            $baseParams = ['academic_year' => $academicYear, 'grade' => $selectedGrade, 'stream' => $selectedStream];
        @endphp
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
            <a href="{{ route('admin.student-reconciliation.hardcopy', array_merge($baseParams, ['view' => 'all'])) }}"
               class="rounded-2xl border p-4 transition {{ $viewMode === 'all' ? 'border-indigo-500 bg-indigo-950/30' : 'border-slate-800 bg-slate-900/80 hover:border-slate-600' }}">
                <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">All in {{ $selectedGrade }} {{ $selectedStream }}</div>
                <div class="mt-1 text-2xl font-bold text-slate-100" id="kpiTotalInForm">{{ number_format($totalInForm) }}</div>
                <div class="text-[11px] text-slate-400">Alphabetical checklist</div>
            </a>
            <a href="{{ route('admin.student-reconciliation.hardcopy', array_merge($baseParams, ['view' => 'reconciled'])) }}"
               class="rounded-2xl border p-4 transition {{ $viewMode === 'reconciled' ? 'border-emerald-500 bg-emerald-950/30' : 'border-slate-800 bg-slate-900/80 hover:border-slate-600' }}">
                <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Reconciled ✓</div>
                <div class="mt-1 text-2xl font-bold text-emerald-400" id="kpiReconciled">{{ number_format($reconciledInFormCount) }}</div>
                <div class="text-[11px] text-slate-400">Confirmed on paper</div>
            </a>
            <a href="{{ route('admin.student-reconciliation.hardcopy', array_merge($baseParams, ['view' => 'unticked'])) }}"
               class="rounded-2xl border p-4 transition {{ $viewMode === 'unticked' ? 'border-amber-500 bg-amber-950/30' : 'border-slate-800 bg-slate-900/80 hover:border-slate-600' }}">
                <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Unticked (Remaining)</div>
                <div class="mt-1 text-2xl font-bold text-amber-300" id="kpiUnticked">{{ number_format($untickedInFormCount) }}</div>
                <div class="text-[11px] text-slate-400">Not yet on paper register</div>
            </a>
            <a href="{{ route('admin.student-reconciliation.hardcopy', array_merge($baseParams, ['view' => 'holding'])) }}"
               class="rounded-2xl border p-4 transition {{ $viewMode === 'holding' ? 'border-rose-500 bg-rose-950/30' : 'border-slate-800 bg-slate-900/80 hover:border-slate-600' }}">
                <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Unreconciled Holding Area</div>
                <div class="mt-1 text-2xl font-bold {{ $holdingCount > 0 ? 'text-rose-400' : 'text-emerald-400' }}">{{ number_format($holdingCount) }}</div>
                <div class="text-[11px] text-slate-400">Removed from forms · review</div>
            </a>
        </div>

        @if($viewMode !== 'holding')
            {{-- Shona-Aware Missing Student Finder --}}
            <section class="rounded-2xl border border-indigo-500/30 bg-slate-900/80 p-4 space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h2 class="text-sm font-semibold text-slate-100">Find Missing Paper-Register Student Across Whole School (Shona Phonetic Search)</h2>
                        <p class="text-[11px] text-slate-400">
                            Sees sound-alike spellings automatically (e.g. <strong>Farai / Farayi</strong>, <strong>Kudzai / Kudzayi</strong>, <strong>Chido / Chidho</strong>) across all Forms, Inactive students, and the Holding Area.
                        </p>
                    </div>
                    <span id="missingSearchStatus" class="text-[11px] text-slate-400"></span>
                </div>
                <div class="flex flex-wrap gap-2">
                    <input type="text" id="missingStudentSearchInput" autocomplete="off"
                           placeholder="Type student name from hardcopy register (e.g. Farayi Chikwanda)…"
                           class="flex-1 min-w-[260px] rounded-lg border border-slate-700 bg-slate-950/70 px-3 py-2 text-sm text-slate-100 placeholder:text-slate-500">
                </div>
                <div id="missingSearchResults" class="hidden space-y-2 pt-1"></div>
            </section>

            {{-- Checklist Table --}}
            <section class="rounded-2xl border border-slate-800 bg-slate-900/80 overflow-hidden">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-800 px-4 py-3">
                    <div class="flex flex-wrap items-center gap-3">
                        <h2 class="text-sm font-semibold text-slate-100">
                            {{ $selectedGrade }} {{ $selectedStream ?: 'All Streams' }} — {{ number_format($displayStudents->count()) }} student(s)
                        </h2>
                        <input type="text" id="checklistQuickFilter" placeholder="Quick filter this list…"
                               class="rounded-lg border border-slate-700 bg-slate-950/60 px-3 py-1 text-xs text-slate-100">
                    </div>
                    @if($untickedInFormCount > 0)
                        <form method="POST" action="{{ route('admin.student-reconciliation.hardcopy.move-to-holding') }}"
                              onsubmit="return confirm('Move all {{ $untickedInFormCount }} unticked student(s) out of {{ $selectedGrade }} {{ $selectedStream }} into the Unreconciled Holding Area? They will be removed from this form until you reallocate, deactivate, or archive them.');">
                            @csrf
                            <input type="hidden" name="academic_year" value="{{ $academicYear }}">
                            <input type="hidden" name="grade" value="{{ $selectedGrade }}">
                            <input type="hidden" name="stream" value="{{ $selectedStream }}">
                            <button type="submit" class="rounded-lg bg-rose-600 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-rose-500 transition">
                                Move {{ number_format($untickedInFormCount) }} Unticked to Holding Area →
                            </button>
                        </form>
                    @endif
                </div>

                <div class="overflow-x-auto">
                    <table class="min-w-full text-xs text-slate-200" id="hardcopyChecklistTable">
                        <thead>
                            <tr class="border-b border-slate-800 bg-slate-950/50 text-left text-[11px] uppercase tracking-wider text-slate-400">
                                <th class="py-2.5 px-3 w-12 text-center">Tick</th>
                                <th class="py-2.5 px-3">#</th>
                                <th class="py-2.5 px-3">Student Name (Surname First)</th>
                                <th class="py-2.5 px-3">Current Placement</th>
                                <th class="py-2.5 px-3">Stream / Major</th>
                                <th class="py-2.5 px-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-800/70">
                            @forelse($displayStudents as $idx => $student)
                                @php
                                    $rec = $recRecords->get($student->id);
                                    $isTicked = $rec && $rec->status === 'reconciled';
                                    $activeEnr = $student->currentEnrollment;
                                    $rawClass = $activeEnr?->class?->name ?? $activeEnr?->class_name ?? $student->getRawOriginal('class_name');
                                    $currentStream = $classMapping->canonicalStreamName($rawClass) ?? '';
                                @endphp
                                <tr class="checklist-row {{ $isTicked ? 'bg-emerald-950/15' : '' }}"
                                    data-student-id="{{ $student->id }}"
                                    data-search-text="{{ mb_strtolower(trim($student->last_name . ' ' . $student->first_name . ' ' . ($student->admission_number ?? ''))) }}">
                                    <td class="py-2.5 px-3 text-center">
                                        <input type="checkbox"
                                               class="h-5 w-5 rounded border-slate-600 bg-slate-900 text-emerald-500 cursor-pointer reconcile-tick-cb"
                                               data-toggle-url="{{ route('admin.student-reconciliation.hardcopy.toggle', $student) }}"
                                               data-student-id="{{ $student->id }}"
                                               @checked($isTicked)>
                                    </td>
                                    <td class="py-2.5 px-3 text-slate-400 font-mono">{{ $idx + 1 }}</td>
                                    <td class="py-2.5 px-3">
                                        <div class="font-semibold text-slate-100 row-student-name">
                                            {{ $student->last_name }}, {{ $student->first_name }}
                                        </div>
                                        <div class="text-[11px] text-slate-400">
                                            {{ $student->admission_number ? '#' . $student->admission_number : 'ID ' . $student->id }}
                                            · {{ $student->is_boarding ? 'Boarding' : 'Day' }}
                                            <span class="row-tick-badge ml-1.5 font-semibold {{ $isTicked ? 'text-emerald-400' : 'text-amber-400' }}">
                                                {{ $isTicked ? '✓ Reconciled' : '• Unticked' }}
                                            </span>
                                        </div>
                                    </td>
                                    <td class="py-2.5 px-3 text-slate-300 row-placement-label">
                                        {{ $selectedGrade }} / {{ $rawClass ?: '—' }}
                                    </td>
                                    <td class="py-2.5 px-3">
                                        <select class="rounded-lg border border-slate-700 bg-slate-950/60 px-2.5 py-1 text-xs text-slate-100 row-stream-select"
                                                data-update-url="{{ route('admin.student-reconciliation.hardcopy.update-row', $student) }}"
                                                data-student-id="{{ $student->id }}">
                                            <option value="">Select stream…</option>
                                            @foreach($streamOptions as $st)
                                                <option value="{{ $st }}" @selected($currentStream === $st)>{{ $st }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td class="py-2.5 px-3 text-right whitespace-nowrap space-x-1">
                                        <button type="button"
                                                data-update-url="{{ route('admin.student-reconciliation.hardcopy.update-row', $student) }}"
                                                data-first="{{ $student->first_name }}"
                                                data-last="{{ $student->last_name }}"
                                                data-stream="{{ $currentStream ?: ($streamOptions[0] ?? '') }}"
                                                onclick="openEditNameModal(this)"
                                                class="rounded-lg border border-slate-700 bg-slate-800 px-2.5 py-1 text-[11px] font-medium text-slate-200 hover:bg-slate-700 transition">
                                            Edit Name
                                        </button>
                                        @if(! $isTicked)
                                            <form method="POST" action="{{ route('admin.student-reconciliation.hardcopy.move-to-holding') }}" class="inline"
                                                  onsubmit="return confirm('Move {{ addslashes(trim($student->first_name . ' ' . $student->last_name)) }} out of {{ $selectedGrade }} into the Holding Area?');">
                                                @csrf
                                                <input type="hidden" name="academic_year" value="{{ $academicYear }}">
                                                <input type="hidden" name="grade" value="{{ $selectedGrade }}">
                                                <input type="hidden" name="stream" value="{{ $selectedStream }}">
                                                <input type="hidden" name="student_id" value="{{ $student->id }}">
                                                <button type="submit" class="rounded-lg border border-rose-500/40 bg-rose-500/10 px-2.5 py-1 text-[11px] font-medium text-rose-300 hover:bg-rose-500/20 transition">
                                                    → Holding
                                                </button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="py-10 text-center text-slate-400">
                                        No students found for this filter. Use the Shona Phonetic Search above to pull students in, or switch tabs.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        @else
            {{-- UNRECONCILED HOLDING AREA --}}
            <section class="rounded-2xl border border-rose-500/30 bg-slate-900/80 overflow-hidden">
                <div class="border-b border-slate-800 px-4 py-3">
                    <h2 class="text-base font-semibold text-slate-100">Unreconciled Holding Area ({{ $academicYear }}) — {{ number_format($holdingCount) }} student(s)</h2>
                    <p class="text-xs text-slate-400 mt-0.5">
                        These students were removed from their previous Forms because they were not on the hardcopy class registers. Reallocate them to their true Form/Stream, mark them Inactive, or safely Archive/Delete them.
                    </p>
                </div>

                <div class="overflow-x-auto">
                    <table class="min-w-full text-xs text-slate-200">
                        <thead>
                            <tr class="border-b border-slate-800 bg-slate-950/50 text-left text-[11px] uppercase tracking-wider text-slate-400">
                                <th class="py-2.5 px-3">Student</th>
                                <th class="py-2.5 px-3">Previously In</th>
                                <th class="py-2.5 px-3">Reallocate to True Form &amp; Stream</th>
                                <th class="py-2.5 px-3 text-right">Finalise / Remove</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-800/70">
                            @forelse($displayStudents as $student)
                                @php
                                    $rec = $recRecords->get($student->id);
                                    $finCount = (int) ($holdingFinanceCounts[$student->id] ?? 0);
                                @endphp
                                <tr>
                                    <td class="py-3 px-3">
                                        <div class="font-semibold text-slate-100">{{ $student->last_name }}, {{ $student->first_name }}</div>
                                        <div class="text-[11px] text-slate-400">
                                            {{ $student->admission_number ? '#' . $student->admission_number : 'ID ' . $student->id }}
                                            · {{ $finCount > 0 ? $finCount . ' financial record(s)' : 'No invoices/payments' }}
                                        </div>
                                    </td>
                                    <td class="py-3 px-3 text-slate-300">
                                        <div>{{ $rec?->previous_grade ?: '—' }} / {{ $rec?->previous_class_name ?: '—' }}</div>
                                        @if($rec?->holding_reason)
                                            <div class="text-[10px] text-slate-400">{{ $rec->holding_reason }}</div>
                                        @endif
                                    </td>
                                    <td class="py-3 px-3">
                                        <form method="POST" action="{{ route('admin.student-reconciliation.hardcopy.holding.resolve', $student) }}" class="flex flex-wrap items-center gap-1.5">
                                            @csrf
                                            <input type="hidden" name="academic_year" value="{{ $academicYear }}">
                                            <input type="hidden" name="action" value="reallocate">
                                            <select name="grade" required class="rounded-lg border border-slate-700 bg-slate-950/60 px-2 py-1 text-xs text-slate-100 holding-grade-select" onchange="syncHoldingStreams(this)">
                                                @foreach($grades as $g)
                                                    <option value="{{ $g }}">{{ $g }}</option>
                                                @endforeach
                                            </select>
                                            <select name="stream" required class="rounded-lg border border-slate-700 bg-slate-950/60 px-2 py-1 text-xs text-slate-100 holding-stream-select">
                                                @foreach($allStreamsMap['o_level'] as $st)
                                                    <option value="{{ $st }}">{{ $st }}</option>
                                                @endforeach
                                            </select>
                                            <button type="submit" class="rounded-lg bg-emerald-600 px-2.5 py-1 text-[11px] font-semibold text-white hover:bg-emerald-500 transition">
                                                Reallocate ✓
                                            </button>
                                        </form>
                                    </td>
                                    <td class="py-3 px-3 text-right whitespace-nowrap space-x-1">
                                        <form method="POST" action="{{ route('admin.student-reconciliation.hardcopy.holding.resolve', $student) }}" class="inline"
                                              onsubmit="return confirm('Mark {{ addslashes(trim($student->first_name . ' ' . $student->last_name)) }} as Inactive (Left school)?');">
                                            @csrf
                                            <input type="hidden" name="academic_year" value="{{ $academicYear }}">
                                            <input type="hidden" name="action" value="deactivate">
                                            <button type="submit" class="rounded-lg border border-amber-500/40 bg-amber-500/10 px-2.5 py-1 text-[11px] font-medium text-amber-300 hover:bg-amber-500/20">
                                                Mark Inactive
                                            </button>
                                        </form>
                                        @if($finCount === 0)
                                            <form method="POST" action="{{ route('admin.student-reconciliation.hardcopy.holding.resolve', $student) }}" class="inline"
                                                  onsubmit="return confirm('Permanently DELETE {{ addslashes(trim($student->first_name . ' ' . $student->last_name)) }}? This student has 0 invoices and 0 payments.');">
                                                @csrf
                                                <input type="hidden" name="academic_year" value="{{ $academicYear }}">
                                                <input type="hidden" name="action" value="delete">
                                                <button type="submit" class="rounded-lg bg-rose-600 px-2.5 py-1 text-[11px] font-semibold text-white hover:bg-rose-500">
                                                    Delete
                                                </button>
                                            </form>
                                        @else
                                            <form method="POST" action="{{ route('admin.student-reconciliation.hardcopy.holding.resolve', $student) }}" class="inline"
                                                  onsubmit="return confirm('Archive {{ addslashes(trim($student->first_name . ' ' . $student->last_name)) }}? Financial history ({{ $finCount }} records) will be safely preserved.');">
                                                @csrf
                                                <input type="hidden" name="academic_year" value="{{ $academicYear }}">
                                                <input type="hidden" name="action" value="archive">
                                                <button type="submit" class="rounded-lg border border-rose-500/40 bg-rose-500/10 px-2.5 py-1 text-[11px] font-medium text-rose-300 hover:bg-rose-500/20">
                                                    Archive
                                                </button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="py-10 text-center text-emerald-400">
                                        Holding Area is empty — no unreconciled students waiting for review.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        @endif
    </div>

    {{-- Edit Name Spelling Modal --}}
    <div id="editNameModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/75 p-4 backdrop-blur-sm">
        <div class="w-full max-w-md rounded-2xl border border-slate-700 bg-slate-900 p-5 shadow-2xl space-y-4">
            <div class="flex items-start justify-between">
                <div>
                    <h3 class="text-base font-semibold text-slate-100">Correct Student Name Spelling</h3>
                    <p class="text-xs text-slate-400 mt-0.5">Updates Student Management immediately and ticks Reconciled ✓.</p>
                </div>
                <button type="button" onclick="closeEditNameModal()" class="text-slate-400 hover:text-slate-100">✕</button>
            </div>
            <div class="space-y-3 text-xs">
                <input type="hidden" id="editNameUrl">
                <input type="hidden" id="editNameStream">
                <div>
                    <label class="block text-slate-300 mb-1">First Name</label>
                    <input type="text" id="editNameFirst" class="w-full rounded-lg border border-slate-700 bg-slate-950/60 px-3 py-2 text-slate-100">
                </div>
                <div>
                    <label class="block text-slate-300 mb-1">Last Name (Surname)</label>
                    <input type="text" id="editNameLast" class="w-full rounded-lg border border-slate-700 bg-slate-950/60 px-3 py-2 text-slate-100">
                </div>
                <div class="flex justify-end gap-2 pt-2 border-t border-slate-800">
                    <button type="button" onclick="closeEditNameModal()" class="rounded-lg border border-slate-700 px-3 py-1.5 text-slate-300">Cancel</button>
                    <button type="button" onclick="submitEditName()" class="rounded-lg bg-emerald-600 px-4 py-1.5 font-semibold text-white hover:bg-emerald-500">Save Spelling</button>
                </div>
            </div>
        </div>
    </div>

    {{-- Upload Class Register CSV (Update DOB, Gender & Guardians for Already-Reconciled Students Only) --}}
    <div id="csvEnrichmentModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/75 p-4 backdrop-blur-sm">
        <div class="w-full max-w-lg rounded-2xl border border-slate-700 bg-slate-900 p-5 shadow-2xl space-y-4">
            <div class="flex items-start justify-between gap-2">
                <div>
                    <h3 class="text-base font-semibold text-slate-100">Upload Class Register CSV (Reconciled Students Only)</h3>
                    <p class="text-xs text-slate-400 mt-0.5">
                        Updates <strong>Gender, Date of Birth, Middle Name, and Guardian details</strong> strictly for students already ticked <strong>Reconciled ✓</strong> in {{ $academicYear }}. Never creates duplicate students.
                    </p>
                </div>
                <button type="button" onclick="closeCsvEnrichmentModal()" class="text-slate-400 hover:text-slate-100">✕</button>
            </div>

            <form method="POST" action="{{ route('admin.student-reconciliation.hardcopy.enrichment-import') }}" enctype="multipart/form-data" class="space-y-3 text-xs">
                @csrf
                <input type="hidden" name="academic_year" value="{{ $academicYear }}">
                <input type="hidden" name="grade" value="{{ $selectedGrade }}">

                <div class="rounded-xl border border-slate-800 bg-slate-950/50 p-3 space-y-1 text-[11px] text-slate-300">
                    <div>Target Scope: <strong>{{ $academicYear }} · {{ $selectedGrade }}</strong> (reconciled students only)</div>
                    <div>Accepted Columns: <code class="text-indigo-300">first_name, other_names, last_name, gender, dob, guardian_name, relationship, guardian_phone, guardian_whatsapp, guardian_email</code></div>
                    <div class="pt-1">
                        <a href="{{ route('admin.student-reconciliation.hardcopy.enrichment-template') }}" class="text-indigo-400 hover:underline font-medium">Download sample CSV template →</a>
                    </div>
                </div>

                <div>
                    <label class="block text-slate-300 mb-1">Select CSV File *</label>
                    <input type="file" name="csv_file" accept=".csv,.txt" required
                           class="w-full rounded-lg border border-slate-700 bg-slate-950/60 px-3 py-2 text-slate-100">
                </div>

                <div class="flex justify-end gap-2 pt-2 border-t border-slate-800">
                    <button type="button" onclick="closeCsvEnrichmentModal()" class="rounded-lg border border-slate-700 px-3 py-1.5 text-slate-300">Cancel</button>
                    <button type="submit" class="rounded-lg bg-emerald-600 px-4 py-1.5 font-semibold text-white hover:bg-emerald-500">
                        Upload &amp; Update Reconciled Students
                    </button>
                </div>
            </form>
        </div>
    </div>

    {{-- Quick-Add Missing Student Modal --}}
    <div id="quickAddModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/75 p-4 backdrop-blur-sm">
        <div class="w-full max-w-md rounded-2xl border border-slate-700 bg-slate-900 p-5 shadow-2xl space-y-4">
            <div class="flex items-start justify-between">
                <div>
                    <h3 class="text-base font-semibold text-slate-100">Quick-Add Missing Student to {{ $selectedGrade }}</h3>
                    <p class="text-xs text-slate-400 mt-0.5">Use this only if the Shona Phonetic Search confirmed the student is not in the system at all.</p>
                </div>
                <button type="button" onclick="closeQuickAddModal()" class="text-slate-400 hover:text-slate-100">✕</button>
            </div>
            <form method="POST" action="{{ route('admin.student-reconciliation.hardcopy.quick-add') }}" class="space-y-3 text-xs">
                @csrf
                <input type="hidden" name="academic_year" value="{{ $academicYear }}">
                <input type="hidden" name="grade" value="{{ $selectedGrade }}">
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-slate-300 mb-1">First Name *</label>
                        <input type="text" name="first_name" required class="w-full rounded-lg border border-slate-700 bg-slate-950/60 px-3 py-2 text-slate-100">
                    </div>
                    <div>
                        <label class="block text-slate-300 mb-1">Last Name (Surname) *</label>
                        <input type="text" name="last_name" required class="w-full rounded-lg border border-slate-700 bg-slate-950/60 px-3 py-2 text-slate-100">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-slate-300 mb-1">Stream / Major *</label>
                        <select name="stream" required class="w-full rounded-lg border border-slate-700 bg-slate-950/60 px-3 py-2 text-slate-100">
                            @foreach($streamOptions as $st)
                                <option value="{{ $st }}" @selected($selectedStream === $st)>{{ $st }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-slate-300 mb-1">Gender</label>
                        <select name="gender" class="w-full rounded-lg border border-slate-700 bg-slate-950/60 px-3 py-2 text-slate-100">
                            <option value="">Unspecified</option>
                            <option value="female">Female</option>
                            <option value="male">Male</option>
                        </select>
                    </div>
                </div>
                <label class="inline-flex items-center gap-2 text-slate-300">
                    <input type="checkbox" name="is_boarding" value="1" class="rounded border-slate-600 bg-slate-900 text-indigo-500">
                    <span>Boarding Student</span>
                </label>
                <label class="flex items-start gap-2 text-[11px] text-amber-300 pt-1">
                    <input type="checkbox" name="force_create" value="1" class="mt-0.5 rounded border-slate-600 bg-slate-900 text-amber-500">
                    <span>Confirm create anyway (only tick if this is genuinely a different student with a similar name)</span>
                </label>
                <div class="flex justify-end gap-2 pt-2 border-t border-slate-800">
                    <button type="button" onclick="closeQuickAddModal()" class="rounded-lg border border-slate-700 px-3 py-1.5 text-slate-300">Cancel</button>
                    <button type="submit" class="rounded-lg bg-emerald-600 px-4 py-1.5 font-semibold text-white hover:bg-emerald-500">Add &amp; Tick Reconciled ✓</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        var HC_CSRF = @json(csrf_token());
        var HC_YEAR = @json($academicYear);
        var HC_GRADE = @json($selectedGrade);
        var HC_DEFAULT_STREAM = @json($selectedStream ?: ($streamOptions[0] ?? 'North'));
        var HC_STREAMS = @json($streamOptions);
        var HC_ALL_STREAMS = @json($allStreamsMap);
        var HC_SEARCH_URL = @json(route('admin.student-reconciliation.hardcopy.search-missing'));
        var HC_ENRICH_ACCEPT_URL = @json(route('admin.student-reconciliation.hardcopy.enrichment-accept'));
        var HC_ENRICH_DISMISS_URL = @json(route('admin.student-reconciliation.hardcopy.enrichment-dismiss'));

        function updateEnrichmentCounter(remaining) {
            var c = document.getElementById('enrichmentRemainingCount');
            if (c) c.textContent = String(remaining);
            if (remaining <= 0) {
                var panel = document.getElementById('enrichmentReviewPanel');
                if (panel) {
                    setTimeout(function() { panel.remove(); }, 1800);
                }
            }
        }

        function acceptEnrichmentRow(btn) {
            var card = btn.closest('.enrichment-review-card');
            if (!card) return;
            var rowId = card.getAttribute('data-row-id');
            var select = card.querySelector('.enrichment-student-select');
            var fixNameCb = card.querySelector('.enrichment-update-name');
            var studentId = select ? select.value : '';
            if (!studentId) {
                alert('Please select the matching reconciled student first.');
                return;
            }
            btn.disabled = true;
            btn.textContent = 'Applying…';

            fetch(HC_ENRICH_ACCEPT_URL, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': HC_CSRF, 'Accept': 'application/json' },
                body: JSON.stringify({
                    academic_year: HC_YEAR,
                    row_id: rowId,
                    student_id: Number(studentId),
                    update_name_spelling: fixNameCb ? fixNameCb.checked : false
                })
            })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (!data.ok) {
                    btn.disabled = false;
                    btn.textContent = 'Accept & Apply ✓';
                    alert(data.message || 'Could not apply this row.');
                    return;
                }
                card.className = 'rounded-xl border border-emerald-500/40 bg-emerald-950/30 p-3 text-xs text-emerald-300 font-medium';
                card.innerHTML = '✓ ' + escHtml(data.message || 'Applied successfully.');
                updateEnrichmentCounter(data.remaining);
            })
            .catch(function() {
                btn.disabled = false;
                btn.textContent = 'Accept & Apply ✓';
                alert('Network error while applying row. Please try again.');
            });
        }

        function dismissEnrichmentRow(rowId, btn) {
            if (rowId === 'all' && !confirm('Clear all remaining skipped CSV rows from the review queue?')) {
                return;
            }
            fetch(HC_ENRICH_DISMISS_URL, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': HC_CSRF, 'Accept': 'application/json' },
                body: JSON.stringify({ academic_year: HC_YEAR, row_id: rowId })
            })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (!data.ok) return;
                if (rowId === 'all') {
                    var panel = document.getElementById('enrichmentReviewPanel');
                    if (panel) panel.remove();
                    return;
                }
                var card = btn ? btn.closest('.enrichment-review-card') : null;
                if (card) card.remove();
                updateEnrichmentCounter(data.remaining);
            });
        }

        function escHtml(s) {
            return String(s || '').replace(/[&<>"']/g, function(c) {
                return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c];
            });
        }

        function openQuickAddModal() {
            var m = document.getElementById('quickAddModal');
            if (m) { m.classList.remove('hidden'); m.classList.add('flex'); }
        }
        function closeQuickAddModal() {
            var m = document.getElementById('quickAddModal');
            if (m) { m.classList.add('hidden'); m.classList.remove('flex'); }
        }
        function openCsvEnrichmentModal() {
            var m = document.getElementById('csvEnrichmentModal');
            if (m) { m.classList.remove('hidden'); m.classList.add('flex'); }
        }
        function closeCsvEnrichmentModal() {
            var m = document.getElementById('csvEnrichmentModal');
            if (m) { m.classList.add('hidden'); m.classList.remove('flex'); }
        }

        var activeEditRow = null;
        function openEditNameModal(btn) {
            activeEditRow = btn.closest('tr');
            document.getElementById('editNameUrl').value = btn.getAttribute('data-update-url') || '';
            document.getElementById('editNameFirst').value = btn.getAttribute('data-first') || '';
            document.getElementById('editNameLast').value = btn.getAttribute('data-last') || '';
            document.getElementById('editNameStream').value = btn.getAttribute('data-stream') || HC_DEFAULT_STREAM;
            var m = document.getElementById('editNameModal');
            if (m) { m.classList.remove('hidden'); m.classList.add('flex'); }
        }
        function closeEditNameModal() {
            var m = document.getElementById('editNameModal');
            if (m) { m.classList.add('hidden'); m.classList.remove('flex'); }
        }
        function submitEditName() {
            var url = document.getElementById('editNameUrl').value;
            var first = document.getElementById('editNameFirst').value.trim();
            var last = document.getElementById('editNameLast').value.trim();
            var stream = document.getElementById('editNameStream').value || HC_DEFAULT_STREAM;
            if (!url || !first || !last) return;

            fetch(url, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': HC_CSRF, 'Accept': 'application/json' },
                body: JSON.stringify({ academic_year: HC_YEAR, grade: HC_GRADE, stream: stream, first_name: first, last_name: last })
            })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (data.ok && activeEditRow) {
                    var nameEl = activeEditRow.querySelector('.row-student-name');
                    if (nameEl) nameEl.textContent = last + ', ' + first;
                    var editBtn = activeEditRow.querySelector('button[data-first]');
                    if (editBtn) {
                        editBtn.setAttribute('data-first', first);
                        editBtn.setAttribute('data-last', last);
                    }
                    var cb = activeEditRow.querySelector('.reconcile-tick-cb');
                    if (cb && !cb.checked) { cb.checked = true; updateRowVisual(activeEditRow, true); recountKpis(); }
                    if (data.duplicate_warning) {
                        alert(data.duplicate_warning);
                    }
                }
                closeEditNameModal();
            });
        }

        function syncFilterStreams(grade, preserveSelected) {
            var streamSel = document.getElementById('filterStreamSelect');
            if (!streamSel) return;
            var currentVal = preserveSelected ? streamSel.value : '';
            var isALevel = grade === 'Lower 6' || grade === 'Upper 6';
            var list = isALevel ? HC_ALL_STREAMS.a_level : HC_ALL_STREAMS.o_level;
            var html = '<option value="">All Streams in ' + escHtml(grade) + '</option>';
            list.forEach(function(s) {
                var selAttr = (currentVal === s) ? ' selected' : '';
                html += '<option value="' + escHtml(s) + '"' + selAttr + '>' + escHtml(s) + '</option>';
            });
            streamSel.innerHTML = html;
            if (!preserveSelected || list.indexOf(currentVal) === -1) {
                streamSel.value = '';
            }
        }

        function onFilterGradeChange(gradeSelect) {
            syncFilterStreams(gradeSelect.value, false);
            if (gradeSelect.form) {
                gradeSelect.form.submit();
            }
        }

        function syncHoldingStreams(gradeSelect) {
            var form = gradeSelect.closest('form');
            var streamSelect = form ? form.querySelector('.holding-stream-select') : null;
            if (!streamSelect) return;
            var isALevel = gradeSelect.value === 'Lower 6' || gradeSelect.value === 'Upper 6';
            var list = isALevel ? HC_ALL_STREAMS.a_level : HC_ALL_STREAMS.o_level;
            streamSelect.innerHTML = list.map(function(s) {
                return '<option value="' + escHtml(s) + '">' + escHtml(s) + '</option>';
            }).join('');
        }

        function updateRowVisual(row, ticked) {
            if (!row) return;
            var badge = row.querySelector('.row-tick-badge');
            if (ticked) {
                row.classList.add('bg-emerald-950/15');
                if (badge) { badge.textContent = '✓ Reconciled'; badge.className = 'row-tick-badge ml-1.5 font-semibold text-emerald-400'; }
            } else {
                row.classList.remove('bg-emerald-950/15');
                if (badge) { badge.textContent = '• Unticked'; badge.className = 'row-tick-badge ml-1.5 font-semibold text-amber-400'; }
            }
        }

        function recountKpis() {
            var cbs = document.querySelectorAll('.reconcile-tick-cb');
            if (!cbs.length) return;
            var rec = 0;
            cbs.forEach(function(c) { if (c.checked) rec++; });
            var recEl = document.getElementById('kpiReconciled');
            var untEl = document.getElementById('kpiUnticked');
            if (recEl) recEl.textContent = rec.toLocaleString();
            if (untEl) untEl.textContent = Math.max(0, cbs.length - rec).toLocaleString();
        }

        document.addEventListener('DOMContentLoaded', function() {
            var fg = document.getElementById('filterGradeSelect');
            if (fg) syncFilterStreams(fg.value, true);

            // Instant Reconciled checkbox auto-save
            document.querySelectorAll('.reconcile-tick-cb').forEach(function(cb) {
                cb.addEventListener('change', function() {
                    var row = cb.closest('tr');
                    var streamSel = row ? row.querySelector('.row-stream-select') : null;
                    var ticked = cb.checked;
                    updateRowVisual(row, ticked);
                    recountKpis();

                    fetch(cb.getAttribute('data-toggle-url'), {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': HC_CSRF, 'Accept': 'application/json' },
                        body: JSON.stringify({
                            academic_year: HC_YEAR,
                            grade: HC_GRADE,
                            stream: streamSel ? streamSel.value : '',
                            reconciled: ticked
                        })
                    });
                });
            });

            // Instant Stream/Major inline change auto-save + auto-tick
            document.querySelectorAll('.row-stream-select').forEach(function(sel) {
                sel.addEventListener('change', function() {
                    if (!sel.value) return;
                    var row = sel.closest('tr');
                    var cb = row ? row.querySelector('.reconcile-tick-cb') : null;
                    var label = row ? row.querySelector('.row-placement-label') : null;

                    fetch(sel.getAttribute('data-update-url'), {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': HC_CSRF, 'Accept': 'application/json' },
                        body: JSON.stringify({
                            academic_year: HC_YEAR,
                            grade: HC_GRADE,
                            stream: sel.value
                        })
                    })
                    .then(function(r) { return r.json(); })
                    .then(function(data) {
                        if (data.ok) {
                            if (label) label.textContent = data.grade + ' / ' + data.class_name;
                            if (cb && !cb.checked) { cb.checked = true; updateRowVisual(row, true); recountKpis(); }
                        }
                    });
                });
            });

            // Client-side quick filter on the visible checklist
            var qf = document.getElementById('checklistQuickFilter');
            if (qf) {
                qf.addEventListener('input', function() {
                    var needle = qf.value.trim().toLowerCase();
                    document.querySelectorAll('#hardcopyChecklistTable tbody tr.checklist-row').forEach(function(tr) {
                        var hay = tr.getAttribute('data-search-text') || '';
                        tr.style.display = (!needle || hay.indexOf(needle) !== -1) ? '' : 'none';
                    });
                });
            }

            // Shona-Aware Phonetic Search across Whole School
            var searchInput = document.getElementById('missingStudentSearchInput');
            var resultsBox = document.getElementById('missingSearchResults');
            var statusEl = document.getElementById('missingSearchStatus');
            var searchTimer = null;

            if (searchInput && resultsBox) {
                searchInput.addEventListener('input', function() {
                    var q = searchInput.value.trim();
                    clearTimeout(searchTimer);
                    if (q.length < 2) {
                        resultsBox.classList.add('hidden');
                        resultsBox.innerHTML = '';
                        if (statusEl) statusEl.textContent = '';
                        return;
                    }
                    if (statusEl) statusEl.textContent = 'Searching whole school (Shona phonetic)…';
                    searchTimer = setTimeout(function() {
                        fetch(HC_SEARCH_URL + '?q=' + encodeURIComponent(q) + '&academic_year=' + encodeURIComponent(HC_YEAR), {
                            headers: { 'Accept': 'application/json' }
                        })
                        .then(function(r) { return r.json(); })
                        .then(function(data) {
                            var list = data.matches || [];
                            if (statusEl) statusEl.textContent = list.length + ' match(es) found';
                            resultsBox.classList.remove('hidden');

                            if (!list.length) {
                                resultsBox.innerHTML = '<div class="rounded-xl border border-slate-800 bg-slate-950/60 p-3 text-xs text-slate-400 flex items-center justify-between gap-2">'
                                    + '<span>No similar student found anywhere in the school for &ldquo;' + escHtml(q) + '&rdquo;.</span>'
                                    + '<button type="button" onclick="openQuickAddModal()" class="rounded-lg bg-emerald-600 px-3 py-1 text-xs font-semibold text-white">Quick-Add Student</button></div>';
                                return;
                            }

                            var streamOptsHtml = HC_STREAMS.map(function(s) {
                                return '<option value="' + escHtml(s) + '"' + (s === HC_DEFAULT_STREAM ? ' selected' : '') + '>' + escHtml(s) + '</option>';
                            }).join('');

                            resultsBox.innerHTML = list.map(function(m) {
                                var badge = m.rec_status === 'holding'
                                    ? '<span class="rounded-full bg-rose-500/20 text-rose-300 px-2 py-0.5 text-[10px] font-semibold">In Holding</span>'
                                    : (m.rec_status === 'reconciled' ? '<span class="rounded-full bg-emerald-500/20 text-emerald-300 px-2 py-0.5 text-[10px] font-semibold">Reconciled ✓</span>' : '');
                                return '<form method="POST" action="' + escHtml(m.pull_url) + '" class="rounded-xl border border-slate-800 bg-slate-950/60 p-3 flex flex-wrap items-center justify-between gap-3 text-xs">'
                                    + '<input type="hidden" name="_token" value="' + escHtml(HC_CSRF) + '">'
                                    + '<input type="hidden" name="academic_year" value="' + escHtml(HC_YEAR) + '">'
                                    + '<input type="hidden" name="grade" value="' + escHtml(HC_GRADE) + '">'
                                    + '<div class="min-w-0 flex-1">'
                                    + '<div class="flex flex-wrap items-center gap-2"><strong class="text-slate-100">' + escHtml(m.full_name) + '</strong>'
                                    + '<span class="rounded-full bg-indigo-500/20 text-indigo-300 px-2 py-0.5 text-[10px] font-semibold">' + escHtml(m.score) + '% match</span>'
                                    + badge + '</div>'
                                    + '<div class="text-[11px] text-slate-400 mt-0.5">Currently: <strong>' + escHtml(m.current_grade) + ' / ' + escHtml(m.current_class) + '</strong> · Status: ' + escHtml(m.status) + '</div>'
                                    + '</div>'
                                    + '<div class="flex flex-wrap items-center gap-1.5">'
                                    + '<input type="text" name="first_name" value="' + escHtml(m.first_name) + '" title="Optional spelling fix (First name)" class="w-28 rounded-lg border border-slate-700 bg-slate-900 px-2 py-1 text-xs text-slate-100">'
                                    + '<input type="text" name="last_name" value="' + escHtml(m.last_name) + '" title="Optional spelling fix (Surname)" class="w-28 rounded-lg border border-slate-700 bg-slate-900 px-2 py-1 text-xs text-slate-100">'
                                    + '<select name="stream" class="rounded-lg border border-slate-700 bg-slate-900 px-2 py-1 text-xs text-slate-100">' + streamOptsHtml + '</select>'
                                    + '<button type="submit" class="rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-emerald-500">Move to ' + escHtml(HC_GRADE) + ' &amp; Tick ✓</button>'
                                    + '</div></form>';
                            }).join('');
                        });
                    }, 200);
                });
            }
        });
    </script>
@endsection
