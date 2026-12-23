<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** D64: a recipient may waive a report for any subject (district, zone or church), not only district months. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('period_waivers', function (Blueprint $table) {
            $table->index('district_id', 'period_waivers_district_index');
        });
        Schema::table('period_waivers', function (Blueprint $table) {
            $table->dropUnique('waivers_unique');
        });
        Schema::table('period_waivers', function (Blueprint $table) {
            $table->string('subject_type', 16)->default('district')->after('conference_id');
            $table->foreignId('district_id')->nullable()->change();
            $table->foreignId('zone_id')->nullable()->after('district_id')->constrained();
            $table->foreignId('church_id')->nullable()->after('zone_id')->constrained();
            $table->string('subject_key', 64)->after('church_id')->storedAs(
                "concat(subject_type, ':', case subject_type when 'church' then church_id when 'district' then district_id else zone_id end)"
            );
            $table->unique(['form_id', 'period_id', 'subject_key', 'alive_key'], 'waivers_subject_unique');
        });
    }

    public function down(): void
    {
        Schema::table('period_waivers', function (Blueprint $table) {
            $table->dropUnique('waivers_subject_unique');
            $table->dropColumn('subject_key');
        });
        Schema::table('period_waivers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('zone_id');
            $table->dropConstrainedForeignId('church_id');
            $table->dropColumn('subject_type');
            $table->unique(['district_id', 'form_id', 'period_id', 'alive_key'], 'waivers_unique');
        });
        Schema::table('period_waivers', function (Blueprint $table) {
            $table->dropIndex('period_waivers_district_index');
        });
    }
};
