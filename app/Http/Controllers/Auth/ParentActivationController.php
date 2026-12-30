<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Guardian;
use App\Models\Student;
use App\Models\User;
use App\Services\Auth\PhoneNormalizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

class ParentActivationController extends Controller
{
    private const SESSION_KEY = 'parent_activation_verified';

    private const STAFF_ROLES = [
        'super-admin',
        'school-admin',
        'headmaster',
        'deputy-headmaster',
        'bursar',
        'accountant',
        'accounts-clerk',
        'procurement-officer',
        'stores-manager',
        'stores-person',
        'teacher',
        'librarian',
        'ict-coordinator',
    ];

    public function showForm(Request $request)
    {
        if (Auth::check()) {
            return redirect()->route('dashboard');
        }

        $verified = $request->session()->get(self::SESSION_KEY);
        if (is_array($verified) && ($verified['expires_at'] ?? 0) < time()) {
            $request->session()->forget(self::SESSION_KEY);
            $verified = null;
        }

        return view('auth.parent-activate', [
            'verified' => $verified,
        ]);
    }

    public function resetStep(Request $request)
    {
        $request->session()->forget(self::SESSION_KEY);

        return redirect()->route('parent.activate');
    }

    public function verify(Request $request)
    {
        $validated = $request->validate([
            'phone' => ['required', 'string', 'min:7', 'max:30'],
            'child_surname' => ['required', 'string', 'min:2', 'max:80'],
        ]);

        $canonicalPhone = PhoneNormalizer::canonical($validated['phone']);
        $throttleKey = 'parent-activate:' . $canonicalPhone . '|' . $request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 6)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            return back()
                ->withErrors(['phone' => "Too many verification attempts. Please wait {$seconds} seconds and try again."])
                ->withInput();
        }

        if (strlen($canonicalPhone) < 9) {
            RateLimiter::hit($throttleKey, 60);
            return back()
                ->withErrors(['phone' => 'Please enter a valid mobile number (e.g. 077 123 4567).'])
                ->withInput();
        }

        $last9 = substr($canonicalPhone, -9);

        // Find all guardian records matching this mobile number (tolerant of spaces, dashes, +263, leading 0)
        $matchingGuardians = Guardian::with(['students', 'user'])
            ->whereNotNull('phone')
            ->where('phone', '!=', '')
            ->whereRaw("REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(phone, ' ', ''), '-', ''), '+', ''), '(', ''), ')', '') LIKE ?", ['%' . $last9])
            ->get()
            ->filter(fn (Guardian $g) => PhoneNormalizer::matches($g->phone, $canonicalPhone))
            ->values();

        if ($matchingGuardians->isEmpty()) {
            RateLimiter::hit($throttleKey, 60);
            return back()
                ->withErrors([
                    'phone' => 'This mobile number is not registered in our school records yet. Please contact the school administration office to register your mobile number on your child\'s profile.',
                ])
                ->withInput();
        }

        // Collect all students linked via guardian_student pivot table
        $guardianIds = $matchingGuardians->pluck('id')->all();
        $allChildren = $matchingGuardians->flatMap(fn (Guardian $g) => $g->students)->unique('id')->values();

        if ($allChildren->isEmpty()) {
            RateLimiter::hit($throttleKey, 60);
            return back()
                ->withErrors([
                    'phone' => 'Your mobile number is on file, but no student profile is linked to it yet. Please contact the school office.',
                ])
                ->withInput();
        }

        $enteredSurname = Str::lower(trim($validated['child_surname']));
        $surnameMatched = $allChildren->contains(function (Student $s) use ($enteredSurname) {
            return Str::lower(trim((string) $s->last_name)) === $enteredSurname;
        });

        if (! $surnameMatched) {
            RateLimiter::hit($throttleKey, 60);
            return back()
                ->withErrors([
                    'child_surname' => 'We could not match that child\'s surname with this mobile number. Please check the spelling or contact the school office.',
                ])
                ->withInput();
        }

        // Check if a dedicated parent-only account is already activated (never reuse staff/admin accounts)
        $existingActiveUser = $matchingGuardians
            ->map(fn (Guardian $g) => $g->user)
            ->filter(fn ($u) => $u && $u->is_active && ! $u->must_change_password && ! $u->hasAnyRole(self::STAFF_ROLES))
            ->first();

        if ($existingActiveUser) {
            return redirect()
                ->route('login')
                ->with('status', 'Your parent account is already activated! Please sign in with your mobile number and password.');
        }

        RateLimiter::clear($throttleKey);

        $primaryGuardian = $matchingGuardians->first();
        $displayName = trim(($primaryGuardian->first_name ?? '') . ' ' . ($primaryGuardian->last_name ?? '')) ?: 'Parent / Guardian';

        $request->session()->put(self::SESSION_KEY, [
            'guardian_ids' => $guardianIds,
            'school_id' => (int) $primaryGuardian->school_id,
            'canonical_phone' => $canonicalPhone,
            'display_phone' => $validated['phone'],
            'display_name' => $displayName,
            'email' => $primaryGuardian->email,
            'children' => $allChildren->map(fn (Student $s) => trim($s->first_name . ' ' . $s->last_name))->values()->all(),
            'expires_at' => time() + 900, // 15 minutes
        ]);

        return redirect()->route('parent.activate');
    }

    public function complete(Request $request)
    {
        $verified = $request->session()->get(self::SESSION_KEY);
        if (! is_array($verified) || ($verified['expires_at'] ?? 0) < time() || empty($verified['guardian_ids'])) {
            $request->session()->forget(self::SESSION_KEY);
            return redirect()
                ->route('parent.activate')
                ->withErrors(['phone' => 'Your verification session expired. Please verify your mobile number again.']);
        }

        $validated = $request->validate([
            'password' => ['required', 'string', 'min:6', 'confirmed'],
            'email' => ['nullable', 'email', 'max:255'],
        ]);

        $schoolId = (int) $verified['school_id'];
        $canonicalPhone = (string) $verified['canonical_phone'];
        $guardianIds = array_map('intval', $verified['guardian_ids']);

        $user = DB::transaction(function () use ($verified, $validated, $schoolId, $canonicalPhone, $guardianIds) {
            $guardians = Guardian::where('school_id', $schoolId)
                ->whereIn('id', $guardianIds)
                ->get();

            // Reuse ONLY an existing parent-only user (NEVER overwrite or attach to a staff/admin account!)
            $user = $guardians
                ->map(fn (Guardian $g) => $g->user)
                ->filter(fn ($u) => $u && ! $u->hasAnyRole(self::STAFF_ROLES))
                ->first();

            if (! $user) {
                $user = User::where('school_id', $schoolId)
                    ->whereIn('phone', PhoneNormalizer::variants($canonicalPhone))
                    ->get()
                    ->first(fn (User $u) => ! $u->hasAnyRole(self::STAFF_ROLES));
            }

            $requestedEmail = trim((string) ($validated['email'] ?? ($verified['email'] ?? '')));
            if ($requestedEmail === '' || User::where('email', $requestedEmail)->when($user, fn ($q) => $q->where('id', '!=', $user->id))->exists()) {
                $requestedEmail = 'parent.' . $canonicalPhone . '@parent.handehigh.local';
                if (User::where('email', $requestedEmail)->when($user, fn ($q) => $q->where('id', '!=', $user->id))->exists()) {
                    $requestedEmail = 'parent.' . $canonicalPhone . '.' . $schoolId . '@parent.handehigh.local';
                }
            }

            if ($user) {
                $user->update([
                    'name' => $user->name ?: $verified['display_name'],
                    'phone' => $canonicalPhone,
                    'password' => Hash::make($validated['password']),
                    'is_active' => true,
                    'must_change_password' => false,
                ]);
            } else {
                $user = User::create([
                    'name' => $verified['display_name'],
                    'email' => $requestedEmail,
                    'phone' => $canonicalPhone,
                    'school_id' => $schoolId,
                    'password' => Hash::make($validated['password']),
                    'is_active' => true,
                    'must_change_password' => false,
                    'email_verified_at' => now(),
                ]);
            }

            Role::firstOrCreate(['name' => 'parent', 'guard_name' => 'web']);
            if (! $user->hasRole('parent')) {
                $user->assignRole('parent');
            }

            // Link all matching guardian records in this school to this user
            Guardian::where('school_id', $schoolId)
                ->whereIn('id', $guardianIds)
                ->update(['user_id' => $user->id]);

            AuditLog::create([
                'school_id' => $schoolId,
                'user_id' => $user->id,
                'action' => 'parent_activated',
                'module' => 'auth',
                'model_type' => User::class,
                'model_id' => $user->id,
                'description' => "Parent {$user->name} ({$canonicalPhone}) activated portal access via mobile number.",
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
            ]);

            return $user;
        });

        $request->session()->forget(self::SESSION_KEY);
        Auth::login($user, true);
        $request->session()->regenerate();

        return redirect()
            ->route('parent.dashboard')
            ->with('status', 'Welcome! Your parent account is now active.');
    }
}
