<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Guardian;
use App\Models\School;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AppAccessController extends Controller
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
        $user = Auth::user();
        $school = $this->resolveSchool($user);

        if (! $school) {
            abort(400, 'No school context available for this user.');
        }

        $search = trim((string) $request->input('search', ''));
        $statusFilter = (string) $request->input('status', '');

        $baseQuery = Guardian::where('school_id', $school->id)
            ->with(['user:id,name,phone,email,is_active,must_change_password', 'students:id,first_name,last_name,grade,class_name']);

        if ($search !== '') {
            $like = '%' . $search . '%';
            $baseQuery->where(function ($q) use ($like) {
                $q->where('first_name', 'like', $like)
                    ->orWhere('last_name', 'like', $like)
                    ->orWhere('phone', 'like', $like)
                    ->orWhere('email', 'like', $like);
            });
        }

        if ($statusFilter === 'activated') {
            $baseQuery->whereHas('user', fn ($u) => $u->where('is_active', true)->where('must_change_password', false));
        } elseif ($statusFilter === 'pending') {
            $baseQuery->whereNotNull('phone')
                ->where('phone', '!=', '')
                ->where(function ($q) {
                    $q->whereNull('user_id')
                        ->orWhereHas('user', fn ($u) => $u->where('must_change_password', true));
                });
        } elseif ($statusFilter === 'missing_phone') {
            $baseQuery->where(function ($q) {
                $q->whereNull('phone')->orWhere('phone', '');
            });
        }

        $guardians = $baseQuery
            ->orderByRaw("CASE WHEN phone IS NOT NULL AND phone != '' THEN 0 ELSE 1 END")
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->paginate(25)
            ->withQueryString();

        $totalGuardians = Guardian::where('school_id', $school->id)->count();
        $withPhoneCount = Guardian::where('school_id', $school->id)
            ->whereNotNull('phone')
            ->where('phone', '!=', '')
            ->count();
        $activatedCount = Guardian::where('school_id', $school->id)
            ->whereHas('user', fn ($u) => $u->where('is_active', true)->where('must_change_password', false))
            ->count();

        $parentAppUrl = route('app.parent');
        $teacherAppUrl = route('app.teacher');

        $schoolName = $school->display_name ?: $school->name;
        $parentShareText = "Dear Parent/Guardian,\n\nInstall the {$schoolName} Parent App on your phone to view your child's fees, statements, and results:\n{$parentAppUrl}\n\nFirst-time setup: Tap 'Activate with Mobile Number' and enter your registered mobile number + your child's surname.";
        $teacherShareText = "Dear Teacher,\n\nInstall the {$schoolName} Teacher App on your phone or laptop:\n{$teacherAppUrl}\n\nSign in with your school email and temporary password (you will be prompted to set your own personal password on first login).";

        return view('admin.app-access.index', [
            'school' => $school,
            'guardians' => $guardians,
            'search' => $search,
            'statusFilter' => $statusFilter,
            'totalGuardians' => $totalGuardians,
            'withPhoneCount' => $withPhoneCount,
            'activatedCount' => $activatedCount,
            'parentAppUrl' => $parentAppUrl,
            'teacherAppUrl' => $teacherAppUrl,
            'parentShareText' => $parentShareText,
            'teacherShareText' => $teacherShareText,
        ]);
    }

    public function resetGuardianAccess(Request $request, Guardian $guardian)
    {
        $user = Auth::user();
        $school = $this->resolveSchool($user);

        if (! $school || (int) $guardian->school_id !== (int) $school->id) {
            abort(403);
        }

        if ($guardian->user) {
            $guardian->user->forceFill([
                'must_change_password' => true,
            ])->save();

            AuditLog::create([
                'school_id' => $school->id,
                'user_id' => $user?->id,
                'action' => 'parent_access_reset',
                'module' => 'auth',
                'model_type' => Guardian::class,
                'model_id' => $guardian->id,
                'description' => "Reset parent portal access for {$guardian->first_name} {$guardian->last_name} ({$guardian->phone}) so they can re-activate with a new password.",
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
            ]);
        }

        return back()->with('status', "Access reset for {$guardian->first_name} {$guardian->last_name}. They can now re-activate with their mobile number and child's surname.");
    }
}
