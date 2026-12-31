<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Result;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ParentController extends Controller
{
    public function dashboard()
    {
        $user = Auth::user();
        $school = $user?->school;

        if (! $school || ! $user->hasRole(['parent', 'super-admin'])) {
            abort(403);
        }

        $guardian = null;
        $students = collect();
        $invoices = collect();
        $results = collect();
        $attendance = collect();
        $announcements = collect();
        $communications = collect();
        
        if ($user->hasRole('parent')) {
            $guardians = $school->guardians()->where('user_id', $user->id)->get();
            $guardian = $guardians->first();
            if (! $guardian) {
                abort(403);
            }
            $guardianIds = $guardians->pluck('id')->all();
            $pivotStudentIds = \Illuminate\Support\Facades\DB::table('guardian_student')
                ->whereIn('guardian_id', $guardianIds)
                ->pluck('student_id')
                ->all();
            $students = empty($pivotStudentIds)
                ? collect()
                : Student::where('school_id', $school->id)
                    ->whereIn('id', $pivotStudentIds)
                    ->with(['enrollments.class', 'invoices', 'results'])
                    ->get();
            
            // Real invoices for guardian's children (excluding cancelled)
            $studentIds = $students->pluck('id');
            $invoices = $studentIds->isEmpty()
                ? collect()
                : Invoice::where('school_id', $school->id)
                    ->whereIn('student_id', $studentIds)
                    ->where('status', '!=', 'cancelled')
                    ->orderBy('issued_at', 'desc')
                    ->get();

            // Real academic results for guardian's children
            $results = $studentIds->isEmpty()
                ? collect()
                : Result::whereIn('student_id', $studentIds)
                    ->with(['student', 'subject'])
                    ->orderBy('created_at', 'desc')
                    ->limit(15)
                    ->get();

            // Real attendance records for guardian's children (polymorphic attendable_type/attendable_id)
            if ($studentIds->isNotEmpty() && \Illuminate\Support\Facades\Schema::hasTable('attendances')) {
                $studentsById = $students->keyBy('id');
                $rawAttendance = \App\Models\Attendance::where('school_id', $school->id)
                    ->where('attendable_type', Student::class)
                    ->whereIn('attendable_id', $studentIds)
                    ->orderByDesc('attendance_date')
                    ->limit(20)
                    ->get();

                $attendance = $rawAttendance->map(function ($a) use ($studentsById) {
                    $st = $studentsById->get($a->attendable_id);

                    return (object) [
                        'student' => $st ? trim($st->first_name . ' ' . $st->last_name) : 'Student #' . $a->attendable_id,
                        'date' => $a->attendance_date instanceof \Carbon\Carbon ? $a->attendance_date : \Carbon\Carbon::parse($a->attendance_date),
                        'status' => strtolower((string) $a->status),
                        'rate' => strtolower((string) $a->status) === 'present' ? 100 : (strtolower((string) $a->status) === 'late' ? 75 : 0),
                    ];
                });
            }

            // Real announcements & communications (empty until live school broadcasts/messages are sent)
            $announcements = collect();
            $communications = collect();
        } else {
            // Super-admin preview: show real school records only, zero fabricated sample items
            $students = $school->students()->operationalActive($school->id)->limit(3)->with(['enrollments.class'])->get();
            $studentIds = $students->pluck('id');
            $invoices = $studentIds->isEmpty()
                ? collect()
                : Invoice::where('school_id', $school->id)
                    ->whereIn('student_id', $studentIds)
                    ->where('status', '!=', 'cancelled')
                    ->orderBy('issued_at', 'desc')
                    ->limit(10)
                    ->get();
            $results = collect();
            $attendance = collect();
            $announcements = collect();
            $communications = collect();
        }

        return view('portal.parent.dashboard', [
            'school' => $school,
            'user' => $user,
            'guardian' => $guardian,
            'students' => $students,
            'invoices' => $invoices,
            'results' => $results,
            'attendance' => $attendance,
            'announcements' => $announcements,
            'communications' => $communications,
        ]);
    }

    public function profile()
    {
        $user = Auth::user();
        $school = $user?->school;

        if (! $school || ! $user->hasRole(['parent', 'super-admin'])) {
            abort(403);
        }

        $guardian = null;
        if ($user->hasRole('parent')) {
            $guardian = $school->guardians()->where('user_id', $user->id)->first();
            if (! $guardian) {
                abort(403);
            }
        } else {
            // For super admin, show sample data
            $guardian = null;
        }

        return view('portal.parent.profile', [
            'school' => $school,
            'user' => $user,
            'guardian' => $guardian,
        ]);
    }

    public function studentFees(Student $student)
    {
        $user = Auth::user();
        $school = $user?->school;

        if (! $school || ! $user->hasRole(['parent', 'super-admin'])) {
            abort(403);
        }

        $guardian = null;
        if ($user->hasRole('parent')) {
            $guardian = $school->guardians()->where('user_id', $user->id)->first();
            if (! $guardian || !$guardian->students()->where('student_id', $student->id)->exists()) {
                abort(403);
            }
        } else {
            // For super admin, allow access to any student
            $guardian = null;
        }

        $invoices = $student->invoices()->with('items')->orderBy('issued_at', 'desc')->paginate(10);

        return view('portal.parent.student-fees', [
            'school' => $school,
            'user' => $user,
            'guardian' => $guardian,
            'student' => $student,
            'invoices' => $invoices,
        ]);
    }

    public function studentResults(Student $student)
    {
        $user = Auth::user();
        $school = $user?->school;

        if (! $school || ! $user->hasRole(['parent', 'super-admin'])) {
            abort(403);
        }

        $guardian = null;
        if ($user->hasRole('parent')) {
            $guardian = $school->guardians()->where('user_id', $user->id)->first();
            if (! $guardian || !$guardian->students()->where('student_id', $student->id)->exists()) {
                abort(403);
            }
        } else {
            // For super admin, allow access to any student
            $guardian = null;
        }

        $results = $student->results()->with('subject', 'class')->orderBy('created_at', 'desc')->paginate(10);

        return view('portal.parent.student-results', [
            'school' => $school,
            'user' => $user,
            'guardian' => $guardian,
            'student' => $student,
            'results' => $results,
        ]);
    }

    public function studentStatement(Request $request, Student $student)
    {
        $user = Auth::user();
        $school = $user?->school;

        if (! $school || ! $user->hasRole(['parent', 'super-admin'])) {
            abort(403);
        }

        $guardian = null;
        if ($user->hasRole('parent')) {
            $guardian = $school->guardians()->where('user_id', $user->id)->first();
            if (! $guardian || !$guardian->students()->where('student_id', $student->id)->exists()) {
                abort(403);
            }
        } else {
            // For super admin, allow access to any student
            $guardian = null;
        }

        $validated = $request->validate([
            'academic_year' => ['required', 'string', 'max:20'],
            'term' => ['nullable', 'string', 'max:20'],
        ]);

        $academicYear = $validated['academic_year'];
        $term = $validated['term'] ?? null;

        // Get available academic years for this student
        $years = Invoice::where('school_id', $school->id)
            ->where('student_id', $student->id)
            ->distinct()
            ->pluck('academic_year')
            ->filter()
            ->sortDesc()
            ->values();

        $terms = ['Term 1', 'Term 2', 'Term 3'];

        // Get invoices and payments for the selected period
        $invoicesQuery = Invoice::with(['items', 'allocations.payment'])
            ->where('school_id', $school->id)
            ->where('student_id', $student->id)
            ->where('academic_year', $academicYear);

        if ($term) {
            $invoicesQuery->where('term', $term);
        }

        $invoices = $invoicesQuery->orderBy('issued_at')->get();

        $payments = Payment::with(['allocations.invoice'])
            ->where('school_id', $school->id)
            ->where('student_id', $student->id)
            ->whereHas('allocations.invoice', function ($q) use ($academicYear, $term) {
                $q->where('academic_year', $academicYear);
                if ($term) {
                    $q->where('term', $term);
                }
            })
            ->orderBy('paid_at')
            ->get();

        $events = collect();

        foreach ($invoices as $invoice) {
            $events->push([
                'type' => 'invoice',
                'date' => $invoice->issued_at,
                'reference' => $invoice->number,
                'description' => 'Invoice ' . $invoice->number,
                'debit' => $invoice->total_amount,
                'credit' => 0,
                'balance' => 0,
                'invoice' => $invoice,
            ]);
        }

        foreach ($payments as $payment) {
            foreach ($payment->allocations as $alloc) {
                $events->push([
                    'type' => 'payment',
                    'date' => $payment->paid_at,
                    'reference' => $payment->reference ?? $payment->method,
                    'description' => 'Payment (' . ucfirst(str_replace('_', ' ', $payment->method)) . ')',
                    'debit' => 0,
                    'credit' => $alloc->amount,
                    'balance' => 0,
                    'payment' => $payment,
                ]);
            }
        }

        $events = $events->sortBy('date');

        // Calculate opening balance
        $openingBalance = 0;
        if ($term) {
            // For specific term, get all transactions from previous terms in the same year
            $previousInvoices = Invoice::where('school_id', $school->id)
                ->where('student_id', $student->id)
                ->where('academic_year', $academicYear)
                ->where('term', '<', $term)
                ->sum('total_amount');

            $previousPayments = Payment::where('school_id', $school->id)
                ->where('student_id', $student->id)
                ->whereHas('allocations.invoice', function ($q) use ($academicYear, $term) {
                    $q->where('academic_year', $academicYear)
                      ->where('term', '<', $term);
                })
                ->with('allocations')
                ->get()
                ->sum(function($payment) {
                    return $payment->allocations->sum('amount');
                });

            $openingBalance = $previousInvoices - $previousPayments;
        } else {
            // For full year, get all transactions from previous years
            $previousInvoices = Invoice::where('school_id', $school->id)
                ->where('student_id', $student->id)
                ->where('academic_year', '<', $academicYear)
                ->sum('total_amount');

            $previousPayments = Payment::where('school_id', $school->id)
                ->where('student_id', $student->id)
                ->whereHas('allocations.invoice', function ($q) use ($academicYear) {
                    $q->where('academic_year', '<', $academicYear);
                })
                ->with('allocations')
                ->get()
                ->sum(function($payment) {
                    return $payment->allocations->sum('amount');
                });

            $openingBalance = $previousInvoices - $previousPayments;
        }

        // Calculate running balance
        $scholarshipStatement = app(\App\Services\Finance\ScholarshipService::class)->legacyStatement($student, $events, (float) $openingBalance, (string) $academicYear, $term);
        $events = $scholarshipStatement['events'];
        $openingBalance = $scholarshipStatement['opening_balance'];
        $runningBalance = $openingBalance;
        $events = $events->map(function ($event) use (&$runningBalance, $openingBalance) {
            $runningBalance += $event['debit'] - $event['credit'];
            $event['balance'] = $runningBalance;
            return $event;
        });

        $closingBalance = $runningBalance;

        return view('portal.parent.student-statement', [
            'school' => $school,
            'user' => $user,
            'guardian' => $guardian,
            'student' => $student,
            'academicYear' => $academicYear,
            'term' => $term,
            'years' => $years,
            'terms' => $terms,
            'events' => $events,
            'openingBalance' => $openingBalance,
            'closingBalance' => $closingBalance,
        ]);
    }
}
