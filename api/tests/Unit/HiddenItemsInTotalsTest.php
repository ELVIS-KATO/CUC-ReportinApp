<?php

use App\Forms\Calculator;
use App\Forms\Definition;
use App\Forms\Visibility;
use Illuminate\Support\Arr;

/*
 * L122: a hidden item (visible_if) counts as blank in every calculation, so a total never includes
 * a value the paper does not print; the stored value is kept (D45) and counts again once shown.
 * L121: a list-valued field resolves to its list in a rule.
 *
 * L137: the cases are the shared fixture tests/hidden-totals-vectors.json at the repository root,
 * which Vitest runs through the app's calculator (app/tests/hidden-totals.test.ts). `expect` lists
 * dotted paths into the recalculated answers; "absent" means the key must not exist. The cases
 * below the vectors are the server's own (R13).
 */

/** @return array{definition: array<string, mixed>, cases: list<array<string, mixed>>} */
function hiddenTotalsVectors(): array
{
    $data = json_decode(file_get_contents(dirname(__DIR__, 3).'/tests/hidden-totals-vectors.json'), true);
    expect($data)->toBeArray('tests/hidden-totals-vectors.json must be valid JSON')
        ->and($data['cases'] ?? [])->not->toBeEmpty();

    return $data;
}

/** The fixture's definition as the engine loads a published form (the fixture carries only what the cases need). */
function hiddenTotalsDefinition(): Definition
{
    return new Definition([
        'schema_version' => 2, 'key' => 'hidden_totals', 'title' => ['en' => 'HIDDEN TOTALS'],
        'cycle' => 'quarterly', 'subject_level' => 'district', 'entry_mode' => 'district',
        ...hiddenTotalsVectors()['definition'],
    ]);
}

foreach (hiddenTotalsVectors()['cases'] as $case) {
    test('hidden-totals vector: '.$case['name'], function () use ($case) {
        $out = Calculator::recalculate(hiddenTotalsDefinition(), $case['answers']);

        expect($case['expect'])->not->toBeEmpty();
        foreach ($case['expect'] as $path => $expected) {
            if ($expected === 'absent') {
                expect(Arr::has($out, $path))->toBeFalse("{$path} must not exist");
            } else {
                $actual = Arr::get($out, $path);
                expect(Arr::has($out, $path))->toBeTrue("{$path} must exist");
                // JSON has one number type: 50 and 50.0 are the same figure, a string is not.
                is_int($expected) || is_float($expected)
                    ? expect($actual)->toBeNumeric($path)->not->toBeString($path)->and($actual + 0)->toEqual($expected, $path)
                    : expect($actual)->toBe($expected, $path);
            }
        }
    });
}

test('the masked answers are rebuilt only when a formula changes them, and chained values and defaults still read the latest answers (R13)', function () {
    $definition = new Definition([
        'schema_version' => 2, 'key' => 'hidden_chain', 'title' => ['en' => 'HIDDEN CHAIN'],
        'cycle' => 'quarterly', 'subject_level' => 'district', 'entry_mode' => 'district',
        'sections' => [['key' => 'main', 'layout' => 'fields', 'fields' => [
            ['key' => 'members', 'type' => 'integer', 'label' => ['en' => 'Members'], 'default_expr' => '120'],
            ['key' => 'visitors', 'type' => 'integer', 'label' => ['en' => 'Visitors'], 'visible_if' => '$members > 100'],
            ['key' => 'pupils', 'type' => 'integer', 'label' => ['en' => 'Pupils'], 'visible_if' => '$members > 500'],
            ['key' => 'a', 'type' => 'calculated', 'label' => ['en' => 'A'], 'calc' => '$members + $visitors + $pupils', 'blank_as_zero' => true],
            ['key' => 'b', 'type' => 'calculated', 'label' => ['en' => 'B'], 'calc' => '$a * 2', 'blank_as_zero' => true],
            ['key' => 'c', 'type' => 'calculated', 'label' => ['en' => 'C'], 'calc' => '$b + $a', 'blank_as_zero' => true],
        ]]],
    ]);

    // The default (120) shows visitors and keeps pupils hidden; b and c read a of the same pass.
    $out = Calculator::recalculate($definition, ['main' => ['visitors' => 7, 'pupils' => 1000]]);
    expect($out['main'])->toMatchArray(['members' => 120, 'a' => 127, 'b' => 254, 'c' => 381, 'pupils' => 1000]);

    // A typed value replaces the default: visitors hidden too.
    $out = Calculator::recalculate($definition, ['main' => ['members' => 50, 'visitors' => 7, 'pupils' => 1000]]);
    expect($out['main'])->toMatchArray(['a' => 50, 'b' => 100, 'c' => 150]);
});

test('a form without any visible_if has no rules to mask with; one rule anywhere is found (R13)', function () {
    $sections = (new Definition([
        'schema_version' => 2, 'key' => 'plain', 'title' => ['en' => 'PLAIN'], 'cycle' => 'monthly', 'subject_level' => 'district',
        'sections' => [['key' => 's', 'layout' => 'fields', 'fields' => [['key' => 'n', 'type' => 'integer', 'label' => ['en' => 'N']]]]],
    ]))->sections();
    expect(Visibility::hasRules($sections))->toBeFalse()
        ->and(Visibility::hasRules(hiddenTotalsDefinition()->sections()))->toBeTrue();

    $column = $sections;
    $column[0]['columns'] = [['key' => 'x', 'visible_if' => '$n > 1']];
    $blank = $sections;
    $blank[0]['fields'][0]['visible_if'] = '  ';
    expect(Visibility::hasRules($column))->toBeTrue()->and(Visibility::hasRules($blank))->toBeFalse();
});
