<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2B (L64): `retired_on` is the one source of truth for whether a church or district is in
 * use; `churches.active` and `districts.status` go (their data was moved by 2026_12_24_100002). The
 * API still sends `active` and `status`, derived from `retired_on`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('churches', function (Blueprint $table) {
            $table->dropColumn('active');
        });
        Schema::table('districts', function (Blueprint $table) {
            $table->dropColumn('status');
        });
    }

    public function down(): void
    {
        Schema::table('churches', function (Blueprint $table) {
            $table->boolean('active')->default(true)->after('type');
        });
        Schema::table('districts', function (Blueprint $table) {
            $table->string('status', 16)->default('active')->after('name');
        });
        // curdate() is the database server's date, not the conference's (ConferenceClock): near
        // midnight a row retired "today" in the conference may come back with the other value. The
        // derived `active` / `status` the API sends are always computed in the conference timezone.
        DB::statement('update churches set active = 0 where retired_on is not null and retired_on <= curdate()');
        DB::statement("update districts set status = 'retired' where retired_on is not null and retired_on <= curdate()");
    }
};
