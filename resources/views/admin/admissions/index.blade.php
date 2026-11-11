@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-7xl space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div><h1 class="text-xl font-semibold text-slate-50">2027 Admissions</h1><p class="mt-1 text-sm text-slate-400">Review Form 1 and Form 5 applications, class places and accepted offers.</p></div>
        @can('admissions.create')<a href="{{ route('admin.admissions.create') }}" class="rounded-lg bg-indigo-500 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-400">Record application</a>@endcan
    </div>

    <div class="grid grid-cols-2 gap-3 md:grid-cols-4 xl:grid-cols-7">
        @foreach(['submitted'=>'Submitted','incomplete'=>'Incomplete','under_review'=>'Under review','waitlisted'=>'Waitlisted','accepted'=>'Accepted','rejected'=>'Rejected','enrolled'=>'Enrolled'] as $key=>$label)
            <div class="rounded-xl border border-slate-800 bg-slate-900/80 p-3"><p class="text-xs text-slate-400">{{ $label }}</p><p class="mt-1 text-xl font-semibold text-slate-100">{{ $counts[$key] ?? 0 }}</p></div>
        @endforeach
    </div>

    <section class="rounded-xl border border-slate-800 bg-slate-900/80 p-4">
        <div class="mb-3 flex flex-wrap items-end justify-between gap-3">
            <div><h2 class="font-semibold text-slate-100">Class capacity · {{ request('academic_year', '2027') }}</h2><p class="mt-1 text-xs text-slate-400">Allocated places count active enrollments and accepted offers. A blank class limit means no cap.</p></div>
            <a href="{{ route('admin.classes.index') }}" class="text-xs font-medium text-indigo-300 hover:text-indigo-200">Manage classes and limits →</a>
        </div>
        @if($classes->isEmpty())<p class="rounded-lg border border-amber-500/30 bg-amber-500/5 p-3 text-sm text-amber-200">Set up 2027 Form 1 and Form 5 classes before accepting offers.</p>
        @else
            <div class="grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-3">
                @foreach($classes as $class)
                    @php($snapshot = $class->capacity_snapshot)
                    <div class="rounded-lg border {{ $snapshot['over_capacity'] ? 'border-red-500/50' : (($snapshot['full'] || $snapshot['nearly_full']) ? 'border-amber-500/40' : 'border-slate-700') }} bg-slate-950/40 p-3">
                        <div class="flex items-center justify-between gap-2"><span class="text-sm font-medium text-slate-100">{{ $class->grade }} · {{ $class->name }}</span><span class="text-[11px] text-slate-400">{{ $class->academic_year }}</span></div>
                        @if($snapshot['capacity'] === null)<p class="mt-2 text-xs text-slate-400">{{ $snapshot['allocated'] }} allocated · no limit set</p>
                        @else
                            <p class="mt-2 text-xs {{ $snapshot['full'] ? 'text-amber-200' : 'text-emerald-200' }}">{{ $snapshot['allocated'] }} / {{ $snapshot['capacity'] }} places · {{ $snapshot['available'] }} available</p>
                            <div class="mt-2 h-1.5 overflow-hidden rounded bg-slate-800"><div class="h-full {{ $snapshot['full'] ? 'bg-amber-400' : 'bg-emerald-400' }}" style="width: {{ min(100, $snapshot['capacity'] ? ($snapshot['allocated'] / $snapshot['capacity']) * 100 : 0) }}%"></div></div>
                            @if($snapshot['over_capacity'])<p class="mt-1 text-[11px] font-medium text-red-300">Over configured capacity</p>@elseif($snapshot['full'])<p class="mt-1 text-[11px] font-medium text-amber-300">Full · waitlist or authorized override required</p>@elseif($snapshot['nearly_full'])<p class="mt-1 text-[11px] font-medium text-amber-300">Nearly full · only {{ $snapshot['available'] }} place(s) remain</p>@endif
                        @endif
                    </div>
                @endforeach
            </div>
        @endif
    </section>

    <form method="GET" class="grid grid-cols-1 gap-3 rounded-xl border border-slate-800 bg-slate-900/80 p-4 md:grid-cols-5">
        <input name="search" value="{{ request('search') }}" placeholder="Name, guardian phone, or application reference" class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100">
        <select name="academic_year" class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100"><option value="2027">2027</option></select>
        <select name="entry_form" class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100"><option value="">All intakes</option><option value="Form 1" @selected(request('entry_form')==='Form 1')>Form 1</option><option value="Form 5" @selected(request('entry_form')==='Form 5')>Form 5</option></select>
        <select name="status" class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100"><option value="">All statuses</option>@foreach($statuses as $status)<option value="{{ $status }}" @selected(request('status')===$status)>{{ str($status)->replace('_',' ')->title() }}</option>@endforeach</select>
        <button class="rounded-lg bg-slate-700 px-4 py-2 text-sm font-medium text-white hover:bg-slate-600">Filter applications</button>
    </form>

    <div class="overflow-hidden rounded-xl border border-slate-800 bg-slate-900/80">
        <div class="overflow-x-auto"><table class="w-full min-w-[850px] text-left text-sm">
            <thead class="bg-slate-950/70 text-xs uppercase text-slate-400"><tr><th class="px-4 py-3">Application</th><th class="px-4 py-3">Applicant</th><th class="px-4 py-3">Intake</th><th class="px-4 py-3">Requested class</th><th class="px-4 py-3">Documents</th><th class="px-4 py-3">Status</th><th class="px-4 py-3"></th></tr></thead>
            <tbody class="divide-y divide-slate-800">
                @forelse($applications as $application)
                    <tr><td class="px-4 py-3 font-mono text-xs text-indigo-200">{{ $application->application_number }}<span class="mt-1 block font-sans text-[11px] text-slate-500">{{ $application->submitted_at?->format('d M Y') }}</span></td><td class="px-4 py-3 text-slate-100">{{ $application->student_first_name }} {{ $application->student_other_names }} {{ $application->student_last_name }}<span class="mt-1 block text-xs text-slate-400">Guardian: {{ $application->guardian_phone }}</span></td><td class="px-4 py-3 text-slate-300">{{ $application->entry_form }} · {{ ucfirst($application->residency) }}</td><td class="px-4 py-3 text-slate-300">{{ $application->requestedClass ? $application->requestedClass->grade.' · '.$application->requestedClass->name : 'Not assigned' }}</td><td class="px-4 py-3 text-xs {{ $application->is_complete ? 'text-emerald-300' : 'text-amber-300' }}">{{ $application->documents->count() }} uploaded · {{ $application->is_complete ? 'Complete' : 'Review required' }}</td><td class="px-4 py-3"><span class="rounded-full bg-slate-800 px-2.5 py-1 text-xs text-slate-200">{{ str($application->status)->replace('_',' ')->title() }}</span></td><td class="px-4 py-3 text-right"><a href="{{ route('admin.admissions.show', $application) }}" class="rounded-lg border border-slate-700 px-3 py-1.5 text-xs text-slate-100 hover:bg-slate-800">Review</a></td></tr>
                @empty
                    <tr><td colspan="7" class="px-4 py-10 text-center text-sm text-slate-400">No applications match these filters.</td></tr>
                @endforelse
            </tbody>
        </table></div>
        <div class="border-t border-slate-800 p-4">{{ $applications->links() }}</div>
    </div>
</div>
@endsection
