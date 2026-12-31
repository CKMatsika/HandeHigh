<!-- Overview Tab -->
<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <!-- Personal Info -->
    <div class="rounded-2xl border border-slate-800 bg-slate-900/80 p-6">
        <h3 class="text-sm font-semibold text-slate-300 mb-4">Personal Information</h3>
        <div class="space-y-3">
            <div class="flex justify-between"><span class="text-slate-400 text-sm">Full Name</span><span class="text-slate-100 text-sm">{{ $student->full_name }}</span></div>
            <div class="flex justify-between"><span class="text-slate-400 text-sm">Gender</span><span class="text-slate-100 text-sm">{{ $student->gender ? ucfirst($student->gender) : '—' }}</span></div>
            <div class="flex justify-between"><span class="text-slate-400 text-sm">Date of Birth</span><span class="text-slate-100 text-sm">{{ $student->date_of_birth ? $student->date_of_birth->format('d M Y') : '—' }}</span></div>
            <div class="flex justify-between"><span class="text-slate-400 text-sm">Birth Entry #</span><span class="text-slate-100 text-sm font-mono">{{ $student->birth_entry_number ?? '—' }}</span></div>
            <div class="flex justify-between"><span class="text-slate-400 text-sm">Admission #</span><span class="text-slate-100 text-sm">{{ $student->admission_number ?? '—' }}</span></div>
            <div class="flex justify-between"><span class="text-slate-400 text-sm">Registration #</span><span class="text-slate-100 text-sm">{{ $student->registration_number ?? '—' }}</span></div>
            <div class="flex justify-between"><span class="text-slate-400 text-sm">Boarding</span><span class="text-slate-100 text-sm">{{ $student->is_boarding ? 'Yes' : 'No' }}</span></div>
            <div class="flex justify-between"><span class="text-slate-400 text-sm">Transport</span><span class="text-slate-100 text-sm">{{ $student->has_transport ? 'Yes' : 'No' }}</span></div>
            @if($student->exit_type)
            <div class="flex justify-between border-t border-slate-700 pt-3">
                <span class="text-slate-400 text-sm">Exit</span>
                <span class="text-{{ $student->exit_type === 'graduated' ? 'blue' : 'yellow' }}-400 text-sm">{{ ucfirst($student->exit_type) }} ({{ $student->exit_date?->format('d M Y') }})</span>
            </div>
            @endif
        </div>
    </div>

    <!-- Academic -->
    <div class="rounded-2xl border border-slate-800 bg-slate-900/80 p-6">
        <h3 class="text-sm font-semibold text-slate-300 mb-4">Academic Details</h3>
        <div class="space-y-3">
            <div class="flex justify-between"><span class="text-slate-400 text-sm">Grade</span><span class="text-slate-100 text-sm">{{ $student->grade ?? $student->latestEnrollment?->grade ?? '—' }}</span></div>
            <div class="flex justify-between"><span class="text-slate-400 text-sm">Class</span><span class="text-slate-100 text-sm">{{ $student->class_name ?? $student->latestEnrollment?->class_name ?? '—' }}</span></div>
            <div class="flex justify-between"><span class="text-slate-400 text-sm">House</span>
                @if($student->house)
                    <span class="text-sm" style="color: {{ $student->house->color }}">{{ $student->house->emoji }} {{ $student->house->name }}</span>
                @else
                    <span class="text-slate-500 text-sm">—</span>
                @endif
            </div>
            <div class="flex justify-between"><span class="text-slate-400 text-sm">Subjects</span><span class="text-slate-100 text-sm">{{ $student->subjects->count() }}</span></div>
        </div>

        <!-- Quick Actions -->
        <div class="mt-6 space-y-3">
            <h4 class="text-xs text-slate-500 uppercase">Quick Actions</h4>

            <!-- Move Class -->
            <form method="POST" action="{{ route('admin.students.move-class', $student) }}" class="bg-slate-800/50 rounded-xl p-3 border border-slate-700/50">
                @csrf
                <p class="text-xs text-slate-400 mb-2">Move to another class</p>
                <div class="space-y-2">
                    <input type="hidden" name="grade" value="{{ $student->currentEnrollment?->class?->grade ?? $student->currentEnrollment?->grade ?? $student->grade }}">
                    <select name="class_name" required class="w-full rounded-lg border border-slate-700 bg-slate-800 text-slate-100 px-3 py-1.5 text-xs">
                        <option value="">Select class / stream...</option>
                        @foreach($classes as $class)
                            <option value="{{ $class->name }}" data-grade="{{ $class->grade }}" @selected(old('class_name', $student->currentEnrollment?->class?->name ?? $student->currentEnrollment?->class_name ?? $student->class_name) === $class->name)>
                                {{ $class->name }} ({{ $class->grade }})
                            </option>
                        @endforeach
                    </select>
                    <button type="submit" class="w-full bg-cyan-500/10 text-cyan-400 border border-cyan-500/20 rounded-lg px-3 py-1.5 text-xs hover:bg-cyan-500/20 transition"
                        onclick="return confirm('Move {{ $student->full_name }} to this class?')">
                        Move Class
                    </button>
                </div>
            </form>

            <div class="grid grid-cols-2 gap-2">
                <form method="POST" action="{{ route('admin.students.promote', $student) }}" class="inline">
                    @csrf
                    <button type="submit" class="w-full bg-green-500/10 text-green-400 border border-green-500/20 rounded-lg px-3 py-1.5 text-xs hover:bg-green-500/20 transition" onclick="return confirm('Promote {{ $student->full_name }}?')">
                        Promote
                    </button>
                </form>
                <form method="POST" action="{{ route('admin.students.demote', $student) }}" class="inline">
                    @csrf
                    <button type="submit" class="w-full bg-yellow-500/10 text-yellow-400 border border-yellow-500/20 rounded-lg px-3 py-1.5 text-xs hover:bg-yellow-500/20 transition" onclick="return confirm('Demote {{ $student->full_name }}?')">
                        Demote
                    </button>
                </form>
            </div>
            <a href="{{ route('admin.students.transfer-form', $student) }}" class="block text-center bg-orange-500/10 text-orange-400 border border-orange-500/20 rounded-lg px-3 py-1.5 text-xs hover:bg-orange-500/20 transition">
                Transfer Out
            </a>
            <a href="{{ route('admin.students.exit-form', $student) }}" class="block text-center bg-red-500/10 text-red-400 border border-red-500/20 rounded-lg px-3 py-1.5 text-xs hover:bg-red-500/20 transition">
                Exit / Graduate
            </a>
        </div>
    </div>

    <!-- Quick Summary -->
    <div class="space-y-4">
        <!-- Guardians -->
        <div class="rounded-2xl border border-slate-800 bg-slate-900/80 p-6">
            <div class="flex items-center justify-between gap-2 mb-3">
                <h3 class="text-sm font-semibold text-slate-300">Guardians &amp; Parents</h3>
                @if($student->status !== 'archived')
                    <button type="button" onclick="openAddGuardianModal()"
                            class="inline-flex items-center gap-1 rounded-lg bg-indigo-600 px-2.5 py-1 text-[11px] font-semibold text-white hover:bg-indigo-500 transition">
                        + Add Guardian
                    </button>
                @endif
            </div>

            <div class="space-y-3">
                @forelse($student->guardians as $guardian)
                    @php
                        $gFullName = trim(($guardian->first_name ?? '') . ' ' . ($guardian->last_name ?? '')) ?: ($guardian->name ?? 'Guardian');
                        $gHasPhone = ! empty(trim((string) $guardian->phone));
                        $gActivated = $guardian->user && $guardian->user->is_active && ! $guardian->user->must_change_password;
                    @endphp
                    <div class="rounded-xl border border-slate-800 bg-slate-950/40 p-3 space-y-2">
                        <div class="flex items-start justify-between gap-2">
                            <div class="flex items-center gap-2.5 min-w-0">
                                <div class="w-8 h-8 rounded-full bg-slate-700 flex items-center justify-center text-slate-200 text-xs font-bold shrink-0">
                                    {{ strtoupper(substr($gFullName, 0, 1)) }}
                                </div>
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <p class="text-slate-100 text-sm font-semibold truncate">{{ $gFullName }}</p>
                                        @if($guardian->pivot->is_primary)
                                            <span class="rounded-full bg-indigo-500/20 border border-indigo-500/30 px-2 py-0.5 text-[10px] font-semibold text-indigo-300">Primary</span>
                                        @endif
                                    </div>
                                    <p class="text-slate-400 text-[11px]">{{ $guardian->pivot->relationship ?: 'Guardian' }}</p>
                                </div>
                            </div>
                            @if($gActivated)
                                <span class="shrink-0 rounded-full border border-emerald-500/40 bg-emerald-500/15 px-2 py-0.5 text-[10px] font-semibold text-emerald-300">App Active</span>
                            @elseif($gHasPhone)
                                <span class="shrink-0 rounded-full border border-amber-500/40 bg-amber-500/15 px-2 py-0.5 text-[10px] font-semibold text-amber-300">Pending App</span>
                            @else
                                <span class="shrink-0 rounded-full border border-rose-500/40 bg-rose-500/15 px-2 py-0.5 text-[10px] font-semibold text-rose-300">No Mobile</span>
                            @endif
                        </div>

                        <div class="text-xs text-slate-300 space-y-0.5 pl-10">
                            <div>Mobile: <span class="font-mono text-slate-100">{{ $gHasPhone ? $guardian->phone : 'Not set' }}</span></div>
                            @if($guardian->email)
                                <div class="text-[11px] text-slate-400 truncate">{{ $guardian->email }}</div>
                            @endif
                        </div>

                        @if($student->status !== 'archived')
                            <div class="flex items-center justify-end gap-2 pt-1 border-t border-slate-800/80">
                                <button type="button"
                                        data-guardian-action="{{ route('admin.students.guardians.update', [$student, $guardian]) }}"
                                        data-guardian-first="{{ $guardian->first_name }}"
                                        data-guardian-last="{{ $guardian->last_name }}"
                                        data-guardian-phone="{{ $guardian->phone }}"
                                        data-guardian-email="{{ $guardian->email }}"
                                        data-guardian-address="{{ $guardian->address }}"
                                        data-guardian-rel="{{ $guardian->pivot->relationship ?: 'Guardian' }}"
                                        data-guardian-primary="{{ $guardian->pivot->is_primary ? '1' : '0' }}"
                                        onclick="openEditGuardianModal(this)"
                                        class="rounded-lg border border-slate-700 bg-slate-800 px-2.5 py-1 text-[11px] font-medium text-slate-100 hover:bg-slate-700 transition">
                                    Edit
                                </button>
                                <form method="POST" action="{{ route('admin.students.guardians.destroy', [$student, $guardian]) }}" class="inline"
                                      onsubmit="return confirm('Unlink {{ addslashes($gFullName) }} from {{ addslashes($student->full_name) }}?');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="rounded-lg border border-rose-500/30 bg-rose-500/10 px-2.5 py-1 text-[11px] font-medium text-rose-300 hover:bg-rose-500/20 transition">
                                        Unlink
                                    </button>
                                </form>
                            </div>
                        @endif
                    </div>
                @empty
                    <p class="text-slate-400 text-xs">No guardian registered yet. Click <strong>+ Add Guardian</strong> to add a parent's mobile number so they can activate the Parent App.</p>
                @endforelse
            </div>
        </div>

        @if($student->status !== 'archived')
            <!-- Add Guardian Modal -->
            <div id="addGuardianModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/75 p-4 backdrop-blur-sm" role="dialog" aria-modal="true">
                <div class="w-full max-w-md rounded-2xl border border-slate-700 bg-slate-900 p-5 shadow-2xl space-y-4">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <h3 class="text-base font-semibold text-slate-100">Add Guardian for {{ $student->full_name }}</h3>
                            <p class="text-xs text-slate-400 mt-0.5">Registering a mobile number enables Parent App activation automatically.</p>
                        </div>
                        <button type="button" onclick="closeAddGuardianModal()" class="rounded-lg p-1 text-slate-400 hover:bg-slate-800 hover:text-slate-100">✕</button>
                    </div>

                    <div class="grid grid-cols-2 gap-2 text-xs">
                        <button type="button" id="addGuardianTabNew" onclick="switchAddGuardianMode('new')"
                                class="rounded-lg border border-indigo-500 bg-indigo-600/20 px-3 py-1.5 font-semibold text-slate-100">
                            New Guardian
                        </button>
                        <button type="button" id="addGuardianTabExisting" onclick="switchAddGuardianMode('existing')"
                                class="rounded-lg border border-slate-700 bg-slate-950/60 px-3 py-1.5 font-medium text-slate-300">
                            Link Existing
                        </button>
                    </div>

                    <!-- New Guardian Form -->
                    <form id="addGuardianNewForm" method="POST" action="{{ route('admin.students.guardians.store', $student) }}" class="space-y-3 text-xs">
                        @csrf
                        <input type="hidden" name="mode" value="new">
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-slate-300 mb-1">First Name *</label>
                                <input type="text" name="first_name" required class="w-full rounded-lg border border-slate-700 bg-slate-950/60 px-3 py-2 text-slate-100">
                            </div>
                            <div>
                                <label class="block text-slate-300 mb-1">Last Name *</label>
                                <input type="text" name="last_name" value="{{ $student->last_name }}" required class="w-full rounded-lg border border-slate-700 bg-slate-950/60 px-3 py-2 text-slate-100">
                            </div>
                        </div>
                        <div>
                            <label class="block text-slate-300 mb-1">Mobile Number * <span class="text-slate-400">(for Parent App &amp; WhatsApp)</span></label>
                            <input type="tel" name="phone" required placeholder="e.g. 077 123 4567" class="w-full rounded-lg border border-slate-700 bg-slate-950/60 px-3 py-2 text-slate-100">
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-slate-300 mb-1">Relationship</label>
                                <select name="relationship" class="w-full rounded-lg border border-slate-700 bg-slate-950/60 px-3 py-2 text-slate-100">
                                    <option value="Mother">Mother</option>
                                    <option value="Father">Father</option>
                                    <option value="Guardian" selected>Guardian</option>
                                    <option value="Sponsor">Sponsor</option>
                                    <option value="Relative">Relative</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-slate-300 mb-1">Email <span class="text-slate-400">(optional)</span></label>
                                <input type="email" name="email" placeholder="parent@email.com" class="w-full rounded-lg border border-slate-700 bg-slate-950/60 px-3 py-2 text-slate-100">
                            </div>
                        </div>
                        <div>
                            <label class="block text-slate-300 mb-1">Address <span class="text-slate-400">(optional)</span></label>
                            <input type="text" name="address" placeholder="Residential address" class="w-full rounded-lg border border-slate-700 bg-slate-950/60 px-3 py-2 text-slate-100">
                        </div>
                        <label class="inline-flex items-center gap-2 text-slate-300">
                            <input type="checkbox" name="is_primary" value="1" checked class="rounded border-slate-600 bg-slate-900 text-indigo-500">
                            <span>Set as Primary Guardian (used for statements &amp; reminders)</span>
                        </label>
                        <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-800">
                            <button type="button" onclick="closeAddGuardianModal()" class="rounded-lg border border-slate-700 px-3 py-1.5 text-slate-300 hover:bg-slate-800">Cancel</button>
                            <button type="submit" class="rounded-lg bg-indigo-600 px-4 py-1.5 font-semibold text-white hover:bg-indigo-500">Save Guardian</button>
                        </div>
                    </form>

                    <!-- Link Existing Guardian Form (On-demand search — hides unrelated guardians) -->
                    <form id="addGuardianExistingForm" method="POST" action="{{ route('admin.students.guardians.store', $student) }}" class="hidden space-y-3 text-xs">
                        @csrf
                        <input type="hidden" name="mode" value="existing">
                        <input type="hidden" name="existing_guardian_id" id="selectedExistingGuardianId" required>
                        <div>
                            <label class="block text-slate-300 mb-1">Search Existing Parent / Guardian *</label>
                            <input type="text" id="existingGuardianSearchInput" autocomplete="off"
                                   placeholder="Type parent name or mobile number (min 2 chars)…"
                                   class="w-full rounded-lg border border-slate-700 bg-slate-950/60 px-3 py-2 text-slate-100">
                            <div id="existingGuardianSelectedPill" class="hidden mt-2 rounded-lg border border-emerald-500/40 bg-emerald-500/10 px-3 py-2 text-emerald-300 flex items-center justify-between gap-2">
                                <span id="existingGuardianSelectedText"></span>
                                <button type="button" onclick="clearSelectedExistingGuardian()" class="text-[11px] underline text-slate-300">Change</button>
                            </div>
                            <div id="existingGuardianSearchResults" class="hidden mt-1.5 max-h-44 overflow-y-auto rounded-lg border border-slate-700 bg-slate-950/90 divide-y divide-slate-800"></div>
                        </div>
                        <div>
                            <label class="block text-slate-300 mb-1">Relationship</label>
                            <select name="relationship" class="w-full rounded-lg border border-slate-700 bg-slate-950/60 px-3 py-2 text-slate-100">
                                <option value="Mother">Mother</option>
                                <option value="Father">Father</option>
                                <option value="Guardian" selected>Guardian</option>
                                <option value="Sponsor">Sponsor</option>
                                <option value="Relative">Relative</option>
                            </select>
                        </div>
                        <label class="inline-flex items-center gap-2 text-slate-300">
                            <input type="checkbox" name="is_primary" value="1" class="rounded border-slate-600 bg-slate-900 text-indigo-500">
                            <span>Set as Primary Guardian</span>
                        </label>
                        <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-800">
                            <button type="button" onclick="closeAddGuardianModal()" class="rounded-lg border border-slate-700 px-3 py-1.5 text-slate-300 hover:bg-slate-800">Cancel</button>
                            <button type="submit" id="linkExistingGuardianSubmitBtn" disabled class="rounded-lg bg-indigo-600 px-4 py-1.5 font-semibold text-white hover:bg-indigo-500 disabled:opacity-40 disabled:cursor-not-allowed">Link Guardian</button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Edit Guardian Modal -->
            <div id="editGuardianModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/75 p-4 backdrop-blur-sm" role="dialog" aria-modal="true">
                <div class="w-full max-w-md rounded-2xl border border-slate-700 bg-slate-900 p-5 shadow-2xl space-y-4">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <h3 class="text-base font-semibold text-slate-100">Edit Guardian Details</h3>
                            <p class="text-xs text-slate-400 mt-0.5">Changes sync automatically with the Parent App login if already activated.</p>
                        </div>
                        <button type="button" onclick="closeEditGuardianModal()" class="rounded-lg p-1 text-slate-400 hover:bg-slate-800 hover:text-slate-100">✕</button>
                    </div>

                    <form id="editGuardianForm" method="POST" action="" class="space-y-3 text-xs">
                        @csrf
                        @method('PUT')
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-slate-300 mb-1">First Name *</label>
                                <input type="text" id="editGuardianFirst" name="first_name" required class="w-full rounded-lg border border-slate-700 bg-slate-950/60 px-3 py-2 text-slate-100">
                            </div>
                            <div>
                                <label class="block text-slate-300 mb-1">Last Name *</label>
                                <input type="text" id="editGuardianLast" name="last_name" required class="w-full rounded-lg border border-slate-700 bg-slate-950/60 px-3 py-2 text-slate-100">
                            </div>
                        </div>
                        <div>
                            <label class="block text-slate-300 mb-1">Mobile Number *</label>
                            <input type="tel" id="editGuardianPhone" name="phone" required class="w-full rounded-lg border border-slate-700 bg-slate-950/60 px-3 py-2 text-slate-100">
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-slate-300 mb-1">Relationship</label>
                                <input type="text" id="editGuardianRel" name="relationship" class="w-full rounded-lg border border-slate-700 bg-slate-950/60 px-3 py-2 text-slate-100">
                            </div>
                            <div>
                                <label class="block text-slate-300 mb-1">Email</label>
                                <input type="email" id="editGuardianEmail" name="email" class="w-full rounded-lg border border-slate-700 bg-slate-950/60 px-3 py-2 text-slate-100">
                            </div>
                        </div>
                        <div>
                            <label class="block text-slate-300 mb-1">Address</label>
                            <input type="text" id="editGuardianAddress" name="address" class="w-full rounded-lg border border-slate-700 bg-slate-950/60 px-3 py-2 text-slate-100">
                        </div>
                        <label class="inline-flex items-center gap-2 text-slate-300">
                            <input type="checkbox" id="editGuardianPrimary" name="is_primary" value="1" class="rounded border-slate-600 bg-slate-900 text-indigo-500">
                            <span>Set as Primary Guardian</span>
                        </label>
                        <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-800">
                            <button type="button" onclick="closeEditGuardianModal()" class="rounded-lg border border-slate-700 px-3 py-1.5 text-slate-300 hover:bg-slate-800">Cancel</button>
                            <button type="submit" class="rounded-lg bg-emerald-600 px-4 py-1.5 font-semibold text-white hover:bg-emerald-500">Save Changes</button>
                        </div>
                    </form>
                </div>
            </div>

            <script>
                function openAddGuardianModal() {
                    var m = document.getElementById('addGuardianModal');
                    if (!m) return;
                    switchAddGuardianMode('new');
                    m.classList.remove('hidden');
                    m.classList.add('flex');
                }
                function closeAddGuardianModal() {
                    var m = document.getElementById('addGuardianModal');
                    if (!m) return;
                    m.classList.add('hidden');
                    m.classList.remove('flex');
                }
                function switchAddGuardianMode(mode) {
                    var newForm = document.getElementById('addGuardianNewForm');
                    var existForm = document.getElementById('addGuardianExistingForm');
                    var tabNew = document.getElementById('addGuardianTabNew');
                    var tabExist = document.getElementById('addGuardianTabExisting');
                    if (!newForm || !existForm) return;
                    if (mode === 'existing') {
                        newForm.classList.add('hidden');
                        existForm.classList.remove('hidden');
                        tabExist.classList.add('border-indigo-500', 'bg-indigo-600/20', 'font-semibold', 'text-slate-100');
                        tabNew.classList.remove('border-indigo-500', 'bg-indigo-600/20', 'font-semibold');
                    } else {
                        existForm.classList.add('hidden');
                        newForm.classList.remove('hidden');
                        tabNew.classList.add('border-indigo-500', 'bg-indigo-600/20', 'font-semibold', 'text-slate-100');
                        tabExist.classList.remove('border-indigo-500', 'bg-indigo-600/20', 'font-semibold');
                    }
                }
                function openEditGuardianModal(btn) {
                    var m = document.getElementById('editGuardianModal');
                    var form = document.getElementById('editGuardianForm');
                    if (!m || !form) return;
                    form.action = btn.getAttribute('data-guardian-action') || '';
                    document.getElementById('editGuardianFirst').value = btn.getAttribute('data-guardian-first') || '';
                    document.getElementById('editGuardianLast').value = btn.getAttribute('data-guardian-last') || '';
                    document.getElementById('editGuardianPhone').value = btn.getAttribute('data-guardian-phone') || '';
                    document.getElementById('editGuardianEmail').value = btn.getAttribute('data-guardian-email') || '';
                    document.getElementById('editGuardianAddress').value = btn.getAttribute('data-guardian-address') || '';
                    document.getElementById('editGuardianRel').value = btn.getAttribute('data-guardian-rel') || 'Guardian';
                    document.getElementById('editGuardianPrimary').checked = btn.getAttribute('data-guardian-primary') === '1';
                    m.classList.remove('hidden');
                    m.classList.add('flex');
                }
                function closeEditGuardianModal() {
                    var m = document.getElementById('editGuardianModal');
                    if (!m) return;
                    m.classList.add('hidden');
                    m.classList.remove('flex');
                }

                var guardianSearchEndpoint = @json(route('admin.guardians.search'));
                var guardianSearchTimer = null;

                function selectExistingGuardian(id, label) {
                    var idInput = document.getElementById('selectedExistingGuardianId');
                    var pill = document.getElementById('existingGuardianSelectedPill');
                    var pillText = document.getElementById('existingGuardianSelectedText');
                    var results = document.getElementById('existingGuardianSearchResults');
                    var searchInput = document.getElementById('existingGuardianSearchInput');
                    var submitBtn = document.getElementById('linkExistingGuardianSubmitBtn');
                    if (idInput) idInput.value = id;
                    if (pillText) pillText.textContent = label;
                    if (pill) pill.classList.remove('hidden');
                    if (results) { results.classList.add('hidden'); results.innerHTML = ''; }
                    if (searchInput) searchInput.value = '';
                    if (submitBtn) submitBtn.disabled = false;
                }

                function clearSelectedExistingGuardian() {
                    var idInput = document.getElementById('selectedExistingGuardianId');
                    var pill = document.getElementById('existingGuardianSelectedPill');
                    var submitBtn = document.getElementById('linkExistingGuardianSubmitBtn');
                    var searchInput = document.getElementById('existingGuardianSearchInput');
                    if (idInput) idInput.value = '';
                    if (pill) pill.classList.add('hidden');
                    if (submitBtn) submitBtn.disabled = true;
                    if (searchInput) searchInput.focus();
                }

                document.addEventListener('DOMContentLoaded', function() {
                    var searchInput = document.getElementById('existingGuardianSearchInput');
                    var resultsBox = document.getElementById('existingGuardianSearchResults');
                    if (!searchInput || !resultsBox) return;

                    searchInput.addEventListener('input', function() {
                        var q = searchInput.value.trim();
                        clearTimeout(guardianSearchTimer);
                        if (q.length < 2) {
                            resultsBox.classList.add('hidden');
                            resultsBox.innerHTML = '';
                            return;
                        }
                        guardianSearchTimer = setTimeout(function() {
                            fetch(guardianSearchEndpoint + '?q=' + encodeURIComponent(q), { headers: { 'Accept': 'application/json' } })
                                .then(function(r) { return r.json(); })
                                .then(function(data) {
                                    var list = data.guardians || [];
                                    resultsBox.classList.remove('hidden');
                                    if (!list.length) {
                                        resultsBox.innerHTML = '<div class="p-3 text-slate-400">No matching parent/guardian found. Use the New Guardian tab instead.</div>';
                                        return;
                                    }
                                    resultsBox.innerHTML = '';
                                    list.forEach(function(g) {
                                        var btn = document.createElement('button');
                                        btn.type = 'button';
                                        btn.className = 'w-full text-left px-3 py-2 hover:bg-slate-800 transition block';
                                        var label = g.full_name + ' (' + g.phone + ')';
                                        btn.innerHTML = '<div class="font-semibold text-slate-100">' + g.full_name.replace(/</g, '&lt;') + '</div>'
                                            + '<div class="text-[11px] text-slate-400">' + g.phone.replace(/</g, '&lt;') + (g.children ? ' · Children: ' + g.children.replace(/</g, '&lt;') : '') + '</div>';
                                        btn.addEventListener('click', function() { selectExistingGuardian(g.id, label); });
                                        resultsBox.appendChild(btn);
                                    });
                                });
                        }, 200);
                    });
                });
            </script>
        @endif

        <!-- Finance & Debtor Overview -->
        <div class="rounded-2xl border border-slate-800 bg-slate-900/80 p-6">
            <div class="flex items-center justify-between mb-3">
                <h3 class="text-sm font-semibold text-slate-300">Finance & Account</h3>
                @php
                    $bal = $financeSummary['outstanding_balance'] ?? 0;
                    $balColor = $bal > 0 ? 'rose' : ($bal < 0 ? 'amber' : 'emerald');
                @endphp
                <span class="text-[10px] px-2 py-0.5 rounded-full bg-{{ $balColor }}-500/20 text-{{ $balColor }}-400 font-semibold uppercase">
                    {{ $bal > 0 ? 'Balance Due' : ($bal < 0 ? 'Credit' : 'Cleared') }}
                </span>
            </div>
            <div class="space-y-2">
                <div class="flex justify-between">
                    <span class="text-slate-400 text-sm">Debtor Balance</span>
                    <span class="text-slate-100 text-sm font-mono font-bold">
                        ${{ number_format(abs($bal), 2) }}
                        @if($bal < 0) <span class="text-xs text-amber-400 font-sans">(CR)</span> @endif
                    </span>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-400 text-sm">Total Invoiced</span>
                    <span class="text-slate-200 text-sm font-mono">${{ number_format($financeSummary['total_invoiced'] ?? 0, 2) }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-400 text-sm">Total Paid</span>
                    <span class="text-emerald-400 text-sm font-mono">${{ number_format($financeSummary['total_paid'] ?? 0, 2) }}</span>
                </div>
            </div>
            <a href="{{ route('admin.students.show', ['student' => $student, 'tab' => 'finance']) }}" class="block text-center mt-3 text-xs text-indigo-400 hover:text-indigo-300 font-medium transition">
                View Full Finance History & Statement &rarr;
            </a>
        </div>

        <!-- Boarding -->
        <div class="rounded-2xl border border-slate-800 bg-slate-900/80 p-6">
            <h3 class="text-sm font-semibold text-slate-300 mb-3">Boarding</h3>
            @if($student->currentBedAssignment)
                <div class="space-y-2">
                    <div class="flex justify-between"><span class="text-slate-400 text-sm">Dormitory</span><span class="text-slate-100 text-sm">{{ $student->currentBedAssignment->bed->dormitory->name ?? '—' }}</span></div>
                    <div class="flex justify-between"><span class="text-slate-400 text-sm">Bed</span><span class="text-slate-100 text-sm">{{ $student->currentBedAssignment->bed->bed_number ?? '—' }}</span></div>
                    <div class="flex justify-between"><span class="text-slate-400 text-sm">Since</span><span class="text-slate-100 text-sm">{{ $student->currentBedAssignment->assigned_date }}</span></div>
                </div>
            @else
                <p class="text-slate-500 text-sm">{{ $student->is_boarding ? 'Boarding (no bed assigned)' : 'Day Scholar' }}</p>
            @endif
            <a href="{{ route('admin.students.manage-boarding', $student) }}" class="block text-center mt-3 text-xs text-indigo-400 hover:text-indigo-300 transition">Manage Boarding</a>
        </div>

        <!-- Positions -->
        <div class="rounded-2xl border border-slate-800 bg-slate-900/80 p-6">
            <h3 class="text-sm font-semibold text-slate-300 mb-3">Leadership</h3>
            @forelse($student->currentPositions as $pos)
                <div class="py-1">
                    <span class="text-xs px-2 py-1 rounded-full bg-purple-500/20 text-purple-400">{{ $pos->position_title }}</span>
                </div>
            @empty
                <p class="text-slate-500 text-sm">No current positions.</p>
            @endforelse
            <a href="{{ route('admin.students.manage-positions', $student) }}" class="block text-center mt-3 text-xs text-indigo-400 hover:text-indigo-300 transition">Manage Positions</a>
        </div>
    </div>
</div>

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', () => {
        const classSelect = document.querySelector('form[action="{{ route('admin.students.move-class', $student) }}"] [name="class_name"]');
        const gradeField = document.querySelector('form[action="{{ route('admin.students.move-class', $student) }}"] [name="grade"]');
        if (!classSelect || !gradeField) return;

        classSelect.addEventListener('change', () => {
            const grade = classSelect.selectedOptions[0]?.dataset.grade;
            if (grade) gradeField.value = grade;
        });
    });
</script>
@endpush
