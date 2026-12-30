<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Guardian;
use App\Models\School;
use App\Models\User;
use App\Services\Auth\PhoneNormalizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class GuardianController extends Controller
{
    private function resolveSchool(?User $user): ?School
    {
        if ($user?->school) {
            return $user->school;
        }

        if ($user?->hasRole('super-admin')) {
            return School::first();
        }

        return null;
    }

    public function index(Request $request)
    {
        $school = $this->resolveSchool(Auth::user());
        if (! $school) {
            abort(403);
        }

        $search = trim((string) $request->input('search', ''));
        $statusFilter = (string) $request->input('status', '');

        $query = Guardian::where('school_id', $school->id)
            ->with(['user:id,name,phone,email,is_active,must_change_password', 'students']);

        if ($search !== '') {
            $terms = preg_split('/\s+/', $search, -1, PREG_SPLIT_NO_EMPTY) ?: [];
            foreach ($terms as $term) {
                $like = '%' . $term . '%';
                $query->where(function ($q) use ($like) {
                    $q->where('first_name', 'like', $like)
                        ->orWhere('last_name', 'like', $like)
                        ->orWhere('phone', 'like', $like)
                        ->orWhere('email', 'like', $like)
                        ->orWhereHas('students', function ($sq) use ($like) {
                            $sq->where('first_name', 'like', $like)
                                ->orWhere('last_name', 'like', $like)
                                ->orWhere('admission_number', 'like', $like);
                        });
                });
            }
        }

        if ($statusFilter === 'activated') {
            $query->whereHas('user', fn ($u) => $u->where('is_active', true)->where('must_change_password', false));
        } elseif ($statusFilter === 'pending') {
            $query->whereNotNull('phone')
                ->where('phone', '!=', '')
                ->where(function ($q) {
                    $q->whereNull('user_id')
                        ->orWhereHas('user', fn ($u) => $u->where('must_change_password', true));
                });
        } elseif ($statusFilter === 'missing_phone') {
            $query->where(function ($q) {
                $q->whereNull('phone')->orWhere('phone', '');
            });
        } elseif ($statusFilter === 'unlinked') {
            $query->whereDoesntHave('students');
        }

        $guardians = $query
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->paginate(25)
            ->withQueryString();

        $totalCount = Guardian::where('school_id', $school->id)->count();
        $withPhoneCount = Guardian::where('school_id', $school->id)->whereNotNull('phone')->where('phone', '!=', '')->count();
        $activatedCount = Guardian::where('school_id', $school->id)
            ->whereHas('user', fn ($u) => $u->where('is_active', true)->where('must_change_password', false))
            ->count();

        return view('admin.guardians.index', [
            'school' => $school,
            'guardians' => $guardians,
            'search' => $search,
            'statusFilter' => $statusFilter,
            'totalCount' => $totalCount,
            'withPhoneCount' => $withPhoneCount,
            'activatedCount' => $activatedCount,
        ]);
    }

    /**
     * On-demand search endpoint for linking an existing guardian on a Student Profile.
     * Returns only matching guardians (max 10) so unrelated guardians are never exposed in bulk.
     */
    public function search(Request $request): JsonResponse
    {
        $school = $this->resolveSchool(Auth::user());
        $q = trim((string) $request->query('q', ''));

        if (! $school || mb_strlen($q) < 2) {
            return response()->json(['guardians' => []]);
        }

        $terms = preg_split('/\s+/', $q, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $query = Guardian::where('school_id', $school->id)->with('students');

        foreach ($terms as $term) {
            $like = '%' . $term . '%';
            $query->where(function ($sub) use ($like) {
                $sub->where('first_name', 'like', $like)
                    ->orWhere('last_name', 'like', $like)
                    ->orWhere('phone', 'like', $like)
                    ->orWhere('email', 'like', $like);
            });
        }

        $matches = $query
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->limit(10)
            ->get()
            ->map(function (Guardian $g) {
                $children = $g->students->map(fn ($s) => trim($s->first_name . ' ' . $s->last_name))->implode(', ');

                return [
                    'id' => $g->id,
                    'full_name' => trim($g->first_name . ' ' . $g->last_name) ?: 'Guardian #' . $g->id,
                    'phone' => $g->phone ?: 'No mobile',
                    'email' => $g->email,
                    'children' => $children,
                ];
            })
            ->values();

        return response()->json(['guardians' => $matches]);
    }

    public function store(Request $request)
    {
        $user = Auth::user();
        $school = $this->resolveSchool($user);
        if (! $school) {
            abort(403);
        }

        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'string', 'min:7', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
        ]);

        $canonicalPhone = PhoneNormalizer::canonical($validated['phone']);
        if (strlen($canonicalPhone) >= 9) {
            $last9 = substr($canonicalPhone, -9);
            $existing = Guardian::where('school_id', $school->id)
                ->whereNotNull('phone')
                ->where('phone', '!=', '')
                ->whereRaw("REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(phone, ' ', ''), '-', ''), '+', ''), '(', ''), ')', '') LIKE ?", ['%' . $last9])
                ->get()
                ->first(fn (Guardian $g) => PhoneNormalizer::matches($g->phone, $canonicalPhone));

            if ($existing) {
                return back()
                    ->withErrors(['phone' => "A parent/guardian with this mobile number already exists: {$existing->first_name} {$existing->last_name} ({$existing->phone}). Edit their record instead."])
                    ->withInput();
            }
        }

        $guardian = Guardian::create([
            'school_id' => $school->id,
            'first_name' => trim($validated['first_name']),
            'last_name' => trim($validated['last_name']),
            'phone' => trim($validated['phone']),
            'email' => ! empty($validated['email']) ? trim($validated['email']) : null,
            'address' => ! empty($validated['address']) ? trim($validated['address']) : null,
        ]);

        AuditLog::create([
            'school_id' => $school->id,
            'user_id' => $user?->id,
            'action' => 'guardian_created',
            'module' => 'students',
            'model_type' => Guardian::class,
            'model_id' => $guardian->id,
            'description' => "Created guardian {$guardian->first_name} {$guardian->last_name} ({$guardian->phone}) from Parents & Guardians Management.",
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
        ]);

        return back()->with('status', "Added parent/guardian {$guardian->first_name} {$guardian->last_name}.");
    }

    public function update(Request $request, Guardian $guardian)
    {
        $user = Auth::user();
        $school = $this->resolveSchool($user);
        if (! $school || (int) $guardian->school_id !== (int) $school->id) {
            abort(403);
        }

        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'string', 'min:7', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
        ]);

        $canonicalPhone = PhoneNormalizer::canonical($validated['phone']);

        DB::transaction(function () use ($guardian, $validated, $canonicalPhone, $school, $user) {
            $oldPhone = $guardian->phone;
            $guardian->update([
                'first_name' => trim($validated['first_name']),
                'last_name' => trim($validated['last_name']),
                'phone' => trim($validated['phone']),
                'email' => ! empty($validated['email']) ? trim($validated['email']) : null,
                'address' => ! empty($validated['address']) ? trim($validated['address']) : null,
            ]);

            if ($guardian->user && $canonicalPhone !== '') {
                $guardian->user->update([
                    'name' => trim($validated['first_name'] . ' ' . $validated['last_name']),
                    'phone' => $canonicalPhone,
                ]);
            }

            AuditLog::create([
                'school_id' => $school->id,
                'user_id' => $user?->id,
                'action' => 'guardian_updated',
                'module' => 'students',
                'model_type' => Guardian::class,
                'model_id' => $guardian->id,
                'description' => "Updated guardian {$guardian->first_name} {$guardian->last_name} (phone: {$oldPhone} -> {$guardian->phone}).",
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
            ]);
        });

        return back()->with('status', "Updated {$guardian->first_name} {$guardian->last_name} (Parent App login phone synced automatically).");
    }

    public function destroy(Guardian $guardian)
    {
        $user = Auth::user();
        $school = $this->resolveSchool($user);
        if (! $school || (int) $guardian->school_id !== (int) $school->id) {
            abort(403);
        }

        if ($guardian->students()->exists()) {
            return back()->withErrors([
                'guardian' => "Cannot delete {$guardian->first_name} {$guardian->last_name} while still linked to a student. Unlink them from their student profile(s) first.",
            ]);
        }

        $name = trim($guardian->first_name . ' ' . $guardian->last_name);
        $guardian->delete();

        AuditLog::create([
            'school_id' => $school->id,
            'user_id' => $user?->id,
            'action' => 'guardian_deleted',
            'module' => 'students',
            'model_type' => Guardian::class,
            'model_id' => $guardian->id,
            'description' => "Deleted unlinked guardian {$name}.",
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
        ]);

        return back()->with('status', "Deleted unlinked guardian {$name}.");
    }
}
