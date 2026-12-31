@extends('layouts.app')

@section('content')
<div class="space-y-8">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-black text-slate-50 tracking-tight">Deputy Headmaster Dashboard</h1>
            <p class="text-slate-400 mt-1 text-sm">Academic administration, curriculum tracking, student enrollment & institutional operations</p>
        </div>
        <div class="flex items-center gap-3">
            <select class="rounded-lg border border-slate-700 bg-slate-800 text-slate-100 px-3 py-2 text-sm shadow-sm focus:outline-none focus:border-indigo-500">
                <option>This Term (Current)</option>
                <option>Last Term</option>
                <option>Current Academic Year</option>
            </select>
        </div>
    </div>

    <!-- Quick Navigation Bar for Executive Reports -->
    <div class="flex items-center gap-2 overflow-x-auto pb-2 border-b border-slate-800/80 text-xs scrollbar-none">
        <a href="#academic-overview-section" class="px-3.5 py-1.5 rounded-lg bg-indigo-600/30 text-indigo-200 border border-indigo-500/30 hover:bg-indigo-600/50 font-semibold transition shrink-0 flex items-center gap-1.5">
            <span>🎓 Academic Overview</span>
        </a>
        @if(isset($approvedChairRequisitions) && $approvedChairRequisitions->isNotEmpty())
            <a href="#procurement-chair-section" class="px-3.5 py-1.5 rounded-lg bg-emerald-500/20 text-emerald-200 border border-emerald-500/50 hover:bg-emerald-500/30 font-semibold transition shrink-0 flex items-center gap-1.5">
                <span class="w-2 h-2 rounded-full bg-emerald-400 animate-pulse"></span>
                <span>Procurement Chair Queue ({{ $approvedChairRequisitions->count() }})</span>
            </a>
        @endif
        @if(isset($pendingApprovalRequisitions) && $pendingApprovalRequisitions->isNotEmpty())
            <a href="#deputy-approvals-section" class="px-3.5 py-1.5 rounded-lg bg-amber-500/20 text-amber-200 border border-amber-500/50 hover:bg-amber-500/30 font-semibold transition shrink-0 flex items-center gap-1.5">
                <span class="w-2 h-2 rounded-full bg-amber-400 animate-pulse"></span>
                <span>Pending Approvals ({{ $pendingApprovalRequisitions->count() }})</span>
            </a>
        @endif
        <a href="#enrollment-reports-section" class="px-3.5 py-1.5 rounded-lg bg-slate-850 hover:bg-slate-800 text-slate-300 border border-slate-800 font-medium transition shrink-0 flex items-center gap-1.5">
            <span class="w-2 h-2 rounded-full bg-blue-400"></span>
            <span>Enrollment by Class, Stream & Gender</span>
        </a>
        <a href="#teachers-reports-section" class="px-3.5 py-1.5 rounded-lg bg-slate-850 hover:bg-slate-800 text-slate-300 border border-slate-800 font-medium transition shrink-0 flex items-center gap-1.5">
            <span class="w-2 h-2 rounded-full bg-emerald-400"></span>
            <span>Teachers Report</span>
        </a>
        <a href="#employees-reports-section" class="px-3.5 py-1.5 rounded-lg bg-slate-850 hover:bg-slate-800 text-slate-300 border border-slate-800 font-medium transition shrink-0 flex items-center gap-1.5">
            <span class="w-2 h-2 rounded-full bg-purple-400"></span>
            <span>Employees Report</span>
        </a>
        <a href="#bank-balances-section" class="px-3.5 py-1.5 rounded-lg bg-slate-850 hover:bg-slate-800 text-slate-300 border border-slate-800 font-medium transition shrink-0 flex items-center gap-1.5">
            <span class="w-2 h-2 rounded-full bg-emerald-400"></span>
            <span>Bank Balance Summary</span>
        </a>
        <a href="#academic-projects-section" class="px-3.5 py-1.5 rounded-lg bg-slate-850 hover:bg-slate-800 text-slate-300 border border-slate-800 font-medium transition shrink-0 flex items-center gap-1.5">
            <span class="w-2 h-2 rounded-full bg-indigo-400"></span>
            <span>Projects & Curriculum</span>
        </a>
    </div>

    @if(isset($approvedChairRequisitions) && $approvedChairRequisitions->isNotEmpty())
        <!-- Procurement Chair (Deputy Head) Approved Queue -->
        <section id="procurement-chair-section" class="rounded-2xl border-2 border-emerald-500/60 bg-emerald-950/25 p-5 shadow-lg space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-3">
                    <span class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-emerald-500 text-slate-950 font-black text-sm shadow">
                        {{ $approvedChairRequisitions->count() }}
                    </span>
                    <div>
                        <h2 class="text-base font-bold text-emerald-200">Procurement Chair Queue — Approved Requisitions Ready for Action</h2>
                        <p class="text-xs text-emerald-200/80">These requisitions have been authorized and routed to you as Procurement Chair to initiate RFQs or Purchase Orders.</p>
                    </div>
                </div>
                <a href="{{ route('admin.procurement.index', ['status' => 'approved']) }}" class="rounded-lg border border-emerald-500/50 bg-emerald-500/15 px-3 py-1.5 text-xs font-semibold text-emerald-200 hover:bg-emerald-500/25 transition">
                    Open Procurement Hub →
                </a>
            </div>
            <div class="space-y-2.5">
                @foreach($approvedChairRequisitions as $req)
                    <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-800 bg-slate-900/90 px-4 py-3 text-xs">
                        <div class="min-w-0 flex-1 space-y-0.5">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-mono font-bold text-emerald-300">{{ $req->requisition_number }}</span>
                                <span class="text-slate-200 font-semibold">{{ $req->requester?->name ?? 'Staff' }}</span>
                                <span class="rounded-full bg-slate-800 px-2 py-0.5 text-[10px] text-slate-300">{{ $req->department?->name ?? 'General' }}</span>
                                <span class="text-[11px] text-slate-400">· {{ $req->items_count }} item{{ $req->items_count === 1 ? '' : 's' }} · Approved {{ $req->updated_at?->diffForHumans() }}</span>
                            </div>
                            <p class="text-[11px] text-slate-400 truncate">{{ \Illuminate\Support\Str::limit($req->purpose, 110) }}</p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2 shrink-0">
                            <a href="{{ route('admin.procurement.requisitions.ai-quotes', $req) }}" class="rounded-lg bg-indigo-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-indigo-500 transition">
                                ✨ Upload Quotes (AI)
                            </a>
                            <a href="{{ route('admin.procurement.requisitions.show', $req) }}" class="rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-emerald-500 transition">
                                Open &amp; Action →
                            </a>
                        </div>
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    @if(isset($pendingApprovalRequisitions) && $pendingApprovalRequisitions->isNotEmpty())
        <!-- Pending Approvals Panel on Deputy Head Dashboard -->
        <section id="deputy-approvals-section" class="rounded-2xl border border-amber-500/50 bg-amber-950/20 p-5 space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-sm font-bold text-amber-200">Requisitions Awaiting Authorization ({{ $pendingApprovalRequisitions->count() }})</h2>
                    <p class="text-xs text-amber-200/80">Submitted or On Hold requisitions requiring superior review.</p>
                </div>
                <a href="{{ route('admin.procurement.index', ['status' => 'submitted']) }}" class="text-xs font-semibold text-amber-300 hover:underline">View All Pending →</a>
            </div>
            <div class="space-y-2">
                @foreach($pendingApprovalRequisitions as $req)
                    <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-800 bg-slate-900/90 px-4 py-2.5 text-xs">
                        <div class="min-w-0 flex-1">
                            <span class="font-mono font-bold text-indigo-300">{{ $req->requisition_number }}</span>
                            <span class="mx-1.5 text-slate-200 font-semibold">{{ $req->requester?->name ?? 'Staff' }}</span>
                            <span class="rounded-full bg-amber-500/20 px-2 py-0.5 text-[10px] font-semibold text-amber-300">{{ $req->status === 'on_hold' ? 'On Hold' : 'Pending Review' }}</span>
                            <span class="ml-1.5 text-slate-400">{{ \Illuminate\Support\Str::limit($req->purpose, 75) }}</span>
                        </div>
                        <a href="{{ route('admin.procurement.requisitions.show', $req) }}" class="rounded-lg bg-amber-500 px-3 py-1 text-xs font-bold text-slate-950 hover:bg-amber-400 transition">
                            Review →
                        </a>
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    <!-- Academic Performance Overview -->
    <div id="academic-overview-section" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
        <div class="rounded-2xl border border-slate-800 bg-slate-900/80 p-6">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-slate-400">Average Grade</p>
                    <p class="text-3xl font-black text-slate-50 mt-1">{{ $stats['academic_performance']['average_grade'] }}</p>
                    <p class="text-xs text-green-400 mt-2 font-medium">↑ 3% from last term</p>
                </div>
                <div class="w-12 h-12 bg-blue-500/20 rounded-full flex items-center justify-center">
                    <svg class="w-6 h-6 text-blue-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"></path>
                    </svg>
                </div>
            </div>
        </div>

        <div class="rounded-2xl border border-slate-800 bg-slate-900/80 p-6">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-slate-400">Pass Rate</p>
                    <p class="text-3xl font-black text-slate-50 mt-1">{{ $stats['academic_performance']['pass_rate'] }}</p>
                    <p class="text-xs text-green-400 mt-2 font-medium">↑ 2% from last term</p>
                </div>
                <div class="w-12 h-12 bg-green-500/20 rounded-full flex items-center justify-center">
                    <svg class="w-6 h-6 text-green-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                </div>
            </div>
        </div>

        <div class="rounded-2xl border border-slate-800 bg-slate-900/80 p-6">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-slate-400">Top Performers</p>
                    <p class="text-3xl font-black text-slate-50 mt-1">{{ $stats['academic_performance']['top_performers'] }}</p>
                    <p class="text-xs text-slate-400 mt-2">Students with A+ average</p>
                </div>
                <div class="w-12 h-12 bg-yellow-500/20 rounded-full flex items-center justify-center">
                    <svg class="w-6 h-6 text-yellow-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 3v4M3 5h4M6 17v4m-2-2h4m5-16l2.286 6.857L21 12l-5.714 2.143L13 21l-2.286-6.857L5 12l5.714-2.143L13 3z"></path>
                    </svg>
                </div>
            </div>
        </div>

        <div class="rounded-2xl border border-slate-800 bg-slate-900/80 p-6 hover:border-slate-700 transition cursor-pointer group"
             onclick="LeadershipDrilldown.open('teachers', { status: 1 }, 'Active Teaching Staff', 'All active educators currently deployed', null, '{{ route('admin.teachers.index') }}')">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-slate-400 group-hover:text-purple-400 transition">Total Teachers</p>
                    <p class="text-3xl font-black text-slate-50 mt-1">{{ number_format($stats['teacher_performance']['total_teachers']) }}</p>
                    <p class="text-xs text-green-400 mt-2 font-medium">{{ $stats['teacher_performance']['active_teachers'] }} active ↗</p>
                </div>
                <div class="w-12 h-12 bg-purple-500/20 rounded-full flex items-center justify-center">
                    <svg class="w-6 h-6 text-purple-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path>
                    </svg>
                </div>
            </div>
        </div>
    </div>

    <!-- 1. ENROLLMENT REPORTS BY CLASS, GENDER & STREAM -->
    @include('admin.dashboard.partials.enrollment-report')

    <!-- 2. TEACHERS REPORTS -->
    @include('admin.dashboard.partials.teachers-report')

    <!-- 3. EMPLOYEES REPORTS -->
    @include('admin.dashboard.partials.employees-report')

    <!-- 4. BANK BALANCE SUMMARY -->
    @include('admin.dashboard.partials.bank-balance-summary')

    <!-- Academic & Infrastructure Project Management Section -->
    <div id="academic-projects-section" class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <!-- Academic Projects -->
        <div class="rounded-2xl border border-slate-800 bg-slate-900/80 p-6">
            <h3 class="text-lg font-semibold text-slate-50 mb-4">Academic Initiatives & Projects</h3>
            <div class="space-y-4">
                <div class="flex items-center justify-between">
                    <span class="text-sm text-slate-300">Active Projects</span>
                    <span class="bg-blue-500/20 text-blue-400 px-2 py-1 rounded-full text-xs font-medium">{{ $stats['projects']['academic_active'] ?? 0 }}</span>
                </div>
                <div class="flex items-center justify-between">
                    <span class="text-sm text-slate-300">Completed This Term</span>
                    <span class="bg-green-500/20 text-green-400 px-2 py-1 rounded-full text-xs font-medium">{{ $stats['projects']['academic_completed'] ?? 0 }}</span>
                </div>
                <div class="w-full bg-slate-700 rounded-full h-2">
                    <div class="bg-blue-500 h-2 rounded-full" style="width: {{ ($stats['projects']['academic_total'] ?? 0) > 0 ? (($stats['projects']['academic_completed'] ?? 0) / ($stats['projects']['academic_total'] ?? 1)) * 100 : 0 }}%"></div>
                </div>
                <a href="{{ route('admin.projects.index', ['project_type' => 'academic']) }}" class="w-full block text-center bg-indigo-500 text-white rounded-lg px-4 py-2 text-sm font-medium hover:bg-indigo-600 transition">
                    View Academic Projects
                </a>
            </div>
        </div>

        <!-- Infrastructure Projects -->
        <div class="rounded-2xl border border-slate-800 bg-slate-900/80 p-6">
            <h3 class="text-lg font-semibold text-slate-50 mb-4">Infrastructure & Facilities Projects</h3>
            <div class="space-y-4">
                <div class="flex items-center justify-between">
                    <span class="text-sm text-slate-300">In Progress</span>
                    <span class="bg-orange-500/20 text-orange-400 px-2 py-1 rounded-full text-xs font-medium">{{ $stats['projects']['infrastructure_active'] ?? 0 }}</span>
                </div>
                <div class="flex items-center justify-between">
                    <span class="text-sm text-slate-300">Budget Utilization</span>
                    <span class="text-sm font-semibold text-slate-50">{{ ($stats['projects']['infrastructure_budget'] ?? 0) > 0 ? round((($stats['projects']['infrastructure_spent'] ?? 0) / ($stats['projects']['infrastructure_budget'] ?? 1)) * 100, 1) : 0 }}%</span>
                </div>
                <div class="w-full bg-slate-700 rounded-full h-2">
                    <div class="bg-orange-500 h-2 rounded-full" style="width: {{ ($stats['projects']['infrastructure_budget'] ?? 0) > 0 ? min(100, (($stats['projects']['infrastructure_spent'] ?? 0) / ($stats['projects']['infrastructure_budget'] ?? 1)) * 100) : 0 }}%"></div>
                </div>
                <a href="{{ route('admin.projects.index', ['project_type' => 'infrastructure']) }}" class="w-full block text-center bg-orange-500 text-white rounded-lg px-4 py-2 text-sm font-medium hover:bg-orange-600 transition">
                    View Infrastructure Projects
                </a>
            </div>
        </div>
    </div>

    <!-- Management Sections -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <!-- Schemes of Work -->
        <div class="rounded-2xl border border-slate-800 bg-gradient-to-br from-cyan-500/20 via-slate-900 to-slate-950 p-6">
            <h3 class="text-lg font-semibold text-slate-50 mb-4">Schemes of Work</h3>
            <div class="space-y-3">
                <div class="flex items-center justify-between">
                    <span class="text-sm text-slate-300">Total Schemes</span>
                    <span class="bg-slate-500/20 text-slate-400 px-2 py-1 rounded-full text-xs font-medium">{{ $schemesStats['total'] }}</span>
                </div>
                <div class="flex items-center justify-between">
                    <span class="text-sm text-slate-300">Pending Review</span>
                    <span class="bg-amber-500/20 text-amber-400 px-2 py-1 rounded-full text-xs font-medium">{{ $schemesStats['submitted'] }}</span>
                </div>
                <div class="flex items-center justify-between">
                    <span class="text-sm text-slate-300">Approved</span>
                    <span class="bg-green-500/20 text-green-400 px-2 py-1 rounded-full text-xs font-medium">{{ $schemesStats['approved'] }}</span>
                </div>
                <a href="{{ route('admin.schemes-of-work.index') }}" class="w-full block text-center bg-cyan-500 text-white rounded-lg px-4 py-2 text-sm font-medium hover:bg-cyan-600 transition">
                    Review Schemes
                </a>
            </div>
        </div>

        <!-- Teacher Performance -->
        <div class="rounded-2xl border border-slate-800 bg-slate-900/80 p-6">
            <h3 class="text-lg font-semibold text-slate-50 mb-4">Teacher Performance</h3>
            <div class="space-y-4">
                <div class="flex items-center justify-between">
                    <span class="text-sm text-slate-300">Pending Evaluations</span>
                    <span class="bg-yellow-500/20 text-yellow-400 px-2 py-1 rounded-full text-xs font-medium">{{ $stats['teacher_performance']['pending_evaluations'] }}</span>
                </div>
                <div class="w-full bg-slate-700 rounded-full h-2">
                    <div class="bg-green-500 h-2 rounded-full" style="width: 75%"></div>
                </div>
                <p class="text-xs text-slate-400">75% of teachers evaluated this term</p>
                <a href="{{ route('admin.teachers.index') }}" class="w-full block text-center bg-blue-500 text-white rounded-lg px-4 py-2 text-sm font-medium hover:bg-blue-600 transition">
                    View Teacher Reports
                </a>
            </div>
        </div>

        <!-- Curriculum Status -->
        <div class="rounded-2xl border border-slate-800 bg-slate-900/80 p-6">
            <h3 class="text-lg font-semibold text-slate-50 mb-4">Curriculum Status</h3>
            <div class="space-y-4">
                <div class="flex items-center justify-between">
                    <span class="text-sm text-slate-300">Total Subjects</span>
                    <span class="bg-blue-500/20 text-blue-400 px-2 py-1 rounded-full text-xs font-medium">{{ $stats['curriculum_status']['total_subjects'] }}</span>
                </div>
                <div class="flex items-center justify-between">
                    <span class="text-sm text-slate-300">Pending Updates</span>
                    <span class="bg-orange-500/20 text-orange-400 px-2 py-1 rounded-full text-xs font-medium">{{ $stats['curriculum_status']['pending_updates'] }}</span>
                </div>
                <a href="/admin/subjects" class="w-full block text-center bg-slate-800 text-slate-300 rounded-lg px-4 py-2 text-sm font-medium hover:bg-slate-700 transition">
                    Manage Curriculum
                </a>
            </div>
        </div>
    </div>

    <!-- Discipline Cases -->
    <div class="rounded-2xl border border-slate-800 bg-slate-900/80 p-6">
        <h3 class="text-lg font-semibold text-slate-50 mb-4">Discipline Cases Overview</h3>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div class="text-center p-3 rounded-xl bg-slate-950/60 border border-slate-800">
                <div class="text-2xl font-bold text-slate-50">{{ $stats['discipline_cases']['total_cases'] }}</div>
                <p class="text-xs text-slate-400 mt-1">Total Reported</p>
            </div>
            <div class="text-center p-3 rounded-xl bg-slate-950/60 border border-slate-800">
                <div class="text-2xl font-bold text-green-400">{{ $stats['discipline_cases']['resolved_cases'] }}</div>
                <p class="text-xs text-slate-400 mt-1">Resolved</p>
            </div>
            <div class="text-center p-3 rounded-xl bg-slate-950/60 border border-slate-800">
                <div class="text-2xl font-bold text-orange-400">{{ $stats['discipline_cases']['pending_cases'] }}</div>
                <p class="text-xs text-slate-400 mt-1">Action Pending</p>
            </div>
        </div>
    </div>

    <!-- Recent Submitted Schemes of Work -->
    @if($recentSubmittedSchemes->count() > 0)
    <div class="rounded-2xl border border-slate-800 bg-slate-900/80 p-6">
        <div class="flex items-center justify-between mb-4">
            <h3 class="text-lg font-semibold text-slate-50">Schemes Pending Review</h3>
            <a href="{{ route('admin.schemes-of-work.index') }}" class="text-xs text-cyan-400 hover:text-cyan-300 transition">View All &rarr;</a>
        </div>
        <div class="space-y-3">
            @foreach($recentSubmittedSchemes as $scheme)
                <a href="{{ route('admin.schemes-of-work.show', $scheme) }}" class="flex items-center justify-between py-3 border-b border-slate-800 last:border-0 hover:bg-slate-800/40 -mx-6 px-6 transition">
                    <div class="flex items-center gap-3">
                        <div class="w-2 h-2 bg-amber-400 rounded-full"></div>
                        <div>
                            <p class="text-sm text-slate-200">{{ $scheme->teacher->full_name ?? 'Unknown' }}</p>
                            <p class="text-xs text-slate-400">{{ $scheme->title }} - {{ $scheme->subject->name ?? '' }} ({{ $scheme->schoolClass->name ?? '' }})</p>
                        </div>
                    </div>
                    <span class="text-xs text-slate-500">{{ $scheme->submitted_at?->diffForHumans() }}</span>
                </a>
            @endforeach
        </div>
    </div>
    @endif
</div>

<!-- Interactive Drilldown Modal Component -->
@include('admin.dashboard.partials.drilldown-modal')
@endsection
