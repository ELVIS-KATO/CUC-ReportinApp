<?php

use App\Forms\DefinitionUpgrader;
use App\Forms\DefinitionValidator;

/**
 * The shared definition vectors (tests/definition-vectors.json at the repository root) hold the
 * PHP and TypeScript upgraders and validators to the same results (L106, docs/form-definition-v2.md).
 */
function definitionVectors(): array
{
    $data = json_decode(file_get_contents(dirname(__DIR__, 3).'/tests/definition-vectors.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($data['version'])->toBe(1);

    return $data;
}

test('the definition vectors cover enough cases', function () {
    $data = definitionVectors();
    expect(count($data['validation']) + count($data['upgrades']))->toBeGreaterThanOrEqual(40);
});

foreach (definitionVectors()['validation'] as $vector) {
    test('definition vector (validation): '.$vector['name'], function () use ($vector) {
        $issues = DefinitionValidator::issues(DefinitionUpgrader::toV2($vector['input']));
        $codes = array_values(array_unique(array_column($issues, 'code')));
        sort($codes);

        if ($vector['expect']['valid']) {
            expect($codes)->toBe([]);
        } else {
            $expected = $vector['expect']['errors'];
            sort($expected);
            expect($codes)->toBe($expected);
        }
    });
}

foreach (definitionVectors()['upgrades'] as $vector) {
    test('definition vector (upgrade): '.$vector['name'], function () use ($vector) {
        expect(DefinitionUpgrader::toV2($vector['v1']))->toEqual($vector['v2'])
            ->and(DefinitionUpgrader::toV2($vector['v2']))->toEqual($vector['v2']);
    });
}
