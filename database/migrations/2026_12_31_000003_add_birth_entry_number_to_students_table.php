<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('students') && ! Schema::hasColumn('students', 'birth_entry_number')) {
            Schema::table('students', function (Blueprint $table) {
                $table->string('birth_entry_number', 60)->nullable()->after('date_of_birth');
                $table->index(['school_id', 'birth_entry_number'], 'students_school_birth_entry_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('students') && Schema::hasColumn('students', 'birth_entry_number')) {
            Schema::table('students', function (Blueprint $table) {
                $table->dropIndex('students_school_birth_entry_idx');
                $table->dropColumn('birth_entry_number');
            });
        }
    }
};
