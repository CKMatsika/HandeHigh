<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\AccountMapping;
use App\Models\AdmissionApplication;
use App\Models\AdmissionApplicationDocument;
use App\Models\AdmissionApplicationEvent;
use App\Models\Enrollment;
use App\Models\FeeStructure;
use App\Models\Guardian;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Services\Admissions\ClassCapacityService;
use App\Services\AccountingService;
use App\Services\Finance\AccountingPeriodService;
use App\Services\Finance\InvoiceFeeSelectionService;
use App\Services\StudentClassMappingService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdmissionApplicationController extends Controller
{
    private const DOCUMENT_CATEGORIES = [
        'birth_certificate', 'previous_school_report', 'guardian_id', 'transfer_letter', 'passport_photo', 'other',
    ];

    public function index(Request $request, ClassCapacityService $capacity)
    {
        $school = $this->school();
        $query = AdmissionApplication::where('school_id', $school->id)
            ->with(['requestedClass', 'documents'])
            ->when($request->filled('academic_year'), fn ($q) => $q->where('academic_year', $request->academic_year))
            ->when($request->filled('entry_form'), fn ($q) => $q->where('entry_form', $request->entry_form))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = trim((string) $request->search);
                $q->where(function ($match) use ($term) {
                    $match->where('application_number', 'like', "%{$term}%")
                        ->orWhere('student_first_name', 'like', "%{$term}%")
                        ->orWhere('student_other_names', 'like', "%{$term}%")
                        ->orWhere('student_last_name', 'like', "%{$term}%")
                        ->orWhere('guardian_phone', 'like', "%{$term}%")
                        ->orWhere('birth_certificate_number', 'like', "%{$term}%");
                });
            });

        $counts = AdmissionApplication::where('school_id', $school->id)
            ->where('academic_year', $request->input('academic_year', '2027'))
            ->select('status', DB::raw('COUNT(*) as total'))
            ->groupBy('status')->pluck('total', 'status');

        $classes = SchoolClass::where('school_id', $school->id)
            ->where('academic_year', $request->input('academic_year', '2027'))
            ->orderBy('grade')->orderBy('name')->get();
        $classes->each(fn (SchoolClass $class) => $class->setAttribute('capacity_snapshot', $capacity->snapshot($class)));

        return view('admin.admissions.index', [
            'applications' => $query->latest('submitted_at')->latest('id')->paginate(20)->withQueryString(),
            'counts' => $counts,
            'classes' => $classes,
            'statuses' => AdmissionApplication::STATUSES,
            'school' => $school,
        ]);
    }

    public function create()
    {
        $school = $this->school();

        return view('admin.admissions.create', [
            'school' => $school,
            'classes' => SchoolClass::where('school_id', $school->id)->where('academic_year', '2027')->orderBy('grade')->orderBy('name')->get(),
            'documentCategories' => self::DOCUMENT_CATEGORIES,
        ]);
    }

    public function store(Request $request)
    {
        $school = $this->school();
        $application = $this->createApplication($request, $school);

        return redirect()->route('admin.admissions.show', $application)
            ->with('success', 'Application received and added to the 2027 admissions review queue.');
    }

    /** Secure server-to-server intake endpoint for the school website. */
    public function submit(Request $request)
    {
        // Public website submissions cannot weaken the school's document checklist.
        $request->validate(['idempotency_key' => ['required', 'string', 'max:100']]);
        $request->merge(['required_document_types' => config('admissions.required_document_types', ['birth_certificate', 'previous_school_report'])]);
        $application = $this->createApplication($request, $this->school());

        return response()->json([
            'application_number' => $application->application_number,
            'status' => $application->status,
            'submitted_at' => $application->submitted_at?->toISOString(),
            'message' => 'Application received for school review.',
        ], 201);
    }

    public function show(AdmissionApplication $admissionApplication, ClassCapacityService $capacity)
    {
        $application = $this->scopedApplication($admissionApplication);
        $application->load(['requestedClass', 'documents', 'events.actor', 'student', 'enrollment', 'invoice']);
        $classes = SchoolClass::where('school_id', $application->school_id)
            ->where('academic_year', $application->academic_year)
            ->orderBy('grade')->orderBy('name')->get();
        $classes->each(fn (SchoolClass $class) => $class->setAttribute('capacity_snapshot', $capacity->snapshot($class, $application->id)));

        return view('admin.admissions.show', [
            'application' => $application,
            'classes' => $classes,
            'school' => $this->school(),
            'documentCategories' => self::DOCUMENT_CATEGORIES,
        ]);
    }

    public function decide(Request $request, AdmissionApplication $admissionApplication, ClassCapacityService $capacity)
    {
        $school = $this->school();
        $application = $this->scopedApplication($admissionApplication);
        if (in_array($application->status, ['enrolled', 'withdrawn'], true)) {
            return back()->withErrors(['status' => 'This application is already enrolled or withdrawn and cannot be re-decided.']);
        }

        $validated = $request->validate([
            'status' => ['required', Rule::in(['incomplete', 'under_review', 'waitlisted', 'accepted', 'rejected', 'withdrawn'])],
            'requested_class_id' => ['nullable', 'integer', Rule::exists('classes', 'id')->where('school_id', $school->id)->where('academic_year', $application->academic_year)],
            'decision_reason' => ['nullable', 'string', 'max:2000'],
            'review_notes' => ['nullable', 'string', 'max:5000'],
            'capacity_override_reason' => ['nullable', 'string', 'max:2000'],
            'required_document_types' => ['nullable', 'array'],
            'required_document_types.*' => ['string', Rule::in(self::DOCUMENT_CATEGORIES)],
        ]);

        if (in_array($validated['status'], ['rejected', 'waitlisted', 'incomplete'], true) && blank($validated['decision_reason'] ?? null)) {
            throw ValidationException::withMessages(['decision_reason' => 'Enter a reason for placing this application on hold or rejecting it.']);
        }

        if ($validated['status'] === 'accepted' && blank($validated['requested_class_id'] ?? null)) {
            throw ValidationException::withMessages(['requested_class_id' => 'Assign a 2027 class or stream before accepting this application.']);
        }

        DB::transaction(function () use ($validated, $application, $school, $capacity) {
            $lockedApplication = AdmissionApplication::where('school_id', $school->id)->lockForUpdate()->findOrFail($application->id);
            $fromStatus = $lockedApplication->status;
            $class = null;
            $snapshot = null;

            if ($validated['status'] === 'accepted') {
                $lockedApplication->load('documents');
                if (! $lockedApplication->is_complete) {
                    throw ValidationException::withMessages(['status' => 'Complete the required application fields and upload all required documents before acceptance.']);
                }

                $class = SchoolClass::where('school_id', $school->id)
                    ->where('academic_year', $lockedApplication->academic_year)
                    ->lockForUpdate()->findOrFail($validated['requested_class_id']);
                $this->assertClassMatchesEntryForm($lockedApplication, $class);
                $snapshot = $capacity->snapshot($class, $lockedApplication->id);
                if ($snapshot['full'] && ! $this->canOverrideCapacity()) {
                    throw ValidationException::withMessages(['requested_class_id' => 'This class is full. Place the applicant on the waiting list or ask an authorized administrator to approve an override.']);
                }
                if ($snapshot['full'] && blank($validated['capacity_override_reason'] ?? null)) {
                    throw ValidationException::withMessages(['capacity_override_reason' => 'A reason is required when accepting above the configured class capacity.']);
                }
            }

            $lockedApplication->update([
                'status' => $validated['status'],
                'requested_class_id' => $validated['requested_class_id'] ?? $lockedApplication->requested_class_id,
                'review_notes' => $validated['review_notes'] ?? $lockedApplication->review_notes,
                'required_document_types' => $validated['required_document_types'] ?? $lockedApplication->required_document_types,
                'decision_reason' => $validated['decision_reason'] ?? null,
                'capacity_override_reason' => ($snapshot['full'] ?? false) ? $validated['capacity_override_reason'] : null,
                'reviewed_by' => Auth::id(),
                'decision_by' => in_array($validated['status'], ['accepted', 'rejected', 'waitlisted'], true) ? Auth::id() : $lockedApplication->decision_by,
                'decision_at' => in_array($validated['status'], ['accepted', 'rejected', 'waitlisted'], true) ? now() : $lockedApplication->decision_at,
            ]);

            $this->event($lockedApplication, 'status_changed', $fromStatus, $lockedApplication->status,
                $validated['decision_reason'] ?? $validated['review_notes'] ?? null,
                ['class_id' => $class?->id, 'capacity' => $snapshot, 'override' => (bool) ($snapshot['full'] ?? false)]);
        });

        return back()->with('success', 'Application review status saved.');
    }

    public function enroll(AdmissionApplication $admissionApplication, Request $request, ClassCapacityService $capacity)
    {
        $school = $this->school();
        $application = $this->scopedApplication($admissionApplication);
        $validated = $request->validate([
            'capacity_override_reason' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            $student = DB::transaction(function () use ($application, $school, $capacity, $validated) {
                $application = AdmissionApplication::where('school_id', $school->id)->lockForUpdate()->findOrFail($application->id);
                // Serialize identity checks and conversion so two applications for
                // the same new student cannot race into duplicate Student rows.
                School::whereKey($school->id)->lockForUpdate()->firstOrFail();
                if ($application->status === 'enrolled' && $application->student_id) {
                    return Student::where('school_id', $school->id)->findOrFail($application->student_id);
                }
                if ($application->status !== 'accepted' || ! $application->requested_class_id) {
                    throw ValidationException::withMessages(['application' => 'Only an accepted application with an assigned class can be converted.']);
                }

                $class = SchoolClass::where('school_id', $school->id)
                    ->where('academic_year', $application->academic_year)
                    ->lockForUpdate()->findOrFail($application->requested_class_id);
                $snapshot = $capacity->snapshot($class, $application->id);
                if ($snapshot['full'] && ! $this->canOverrideCapacity()) {
                    throw ValidationException::withMessages(['application' => 'The class capacity changed after acceptance. An authorized capacity override is required to complete this enrollment.']);
                }
                if ($snapshot['full'] && blank($validated['capacity_override_reason'] ?? null) && blank($application->capacity_override_reason)) {
                    throw ValidationException::withMessages(['capacity_override_reason' => 'A reason is required to complete this enrollment above class capacity.']);
                }

                $duplicate = $this->possibleExistingStudent($application);
                if ($duplicate) {
                    throw ValidationException::withMessages(['application' => "Possible existing student match: {$duplicate->full_name} (ERP student #{$duplicate->id}). Review Student Management before converting this application."]);
                }

                $feeStructures = FeeStructure::where('school_id', $school->id)
                    ->where('academic_year', $application->academic_year)
                    ->whereIn('term', ['Term 1', 'First Term', '1', 'Term1'])
                    ->get();
                $classMapping = app(StudentClassMappingService::class);
                $gradeAliases = $classMapping->gradeAliasesForSchool($school->id, $class->grade);
                $feeStructures = $feeStructures->filter(fn (FeeStructure $fee) => blank($fee->grade)
                    || count(array_intersect($classMapping->gradeAliases($fee->grade), $gradeAliases)) > 0)->values();
                $isBoarding = $application->residency === 'boarding';
                $selectedFees = app(InvoiceFeeSelectionService::class)->select(
                    $feeStructures, $class->grade, $isBoarding, false, false,
                    studentClassName: $class->name,
                );
                if ($selectedFees->isEmpty()) {
                    throw ValidationException::withMessages(['application' => 'No applicable 2027 Term 1 fee structures are configured for this class and residency. Configure the approved fees before converting this accepted application.']);
                }

                $this->assertInvoicePostingReady($school, $selectedFees);
                $periods = app(AccountingPeriodService::class);
                $postingDate = now()->toDateString();
                if (! $periods->getPeriodForDate($postingDate, $school->id)) {
                    throw ValidationException::withMessages(['application' => 'Create and open an accounting period covering the invoice date before converting this application.']);
                }
                $periods->assertPeriodOpen($postingDate, $school->id, 'post admissions invoice');

                $guardian = $this->findOrCreateGuardian($application, $school);
                $student = Student::create([
                    'school_id' => $school->id,
                    'first_name' => $application->student_first_name,
                    'other_names' => $application->student_other_names,
                    'last_name' => $application->student_last_name,
                    'gender' => $application->student_gender,
                    'date_of_birth' => $application->student_date_of_birth,
                    'grade' => $class->grade,
                    'class_name' => $class->name,
                    'is_boarding' => $isBoarding,
                    'has_transport' => false,
                    'funding_status' => 'regular',
                    'status' => 'active',
                ]);
                $student->update(['admission_number' => 'ADM-2027-'.$school->code.'-'.$student->id]);
                $guardian->students()->syncWithoutDetaching([$student->id => [
                    'relationship' => $application->guardian_relationship,
                    'is_primary' => true,
                ]]);

                $enrollment = Enrollment::create([
                    'school_id' => $school->id,
                    'student_id' => $student->id,
                    'class_id' => $class->id,
                    'academic_year' => $application->academic_year,
                    'term' => 'First Term',
                    'grade' => $class->grade,
                    'class_name' => $class->name,
                    'is_boarding' => $isBoarding,
                    'student_type' => $isBoarding ? 'boarding' : 'day',
                    'has_transport' => false,
                    'enrollment_date' => now()->toDateString(),
                    'status' => 'active',
                ]);

                $invoiceTotal = round((float) $selectedFees->sum(fn (FeeStructure $fee) => (float) $fee->amount), 2);
                $invoice = Invoice::create([
                    'school_id' => $school->id,
                    'student_id' => $student->id,
                    'guardian_id' => $guardian->id,
                    'enrollment_id' => $enrollment->id,
                    'number' => 'INV-'.$school->code.'-ADM-'.$application->id,
                    'type' => 'fees',
                    'academic_year' => $application->academic_year,
                    'term' => 'First Term',
                    'issued_at' => now()->toDateString(),
                    // The ERP has no admissions-specific due-date policy. Leave it unset
                    // rather than inventing one; finance can apply the approved schedule.
                    'due_date' => null,
                    'status' => 'unpaid',
                    'total_amount' => $invoiceTotal,
                    'balance' => $invoiceTotal,
                ]);

                foreach ($selectedFees as $fee) {
                    InvoiceItem::create([
                        'school_id' => $school->id,
                        'invoice_id' => $invoice->id,
                        'fee_structure_id' => $fee->id,
                        'vote_code' => $fee->vote_code,
                        'description' => $fee->label,
                        'category' => $fee->category,
                        'quantity' => 1,
                        'unit_amount' => $fee->amount,
                        'line_total' => $fee->amount,
                        'project_id' => $fee->project_id,
                        'cost_center_id' => $fee->cost_center_id,
                    ]);
                }
                app(AccountingService::class)->postInvoice($invoice);

                $application->update([
                    'status' => 'enrolled',
                    'student_id' => $student->id,
                    'enrollment_id' => $enrollment->id,
                    'invoice_id' => $invoice->id,
                    'converted_at' => now(),
                    'capacity_override_reason' => $validated['capacity_override_reason'] ?? $application->capacity_override_reason,
                ]);
                $this->event($application, 'converted_to_student', 'accepted', 'enrolled',
                    $validated['capacity_override_reason'] ?? null,
                    ['student_id' => $student->id, 'enrollment_id' => $enrollment->id, 'invoice_id' => $invoice->id, 'invoice_total' => $invoiceTotal, 'capacity' => $snapshot]);

                return $student;
            });
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            report($exception);
            return back()->withErrors(['application' => 'Conversion was rolled back. Check 2027 fee setup, account mappings and open accounting period, then retry. No student, enrollment or invoice was committed.']);
        }

        return redirect()->route('admin.students.show', $student)
            ->with('success', 'Application converted. Student, 2027 enrollment and invoice were created through the existing accounting workflow.');
    }

    public function downloadDocument(AdmissionApplication $admissionApplication, AdmissionApplicationDocument $document)
    {
        $application = $this->scopedApplication($admissionApplication);
        abort_unless((int) $document->school_id === (int) $application->school_id && (int) $document->admission_application_id === (int) $application->id, 404);
        abort_unless(Storage::disk($document->storage_disk)->exists($document->storage_path), 404);

        return Storage::disk($document->storage_disk)->download($document->storage_path, $document->original_name);
    }

    public function uploadDocument(Request $request, AdmissionApplication $admissionApplication)
    {
        $application = $this->scopedApplication($admissionApplication);
        $validated = $request->validate([
            'category' => ['required', Rule::in(self::DOCUMENT_CATEGORIES)],
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,doc,docx', 'max:10240'],
        ]);
        $file = $validated['file'];
        $version = ((int) $application->documents()->where('category', $validated['category'])->max('version')) + 1;
        $path = $file->store("admissions/{$application->school_id}/{$application->application_number}", 'local');

        $document = $application->documents()->create([
            'school_id' => $application->school_id,
            'category' => $validated['category'],
            'original_name' => $file->getClientOriginalName(),
            'storage_disk' => 'local',
            'storage_path' => $path,
            'mime_type' => $file->getMimeType(),
            'file_size' => $file->getSize(),
            'sha256' => hash_file('sha256', $file->getRealPath()),
            'version' => $version,
            'uploaded_by' => Auth::id(),
        ]);
        $this->event($application, 'document_uploaded', $application->status, $application->status,
            'Private document added: '.str($validated['category'])->replace('_', ' '),
            ['document_id' => $document->id, 'category' => $document->category, 'version' => $version]);

        return back()->with('success', 'Document uploaded privately. The previous version, if any, remains in the application history.');
    }

    private function createApplication(Request $request, School $school): AdmissionApplication
    {
        $validated = $request->validate([
            'idempotency_key' => ['nullable', 'string', 'max:100'],
            'academic_year' => ['required', 'string', 'in:2027'],
            'entry_form' => ['required', Rule::in(['Form 1', 'Form 5'])],
            'requested_class_id' => ['nullable', 'integer', Rule::exists('classes', 'id')->where('school_id', $school->id)->where('academic_year', '2027')],
            'student_first_name' => ['required', 'string', 'max:255'],
            'student_other_names' => ['nullable', 'string', 'max:255'],
            'student_last_name' => ['required', 'string', 'max:255'],
            'student_date_of_birth' => ['required', 'date', 'before:today'],
            'student_gender' => ['required', Rule::in(['male', 'female'])],
            'birth_certificate_number' => ['nullable', 'string', 'max:100'],
            'previous_school' => ['required', 'string', 'max:255'],
            'subject_combination' => ['nullable', 'string', 'max:2000'],
            'residency' => ['required', Rule::in(['day', 'boarding'])],
            'guardian_first_name' => ['required', 'string', 'max:255'],
            'guardian_last_name' => ['required', 'string', 'max:255'],
            'guardian_relationship' => ['required', 'string', 'max:50'],
            'guardian_email' => ['nullable', 'email', 'max:255'],
            'guardian_phone' => ['required', 'string', 'max:50'],
            'guardian_alternate_phone' => ['nullable', 'string', 'max:50'],
            'guardian_address' => ['required', 'string', 'max:2000'],
            'required_document_types' => ['nullable', 'array'],
            'required_document_types.*' => ['string', Rule::in(self::DOCUMENT_CATEGORIES)],
            'documents' => ['nullable', 'array'],
            'documents.*' => ['file', 'mimes:pdf,jpg,jpeg,png,doc,docx', 'max:10240'],
        ]);

        foreach (array_keys($request->file('documents', [])) as $category) {
            if (! in_array($category, self::DOCUMENT_CATEGORIES, true)) {
                throw ValidationException::withMessages(['documents' => 'An unsupported attachment category was submitted.']);
            }
        }

        if ($validated['entry_form'] === 'Form 5' && blank($validated['subject_combination'] ?? null)) {
            throw ValidationException::withMessages(['subject_combination' => 'Enter the proposed Form 5 subject combination or write “To be confirmed”.']);
        }

        if (! empty($validated['idempotency_key'])) {
            $existing = AdmissionApplication::where('school_id', $school->id)->where('idempotency_key', $validated['idempotency_key'])->first();
            if ($existing) {
                return $existing;
            }
        }

        $application = DB::transaction(function () use ($validated, $request, $school) {
            $application = AdmissionApplication::create([
                ...collect($validated)->except(['documents'])->all(),
                'school_id' => $school->id,
                'application_number' => $this->newApplicationNumber($school),
                'required_document_types' => array_values(array_unique($validated['required_document_types'] ?? [])),
                'status' => 'submitted',
                'submitted_at' => now(),
            ]);

            foreach ($request->file('documents', []) as $category => $file) {
                $path = $file->store("admissions/{$school->id}/{$application->application_number}", 'local');
                $application->documents()->create([
                    'school_id' => $school->id,
                    'category' => $category,
                    'original_name' => $file->getClientOriginalName(),
                    'storage_disk' => 'local',
                    'storage_path' => $path,
                    'mime_type' => $file->getMimeType(),
                    'file_size' => $file->getSize(),
                    'sha256' => hash_file('sha256', $file->getRealPath()),
                    'version' => 1,
                    'uploaded_by' => Auth::id(),
                ]);
            }

            $this->event($application, 'submitted', null, $application->status, 'Application received in ERP.');

            return $application;
        });

        return $application;
    }

    private function assertInvoicePostingReady(School $school, $fees): void
    {
        $receivable = AccountMapping::query()->where('school_id', $school->id)
            ->where('mapping_type', 'control_account')->whereRaw('UPPER(source_key) = ?', ['ACCOUNTS_RECEIVABLE'])
            ->where('is_active', true)->with('account')->first()?->account;
        if (! $receivable || ! $receivable->is_active || ! $receivable->is_postable) {
            throw ValidationException::withMessages(['application' => 'A valid active postable ACCOUNTS_RECEIVABLE mapping is required before invoice posting.']);
        }

        foreach ($fees as $fee) {
            $account = $fee->revenue_account_id
                ? Account::where('school_id', $school->id)->whereKey($fee->revenue_account_id)->first()
                : null;
            if (! $account && filled($fee->vote_code)) {
                $account = AccountMapping::query()->where('school_id', $school->id)
                    ->where('mapping_type', 'fee_vote')->whereRaw('UPPER(source_key) = ?', [strtoupper($fee->vote_code)])
                    ->where('is_active', true)->with('account')->first()?->account;
            }
            if (! $account || (int) $account->school_id !== (int) $school->id || ! $account->is_active || ! $account->is_postable) {
                throw ValidationException::withMessages(['application' => "A valid active postable revenue mapping is required for fee vote {$fee->vote_code}. No invoice has been posted."]);
            }
        }
    }

    private function findOrCreateGuardian(AdmissionApplication $application, School $school): Guardian
    {
        $guardianQuery = Guardian::where('school_id', $school->id);
        $identity = false;
        if (filled($application->guardian_email)) {
            $guardianQuery->whereRaw('LOWER(email) = ?', [mb_strtolower($application->guardian_email)]);
            $identity = true;
        } elseif (filled($application->guardian_phone)) {
            $guardianQuery->where('phone', $application->guardian_phone);
            $identity = true;
        }
        $guardian = $identity ? $guardianQuery->first() : null;

        return $guardian ?? Guardian::create([
            'school_id' => $school->id,
            'first_name' => $application->guardian_first_name,
            'last_name' => $application->guardian_last_name,
            'email' => $application->guardian_email,
            'phone' => $application->guardian_phone,
            'address' => $application->guardian_address,
        ]);
    }

    private function possibleExistingStudent(AdmissionApplication $application): ?Student
    {
        return Student::where('school_id', $application->school_id)
            ->where(function (Builder $query) use ($application) {
                $query->where(function (Builder $identity) use ($application) {
                    $identity->whereRaw('LOWER(TRIM(first_name)) = ?', [mb_strtolower(trim($application->student_first_name))])
                        ->whereRaw('LOWER(TRIM(last_name)) = ?', [mb_strtolower(trim($application->student_last_name))])
                        ->whereDate('date_of_birth', $application->student_date_of_birth);
                });

                if (filled($application->birth_certificate_number)) {
                    $query->orWhereRaw('LOWER(TRIM(admission_number)) = ?', [mb_strtolower(trim($application->birth_certificate_number))])
                        ->orWhereRaw('LOWER(TRIM(registration_number)) = ?', [mb_strtolower(trim($application->birth_certificate_number))]);
                }
            })
            ->first();
    }

    private function assertClassMatchesEntryForm(AdmissionApplication $application, SchoolClass $class): void
    {
        $expectedGrade = $application->entry_form === 'Form 1' ? '1' : '5';
        $mapping = app(StudentClassMappingService::class);
        $expectedAliases = $mapping->gradeAliasesForSchool($class->school_id, $expectedGrade);
        $classAliases = $mapping->gradeAliasesForSchool($class->school_id, $class->grade);

        if (count(array_intersect($expectedAliases, $classAliases)) === 0) {
            throw ValidationException::withMessages([
                'requested_class_id' => "{$application->entry_form} applications can only be assigned to a matching grade/form class.",
            ]);
        }
    }

    private function canOverrideCapacity(): bool
    {
        $user = Auth::user();

        return $user && $user->can('admissions.capacity.override');
    }

    private function newApplicationNumber(School $school): string
    {
        do {
            $reference = 'ADM-2027-'.$school->code.'-'.Str::upper(Str::random(8));
        } while (AdmissionApplication::where('school_id', $school->id)->where('application_number', $reference)->exists());

        return $reference;
    }

    private function event(AdmissionApplication $application, string $event, ?string $from, ?string $to, ?string $note = null, array $metadata = []): void
    {
        AdmissionApplicationEvent::create([
            'school_id' => $application->school_id,
            'admission_application_id' => $application->id,
            'actor_id' => Auth::id(),
            'event' => $event,
            'from_status' => $from,
            'to_status' => $to,
            'note' => $note,
            'metadata' => $metadata ?: null,
            'created_at' => now(),
        ]);
    }

    private function school(): School
    {
        $school = Auth::user()?->school;
        abort_unless($school, 403, 'No school context is available.');

        return $school;
    }

    private function scopedApplication(AdmissionApplication $application): AdmissionApplication
    {
        abort_unless((int) $application->school_id === (int) $this->school()->id, 404);

        return $application;
    }
}
