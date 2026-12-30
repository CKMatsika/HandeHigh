<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Receipt;
use App\Models\School;
use App\Models\Student;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class QuickSearchController extends Controller
{
    public function search(Request $request): JsonResponse
    {
        $user = Auth::user();
        $school = $user?->school ?: ($user?->hasRole('super-admin') ? School::first() : null);

        $q = trim((string) $request->query('q', ''));
        if (! $school || mb_strlen($q) < 2) {
            return response()->json([
                'students' => [],
                'invoices' => [],
                'receipts' => [],
            ]);
        }

        $terms = preg_split('/\s+/', $q, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        // 1. Students (multi-word match on name / admission / registration / id)
        $studentQuery = Student::where('school_id', $school->id)
            ->select(['id', 'school_id', 'first_name', 'last_name', 'other_names', 'admission_number', 'grade', 'class_name', 'status']);

        foreach ($terms as $term) {
            $like = '%' . $term . '%';
            $studentQuery->where(function ($sub) use ($like, $term) {
                $sub->where('first_name', 'like', $like)
                    ->orWhere('last_name', 'like', $like)
                    ->orWhere('other_names', 'like', $like)
                    ->orWhere('admission_number', 'like', $like)
                    ->orWhere('registration_number', 'like', $like);

                if (ctype_digit($term)) {
                    $sub->orWhere('id', (int) $term);
                }
            });
        }

        $students = $studentQuery
            ->orderByRaw("CASE WHEN status = 'active' THEN 0 ELSE 1 END")
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->limit(6)
            ->get();

        $matchedStudentIds = $students->pluck('id')->all();

        // 2. Invoices (by invoice number or matched student)
        $likeFull = '%' . $q . '%';
        $invoices = Invoice::where('school_id', $school->id)
            ->select(['id', 'school_id', 'student_id', 'number', 'academic_year', 'term', 'total_amount', 'balance', 'status'])
            ->with(['student:id,first_name,last_name'])
            ->where(function ($sub) use ($likeFull, $matchedStudentIds, $q) {
                $sub->where('number', 'like', $likeFull);
                if (! empty($matchedStudentIds)) {
                    $sub->orWhereIn('student_id', $matchedStudentIds);
                }
                if (ctype_digit($q)) {
                    $sub->orWhere('id', (int) $q);
                }
            })
            ->orderByDesc('issued_at')
            ->orderByDesc('id')
            ->limit(6)
            ->get();

        // 3. Receipts (by receipt number, customer name, or reference)
        $receipts = Receipt::where('school_id', $school->id)
            ->select(['id', 'school_id', 'receipt_number', 'customer_name', 'reference', 'receipt_date', 'grand_total'])
            ->where(function ($sub) use ($likeFull) {
                $sub->where('receipt_number', 'like', $likeFull)
                    ->orWhere('customer_name', 'like', $likeFull)
                    ->orWhere('reference', 'like', $likeFull);
            })
            ->orderByDesc('receipt_date')
            ->orderByDesc('id')
            ->limit(5)
            ->get();

        return response()->json([
            'students' => $students->map(function (Student $s) {
                $gradeClass = trim(($s->getRawOriginal('grade') ?? '') . ' ' . ($s->getRawOriginal('class_name') ?? ''));

                return [
                    'id' => $s->id,
                    'name' => trim($s->first_name . ' ' . $s->last_name),
                    'meta' => trim(($s->admission_number ? '#' . $s->admission_number : 'ID ' . $s->id) . ($gradeClass ? ' · ' . $gradeClass : '')),
                    'status' => $s->status,
                    'url' => route('admin.students.show', $s),
                    'finance_url' => route('admin.students.show', ['student' => $s, 'tab' => 'finance']),
                    'statement_url' => route('admin.students.statement.create', $s),
                ];
            })->values(),
            'invoices' => $invoices->map(function (Invoice $inv) {
                $studentName = $inv->student ? trim($inv->student->first_name . ' ' . $inv->student->last_name) : 'Student #' . $inv->student_id;
                $canPay = (float) $inv->balance > 0 && $inv->status !== 'cancelled';

                return [
                    'id' => $inv->id,
                    'number' => $inv->number,
                    'student' => $studentName,
                    'period' => trim(($inv->academic_year ?? '') . ' ' . ($inv->term ?? '')),
                    'total' => number_format((float) $inv->total_amount, 2),
                    'balance' => number_format((float) $inv->balance, 2),
                    'status' => $inv->status,
                    'url' => route('admin.invoices.show', $inv),
                    'pay_url' => $canPay ? route('admin.payments.create', $inv) : null,
                ];
            })->values(),
            'receipts' => $receipts->map(function (Receipt $r) {
                return [
                    'id' => $r->id,
                    'number' => $r->receipt_number,
                    'customer' => $r->customer_name ?: ($r->reference ?: 'General Receipt'),
                    'date' => $r->receipt_date?->format('Y-m-d') ?? '',
                    'total' => number_format((float) $r->grand_total, 2),
                    'url' => route('admin.receipts.show', $r),
                ];
            })->values(),
        ]);
    }
}
