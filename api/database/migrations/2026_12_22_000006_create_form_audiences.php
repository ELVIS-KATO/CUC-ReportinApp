<?php

use Database\Seeders\FormRoutingSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * D27, D64, D68, D74: "Sent to" (recipient) and "Seen by" (viewer) per form, optionally per section.
 * Stored as rows, not in the version-pinned definition JSON, because a tick change applies to past
 * reports too. Backfilled from database/data/form_routing.json.
 */
return new class extends Migration
{
    private const OWNED_BY_OFFICES = ['church_monthly', 'district_monthly', 'secretary_stats_q'];

    public function up(): void
    {
        Schema::create('form_audiences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conference_id')->constrained();
            $table->foreignId('form_id')->constrained();
            $table->foreignId('department_id')->nullable()->constrained();
            $table->string('audience', 16)->default('unit');
            $table->string('relation', 16);
            $table->string('section_key', 64)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->timestamps();
            $table->softDeletes();
            $table->unsignedTinyInteger('alive_key')->nullable()->storedAs('if(deleted_at is null, 1, null)');
            $table->unique(['form_id', 'relation', 'audience', 'department_id', 'section_key', 'alive_key'], 'form_audiences_unique');
        });

        foreach (DB::table('conferences')->pluck('id') as $conferenceId) {
            FormRoutingSeeder::apply((int) $conferenceId);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('form_audiences');
        $offices = DB::table('departments')->where('kind', 'office')->pluck('id');
        DB::table('forms')->whereIn('key', self::OWNED_BY_OFFICES)->whereIn('department_id', $offices)->update(['department_id' => null]);
    }
};
