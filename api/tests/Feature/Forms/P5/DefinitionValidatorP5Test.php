<?php

use App\Forms\DefinitionUpgrader;
use App\Forms\DefinitionValidator;
use App\Models\Department;
use App\Support\CurrentConference;

/**
 * Phase 5, B2 (L144, L154; docs/form-definition-v2.md 10.1): the current files pass the review
 * checks with the conference's real units, history files the structural checks, and the warnings
 * never block. The shared vectors (tests/definition-vectors.json) hold the codes themselves.
 */
function p5dvUnits(): array
{
    return app(CurrentConference::class)->within(test()->cuc()->id, fn () => Department::query()->pluck('key')->all());
}

function p5dvRead(string $path): array
{
    return DefinitionUpgrader::toV2(json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR));
}

test('every current and draft definition passes the review checks, owners included (L157)', function () {
    $files = [...glob(database_path('forms/*.json')), ...glob(database_path('forms/drafts/*.json'))];
    expect($files)->not->toBeEmpty();
    foreach ($files as $file) {
        expect(DefinitionValidator::review(p5dvRead($file), p5dvUnits()), basename($file))->toBe([]);
    }
    expect(p5dvRead(database_path('forms/church_monthly.json'))['owner_department'])->toBe('president')
        ->and(p5dvRead(database_path('forms/district_monthly.json'))['owner_department'])->toBe('president')
        ->and(p5dvRead(database_path('forms/secretary_stats_q.json'))['owner_department'])->toBe('executive_secretary');
});

test('history files are frozen and held to the structural checks only', function () {
    foreach (glob(database_path('forms/history/*.json')) as $file) {
        expect(DefinitionValidator::structural(p5dvRead($file)), basename($file))->toBe([]);
    }
    // The President's v1 monthly report names no owner, and is never edited to name one.
    expect(DefinitionValidator::review(p5dvRead(database_path('forms/history/church_monthly.v1.json')), p5dvUnits()))
        ->toHaveCount(1)->and(DefinitionValidator::structural(p5dvRead(database_path('forms/history/church_monthly.v1.json'))))->toBe([]);
});

test('the new checks are strict only: structural() and a draft save never report them', function () {
    $definition = p5dvRead(database_path('forms/youth_q.json'));
    $definition['sections'][0]['rows'][0]['label'] = '';
    $definition['sections'][0]['rows'][1]['calc'] = '$a2 + $zz';

    $codes = array_column(DefinitionValidator::issues($definition), 'code');
    expect($codes)->toContain('missing_label', 'unknown_reference', 'circular_formula')
        ->and(DefinitionValidator::structural($definition))->toBe([]);
});

test('missing translations are warnings, never issues', function () {
    $definition = p5dvRead(database_path('forms/youth_q.json'));
    $warnings = DefinitionValidator::warnings($definition, ['lg']);

    expect($warnings)->not->toBeEmpty()
        ->and(collect($warnings)->pluck('severity')->unique()->all())->toBe(['warning'])
        ->and(collect($warnings)->pluck('meta.locale')->unique()->all())->toBe(['lg'])
        ->and(DefinitionValidator::issues($definition))->toBe([])
        ->and(DefinitionValidator::warnings($definition, ['en']))->toBe([]);
});
