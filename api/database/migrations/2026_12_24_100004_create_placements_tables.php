<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2B (D29, L17, L18): dated placements. A church's district and a district's zone are kept per
 * date range (`from_date` inclusive, `to_date` exclusive or null), so a move applies from a chosen
 * date and a period lists the structure valid on its start. Every existing church and district gets
 * one open placement from the conference's epoch (the earliest period start, else 2000-01-01);
 * `churches.district_id` and `districts.zone_id` stay as the placement in force today.
 */
return new class extends Migration
{
    private const EPOCH_FALLBACK = '2000-01-01';

    public function up(): void
    {
        Schema::create('church_placements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conference_id')->constrained();
            $table->foreignId('church_id')->constrained()->cascadeOnDelete();
            $table->foreignId('district_id')->constrained();
            $table->date('from_date');
            $table->date('to_date')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['conference_id', 'church_id', 'from_date'], 'church_placements_lookup_index');
            $table->index(['district_id', 'from_date'], 'church_placements_district_index');
        });

        Schema::create('district_placements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conference_id')->constrained();
            $table->foreignId('district_id')->constrained()->cascadeOnDelete();
            $table->foreignId('zone_id')->constrained();
            $table->date('from_date');
            $table->date('to_date')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['conference_id', 'district_id', 'from_date'], 'district_placements_lookup_index');
            $table->index(['zone_id', 'from_date'], 'district_placements_zone_index');
        });

        $epoch = "coalesce((select min(p.starts_on) from periods p where p.conference_id = %s.conference_id and p.deleted_at is null), '".self::EPOCH_FALLBACK."')";
        DB::statement('insert into church_placements (conference_id, church_id, district_id, from_date, created_at, updated_at) '
            .'select churches.conference_id, churches.id, churches.district_id, '.sprintf($epoch, 'churches').', now(), now() from churches');
        DB::statement('insert into district_placements (conference_id, district_id, zone_id, from_date, created_at, updated_at) '
            .'select districts.conference_id, districts.id, districts.zone_id, '.sprintf($epoch, 'districts').', now(), now() from districts');
    }

    public function down(): void
    {
        Schema::dropIfExists('district_placements');
        Schema::dropIfExists('church_placements');
    }
};
