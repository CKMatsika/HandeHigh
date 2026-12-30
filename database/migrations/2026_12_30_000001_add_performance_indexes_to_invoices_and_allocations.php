<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('invoices')) {
            Schema::table('invoices', function (Blueprint $table) {
                if (! Schema::hasIndex('invoices', 'invoices_school_issued_created_idx')) {
                    $table->index(['school_id', 'issued_at', 'created_at'], 'invoices_school_issued_created_idx');
                }
                if (! Schema::hasIndex('invoices', 'invoices_school_status_issued_idx')) {
                    $table->index(['school_id', 'status', 'issued_at'], 'invoices_school_status_issued_idx');
                }
            });
        }

        if (Schema::hasTable('payment_allocations')) {
            Schema::table('payment_allocations', function (Blueprint $table) {
                if (! Schema::hasIndex('payment_allocations', 'payment_allocations_invoice_amount_idx')) {
                    $table->index(['invoice_id', 'amount'], 'payment_allocations_invoice_amount_idx');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('invoices')) {
            Schema::table('invoices', function (Blueprint $table) {
                if (Schema::hasIndex('invoices', 'invoices_school_issued_created_idx')) {
                    $table->dropIndex('invoices_school_issued_created_idx');
                }
                if (Schema::hasIndex('invoices', 'invoices_school_status_issued_idx')) {
                    $table->dropIndex('invoices_school_status_issued_idx');
                }
            });
        }

        if (Schema::hasTable('payment_allocations')) {
            Schema::table('payment_allocations', function (Blueprint $table) {
                if (Schema::hasIndex('payment_allocations', 'payment_allocations_invoice_amount_idx')) {
                    $table->dropIndex('payment_allocations_invoice_amount_idx');
                }
            });
        }
    }
};
