<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private function addIndexIfPossible(string $tableName, array $columns, string $indexName): void
    {
        if (! Schema::hasTable($tableName) || Schema::hasIndex($tableName, $indexName)) {
            return;
        }

        foreach ($columns as $col) {
            if (! Schema::hasColumn($tableName, $col)) {
                return;
            }
        }

        Schema::table($tableName, function (Blueprint $table) use ($columns, $indexName) {
            $table->index($columns, $indexName);
        });
    }

    private function dropIndexIfPresent(string $tableName, string $indexName): void
    {
        if (Schema::hasTable($tableName) && Schema::hasIndex($tableName, $indexName)) {
            Schema::table($tableName, function (Blueprint $table) use ($indexName) {
                $table->dropIndex($indexName);
            });
        }
    }

    public function up(): void
    {
        $this->addIndexIfPossible('students', ['school_id', 'status', 'last_name', 'first_name'], 'students_school_status_name_idx');
        $this->addIndexIfPossible('enrollments', ['school_id', 'academic_year', 'term', 'status'], 'enrollments_school_period_status_idx');
        $this->addIndexIfPossible('payments', ['school_id', 'student_id', 'paid_at'], 'payments_school_student_paid_idx');
        $this->addIndexIfPossible('payments', ['school_id', 'is_advance', 'advance_balance'], 'payments_school_advance_bal_idx');
        $this->addIndexIfPossible('bank_transactions', ['school_id', 'account_id', 'transaction_type', 'status', 'transaction_date'], 'bank_tx_reconcile_lookup_idx');
        $this->addIndexIfPossible('receipts', ['school_id', 'receipt_date'], 'receipts_school_date_idx');
        $this->addIndexIfPossible('journal_batches', ['school_id', 'status', 'entry_date'], 'journal_batches_school_status_date_idx');
        $this->addIndexIfPossible('journal_entries', ['journal_batch_id', 'account_id'], 'journal_entries_batch_account_idx');
    }

    public function down(): void
    {
        $this->dropIndexIfPresent('students', 'students_school_status_name_idx');
        $this->dropIndexIfPresent('enrollments', 'enrollments_school_period_status_idx');
        $this->dropIndexIfPresent('payments', 'payments_school_student_paid_idx');
        $this->dropIndexIfPresent('payments', 'payments_school_advance_bal_idx');
        $this->dropIndexIfPresent('bank_transactions', 'bank_tx_reconcile_lookup_idx');
        $this->dropIndexIfPresent('receipts', 'receipts_school_date_idx');
        $this->dropIndexIfPresent('journal_batches', 'journal_batches_school_status_date_idx');
        $this->dropIndexIfPresent('journal_entries', 'journal_entries_batch_account_idx');
    }
};
