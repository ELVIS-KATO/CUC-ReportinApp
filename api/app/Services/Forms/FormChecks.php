<?php

namespace App\Services\Forms;

use App\Forms\DefinitionUpgrader;
use App\Forms\DefinitionValidator;
use App\Http\Controllers\Api\V1\ConfigController;
use App\Models\Department;
use Illuminate\Http\JsonResponse;

/**
 * The builder's definition checks for the current conference (docs/form-definition-v2.md 10.1):
 * the structural checks a draft saves on (L143), the review and publish checks that block submit
 * for review and publish (strict plus the owner, L144), and the warnings that never block (L154).
 */
final class FormChecks
{
    /** @return list<string> the keys of the conference's departments and offices */
    public static function unitKeys(): array
    {
        return Department::query()->pluck('key')->all();
    }

    /** @return list<string> the enabled languages other than English */
    public static function locales(int $conferenceId): array
    {
        return array_values(array_diff(ConfigController::languages($conferenceId)['enabled'], ['en']));
    }

    /** @return list<array<string, mixed>> what blocks a save (L143) */
    public static function structural(array $definition): array
    {
        return DefinitionValidator::structural(DefinitionUpgrader::toV2($definition));
    }

    /** @return list<array<string, mixed>> what blocks submit for review and publish */
    public static function errors(array $definition): array
    {
        return DefinitionValidator::review(DefinitionUpgrader::toV2($definition), self::unitKeys());
    }

    /** @return list<array<string, mixed>> every issue the builder shows: errors, then warnings */
    public static function all(array $definition, int $conferenceId): array
    {
        $v2 = DefinitionUpgrader::toV2($definition);

        return [
            ...DefinitionValidator::review($v2, self::unitKeys()),
            ...DefinitionValidator::warnings($v2, self::locales($conferenceId)),
        ];
    }

    /** The 422 `definition_invalid` answer (errors only, so older clients keep working). */
    public static function invalid(array $issues): JsonResponse
    {
        return response()->json(['error' => [
            'code' => 'definition_invalid', 'message' => __('cuc.errors.definition_invalid'), 'details' => array_values($issues),
        ]], 422);
    }
}
