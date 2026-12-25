<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * D45, L141, L147, L148 (phase 5, M1): a version is a draft, in review (frozen, awaiting the owner)
 * or published. `published_at` stays the source of truth for the existing reads; `state` adds the
 * review step. `staged_settings` holds ticks and Home statistics staged on an unpublished version,
 * applied when the owner approves it. Backfill: published rows (soft-deleted included) become
 * `published`; no definition or checksum is touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('form_versions', function (Blueprint $table) {
            $table->string('state', 12)->default('draft')->after('published_at');
            $table->timestamp('submitted_at')->nullable()->after('state');
            $table->foreignId('submitted_by')->nullable()->after('submitted_at')->constrained('users');
            $table->foreignId('request_id')->nullable()->after('submitted_by')->constrained('form_requests');
            $table->json('staged_settings')->nullable()->after('request_id');
            $table->index(['form_id', 'state']);
        });

        DB::table('form_versions')->whereNotNull('published_at')->update(['state' => 'published']);
    }

    public function down(): void
    {
        Schema::table('form_versions', function (Blueprint $table) {
            $table->dropIndex(['form_id', 'state']);
            $table->dropForeign(['submitted_by']);
            $table->dropForeign(['request_id']);
            $table->dropColumn(['state', 'submitted_at', 'submitted_by', 'request_id', 'staged_settings']);
        });
    }
};
