@extends('layouts.app')

@section('content')
    <div class="space-y-6">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Academics / Data Hygiene</p>
                <h1 class="text-2xl font-bold text-slate-100 mt-0.5">Standardize Class &amp; Stream Names</h1>
                <p class="text-xs text-slate-400 mt-1">Preview and safely standardize bare stream names (e.g. <code>West</code> → <code>Form 1 West</code>) and typos (e.g. <code>Lowers 6 Sciences</code> → <code>Lower 6 Sciences</code>) in one click.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('admin.classes.index') }}" class="rounded-lg border border-slate-700 bg-slate-800 px-3.5 py-2 text-xs font-medium text-slate-200 hover:bg-slate-700 transition">← Back to Classes</a>
                @php $totalPending = count($classChanges) + count($studentChanges) + count($enrollmentChanges); @endphp
                @if($totalPending > 0)
                    <form method="POST" action="{{ route('admin.classes.standardize.apply') }}" onsubmit="return confirm('Standardize {{ $totalPending }} class/stream name(s)? No records will be deleted and this action is logged to the Audit Trail.');">
                        @csrf
                        <button type="submit" class="rounded-lg bg-emerald-600 px-4 py-2 text-xs font-semibold text-white hover:bg-emerald-500 transition">
                            Standardize All ({{ number_format($totalPending) }})
                        </button>
                    </form>
                @endif
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div class="rounded-2xl border border-slate-800 bg-slate-900/80 p-4">
                <div class="text-[11px] uppercase tracking-wider text-slate-400">Class Register Rows</div>
                <div class="mt-1 text-2xl font-bold {{ count($classChanges) > 0 ? 'text-amber-300' : 'text-emerald-400' }}">{{ number_format(count($classChanges)) }}</div>
            </div>
            <div class="rounded-2xl border border-slate-800 bg-slate-900/80 p-4">
                <div class="text-[11px] uppercase tracking-wider text-slate-400">Student Profiles</div>
                <div class="mt-1 text-2xl font-bold {{ count($studentChanges) > 0 ? 'text-amber-300' : 'text-emerald-400' }}">{{ number_format(count($studentChanges)) }}</div>
            </div>
            <div class="rounded-2xl border border-slate-800 bg-slate-900/80 p-4">
                <div class="text-[11px] uppercase tracking-wider text-slate-400">Active Enrollments</div>
                <div class="mt-1 text-2xl font-bold {{ count($enrollmentChanges) > 0 ? 'text-amber-300' : 'text-emerald-400' }}">{{ number_format(count($enrollmentChanges)) }}</div>
            </div>
        </div>

        @if($totalPending === 0)
            <div class="rounded-2xl border border-emerald-500/30 bg-emerald-950/30 p-5 text-sm text-emerald-300">
                All clear — every class register entry, student profile, and active enrollment already uses clean standardized class names.
            </div>
        @else
            @if(count($classChanges) > 0)
                <section class="rounded-2xl border border-slate-800 bg-slate-900/80 p-5 space-y-3">
                    <h2 class="text-sm font-semibold text-slate-100">Class Register Changes ({{ count($classChanges) }})</h2>
                    <div class="overflow-x-auto">
                        <table class="min-w-full text-xs text-slate-200">
                            <thead><tr class="border-b border-slate-800 text-slate-400 text-left"><th class="py-2 pr-3">Class</th><th class="py-2 pr-3">Current Name</th><th class="py-2">Standardized Name</th></tr></thead>
                            <tbody>
                                @foreach($classChanges as $row)
                                    <tr class="border-b border-slate-800/60">
                                        <td class="py-2 pr-3">{{ $row['label'] }}</td>
                                        <td class="py-2 pr-3 text-rose-300 font-mono">{{ $row['old_name'] }}</td>
                                        <td class="py-2 text-emerald-400 font-mono font-semibold">{{ $row['new_name'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            @endif

            @if(count($studentChanges) > 0)
                <section class="rounded-2xl border border-slate-800 bg-slate-900/80 p-5 space-y-3">
                    <h2 class="text-sm font-semibold text-slate-100">Student Profile Changes (showing up to 50 of {{ count($studentChanges) }})</h2>
                    <div class="overflow-x-auto">
                        <table class="min-w-full text-xs text-slate-200">
                            <thead><tr class="border-b border-slate-800 text-slate-400 text-left"><th class="py-2 pr-3">Student</th><th class="py-2 pr-3">Current Class</th><th class="py-2">Standardized Class</th></tr></thead>
                            <tbody>
                                @foreach(array_slice($studentChanges, 0, 50) as $row)
                                    <tr class="border-b border-slate-800/60">
                                        <td class="py-2 pr-3">{{ $row['label'] }}</td>
                                        <td class="py-2 pr-3 text-rose-300 font-mono">{{ $row['old_name'] }}</td>
                                        <td class="py-2 text-emerald-400 font-mono font-semibold">{{ $row['new_name'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            @endif

            @if(count($enrollmentChanges) > 0)
                <section class="rounded-2xl border border-slate-800 bg-slate-900/80 p-5 space-y-3">
                    <h2 class="text-sm font-semibold text-slate-100">Active Enrollment Changes (showing up to 50 of {{ count($enrollmentChanges) }})</h2>
                    <div class="overflow-x-auto">
                        <table class="min-w-full text-xs text-slate-200">
                            <thead><tr class="border-b border-slate-800 text-slate-400 text-left"><th class="py-2 pr-3">Enrollment</th><th class="py-2 pr-3">Current Class</th><th class="py-2">Standardized Class</th></tr></thead>
                            <tbody>
                                @foreach(array_slice($enrollmentChanges, 0, 50) as $row)
                                    <tr class="border-b border-slate-800/60">
                                        <td class="py-2 pr-3">{{ $row['label'] }}</td>
                                        <td class="py-2 pr-3 text-rose-300 font-mono">{{ $row['old_name'] }}</td>
                                        <td class="py-2 text-emerald-400 font-mono font-semibold">{{ $row['new_name'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            @endif
        @endif
    </div>
@endsection
