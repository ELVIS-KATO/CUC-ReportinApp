<?php

use App\Forms\Calculator;
use App\Forms\Checks;
use App\Forms\Completeness;
use App\Forms\Definition;
use App\Forms\DefinitionValidator;
use App\Forms\Visibility;

/**
 * Schema v2 engine rules (L107): the new field types, options checked on submit, visible_if and
 * the zero rule, on the engine classes alone (no database). docs/form-definition-v2.md.
 */
function v2Definition(array $extraSections = []): Definition
{
    return new Definition([
        'schema_version' => 2,
        'key' => 'v2_test',
        'title' => ['en' => 'V2 TEST'],
        'cycle' => 'quarterly',
        'subject_level' => 'district',
        'entry_mode' => 'district',
        'sections' => [
            [
                'key' => 'main', 'letter' => 'A', 'title' => ['en' => 'MAIN'], 'layout' => 'fields',
                'fields' => [
                    ['key' => 'has_school', 'type' => 'yes_no', 'label' => ['en' => 'Has a school'], 'required' => true],
                    ['key' => 'pupils', 'type' => 'integer', 'label' => ['en' => 'Pupils'], 'required' => true, 'max' => 500, 'visible_if' => '$has_school = true'],
                    ['key' => 'members', 'type' => 'integer', 'label' => ['en' => 'Members'], 'required' => true, 'zero' => 'not_allowed'],
                    ['key' => 'month_seen', 'type' => 'month', 'label' => ['en' => 'Month'], 'required' => true],
                    ['key' => 'score', 'type' => 'rating', 'label' => ['en' => 'Score'], 'min' => 1, 'max' => 5, 'step' => 1],
                    ['key' => 'pick', 'type' => 'single_choice', 'label' => ['en' => 'Pick'], 'options' => [
                        ['value' => 'a', 'label' => ['en' => 'Option A']], ['value' => 'b', 'label' => ['en' => 'Option B']],
                    ]],
                    ['key' => 'ticks', 'type' => 'checkbox_group', 'label' => ['en' => 'Ticks'], 'options' => [
                        ['value' => 'x', 'label' => 'X'], ['value' => 'y', 'label' => 'Y'],
                    ]],
                    ['key' => 'note', 'type' => 'static_text', 'text' => ['en' => 'Fill in ink.']],
                ],
            ],
            [
                'key' => 'school', 'title' => ['en' => 'SCHOOL'], 'layout' => 'fields', 'visible_if' => '$has_school = true',
                'fields' => [['key' => 'teachers', 'type' => 'integer', 'label' => ['en' => 'Teachers'], 'required' => true, 'zero' => 'not_allowed']],
            ],
            [
                'key' => 'grid', 'title' => ['en' => 'GRID'], 'layout' => 'matrix',
                'rows' => [['key' => 'r1', 'label' => ['en' => 'Row 1']], ['key' => 'r2', 'label' => ['en' => 'Row 2'], 'visible_if' => '$has_school = true']],
                'columns' => [
                    ['key' => 'c1', 'type' => 'integer', 'label' => ['en' => 'C1'], 'required' => true],
                    ['key' => 'c2', 'type' => 'integer', 'label' => ['en' => 'C2'], 'required' => true, 'visible_if' => '$members > 10'],
                ],
            ],
            ...$extraSections,
        ],
    ]);
}

function v2Answers(array $overrides = []): array
{
    return array_replace_recursive([
        'main' => ['has_school' => false, 'members' => 5, 'month_seen' => '2026-10', 'score' => 4, 'pick' => 'a', 'ticks' => ['x']],
        'grid' => ['r1' => ['c1' => 1]],
    ], $overrides);
}

function v2Ids(array $violations): array
{
    return array_column($violations, 'id');
}

