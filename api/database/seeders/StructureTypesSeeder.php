<?php

namespace Database\Seeders;

use App\Models\StructureType;
use App\Support\CurrentConference;
use Illuminate\Database\Seeder;

/**
 * The church types a conference starts with (D42, L20), named from the paper Development form, for
 * fresh installs and new conferences; no district types. Additive and idempotent: an existing type
 * (retired or renamed) is never changed. Migration 2026_12_24_100001 keeps its own frozen copy.
 */
class StructureTypesSeeder extends Seeder
{
    public const CHURCH_TYPES = [
        ['key' => 'organised', 'name' => 'Organized church', 'sort' => 1],
        ['key' => 'company', 'name' => 'Company', 'sort' => 2],
        ['key' => 'branch', 'name' => 'Sabbath School branch', 'sort' => 3],
    ];

    public static function forConference(int $conferenceId): void
    {
        app(CurrentConference::class)->within($conferenceId, function () use ($conferenceId) {
            foreach (self::CHURCH_TYPES as $type) {
                StructureType::query()->withTrashed()->firstOrCreate(
                    ['level' => 'church', 'key' => $type['key']],
                    ['conference_id' => $conferenceId, 'name' => $type['name'], 'sort' => $type['sort']],
                );
            }
        });
    }
}
