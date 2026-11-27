@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-7xl space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <p class="text-xs uppercase tracking-wider text-slate-400">REPORTS / ACADEMIC &amp; OPERATIONS</p>
            <h1 class="mt-1 text-2xl font-semibold text-slate-50">Duplicate Records Audit</h1>
            <p class="mt-1 text-sm text-slate-400">Detect duplicate enrollments and possible duplicate student profiles, inspect invoicing and payment status, and resolve un-invoiced duplicates safely.</p>
        </div>
        <div class="flex flex-wrap gap-2 print:hidden">
            <button type="button" onclick="window.print()" class="rounded-xl border border-slate-700 bg-slate-900 px-4 py-2 text-xs font-medium text-slate-200 hover:bg-slate-800 transition">
                Print / Save PDF
            </button>
            <a href="{{ route('admin.students.archived') }}" class="rounded-xl border border-slate-700 bg-slate-900 px-4 py-2 text-xs font-medium text-slate-200 hover:bg-slate-800 transition">
                Archived Students
            </a>
        </div>
    </div>

    <!-- Summary KPIs -->
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="rounded-2xl border border-slate-800 bg-slate-900/80 p-4">
            <div class="text-xs text-slate-400">Duplicate Enrollment Groups</div>
            <div class="mt-1 text-2xl font-bold text-amber-300">{{ number_format($summary['duplicate_enrollment_groups']) }}</div>
            <div class="mt-1 text-[11px] text-slate-500">{{ number_format($summary['duplicate_enrollment_rows']) }} enrollment row(s) involved</div>
        </div>
        <div class="rounded-2xl border border-slate-800 bg-slate-900/80 p-4">
            <div class="text-xs text-slate-400">Fixable Duplicate Enrollments</div>
            <div class="mt-1 text-2xl font-bold text-emerald-300">{{ number_format($summary['fixable_duplicate_enrollments']) }}</div>
            <div class="mt-1 text-[11px] text-slate-500">Rows with no linked invoice (safe to delete)</div>
        </div>
        <div class="rounded-2xl border border-slate-800 bg-slate-900/80 p-4">
            <div class="text-xs text-slate-400">Possible Duplicate Student Groups</div>
            <div class="mt-1 text-2xl font-bold text-indigo-300">{{ number_format($summary['duplicate_student_groups']) }}</div>
            <div class="mt-1 text-[11px] text-slate-500">{{ number_format($summary['duplicate_student_profiles']) }} student profile(s) matched</div>
        </div>
        <div class="rounded-2xl border border-slate-800 bg-slate-900/80 p-4">
            <div class="text-xs text-slate-400">Archivable Duplicate Profiles</div>
            <div class="mt-1 text-2xl font-bold text-cyan-300">{{ number_format($summary['archivable_duplicate_students']) }}</div>
            <div class="mt-1 text-[11px] text-slate-500">Zero active invoices &amp; zero payments</div>
        </div>
    </div>

    <!-- Filters -->
    <form method="GET" action="{{ route('admin.reports.duplicate-records') }}" class="rounded-2xl border border-slate-800 bg-slate-900/70 p-4 print:hidden">
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-5">
            <div class="lg:col-span-2">
                <label class="mb-1 block text-[11px] text-slate-400">Search student name, admission #, or ERP ID</label>
                <input type="search" name="search" value="{{ $filters['search'] }}" placeholder="e.g. Chikwiri or 2587"
                    class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-slate-100 placeholder:text-slate-500">
            </div>
            <div>
                <label class="mb-1 block text-[11px] text-slate-400">Academic Year (Enrollments)</label>
                <select name="academic_year" class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-slate-100">
                    <option value="">All years</option>
                    @foreach($academicYearOptions as $year)
                        <option value="{{ $year }}" @selected($filters['academic_year'] === (string) $year)>{{ $year }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="mb-1 block text-[11px] text-slate-400">Term (Enrollments)</label>
                <select name="term" class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-slate-100">
                    <option value="">All terms</option>
                    @foreach(['Term 1', 'Term 2', 'Term 3'] as $termOption)
                        <option value="{{ $termOption }}" @selected($filters['term'] === $termOption)>{{ $termOption }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="mb-1 block text-[11px] text-slate-400">Show Section</label>
                <select name="tab" class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-slate-100">
                    <option value="all" @selected($filters['tab'] === 'all')>Both Sections</option>
                    <option value="enrollments" @selected($filters['tab'] === 'enrollments')>Duplicate Enrollments Only</option>
                    <option value="students" @selected($filters['tab'] === 'students')>Possible Duplicate Students Only</option>
                </select>
            </div>
        </div>
        <div class="mt-3 flex justify-end gap-2 border-t border-slate-800 pt-3">
            <a href="{{ route('admin.reports.duplicate-records') }}" class="rounded-xl border border-slate-700 px-4 py-2 text-xs text-slate-300 hover:bg-slate-800">Clear</a>
            <button type="submit" class="rounded-xl bg-indigo-600 px-4 py-2 text-xs font-semibold text-white hover:bg-indigo-500">Apply Filters</button>
        </div>
    </form>

    <!-- Section 1: Duplicate Enrollments -->
    @if($filters['tab'] === 'all' || $filters['tab'] === 'enrollments')
    <section class="rounded-2xl border border-slate-800 bg-slate-900/80 overflow-hidden">
        <div class="border-b border-slate-800 px-5 py-4">
            <h2 class="text-base font-semibold text-slate-100">1. Duplicate Enrollments (Same Student, Same Year &amp; Term)</h2>
            <p class="mt-0.5 text-xs text-slate-400">Deleting an un-invoiced duplicate keeps the remaining enrollment and automatically syncs the student’s profile in Student Management. Rows with linked invoices are protected.</p>
        </div>

        @if($duplicateEnrollmentGroups->isEmpty())
            <div class="p-8 text-center text-sm text-emerald-300">No duplicate enrollments found for the selected filters.</div>
        @else
            <div class="divide-y divide-slate-800">
                @foreach($duplicateEnrollmentGroups as $group)
                    @php($student = $group['student'])
                    <div class="p-4">
                        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <a href="{{ route('admin.students.show', $student) }}" class="text-sm font-semibold text-indigo-300 hover:underline">
                                    {{ trim(($student->first_name ?? '') . ' ' . ($student->other_names ?? '') . ' ' . ($student->last_name ?? '')) }}
                                </a>
                                <span class="ml-2 text-xs text-slate-400">ERP ID #{{ $student->id }} · Admission # {{ $student->admission_number ?: '—' }}</span>
                            </div>
                            <span class="rounded-full border border-amber-700/70 bg-amber-950/40 px-2.5 py-0.5 text-[11px] text-amber-300">
                                {{ $group['academic_year'] }} · {{ $group['term'] }} · {{ $group['rows']->count() }} enrollments
                            </span>
                        </div>

                        <div class="overflow-x-auto">
                            <table class="min-w-full text-xs text-slate-200">
                                <thead>
                                    <tr class="border-b border-slate-800 text-left text-slate-400">
                                        <th class="py-2 pr-3 font-medium">Enrollment ID</th>
                                        <th class="py-2 pr-3 font-medium">Grade / Class</th>
                                        <th class="py-2 pr-3 font-medium">Residency</th>
                                        <th class="py-2 pr-3 font-medium">Status</th>
                                        <th class="py-2 pr-3 font-medium">Linked Invoices</th>
                                        <th class="py-2 pr-3 font-medium text-right">Invoiced</th>
                                        <th class="py-2 pr-3 font-medium text-right">Paid</th>
                                        <th class="py-2 pr-3 font-medium text-right">Balance</th>
                                        <th class="py-2 text-right font-medium print:hidden">Action</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-800/60">
                                    @foreach($group['rows'] as $row)
                                        @php($enr = $row['enrollment'])
                                        <tr>
                                            <td class="py-2 pr-3 font-mono text-slate-400">#{{ $enr->id }}</td>
                                            <td class="py-2 pr-3">{{ $enr->class?->grade ?? $enr->grade ?? '—' }} {{ $enr->class?->name ?? $enr->class_name ?? '' }}</td>
                                            <td class="py-2 pr-3">{{ $enr->isBoarder() ? 'Boarding' : 'Day' }}</td>
                                            <td class="py-2 pr-3 capitalize">{{ $enr->status }}</td>
                                            <td class="py-2 pr-3">
                                                @if($row['invoices_count'] > 0)
                                                    <span class="font-medium text-sky-300">{{ implode(', ', $row['invoice_numbers']) }}</span>
                                                @else
                                                    <span class="text-slate-500">No invoice</span>
                                                @endif
                                            </td>
                                            <td class="py-2 pr-3 text-right">${{ number_format($row['total_invoiced'], 2) }}</td>
                                            <td class="py-2 pr-3 text-right text-emerald-300">${{ number_format($row['total_paid'], 2) }}</td>
                                            <td class="py-2 pr-3 text-right text-amber-300">${{ number_format($row['total_balance'], 2) }}</td>
                                            <td class="py-2 text-right print:hidden">
                                                <div class="inline-flex items-center gap-2">
                                                    <a href="{{ route('admin.enrollments.show', $enr) }}" class="rounded-full bg-slate-800 px-2.5 py-1 text-[11px] text-slate-200 hover:bg-slate-700">View</a>
                                                    @can('delete', $enr)
                                                        @if($row['can_delete'])
                                                            <form method="POST" action="{{ route('admin.reports.duplicate-records.delete-enrollment', array_merge(['enrollment' => $enr], $filters)) }}"
                                                                onsubmit="return confirm('Delete duplicate enrollment #{{ $enr->id }} for {{ addslashes(trim(($student->first_name ?? '') . ' ' . ($student->last_name ?? ''))) }}? The remaining enrollment will be kept and synced to Student Management.');">
                                                                @csrf
                                                                @method('DELETE')
                                                                <button type="submit" class="rounded-full border border-rose-500/50 bg-rose-500/15 px-3 py-1 text-[11px] font-medium text-rose-200 hover:bg-rose-500/30 transition">
                                                                    Delete Duplicate
                                                                </button>
                                                            </form>
                                                        @else
                                                            <span class="rounded-full border border-slate-700 bg-slate-900 px-2.5 py-1 text-[10px] text-slate-400" title="Protected because invoices are linked to this enrollment.">
                                                                Linked invoice
                                                            </span>
                                                        @endif
                                                    @endcan
                                                </div>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </section>
    @endif

    <!-- Section 2: Possible Duplicate Student Profiles -->
    @if($filters['tab'] === 'all' || $filters['tab'] === 'students')
    <section class="rounded-2xl border border-slate-800 bg-slate-900/80 overflow-hidden">
        <div class="border-b border-slate-800 px-5 py-4">
            <h2 class="text-base font-semibold text-slate-100">2. Possible Duplicate Student Profiles (Different ERP IDs)</h2>
            <p class="mt-0.5 text-xs text-slate-400">Profiles sharing the same admission/registration number or exact full name. Profiles with zero active invoices and zero payments can be safely archived (reversible under Archived Students). Profiles with invoices or payments are protected for manual Finance review.</p>
        </div>

        @if($duplicateStudentGroups->isEmpty())
            <div class="p-8 text-center text-sm text-emerald-300">No possible duplicate student profiles found for the selected filters.</div>
        @else
            <div class="divide-y divide-slate-800">
                @foreach($duplicateStudentGroups as $group)
                    <div class="p-4">
                        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                            <div class="text-sm font-semibold text-slate-100">
                                {{ $group['match_value'] }}
                                <span class="ml-2 rounded-full border border-indigo-700/70 bg-indigo-950/50 px-2.5 py-0.5 text-[10px] font-normal text-indigo-300">{{ $group['match_reason'] }}</span>
                            </div>
                            <span class="text-xs text-slate-400">{{ $group['members']->count() }} matching profiles</span>
                        </div>

                        <div class="overflow-x-auto">
                            <table class="min-w-full text-xs text-slate-200">
                                <thead>
                                    <tr class="border-b border-slate-800 text-left text-slate-400">
                                        <th class="py-2 pr-3 font-medium">ERP ID</th>
                                        <th class="py-2 pr-3 font-medium">Student Name</th>
                                        <th class="py-2 pr-3 font-medium">Admission / Reg #</th>
                                        <th class="py-2 pr-3 font-medium">Grade / Class</th>
                                        <th class="py-2 pr-3 font-medium">Status</th>
                                        <th class="py-2 pr-3 font-medium text-center">Enrollments</th>
                                        <th class="py-2 pr-3 font-medium text-center">Invoices</th>
                                        <th class="py-2 pr-3 font-medium text-right">Invoiced</th>
                                        <th class="py-2 pr-3 font-medium text-right">Paid</th>
                                        <th class="py-2 pr-3 font-medium text-right">Balance</th>
                                        <th class="py-2 text-right font-medium print:hidden">Action</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-800/60">
                                    @foreach($group['members'] as $m)
                                        @php($s = $m['student'])
                                        @php($grade = $s->currentEnrollment?->class?->grade ?? $s->currentEnrollment?->grade ?? $s->grade)
                                        @php($className = $s->currentEnrollment?->class?->name ?? $s->currentEnrollment?->class_name ?? $s->class_name)
                                        <tr>
                                            <td class="py-2 pr-3 font-mono text-slate-400">#{{ $s->id }}</td>
                                            <td class="py-2 pr-3 font-medium">
                                                <a href="{{ route('admin.students.show', $s) }}" class="text-indigo-300 hover:underline">
                                                    {{ trim($s->first_name . ' ' . $s->other_names . ' ' . $s->last_name) }}
                                                </a>
                                            </td>
                                            <td class="py-2 pr-3">{{ $s->admission_number ?: ($s->registration_number ?: '—') }}</td>
                                            <td class="py-2 pr-3">{{ $grade ?: '—' }} {{ $className ?: '' }}</td>
                                            <td class="py-2 pr-3 capitalize">{{ $s->status }}</td>
                                            <td class="py-2 pr-3 text-center">{{ $m['enrollments_count'] }}</td>
                                            <td class="py-2 pr-3 text-center">
                                                @if($m['invoice_count'] > 0)
                                                    <span class="rounded-full bg-sky-500/15 px-2 py-0.5 text-sky-300">{{ $m['invoice_count'] }}</span>
                                                @else
                                                    <span class="text-slate-500">0</span>
                                                @endif
                                            </td>
                                            <td class="py-2 pr-3 text-right">${{ number_format($m['total_invoiced'], 2) }}</td>
                                            <td class="py-2 pr-3 text-right text-emerald-300">${{ number_format($m['total_paid'], 2) }}</td>
                                            <td class="py-2 pr-3 text-right text-amber-300">${{ number_format($m['total_balance'], 2) }}</td>
                                            <td class="py-2 text-right print:hidden">
                                                <div class="inline-flex items-center gap-2">
                                                    <a href="{{ route('admin.students.show', ['student' => $s, 'tab' => 'finance']) }}" class="rounded-full bg-slate-800 px-2.5 py-1 text-[11px] text-slate-200 hover:bg-slate-700">Finance</a>
                                                    @can('delete', $s)
                                                        @if($m['can_archive'])
                                                            <form method="POST" action="{{ route('admin.reports.duplicate-records.archive-student', array_merge(['student' => $s], $filters)) }}"
                                                                onsubmit="return confirm('Archive duplicate student profile {{ addslashes(trim($s->first_name . ' ' . $s->last_name)) }} (ERP ID #{{ $s->id }})? It has zero invoices and zero payments and can be restored anytime from Archived Students.');">
                                                                @csrf
                                                                <button type="submit" class="rounded-full border border-rose-500/50 bg-rose-500/15 px-3 py-1 text-[11px] font-medium text-rose-200 hover:bg-rose-500/30 transition">
                                                                    Archive Duplicate
                                                                </button>
                                                            </form>
                                                        @else
                                                            <span class="rounded-full border border-amber-700/60 bg-amber-950/40 px-2.5 py-1 text-[10px] text-amber-300" title="This profile has active invoices or completed payments. Review Finance first.">
                                                                Has billing
                                                            </span>
                                                        @endif
                                                    @endcan
                                                </div>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </section>
    @endif
</div>
@endsection
