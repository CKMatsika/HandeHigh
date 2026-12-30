<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('student_register_reconciliations')) {
            return;
        }

        Schema::create('student_register_reconciliations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->string('academic_year', 20);
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();

            $table->string('status', 30)->default('reconciled'); // reconciled | holding
            $table->string('reconciled_grade', 50)->nullable();
            $table->string('reconciled_stream', 80)->nullable();
            $table->timestamp('reconciled_at')->nullable();
            $table->foreignId('reconciled_by')->nullable()->constrained('users')->nullOnDelete();

            // Snapshot prior to moving into the Unreconciled Holding Area
            $table->string('previous_grade', 50)->nullable();
            $table->string('previous_class_name', 100)->nullable();
            $table->unsignedBigInteger('previous_class_id')->nullable();
            $table->string('previous_status', 30)->nullable();
            $table->string('holding_reason', 255)->nullable();
            $table->timestamp('moved_to_holding_at')->nullable();
            $table->foreignId('moved_to_holding_by')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamps();

            $table->unique(['school_id', 'academic_year', 'student_id'], 'srr_school_year_student_unique');
            $table->index(['school_id', 'academic_year', 'status'], 'srr_school_year_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_register_reconciliations');
    }
};
