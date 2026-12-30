<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Final finish (D97 P53, L341.7, L342.1): the Executive Treasurer approves an auditor's "Audited"
 * mark, or returns it with a reason. A mark is `awaiting` until she acts; `approved` is final; a
 * `returned` mark is soft-deleted (kept for the record), which lifts its lock, since every lock
 * reads the live marks. Marks made before this migration wait for her too (B27).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('audited_periods', function (Blueprint $table) {
            $table->string('status', 10)->default('awaiting')->after('note');
            $table->foreignId('approved_by')->nullable()->after('status')->constrained('users');
            $table->timestamp('approved_at')->nullable()->after('approved_by');
            $table->string('approve_note', 1000)->nullable()->after('approved_at');
            $table->foreignId('returned_by')->nullable()->after('approve_note')->constrained('users');
            $table->timestamp('returned_at')->nullable()->after('returned_by');
            $table->string('return_reason', 1000)->nullable()->after('returned_at');
            $table->index(['conference_id', 'status'], 'audited_periods_status_index');
        });
    }

    public function down(): void
    {
        Schema::table('audited_periods', function (Blueprint $table) {
            $table->dropIndex('audited_periods_status_index');
            $table->dropConstrainedForeignId('approved_by');
            $table->dropConstrainedForeignId('returned_by');
            $table->dropColumn(['status', 'approved_at', 'approve_note', 'returned_at', 'return_reason']);
        });
    }
};
