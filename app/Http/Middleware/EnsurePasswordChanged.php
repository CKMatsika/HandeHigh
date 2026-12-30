<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsurePasswordChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();

        if ($user && $user->must_change_password) {
            if (! $request->routeIs('password.first-login', 'password.first-login.update', 'logout', 'schools.logo')) {
                if ($request->expectsJson()) {
                    return response()->json([
                        'message' => 'You must change your temporary password before continuing.',
                        'redirect' => route('password.first-login'),
                    ], 403);
                }

                return redirect()->route('password.first-login');
            }
        }

        return $next($request);
    }
}
