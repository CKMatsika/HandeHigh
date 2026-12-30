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

    public function previewStandardize(\App\Services\StudentClassMappingService $classMapping)
    {
        $school = Auth::user()?->school;
        if (! $school) {
            abort(403);
        }

        $plan = $this->buildStandardizationPlan((int) $school->id, $classMapping);

        return view('admin.classes.standardize', [
            'school' => $school,
            'studentChanges' => $plan['students'],
            'enrollmentChanges' => $plan['enrollments'],
            'classChanges' => $plan['classes'],
        ]);
    }

    public function applyStandardize(\App\Services\StudentClassMappingService $classMapping)
    {
        $user = Auth::user();
        $school = $user?->school;
        if (! $school) {
            abort(403);
        }

        $plan = $this->buildStandardizationPlan((int) $school->id, $classMapping);
        $totalChanges = count($plan['classes']) + count($plan['students']) + count($plan['enrollments']);

        if ($totalChanges === 0) {
            return redirect()->route('admin.classes.standardize')
                ->with('status', 'All class and stream names are already standardized.');
        }

        \Illuminate\Support\Facades\DB::transaction(function () use ($plan, $school, $user) {
            foreach ($plan['classes'] as $item) {
                SchoolClass::where('school_id', $school->id)
                    ->where('id', $item['id'])
                    ->update(['name' => $item['new_name']]);
            }

            foreach ($plan['students'] as $item) {
                \App\Models\Student::where('school_id', $school->id)
                    ->where('id', $item['id'])
                    ->update(['class_name' => $item['new_name']]);
            }

            foreach ($plan['enrollments'] as $item) {
                \App\Models\Enrollment::where('school_id', $school->id)
                    ->where('id', $item['id'])
                    ->update(['class_name' => $item['new_name']]);
            }

            \App\Models\AuditLog::create([
                'school_id' => $school->id,
                'user_id' => $user?->id,
                'action' => 'standardize_class_names',
                'module' => 'academics',
                'model_type' => SchoolClass::class,
                'model_id' => null,
                'description' => sprintf(
                    'Standardized class/stream names: %d class register row(s), %d student profile(s), %d active enrollment(s).',
                    count($plan['classes']),
                    count($plan['students']),
                    count($plan['enrollments'])
                ),
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
            ]);
        });

        return redirect()->route('admin.classes.standardize')
            ->with('status', "Standardized {$totalChanges} record(s) cleanly and recorded in the Audit Log.");
    }

    private function buildStandardizationPlan(int $schoolId, \App\Services\StudentClassMappingService $classMapping): array
    {
        $classChanges = [];
        foreach (SchoolClass::where('school_id', $schoolId)->get(['id', 'grade', 'name', 'academic_year']) as $c) {
            $canonical = $classMapping->canonicalFullClassName($c->grade, $c->name);
            if ($canonical && $canonical !== trim((string) $c->name)) {
                $classChanges[] = [
                    'id' => $c->id,
                    'label' => ($c->academic_year ?: 'All Years') . ' · ' . ($c->grade ?: '—'),
                    'old_name' => $c->name,
                    'new_name' => $canonical,
                ];
            }
        }

        $studentChanges = [];
        foreach (\App\Models\Student::where('school_id', $schoolId)->where('status', '!=', 'archived')->whereNotNull('class_name')->where('class_name', '!=', '')->get(['id', 'first_name', 'last_name', 'grade', 'class_name']) as $s) {
            $rawGrade = $s->getRawOriginal('grade');
            $rawClass = $s->getRawOriginal('class_name');
            $canonical = $classMapping->canonicalFullClassName($rawGrade ?: $rawClass, $rawClass);
            if ($canonical && $canonical !== trim((string) $rawClass)) {
                $studentChanges[] = [
                    'id' => $s->id,
                    'label' => trim($s->first_name . ' ' . $s->last_name) . ' (' . ($rawGrade ?: '—') . ')',
                    'old_name' => $rawClass,
                    'new_name' => $canonical,
                ];
            }
        }

        $enrollmentChanges = [];
        foreach (\App\Models\Enrollment::where('school_id', $schoolId)->where('status', 'active')->whereNotNull('class_name')->where('class_name', '!=', '')->get(['id', 'student_id', 'academic_year', 'grade', 'class_name']) as $e) {
            $canonical = $classMapping->canonicalFullClassName($e->grade ?: $e->class_name, $e->class_name);
            if ($canonical && $canonical !== trim((string) $e->class_name)) {
                $enrollmentChanges[] = [
                    'id' => $e->id,
                    'label' => 'Enrollment #' . $e->id . ' (' . ($e->academic_year ?: '—') . ' · ' . ($e->grade ?: '—') . ')',
                    'old_name' => $e->class_name,
                    'new_name' => $canonical,
                ];
            }
        }

        return [
            'classes' => $classChanges,
            'students' => $studentChanges,
            'enrollments' => $enrollmentChanges,
        ];
    }
}
