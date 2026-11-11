<?php

namespace Tests\Feature\Admissions;

use App\Models\AdmissionApplication;
use App\Models\AdmissionApplicationDocument;
use App\Models\AdmissionApplicationEvent;
use App\Models\Account;
use App\Models\AccountMapping;
use App\Models\AccountingPeriod;
use App\Models\Enrollment;
use App\Models\FeeStructure;
use App\Models\Invoice;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdmissionWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_recording_application_keeps_documents_private_and_does_not_create_erp_records(): void
    {
        Storage::fake('local');
        [$school, $user] = $this->schoolAdmin();

        $response = $this->actingAs($user)->post(route('admin.admissions.store'), $this->validApplication([
            'documents' => ['birth_certificate' => UploadedFile::fake()->create('birth.pdf', 20, 'application/pdf')],
            'required_document_types' => ['birth_certificate'],
        ]));

        $application = AdmissionApplication::firstOrFail();
        $response->assertRedirect(route('admin.admissions.show', $application));
        $this->assertSame($school->id, $application->school_id);
        $this->assertSame('submitted', $application->status);
        $this->assertDatabaseCount('students', 0);
        $this->assertDatabaseCount('enrollments', 0);
        $this->assertDatabaseCount('invoices', 0);
        $this->assertDatabaseHas('admission_application_events', ['admission_application_id' => $application->id, 'event' => 'submitted']);

        $document = AdmissionApplicationDocument::firstOrFail();
        Storage::disk('local')->assertExists($document->storage_path);
        $show = $this->actingAs($user)->get(route('admin.admissions.show', $application));
        $show->assertOk();
        $this->actingAs($user)->get(route('admin.admissions.documents.download', ['admissionApplication' => $application->id, 'document' => $document->id]))->assertOk();
        $guest = User::factory()->create(['school_id' => $school->id]);
        $this->actingAs($guest)->get(route('admin.admissions.documents.download', ['admissionApplication' => $application->id, 'document' => $document->id]))->assertForbidden();
    }

    public function test_application_documents_and_review_are_school_scoped(): void
    {
        [$schoolA, $adminA] = $this->schoolAdmin();
        [$schoolB] = $this->schoolAdmin('Second School', 'SECOND');
        $application = AdmissionApplication::create($this->applicationAttributes($schoolB));

        $this->actingAs($adminA)->get(route('admin.admissions.show', $application))->assertNotFound();

        $this->assertDatabaseHas('admission_applications', ['id' => $application->id, 'school_id' => $schoolB->id]);
    }

    public function test_admin_queue_displays_2027_capacity_and_application_review_link(): void
    {
        [$school, $admin] = $this->schoolAdmin();
        $class = SchoolClass::create(['school_id' => $school->id, 'name' => 'Form 1 East', 'grade' => '1', 'academic_year' => '2027', 'capacity' => 30]);
        $application = AdmissionApplication::create($this->applicationAttributes($school));

        $this->actingAs($admin)->get(route('admin.admissions.index'))
            ->assertOk()
            ->assertSee('Form 1 East')
            ->assertSee('0 / 30 places')
            ->assertSee($application->application_number);
    }

    public function test_admissions_migration_preserves_classes_when_capacity_column_already_exists(): void
    {
        [$school] = $this->schoolAdmin();
        $class = SchoolClass::create([
            'school_id' => $school->id, 'name' => 'Existing Form 1 East', 'grade' => '1',
            'academic_year' => '2027', 'capacity' => 28,
        ]);
        Schema::dropIfExists('admission_application_events');
        Schema::dropIfExists('admission_application_documents');
        Schema::dropIfExists('admission_applications');

        $migration = require base_path('database/migrations/2026_11_11_000001_create_admissions_workflow_tables.php');
        $migration->up();

        $application = AdmissionApplication::create($this->applicationAttributes($school));
        Schema::dropIfExists('admission_application_events');
        Schema::dropIfExists('admission_application_documents');
        $migration->up();

        $this->assertTrue(Schema::hasColumn('classes', 'capacity'));
        $this->assertDatabaseHas('classes', ['id' => $class->id, 'school_id' => $school->id, 'capacity' => 28]);
        $this->assertDatabaseHas('admission_applications', ['id' => $application->id, 'school_id' => $school->id]);
        $this->assertTrue(Schema::hasTable('admission_applications'));
        $this->assertTrue(Schema::hasTable('admission_application_documents'));
        $this->assertTrue(Schema::hasTable('admission_application_events'));
    }

    public function test_website_intake_uses_server_document_requirements_and_is_idempotent(): void
    {
        [$school] = $this->schoolAdmin();
        $integrationRole = Role::firstOrCreate(['name' => 'admissions-integration', 'guard_name' => 'web']);
        $submitPermission = Permission::firstOrCreate(['name' => 'admissions.submit', 'guard_name' => 'web']);
        $integrationRole->givePermissionTo($submitPermission);
        $integrationUser = User::factory()->create(['school_id' => $school->id]);
        $integrationUser->assignRole($integrationRole);
        $token = $integrationUser->createToken('admissions-site', ['admissions:submit'])->plainTextToken;
        $payload = $this->validApplication([
            'idempotency_key' => 'website-form-2027-0001',
            'required_document_types' => [], // Client input must not remove server requirements.
        ]);

        $response = $this->withToken($token)->postJson('/api/v1/admissions/applications', $payload)->assertCreated();
        $application = AdmissionApplication::firstOrFail();
        $this->assertSame(['birth_certificate', 'previous_school_report'], $application->required_document_types);
        $this->assertSame('submitted', $application->status);
        $this->assertFalse($application->is_complete);

        $retry = $this->withToken($token)->postJson('/api/v1/admissions/applications', $payload)->assertCreated();
        $this->assertSame($response->json('application_number'), $retry->json('application_number'));
        $this->assertDatabaseCount('admission_applications', 1);
        $this->assertDatabaseCount('students', 0);
    }

    public function test_full_class_blocks_review_for_regular_reviewer_and_records_authorized_override(): void
    {
        [$school, $reviewer] = $this->schoolAdmin();
        $class = SchoolClass::create(['school_id' => $school->id, 'name' => 'Form 1 East', 'grade' => '1', 'academic_year' => '2027', 'capacity' => 1]);
        $occupant = Student::create(['school_id' => $school->id, 'first_name' => 'Current', 'last_name' => 'Student', 'status' => 'active']);
        Enrollment::create([
            'school_id' => $school->id, 'student_id' => $occupant->id, 'class_id' => $class->id,
            'academic_year' => '2027', 'term' => 'First Term', 'grade' => '1', 'class_name' => $class->name,
            'enrollment_date' => now()->toDateString(), 'status' => 'active',
        ]);
        $application = AdmissionApplication::create($this->applicationAttributes($school));

        $blocked = $this->actingAs($reviewer)->post(route('admin.admissions.decision', $application), [
            'status' => 'accepted', 'requested_class_id' => $class->id,
        ]);
        $blocked->assertSessionHasErrors('requested_class_id');
        $this->assertSame('submitted', $application->fresh()->status);

        $reviewer->givePermissionTo(Permission::findByName('admissions.capacity.override'));
        $this->actingAs($reviewer)->post(route('admin.admissions.decision', $application), [
            'status' => 'accepted', 'requested_class_id' => $class->id, 'capacity_override_reason' => 'Approved by headmaster for verified transfer.',
        ])->assertSessionHasNoErrors();

        $this->assertSame('accepted', $application->fresh()->status);
        $this->assertSame('Approved by headmaster for verified transfer.', $application->fresh()->capacity_override_reason);
        $this->assertDatabaseHas('admission_application_events', ['admission_application_id' => $application->id, 'event' => 'status_changed']);
    }

    public function test_form_five_application_cannot_be_accepted_into_form_one_class(): void
    {
        [$school, $admin] = $this->schoolAdmin();
        $class = SchoolClass::create(['school_id' => $school->id, 'name' => 'Form 1 East', 'grade' => '1', 'academic_year' => '2027']);
        $application = AdmissionApplication::create($this->applicationAttributes($school, ['entry_form' => 'Form 5']));

        $this->actingAs($admin)->post(route('admin.admissions.decision', $application), [
            'status' => 'accepted', 'requested_class_id' => $class->id,
        ])->assertSessionHasErrors('requested_class_id');

        $this->assertSame('submitted', $application->fresh()->status);
    }

    public function test_missing_2027_fee_configuration_rolls_back_before_student_conversion(): void
    {
        [$school, $admin] = $this->schoolAdmin();
        $class = SchoolClass::create(['school_id' => $school->id, 'name' => 'Form 1 East', 'grade' => '1', 'academic_year' => '2027']);
        $application = AdmissionApplication::create($this->applicationAttributes($school, [
            'status' => 'accepted', 'requested_class_id' => $class->id,
        ]));

        $this->actingAs($admin)->post(route('admin.admissions.enroll', $application))->assertSessionHasErrors('application');

        $this->assertDatabaseCount('students', 0);
        $this->assertDatabaseCount('enrollments', 0);
        $this->assertDatabaseCount('invoices', 0);
        $this->assertSame('accepted', $application->fresh()->status);
    }

    public function test_accepted_application_creates_student_enrollment_invoice_and_balanced_journal(): void
    {
        [$school, $admin] = $this->schoolAdmin();
        $class = SchoolClass::create(['school_id' => $school->id, 'name' => 'Form 1 East', 'grade' => '1', 'academic_year' => '2027']);
        $application = AdmissionApplication::create($this->applicationAttributes($school, [
            'status' => 'accepted', 'requested_class_id' => $class->id,
        ]));

        $receivable = Account::create([
            'school_id' => $school->id, 'code' => '1201', 'name' => 'Student Fees Receivable',
            'type' => 'asset', 'category' => 'receivable', 'is_active' => true, 'is_postable' => true,
        ]);
        $tuition = Account::create([
            'school_id' => $school->id, 'code' => '5101', 'name' => 'Tuition Revenue',
            'type' => 'revenue', 'category' => 'tuition_revenue', 'is_active' => true, 'is_postable' => true,
        ]);
        AccountMapping::create([
            'school_id' => $school->id, 'mapping_type' => 'control_account',
            'source_key' => 'ACCOUNTS_RECEIVABLE', 'account_id' => $receivable->id, 'is_active' => true,
        ]);
        FeeStructure::create([
            'school_id' => $school->id, 'academic_year' => '2027', 'term' => 'Term 1', 'grade' => '1',
            'category' => 'tuition', 'code' => 'FORM1-TUITION', 'vote_code' => 'TUITION',
            'label' => '2027 Term 1 tuition', 'amount' => 125, 'revenue_account_id' => $tuition->id,
        ]);
        AccountingPeriod::create([
            'school_id' => $school->id, 'name' => 'Admissions posting period', 'period_type' => 'annual',
            'start_date' => now()->startOfYear()->toDateString(), 'end_date' => now()->endOfYear()->toDateString(), 'status' => 'open',
        ]);

        $this->actingAs($admin)->post(route('admin.admissions.enroll', $application))->assertRedirect();

        $application->refresh();
        $this->assertSame('enrolled', $application->status);
        $student = Student::where('school_id', $school->id)->firstOrFail();
        $enrollment = Enrollment::where('school_id', $school->id)->firstOrFail();
        $invoice = Invoice::where('school_id', $school->id)->firstOrFail();
        $this->assertSame($student->id, $enrollment->student_id);
        $this->assertSame($class->id, $enrollment->class_id);
        $this->assertSame(125.0, (float) $invoice->total_amount);
        $this->assertNull($invoice->due_date);
        $batch = \App\Models\JournalBatch::where('school_id', $school->id)->where('source_type', 'invoice')->where('source_id', $invoice->id)->firstOrFail();
        $this->assertSame('posted', $batch->status);
        $this->assertSame(125.0, (float) $batch->debit_total);
        $this->assertSame(125.0, (float) $batch->credit_total);
        $this->assertDatabaseCount('payments', 0);
    }

    private function schoolAdmin(string $name = 'Admissions Test School', string $code = 'ADM-TEST'): array
    {
        $school = School::create(['name' => $name, 'code' => $code]);
        $permissions = collect([
            'admissions.view', 'admissions.create', 'admissions.review', 'admissions.enroll',
            'admissions.capacity.manage', 'admissions.capacity.override',
        ])->map(fn (string $permission) => Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']));
        $reviewerRole = Role::firstOrCreate(['name' => 'school-admin', 'guard_name' => 'web']);
        $reviewerRole->syncPermissions($permissions->reject(fn (Permission $permission) => $permission->name === 'admissions.capacity.override')->all());
        $user = User::factory()->create(['school_id' => $school->id]);
        $user->assignRole($reviewerRole);

        return [$school, $user];
    }

    private function validApplication(array $overrides = []): array
    {
        return array_replace([
            'academic_year' => '2027', 'entry_form' => 'Form 1',
            'student_first_name' => 'Synthetic', 'student_last_name' => 'Applicant',
            'student_date_of_birth' => '2013-03-01', 'student_gender' => 'female',
            'previous_school' => 'Synthetic Primary', 'residency' => 'day',
            'guardian_first_name' => 'Synthetic', 'guardian_last_name' => 'Guardian',
            'guardian_relationship' => 'Parent', 'guardian_phone' => '0770000000', 'guardian_address' => 'Synthetic address',
        ], $overrides);
    }

    private function applicationAttributes(School $school, array $overrides = []): array
    {
        return array_replace($this->validApplication(), [
            'school_id' => $school->id,
            'application_number' => 'ADM-2027-'.$school->code.'-'.uniqid(),
            'status' => 'submitted',
            'required_document_types' => [],
            'submitted_at' => now(),
        ], $overrides);
    }
}
