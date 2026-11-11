<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('classes', 'capacity')) {
            Schema::table('classes', function (Blueprint $table) {
                $table->unsignedInteger('capacity')->nullable()->after('term');
            });
        }

        if (! Schema::hasTable('admission_applications')) {
            Schema::create('admission_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('application_number', 50);
            $table->string('idempotency_key', 100)->nullable();
            $table->string('academic_year', 20)->default('2027');
            $table->string('entry_form', 30);
            $table->foreignId('requested_class_id')->nullable()->constrained('classes')->nullOnDelete();
            $table->string('student_first_name');
            $table->string('student_other_names')->nullable();
            $table->string('student_last_name');
            $table->date('student_date_of_birth')->nullable();
            $table->string('student_gender', 20)->nullable();
            $table->string('birth_certificate_number', 100)->nullable();
            $table->string('previous_school')->nullable();
            $table->text('subject_combination')->nullable();
            $table->string('residency', 20)->default('day');
            $table->string('guardian_first_name');
            $table->string('guardian_last_name');
            $table->string('guardian_relationship', 50)->nullable();
            $table->string('guardian_email')->nullable();
            $table->string('guardian_phone', 50);
            $table->string('guardian_alternate_phone', 50)->nullable();
            $table->text('guardian_address')->nullable();
            $table->json('required_document_types')->nullable();
            $table->string('status', 30)->default('submitted');
            $table->text('review_notes')->nullable();
            $table->text('decision_reason')->nullable();
            $table->text('capacity_override_reason')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decision_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('student_id')->nullable()->constrained('students')->nullOnDelete();
            $table->foreignId('enrollment_id')->nullable()->constrained('enrollments')->nullOnDelete();
            $table->foreignId('invoice_id')->nullable()->constrained('invoices')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('decision_at')->nullable();
            $table->timestamp('converted_at')->nullable();
            $table->timestamps();

            $table->unique(['school_id', 'application_number']);
            $table->unique(['school_id', 'idempotency_key']);
            $table->index(['school_id', 'academic_year', 'entry_form', 'status'], 'admission_queue_idx');
            $table->index(['school_id', 'requested_class_id', 'status'], 'admission_capacity_idx');
            });
        }

        if (! Schema::hasTable('admission_application_documents')) {
            Schema::create('admission_application_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('admission_application_id')->constrained()->cascadeOnDelete();
            $table->string('category', 80);
            $table->string('original_name');
            $table->string('storage_disk', 50)->default('local');
            $table->string('storage_path');
            $table->string('mime_type', 150)->nullable();
            $table->unsignedBigInteger('file_size');
            $table->char('sha256', 64);
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['school_id', 'admission_application_id']);
            });
        }

        if (! Schema::hasTable('admission_application_events')) {
            Schema::create('admission_application_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('admission_application_id')->constrained()->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event', 50);
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30)->nullable();
            $table->text('note')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['school_id', 'admission_application_id', 'created_at'], 'admission_events_history_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('admission_application_events');
        Schema::dropIfExists('admission_application_documents');
        Schema::dropIfExists('admission_applications');
        if (Schema::hasColumn('classes', 'capacity')) {
            Schema::table('classes', function (Blueprint $table) {
                $table->dropColumn('capacity');
            });
        }
    }
};
