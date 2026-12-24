<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2B (D29, L19, L57, L62): zones, districts and churches retire on a date instead of being
 * deleted; districts get an optional type; churches get a location and contacts. Churches that were
 * inactive and districts whose status was not `active` are retired from the conference's epoch
 * (the earliest period start, else 2000-01-01), so they stay out of every list as before. The old
 * columns are dropped by the next migration.
 */
return new class extends Migration
{
    private const EPOCH_FALLBACK = '2000-01-01';

    public function up(): void
    {
        Schema::table('zones', function (Blueprint $table) {
            $table->date('retired_on')->nullable()->after('sort');
        });
        Schema::table('districts', function (Blueprint $table) {
            $table->string('type', 16)->nullable()->after('name');
            $table->date('retired_on')->nullable()->after('type');
        });
        Schema::table('churches', function (Blueprint $table) {
            $table->date('retired_on')->nullable()->after('sort');
            $table->string('location', 200)->nullable()->after('retired_on');
            $table->string('contact_name', 120)->nullable()->after('location');
            $table->string('contact_phone', 40)->nullable()->after('contact_name');
            $table->string('contact_email', 191)->nullable()->after('contact_phone');
        });

        $epoch = "coalesce((select min(p.starts_on) from periods p where p.conference_id = %s.conference_id and p.deleted_at is null), '".self::EPOCH_FALLBACK."')";
        if (Schema::hasColumn('churches', 'active')) {
            DB::statement('update churches set retired_on = '.sprintf($epoch, 'churches').' where active = 0');
        }
        if (Schema::hasColumn('districts', 'status')) {
            DB::statement('update districts set retired_on = '.sprintf($epoch, 'districts')." where status <> 'active'");
        }
    }

    public function down(): void
    {
        Schema::table('churches', function (Blueprint $table) {
            $table->dropColumn(['retired_on', 'location', 'contact_name', 'contact_phone', 'contact_email']);
        });
        Schema::table('districts', function (Blueprint $table) {
            $table->dropColumn(['type', 'retired_on']);
        });
        Schema::table('zones', function (Blueprint $table) {
            $table->dropColumn('retired_on');
        });
    }
};
