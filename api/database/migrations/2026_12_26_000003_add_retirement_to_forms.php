<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * D27, D45, L145 (phase 5, M2): a form may be retired from a period start on, on its owner's
 * request. `forms.status` may then be `retired`; versions are never retired one by one, and nothing
 * is deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('forms', function (Blueprint $table) {
            $table->date('retired_from')->nullable()->after('status');
            $table->timestamp('retired_at')->nullable()->after('retired_from');
            $table->foreignId('retired_by')->nullable()->after('retired_at')->constrained('users');
            $table->foreignId('retire_request_id')->nullable()->after('retired_by')->constrained('form_requests');
        });
    }

    public function down(): void
    {
        Schema::table('forms', function (Blueprint $table) {
            $table->dropForeign(['retired_by']);
            $table->dropForeign(['retire_request_id']);
            $table->dropColumn(['retired_from', 'retired_at', 'retired_by', 'retire_request_id']);
        });
    }
};
