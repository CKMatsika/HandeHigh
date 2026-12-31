@extends('layouts.app')

@section('content')
<div class="space-y-6">
    <div class="flex items-center gap-4">
        <a href="{{ route('admin.students.show', $student) }}" class="text-slate-400 hover:text-slate-200 transition">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
        </a>
        <div>
            <h1 class="text-2xl font-bold text-slate-50">Edit — {{ $student->full_name }}</h1>
            <p class="text-slate-400 mt-1">Update student profile details</p>
        </div>
    </div>

    <form method="POST" action="{{ route('admin.students.update', $student) }}">
        @csrf @method('PUT')
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <div class="rounded-2xl border border-slate-800 bg-slate-900/80 p-6">
                <h3 class="text-sm font-semibold text-slate-300 mb-4">Personal Information</h3>
                <div class="space-y-4">
                    <div>
                        <label class="text-xs text-slate-400 mb-1 block">First Name *</label>
                        <input type="text" name="first_name" value="{{ old('first_name', $student->first_name) }}" required class="w-full rounded-lg border border-slate-700 bg-slate-800 text-slate-100 px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="text-xs text-slate-400 mb-1 block">Last Name *</label>
                        <input type="text" name="last_name" value="{{ old('last_name', $student->last_name) }}" required class="w-full rounded-lg border border-slate-700 bg-slate-800 text-slate-100 px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="text-xs text-slate-400 mb-1 block">Other Names</label>
                        <input type="text" name="other_names" value="{{ old('other_names', $student->other_names) }}" class="w-full rounded-lg border border-slate-700 bg-slate-800 text-slate-100 px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="text-xs text-slate-400 mb-1 block">Gender</label>
                        <select name="gender" class="w-full rounded-lg border border-slate-700 bg-slate-800 text-slate-100 px-3 py-2 text-sm">
                            <option value="">Select...</option>
                            <option value="male" {{ old('gender', $student->gender) == 'male' ? 'selected' : '' }}>Male</option>
                            <option value="female" {{ old('gender', $student->gender) == 'female' ? 'selected' : '' }}>Female</option>
                        </select>
                    </div>
                    <div>
                        <label class="text-xs text-slate-400 mb-1 block">Date of Birth</label>
                        <input type="date" name="date_of_birth" value="{{ old('date_of_birth', $student->date_of_birth?->format('Y-m-d')) }}" class="w-full rounded-lg border border-slate-700 bg-slate-800 text-slate-100 px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="text-xs text-slate-400 mb-1 block">Status</label>
                        <select name="status" class="w-full rounded-lg border border-slate-700 bg-slate-800 text-slate-100 px-3 py-2 text-sm">
                            @foreach(['active','inactive','graduated','transferred','expelled'] as $s)
                                <option value="{{ $s }}" {{ old('status', $student->status) == $s ? 'selected' : '' }}>{{ ucfirst($s) }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </div>

            <div class="rounded-2xl border border-slate-800 bg-slate-900/80 p-6">
                <h3 class="text-sm font-semibold text-slate-300 mb-4">Academic Details</h3>
                <div class="space-y-4">
                    <div>
                        <label class="text-xs text-slate-400 mb-1 block">Admission Number</label>
                        <input type="text" name="admission_number" value="{{ old('admission_number', $student->admission_number) }}" class="w-full rounded-lg border border-slate-700 bg-slate-800 text-slate-100 px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="text-xs text-slate-400 mb-1 block">Registration Number</label>
                        <input type="text" name="registration_number" value="{{ old('registration_number', $student->registration_number) }}" class="w-full rounded-lg border border-slate-700 bg-slate-800 text-slate-100 px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="text-xs text-slate-400 mb-1 block">Birth Entry Number (ZIMSEC / Exam Reg.)</label>
                        <input type="text" name="birth_entry_number" value="{{ old('birth_entry_number', $student->birth_entry_number) }}" maxlength="60" placeholder="e.g. 63-1234567-A-63" class="w-full rounded-lg border border-slate-700 bg-slate-800 text-slate-100 px-3 py-2 text-sm font-mono uppercase">
                    </div>
                    <div>
                        <label class="text-xs text-slate-400 mb-1 block">Grade</label>
                        <select name="grade" class="w-full rounded-lg border border-slate-700 bg-slate-800 text-slate-100 px-3 py-2 text-sm">
                            <option value="">Select grade...</option>
                            @foreach($gradeChoices as $g)
                                <option value="{{ $g }}" {{ old('grade', $student->grade) == $g ? 'selected' : '' }}>{{ $g }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="text-xs text-slate-400 mb-1 block">Class</label>
                        <select name="class_name" class="w-full rounded-lg border border-slate-700 bg-slate-800 text-slate-100 px-3 py-2 text-sm">
                            <option value="">Select class...</option>
                            @foreach($classes as $class)
                                <option value="{{ $class->name }}" data-grade="{{ $class->grade }}" {{ old('class_name', $student->class_name) == $class->name ? 'selected' : '' }}>{{ $class->name }} ({{ $class->grade }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="text-xs text-slate-400 mb-1 block">House</label>
                        <select name="house_id" class="w-full rounded-lg border border-slate-700 bg-slate-800 text-slate-100 px-3 py-2 text-sm">
                            <option value="">None</option>
                            @foreach($houses as $house)
                                <option value="{{ $house->id }}" {{ old('house_id', $student->house_id) == $house->id ? 'selected' : '' }}>{{ $house->emoji }} {{ $house->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </div>

            <div class="rounded-2xl border border-slate-800 bg-slate-900/80 p-6">
                <h3 class="text-sm font-semibold text-slate-300 mb-4">Additional</h3>
                <div class="space-y-4">
                    @include('admin.students._category-fields')
                    <div class="flex items-center gap-3">
                        <input type="checkbox" name="has_transport" value="1" {{ old('has_transport', $student->has_transport) ? 'checked' : '' }} class="w-4 h-4 rounded border-slate-600 bg-slate-700 text-indigo-500">
                        <label class="text-sm text-slate-300">Uses Transport</label>
                    </div>
                    <div>
                        <label class="text-xs text-slate-400 mb-1 block">Guardians</label>
                        <select name="guardian_ids[]" multiple class="w-full rounded-lg border border-slate-700 bg-slate-800 text-slate-100 px-3 py-2 text-sm" size="4">
                            @foreach($guardians as $guardian)
                                <option value="{{ $guardian->id }}" {{ $student->guardians->contains($guardian->id) ? 'selected' : '' }}>{{ $guardian->first_name ?? $guardian->name }} {{ $guardian->last_name ?? '' }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="mt-6 space-y-2">
                    <button type="submit" class="w-full bg-indigo-600 hover:bg-indigo-700 text-white px-4 py-2.5 rounded-lg text-sm font-medium transition">Update Student</button>
                </div>
            </div>
        </div>
    </form>
    <form method="POST" action="{{ route('admin.students.destroy', $student) }}" class="mt-3">
        @csrf
        @method('DELETE')
        <button type="submit" class="w-full bg-red-500/10 text-red-400 border border-red-500/20 rounded-lg px-4 py-2 text-sm hover:bg-red-500/20 transition" onclick="return confirm('Deactivate this student?')">
            Deactivate Student
        </button>
    </form>
    @can('delete', $student)
        <form method="POST" action="{{ route('admin.students.archive', $student) }}" class="mt-4 rounded-xl border border-amber-500/30 bg-amber-500/5 p-4 space-y-3" onsubmit="return confirm('Archive this student? They will leave active student and enrolment lists. Their invoices, payments, accounting, academic history, and profile will be preserved.');">
            @csrf
            <div>
                <h3 class="text-sm font-semibold text-amber-300">Archive Student</h3>
                <p class="mt-1 text-xs text-slate-400">Use this to remove the student from active records while retaining their complete history. You can restore them later from the Archived Students list.</p>
            </div>
            <label for="archive_reason" class="block text-xs font-medium text-slate-300">Reason for archiving</label>
            <textarea id="archive_reason" name="archive_reason" required minlength="5" maxlength="1000" rows="2" class="w-full rounded-lg border border-slate-700 bg-slate-800 px-3 py-2 text-sm text-slate-100" placeholder="Enter the reason for archiving this student">{{ old('archive_reason') }}</textarea>
            <label class="flex items-start gap-2 text-xs text-slate-300">
                <input type="checkbox" name="confirmation" value="1" required class="mt-0.5 rounded border-slate-600 bg-slate-800 text-amber-500">
                I understand the student will be archived, linked active enrolments will be archived, and historical records will be retained.
            </label>
            @error('archive_reason')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
            @error('confirmation')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
            <button type="submit" class="w-full rounded-lg border border-amber-500/40 bg-amber-500/10 px-4 py-2 text-sm font-semibold text-amber-200 hover:bg-amber-500/20">Archive Student</button>
        </form>
    @endcan
</div>
@endsection

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', () => {
        const classSelect = document.querySelector('[name="class_name"]');
        const gradeField = document.querySelector('[name="grade"]');
        if (!classSelect || !gradeField) return;

        const syncGradeFromClass = () => {
            const classGrade = classSelect.selectedOptions[0]?.dataset.grade;
            if (classGrade) gradeField.value = classGrade;
        };

        classSelect.addEventListener('change', syncGradeFromClass);
        if (classSelect.value) syncGradeFromClass();
    });
</script>
@endpush
