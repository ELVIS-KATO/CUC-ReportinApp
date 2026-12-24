<?php

namespace App\Services\Translations;

use App\Models\Department;
use App\Models\StructureType;
use App\Models\Translation;
use App\Support\Access;

/**
 * Names of levels, roles, departments and structure types (namespace `term`, L10, L14, L20), read by the app
 * (`GET /i18n/{locale}`) and the server (prints). English is complete: generic defaults in code,
 * department and type names from `departments.name` and `structure_types.name`, each replaced by a saved English override. Other
 * languages hold only saved values; a missing one falls back to English.
 */
final class Terms
{
    public const LEVELS = [
        'zone' => ['Zone', 'Zones'],
        'station' => ['Station', 'Stations'],
        'district' => ['District', 'Districts'],
        'church' => ['Church', 'Churches'],
    ];

    /** @var array<string, array<string, string>> per request (scoped singleton) */
    private array $memo = [];

    /** @return array<string, string> every term key => its English default */
    public static function defaults(int $conferenceId): array
    {
        $out = [];
        foreach (self::LEVELS as $level => [$one, $other]) {
            $out["level.{$level}.one"] = $one;
            $out["level.{$level}.other"] = $other;
        }
        foreach (Access::ROLES as $role => $label) {
            $out["role.{$role}"] = $label;
        }
        foreach (Department::withoutGlobalScope('conference')->where('conference_id', $conferenceId)->orderBy('sort')->orderBy('id')->get(['key', 'name']) as $department) {
            $out["department.{$department->key}"] = $department->name;
        }
        // Church and district types (L20), retired ones too: old records still show them.
        foreach (StructureType::withoutGlobalScope('conference')->where('conference_id', $conferenceId)
            ->orderBy('level')->orderBy('sort')->orderBy('id')->get(['level', 'key', 'name']) as $type) {
            $out["{$type->level}_type.{$type->key}"] = $type->name;
        }

        return $out;
    }

    /** @return array<string, string> saved values of one language */
    public static function saved(int $conferenceId, string $locale): array
    {
        return Translation::withoutGlobalScope('conference')->where('conference_id', $conferenceId)
            ->where('namespace', 'term')->where('locale', $locale)->pluck('value', 'key')->all();
    }

    /** As `GET /i18n/{locale}` sends them: complete for English, saved values only otherwise. */
    public static function forLocale(int $conferenceId, string $locale): array
    {
        if ($locale !== 'en') {
            return self::saved($conferenceId, $locale);
        }
        $defaults = self::defaults($conferenceId);

        return array_merge($defaults, array_intersect_key(self::saved($conferenceId, 'en'), $defaults));
    }

    /** One term in a language, falling back to English (prints, notifications). */
    public static function get(int $conferenceId, string $key, string $locale = 'en'): string
    {
        $self = app(self::class);
        $memoKey = "{$conferenceId}:{$locale}";
        if (! isset($self->memo[$memoKey])) {
            $self->memo[$memoKey] = $locale === 'en'
                ? self::forLocale($conferenceId, 'en')
                : array_merge(self::forLocale($conferenceId, 'en'), array_filter(self::saved($conferenceId, $locale), fn ($v) => $v !== ''));
        }

        return $self->memo[$memoKey][$key] ?? $key;
    }

    public static function forget(): void
    {
        app(self::class)->memo = [];
    }
}
