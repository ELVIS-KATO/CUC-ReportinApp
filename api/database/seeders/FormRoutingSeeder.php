<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Starting routing (owner, Sent to, Seen by, section routing) from database/data/form_routing.json.
 * Idempotent and additive: a form that already has audience rows is never touched, an owner is only
 * set where none exists. Query builder only, so the p1 migration can call it too.
 */
class FormRoutingSeeder extends Seeder
{
    public function run(): void
    {
        foreach (DB::table('conferences')->whereNull('deleted_at')->pluck('id') as $conferenceId) {
            self::apply((int) $conferenceId);
        }
    }

    public static function apply(int $conferenceId): void
    {
        $routing = json_decode((string) file_get_contents(database_path('data/form_routing.json')), true, flags: JSON_THROW_ON_ERROR);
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
}
