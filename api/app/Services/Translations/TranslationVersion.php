<?php

namespace App\Services\Translations;

use App\Models\Department;
use App\Models\StructureType;
use App\Models\Translation;
use App\Support\Access;

/**
 * The opaque stamp of a conference's `app` and `term` translations (L12): changes whenever an
 * override is saved or removed, a department or structure type is renamed, added or retired, or the code defaults
 * change. Content-based (a checksum of the rows), so two saves in the same second still change it.
 */
final class TranslationVersion
{
    public static function for(int $conferenceId): string
    {
        $translations = Translation::withoutGlobalScope('conference')->withTrashed()
            ->where('conference_id', $conferenceId)->whereIn('namespace', ['app', 'term'])
            ->selectRaw("count(*) as n, coalesce(sum(crc32(concat(locale, '|', namespace, '|', `key`, '|', value, '|', coalesce(deleted_at, '')))), 0) as c")
            ->first();
        $departments = Department::withoutGlobalScope('conference')->withTrashed()
            ->where('conference_id', $conferenceId)
            ->selectRaw("count(*) as n, coalesce(sum(crc32(concat(`key`, '|', name, '|', coalesce(deleted_at, '')))), 0) as c")
            ->first();

        $types = StructureType::withoutGlobalScope('conference')->withTrashed()
            ->where('conference_id', $conferenceId)
            ->selectRaw("count(*) as n, coalesce(sum(crc32(concat(level, '|', `key`, '|', name, '|', coalesce(deleted_at, '')))), 0) as c")
            ->first();

        return substr(sha1(implode('|', [
            json_encode(Terms::LEVELS), json_encode(Access::ROLES),
            $translations?->n, $translations?->c, $departments?->n, $departments?->c, $types?->n, $types?->c,
        ])), 0, 20);
    }
}
