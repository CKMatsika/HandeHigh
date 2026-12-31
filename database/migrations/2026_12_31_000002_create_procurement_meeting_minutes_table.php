<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('procurement_meeting_minutes')) {
            Schema::create('procurement_meeting_minutes', function (Blueprint $table) {
                $table->id();
                $table->foreignId('school_id')->constrained()->cascadeOnDelete();
                $table->foreignId('procurement_requisition_id')
                    ->constrained('procurement_requisitions', 'id', 'pmm_requisition_id_fk')
                    ->cascadeOnDelete();
                $table->string('minute_number', 60);
                $table->date('meeting_date');
                $table->string('meeting_title', 255);
                $table->string('chairperson', 150)->nullable();
                $table->text('attendees')->nullable();
                $table->longText('deliberations');
                $table->text('resolution');
                $table->string('assigned_officer', 150)->nullable();
                $table->string('attachment_path', 500)->nullable();
                $table->string('attachment_name', 255)->nullable();
                $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
                $table->timestamps();

                $table->unique(['school_id', 'minute_number'], 'pmm_school_minute_num_unique');
                $table->index(['school_id', 'procurement_requisition_id'], 'pmm_school_req_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('procurement_meeting_minutes');
    }
};
