@extends('layouts.app')

@section('content')
    <style>
        @media print {
            aside, header, nav, .no-print { display: none !important; }
            main { padding: 0 !important; }
            body { background: white !important; color: #0f172a !important; }
            .qr-print-card { break-inside: avoid; border: 2px solid #cbd5e1 !important; background: #ffffff !important; color: #0f172a !important; }
        }
    </style>

    <div class="space-y-6">
        <div class="no-print flex flex-col sm:flex-row sm:items-end sm:justify-between gap-4">
            <div>
                <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Mobile Apps &amp; Portal Access</p>
                <h1 class="text-2xl font-bold text-slate-100 mt-0.5">Parent &amp; Teacher App QR Codes</h1>
                <p class="text-xs text-slate-400 mt-1">Share links or print QR posters so parents and teachers can install the Hande High app on their phones.</p>
            </div>
            <button type="button" onclick="window.print()" class="inline-flex items-center gap-1.5 rounded-lg bg-indigo-600 px-4 py-2 text-xs font-semibold text-white hover:bg-indigo-500 transition">
                Print QR Posters
            </button>
        </div>

        {{-- QR Code Cards --}}
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            {{-- Parent App QR Card --}}
            <div class="qr-print-card rounded-2xl border border-slate-800 bg-slate-900/80 p-6 space-y-4">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <span class="inline-flex rounded-full border border-emerald-500/40 bg-emerald-500/15 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-300">Parent &amp; Guardian App</span>
                        <h2 class="mt-2 text-lg font-bold text-slate-100">{{ $school->display_name ?: $school->name }} — Parent Portal</h2>
                        <p class="text-xs text-slate-400 mt-0.5">Scan with phone camera to install. First-time parents activate using their registered mobile number + child's surname.</p>
                    </div>
                </div>

                <div class="flex flex-col sm:flex-row items-center gap-5">
                    <div class="rounded-2xl bg-white p-3 shadow-md shrink-0">
                        <div id="qrParentCanvas" data-qr-url="{{ $parentAppUrl }}" class="w-44 h-44 flex items-center justify-center"></div>
                    </div>
                    <div class="flex-1 space-y-3 text-xs min-w-0 w-full">
                        <div>
                            <div class="text-[11px] text-slate-400 mb-1">Direct Install Link</div>
                            <input type="text" readonly value="{{ $parentAppUrl }}" id="parentAppUrlInput"
                                   class="w-full rounded-lg border border-slate-700 bg-slate-950/60 px-3 py-1.5 font-mono text-[11px] text-slate-200">
                        </div>
                        <div class="no-print flex flex-wrap gap-2">
                            <button type="button" onclick="copyAppLink('parentAppUrlInput', this)" class="rounded-lg border border-slate-700 bg-slate-800 px-3 py-1.5 text-xs font-semibold text-slate-100 hover:bg-slate-700 transition">
                                Copy Link
                            </button>
                            <a href="https://wa.me/?text={{ rawurlencode($parentShareText) }}" target="_blank" rel="noopener noreferrer"
                               class="rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-emerald-500 transition">
                                Share via WhatsApp
                            </a>
                            <a href="{{ $parentAppUrl }}" target="_blank" class="rounded-lg border border-slate-700 bg-slate-800 px-3 py-1.5 text-xs font-medium text-slate-200 hover:bg-slate-700 transition">
                                Preview Page
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Teacher App QR Card --}}
            <div class="qr-print-card rounded-2xl border border-slate-800 bg-slate-900/80 p-6 space-y-4">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <span class="inline-flex rounded-full border border-sky-500/40 bg-sky-500/15 px-2.5 py-0.5 text-[11px] font-semibold text-sky-300">Teacher App</span>
                        <h2 class="mt-2 text-lg font-bold text-slate-100">{{ $school->display_name ?: $school->name }} — Teacher Portal</h2>
                        <p class="text-xs text-slate-400 mt-0.5">Scan to install on phone or laptop. Teachers sign in with admin-issued email &amp; password, then set a personal password on first login.</p>
                    </div>
                </div>

                <div class="flex flex-col sm:flex-row items-center gap-5">
                    <div class="rounded-2xl bg-white p-3 shadow-md shrink-0">
                        <div id="qrTeacherCanvas" data-qr-url="{{ $teacherAppUrl }}" class="w-44 h-44 flex items-center justify-center"></div>
                    </div>
                    <div class="flex-1 space-y-3 text-xs min-w-0 w-full">
                        <div>
                            <div class="text-[11px] text-slate-400 mb-1">Direct Install Link</div>
                            <input type="text" readonly value="{{ $teacherAppUrl }}" id="teacherAppUrlInput"
                                   class="w-full rounded-lg border border-slate-700 bg-slate-950/60 px-3 py-1.5 font-mono text-[11px] text-slate-200">
                        </div>
                        <div class="no-print flex flex-wrap gap-2">
                            <button type="button" onclick="copyAppLink('teacherAppUrlInput', this)" class="rounded-lg border border-slate-700 bg-slate-800 px-3 py-1.5 text-xs font-semibold text-slate-100 hover:bg-slate-700 transition">
                                Copy Link
                            </button>
                            <a href="https://wa.me/?text={{ rawurlencode($teacherShareText) }}" target="_blank" rel="noopener noreferrer"
                               class="rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-emerald-500 transition">
                                Share via WhatsApp
                            </a>
                            <a href="{{ $teacherAppUrl }}" target="_blank" class="rounded-lg border border-slate-700 bg-slate-800 px-3 py-1.5 text-xs font-medium text-slate-200 hover:bg-slate-700 transition">
                                Preview Page
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- Parent Activation Directory (Screen only) --}}
        <section class="no-print rounded-2xl border border-slate-800 bg-slate-900/80 p-5 space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="text-base font-semibold text-slate-100">Parent / Guardian App Access Status</h2>
                    <p class="text-xs text-slate-400">
                        Total Guardians: <strong>{{ number_format($totalGuardians) }}</strong> ·
                        With Mobile Number: <strong>{{ number_format($withPhoneCount) }}</strong> ·
                        Activated: <strong class="text-emerald-400">{{ number_format($activatedCount) }}</strong>
                    </p>
                </div>
                <form method="GET" action="{{ route('admin.app-access.index') }}" class="flex flex-wrap items-center gap-2">
                    <input type="search" name="search" value="{{ $search }}" placeholder="Search parent name or phone…"
                           class="rounded-lg border border-slate-700 bg-slate-950/60 px-3 py-1.5 text-xs text-slate-100">
                    <select name="status" class="rounded-lg border border-slate-700 bg-slate-950/60 px-3 py-1.5 text-xs text-slate-100">
                        <option value="">All statuses</option>
                        <option value="activated" @selected($statusFilter === 'activated')>Activated</option>
                        <option value="pending" @selected($statusFilter === 'pending')>Pending Activation</option>
                        <option value="missing_phone" @selected($statusFilter === 'missing_phone')>Missing Mobile Number</option>
                    </select>
                    <button type="submit" class="rounded-lg bg-indigo-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-indigo-500">Filter</button>
                </form>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full text-xs text-slate-200">
                    <thead>
                        <tr class="border-b border-slate-800 text-slate-400 text-left">
                            <th class="py-2 pr-3">Parent / Guardian</th>
                            <th class="py-2 pr-3">Registered Mobile</th>
                            <th class="py-2 pr-3">Linked Children</th>
                            <th class="py-2 pr-3">Status</th>
                            <th class="py-2 text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($guardians as $g)
                            @php
                                $hasPhone = ! empty(trim((string) $g->phone));
                                $isActivated = $g->user && $g->user->is_active && ! $g->user->must_change_password;
                            @endphp
                            <tr class="border-b border-slate-800/60">
                                <td class="py-2.5 pr-3 font-medium">
                                    {{ trim($g->first_name . ' ' . $g->last_name) ?: 'Guardian #' . $g->id }}
                                    @if($g->email)
                                        <div class="text-[11px] text-slate-400">{{ $g->email }}</div>
                                    @endif
                                </td>
                                <td class="py-2.5 pr-3 font-mono">{{ $hasPhone ? $g->phone : '—' }}</td>
                                <td class="py-2.5 pr-3 text-slate-300">
                                    @if($g->students->count())
                                        {{ $g->students->map(fn ($s) => trim($s->first_name . ' ' . $s->last_name))->implode(', ') }}
                                    @else
                                        <span class="text-slate-500">—</span>
                                    @endif
                                </td>
                                <td class="py-2.5 pr-3">
                                    @if($isActivated)
                                        <span class="inline-flex rounded-full border border-emerald-500/40 bg-emerald-500/15 px-2.5 py-0.5 text-[11px] font-medium text-emerald-300">Activated</span>
                                    @elseif($hasPhone)
                                        <span class="inline-flex rounded-full border border-amber-500/40 bg-amber-500/15 px-2.5 py-0.5 text-[11px] font-medium text-amber-300">Pending Activation</span>
                                    @else
                                        <span class="inline-flex rounded-full border border-rose-500/40 bg-rose-500/15 px-2.5 py-0.5 text-[11px] font-medium text-rose-300">No Mobile Registered</span>
                                    @endif
                                </td>
                                <td class="py-2.5 text-right">
                                    @if($isActivated)
                                        <form method="POST" action="{{ route('admin.app-access.guardian-reset', $g) }}" class="inline" onsubmit="return confirm('Reset portal access for {{ addslashes(trim($g->first_name . ' ' . $g->last_name)) }}? They will need to re-activate using their mobile number and child surname.');">
                                            @csrf
                                            <button type="submit" class="rounded-lg border border-slate-700 bg-slate-800 px-2.5 py-1 text-[11px] font-medium text-slate-200 hover:bg-slate-700">
                                                Reset Access
                                            </button>
                                        </form>
                                    @elseif($g->students->first())
                                        <a href="{{ route('admin.students.show', $g->students->first()) }}" class="rounded-lg border border-slate-700 bg-slate-800 px-2.5 py-1 text-[11px] font-medium text-slate-200 hover:bg-slate-700">
                                            Open Student
                                        </a>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="py-6 text-center text-slate-400">No parent/guardian records match this filter.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div>
                {{ $guardians->links() }}
            </div>
        </section>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/qrcode-generator@1.4.4/qrcode.min.js"></script>
    <script>
        function copyAppLink(inputId, btn) {
            var el = document.getElementById(inputId);
            if (!el) return;
            el.select();
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(el.value);
            } else {
                document.execCommand('copy');
            }
            var orig = btn.textContent;
            btn.textContent = 'Copied ✓';
            setTimeout(function() { btn.textContent = orig; }, 1600);
        }

        document.addEventListener('DOMContentLoaded', function() {
            document.querySelectorAll('[data-qr-url]').forEach(function(box) {
                var url = box.getAttribute('data-qr-url');
                if (typeof qrcode === 'function') {
                    var qr = qrcode(0, 'M');
                    qr.addData(url);
                    qr.make();
                    box.innerHTML = qr.createSvgTag({ scalable: true, margin: 2 });
                    var svg = box.querySelector('svg');
                    if (svg) { svg.style.width = '100%'; svg.style.height = '100%'; }
                } else {
                    box.innerHTML = '<img src="https://api.qrserver.com/v1/create-qr-code/?size=180x180&margin=6&data=' + encodeURIComponent(url) + '" alt="QR Code" class="w-full h-full object-contain">';
                }
            });
        });
    </script>
@endsection
