@extends('layouts.app')

@section('content')
    <div class="mx-auto max-w-7xl space-y-5">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Academic / Student Records</p>
                <h1 class="text-2xl font-bold text-slate-100 mt-0.5">Parents &amp; Guardians Management</h1>
                <p class="text-xs text-slate-400 mt-1">Search, add, and update parent/guardian mobile numbers, manage Parent App access, and view linked children in one place.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('admin.app-access.index') }}" class="rounded-lg border border-slate-700 bg-slate-800 px-3.5 py-2 text-xs font-medium text-slate-200 hover:bg-slate-700 transition">
                    Parent App QR Codes
                </a>
                <button type="button" onclick="openCreateGuardianModal()" class="rounded-lg bg-indigo-600 px-4 py-2 text-xs font-semibold text-white hover:bg-indigo-500 transition">
                    + Add Parent / Guardian
                </button>
            </div>
        </div>

        {{-- Summary Cards --}}
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div class="rounded-2xl border border-slate-800 bg-slate-900/80 p-4">
                <div class="text-[11px] uppercase tracking-wider text-slate-400">Total Parents / Guardians</div>
                <div class="mt-1 text-2xl font-bold text-slate-100">{{ number_format($totalCount) }}</div>
            </div>
            <div class="rounded-2xl border border-slate-800 bg-slate-900/80 p-4">
                <div class="text-[11px] uppercase tracking-wider text-slate-400">Mobile Number Registered</div>
                <div class="mt-1 text-2xl font-bold text-sky-300">{{ number_format($withPhoneCount) }}</div>
            </div>
            <div class="rounded-2xl border border-slate-800 bg-slate-900/80 p-4">
                <div class="text-[11px] uppercase tracking-wider text-slate-400">Parent App Activated</div>
                <div class="mt-1 text-2xl font-bold text-emerald-400">{{ number_format($activatedCount) }}</div>
            </div>
        </div>

        {{-- Search & Filter --}}
        <form method="GET" action="{{ route('admin.guardians.index') }}" class="rounded-2xl border border-slate-800 bg-slate-900/80 p-4 flex flex-wrap items-end gap-3">
            <div class="flex-1 min-w-[240px]">
                <label class="block text-[11px] text-slate-400 mb-1">Search Parent, Mobile, Email, or Child Name</label>
                <input type="search" name="search" value="{{ $search }}" placeholder="Type parent name, phone number, email, or child's name…"
                       class="w-full rounded-lg border border-slate-700 bg-slate-950/60 px-3 py-2 text-xs text-slate-100">
            </div>
            <div class="min-w-[170px]">
                <label class="block text-[11px] text-slate-400 mb-1">Portal / Link Status</label>
                <select name="status" class="w-full rounded-lg border border-slate-700 bg-slate-950/60 px-3 py-2 text-xs text-slate-100">
                    <option value="">All Guardians</option>
                    <option value="activated" @selected($statusFilter === 'activated')>App Activated</option>
                    <option value="pending" @selected($statusFilter === 'pending')>Pending App Activation</option>
                    <option value="missing_phone" @selected($statusFilter === 'missing_phone')>Missing Mobile Number</option>
                    <option value="unlinked" @selected($statusFilter === 'unlinked')>Not Linked to Any Child</option>
                </select>
            </div>
            <div class="flex gap-2">
                <a href="{{ route('admin.guardians.index') }}" class="rounded-lg border border-slate-700 px-3.5 py-2 text-xs font-medium text-slate-300 hover:bg-slate-800">Clear</a>
                <button type="submit" class="rounded-lg bg-indigo-600 px-4 py-2 text-xs font-semibold text-white hover:bg-indigo-500">Search</button>
            </div>
        </form>

        {{-- Directory Table --}}
        <div class="rounded-2xl border border-slate-800 bg-slate-900/80 overflow-hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full text-xs text-slate-200">
                    <thead>
                        <tr class="border-b border-slate-800 bg-slate-950/50 text-left text-[11px] uppercase tracking-wider text-slate-400">
                            <th class="py-3 px-4">Parent / Guardian</th>
                            <th class="py-3 px-4">Mobile &amp; Email</th>
                            <th class="py-3 px-4">Linked Children</th>
                            <th class="py-3 px-4">Parent App Status</th>
                            <th class="py-3 px-4 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/70">
                        @forelse($guardians as $g)
                            @php
                                $gName = trim($g->first_name . ' ' . $g->last_name) ?: 'Guardian #' . $g->id;
                                $hasPhone = ! empty(trim((string) $g->phone));
                                $isActivated = $g->user && $g->user->is_active && ! $g->user->must_change_password;
                            @endphp
                            <tr>
                                <td class="py-3 px-4">
                                    <div class="font-semibold text-slate-100">{{ $gName }}</div>
                                    @if($g->address)
                                        <div class="text-[11px] text-slate-400">{{ $g->address }}</div>
                                    @endif
                                </td>
                                <td class="py-3 px-4">
                                    <div class="font-mono text-slate-100">{{ $hasPhone ? $g->phone : '—' }}</div>
                                    @if($g->email)
                                        <div class="text-[11px] text-slate-400">{{ $g->email }}</div>
                                    @endif
                                </td>
                                <td class="py-3 px-4">
                                    <div class="flex flex-wrap gap-1.5">
                                        @forelse($g->students as $child)
                                            <a href="{{ route('admin.students.show', $child) }}"
                                               class="inline-flex items-center rounded-full border border-slate-700 bg-slate-800 px-2.5 py-0.5 text-[11px] text-slate-200 hover:border-indigo-500 transition">
                                                {{ trim($child->first_name . ' ' . $child->last_name) }}
                                            </a>
                                        @empty
                                            <span class="text-slate-500">Not linked</span>
                                        @endforelse
                                    </div>
                                </td>
                                <td class="py-3 px-4">
                                    @if($isActivated)
                                        <span class="inline-flex rounded-full border border-emerald-500/40 bg-emerald-500/15 px-2.5 py-0.5 text-[11px] font-medium text-emerald-300">App Active</span>
                                    @elseif($hasPhone)
                                        <span class="inline-flex rounded-full border border-amber-500/40 bg-amber-500/15 px-2.5 py-0.5 text-[11px] font-medium text-amber-300">Pending Activation</span>
                                    @else
                                        <span class="inline-flex rounded-full border border-rose-500/40 bg-rose-500/15 px-2.5 py-0.5 text-[11px] font-medium text-rose-300">No Mobile</span>
                                    @endif
                                </td>
                                <td class="py-3 px-4 text-right whitespace-nowrap space-x-1">
                                    <button type="button"
                                            data-action="{{ route('admin.guardians.update', $g) }}"
                                            data-first="{{ $g->first_name }}"
                                            data-last="{{ $g->last_name }}"
                                            data-phone="{{ $g->phone }}"
                                            data-email="{{ $g->email }}"
                                            data-address="{{ $g->address }}"
                                            onclick="openEditGuardianDirModal(this)"
                                            class="rounded-lg border border-slate-700 bg-slate-800 px-2.5 py-1 text-[11px] font-medium text-slate-100 hover:bg-slate-700">
                                        Edit
                                    </button>
                                    @if($isActivated)
                                        <form method="POST" action="{{ route('admin.app-access.guardian-reset', $g) }}" class="inline"
                                              onsubmit="return confirm('Reset Parent App access for {{ addslashes($gName) }}?');">
                                            @csrf
                                            <button type="submit" class="rounded-lg border border-amber-500/40 bg-amber-500/10 px-2.5 py-1 text-[11px] font-medium text-amber-300 hover:bg-amber-500/20">
                                                Reset App
                                            </button>
                                        </form>
                                    @endif
                                    @if($g->students->isEmpty())
                                        <form method="POST" action="{{ route('admin.guardians.destroy', $g) }}" class="inline"
                                              onsubmit="return confirm('Delete unlinked guardian {{ addslashes($gName) }}?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="rounded-lg border border-rose-500/40 bg-rose-500/10 px-2.5 py-1 text-[11px] font-medium text-rose-300 hover:bg-rose-500/20">
                                                Delete
                                            </button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="py-10 text-center text-slate-400">No parents or guardians found matching your search.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="p-4 border-t border-slate-800">
                {{ $guardians->links() }}
            </div>
        </div>
    </div>

    {{-- Create Guardian Modal --}}
    <div id="createGuardianDirModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/75 p-4 backdrop-blur-sm">
        <div class="w-full max-w-md rounded-2xl border border-slate-700 bg-slate-900 p-5 shadow-2xl space-y-4">
            <div class="flex items-start justify-between">
                <div>
                    <h3 class="text-base font-semibold text-slate-100">Add Parent / Guardian</h3>
                    <p class="text-xs text-slate-400 mt-0.5">You can link them to any student from the student's profile.</p>
                </div>
                <button type="button" onclick="closeCreateGuardianModal()" class="text-slate-400 hover:text-slate-100">✕</button>
            </div>
            <form method="POST" action="{{ route('admin.guardians.store') }}" class="space-y-3 text-xs">
                @csrf
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-slate-300 mb-1">First Name *</label>
                        <input type="text" name="first_name" required class="w-full rounded-lg border border-slate-700 bg-slate-950/60 px-3 py-2 text-slate-100">
                    </div>
                    <div>
                        <label class="block text-slate-300 mb-1">Last Name *</label>
                        <input type="text" name="last_name" required class="w-full rounded-lg border border-slate-700 bg-slate-950/60 px-3 py-2 text-slate-100">
                    </div>
                </div>
                <div>
                    <label class="block text-slate-300 mb-1">Mobile Number *</label>
                    <input type="tel" name="phone" required placeholder="e.g. 077 123 4567" class="w-full rounded-lg border border-slate-700 bg-slate-950/60 px-3 py-2 text-slate-100">
                </div>
                <div>
                    <label class="block text-slate-300 mb-1">Email (optional)</label>
                    <input type="email" name="email" class="w-full rounded-lg border border-slate-700 bg-slate-950/60 px-3 py-2 text-slate-100">
                </div>
                <div>
                    <label class="block text-slate-300 mb-1">Address (optional)</label>
                    <input type="text" name="address" class="w-full rounded-lg border border-slate-700 bg-slate-950/60 px-3 py-2 text-slate-100">
                </div>
                <div class="flex justify-end gap-2 pt-2 border-t border-slate-800">
                    <button type="button" onclick="closeCreateGuardianModal()" class="rounded-lg border border-slate-700 px-3 py-1.5 text-slate-300">Cancel</button>
                    <button type="submit" class="rounded-lg bg-indigo-600 px-4 py-1.5 font-semibold text-white hover:bg-indigo-500">Save Guardian</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Edit Guardian Modal --}}
    <div id="editGuardianDirModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/75 p-4 backdrop-blur-sm">
        <div class="w-full max-w-md rounded-2xl border border-slate-700 bg-slate-900 p-5 shadow-2xl space-y-4">
            <div class="flex items-start justify-between">
                <div>
                    <h3 class="text-base font-semibold text-slate-100">Edit Parent / Guardian</h3>
                    <p class="text-xs text-slate-400 mt-0.5">Mobile number changes sync automatically with Parent App login.</p>
                </div>
                <button type="button" onclick="closeEditGuardianDirModal()" class="text-slate-400 hover:text-slate-100">✕</button>
            </div>
            <form id="editGuardianDirForm" method="POST" action="" class="space-y-3 text-xs">
                @csrf
                @method('PUT')
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-slate-300 mb-1">First Name *</label>
                        <input type="text" id="editDirFirst" name="first_name" required class="w-full rounded-lg border border-slate-700 bg-slate-950/60 px-3 py-2 text-slate-100">
                    </div>
                    <div>
                        <label class="block text-slate-300 mb-1">Last Name *</label>
                        <input type="text" id="editDirLast" name="last_name" required class="w-full rounded-lg border border-slate-700 bg-slate-950/60 px-3 py-2 text-slate-100">
                    </div>
                </div>
                <div>
                    <label class="block text-slate-300 mb-1">Mobile Number *</label>
                    <input type="tel" id="editDirPhone" name="phone" required class="w-full rounded-lg border border-slate-700 bg-slate-950/60 px-3 py-2 text-slate-100">
                </div>
                <div>
                    <label class="block text-slate-300 mb-1">Email</label>
                    <input type="email" id="editDirEmail" name="email" class="w-full rounded-lg border border-slate-700 bg-slate-950/60 px-3 py-2 text-slate-100">
                </div>
                <div>
                    <label class="block text-slate-300 mb-1">Address</label>
                    <input type="text" id="editDirAddress" name="address" class="w-full rounded-lg border border-slate-700 bg-slate-950/60 px-3 py-2 text-slate-100">
                </div>
                <div class="flex justify-end gap-2 pt-2 border-t border-slate-800">
                    <button type="button" onclick="closeEditGuardianDirModal()" class="rounded-lg border border-slate-700 px-3 py-1.5 text-slate-300">Cancel</button>
                    <button type="submit" class="rounded-lg bg-emerald-600 px-4 py-1.5 font-semibold text-white hover:bg-emerald-500">Save Changes</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function openCreateGuardianModal() {
            var m = document.getElementById('createGuardianDirModal');
            if (m) { m.classList.remove('hidden'); m.classList.add('flex'); }
        }
        function closeCreateGuardianModal() {
            var m = document.getElementById('createGuardianDirModal');
            if (m) { m.classList.add('hidden'); m.classList.remove('flex'); }
        }
        function openEditGuardianDirModal(btn) {
            var m = document.getElementById('editGuardianDirModal');
            var f = document.getElementById('editGuardianDirForm');
            if (!m || !f) return;
            f.action = btn.getAttribute('data-action') || '';
            document.getElementById('editDirFirst').value = btn.getAttribute('data-first') || '';
            document.getElementById('editDirLast').value = btn.getAttribute('data-last') || '';
            document.getElementById('editDirPhone').value = btn.getAttribute('data-phone') || '';
            document.getElementById('editDirEmail').value = btn.getAttribute('data-email') || '';
            document.getElementById('editDirAddress').value = btn.getAttribute('data-address') || '';
            m.classList.remove('hidden');
            m.classList.add('flex');
        }
        function closeEditGuardianDirModal() {
            var m = document.getElementById('editGuardianDirModal');
            if (m) { m.classList.add('hidden'); m.classList.remove('flex'); }
        }
    </script>
@endsection