test('a v1 definition is upgraded when the engine constructs it', function () {
    $definition = new Definition([
        'key' => 'old', 'cycle' => 'monthly', 'scope_switch' => true,
        'sections' => [['key' => 'a', 'title' => ['en' => 'A. GENERAL'], 'layout' => 'fields', 'visible_to' => ['x'],
            'fields' => [['key' => 'f', 'type' => 'choice', 'options' => [['value' => 'v', 'label' => 'V']]]]]],
    ]);

    expect($definition->data['schema_version'])->toBe(2)
        ->and($definition->entryMode())->toBe('both')
        ->and($definition->data)->not->toHaveKey('scope_switch')
        ->and($definition->sections()[0]['letter'])->toBe('A')
        ->and($definition->sections()[0]['title']['en'])->toBe('GENERAL')
        ->and($definition->sections()[0])->not->toHaveKey('visible_to')
        ->and($definition->fields()[0]['type'])->toBe('single_choice');
});

test('the engine refuses a definition it cannot run, with the issue code', function () {
    expect(fn () => new Definition([
        'schema_version' => 2, 'key' => 'bad', 'cycle' => 'monthly', 'entry_mode' => 'district',
        'sections' => [['key' => 's', 'layout' => 'fields', 'fields' => [['key' => 'c', 'type' => 'telepathy']]]],
    ]))->toThrow(InvalidArgumentException::class, 'unknown_type');
});

test('publishing holds a definition to every v2 rule; the engine runs a stored version on its structure (api-F1, D45)', function () {
    // A choice without options, a minimum written as text and a starting value that does not parse:
    // what the builder accepted before schema v2.
    $old = [
        'schema_version' => 2, 'key' => 'old', 'title' => ['en' => 'OLD'], 'subject_level' => 'district', 'cycle' => 'monthly', 'entry_mode' => 'district',
        'sections' => [['key' => 's', 'layout' => 'fields', 'fields' => [
            ['key' => 'c', 'type' => 'single_choice', 'label' => ['en' => 'Choice']],
            ['key' => 'n', 'type' => 'integer', 'min' => '0', 'label' => ['en' => 'Number']],
            ['key' => 'd', 'type' => 'integer', 'default_expr' => 'sum(', 'label' => ['en' => 'Start']],
        ]]],
    ];
    expect(array_column(DefinitionValidator::issues($old), 'code'))->toBe(['missing_options', 'invalid_range', 'invalid_formula'])
        ->and(DefinitionValidator::structural($old))->toBe([])
        ->and((new Definition($old))->fields())->toHaveCount(3);
});

test('hidden items are not required: completeness skips a hidden field, section, matrix row and column', function () {
    $definition = v2Definition();

    $hidden = Completeness::measure($definition, v2Answers());
    // has_school, members, month_seen + grid r1.c1 (r2 hidden, c2 hidden while members <= 10)
    expect($hidden['total'])->toBe(4)
        ->and($hidden['missing'])->toBe([]);

    $shown = Completeness::measure($definition, v2Answers(['main' => ['has_school' => true, 'members' => 20]]));
    // + pupils, school.teachers, r1.c2, r2.c1, r2.c2
    expect($shown['total'])->toBe(9)
        ->and($shown['missing'])->toEqualCanonicalizing(['pupils', 'teachers', 'grid.r1.c2', 'grid.r2.c1', 'grid.r2.c2']);
});

test('a hidden value is kept but not checked', function () {
    $definition = v2Definition();
    $answers = v2Answers(['main' => ['pupils' => 900], 'school' => ['teachers' => 0]]);

    // Hidden: the out-of-range pupils and the zero teachers are not checked, and stay stored.
    expect(Checks::evaluate($definition, $answers))->toBe([]);
    expect(Calculator::recalculate($definition, $answers)['main']['pupils'])->toBe(900);

    $shown = Checks::evaluate($definition, array_replace_recursive($answers, ['main' => ['has_school' => true]]));
    expect(v2Ids($shown))->toContain('range-max', 'zero_not_allowed.school.teachers');
});

