<?php

namespace App\Http\Middleware;

use App\Models\School;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;

class ResolveTenant
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();

        if (! $user || (! $user->school_id && ! $user->hasRole('super-admin'))) {
            abort(403);
        }

        Context::add('user_id', $user->id);

        if ($user->school_id) {
            $school = School::find($user->school_id);

            if (! $school) {
                abort(403);
            }

            app(TenantContext::class)->set($school);
            Context::add([
                'school_id' => $school->id,
                'school_name' => $school->name,
            ]);
        }

        return $next($request);
    }
}
