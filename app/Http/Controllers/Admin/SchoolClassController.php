<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SchoolClass;
use App\Rules\TenantExists;
use App\Services\Admissions\ClassCapacityService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class SchoolClassController extends Controller
{
    public function index(ClassCapacityService $capacity)
    {
        $user = Auth::user();
        $school = $user?->school;

        if (! $school) {
            abort(403);
        }

        $classes = SchoolClass::where('school_id', $school->id)
            ->with('teacher')
            ->orderBy('academic_year', 'desc')
            ->orderBy('grade')
            ->orderBy('name')
            ->paginate(20);
        $classes->getCollection()->each(fn (SchoolClass $class) => $class->setAttribute('capacity_snapshot', $capacity->snapshot($class)));

        return view('admin.classes.index', [
            'school' => $school,
            'classes' => $classes,
        ]);
    }

    public function create()
    {
        $user = Auth::user();
        $school = $user?->school;

        if (! $school) {
            abort(403);
        }

        $teachers = $school->users()->whereHas('roles', function ($q) {
            $q->where('name', 'teacher');
        })->get();

        return view('admin.classes.create', [
            'school' => $school,
            'teachers' => $teachers,
        ]);
    }

    public function store(Request $request)
    {
        $user = Auth::user();
        $school = $user?->school;

        if (! $school) {
            abort(403);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'grade' => ['required', 'string', 'max:50'],
            'academic_year' => ['required', 'string', 'max:20'],
            'term' => ['nullable', 'string', 'max:50'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'teacher_id' => ['nullable', TenantExists::make('users')],
        ]);

        if (filled($validated['capacity'] ?? null) && ! Auth::user()->can('admissions.capacity.manage')) {
            abort(403, 'You are not authorized to set class capacity.');
        }

        $school->classes()->create($validated);

        return redirect()->route('admin.classes.index')
            ->with('success', 'Class created successfully.');
    }

    public function show(SchoolClass $class, ClassCapacityService $capacity)
    {
        $user = Auth::user();
        $school = $user?->school;

        if (! $school || $class->school_id !== $school->id) {
            abort(403);
        }

        $class->load(['teacher', 'curricula.subject', 'enrollments.student']);
        $class->setAttribute('capacity_snapshot', $capacity->snapshot($class));

        return view('admin.classes.show', [
            'school' => $school,
            'class' => $class,
        ]);
    }

    public function edit(SchoolClass $class)
    {
        $user = Auth::user();
        $school = $user?->school;

        if (! $school || $class->school_id !== $school->id) {
            abort(403);
        }

        $teachers = $school->users()->whereHas('roles', function ($q) {
            $q->where('name', 'teacher');
        })->get();

        return view('admin.classes.edit', [
            'school' => $school,
            'class' => $class,
            'teachers' => $teachers,
        ]);
    }

    public function update(Request $request, SchoolClass $class)
    {
        $user = Auth::user();
        $school = $user?->school;

        if (! $school || $class->school_id !== $school->id) {
            abort(403);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'grade' => ['required', 'string', 'max:50'],
            'academic_year' => ['required', 'string', 'max:20'],
            'term' => ['nullable', 'string', 'max:50'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'teacher_id' => ['nullable', TenantExists::make('users')],
        ]);

        if ((string) ($validated['capacity'] ?? '') !== (string) ($class->capacity ?? '')
            && ! Auth::user()->can('admissions.capacity.manage')) {
            abort(403, 'You are not authorized to change class capacity.');
        }

        $class->update($validated);

        return redirect()->route('admin.classes.index')
            ->with('success', 'Class updated successfully.');
    }

    public function destroy(SchoolClass $class)
    {
        $user = Auth::user();
        $school = $user?->school;

        if (! $school || $class->school_id !== $school->id) {
            abort(403);
        }

        $class->delete();

        return redirect()->route('admin.classes.index')
            ->with('success', 'Class deleted successfully.');
    }
}
