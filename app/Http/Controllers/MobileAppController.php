<?php

namespace App\Http\Controllers;

use App\Models\School;

class MobileAppController extends Controller
{
    public function parentHub()
    {
        $school = School::first();

        return view('auth.app-install-hub', [
            'audience' => 'parent',
            'school' => $school,
        ]);
    }

    public function teacherHub()
    {
        $school = School::first();

        return view('auth.app-install-hub', [
            'audience' => 'teacher',
            'school' => $school,
        ]);
    }
}