test('a blank or false condition hides; a condition that cannot be evaluated shows', function () {
    $sections = [
        ['key' => 's', 'layout' => 'fields', 'fields' => [
            ['key' => 'a', 'type' => 'integer'],
            ['key' => 'when_blank', 'type' => 'integer', 'visible_if' => '$a > 0'],
            ['key' => 'when_text', 'type' => 'integer', 'visible_if' => "'yes'"],
            ['key' => 'when_error', 'type' => 'integer', 'visible_if' => "1 + 'x'"],
        ]],
    ];

    $hidden = Visibility::hidden($sections, ['s' => ['a' => 3]]);
    expect($hidden['fields'])->toBe([]);

    $hidden = Visibility::hidden($sections, ['s' => ['a' => null]]);
    expect(array_keys($hidden['fields']))->toBe(['s.when_blank']);
});

test('choices outside the options are errors named invalid_option', function () {
    $violations = Checks::evaluate(v2Definition(), v2Answers(['main' => ['pick' => 'zzz', 'ticks' => ['x', 'w']]]));

    expect(v2Ids($violations))->toBe(['invalid_option.main.pick', 'invalid_option.main.ticks'])
        ->and(array_unique(array_column($violations, 'severity')))->toBe(['error'])
        ->and($violations[0]['code'])->toBe('invalid_option')
        ->and($violations[0]['path'])->toBe('main.pick');
});

test('a month must be YYYY-MM and a rating must sit on the scale', function () {
    $violations = Checks::evaluate(v2Definition(), v2Answers(['main' => ['month_seen' => '2026-13', 'score' => 4.5]]));
    expect(v2Ids($violations))->toBe(['invalid_month.main.month_seen', 'invalid_rating.main.score']);

    $violations = Checks::evaluate(v2Definition(), v2Answers(['main' => ['score' => 6]]));
    expect(v2Ids($violations))->toBe(['invalid_rating.main.score']);
});

test('zero not_allowed is a warning to acknowledge, not an error', function () {
    $violations = Checks::evaluate(v2Definition(), v2Answers(['main' => ['members' => 0]]));

    expect($violations)->toHaveCount(1)
        ->and($violations[0]['id'])->toBe('zero_not_allowed.main.members')
        ->and($violations[0]['severity'])->toBe('warning');
});

test('option, month and rating rules run in matrix cells and in blocks', function () {
    $definition = v2Definition([
        ['key' => 'cells', 'layout' => 'church_table', 'columns' => [
            ['key' => 'kind', 'type' => 'single_choice', 'options' => [['value' => 'k', 'label' => 'K']]],
            ['key' => 'n', 'type' => 'integer', 'zero' => 'not_allowed'],
        ]],
        ['key' => 'blk', 'layout' => 'blocks', 'block_sections' => [
            ['key' => 'in', 'layout' => 'fields', 'fields' => [
                ['key' => 'flag', 'type' => 'yes_no'],
                ['key' => 'level', 'type' => 'rating', 'visible_if' => '$flag'],
            ]],
        ]],
    ]);
    $answers = v2Answers([
        'cells' => ['church_1' => ['_church_id' => 1, 'kind' => 'q', 'n' => 0]],
        'blk' => [
            'church_1' => ['_church_id' => 1, 'in' => ['flag' => true, 'level' => 9]],
            'church_2' => ['_church_id' => 2, 'in' => ['flag' => false, 'level' => 9]],
        ],
    ]);

    expect(v2Ids(Checks::evaluate($definition, $answers)))->toBe([
        'invalid_option.cells.church_1.kind',
        'zero_not_allowed.cells.church_1.n',
        'invalid_rating.blk.church_1.in.level',
    ]);
});

test('the print trim drops hidden items and keeps the rest in order', function () {
    $trimmed = Visibility::trim(v2Definition()->data, v2Answers());

    expect(array_column($trimmed['sections'], 'key'))->toBe(['main', 'grid'])
        ->and(array_column($trimmed['sections'][0]['fields'], 'key'))->not->toContain('pupils')
        ->and(array_column($trimmed['sections'][1]['rows'], 'key'))->toBe(['r1'])
        ->and(array_column($trimmed['sections'][1]['columns'], 'key'))->toBe(['c1']);
});
