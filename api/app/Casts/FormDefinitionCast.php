<?php

namespace App\Casts;

use App\Forms\DefinitionUpgrader;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * `form_versions.definition`: stored as written (a v1 row is never rewritten, D45) and read as
 * schema v2 through DefinitionUpgrader (L106), so every reader of `$version->definition` (engine,
 * checks, prints, the API responses to the app) sees one shape.
 *
 * The cast returns a plain array, which Eloquent does not cache or write back: reading a v1 row
 * never marks the attribute dirty.
 *
 * @implements CastsAttributes<array<string, mixed>|null, array<string, mixed>|null>
 */
final class FormDefinitionCast implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?array
    {
        if ($value === null) {
            return null;
        }
        $decoded = is_array($value) ? $value : json_decode((string) $value, true);

        return is_array($decoded) ? DefinitionUpgrader::toV2($decoded) : null;
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value === null ? null : json_encode($value, JSON_THROW_ON_ERROR);
    }
}
