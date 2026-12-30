<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class FirstLoginPasswordController extends Controller
{
    public function show()
    {
        $user = Auth::user();
        if (! $user) {
            return redirect()->route('login');
        }

        if (! $user->must_change_password) {
            return redirect()->route('dashboard');
        }

        return view('auth.first-login-password', [
            'user' => $user,
        ]);
    }

    public function update(Request $request)
    {
        $user = Auth::user();
        if (! $user) {
            return redirect()->route('login');
        }

        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed', 'different:current_password'],
        ], [
            'password.different' => 'Your new password must be different from your temporary password.',
        ]);

        if (! Hash::check($validated['current_password'], $user->password)) {
            return back()->withErrors([
                'current_password' => 'The temporary password you entered is incorrect.',
            ]);
        }

        $user->forceFill([
            'password' => Hash::make($validated['password']),
            'must_change_password' => false,
        ])->save();

        if ($user->school_id) {
            AuditLog::create([
                'school_id' => $user->school_id,
                'user_id' => $user->id,
                'action' => 'first_login_password_changed',
                'module' => 'auth',
                'model_type' => get_class($user),
                'model_id' => $user->id,
                'description' => "{$user->name} updated their temporary password on first login.",
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
            ]);
        }

        return redirect()
            ->route('dashboard')
            ->with('status', 'Your password has been updated. Welcome to Hande High School ERP!');
    }
}
