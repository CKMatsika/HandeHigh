<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Guardian;
use App\Models\Student;
use App\Models\User;
use App\Rules\TenantExists;
use App\Services\Auth\PhoneNormalizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class StudentGuardianController extends Controller
{
    public function store(Request $request, Student $student)
    {
        $user = Auth::user();
        $school = $user?->school;
        if (! $school || (int) $student->school_id !== (int) $school->id) {
            abort(403);
        }

        if ($student->status === 'archived') {
            return back()->withErrors(['guardian' => 'Restore this archived student before modifying guardians.']);
        }

        $mode = $request->input('mode', 'new');

        if ($mode === 'existing') {
            $validated = $request->validate([
                'existing_guardian_id' => ['required', 'integer', TenantExists::make('guardians')],
                'relationship' => ['nullable', 'string', 'max:50'],
                'is_primary' => ['nullable', 'boolean'],
            ]);

            $guardian = Guardian::where('school_id', $school->id)
                ->findOrFail($validated['existing_guardian_id']);
            $relationship = trim((string) ($validated['relationship'] ?? '')) ?: 'Guardian';
            $isPrimary = $request->boolean('is_primary') || $student->guardians()->count() === 0;

            DB::transaction(function () use ($student, $guardian, $relationship, $isPrimary, $school, $user) {
                if ($isPrimary) {
                    DB::table('guardian_student')
                        ->where('student_id', $student->id)
                        ->update(['is_primary' => false]);
                }

                $student->guardians()->syncWithoutDetaching([
                    $guardian->id => [
                        'relationship' => $relationship,
                        'is_primary' => $isPrimary,
                    ],
                ]);

                if ($isPrimary) {
                    $student->update(['guardian_id' => $guardian->id]);
                }

                AuditLog::create([
                    'school_id' => $school->id,
                    'user_id' => $user?->id,
                    'action' => 'guardian_linked',
                    'module' => 'students',
                    'model_type' => Student::class,
                    'model_id' => $student->id,
                    'description' => "Linked existing guardian {$guardian->first_name} {$guardian->last_name} ({$guardian->phone}) to {$student->full_name}.",
                    'ip_address' => request()->ip(),
                    'user_agent' => request()->userAgent(),
                ]);
            });

            return redirect()
                ->route('admin.students.show', ['student' => $student, 'tab' => 'overview'])
                ->with('status', "Linked guardian {$guardian->first_name} {$guardian->last_name} to {$student->full_name}.");
        }

        // Default mode: Create New Guardian (with smart sibling phone deduplication)
        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'string', 'min:7', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'relationship' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string', 'max:255'],
            'is_primary' => ['nullable', 'boolean'],
        ]);

        $canonicalPhone = PhoneNormalizer::canonical($validated['phone']);
        $relationship = trim((string) ($validated['relationship'] ?? '')) ?: 'Guardian';
        $isPrimary = $request->boolean('is_primary') || $student->guardians()->count() === 0;
        $reusedSiblingGuardian = false;

        $guardian = DB::transaction(function () use ($student, $validated, $canonicalPhone, $relationship, $isPrimary, $school, $user, &$reusedSiblingGuardian) {
            // Check if a guardian with this mobile number already exists in this school (sibling match)
            $guardian = null;
            if (strlen($canonicalPhone) >= 9) {
                $last9 = substr($canonicalPhone, -9);
                $guardian = Guardian::where('school_id', $school->id)
                    ->whereNotNull('phone')
                    ->where('phone', '!=', '')
                    ->whereRaw("REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(phone, ' ', ''), '-', ''), '+', ''), '(', ''), ')', '') LIKE ?", ['%' . $last9])
                    ->get()
                    ->first(fn (Guardian $g) => PhoneNormalizer::matches($g->phone, $canonicalPhone));
            }

            if ($guardian) {
                $reusedSiblingGuardian = true;
                $updates = [];
                if (empty($guardian->email) && ! empty($validated['email'])) {
                    $updates['email'] = trim($validated['email']);
                }
                if (empty($guardian->address) && ! empty($validated['address'])) {
                    $updates['address'] = trim($validated['address']);
                }
                if (! empty($updates)) {
                    $guardian->update($updates);
                }
            } else {
                $guardian = Guardian::create([
                    'school_id' => $school->id,
                    'first_name' => trim($validated['first_name']),
                    'last_name' => trim($validated['last_name']),
                    'phone' => trim($validated['phone']),
                    'email' => ! empty($validated['email']) ? trim($validated['email']) : null,
                    'address' => ! empty($validated['address']) ? trim($validated['address']) : null,
                ]);
            }

            if ($isPrimary) {
                DB::table('guardian_student')
                    ->where('student_id', $student->id)
                    ->update(['is_primary' => false]);
            }

            $student->guardians()->syncWithoutDetaching([
                $guardian->id => [
                    'relationship' => $relationship,
                    'is_primary' => $isPrimary,
                ],
            ]);

            if ($isPrimary) {
                $student->update(['guardian_id' => $guardian->id]);
            }

            AuditLog::create([
                'school_id' => $school->id,
                'user_id' => $user?->id,
                'action' => $reusedSiblingGuardian ? 'guardian_linked_by_phone' : 'guardian_created',
                'module' => 'students',
                'model_type' => Student::class,
                'model_id' => $student->id,
                'description' => ($reusedSiblingGuardian ? 'Matched existing sibling guardian ' : 'Added guardian ')
                    . "{$guardian->first_name} {$guardian->last_name} ({$guardian->phone}) to {$student->full_name}.",
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
            ]);

            return $guardian;
        });

        $message = $reusedSiblingGuardian
            ? "Matched existing parent record ({$guardian->first_name} {$guardian->last_name}) by mobile number and linked to {$student->full_name} so all siblings share one Parent App account."
            : "Added guardian {$guardian->first_name} {$guardian->last_name} ({$guardian->phone}). They can now activate the Parent App using their mobile number and child's surname.";

        return redirect()
            ->route('admin.students.show', ['student' => $student, 'tab' => 'overview'])
            ->with('status', $message);
    }

    public function update(Request $request, Student $student, Guardian $guardian)
    {
        $user = Auth::user();
        $school = $user?->school;
        if (! $school || (int) $student->school_id !== (int) $school->id || (int) $guardian->school_id !== (int) $school->id) {
            abort(403);
        }

        if ($student->status === 'archived') {
            return back()->withErrors(['guardian' => 'Restore this archived student before modifying guardians.']);
        }

        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'string', 'min:7', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'relationship' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string', 'max:255'],
            'is_primary' => ['nullable', 'boolean'],
        ]);

        $relationship = trim((string) ($validated['relationship'] ?? '')) ?: 'Guardian';
        $isPrimary = $request->boolean('is_primary');
        $canonicalPhone = PhoneNormalizer::canonical($validated['phone']);

        DB::transaction(function () use ($student, $guardian, $validated, $relationship, $isPrimary, $canonicalPhone, $school, $user) {
            $oldPhone = $guardian->phone;

            $guardian->update([
                'first_name' => trim($validated['first_name']),
                'last_name' => trim($validated['last_name']),
                'phone' => trim($validated['phone']),
                'email' => ! empty($validated['email']) ? trim($validated['email']) : null,
                'address' => ! empty($validated['address']) ? trim($validated['address']) : null,
            ]);

            // Keep activated Parent App user's login phone number in sync
            if ($guardian->user && $canonicalPhone !== '') {
                $guardian->user->update([
                    'name' => trim($validated['first_name'] . ' ' . $validated['last_name']),
                    'phone' => $canonicalPhone,
                ]);
            }

            if ($isPrimary) {
                DB::table('guardian_student')
                    ->where('student_id', $student->id)
                    ->where('guardian_id', '!=', $guardian->id)
                    ->update(['is_primary' => false]);
            }

            $student->guardians()->updateExistingPivot($guardian->id, [
                'relationship' => $relationship,
                'is_primary' => $isPrimary,
            ]);

            if ($isPrimary) {
                $student->update(['guardian_id' => $guardian->id]);
            }

            AuditLog::create([
                'school_id' => $school->id,
                'user_id' => $user?->id,
                'action' => 'guardian_updated',
                'module' => 'students',
                'model_type' => Guardian::class,
                'model_id' => $guardian->id,
                'description' => "Updated guardian {$guardian->first_name} {$guardian->last_name} on {$student->full_name} (phone: {$oldPhone} -> {$guardian->phone}).",
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
            ]);
        });

        return redirect()
            ->route('admin.students.show', ['student' => $student, 'tab' => 'overview'])
            ->with('status', "Updated guardian {$guardian->first_name} {$guardian->last_name}.");
    }

    public function destroy(Request $request, Student $student, Guardian $guardian)
    {
        $user = Auth::user();
        $school = $user?->school;
        if (! $school || (int) $student->school_id !== (int) $school->id || (int) $guardian->school_id !== (int) $school->id) {
            abort(403);
        }

        if ($student->status === 'archived') {
            return back()->withErrors(['guardian' => 'Restore this archived student before modifying guardians.']);
        }

        DB::transaction(function () use ($student, $guardian, $school, $user) {
            $student->guardians()->detach($guardian->id);

            if ((int) $student->guardian_id === (int) $guardian->id) {
                $nextGuardianId = DB::table('guardian_student')
                    ->where('student_id', $student->id)
                    ->orderByDesc('is_primary')
                    ->value('guardian_id');

                $student->update(['guardian_id' => $nextGuardianId]);
            }

            AuditLog::create([
                'school_id' => $school->id,
                'user_id' => $user?->id,
                'action' => 'guardian_unlinked',
                'module' => 'students',
                'model_type' => Student::class,
                'model_id' => $student->id,
                'description' => "Unlinked guardian {$guardian->first_name} {$guardian->last_name} from {$student->full_name}.",
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
            ]);
        });

        return redirect()
            ->route('admin.students.show', ['student' => $student, 'tab' => 'overview'])
            ->with('status', "Unlinked guardian {$guardian->first_name} {$guardian->last_name} from {$student->full_name}.");
    }
}
