<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Enrollment;
use App\Models\FeeStructure;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\JournalBatch;
use App\Models\LedgerEntry;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Rules\TenantExists;
use App\Services\AccountingService;
use App\Services\Finance\HandeFeeVotesService;
use App\Services\Finance\InvoiceFeeSelectionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class InvoiceController extends Controller
{
    public function __construct(
        private AccountingService $accountingService,
        private InvoiceFeeSelectionService $feeSelectionService,
    ) {}

    private function resolveSchool(?User $user, ?Invoice $invoice = null): ?School
    {
        if ($user?->school) {
            return $user->school;
        }

        if ($invoice && $invoice->school_id) {
            return $invoice->school ?: School::find($invoice->school_id);
        }

        if ($user?->hasRole('super-admin')) {
            return School::first();
        }

        return null;
    }

    public function create(Request $request)
    {
        $user = Auth::user();
        $school = $this->resolveSchool($user);

        if (! $school) {
            abort(400, 'No school context available for this user.');
        }

        $students = Student::where('school_id', $school->id)
            ->where('status', 'active')
            ->select(['id', 'school_id', 'first_name', 'last_name', 'admission_number', 'grade', 'class_name', 'is_boarding', 'status'])
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get();

        $selectedStudentId = null;
        $requestedStudentId = $request->integer('student_id');
        if ($requestedStudentId > 0) {
            $requestedStudent = $students->firstWhere('id', $requestedStudentId);
            if (! $requestedStudent) {
                $requestedStudent = Student::where('school_id', $school->id)
                    ->where('status', '!=', 'archived')
                    ->find($requestedStudentId);
                if ($requestedStudent) {
                    $students = $students->prepend($requestedStudent)->values();
                }
            }
            if ($requestedStudent) {
                $selectedStudentId = $requestedStudent->id;
            }
        }

        $feeStructures = FeeStructure::where('school_id', $school->id)
            ->orderBy('grade')
            ->orderBy('residency_type')
            ->orderBy('allocation_priority')
            ->orderBy('category')
            ->orderBy('label')
            ->get();

        $academicYears = $school->enrollments()
            ->distinct()
            ->pluck('academic_year')
            ->sort()
            ->values();

        if ($academicYears->isEmpty()) {
            $academicYears = collect([date('Y'), (string)(date('Y') + 1)]);
        }

        $terms = ['Term 1', 'Term 2', 'Term 3'];

        return view('admin.invoices.create', [
            'school' => $school,
            'students' => $students,
            'selectedStudentId' => $selectedStudentId,
            'feeStructures' => $feeStructures,
            'standardVotes' => HandeFeeVotesService::getStandardVotes(),
            'academicYears' => $academicYears,
            'terms' => $terms,
        ]);
    }

    public function store(Request $request)
    {
        $user = Auth::user();
        $school = $this->resolveSchool($user);

        if (! $school) {
            abort(400, 'No school context available for this user.');
        }

        $validated = $request->validate([
            'student_id' => ['required', 'integer', TenantExists::make('students')],
            'academic_year' => ['required', 'string'],
            'term' => ['required', 'string'],
            'issued_at' => ['required', 'date'],
            'due_date' => ['nullable', 'date', 'after_or_equal:issued_at'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.fee_structure_id' => ['nullable', 'integer', TenantExists::make('fee_structures')],
            'items.*.vote_code' => ['nullable', 'string', 'max:50', Rule::in(array_merge(array_keys(HandeFeeVotesService::getStandardVotes()), ['NONE']))],
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.category' => ['nullable', 'string', 'max:50'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.unit_amount' => ['required', 'numeric', 'min:0'],
        ]);

        $student = Student::where('school_id', $school->id)
            ->where('id', $validated['student_id'])
            ->firstOrFail();

        // Check if active invoice already exists
        $existingInvoice = Invoice::where('school_id', $school->id)
            ->where('student_id', $validated['student_id'])
            ->where('academic_year', $validated['academic_year'])
            ->where('term', $validated['term'])
            ->where('status', '!=', 'cancelled')
            ->first();

        if ($existingInvoice) {
            return back()
                ->withErrors(['general' => 'Invoice already exists for this student, academic year, and term.'])
                ->withInput();
        }

        // Get enrollment
        $enrollment = Enrollment::where('school_id', $school->id)
            ->where('student_id', $validated['student_id'])
            ->where('academic_year', $validated['academic_year'])
            ->where('term', $validated['term'])
            ->first();

        DB::transaction(function () use ($validated, $student, $enrollment, $school, $user) {
            $invoiceNumber = Invoice::generateNextNumber($school->id);

            $invoice = Invoice::create([
                'school_id' => $school->id,
                'student_id' => $student->id,
                'guardian_id' => $student->guardian_id,
                'enrollment_id' => $enrollment?->id,
                'number' => $invoiceNumber,
                'type' => 'fees',
                'academic_year' => $validated['academic_year'],
                'term' => $validated['term'],
                'total_amount' => 0,
                'balance' => 0,
                'issued_at' => $validated['issued_at'],
                'due_date' => $validated['due_date'] ?? null,
                'status' => 'unpaid',
            ]);

            $totalAmount = 0;
            foreach ($validated['items'] as $item) {
                $lineTotal = (float) $item['quantity'] * (float) $item['unit_amount'];
                $totalAmount += $lineTotal;

                $feeStructure = !empty($item['fee_structure_id'])
                    ? FeeStructure::where('school_id', $school->id)->findOrFail($item['fee_structure_id'])
                    : null;
                $voteCode = $item['vote_code'] ?? null;
                if ($voteCode === 'NONE') {
                    $voteCode = null;
                } elseif (! $voteCode) {
                    $voteCode = $feeStructure?->vote_code;
                }

                InvoiceItem::create([
                    'invoice_id' => $invoice->id,
                    'fee_structure_id' => !empty($item['fee_structure_id']) ? (int)$item['fee_structure_id'] : null,
                    'vote_code' => $voteCode,
                    'description' => $item['description'],
                    'category' => $item['category'] ?? 'fees',
                    'quantity' => (int) $item['quantity'],
                    'unit_amount' => (float) $item['unit_amount'],
                    'line_total' => $lineTotal,
                    'project_id' => $feeStructure?->project_id,
                    'cost_center_id' => $feeStructure?->cost_center_id,
                ]);
            }

            $invoice->update([
                'total_amount' => $totalAmount,
                'balance' => $totalAmount,
            ]);

            $this->accountingService->postInvoice($invoice);
            app(\App\Services\Finance\ScholarshipService::class)->applyEligible($invoice);

            AuditLog::create([
                'school_id' => $school->id,
                'user_id' => $user->id,
                'action' => 'create',
                'module' => 'accounting',
                'model_type' => Invoice::class,
                'model_id' => $invoice->id,
                'description' => "Created invoice {$invoice->number} for {$student->first_name} {$student->last_name} ({$validated['academic_year']} - {$validated['term']}) total: $" . number_format($totalAmount, 2),
                'new_values' => [
                    'invoice_number' => $invoice->number,
                    'student_id' => $student->id,
                    'student_name' => "{$student->first_name} {$student->last_name}",
                    'academic_year' => $validated['academic_year'],
                    'term' => $validated['term'],
                    'total_amount' => $totalAmount,
                    'items_count' => count($validated['items']),
                ],
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
            ]);
        });

        return redirect()
            ->route('admin.invoices.index')
            ->with('status', 'Invoice created successfully.');
    }

    public function destroy(Request $request, Invoice $invoice)
    {
        $user = Auth::user();
        $school = $this->resolveSchool($user, $invoice);

        if (! $school || $invoice->school_id !== $school->id) {
            abort(403);
        }

        $this->protectScholarshipInvoice($invoice);
        $totalPaid = (float) $invoice->allocations->sum('amount');

        if ($totalPaid > 0) {
            return back()
                ->withErrors(['general' => 'Cannot delete an invoice with recorded payments. Please void or reverse payment allocations before deleting.']);
        }

        $reason = trim((string) ($request->input('deletion_reason') ?: $request->input('reason') ?: ''));
        if (empty($reason)) {
            $reason = 'No specific reason provided';
        }

        $invoice->loadMissing(['student', 'items']);
        $student = $invoice->student;
        $studentName = $student ? "{$student->first_name} {$student->last_name}" : 'Student #' . $invoice->student_id;
        $invoiceNumber = $invoice->number;
        $totalAmount = (float) $invoice->total_amount;

        DB::transaction(function () use ($invoice, $school, $user, $student, $studentName, $reason, $totalAmount) {
            // 1. Record comprehensive Audit Log before deletion
            AuditLog::create([
                'school_id' => $school->id,
                'user_id' => $user->id,
                'action' => 'delete',
                'module' => 'accounting',
                'model_type' => Invoice::class,
                'model_id' => $invoice->id,
                'description' => "Deleted invoice {$invoice->number} for {$studentName} ({$invoice->academic_year} - {$invoice->term}) total: $" . number_format($totalAmount, 2) . ". Reason: {$reason}",
                'old_values' => [
                    'invoice_number' => $invoice->number,
                    'student_id' => $invoice->student_id,
                    'student_name' => $studentName,
                    'student_admission_number' => $student?->admission_number,
                    'grade' => $student?->grade,
                    'class_name' => $student?->class_name,
                    'academic_year' => $invoice->academic_year,
                    'term' => $invoice->term,
                    'total_amount' => $totalAmount,
                    'balance' => (float) $invoice->balance,
                    'issued_at' => $invoice->issued_at?->format('Y-m-d'),
                    'due_date' => $invoice->due_date?->format('Y-m-d'),
                    'previous_status' => $invoice->status,
                    'deletion_reason' => $reason,
                    'deleted_by_user_id' => $user->id,
                    'deleted_by_name' => $user->name,
                    'deleted_by_email' => $user->email,
                    'deleted_at' => now()->toDateTimeString(),
                    'items' => $invoice->items->map(fn($item) => [
                        'description' => $item->description,
                        'category' => $item->category,
                        'quantity' => (int) $item->quantity,
                        'unit_amount' => (float) $item->unit_amount,
                        'line_total' => (float) $item->line_total,
                    ])->values()->toArray(),
                ],
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
            ]);

            // 2. Delete invoice items
            $invoice->items()->delete();

            // 3. Delete ledger entries
            $invoice->ledgerEntries()->delete();

            // 4. Reverse account balances and delete journal batches + entries
            JournalBatch::where('school_id', $school->id)
                ->whereIn('source_type', ['invoice', 'invoice_adjustment', 'invoice_cancellation'])
                ->where('source_id', $invoice->id)
                ->each(function ($batch) {
                    $this->accountingService->removePostedJournalBatch($batch);
                });

            // 5. Delete the invoice
            $invoice->delete();
        });

        \Illuminate\Support\Facades\Cache::forget("invoices_filter_options_{$school->id}");

        return redirect()
            ->route('admin.invoices.index')
            ->with('status', "Invoice {$invoiceNumber} was permanently removed from active listings, and the audit log trail has been recorded.");
    }

    public function bulkDestroy(Request $request)
    {
        $user = Auth::user();
        $school = $this->resolveSchool($user);

        if (! $school) {
            abort(403, 'No school context available.');
        }

        if (! $user?->hasAnyRole(['super-admin', 'school-admin', 'accountant', 'bursar']) && ! $user?->can('invoices.delete')) {
            abort(403, 'You do not have permission to delete invoices.');
        }

        $validated = $request->validate([
            'deletion_reason' => ['required', 'string', 'min:3', 'max:500'],
            'select_all_matching' => ['nullable', 'boolean'],
            'invoice_ids' => ['nullable', 'array', 'max:100'],
            'invoice_ids.*' => ['integer'],
            'batch_limit' => ['nullable', 'integer', 'min:1', 'max:100'],
            'search' => ['nullable', 'string'],
            'status' => ['nullable', 'string'],
            'academic_year' => ['nullable', 'string'],
            'term' => ['nullable', 'string'],
            'min_amount' => ['nullable', 'numeric'],
            'max_amount' => ['nullable', 'numeric'],
        ]);

        $reason = trim((string) $validated['deletion_reason']);
        $selectAllMatching = $request->boolean('select_all_matching');
        $batchLimit = (int) ($validated['batch_limit'] ?? 50);

        $hasSponsorClaimsTable = \Illuminate\Support\Facades\Schema::hasTable('sponsor_claims');
        $hasScholarshipAppsTable = \Illuminate\Support\Facades\Schema::hasTable('scholarship_applications');

        $applyDeletableGuards = function ($q) use ($hasSponsorClaimsTable, $hasScholarshipAppsTable) {
            $q->whereDoesntHave('allocations', fn ($aq) => $aq->where('amount', '>', 0));
            if ($hasScholarshipAppsTable) {
                $q->whereDoesntHave('scholarshipApplications');
            }
            if ($hasSponsorClaimsTable) {
                $q->whereDoesntHave('sponsorClaims');
            }
        };

        if ($selectAllMatching) {
            $baseQuery = $this->buildFilteredInvoiceQuery($request, $school);
            $applyDeletableGuards($baseQuery);

            $totalDeletableBefore = (clone $baseQuery)->count();
            $invoicesToDelete = (clone $baseQuery)
                ->orderBy('id')
                ->limit($batchLimit)
                ->get(['id', 'school_id', 'student_id', 'number', 'academic_year', 'term', 'total_amount', 'balance', 'status']);
        } else {
            $requestedIds = array_values(array_unique(array_map('intval', (array) ($validated['invoice_ids'] ?? []))));
            if (empty($requestedIds)) {
                return response()->json(['message' => 'No invoices selected for deletion.'], 422);
            }

            $baseQuery = Invoice::where('school_id', $school->id)->whereIn('id', $requestedIds);
            $applyDeletableGuards($baseQuery);

            $totalDeletableBefore = (clone $baseQuery)->count();
            $invoicesToDelete = (clone $baseQuery)
                ->orderBy('id')
                ->limit($batchLimit)
                ->get(['id', 'school_id', 'student_id', 'number', 'academic_year', 'term', 'total_amount', 'balance', 'status']);
        }

        if ($invoicesToDelete->isEmpty()) {
            return response()->json([
                'deleted' => 0,
                'skipped' => 0,
                'remaining' => 0,
                'deleted_amount' => 0.0,
                'message' => 'No eligible unpaid invoices found to delete.',
            ]);
        }

        $deletedNumbers = [];
        $deletedCount = 0;
        $deletedAmount = 0.0;
        $invoiceIds = $invoicesToDelete->pluck('id')->all();

        DB::transaction(function () use (
            $school,
            $user,
            $invoicesToDelete,
            $invoiceIds,
            $reason,
            $selectAllMatching,
            $request,
            &$deletedNumbers,
            &$deletedCount,
            &$deletedAmount
        ) {
            // 1. Reverse AccountBalance & delete all linked JournalBatches + JournalEntries
            $batches = JournalBatch::where('school_id', $school->id)
                ->whereIn('source_type', ['invoice', 'invoice_adjustment', 'invoice_cancellation'])
                ->whereIn('source_id', $invoiceIds)
                ->get();

            foreach ($batches as $batch) {
                $this->accountingService->removePostedJournalBatch($batch);
            }

            // 2. Delete InvoiceItems & LedgerEntries in bulk ($invoiceIds are already strictly scoped to $school->id)
            InvoiceItem::whereIn('invoice_id', $invoiceIds)->delete();
            LedgerEntry::whereIn('invoice_id', $invoiceIds)->delete();

            // 3. Collect audit metadata and delete invoices
            foreach ($invoicesToDelete as $inv) {
                $deletedNumbers[] = $inv->number;
                $deletedAmount += (float) $inv->total_amount;
                $deletedCount++;
            }

            Invoice::where('school_id', $school->id)->whereIn('id', $invoiceIds)->delete();

            // 4. Record comprehensive AuditLog entry for this bulk deletion batch
            AuditLog::create([
                'school_id' => $school->id,
                'user_id' => $user->id,
                'action' => 'bulk_delete',
                'module' => 'accounting',
                'model_type' => Invoice::class,
                'model_id' => $invoiceIds[0] ?? null,
                'description' => "Bulk deleted {$deletedCount} unpaid invoice(s) totaling $" . number_format($deletedAmount, 2) . ". Reason: {$reason}",
                'old_values' => [
                    'count' => $deletedCount,
                    'total_amount' => round($deletedAmount, 2),
                    'select_all_matching' => $selectAllMatching,
                    'filters' => $request->only(['search', 'status', 'academic_year', 'term', 'min_amount', 'max_amount']),
                    'invoice_numbers' => $deletedNumbers,
                    'deletion_reason' => $reason,
                    'deleted_by_user_id' => $user->id,
                    'deleted_by_name' => $user->name,
                    'deleted_at' => now()->toDateTimeString(),
                ],
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);
        });

        \Illuminate\Support\Facades\Cache::forget("invoices_filter_options_{$school->id}");

        $remaining = max(0, $totalDeletableBefore - $deletedCount);

        return response()->json([
            'deleted' => $deletedCount,
            'remaining' => $remaining,
            'deleted_amount' => round($deletedAmount, 2),
            'deleted_ids' => $invoiceIds,
        ]);
    }

    private function buildFilteredInvoiceQuery(Request $request, School $school)
    {
        $statusOptions = ['unpaid', 'partial', 'paid', 'cancelled'];
        $search = trim((string) $request->input('search', ''));
        $status = $request->input('status');
        $academicYear = trim((string) $request->input('academic_year', ''));
        $term = trim((string) $request->input('term', ''));
        $minAmount = $request->filled('min_amount') && is_numeric($request->input('min_amount'))
            ? (float) $request->input('min_amount')
            : null;
        $maxAmount = $request->filled('max_amount') && is_numeric($request->input('max_amount'))
            ? (float) $request->input('max_amount')
            : null;

        $query = Invoice::where('invoices.school_id', $school->id);

        if ($search !== '') {
            $searchTerms = preg_split('/\s+/', $search, -1, PREG_SPLIT_NO_EMPTY) ?: [];

            foreach ($searchTerms as $searchTerm) {
                $like = '%' . $searchTerm . '%';

                $matchingStudentIds = Student::where('school_id', $school->id)
                    ->where(function ($nameQuery) use ($like, $searchTerm) {
                        $nameQuery->where('first_name', 'like', $like)
                            ->orWhere('other_names', 'like', $like)
                            ->orWhere('last_name', 'like', $like)
                            ->orWhere('admission_number', 'like', $like)
                            ->orWhere('registration_number', 'like', $like);

                        if (ctype_digit($searchTerm)) {
                            $nameQuery->orWhere('id', (int) $searchTerm);
                        }
                    })
                    ->pluck('id')
                    ->all();

                $matchingGuardianIds = DB::table('guardians')
                    ->where('school_id', $school->id)
                    ->where(function ($nameQuery) use ($like) {
                        $nameQuery->where('first_name', 'like', $like)
                            ->orWhere('last_name', 'like', $like)
                            ->orWhere('email', 'like', $like)
                            ->orWhere('phone', 'like', $like);
                    })
                    ->pluck('id')
                    ->all();

                $query->where(function ($match) use ($searchTerm, $like, $matchingStudentIds, $matchingGuardianIds) {
                    $match->where('invoices.number', 'like', $like);

                    if (! empty($matchingStudentIds)) {
                        $match->orWhereIn('invoices.student_id', $matchingStudentIds);
                    }

                    if (! empty($matchingGuardianIds)) {
                        $match->orWhereIn('invoices.guardian_id', $matchingGuardianIds);
                    }

                    if (ctype_digit($searchTerm)) {
                        $match->orWhere('invoices.id', (int) $searchTerm)
                            ->orWhere('invoices.student_id', (int) $searchTerm);
                    }
                });
            }
        }

        if (in_array($status, $statusOptions, true)) {
            $query->where('invoices.status', $status);
        }

        if ($academicYear !== '') {
            $query->where('invoices.academic_year', $academicYear);
        }

        if ($term !== '') {
            $query->where('invoices.term', $term);
        }

        if ($minAmount !== null) {
            $query->where('invoices.total_amount', '>=', $minAmount);
        }

        if ($maxAmount !== null) {
            $query->where('invoices.total_amount', '<=', $maxAmount);
        }

        return $query;
    }

    public function cancel(Request $request, Invoice $invoice)
    {
        $user = Auth::user();
        $school = $this->resolveSchool($user, $invoice);

        if (! $school || $invoice->school_id !== $school->id) {
            abort(403);
        }

        $this->protectScholarshipInvoice($invoice);
        if ($invoice->status === 'cancelled') {
            return back()
                ->with('status', 'Invoice is already cancelled.');
        }

        $student = $invoice->student;
        $studentName = $student ? "{$student->first_name} {$student->last_name}" : 'Student #' . $invoice->student_id;

        DB::transaction(function () use ($invoice, $school, $user, $studentName) {
            $invoice->update(['status' => 'cancelled']);

            // Create cancellation ledger entries
            if ($invoice->balance > 0) {
                LedgerEntry::create([
                    'school_id' => $invoice->school_id,
                    'student_id' => $invoice->student_id,
                    'invoice_id' => $invoice->id,
                    'entry_date' => now()->toDateString(),
                    'account_code' => 'FEES_RECEIVABLE',
                    'type' => 'credit',
                    'amount' => $invoice->balance,
                    'description' => 'Invoice cancellation for ' . $invoice->number,
                ]);

                LedgerEntry::create([
                    'school_id' => $invoice->school_id,
                    'student_id' => $invoice->student_id,
                    'invoice_id' => $invoice->id,
                    'entry_date' => now()->toDateString(),
                    'account_code' => 'FEES_REVENUE',
                    'type' => 'debit',
                    'amount' => $invoice->balance,
                    'description' => 'Invoice cancellation for ' . $invoice->number,
                ]);
            }

            AuditLog::create([
                'school_id' => $school->id,
                'user_id' => $user->id,
                'action' => 'update',
                'module' => 'accounting',
                'model_type' => Invoice::class,
                'model_id' => $invoice->id,
                'description' => "Cancelled invoice {$invoice->number} for {$studentName} ({$invoice->academic_year} - {$invoice->term}) balance: $" . number_format($invoice->balance, 2),
                'new_values' => ['status' => 'cancelled'],
                'old_values' => ['status' => 'unpaid'],
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
            ]);
        });

        return redirect()
            ->route('admin.invoices.show', $invoice)
            ->with('status', 'Invoice cancelled successfully.');
    }

    public function index(Request $request)
    {
        $user = Auth::user();
        $school = $this->resolveSchool($user);

        if (! $school) {
            abort(400, 'No school context available for this user.');
        }

        $statusOptions = ['unpaid', 'partial', 'paid', 'cancelled'];
        $sortOptions = [
            'newest' => 'Newest first',
            'amount_desc' => 'Highest amount first',
            'amount_asc' => 'Lowest amount first',
            'balance_desc' => 'Highest balance first',
        ];
        $search = trim((string) $request->input('search', ''));
        $status = $request->input('status');
        $academicYear = trim((string) $request->input('academic_year', ''));
        $term = trim((string) $request->input('term', ''));
        $minAmount = $request->filled('min_amount') && is_numeric($request->input('min_amount'))
            ? (float) $request->input('min_amount')
            : null;
        $maxAmount = $request->filled('max_amount') && is_numeric($request->input('max_amount'))
            ? (float) $request->input('max_amount')
            : null;
        $sort = array_key_exists((string) $request->input('sort', 'newest'), $sortOptions)
            ? (string) $request->input('sort', 'newest')
            : 'newest';
        $perPageOptions = [20, 50, 100];
        $perPage = in_array((int) $request->input('per_page', 20), $perPageOptions, true)
            ? (int) $request->input('per_page', 20)
            : 20;

        $filteredBase = $this->buildFilteredInvoiceQuery($request, $school);

        $isUnfiltered = $search === ''
            && ! in_array($status, $statusOptions, true)
            && $academicYear === ''
            && $term === ''
            && $minAmount === null
            && $maxAmount === null;

        $countDeletable = function () use ($filteredBase) {
            return (clone $filteredBase)
                ->leftJoin('payment_allocations as pa_del', function ($join) {
                    $join->on('pa_del.invoice_id', '=', 'invoices.id')
                        ->where('pa_del.amount', '>', 0);
                })
                ->whereNull('pa_del.id')
                ->count('invoices.id');
        };

        $deletableMatchingCount = $isUnfiltered
            ? \Illuminate\Support\Facades\Cache::remember("invoices_deletable_count_{$school->id}", 30, $countDeletable)
            : $countDeletable();

        // Select only list columns (explicitly excluding heavy school_snapshot JSON/base64 logo)
        // and paginate BEFORE aggregating payment_allocations so MySQL only touches the current page rows.
        $query = $filteredBase
            ->select([
                'invoices.id',
                'invoices.school_id',
                'invoices.student_id',
                'invoices.guardian_id',
                'invoices.enrollment_id',
                'invoices.number',
                'invoices.academic_year',
                'invoices.term',
                'invoices.total_amount',
                'invoices.balance',
                'invoices.issued_at',
                'invoices.due_date',
                'invoices.status',
                'invoices.created_at',
            ])
            ->with([
                'student:id,school_id,first_name,last_name,grade,class_name,admission_number',
                'guardian:id,school_id,first_name,last_name,email',
                'enrollment:id,school_id,student_id,grade,class_name',
            ]);

        match ($sort) {
            'amount_desc' => $query->orderByDesc('invoices.total_amount')->orderByDesc('invoices.id'),
            'amount_asc' => $query->orderBy('invoices.total_amount')->orderByDesc('invoices.id'),
            'balance_desc' => $query->orderByDesc('invoices.balance')->orderByDesc('invoices.id'),
            default => $query->orderByDesc('invoices.issued_at')->orderByDesc('invoices.created_at'),
        };

        $invoices = $query
            ->paginate($perPage)
            ->appends($request->only(['search', 'status', 'academic_year', 'term', 'min_amount', 'max_amount', 'sort', 'per_page']));

        $pageInvoiceIds = $invoices->getCollection()->pluck('id')->all();
        $allocatedSums = empty($pageInvoiceIds)
            ? collect()
            : DB::table('payment_allocations')
                ->whereIn('invoice_id', $pageInvoiceIds)
                ->groupBy('invoice_id')
                ->selectRaw('invoice_id, SUM(amount) as total_paid')
                ->pluck('total_paid', 'invoice_id');

        $invoices->getCollection()->each(function (Invoice $inv) use ($allocatedSums) {
            $inv->setAttribute('allocated_paid_sum', (float) ($allocatedSums[$inv->id] ?? 0));
        });

        $filterOptions = \Illuminate\Support\Facades\Cache::remember(
            "invoices_filter_options_{$school->id}",
            300,
            function () use ($school) {
                $pairs = Invoice::where('school_id', $school->id)
                    ->select('academic_year', 'term')
                    ->distinct()
                    ->get();

                return [
                    'years' => $pairs->pluck('academic_year')->filter(fn ($v) => $v !== null && $v !== '')->unique()->sortDesc()->values(),
                    'terms' => $pairs->pluck('term')->filter(fn ($v) => $v !== null && $v !== '')->unique()->sort()->values(),
                ];
            }
        );

        $academicYearOptions = $filterOptions['years'];
        $termOptions = $filterOptions['terms'];

        return view('admin.invoices.index', [
            'school' => $school,
            'invoices' => $invoices,
            'search' => $search,
            'status' => $status,
            'statusOptions' => $statusOptions,
            'academicYear' => $academicYear,
            'academicYearOptions' => $academicYearOptions,
            'term' => $term,
            'termOptions' => $termOptions,
            'minAmount' => $minAmount,
            'maxAmount' => $maxAmount,
            'sort' => $sort,
            'sortOptions' => $sortOptions,
            'perPage' => $perPage,
            'perPageOptions' => $perPageOptions,
            'deletableMatchingCount' => $deletableMatchingCount,
        ]);
    }

    private function getGradeVariations(?string $grade): array
    {
        if (empty($grade)) {
            return [];
        }

        $cleaned = trim($grade);
        $variations = [$cleaned];

        if (preg_match('/^form\s*(\d+)/i', $cleaned, $matches)) {
            $num = $matches[1];
            $variations[] = $num;
            $variations[] = "Form {$num}";
            $variations[] = "Form{$num}";
            $variations[] = "Grade {$num}";
        } elseif (is_numeric($cleaned)) {
            $variations[] = "Form {$cleaned}";
            $variations[] = "Form{$cleaned}";
            $variations[] = "Grade {$cleaned}";
        }

        return array_values(array_unique($variations));
    }

    private function getTermVariations(?string $term): array
    {
        if (empty($term)) {
            return [];
        }

        $cleaned = trim($term);
        $variations = [$cleaned];

        if (preg_match('/(?:term\s*|first\s*term|1)/i', $cleaned) && (str_contains(strtolower($cleaned), '1') || str_contains(strtolower($cleaned), 'first'))) {
            $variations[] = 'Term 1';
            $variations[] = 'First Term';
            $variations[] = '1';
        } elseif (preg_match('/(?:term\s*|second\s*term|2)/i', $cleaned) && (str_contains(strtolower($cleaned), '2') || str_contains(strtolower($cleaned), 'second'))) {
            $variations[] = 'Term 2';
            $variations[] = 'Second Term';
            $variations[] = '2';
        } elseif (preg_match('/(?:term\s*|third\s*term|3)/i', $cleaned) && (str_contains(strtolower($cleaned), '3') || str_contains(strtolower($cleaned), 'third'))) {
            $variations[] = 'Term 3';
            $variations[] = 'Third Term';
            $variations[] = '3';
        }

        return array_values(array_unique($variations));
    }

    /**
     * Resolve the current, active Student Management cohort using the same
     * placement precedence as the class-category register. Invoice creation
     * still intersects this cohort with an active enrollment for the selected
     * academic year and term.
     */
    private function currentActiveStudentIdsForBulkInvoice(
        School $school,
        string $academicYear,
        ?string $grade,
        ?string $className,
        string $residency,
        string $studentCategory,
        \App\Services\StudentClassMappingService $classMapping,
    ): array {
        $filterGrade = filled($grade)
            ? ($classMapping->canonicalGrade($school->id, $grade, $grade, $academicYear) ?? $grade)
            : null;

        return Student::query()
            ->where('school_id', $school->id)
            ->where('status', 'active')
            ->with([
                'currentEnrollment' => fn ($query) => $query->select(
                    'enrollments.id',
                    'enrollments.student_id',
                    'enrollments.class_id',
                    'enrollments.grade',
                    'enrollments.class_name',
                    'enrollments.is_boarding',
                ),
                'currentEnrollment.class:id,school_id,grade,name',
            ])
            ->get(['id', 'school_id', 'grade', 'class_name', 'is_boarding', 'funding_status'])
            ->filter(function (Student $student) use ($school, $academicYear, $filterGrade, $className, $residency, $studentCategory, $classMapping) {
                $currentEnrollment = $student->currentEnrollment;
                $currentGrade = $currentEnrollment?->grade
                    ?: $currentEnrollment?->class?->grade
                    ?: $student->getRawOriginal('grade');
                $currentClass = $currentEnrollment?->class_name
                    ?: $currentEnrollment?->class?->name
                    ?: $student->getRawOriginal('class_name');
                $isBoarding = (bool) ($currentEnrollment?->is_boarding ?? $student->getRawOriginal('is_boarding'));
                $fundingStatus = $student->getRawOriginal('funding_status');

                if ($filterGrade) {
                    $resolvedGrade = $classMapping->canonicalGrade(
                        $school->id,
                        (string) $currentGrade,
                        (string) $currentClass,
                        $academicYear,
                    ) ?? $currentGrade;

                    if (! $resolvedGrade || ! $classMapping->gradesMatch((string) $resolvedGrade, $filterGrade)) {
                        return false;
                    }
                }

                if (filled($className) && mb_strtolower(trim((string) $currentClass)) !== mb_strtolower(trim($className))) {
                    return false;
                }

                if ($residency === 'boarding' && ! $isBoarding) {
                    return false;
                }

                if ($residency === 'day' && $isBoarding) {
                    return false;
                }

                if ($studentCategory === 'regular' && $fundingStatus === 'scholarship') {
                    return false;
                }

                if ($studentCategory === 'scholarship' && $fundingStatus !== 'scholarship') {
                    return false;
                }

                return true;
            })
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    public function bulkCreate(Request $request)
    {
        $user = Auth::user();
        $school = $this->resolveSchool($user);

        if (! $school) {
            abort(400, 'No school context available for this user.');
        }

        $academicYear = $request->input('academic_year', now()->format('Y'));
        $term = $request->input('term', 'Term 1');
        $grade = $request->input('grade');
        $className = $request->input('class_name');
        $residency = $request->input('residency', 'all'); // 'all', 'boarding', 'day'
        $studentCategory = $request->input('student_category', 'all'); // 'all', 'regular', 'scholarship'
        if (! in_array($studentCategory, ['all', 'regular', 'scholarship'], true)) {
            $studentCategory = 'all';
        }
        $includeOptional = $request->boolean('include_optional', false);
        $issuedAt = $request->input('issued_at', now()->format('Y-m-d'));
        $dueDate = $request->input('due_date', now()->addDays(30)->format('Y-m-d'));

        // 1. Available dropdown options
        $academicYears = $school->enrollments()->distinct()->pluck('academic_year')
            ->merge(FeeStructure::where('school_id', $school->id)->distinct()->pluck('academic_year'))
            ->merge([now()->format('Y'), (string) (now()->year + 1)])
            ->filter()->unique()->sort()->values();

        $terms = ['Term 1', 'Term 2', 'Term 3'];

        $classMapping = app(\App\Services\StudentClassMappingService::class);
        $currentCohortStudentIds = $this->currentActiveStudentIdsForBulkInvoice(
            $school,
            $academicYear,
            $grade,
            $className,
            $residency,
            $studentCategory,
            $classMapping,
        );
        $grades = SchoolClass::where('school_id', $school->id)->whereNotNull('grade')->distinct()->pluck('grade')
            ->merge(Student::where('school_id', $school->id)->whereNotNull('grade')->distinct()->pluck('grade'))
            ->merge(FeeStructure::where('school_id', $school->id)->whereNotNull('grade')->distinct()->pluck('grade'))
            ->filter()
            ->map(fn ($option) => $classMapping->canonicalGrade($school->id, $option, $option, $academicYear) ?? trim($option))
            ->unique()->sort()->values();

        if ($grades->isEmpty()) {
            $grades = collect(['Form 1', 'Form 2', 'Form 3', 'Form 4', 'Form 5', 'Form 6']);
        }

        $classesQuery = SchoolClass::where('school_id', $school->id);
        if ($grade) {
            $canonicalFilterGrade = $classMapping->canonicalGrade($school->id, $grade, $grade, $academicYear) ?? $grade;
            $gradeVars = $classMapping->gradeAliases($canonicalFilterGrade);
            $classesQuery->whereIn('grade', $gradeVars);
        }
        $classes = $classesQuery->distinct()->pluck('name')->filter()->unique()->values();
        if ($classes->isEmpty()) {
            $classes = SchoolClass::where('school_id', $school->id)->distinct()->pluck('name')->filter()->unique()->values();
        }

        // 2. Fetch fee structures for this academic year, term, and grade
        $feeStructureQuery = FeeStructure::where('school_id', $school->id)
            ->where('academic_year', $academicYear)
            ->where('term', $term);
        $feeStructures = $feeStructureQuery->orderBy('category')->orderBy('code')->get();

        // Selected fee structures (manual selection by ticking)
        if ($request->has('fee_structure_ids')) {
            $selectedFeeStructureIds = array_map('intval', (array) $request->input('fee_structure_ids', []));
        } else {
            // On first visit/filter, default to fee structures matching the
            // selected grade. Structures from other grades remain available
            // for deliberate selection and apply to the filtered cohort.
            $canonicalFilterGrade = $grade ? ($classMapping->canonicalGrade($school->id, $grade, $grade, $academicYear) ?? $grade) : null;
            $gradeVars = $canonicalFilterGrade ? $classMapping->gradeAliasesForSchool($school->id, $canonicalFilterGrade) : [];
            $selectedFeeStructureIds = $feeStructures
                ->filter(fn (FeeStructure $fee) => blank($grade)
                    || blank($fee->grade)
                    || in_array(mb_strtolower(trim($fee->grade)), $gradeVars, true))
                ->pluck('id')
                ->all();
        }

        // 3. Query matching active enrollments & students
        $enrollmentQuery = Enrollment::query()
        ->select([
            'id', 'school_id', 'student_id', 'class_id', 'academic_year', 'term',
            'grade', 'class_name', 'is_boarding', 'has_transport', 'student_type', 'status',
        ])
        ->with([
            'student:id,school_id,first_name,last_name,admission_number,grade,class_name,is_boarding,has_transport,funding_status',
            'student.invoices' => function ($q) use ($academicYear, $term) {
                $q->where('academic_year', $academicYear)
                  ->where('term', $term)
                  ->where('status', '!=', 'cancelled')
                  ->select('id', 'school_id', 'student_id', 'number', 'academic_year', 'term', 'status');
            },
            'class:id,school_id,grade,name',
        ])
        ->where('school_id', $school->id)
        ->where('status', 'active')
        // Student Management is authoritative for current active status.
        ->whereHas('student', fn ($q) => $q
            ->where('school_id', $school->id)
            ->where('status', 'active'))
        ->whereIn('enrollments.student_id', $currentCohortStudentIds);

        if ($academicYear) {
            $enrollmentQuery->where(function ($q) use ($academicYear) {
                $q->where('academic_year', $academicYear)
                  ->orWhereNull('academic_year');
            });
        }

        if ($term) {
            $termVars = $this->getTermVariations($term);
            $enrollmentQuery->where(function ($q) use ($termVars) {
                $q->whereIn('term', $termVars)
                  ->orWhereNull('term')
                  ->orWhere('term', '');
            });
        }

        if ($grade) {
            $canonicalFilterGrade = $classMapping->canonicalGrade($school->id, $grade, $grade, $academicYear) ?? $grade;
            $gradeVars = $classMapping->gradeAliases($canonicalFilterGrade);
            $gradeClassNames = $classMapping->gradeAliasesForSchool($school->id, $canonicalFilterGrade);
            $enrollmentQuery->where(function ($q) use ($gradeVars, $gradeClassNames, $school) {
                $q->whereHas('class', fn ($cq) => $cq->where('school_id', $school->id)->whereIn('grade', $gradeVars))
                    ->orWhere(function ($legacy) use ($gradeVars, $gradeClassNames, $school) {
                        $legacy->whereDoesntHave('class')
                            ->where(function ($placement) use ($gradeVars, $gradeClassNames, $school) {
                                $placement->whereIn('enrollments.grade', $gradeVars)
                                    ->orWhereIn('enrollments.class_name', $gradeClassNames)
                                    ->orWhereHas('student', function ($sq) use ($gradeVars, $gradeClassNames, $school) {
                                        $sq->where('school_id', $school->id)
                                            ->where(function ($studentQuery) use ($gradeVars, $gradeClassNames) {
                                                $studentQuery->whereIn('grade', $gradeVars)
                                                    ->orWhereIn('class_name', $gradeClassNames);
                                            });
                                    });
                            });
                    });
            });
        }

        if ($className) {
            $enrollmentQuery->where(function ($q) use ($className, $school) {
                $q->whereHas('class', fn ($cq) => $cq->where('school_id', $school->id)->where('name', $className))
                    ->orWhere(function ($legacy) use ($className, $school) {
                        $legacy->whereDoesntHave('class')
                            ->where(function ($placement) use ($className, $school) {
                                $placement->where('enrollments.class_name', $className)
                                    ->orWhereHas('student', fn ($sq) => $sq->where('school_id', $school->id)->where('class_name', $className));
                            });
                    });
            });
        }

        // Calculate the residency summary in SQL rather than loading a second
        // full Eloquent cohort (including Student models) into PHP memory.
        $cohortRows = (clone $enrollmentQuery)
            ->select('enrollments.student_id')
            ->selectRaw(
                'MAX(CASE WHEN enrollments.is_boarding IS NOT NULL THEN enrollments.is_boarding WHEN EXISTS (SELECT 1 FROM students AS cohort_students WHERE cohort_students.id = enrollments.student_id AND cohort_students.is_boarding = 1) THEN 1 ELSE 0 END) AS is_boarder'
            )
            ->groupBy('enrollments.student_id')
            ->toBase();

        $cohortSummary = DB::query()
            ->fromSub($cohortRows, 'cohort')
            ->selectRaw('COUNT(*) AS total_count, COALESCE(SUM(is_boarder), 0) AS boarder_count')
            ->first();

        $cohortTotalCount = (int) ($cohortSummary->total_count ?? 0);
        $cohortBoarderCount = (int) ($cohortSummary->boarder_count ?? 0);
        $cohortDayCount = $cohortTotalCount - $cohortBoarderCount;

        if ($residency === 'boarding') {
            $enrollmentQuery->where(function ($q) {
                $q->where('enrollments.is_boarding', true)
                  ->orWhere(function ($legacy) {
                      $legacy->whereNull('enrollments.is_boarding')
                          ->whereHas('student', fn ($sq) => $sq->where('is_boarding', true));
                  });
            });
        } elseif ($residency === 'day') {
            $enrollmentQuery->where(function ($q) {
                $q->where('enrollments.is_boarding', false)
                  ->orWhere(function ($legacy) {
                      $legacy->whereNull('enrollments.is_boarding')
                          ->whereHas('student', function ($sq) {
                              $sq->where('is_boarding', false)->orWhereNull('is_boarding');
                          });
                  });
            });
        }

        // Deduplicate enrollments by student_id to ensure every student appears exactly once
        $enrollments = $enrollmentQuery->get()
            ->unique('student_id')
            ->sortBy(function ($enr) {
                return ($enr->grade ?? '') . '-' . ($enr->class_name ?? '') . '-' . ($enr->student?->last_name ?? '');
            });

        // 4. Calculate individual preview for each student
        $studentPreviews = [];
        $totalBatchAmount = 0.0;
        $totalBoarders = 0;
        $totalDayScholars = 0;
        $readyCount = 0;
        $alreadyInvoicedCount = 0;

        foreach ($enrollments as $enrollment) {
            $student = $enrollment->student;
            if (! $student) {
                continue;
            }

            $isBoarder = (bool) ($enrollment->is_boarding ?? $student->is_boarding);
            $hasTransport = (bool) $enrollment->has_transport || (bool) $student->has_transport;
            $existingInvoice = $student->invoices?->first();

            if ($isBoarder) {
                $totalBoarders++;
            } else {
                $totalDayScholars++;
            }

            if ($existingInvoice) {
                $alreadyInvoicedCount++;
            } else {
                $readyCount++;
            }

            // Determine applicable fee items for this student
            $appliedItems = [];
            $studentTotal = 0.0;

            $studentGrade = $enrollment->class?->grade
                ?: $classMapping->canonicalGrade($school->id, $enrollment->grade ?: $student->getRawOriginal('grade'), $enrollment->class_name ?: $student->class_name, $academicYear);
            $applicableFees = $this->feeSelectionService->select(
                $feeStructures,
                $studentGrade,
                $isBoarder,
                $hasTransport,
                $includeOptional,
                $selectedFeeStructureIds,
                // A specific form filter defines the target cohort and allows
                // a deliberately selected schedule to apply to that cohort.
                // With All Forms, retain per-student grade-specific schedules.
                matchGrade: blank($grade),
                studentClassName: $enrollment->class?->name ?: $enrollment->class_name ?: $student->class_name,
            );

            foreach ($applicableFees as $fee) {
                $amount = (float) $fee->amount;
                $studentTotal += $amount;
                $appliedItems[] = [
                    'id' => $fee->id,
                    'label' => $fee->label,
                    'category' => $fee->category ?? 'fees',
                    'amount' => $amount,
                    'vote_code' => $fee->vote_code,
                ];
            }

            if (! $existingInvoice) {
                $totalBatchAmount += $studentTotal;
            }

            $studentPreviews[] = [
                'enrollment' => $enrollment,
                'student' => $student,
                'grade' => $studentGrade ?: '—',
                'class_name' => $enrollment->class_name
                    ?: $student->getRawOriginal('class_name')
                    ?: $enrollment->class?->name
                    ?: '—',
                'is_boarder' => $isBoarder,
                'has_transport' => $hasTransport,
                'existing_invoice' => $existingInvoice,
                'applied_items' => $appliedItems,
                'total_amount' => $studentTotal,
            ];
        }

        return view('admin.invoices.bulk-create', [
            'school' => $school,
            'academicYears' => $academicYears,
            'terms' => $terms,
            'grades' => $grades,
            'classes' => $classes,
            'feeStructures' => $feeStructures,
            'standardVotes' => HandeFeeVotesService::getStandardVotes(),
            'selectedFeeStructureIds' => $selectedFeeStructureIds,
            'selectedYear' => $academicYear,
            'selectedTerm' => $term,
            'selectedGrade' => $grade,
            'selectedClass' => $className,
            'selectedResidency' => $residency,
            'selectedStudentCategory' => $studentCategory,
            'includeOptional' => $includeOptional,
            'issuedAt' => $issuedAt,
            'dueDate' => $dueDate,
            'studentPreviews' => $studentPreviews,
            'totalBatchAmount' => $totalBatchAmount,
            'totalBoarders' => $totalBoarders,
            'totalDayScholars' => $totalDayScholars,
            'cohortTotalCount' => $cohortTotalCount,
            'cohortBoarderCount' => $cohortBoarderCount,
            'cohortDayCount' => $cohortDayCount,
            'readyCount' => $readyCount,
            'alreadyInvoicedCount' => $alreadyInvoicedCount,
        ]);
    }

    public function bulkStore(Request $request)
    {
        $user = Auth::user();
        $school = $this->resolveSchool($user);

        if (! $school) {
            abort(400, 'No school context available for this user.');
        }

        $validated = $request->validate([
            'academic_year' => ['required', 'string'],
            'term' => ['required', 'string'],
            'enrollment_ids' => ['required', 'array', 'min:1'],
            'enrollment_ids.*' => ['integer', TenantExists::make('enrollments')],
            'fee_structure_ids' => ['nullable', 'array'],
            'fee_structure_ids.*' => ['integer', TenantExists::make('fee_structures')],
            'fee_selection_submitted' => ['nullable', 'boolean'],
            'match_fee_grade' => ['nullable', 'boolean'],
            'issued_at' => ['required', 'date'],
            'due_date' => ['nullable', 'date', 'after_or_equal:issued_at'],
            'grade' => ['nullable', 'string'],
            'class_name' => ['nullable', 'string', 'max:100'],
            'residency' => ['nullable', 'in:all,boarding,day'],
            'student_category' => ['nullable', 'in:all,regular,scholarship'],
            'include_optional' => ['nullable', 'boolean'],
            'custom_fee_items' => ['nullable', 'array'],
            'custom_fee_items.*.description' => ['required_with:custom_fee_items', 'string', 'max:255'],
            'custom_fee_items.*.category' => ['nullable', 'string', 'max:50'],
            'custom_fee_items.*.amount' => ['required_with:custom_fee_items', 'numeric', 'min:0'],
            'custom_fee_items.*.vote_code' => ['nullable', 'string', 'max:50', Rule::in(array_merge(array_keys(HandeFeeVotesService::getStandardVotes()), ['NONE']))],
            'fee_items' => ['nullable', 'array'],
            'fee_items.*.description' => ['required_with:fee_items', 'string', 'max:255'],
            'fee_items.*.category' => ['nullable', 'string', 'max:50'],
            'fee_items.*.amount' => ['required_with:fee_items', 'numeric', 'min:0'],
            'fee_items.*.vote_code' => ['nullable', 'string', 'max:50', Rule::in(array_merge(array_keys(HandeFeeVotesService::getStandardVotes()), ['NONE']))],
        ]);

        $academicYear = $validated['academic_year'];
        $term = $validated['term'];
        $issuedAt = $validated['issued_at'];
        $dueDate = $validated['due_date'] ?? null;
        $includeOptional = $request->boolean('include_optional');
        $matchFeeGrade = $request->has('match_fee_grade')
            ? $request->boolean('match_fee_grade')
            : true;

        // Revalidate the submitted cohort against the active student master,
        // active selected-period enrollment, and filters used by the preview.
        $className = $validated['class_name'] ?? null;
        $residency = $validated['residency'] ?? 'all';
        $grade = $validated['grade'] ?? null;
        $studentCategory = $validated['student_category'] ?? 'all';
        $classMapping = app(\App\Services\StudentClassMappingService::class);
        $currentCohortStudentIds = $this->currentActiveStudentIdsForBulkInvoice(
            $school,
            $academicYear,
            $grade,
            $className,
            $residency,
            $studentCategory,
            $classMapping,
        );
        $selectedEnrollmentQuery = Enrollment::with(['student.guardians', 'class'])
            ->where('school_id', $school->id)
            ->where('status', 'active')
            ->where(function ($q) use ($academicYear) {
                $q->where('academic_year', $academicYear)->orWhereNull('academic_year');
            })
            ->where(function ($q) use ($term) {
                $q->whereIn('term', $this->getTermVariations($term))
                    ->orWhereNull('term')
                    ->orWhere('term', '');
            })
            ->whereHas('student', fn ($q) => $q
                ->where('school_id', $school->id)
                ->where('status', 'active'))
            ->whereIn('enrollments.student_id', $currentCohortStudentIds);

        if (filled($grade)) {
            $canonicalFilterGrade = $classMapping->canonicalGrade($school->id, $grade, $grade, $academicYear) ?? $grade;
            $gradeVars = $classMapping->gradeAliases($canonicalFilterGrade);
            $gradeClassNames = $classMapping->gradeAliasesForSchool($school->id, $canonicalFilterGrade);
            $selectedEnrollmentQuery->where(function ($q) use ($gradeVars, $gradeClassNames, $school) {
                $q->whereHas('class', fn ($cq) => $cq->where('school_id', $school->id)->whereIn('grade', $gradeVars))
                    ->orWhere(function ($legacy) use ($gradeVars, $gradeClassNames, $school) {
                        $legacy->whereDoesntHave('class')
                            ->where(function ($placement) use ($gradeVars, $gradeClassNames, $school) {
                                $placement->whereIn('enrollments.grade', $gradeVars)
                                    ->orWhereIn('enrollments.class_name', $gradeClassNames)
                                    ->orWhereHas('student', function ($sq) use ($gradeVars, $gradeClassNames, $school) {
                                        $sq->where('school_id', $school->id)
                                            ->where(function ($studentQuery) use ($gradeVars, $gradeClassNames) {
                                                $studentQuery->whereIn('grade', $gradeVars)
                                                    ->orWhereIn('class_name', $gradeClassNames);
                                            });
                                    });
                            });
                    });
            });
        }

        if (filled($className)) {
            $selectedEnrollmentQuery->where(function ($q) use ($className, $school) {
                $q->whereHas('class', fn ($cq) => $cq->where('school_id', $school->id)->where('name', $className))
                    ->orWhere(function ($legacy) use ($className, $school) {
                        $legacy->whereDoesntHave('class')
                            ->where(function ($placement) use ($className, $school) {
                                $placement->where('enrollments.class_name', $className)
                                    ->orWhereHas('student', fn ($sq) => $sq->where('school_id', $school->id)->where('class_name', $className));
                            });
                    });
            });
        }

        if ($residency === 'boarding') {
            $selectedEnrollmentQuery->where(function ($q) {
                $q->where('enrollments.is_boarding', true)
                    ->orWhere(function ($legacy) {
                        $legacy->whereNull('enrollments.is_boarding')
                            ->whereHas('student', fn ($sq) => $sq->where('is_boarding', true));
                    });
            });
        } elseif ($residency === 'day') {
            $selectedEnrollmentQuery->where(function ($q) {
                $q->where('enrollments.is_boarding', false)
                    ->orWhere(function ($legacy) {
                        $legacy->whereNull('enrollments.is_boarding')
                            ->whereHas('student', fn ($sq) => $sq->where('is_boarding', false)->orWhereNull('is_boarding'));
                    });
            });
        }

        $enrollments = $selectedEnrollmentQuery
            ->whereIn('id', $validated['enrollment_ids'])
            ->get()
            ->unique('student_id');

        $requestedEnrollmentCount = collect($validated['enrollment_ids'])
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->count();

        if ($enrollments->count() !== $requestedEnrollmentCount) {
            return back()->withErrors([
                'enrollment_ids' => 'The selected batch includes a student who is no longer active or does not have an eligible active enrollment for this year and term. Refresh the preview and select the cohort again.',
            ])->withInput();
        }

        // Fetch fee structures for this academic year, term, and school
        $feeStructureQuery = FeeStructure::where('school_id', $school->id)
            ->where('academic_year', $academicYear)
            ->where('term', $term);
        $feeStructures = $feeStructureQuery->get();

        // Keep sibling vote rows available so selecting a package parent can expand to its sub-votes.
        $selectedFeeIds = null;
        if ($request->boolean('fee_selection_submitted')) {
            $selectedFeeIds = array_map('intval', (array) $request->input('fee_structure_ids', []));
        } elseif ($request->has('fee_structure_ids')) {
            $selectedFeeIds = array_map('intval', (array) $request->input('fee_structure_ids', []));
        } else {
            // Preserve compatibility for existing callers that omit the
            // manual-selection fields entirely.
            $selectedFeeIds = null;
        }

        $customItems = $validated['custom_fee_items'] ?? $validated['fee_items'] ?? [];

        if ($feeStructures->isEmpty() && empty($customItems)) {
            return back()
                ->withErrors(['fee_structure_ids' => 'Please select at least one fee structure or enter custom fee items to generate invoices.'])
                ->withInput();
        }

        if ($selectedFeeIds === [] && empty($customItems)) {
            return back()
                ->withErrors(['fee_structure_ids' => 'Select at least one fee structure or enter custom fee items before generating invoices.'])
                ->withInput();
        }

        $createdInvoices = [];
        $skippedCount = 0;
        $errors = [];
        $totalGeneratedAmount = 0.0;

        DB::transaction(function () use (
            $school,
            $enrollments,
            $academicYear,
            $term,
            $issuedAt,
            $dueDate,
            $feeStructures,
            $customItems,
            $includeOptional,
            $selectedFeeIds,
            $matchFeeGrade,
            &$createdInvoices,
            &$skippedCount,
            &$errors,
            &$totalGeneratedAmount
        ) {
            foreach ($enrollments as $enrollment) {
                try {
                    DB::transaction(function () use (
                        $enrollment,
                        $school,
                        $academicYear,
                        $term,
                        $issuedAt,
                        $dueDate,
                        $feeStructures,
                        $customItems,
                        $includeOptional,
                        $selectedFeeIds,
                        $matchFeeGrade,
                        &$createdInvoices,
                        &$skippedCount,
                        &$totalGeneratedAmount
                    ) {
                        $student = $enrollment->student;
                        if (! $student) {
                            return;
                        }

                    // Check if invoice already exists for this student, year, and term
                    $existingInvoice = Invoice::where('school_id', $school->id)
                        ->where('student_id', $student->id)
                        ->where('academic_year', $academicYear)
                        ->where('term', $term)
                        ->where('status', '!=', 'cancelled')
                        ->first();

                    if ($existingInvoice) {
                        $skippedCount++;
                        return;
                    }

                    $isBoarder = (bool) ($enrollment->is_boarding ?? $student->is_boarding);
                    $hasTransport = (bool) $enrollment->has_transport || (bool) $student->has_transport;

                    // Resolve items for this student
                    $itemsToCreate = [];
                    $studentTotal = 0.0;

                    // 1. From Fee Structures
                    $studentGrade = $enrollment->class?->grade
                        ?: app(\App\Services\StudentClassMappingService::class)->canonicalGrade(
                            $school->id,
                            $enrollment->grade ?: $student->getRawOriginal('grade'),
                            $enrollment->class_name ?: $student->class_name,
                            $academicYear,
                        );
                    $applicableFees = $this->feeSelectionService->select(
                        $feeStructures,
                        $studentGrade,
                        $isBoarder,
                        $hasTransport,
                        $includeOptional,
                        $selectedFeeIds,
                        matchGrade: $matchFeeGrade,
                        studentClassName: $enrollment->class?->name ?: $enrollment->class_name ?: $student->class_name,
                    );

                    foreach ($applicableFees as $fee) {
                        $amount = (float) $fee->amount;
                        $studentTotal += $amount;
                        $itemsToCreate[] = [
                            'fee_structure_id' => $fee->id,
                            'vote_code' => $fee->vote_code,
                            'description' => $fee->label,
                            'category' => $fee->category ?? 'fees',
                            'quantity' => 1,
                            'unit_amount' => $amount,
                            'line_total' => $amount,
                            'project_id' => $fee->project_id,
                            'cost_center_id' => $fee->cost_center_id,
                        ];
                    }

                    // 2. Custom fee items (if entered)
                    foreach ($customItems as $cItem) {
                        $customVoteCode = ($cItem['vote_code'] ?? null) === 'NONE' ? null : ($cItem['vote_code'] ?? null);
                        $isBoardingItem = str_contains(strtolower($cItem['category'] ?? ''), 'boarding')
                            || str_contains(strtolower($cItem['description'] ?? ''), 'boarding')
                            || $customVoteCode === 'BOARDING_FEES';

                        if (($isBoardingItem && ! $isBoarder) || ($customVoteCode === 'FOOD' && $isBoarder)) {
                            continue;
                        }

                        $amount = (float) $cItem['amount'];
                        $studentTotal += $amount;
                        $itemsToCreate[] = [
                            'fee_structure_id' => null,
                            'vote_code' => $customVoteCode,
                            'description' => $cItem['description'],
                            'category' => $cItem['category'] ?? 'fees',
                            'quantity' => 1,
                            'unit_amount' => $amount,
                            'line_total' => $amount,
                            'project_id' => null,
                            'cost_center_id' => null,
                        ];
                    }

                    if (empty($itemsToCreate)) {
                        return;
                    }

                    $invoiceNumber = Invoice::generateNextNumber($school->id, $academicYear);
                    $primaryGuardian = $student->guardians?->first();

                    $invoice = Invoice::create([
                        'school_id' => $school->id,
                        'student_id' => $student->id,
                        'guardian_id' => $primaryGuardian?->id,
                        'enrollment_id' => $enrollment->id,
                        'number' => $invoiceNumber,
                        'type' => 'fees',
                        'academic_year' => $academicYear,
                        'term' => $term,
                        'total_amount' => $studentTotal,
                        'balance' => $studentTotal,
                        'issued_at' => $issuedAt,
                        'due_date' => $dueDate,
                        'status' => 'unpaid',
                    ]);

                    foreach ($itemsToCreate as $itemData) {
                        InvoiceItem::create([
                            'school_id' => $school->id,
                            'invoice_id' => $invoice->id,
                            'fee_structure_id' => $itemData['fee_structure_id'],
                            'vote_code' => $itemData['vote_code'] ?? null,
                            'description' => $itemData['description'],
                            'category' => $itemData['category'],
                            'quantity' => $itemData['quantity'],
                            'unit_amount' => $itemData['unit_amount'],
                            'line_total' => $itemData['line_total'],
                            'project_id' => $itemData['project_id'] ?? null,
                            'cost_center_id' => $itemData['cost_center_id'] ?? null,
                        ]);
                    }

                    $this->accountingService->postInvoice($invoice);
            app(\App\Services\Finance\ScholarshipService::class)->applyEligible($invoice);

                        $createdInvoices[] = $invoice;
                        $totalGeneratedAmount += $studentTotal;
                    });
                } catch (\Exception $e) {
                    Log::error('Bulk invoice creation error for enrollment ' . $enrollment->id . ': ' . $e->getMessage());
                    $errors[] = "Error for {$enrollment->student?->first_name} {$enrollment->student?->last_name}: " . $e->getMessage();
                }
            }
        });

        $message = count($createdInvoices) . ' invoices created successfully (Total: $' . number_format($totalGeneratedAmount, 2) . ').';
        if ($skippedCount > 0) {
            $message .= " {$skippedCount} students skipped because an invoice already exists.";
        }
        if (count($errors) > 0) {
            $message .= ' ' . implode('; ', array_slice($errors, 0, 3));
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'created_count' => count($createdInvoices),
                'created_total' => round($totalGeneratedAmount, 2),
                'skipped_count' => $skippedCount,
                'errors' => $errors,
                'redirect_url' => route('admin.invoices.index'),
            ]);
        }

        return redirect()
            ->route('admin.invoices.index')
            ->with('status', $message);
    }

    public function autoGenerate(Request $request)
    {
        $user = Auth::user();
        $school = $this->resolveSchool($user);

        if (! $school) {
            abort(400, 'No school context available for this user.');
        }

        $cohortMode = in_array($request->input('cohort_mode'), ['prior_term_invoiced', 'prior_term_paid', 'all_active'], true)
            ? (string) $request->input('cohort_mode')
            : 'prior_term_invoiced';

        $targetYear = trim((string) $request->input('target_academic_year', now()->format('Y')));
        if ($targetYear === '') {
            $targetYear = now()->format('Y');
        }

        $targetTerm = trim((string) $request->input('target_term', 'Term 2'));
        if (! in_array($targetTerm, ['Term 1', 'Term 2', 'Term 3'], true)) {
            $targetTerm = 'Term 2';
        }

        $defaultSourceTerm = match ($targetTerm) {
            'Term 3' => 'Term 2',
            'Term 2' => 'Term 1',
            default => 'Term 1',
        };
        $sourceYear = trim((string) $request->input('source_academic_year', $targetYear));
        if ($sourceYear === '') {
            $sourceYear = $targetYear;
        }
        $sourceTerm = trim((string) $request->input('source_term', $defaultSourceTerm));
        if (! in_array($sourceTerm, ['Term 1', 'Term 2', 'Term 3'], true)) {
            $sourceTerm = $defaultSourceTerm;
        }

        $generationDate = (string) $request->input('generation_date', now()->format('Y-m-d'));
        $dueDate = (string) $request->input('due_date', now()->addDays(30)->format('Y-m-d'));
        $includeBoarding = $request->has('preview') ? $request->boolean('include_boarding') : true;
        $includeTransport = $request->has('preview') ? $request->boolean('include_transport') : true;
        $includeOptional = $request->has('preview') ? $request->boolean('include_optional_fees') : false;

        $pricingMode = in_array($request->input('pricing_mode'), ['carry_forward_all', 'hybrid_carry_forward', 'term_schedule_only'], true)
            ? (string) $request->input('pricing_mode')
            : (in_array($cohortMode, ['prior_term_invoiced', 'prior_term_paid'], true) ? 'carry_forward_all' : 'term_schedule_only');

        $allCarryForwardFormOptions = ['Form 1', 'Form 2', 'Form 3', 'Form 4', 'Form 5', 'Form 6'];
        if ($request->has('preview')) {
            $carryForwardForms = array_values(array_intersect(
                $allCarryForwardFormOptions,
                array_map('strval', (array) $request->input('carry_forward_forms', []))
            ));
        } else {
            $carryForwardForms = ['Form 3', 'Form 4', 'Form 6'];
        }

        $academicYears = Invoice::where('school_id', $school->id)->whereNotNull('academic_year')->distinct()->pluck('academic_year')
            ->merge(FeeStructure::where('school_id', $school->id)->whereNotNull('academic_year')->distinct()->pluck('academic_year'))
            ->merge([now()->format('Y'), (string) (now()->year + 1)])
            ->filter()->unique()->sort()->values();

        $preview = $this->buildAutoGenerateCohort(
            $school,
            $cohortMode,
            $targetYear,
            $targetTerm,
            $sourceYear,
            $sourceTerm,
            $includeBoarding,
            $includeTransport,
            $includeOptional,
            null,
            $pricingMode,
            $carryForwardForms,
        );

        return view('admin.invoices.auto-generate', [
            'school' => $school,
            'academicYears' => $academicYears,
            'terms' => ['Term 1', 'Term 2', 'Term 3'],
            'cohortMode' => $cohortMode,
            'pricingMode' => $pricingMode,
            'carryForwardForms' => $carryForwardForms,
            'allCarryForwardFormOptions' => $allCarryForwardFormOptions,
            'targetYear' => $targetYear,
            'targetTerm' => $targetTerm,
            'sourceYear' => $sourceYear,
            'sourceTerm' => $sourceTerm,
            'generationDate' => $generationDate,
            'dueDate' => $dueDate,
            'includeBoarding' => $includeBoarding,
            'includeTransport' => $includeTransport,
            'includeOptional' => $includeOptional,
            'feeStructures' => $preview['fee_structures'],
            'readyRows' => $preview['ready_rows'],
            'alreadyInvoicedRows' => $preview['already_invoiced_rows'],
            'excludedUnpaidRows' => $preview['excluded_unpaid_rows'],
            'missingFeeRows' => $preview['missing_fee_rows'],
            'summary' => $preview['summary'],
        ]);
    }

    public function processAutoGenerate(Request $request)
    {
        $user = Auth::user();
        $school = $this->resolveSchool($user);

        if (! $school) {
            abort(400, 'No school context available for this user.');
        }

        $validated = $request->validate([
            'cohort_mode' => ['nullable', 'in:prior_term_invoiced,prior_term_paid,all_active'],
            'pricing_mode' => ['nullable', 'in:carry_forward_all,hybrid_carry_forward,term_schedule_only'],
            'carry_forward_forms' => ['nullable', 'array'],
            'carry_forward_forms.*' => ['string'],
            'target_academic_year' => ['required', 'string'],
            'target_term' => ['required', 'string'],
            'source_academic_year' => ['nullable', 'string'],
            'source_term' => ['nullable', 'string'],
            'generation_date' => ['required', 'date'],
            'due_date' => ['nullable', 'date', 'after_or_equal:generation_date'],
            'include_boarding' => ['nullable', 'boolean'],
            'include_transport' => ['nullable', 'boolean'],
            'include_optional_fees' => ['nullable', 'boolean'],
            'batch_limit' => ['nullable', 'integer', 'min:1', 'max:150'],
            'student_ids' => ['nullable', 'array', 'max:100'],
            'student_ids.*' => ['integer'],
        ]);

        $cohortMode = $validated['cohort_mode'] ?? 'prior_term_paid';
        $pricingMode = $validated['pricing_mode'] ?? 'term_schedule_only';
        $carryForwardForms = array_values(array_map('strval', (array) ($validated['carry_forward_forms'] ?? [])));
        $targetYear = trim((string) $validated['target_academic_year']);
        $targetTerm = trim((string) $validated['target_term']);
        $sourceYear = trim((string) ($validated['source_academic_year'] ?? $targetYear)) ?: $targetYear;
        $sourceTerm = trim((string) ($validated['source_term'] ?? ($targetTerm === 'Term 3' ? 'Term 2' : 'Term 1')));

        $includeBoarding = $request->boolean('include_boarding', true);
        $includeTransport = $request->boolean('include_transport', true);
        $includeOptional = $request->boolean('include_optional_fees', false);
        $batchLimit = (int) ($validated['batch_limit'] ?? 25);
        $startedAt = microtime(true);
        $maxSecondsPerRequest = 12.0;

        $requestedStudentIds = array_values(array_unique(array_map('intval', (array) ($validated['student_ids'] ?? []))));

        if (! empty($requestedStudentIds)) {
            // Fast targeted chunk path: skip full-school Term 1 invoice & allocation scan completely.
            $feeStructures = FeeStructure::where('school_id', $school->id)
                ->where('academic_year', $targetYear)
                ->where('term', $targetTerm)
                ->orderBy('residency_type')
                ->orderBy('allocation_priority')
                ->orderBy('category')
                ->orderBy('code')
                ->get();

            $needsCarryForward = $pricingMode === 'carry_forward_all'
                || ($pricingMode === 'hybrid_carry_forward' && ! empty($carryForwardForms));

            if ($feeStructures->isEmpty() && ! $needsCarryForward) {
                $errMsg = "No Fee Structures are configured for {$targetYear} {$targetTerm}. Please add Day/Boarding fee structures under Finance → Fee Structure first.";
                return response()->json(['message' => $errMsg], 422);
            }

            $classMapping = app(\App\Services\StudentClassMappingService::class);
            $studentsById = Student::where('school_id', $school->id)
                ->where('status', 'active')
                ->whereIn('id', $requestedStudentIds)
                ->get([
                    'id', 'school_id', 'first_name', 'last_name', 'admission_number',
                    'grade', 'class_name', 'is_boarding', 'has_transport', 'status',
                ])
                ->keyBy('id');

            $enrollmentsByStudent = Enrollment::with(['class:id,school_id,grade,name'])
                ->where('school_id', $school->id)
                ->where('status', 'active')
                ->whereIn('student_id', $requestedStudentIds)
                ->orderByDesc('id')
                ->get([
                    'id', 'school_id', 'student_id', 'class_id', 'academic_year', 'term',
                    'grade', 'class_name', 'is_boarding', 'has_transport', 'student_type', 'status',
                ])
                ->unique('student_id')
                ->keyBy('student_id');

            $existingTargetStudentIds = Invoice::where('school_id', $school->id)
                ->where('academic_year', $targetYear)
                ->where('term', $targetTerm)
                ->where('status', '!=', 'cancelled')
                ->whereIn('student_id', $requestedStudentIds)
                ->pluck('student_id')
                ->flip();

            // Pre-load latest source-term invoice items ONLY for these 25 students when carry-forward is active
            $sourceItemsByStudent = $needsCarryForward
                ? $this->loadLatestSourceInvoiceItemsByStudent($school->id, $sourceYear, $sourceTerm, $requestedStudentIds)
                : [];

            $chunkRows = [];
            $preSkippedIds = [];
            foreach ($requestedStudentIds as $sid) {
                $student = $studentsById->get($sid);
                if (! $student || $existingTargetStudentIds->has($sid)) {
                    $preSkippedIds[] = $sid;
                    continue;
                }

                $enrollment = $enrollmentsByStudent->get($sid);
                $isBoarder = $enrollment ? ($enrollment->isBoarder() || (bool) $student->is_boarding) : (bool) $student->is_boarding;
                $hasTransport = $enrollment ? ((bool) $enrollment->has_transport || (bool) $student->has_transport) : (bool) $student->has_transport;
                $studentGrade = $enrollment?->class?->grade
                    ?: $classMapping->canonicalGrade(
                        $school->id,
                        $enrollment?->grade ?: $student->getRawOriginal('grade'),
                        $enrollment?->class_name ?: $student->class_name,
                        $targetYear,
                    );
                $studentClassName = $enrollment?->class?->name ?: $enrollment?->class_name ?: $student->class_name;

                $resolved = $this->resolveAutoGenerateLineItems(
                    $feeStructures,
                    $studentGrade,
                    $studentClassName,
                    $isBoarder,
                    $hasTransport,
                    $includeOptional,
                    $includeBoarding,
                    $includeTransport,
                    $pricingMode,
                    $carryForwardForms,
                    $sourceItemsByStudent[$sid] ?? [],
                    $classMapping,
                );

                if (empty($resolved['line_items'])) {
                    $preSkippedIds[] = $sid;
                    continue;
                }

                $chunkRows[] = [
                    'student' => $student,
                    'enrollment' => $enrollment,
                    'line_items' => $resolved['line_items'],
                ];
            }

            $totalReadyBefore = count($chunkRows);
        } else {
            $preview = $this->buildAutoGenerateCohort(
                $school,
                $cohortMode,
                $targetYear,
                $targetTerm,
                $sourceYear,
                $sourceTerm,
                $includeBoarding,
                $includeTransport,
                $includeOptional,
                $batchLimit,
                $pricingMode,
                $carryForwardForms,
            );

            if ($preview['fee_structures']->isEmpty() && empty($preview['ready_rows'])) {
                $errMsg = "No Fee Structures are configured for {$targetYear} {$targetTerm}. Please add Day/Boarding fee structures under Finance → Fee Structure first.";
                if ($request->expectsJson()) {
                    return response()->json(['message' => $errMsg], 422);
                }

                return redirect()
                    ->route('admin.invoices.auto-generate', [
                        'preview' => 1,
                        'cohort_mode' => $cohortMode,
                        'pricing_mode' => $pricingMode,
                        'carry_forward_forms' => $carryForwardForms,
                        'target_academic_year' => $targetYear,
                        'target_term' => $targetTerm,
                        'source_academic_year' => $sourceYear,
                        'source_term' => $sourceTerm,
                        'generation_date' => $validated['generation_date'],
                        'due_date' => $validated['due_date'] ?? '',
                        'include_boarding' => $includeBoarding ? 1 : 0,
                        'include_transport' => $includeTransport ? 1 : 0,
                        'include_optional_fees' => $includeOptional ? 1 : 0,
                    ])
                    ->withErrors(['target_term' => $errMsg]);
            }

            $readyRows = $preview['ready_rows'];
            $totalReadyBefore = (int) ($preview['summary']['total_eligible_before_cap'] ?? count($readyRows));
            if ($totalReadyBefore === 0) {
                if ($request->expectsJson()) {
                    return response()->json([
                        'created' => 0,
                        'skipped' => 0,
                        'remaining' => 0,
                        'processed_student_ids' => [],
                        'batch_amount' => 0.0,
                        'errors' => [],
                        'redirect_url' => route('admin.invoices.index', ['academic_year' => $targetYear, 'term' => $targetTerm]),
                    ]);
                }

                return redirect()
                    ->route('admin.invoices.auto-generate', [
                        'preview' => 1,
                        'cohort_mode' => $cohortMode,
                        'pricing_mode' => $pricingMode,
                        'carry_forward_forms' => $carryForwardForms,
                        'target_academic_year' => $targetYear,
                        'target_term' => $targetTerm,
                        'source_academic_year' => $sourceYear,
                        'source_term' => $sourceTerm,
                        'generation_date' => $validated['generation_date'],
                        'due_date' => $validated['due_date'] ?? '',
                        'include_boarding' => $includeBoarding ? 1 : 0,
                        'include_transport' => $includeTransport ? 1 : 0,
                        'include_optional_fees' => $includeOptional ? 1 : 0,
                    ])
                    ->with('status', 'No eligible students are waiting to be invoiced for ' . $targetYear . ' ' . $targetTerm . '.');
            }

            $chunkRows = array_slice($readyRows, 0, $batchLimit);
            $preSkippedIds = [];
        }

        $chunkStudentIds = array_map(fn ($r) => (int) $r['student']->id, $chunkRows);

        // Pre-fetch primary guardian_id for all students in this chunk in 1 query
        $primaryGuardiansByStudent = empty($chunkStudentIds)
            ? collect()
            : DB::table('guardian_student')
                ->whereIn('student_id', $chunkStudentIds)
                ->orderByDesc('is_primary')
                ->orderBy('id')
                ->get(['student_id', 'guardian_id'])
                ->unique('student_id')
                ->pluck('guardian_id', 'student_id');

        $createdCount = 0;
        $skippedCount = count($preSkippedIds);
        $processedInChunk = 0;
        $processedStudentIds = $preSkippedIds;
        $totalGeneratedAmount = 0.0;
        $errors = [];

        foreach ($chunkRows as $row) {
            if ($processedInChunk > 0 && (microtime(true) - $startedAt) >= $maxSecondsPerRequest) {
                break;
            }
            $processedInChunk++;

            /** @var \App\Models\Student $student */
            $student = $row['student'];
            $enrollment = $row['enrollment'];
            $lineItems = $row['line_items'];
            $guardianId = $primaryGuardiansByStudent[$student->id] ?? null;

            try {
                DB::transaction(function () use (
                    $school,
                    $student,
                    $enrollment,
                    $lineItems,
                    $guardianId,
                    $targetYear,
                    $targetTerm,
                    $validated,
                    &$createdCount,
                    &$skippedCount,
                    &$totalGeneratedAmount
                ) {
                    $existingInvoice = Invoice::where('school_id', $school->id)
                        ->where('student_id', $student->id)
                        ->where('academic_year', $targetYear)
                        ->where('term', $targetTerm)
                        ->where('status', '!=', 'cancelled')
                        ->first();

                    if ($existingInvoice) {
                        $skippedCount++;
                        return;
                    }

                    $invoice = null;
                    for ($invAttempt = 1; $invAttempt <= 5; $invAttempt++) {
                        $invoiceNumber = Invoice::generateNextNumber($school->id, $targetYear);
                        try {
                            $invoice = Invoice::create([
                                'school_id' => $school->id,
                                'student_id' => $student->id,
                                'guardian_id' => $guardianId,
                                'enrollment_id' => $enrollment?->id,
                                'number' => $invoiceNumber,
                                'type' => 'fees',
                                'academic_year' => $targetYear,
                                'term' => $targetTerm,
                                'total_amount' => 0,
                                'balance' => 0,
                                'issued_at' => $validated['generation_date'],
                                'due_date' => $validated['due_date'] ?? null,
                                'status' => 'unpaid',
                            ]);
                            break;
                        } catch (\Illuminate\Database\QueryException $qe) {
                            $isDupInv = (string) $qe->getCode() === '23000' && str_contains($qe->getMessage(), 'number');
                            if (! $isDupInv || $invAttempt === 5) {
                                throw $qe;
                            }
                        }
                    }

                    $totalAmount = 0.0;
                    foreach ($lineItems as $lineItem) {
                        $lineTotal = (float) $lineItem['line_total'];
                        $totalAmount += $lineTotal;

                        InvoiceItem::create([
                            'invoice_id' => $invoice->id,
                            'fee_structure_id' => $lineItem['fee_structure_id'] ?? null,
                            'vote_code' => $lineItem['vote_code'] ?? null,
                            'description' => $lineItem['label'],
                            'category' => $lineItem['category'] ?? 'fees',
                            'quantity' => (int) ($lineItem['quantity'] ?? 1),
                            'unit_amount' => (float) ($lineItem['unit_amount'] ?? $lineTotal),
                            'line_total' => $lineTotal,
                            'project_id' => $lineItem['project_id'] ?? null,
                            'cost_center_id' => $lineItem['cost_center_id'] ?? null,
                        ]);
                    }

                    $invoice->update([
                        'total_amount' => $totalAmount,
                        'balance' => $totalAmount,
                    ]);

                    $this->accountingService->postInvoice($invoice);
                    app(\App\Services\Finance\ScholarshipService::class)->applyEligible($invoice);

                    $createdCount++;
                    $totalGeneratedAmount += $totalAmount;
                });

                $processedStudentIds[] = (int) $student->id;
            } catch (\Throwable $e) {
                Log::error('Auto invoice generation failed for student ' . $student->id . ': ' . $e->getMessage());
                $errors[] = "{$student->first_name} {$student->last_name}: " . $e->getMessage();
                $processedStudentIds[] = (int) $student->id;
            }
        }

        $remaining = max(0, $totalReadyBefore - $processedInChunk);

        if ($request->expectsJson()) {
            return response()->json([
                'created' => $createdCount,
                'skipped' => $skippedCount,
                'remaining' => $remaining,
                'processed_student_ids' => $processedStudentIds,
                'batch_amount' => round($totalGeneratedAmount, 2),
                'errors' => array_slice($errors, 0, 10),
                'redirect_url' => route('admin.invoices.index', ['academic_year' => $targetYear, 'term' => $targetTerm]),
            ]);
        }

        $modeLabel = $cohortMode === 'prior_term_paid'
            ? "Prior-Term Paid Rollover ({$sourceYear} {$sourceTerm} → {$targetYear} {$targetTerm})"
            : "All Active Enrollments ({$targetYear} {$targetTerm})";

        $message = "{$createdCount} invoice(s) generated totaling $" . number_format($totalGeneratedAmount, 2) . " [{$modeLabel}].";
        if ($remaining > 0) {
            $message .= " {$remaining} remaining — click Generate again to continue.";
        }
        if ($skippedCount > 0) {
            $message .= " {$skippedCount} skipped (already invoiced).";
        }
        if (count($errors) > 0) {
            $message .= ' Errors (' . count($errors) . '): ' . implode('; ', array_slice($errors, 0, 5));
        }

        if ($remaining > 0) {
            return redirect()
                ->route('admin.invoices.auto-generate', [
                    'preview' => 1,
                    'cohort_mode' => $cohortMode,
                    'target_academic_year' => $targetYear,
                    'target_term' => $targetTerm,
                    'source_academic_year' => $sourceYear,
                    'source_term' => $sourceTerm,
                    'generation_date' => $validated['generation_date'],
                    'due_date' => $validated['due_date'] ?? '',
                    'include_boarding' => $includeBoarding ? 1 : 0,
                    'include_transport' => $includeTransport ? 1 : 0,
                    'include_optional_fees' => $includeOptional ? 1 : 0,
                ])
                ->with('status', $message);
        }

        return redirect()
            ->route('admin.invoices.index', ['academic_year' => $targetYear, 'term' => $targetTerm])
            ->with('status', $message);
    }

    /**
     * Build the preview and execution cohort for Auto-Generate Invoices.
     * Supports:
     *  - 'prior_term_paid': Students invoiced in source term with any payment recorded (even partial)
     *  - 'all_active': All active students with active enrollments
     */
    private function buildAutoGenerateCohort(
        School $school,
        string $cohortMode,
        string $targetYear,
        string $targetTerm,
        string $sourceYear,
        string $sourceTerm,
        bool $includeBoarding,
        bool $includeTransport,
        bool $includeOptional,
        ?int $stopAfterReady = null,
        string $pricingMode = 'term_schedule_only',
        array $carryForwardForms = [],
    ): array {
        $classMapping = app(\App\Services\StudentClassMappingService::class);

        $feeStructures = FeeStructure::where('school_id', $school->id)
            ->where('academic_year', $targetYear)
            ->where('term', $targetTerm)
            ->orderBy('residency_type')
            ->orderBy('allocation_priority')
            ->orderBy('category')
            ->orderBy('code')
            ->get();

        // Map of student_id => existing non-cancelled target-term invoice
        $existingTargetInvoices = Invoice::where('school_id', $school->id)
            ->where('academic_year', $targetYear)
            ->where('term', $targetTerm)
            ->where('status', '!=', 'cancelled')
            ->get(['id', 'student_id', 'number', 'total_amount', 'status'])
            ->keyBy('student_id');

        // Latest active enrollment per student for resolving residency / grade / class.
        // When generating for a specific academic year in all_active mode and target-year enrollments exist
        // (e.g. after 2026 -> 2027 rollover), scope strictly to target-year active enrollments so graduated
        // prior-year students are never billed.
        $enrollmentQuery = Enrollment::with(['class:id,school_id,grade,name'])
            ->where('school_id', $school->id)
            ->where('status', 'active');

        if ($cohortMode === 'all_active'
            && Enrollment::where('school_id', $school->id)->where('academic_year', $targetYear)->where('status', 'active')->exists()) {
            $enrollmentQuery->where('academic_year', $targetYear);
        }

        $activeEnrollmentsByStudent = $enrollmentQuery
            ->orderByDesc('id')
            ->get([
                'id', 'school_id', 'student_id', 'class_id', 'academic_year', 'term',
                'grade', 'class_name', 'is_boarding', 'has_transport', 'student_type', 'status',
            ])
            ->unique('student_id')
            ->keyBy('student_id');

        $readyRows = [];
        $alreadyInvoicedRows = [];
        $excludedUnpaidRows = [];
        $missingFeeRows = [];

        $readyBoarders = 0;
        $readyDay = 0;
        $carryForwardCount = 0;
        $scheduleCount = 0;
        $estimatedBatchTotal = 0.0;
        $totalEligibleBeforeCap = 0;

        if (in_array($cohortMode, ['prior_term_paid', 'prior_term_invoiced'], true)) {
            $requirePriorPayment = $cohortMode === 'prior_term_paid';
            $sourceTermVars = $this->getTermVariations($sourceTerm);

            // Load all non-cancelled source-term invoices + grouped allocations in 2 fast queries
            $sourceInvoices = Invoice::where('school_id', $school->id)
                ->where('academic_year', $sourceYear)
                ->whereIn('term', $sourceTermVars)
                ->where('status', '!=', 'cancelled')
                ->orderBy('id')
                ->get(['id', 'student_id', 'number', 'total_amount', 'balance', 'status']);

            $sourceInvoiceIds = $sourceInvoices->pluck('id')->all();
            $allocationsByInvoice = empty($sourceInvoiceIds)
                ? collect()
                : DB::table('payment_allocations')
                    ->whereIn('invoice_id', $sourceInvoiceIds)
                    ->groupBy('invoice_id')
                    ->selectRaw('invoice_id, COALESCE(SUM(amount), 0) as paid_sum')
                    ->pluck('paid_sum', 'invoice_id');

            $latestSourceInvoiceIdByStudent = [];
            $sourceStatsByStudent = [];
            foreach ($sourceInvoices as $inv) {
                $sid = (int) $inv->student_id;
                $invTotal = (float) $inv->total_amount;
                $invBalance = (float) $inv->balance;
                $allocPaid = (float) ($allocationsByInvoice[$inv->id] ?? 0);
                $effectivePaid = max($allocPaid, max(0.0, $invTotal - $invBalance));

                $latestSourceInvoiceIdByStudent[$sid] = (int) $inv->id;

                if (! isset($sourceStatsByStudent[$sid])) {
                    $sourceStatsByStudent[$sid] = [
                        'invoice_count' => 0,
                        'invoiced_total' => 0.0,
                        'paid_total' => 0.0,
                        'balance_total' => 0.0,
                    ];
                }

                $sourceStatsByStudent[$sid]['invoice_count']++;
                $sourceStatsByStudent[$sid]['invoiced_total'] += $invTotal;
                $sourceStatsByStudent[$sid]['paid_total'] += $effectivePaid;
                $sourceStatsByStudent[$sid]['balance_total'] += $invBalance;
            }

            // Pre-load latest source invoice items in 1 query when carry-forward is active
            $sourceItemsByStudent = [];
            $loadSourceItems = $pricingMode === 'carry_forward_all'
                || ($pricingMode === 'hybrid_carry_forward' && ! empty($carryForwardForms));
            if ($loadSourceItems && ! empty($latestSourceInvoiceIdByStudent)) {
                $itemsByInvoiceId = InvoiceItem::whereIn('invoice_id', array_values($latestSourceInvoiceIdByStudent))
                    ->orderBy('id')
                    ->get([
                        'id', 'invoice_id', 'fee_structure_id', 'vote_code', 'description',
                        'category', 'quantity', 'unit_amount', 'line_total', 'project_id', 'cost_center_id',
                    ])
                    ->groupBy('invoice_id');

                foreach ($latestSourceInvoiceIdByStudent as $sid => $invId) {
                    $sourceItemsByStudent[$sid] = $itemsByInvoiceId->get($invId, collect())->all();
                }
            }

            $students = empty($sourceStatsByStudent)
                ? collect()
                : Student::where('school_id', $school->id)
                    ->where('status', 'active')
                    ->whereIn('id', array_keys($sourceStatsByStudent))
                    ->orderBy('last_name')
                    ->orderBy('first_name')
                    ->get([
                        'id', 'school_id', 'first_name', 'last_name', 'admission_number',
                        'grade', 'class_name', 'is_boarding', 'has_transport', 'status',
                    ]);

            foreach ($students as $student) {
                $stats = $sourceStatsByStudent[$student->id];
                if ((! $requirePriorPayment || $stats['paid_total'] > 0.005) && ! $existingTargetInvoices->has($student->id)) {
                    $totalEligibleBeforeCap++;
                }
            }

            foreach ($students as $student) {
                if ($stopAfterReady !== null && count($readyRows) >= $stopAfterReady) {
                    break;
                }

                $stats = $sourceStatsByStudent[$student->id];
                $enrollment = $activeEnrollmentsByStudent->get($student->id);
                $isBoarder = $enrollment ? ($enrollment->isBoarder() || (bool) $student->is_boarding) : (bool) $student->is_boarding;
                $hasTransport = $enrollment ? ((bool) $enrollment->has_transport || (bool) $student->has_transport) : (bool) $student->has_transport;

                $studentGrade = $enrollment?->class?->grade
                    ?: $classMapping->canonicalGrade(
                        $school->id,
                        $enrollment?->grade ?: $student->getRawOriginal('grade'),
                        $enrollment?->class_name ?: $student->class_name,
                        $targetYear,
                    );
                $studentClassName = $enrollment?->class?->name ?: $enrollment?->class_name ?: $student->class_name;

                // Must have at least one payment recorded against the source-term invoice when prior_term_paid is active
                if ($requirePriorPayment && $stats['paid_total'] <= 0.005) {
                    $excludedUnpaidRows[] = [
                        'student' => $student,
                        'grade' => $studentGrade ?: '—',
                        'class_name' => $studentClassName ?: '—',
                        'is_boarder' => $isBoarder,
                        'source_invoiced' => $stats['invoiced_total'],
                        'source_paid' => $stats['paid_total'],
                        'source_balance' => $stats['balance_total'],
                    ];
                    continue;
                }

                $existingTarget = $existingTargetInvoices->get($student->id);
                if ($existingTarget) {
                    $alreadyInvoicedRows[] = [
                        'student' => $student,
                        'grade' => $studentGrade ?: '—',
                        'class_name' => $studentClassName ?: '—',
                        'is_boarder' => $isBoarder,
                        'existing_invoice' => $existingTarget,
                        'source_invoiced' => $stats['invoiced_total'],
                        'source_paid' => $stats['paid_total'],
                        'source_balance' => $stats['balance_total'],
                    ];
                    continue;
                }

                $resolved = $this->resolveAutoGenerateLineItems(
                    $feeStructures,
                    $studentGrade,
                    $studentClassName,
                    $isBoarder,
                    $hasTransport,
                    $includeOptional,
                    $includeBoarding,
                    $includeTransport,
                    $pricingMode,
                    $carryForwardForms,
                    $sourceItemsByStudent[$student->id] ?? [],
                    $classMapping,
                );

                if (empty($resolved['line_items'])) {
                    $missingFeeRows[] = [
                        'student' => $student,
                        'grade' => $studentGrade ?: '—',
                        'class_name' => $studentClassName ?: '—',
                        'is_boarder' => $isBoarder,
                    ];
                    continue;
                }

                $rowTotal = (float) $resolved['total_amount'];
                $estimatedBatchTotal += $rowTotal;
                if ($isBoarder) {
                    $readyBoarders++;
                } else {
                    $readyDay++;
                }
                if ($resolved['pricing_source'] === 'carry_forward') {
                    $carryForwardCount++;
                } else {
                    $scheduleCount++;
                }

                $readyRows[] = [
                    'student' => $student,
                    'enrollment' => $enrollment,
                    'grade' => $studentGrade ?: '—',
                    'class_name' => $studentClassName ?: '—',
                    'is_boarder' => $isBoarder,
                    'has_transport' => $hasTransport,
                    'source_invoiced' => $stats['invoiced_total'],
                    'source_paid' => $stats['paid_total'],
                    'source_balance' => $stats['balance_total'],
                    'line_items' => $resolved['line_items'],
                    'pricing_source' => $resolved['pricing_source'],
                    'total_amount' => $rowTotal,
                ];
            }
        } else {
            // Legacy mode: all active students with active enrollments
            $students = $activeEnrollmentsByStudent->isEmpty()
                ? collect()
                : Student::where('school_id', $school->id)
                    ->where('status', 'active')
                    ->whereIn('id', $activeEnrollmentsByStudent->keys()->all())
                    ->orderBy('last_name')
                    ->orderBy('first_name')
                    ->get([
                        'id', 'school_id', 'first_name', 'last_name', 'admission_number',
                        'grade', 'class_name', 'is_boarding', 'has_transport', 'status',
                    ]);

            $loadSourceItemsAll = $pricingMode === 'carry_forward_all'
                || ($pricingMode === 'hybrid_carry_forward' && ! empty($carryForwardForms));
            $sourceItemsByStudent = $loadSourceItemsAll && $students->isNotEmpty()
                ? $this->loadLatestSourceInvoiceItemsByStudent($school->id, $sourceYear, $sourceTerm, $students->pluck('id')->all())
                : [];

            foreach ($students as $student) {
                if ($activeEnrollmentsByStudent->has($student->id) && ! $existingTargetInvoices->has($student->id)) {
                    $totalEligibleBeforeCap++;
                }
            }

            foreach ($students as $student) {
                if ($stopAfterReady !== null && count($readyRows) >= $stopAfterReady) {
                    break;
                }

                $enrollment = $activeEnrollmentsByStudent->get($student->id);
                if (! $enrollment) {
                    continue;
                }

                $isBoarder = $enrollment->isBoarder() || (bool) $student->is_boarding;
                $hasTransport = (bool) $enrollment->has_transport || (bool) $student->has_transport;
                $studentGrade = $enrollment->class?->grade
                    ?: $classMapping->canonicalGrade(
                        $school->id,
                        $enrollment->grade ?: $student->getRawOriginal('grade'),
                        $enrollment->class_name ?: $student->class_name,
                        $targetYear,
                    );
                $studentClassName = $enrollment->class?->name ?: $enrollment->class_name ?: $student->class_name;

                $existingTarget = $existingTargetInvoices->get($student->id);
                if ($existingTarget) {
                    $alreadyInvoicedRows[] = [
                        'student' => $student,
                        'grade' => $studentGrade ?: '—',
                        'class_name' => $studentClassName ?: '—',
                        'is_boarder' => $isBoarder,
                        'existing_invoice' => $existingTarget,
                        'source_invoiced' => null,
                        'source_paid' => null,
                        'source_balance' => null,
                    ];
                    continue;
                }

                $resolved = $this->resolveAutoGenerateLineItems(
                    $feeStructures,
                    $studentGrade,
                    $studentClassName,
                    $isBoarder,
                    $hasTransport,
                    $includeOptional,
                    $includeBoarding,
                    $includeTransport,
                    $pricingMode,
                    $carryForwardForms,
                    $sourceItemsByStudent[$student->id] ?? [],
                    $classMapping,
                );

                if (empty($resolved['line_items'])) {
                    $missingFeeRows[] = [
                        'student' => $student,
                        'grade' => $studentGrade ?: '—',
                        'class_name' => $studentClassName ?: '—',
                        'is_boarder' => $isBoarder,
                    ];
                    continue;
                }

                $rowTotal = (float) $resolved['total_amount'];
                $estimatedBatchTotal += $rowTotal;
                if ($isBoarder) {
                    $readyBoarders++;
                } else {
                    $readyDay++;
                }
                if ($resolved['pricing_source'] === 'carry_forward') {
                    $carryForwardCount++;
                } else {
                    $scheduleCount++;
                }

                $readyRows[] = [
                    'student' => $student,
                    'enrollment' => $enrollment,
                    'grade' => $studentGrade ?: '—',
                    'class_name' => $studentClassName ?: '—',
                    'is_boarder' => $isBoarder,
                    'has_transport' => $hasTransport,
                    'source_invoiced' => null,
                    'source_paid' => null,
                    'source_balance' => null,
                    'line_items' => $resolved['line_items'],
                    'pricing_source' => $resolved['pricing_source'],
                    'total_amount' => $rowTotal,
                ];
            }
        }

        return [
            'fee_structures' => $feeStructures,
            'ready_rows' => $readyRows,
            'already_invoiced_rows' => $alreadyInvoicedRows,
            'excluded_unpaid_rows' => $excludedUnpaidRows,
            'missing_fee_rows' => $missingFeeRows,
            'summary' => [
                'ready_count' => count($readyRows),
                'total_eligible_before_cap' => $stopAfterReady !== null ? $totalEligibleBeforeCap : count($readyRows),
                'ready_boarders' => $readyBoarders,
                'ready_day' => $readyDay,
                'carry_forward_count' => $carryForwardCount,
                'schedule_count' => $scheduleCount,
                'already_invoiced_count' => count($alreadyInvoicedRows),
                'excluded_unpaid_count' => count($excludedUnpaidRows),
                'missing_fee_count' => count($missingFeeRows),
                'estimated_total' => $estimatedBatchTotal,
            ],
        ];
    }

    /**
     * Load latest non-cancelled source-term invoice items per student in 2 fast queries.
     */
    private function loadLatestSourceInvoiceItemsByStudent(int $schoolId, string $sourceYear, string $sourceTerm, array $studentIds): array
    {
        if (empty($studentIds)) {
            return [];
        }

        $sourceTermVars = $this->getTermVariations($sourceTerm);
        $latestInvoiceByStudent = Invoice::where('school_id', $schoolId)
            ->where('academic_year', $sourceYear)
            ->whereIn('term', $sourceTermVars)
            ->where('status', '!=', 'cancelled')
            ->whereIn('student_id', $studentIds)
            ->orderBy('id')
            ->get(['id', 'student_id'])
            ->pluck('id', 'student_id')
            ->all();

        if (empty($latestInvoiceByStudent)) {
            return [];
        }

        $itemsByInvoiceId = InvoiceItem::whereIn('invoice_id', array_values($latestInvoiceByStudent))
            ->orderBy('id')
            ->get([
                'id', 'invoice_id', 'fee_structure_id', 'vote_code', 'description',
                'category', 'quantity', 'unit_amount', 'line_total', 'project_id', 'cost_center_id',
            ])
            ->groupBy('invoice_id');

        $result = [];
        foreach ($latestInvoiceByStudent as $sid => $invId) {
            $result[(int) $sid] = $itemsByInvoiceId->get($invId, collect())->all();
        }

        return $result;
    }

    /**
     * Resolve target-term line items for a student using either Carry-Forward from Source Term
     * (for selected forms like Form 3, 4, 6) or Target-Term Fee Structures (for Form 1, 2, 5).
     */
    private function resolveAutoGenerateLineItems(
        \Illuminate\Support\Collection $feeStructures,
        ?string $studentGrade,
        ?string $studentClassName,
        bool $isBoarder,
        bool $hasTransport,
        bool $includeOptional,
        bool $includeBoarding,
        bool $includeTransport,
        string $pricingMode,
        array $carryForwardForms,
        array $sourceItems,
        \App\Services\StudentClassMappingService $classMapping,
    ): array {
        $shouldCarryForward = $pricingMode === 'carry_forward_all';
        if (! $shouldCarryForward && $pricingMode === 'hybrid_carry_forward' && ! empty($carryForwardForms) && filled($studentGrade)) {
            foreach ($carryForwardForms as $cfForm) {
                if ($classMapping->gradesMatch($cfForm, $studentGrade)) {
                    $shouldCarryForward = true;
                    break;
                }
            }
        }

        if ($shouldCarryForward && ! empty($sourceItems)) {
            $carried = [];
            $total = 0.0;
            foreach ($sourceItems as $item) {
                $lineTotal = (float) $item->line_total;
                if ($lineTotal <= 0) {
                    continue;
                }
                $total += $lineTotal;
                $carried[] = [
                    'fee_structure_id' => $item->fee_structure_id,
                    'vote_code' => $item->vote_code,
                    'label' => $item->description,
                    'category' => $item->category ?? 'fees',
                    'quantity' => max(1, (int) ($item->quantity ?? 1)),
                    'unit_amount' => (float) ($item->unit_amount ?? $lineTotal),
                    'line_total' => $lineTotal,
                    'project_id' => $item->project_id,
                    'cost_center_id' => $item->cost_center_id,
                ];
            }

            if (! empty($carried)) {
                return [
                    'line_items' => $carried,
                    'total_amount' => $total,
                    'pricing_source' => 'carry_forward',
                ];
            }
        }

        $applicableFees = $this->feeSelectionService->select(
            $feeStructures,
            $studentGrade,
            $isBoarder,
            $hasTransport,
            $includeOptional,
            null,
            $includeBoarding,
            $includeTransport,
            true,
            $studentClassName,
        );

        $lineItems = [];
        $total = 0.0;
        foreach ($applicableFees as $fee) {
            $amount = (float) $fee->amount;
            $total += $amount;
            $lineItems[] = [
                'fee_structure_id' => $fee->id,
                'vote_code' => $fee->vote_code,
                'label' => $fee->label,
                'category' => $fee->category ?? 'fees',
                'quantity' => 1,
                'unit_amount' => $amount,
                'line_total' => $amount,
                'project_id' => $fee->project_id,
                'cost_center_id' => $fee->cost_center_id,
            ];
        }

        return [
            'line_items' => $lineItems,
            'total_amount' => $total,
            'pricing_source' => 'term_schedule',
        ];
    }

    public function show(Invoice $invoice)
    {
        $user = Auth::user();
        $school = $this->resolveSchool($user, $invoice);

        if (! $school || $invoice->school_id !== $school->id) {
            abort(403);
        }

        $invoice->load(['student', 'guardian', 'enrollment', 'items', 'allocations.payment', 'ledgerEntries']);

        return view('admin.invoices.show', [
            'school' => $school,
            'invoice' => $invoice,
        ]);
    }

    private function sanitizeReturnTo(?string $returnTo): ?string
    {
        if (! is_string($returnTo)) {
            return null;
        }

        $returnTo = trim($returnTo);
        if ($returnTo === '' || ! str_starts_with($returnTo, '/admin/') || str_starts_with($returnTo, '//')) {
            return null;
        }

        return $returnTo;
    }

    public function edit(Request $request, Invoice $invoice)
    {
        $user = Auth::user();
        $school = $this->resolveSchool($user, $invoice);

        if (! $school || $invoice->school_id !== $school->id) {
            abort(403);
        }

        if ($invoice->status === 'cancelled') {
            return redirect()
                ->route('admin.invoices.show', $invoice)
                ->with('status', 'Cancelled invoices cannot be edited.');
        }

        $invoice->load(['student', 'guardian', 'items.feeStructure', 'items.allocations', 'allocations']);

        $totalPaid = (float) $invoice->allocations->sum('amount');
        $feeStructures = FeeStructure::where('school_id', $school->id)
            ->where('academic_year', $invoice->academic_year)
            ->where('term', $invoice->term)
            ->orderBy('residency_type')
            ->orderBy('allocation_priority')
            ->orderBy('label')
            ->get();

        $convertSchedule = null;
        if ($totalPaid <= 0.00001 && $invoice->items->count() === 1) {
            $item = $invoice->items->first();
            if (! $item->effective_vote_code && (float) $item->paid_amount <= 0.00001) {
                $residency = $invoice->student?->is_boarding ? 'boarding' : 'day';
                $packageCode = ($residency === 'boarding' ? 'BOARD-PKG-' : 'DAY-PKG-') . $invoice->academic_year;
                $package = $feeStructures->first(fn (FeeStructure $fee) =>
                    $fee->parent_id === null
                    && $fee->residency_type === $residency
                    && $fee->code === $packageCode
                );
                $schedule = $package
                    ? $feeStructures->where('parent_id', $package->id)->whereNotNull('vote_code')->sortBy('allocation_priority')->values()
                    : collect();
                $scheduleTotal = (float) $schedule->sum(fn (FeeStructure $fee) => (float) $fee->amount);

                if ($schedule->count() === 7 && abs($scheduleTotal - (float) $item->line_total) < 0.01) {
                    $convertSchedule = $schedule;
                }
            }
        }

        return view('admin.invoices.edit', [
            'school' => $school,
            'invoice' => $invoice,
            'totalPaid' => $totalPaid,
            'feeStructures' => $feeStructures,
            'standardVotes' => HandeFeeVotesService::getStandardVotes(),
            'convertSchedule' => $convertSchedule,
            'returnTo' => $this->sanitizeReturnTo($request->input('return_to')),
            'invoiceItems' => $invoice->items->map(fn (InvoiceItem $item) => [
                'id' => $item->id,
                'fee_structure_id' => $item->fee_structure_id,
                'vote_code' => $item->effective_vote_code,
                'description' => $item->description,
                'category' => $item->category,
                'quantity' => $item->quantity,
                'unit_amount' => (float) $item->unit_amount,
                'line_total' => (float) $item->line_total,
                'paid_amount' => (float) $item->paid_amount,
            ])->values(),
        ]);
    }

    public function update(Request $request, Invoice $invoice)
    {
        $user = Auth::user();
        $school = $this->resolveSchool($user, $invoice);

        if (! $school || $invoice->school_id !== $school->id) {
            abort(403);
        }

        $this->protectScholarshipInvoice($invoice);
        if ($invoice->status === 'cancelled') {
            return redirect()
                ->route('admin.invoices.show', $invoice)
                ->with('status', 'Cancelled invoices cannot be edited.');
        }

        $validated = $request->validate([
            'academic_year' => ['required', 'string', 'max:20'],
            'term' => ['required', 'string', Rule::in(['Term 1', 'Term 2', 'Term 3'])],
            'issued_at' => ['required', 'date'],
            'due_date' => ['nullable', 'date'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.fee_structure_id' => ['nullable', 'integer', TenantExists::make('fee_structures')],
            'items.*.vote_code' => ['nullable', 'string', 'max:50', Rule::in(array_merge(array_keys(HandeFeeVotesService::getStandardVotes()), ['NONE']))],
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.category' => ['nullable', 'string', 'max:50'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.unit_amount' => ['required', 'numeric', 'min:0'],
            'items.*.id' => ['nullable', 'integer', Rule::exists('invoice_items', 'id')->where('invoice_id', $invoice->id)],
            'edit_reason' => ['nullable', 'string', 'max:500'],
        ]);

        $newTotal = 0.0;
        foreach ($validated['items'] as $item) {
            $newTotal += round((int) $item['quantity'] * (float) $item['unit_amount'], 2);
        }
        $newTotal = round($newTotal, 2);

        DB::transaction(function () use ($invoice, $validated, $newTotal, $school, $user) {
            $lockedInvoice = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            $lockedInvoice->load(['items.allocations']);
            $existingItems = $lockedInvoice->items->keyBy('id');
            $submittedItemIds = collect($validated['items'])
                ->pluck('id')
                ->filter()
                ->map(fn ($id) => (int) $id)
                ->all();
            $totalPaid = (float) $lockedInvoice->allocations()->sum('amount');

            if ($newTotal + 0.00001 < $totalPaid) {
                throw ValidationException::withMessages([
                    'items' => 'Invoice total cannot be lower than the amount already paid (' . number_format($totalPaid, 2) . ').',
                ]);
            }

            foreach ($existingItems as $existingItem) {
                $itemPaid = (float) $existingItem->allocations->sum('amount');
                $isSubmitted = in_array((int) $existingItem->id, $submittedItemIds, true);
                if (! $isSubmitted && $itemPaid > 0.00001) {
                    throw ValidationException::withMessages([
                        'items' => "The paid item '{$existingItem->description}' cannot be removed.",
                    ]);
                }
            }

            $feeIds = collect($validated['items'])
                ->pluck('fee_structure_id')
                ->filter()
                ->unique()
                ->all();
            $feeStructures = FeeStructure::where('school_id', $school->id)
                ->whereIn('id', $feeIds)
                ->get()
                ->keyBy('id');
            if ($feeStructures->count() !== count($feeIds)) {
                throw ValidationException::withMessages([
                    'items' => 'One or more selected fee structures do not belong to this school.',
                ]);
            }

            $oldItems = $lockedInvoice->items->map(fn (InvoiceItem $item) => [
                'id' => $item->id,
                'fee_structure_id' => $item->fee_structure_id,
                'vote_code' => $item->effective_vote_code,
                'description' => $item->description,
                'category' => $item->category,
                'quantity' => $item->quantity,
                'unit_amount' => (float) $item->unit_amount,
                'line_total' => (float) $item->line_total,
                'paid_amount' => (float) $item->allocations->sum('amount'),
            ])->values()->all();
            $oldTotal = (float) $lockedInvoice->total_amount;
            $oldAcademicYear = (string) $lockedInvoice->academic_year;
            $oldTerm = (string) $lockedInvoice->term;
            $delta = $newTotal - $oldTotal;

            foreach ($validated['items'] as $itemData) {
                $lineTotal = round((int) $itemData['quantity'] * (float) $itemData['unit_amount'], 2);
                $feeStructure = ! empty($itemData['fee_structure_id'])
                    ? $feeStructures->get((int) $itemData['fee_structure_id'])
                    : null;
                $voteCode = $itemData['vote_code'] ?? null;
                if ($voteCode === 'NONE') {
                    $voteCode = null;
                } elseif (! $voteCode) {
                    $voteCode = $feeStructure?->vote_code;
                }

                $itemAttributes = [
                    'fee_structure_id' => $feeStructure?->id,
                    'vote_code' => $voteCode,
                    'description' => $itemData['description'],
                    'category' => $itemData['category'] ?? 'fees',
                    'quantity' => (int) $itemData['quantity'],
                    'unit_amount' => (float) $itemData['unit_amount'],
                    'line_total' => $lineTotal,
                    'project_id' => $feeStructure?->project_id,
                    'cost_center_id' => $feeStructure?->cost_center_id,
                ];

                if (! empty($itemData['id'])) {
                    $item = $existingItems->get((int) $itemData['id']);
                    $itemPaid = (float) $item->allocations->sum('amount');
                    if ($lineTotal + 0.00001 < $itemPaid) {
                        throw ValidationException::withMessages([
                            'items' => "The total for '{$item->description}' cannot be lower than its paid amount (" . number_format($itemPaid, 2) . ').',
                        ]);
                    }
                    $item->update($itemAttributes);
                } else {
                    $lockedInvoice->items()->create($itemAttributes);
                }
            }

            $itemsToRemove = $existingItems->keys()->diff($submittedItemIds)->all();
            if (!empty($itemsToRemove)) {
                $lockedInvoice->items()->whereIn('id', $itemsToRemove)->delete();
            }

            $newBalance = max(0, $newTotal - $totalPaid);
            $newStatus = $newBalance <= 0 ? 'paid' : ($totalPaid > 0 ? 'partial' : 'unpaid');

            $lockedInvoice->update([
                'academic_year' => trim((string) $validated['academic_year']),
                'term' => $validated['term'],
                'issued_at' => $validated['issued_at'],
                'due_date' => $validated['due_date'] ?? null,
                'total_amount' => $newTotal,
                'balance' => $newBalance,
                'status' => $newStatus,
            ]);

            if (abs($delta) >= 0.00001) {
                $entryDate = now()->toDateString();
                $amount = abs($delta);

                if ($delta > 0) {
                    LedgerEntry::create([
                        'school_id' => $lockedInvoice->school_id,
                        'student_id' => $lockedInvoice->student_id,
                        'invoice_id' => $lockedInvoice->id,
                        'entry_date' => $entryDate,
                        'account_code' => 'FEES_RECEIVABLE',
                        'type' => 'debit',
                        'amount' => $amount,
                        'description' => 'Invoice adjustment (increase) for ' . $invoice->number,
                    ]);

                    LedgerEntry::create([
                        'school_id' => $lockedInvoice->school_id,
                        'student_id' => $lockedInvoice->student_id,
                        'invoice_id' => $lockedInvoice->id,
                        'entry_date' => $entryDate,
                        'account_code' => 'FEES_REVENUE',
                        'type' => 'credit',
                        'amount' => $amount,
                        'description' => 'Invoice adjustment (increase) for ' . $invoice->number,
                    ]);
                } else {
                    LedgerEntry::create([
                        'school_id' => $lockedInvoice->school_id,
                        'student_id' => $lockedInvoice->student_id,
                        'invoice_id' => $lockedInvoice->id,
                        'entry_date' => $entryDate,
                        'account_code' => 'FEES_RECEIVABLE',
                        'type' => 'credit',
                        'amount' => $amount,
                        'description' => 'Invoice adjustment (decrease) for ' . $invoice->number,
                    ]);

                    LedgerEntry::create([
                        'school_id' => $lockedInvoice->school_id,
                        'student_id' => $lockedInvoice->student_id,
                        'invoice_id' => $lockedInvoice->id,
                        'entry_date' => $entryDate,
                        'account_code' => 'FEES_REVENUE',
                        'type' => 'debit',
                        'amount' => $amount,
                        'description' => 'Invoice adjustment (decrease) for ' . $invoice->number,
                    ]);
                }
            }

            $newItems = $lockedInvoice->items()->with('allocations')->get()->map(fn (InvoiceItem $item) => [
                'id' => $item->id,
                'fee_structure_id' => $item->fee_structure_id,
                'vote_code' => $item->effective_vote_code,
                'description' => $item->description,
                'category' => $item->category,
                'quantity' => $item->quantity,
                'unit_amount' => (float) $item->unit_amount,
                'line_total' => (float) $item->line_total,
                'paid_amount' => (float) $item->allocations->sum('amount'),
            ])->values()->all();

            AuditLog::create([
                'school_id' => $school->id,
                'user_id' => $user->id,
                'action' => 'update',
                'module' => 'accounting',
                'model_type' => Invoice::class,
                'model_id' => $lockedInvoice->id,
                'description' => "Updated invoice {$lockedInvoice->number}. Reason: " . ($validated['edit_reason'] ?? 'Invoice details updated.'),
                'old_values' => [
                    'academic_year' => $oldAcademicYear,
                    'term' => $oldTerm,
                    'total_amount' => $oldTotal,
                    'items' => $oldItems,
                ],
                'new_values' => [
                    'academic_year' => $lockedInvoice->academic_year,
                    'term' => $lockedInvoice->term,
                    'total_amount' => $newTotal,
                    'items' => $newItems,
                    'reason' => $validated['edit_reason'] ?? 'Invoice details updated.',
                ],
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
            ]);
        });

        $returnTo = $this->sanitizeReturnTo($request->input('return_to'));
        if ($returnTo) {
            return redirect($returnTo)
                ->with('status', "Invoice {$invoice->number} updated successfully.");
        }

        return redirect()
            ->route('admin.invoices.show', $invoice)
            ->with('status', 'Invoice updated successfully.');
    }

    private function protectScholarshipInvoice(Invoice $invoice): void
    {
        if ($invoice->scholarshipApplications()->exists() || $invoice->sponsorClaims()->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['invoice' => 'Invoices with scholarship history are preserved. Use scholarship reversals and a separate correcting invoice or credit note.']);
        }
    }

    public function print(Invoice $invoice)
    {
        $user = Auth::user();
        $school = $this->resolveSchool($user, $invoice);

        if (! $school || $invoice->school_id !== $school->id) {
            abort(403);
        }

        $invoice->load(['school', 'student', 'guardian', 'enrollment', 'items', 'allocations.payment']);

        return view('admin.invoices.print', [
            'school' => $school,
            'invoice' => $invoice,
        ]);
    }
}
