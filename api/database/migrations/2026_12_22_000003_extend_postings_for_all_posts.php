<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * D24, D31, D38, D40, D63: one postings table for every post (district, church, zone or station,
 * department or office), with dates deciding who holds a post. The database no longer blocks a
 * second active district pastor (D31): the generated column and its unique index go; overlaps are
 * warnings (PostingRules) and the "Postings to fix" list.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('postings', function (Blueprint $table) {
            $table->dropUnique(['active_pastor_district']);
        });
        Schema::table('postings', function (Blueprint $table) {
            $table->dropColumn('active_pastor_district');
        });
        Schema::table('postings', function (Blueprint $table) {
            $table->string('post_type', 16)->default('district')->after('user_id');
            $table->foreignId('district_id')->nullable()->change();
            $table->foreignId('zone_id')->nullable()->after('church_id')->constrained();
            $table->foreignId('department_id')->nullable()->after('zone_id')->constrained();
            $table->foreignId('handover_from_id')->nullable()->after('ends_on')->constrained('postings');
            $table->foreignId('ended_by')->nullable()->after('handover_from_id')->constrained('users');
            $table->string('end_reason', 255)->nullable()->after('ended_by');
            $table->string('legacy_source', 24)->nullable()->after('end_reason');
            $table->unsignedBigInteger('legacy_id')->nullable()->after('legacy_source');
            $table->index(['post_type', 'status']);
        });
        DB::table('postings')->update(['post_type' => 'district']);
    }

    public function down(): void
    {
        Schema::table('postings', function (Blueprint $table) {
            $table->dropIndex(['post_type', 'status']);
            $table->dropConstrainedForeignId('zone_id');
            $table->dropConstrainedForeignId('department_id');
            $table->dropConstrainedForeignId('handover_from_id');
            $table->dropConstrainedForeignId('ended_by');
            $table->dropColumn(['post_type', 'end_reason', 'legacy_source', 'legacy_id']);
        });
        Schema::table('postings', function (Blueprint $table) {
            $table->unsignedBigInteger('active_pastor_district')->nullable()->storedAs(
                "if(position = 'district_pastor' and status = 'active' and deleted_at is null, district_id, null)"
            );
            $table->unique('active_pastor_district');
        });
    }
};
