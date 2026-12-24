<?php

use App\Forms\Calculator;
use App\Forms\Definition;
use App\Forms\Visibility;

/*
 * L122: a hidden item (visible_if) counts as blank in every calculation, so a total never includes
 * a value the paper does not print; the stored value is kept (D45) and counts again once shown.
 * L121: a list-valued field resolves to its list in a rule.
 */

function hiddenTotalsDefinition(): Definition
{
    return new Definition([
        'schema_version' => 2, 'key' => 'hidden_totals', 'title' => ['en' => 'HIDDEN TOTALS'],
        'cycle' => 'quarterly', 'subject_level' => 'district', 'entry_mode' => 'district',
        'sections' => [
            ['key' => 'main', 'layout' => 'fields', 'fields' => [
                ['key' => 'has_school', 'type' => 'yes_no', 'label' => ['en' => 'Has a school']],
                ['key' => 'reasons', 'type' => 'checkbox_group', 'label' => ['en' => 'Reasons'],
                    'options' => [['value' => 'other', 'label' => ['en' => 'Other']], ['value' => 'far', 'label' => ['en' => 'Far']]]],
                ['key' => 'members', 'type' => 'integer', 'label' => ['en' => 'Members']],
                ['key' => 'pupils', 'type' => 'integer', 'label' => ['en' => 'Pupils'], 'visible_if' => '$has_school = true'],
                ['key' => 'other_count', 'type' => 'integer', 'label' => ['en' => 'Others'], 'visible_if' => "countif(\$reasons, 'other') > 0"],
                ['key' => 'total', 'type' => 'calculated', 'label' => ['en' => 'Total'], 'calc' => '$members + $pupils + $other_count', 'blank_as_zero' => true],
            ]],
            ['key' => 'grid', 'layout' => 'matrix',
                'columns' => [
                    ['key' => 'm1', 'type' => 'integer', 'label' => ['en' => 'M1'], 'total' => 'sum'],
                    ['key' => 'm2', 'type' => 'integer', 'label' => ['en' => 'M2'], 'total' => 'sum', 'visible_if' => '$has_school = true'],
                    ['key' => 'row_total', 'type' => 'calculated', 'label' => ['en' => 'Row total'], 'calc' => '$m1 + $m2', 'blank_as_zero' => true, 'total' => 'sum'],
                ],
                'rows' => [
                    ['key' => 'r1', 'label' => ['en' => 'Row 1']],
                    ['key' => 'r2', 'label' => ['en' => 'Row 2'], 'visible_if' => '$members > 100'],
                ],
            ],
        ],
    ]);
}

function hiddenTotalsAnswers(bool $school, array $reasons, int $members): array
{
    return [
        'main' => ['has_school' => $school, 'reasons' => $reasons, 'members' => $members, 'pupils' => 40, 'other_count' => 5],
        'grid' => ['r1' => ['m1' => 1, 'm2' => 10], 'r2' => ['m1' => 2, 'm2' => 20]],
    ];
}

test('a hidden field, column or row adds nothing to a total and keeps its stored value (L122, D45)', function () {
    $definition = hiddenTotalsDefinition();

    // Everything hidden: no school, no 'other' ticked, a small district (row r2 hidden).
    $out = Calculator::recalculate($definition, hiddenTotalsAnswers(false, ['far'], 50));
    expect($out['main']['total'])->toBe(50)
        ->and($out['main']['pupils'])->toBe(40)
        ->and($out['main']['other_count'])->toBe(5)
        // The hidden column m2 counts as blank in the row calc and its total; r2 adds nothing.
        ->and($out['grid']['r1']['row_total'])->toBe(1)
        ->and($out['grid']['_totals']['m1'])->toBe(1)
        ->and($out['grid']['_totals'])->not->toHaveKey('m2')
        ->and($out['grid']['_totals']['row_total'])->toBe(1)
        // Stored inputs untouched.
        ->and($out['grid']['r1']['m2'])->toBe(10)
        ->and($out['grid']['r2'])->toMatchArray(['m1' => 2, 'm2' => 20]);

    // Shown again: the kept values count again. A ticked list value shows its field (L121).
    $out = Calculator::recalculate($definition, hiddenTotalsAnswers(true, ['other', 'far'], 150));
    expect($out['main']['total'])->toBe(195)
        ->and($out['grid']['r1']['row_total'])->toBe(11)
        ->and($out['grid']['r2']['row_total'])->toBe(22)
        ->and($out['grid']['_totals'])->toMatchArray(['m1' => 3, 'm2' => 30, 'row_total' => 33]);
});

test('an empty list hides what depends on it; a field that is not hidden always counts', function () {
    $out = Calculator::recalculate(hiddenTotalsDefinition(), hiddenTotalsAnswers(true, [], 150));

    expect($out['main']['total'])->toBe(190);
});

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
