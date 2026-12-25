<?php

use App\Forms\DefinitionUpgrader;
use App\Forms\DefinitionValidator;

/**
 * The shared definition vectors (tests/definition-vectors.json at the repository root) hold the
 * PHP and TypeScript upgraders and validators to the same results (L106, docs/form-definition-v2.md).
 * Phase 5 cases may carry `mode: "publish"` with `unit_keys` (the review checks), `locales`,
 * `expect.warnings` and `expect.issues` (section 10.1).
 */
function definitionVectors(): array
{
    $data = json_decode(file_get_contents(dirname(__DIR__, 3).'/tests/definition-vectors.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($data['version'])->toBe(1);

    return $data;
}

/** @return list<string> the distinct codes, sorted */
function vectorCodes(array $issues): array
{
    $codes = array_values(array_unique(array_column($issues, 'code')));
    sort($codes);

    return $codes;
}

/** An issue as the vectors write it: {code, path, severity} plus meta when present. */
function vectorIssue(array $issue): array
{
    $out = ['code' => $issue['code'], 'path' => $issue['path'], 'severity' => $issue['severity'] ?? 'error'];
    if (isset($issue['meta'])) {
        $out['meta'] = $issue['meta'];
    }
    ksort($out);

    return $out;
}

test('the definition vectors cover enough cases', function () {
    $data = definitionVectors();
    expect(count($data['validation']) + count($data['upgrades']))->toBeGreaterThanOrEqual(40);
});

foreach (definitionVectors()['validation'] as $vector) {
    test('definition vector (validation): '.$vector['name'], function () use ($vector) {
        $definition = DefinitionUpgrader::toV2($vector['input']);
        $issues = ($vector['mode'] ?? null) === 'publish'
            ? DefinitionValidator::review($definition, $vector['unit_keys'] ?? [])
            : DefinitionValidator::issues($definition);
        $expected = $vector['expect']['valid'] ? [] : $vector['expect']['errors'];
        sort($expected);
        expect(vectorCodes($issues))->toBe($expected);

        $warnings = [];
        if (array_key_exists('warnings', $vector['expect'])) {
            $warnings = DefinitionValidator::warnings($definition, $vector['locales'] ?? ['lg']);
            $expectedWarnings = $vector['expect']['warnings'];
            sort($expectedWarnings);
            expect(vectorCodes($warnings))->toBe($expectedWarnings);
        }
        if (array_key_exists('issues', $vector['expect'])) {
            $sorted = function (array $list): array {
                $list = array_map('vectorIssue', $list);
                usort($list, fn ($a, $b) => strcmp(json_encode($a), json_encode($b)));

                return $list;
            };
            expect($sorted([...$issues, ...$warnings]))->toBe($sorted($vector['expect']['issues']));
        }
    });
}

foreach (definitionVectors()['upgrades'] as $vector) {
    test('definition vector (upgrade): '.$vector['name'], function () use ($vector) {
        expect(DefinitionUpgrader::toV2($vector['v1']))->toEqual($vector['v2'])
            ->and(DefinitionUpgrader::toV2($vector['v2']))->toEqual($vector['v2']);
    });
}
