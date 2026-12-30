<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table) {
                if (! Schema::hasColumn('users', 'must_change_password')) {
                    $table->boolean('must_change_password')->default(false)->after('password');
                }
                if (Schema::hasColumn('users', 'phone') && ! Schema::hasIndex('users', 'users_phone_idx')) {
                    $table->index('phone', 'users_phone_idx');
                }
            });
        }

        if (Schema::hasTable('guardians')) {
            Schema::table('guardians', function (Blueprint $table) {
                if (Schema::hasColumn('guardians', 'phone') && ! Schema::hasIndex('guardians', 'guardians_phone_idx')) {
                    $table->index('phone', 'guardians_phone_idx');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table) {
                if (Schema::hasColumn('users', 'must_change_password')) {
                    $table->dropColumn('must_change_password');
                }
                if (Schema::hasIndex('users', 'users_phone_idx')) {
                    $table->dropIndex('users_phone_idx');
                }
            });
        }

        if (Schema::hasTable('guardians')) {
            Schema::table('guardians', function (Blueprint $table) {
                if (Schema::hasIndex('guardians', 'guardians_phone_idx')) {
                    $table->dropIndex('guardians_phone_idx');
                }
            });
        }
    }
};
