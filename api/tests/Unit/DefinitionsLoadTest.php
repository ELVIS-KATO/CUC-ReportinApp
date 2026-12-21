<?php

use App\Forms\Calculator;
use App\Forms\Checks;
use App\Forms\Definition;

/** Every JSON form definition must construct a valid Definition. */
test('every form definition file validates', function () {
    // Counted from the folder, not a constant: adding a definition must not break this test.
    $files = glob(database_path('forms/*.json'));
    expect($files)->not->toBeEmpty();

    foreach ($files as $file) {
        $definition = new Definition(json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR));
        expect($definition->key())->toBe(basename($file, '.json'));
    }
});

/** The tithe-vs-monthly cross-form warning fires only when monthly data exists and differs. */
test('church_tithe_q monthly_sum warning', function () {
    $definition = new Definition(json_decode(
        file_get_contents(database_path('forms/church_tithe_q.json')), true, flags: JSON_THROW_ON_ERROR));

    $answers = Calculator::recalculate($definition, [
        'tithe' => [
            'church_1' => [
                '_church_id' => 1,
                'm1_received' => 100, 'm1_remitted' => 100,
                'm2_received' => 80, 'm2_remitted' => 80,
                'm3_received' => 70, 'm3_remitted' => 70,
            ],
        ],
        'decl' => ['declaration' => true],
    ]);
    expect($answers['tithe']['church_1']['total_received'])->toBe(250);

    // No monthly reports → monthly_sum is null → no warning.
    $violations = Checks::evaluate($definition, $answers);
    expect($violations)->toBeEmpty();

    // Matching monthly total → no warning.
    $violations = Checks::evaluate($definition, $answers, [], [], [], ['e.e1' => 250]);
    expect($violations)->toBeEmpty();

    // Differing monthly total → warning (not error).
    $violations = Checks::evaluate($definition, $answers, [], [], [], ['e.e1' => 300]);
    expect($violations)->toHaveCount(1)
        ->and($violations[0]['id'])->toBe('tithe-vs-monthly')
        ->and($violations[0]['severity'])->toBe('warning');
});

/** land_q Section F defaults compute from the tables and warnings fire on overrides. */
test('land_q summary defaults and derived-row warnings', function () {
    $definition = new Definition(json_decode(
        file_get_contents(database_path('forms/land_q.json')), true, flags: JSON_THROW_ON_ERROR));

    $answers = Calculator::recalculate($definition, [
        'a' => [
            ['location' => 'Makindye', 'block' => 'B1', 'plot' => '10', 'registration' => 'Title', 'date_acquired' => '2020-01-01'],
            ['location' => 'Nateete', 'block' => 'B2', 'plot' => '11', 'registration' => 'Agreement', 'date_acquired' => '2021-01-01'],
        ],
        'b' => [
            ['location' => 'Makindye', 'title_available' => true, 'survey_plan' => true, 'land_agreement' => false, 'boundaries_marked' => true],
            ['location' => 'Nateete', 'title_available' => false, 'survey_plan' => false, 'land_agreement' => true, 'boundaries_marked' => false],
        ],
        'c' => [['location' => 'Nateete', 'issue' => 'Encroachment', 'action_taken' => 'Reported', 'support_required' => 'Legal']],
        'd' => [],
        'f' => ['f_surveyed' => 1],
    ]);

    expect($answers['f']['f_total'])->toBe(2)
        ->and($answers['f']['f_titles'])->toBe(1)
        ->and($answers['f']['f_no_titles'])->toBe(1)
        ->and($answers['f']['f_survey'])->toBe(1)
        ->and($answers['f']['f_disputes'])->toBe(1)
        ->and($answers['f']['f_new'])->toBe(0)
        ->and($answers['f']['f_marked'])->toBe(1)
        ->and($answers['f']['f_surveyed'])->toBe(1);

    // Consistent answers → no warnings.
    expect(Checks::evaluate($definition, $answers))->toBeEmpty();

    // A typed override that disagrees with the tables → warning.
    $answers['f']['f_titles'] = 5;
    $violations = Checks::evaluate($definition, $answers);
    $ids = array_column($violations, 'id');
    expect($ids)->toContain('land-f-titles')
        ->and($violations[array_search('land-f-titles', $ids)]['severity'])->toBe('warning');
});
