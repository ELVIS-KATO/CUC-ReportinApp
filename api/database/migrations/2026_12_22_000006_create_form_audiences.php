<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * D27, D64, D68, D74: "Sent to" (recipient) and "Seen by" (viewer) per form, optionally per section.
 * Stored as rows, not in the version-pinned definition JSON, because a tick change applies to past
 * reports too. Backfilled from the routing frozen for this migration,
 * database/data/p1/form_routing.2026-12-22.json, so later edits to database/data/form_routing.json
 * (read by FormRoutingSeeder for new installs and new forms) never change what this migration does.
 *
 * The unique key uses a generated non-null audience_key: MySQL treats NULLs as distinct in a unique
 * index, so department_id (null for zone_leaders) and section_key (null for whole-form rows) cannot
 * sit in it directly (see 2026_12_09_200004).
 */
return new class extends Migration
{
    private const OWNED_BY_OFFICES = ['church_monthly', 'district_monthly', 'secretary_stats_q'];

    private const ROUTING_FILE = 'data/p1/form_routing.2026-12-22.json';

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
            $table->string('audience_key', 128)->storedAs("concat(relation, ':', audience, ':', coalesce(department_id, 0), ':', coalesce(section_key, '*'))");
            $table->unique(['form_id', 'audience_key', 'alive_key'], 'form_audiences_unique');
        });

        $routing = json_decode((string) file_get_contents(database_path(self::ROUTING_FILE)), true, flags: JSON_THROW_ON_ERROR);
        foreach (DB::table('conferences')->pluck('id') as $conferenceId) {
            $this->applyRouting((int) $conferenceId, $routing);
        }
    }

    /** The phase 1 routing (owner, Sent to, Seen by, sections) for one conference; additive. */
    private function applyRouting(int $conferenceId, array $routing): void
    {
        $units = DB::table('departments')->where('conference_id', $conferenceId)->whereNull('deleted_at')->pluck('id', 'key');
        foreach ($routing as $formKey => $spec) {
            if (str_starts_with($formKey, '_')) {
                continue;
            }
            $form = DB::table('forms')->where('conference_id', $conferenceId)->where('key', $formKey)->whereNull('deleted_at')->first();
            if (! $form) {
                continue;
            }
            if ($form->department_id === null && isset($spec['owner'], $units[$spec['owner']])) {
                DB::table('forms')->where('id', $form->id)->update(['department_id' => $units[$spec['owner']]]);
            }
            if (DB::table('form_audiences')->where('form_id', $form->id)->exists()) {
                continue;
            }
            foreach (['recipient' => $spec['recipients'] ?? [], 'viewer' => $spec['viewers'] ?? []] as $relation => $rows) {
                foreach ($rows as $row) {
                    $audience = $row['audience'] ?? 'unit';
                    $unitId = $audience === 'unit' ? ($units[$row['unit']] ?? null) : null;
                    if ($audience === 'unit' && $unitId === null) {
                        continue;
                    }
                    foreach ($row['sections'] ?? [null] as $section) {
                        DB::table('form_audiences')->insert([
                            'conference_id' => $conferenceId, 'form_id' => $form->id, 'department_id' => $unitId,
                            'audience' => $audience, 'relation' => $relation, 'section_key' => $section,
                            'created_at' => now(), 'updated_at' => now(),
                        ]);
                    }
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('form_audiences');
        $offices = DB::table('departments')->where('kind', 'office')->pluck('id');
        DB::table('forms')->whereIn('key', self::OWNED_BY_OFFICES)->whereIn('department_id', $offices)->update(['department_id' => null]);
    }
};
