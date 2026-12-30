<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\PhoneNormalizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginController extends Controller
{
    public function showLoginForm()
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        $loginInput = trim($credentials['email']);
        $throttleKey = $this->throttleKey($request);

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            $message = trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]);

            if ($request->expectsJson()) {
                throw ValidationException::withMessages([
                    'email' => [$message],
                ])->status(429);
            }

            return back()->withErrors([
                'email' => $message,
            ])->onlyInput('email');
        }

        $remember = $request->boolean('remember');
        $authenticated = false;

        if (filter_var($loginInput, FILTER_VALIDATE_EMAIL)) {
            $authenticated = Auth::attempt([
                'email' => $loginInput,
                'password' => $credentials['password'],
                'is_active' => true,
            ], $remember);
        } else {
            $canonicalPhone = PhoneNormalizer::canonical($loginInput);
            if (strlen($canonicalPhone) >= 9) {
                $last9 = substr($canonicalPhone, -9);
                $candidateUsers = User::where('is_active', true)
                    ->whereNotNull('phone')
                    ->where('phone', '!=', '')
                    ->whereRaw("REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(phone, ' ', ''), '-', ''), '+', ''), '(', ''), ')', '') LIKE ?", ['%' . $last9])
                    ->get()
                    ->filter(fn (User $u) => PhoneNormalizer::matches($u->phone, $canonicalPhone));

                foreach ($candidateUsers as $candidate) {
                    if (Hash::check($credentials['password'], $candidate->password)) {
                        Auth::login($candidate, $remember);
                        $authenticated = true;
                        break;
                    }
                }
            }
        }

        if ($authenticated) {
            RateLimiter::clear($throttleKey);
            $request->session()->regenerate();

            $user = Auth::user();
            if ($user && $user->must_change_password) {
                return redirect()->route('password.first-login');
            }

            if ($user && $user->can('kiosk.cashier.access') && ! $user->can('kiosk.backoffice.view')) {
                return redirect()->intended(route('admin.kiosk.cashier'));
            }

            return redirect()->intended(route('dashboard'));
        }

        RateLimiter::hit($throttleKey, 60);

        return back()->withErrors([
            'email' => 'The provided credentials do not match our records.',
        ])->onlyInput('email');
    }

    public function logout(Request $request)
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    protected function throttleKey(Request $request): string
    {
        return Str::transliterate(Str::lower($request->input('email')).'|'.$request->ip());
    }
}
