<?php

use App\Forms\Calculator;
use App\Forms\Checks;
use App\Forms\Definition;
use App\Forms\DefinitionUpgrader;
use App\Forms\DefinitionValidator;
use App\Models\Form;
use Database\Seeders\FormSeeder;

/*
 * L117: the missing paper forms are drafted in database/forms/drafts/. Each draft is a valid
 * schema v2 definition that lists its open paper questions in `_questions`; FormSeeder never
 * publishes the folder, so a draft only goes live when the owner has answered them and the file
 * is moved to database/forms/.
 */

const DRAFT_FORMS = ['health_camp_workers', 'health_local_church_q', 'health_medical_camp', 'pastoral_evaluation_q'];

/** @return array<string, array<string, mixed>> key => decoded draft */
function draftForms(): array
{
    $drafts = [];
    foreach (glob(database_path('forms/drafts/*.json')) ?: [] as $file) {
        $drafts[basename($file, '.json')] = json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
    }
    ksort($drafts);

    return $drafts;
}

/** @return list<string> every `_notes.question` reference in a definition ("P3, PE-N1" counts as two) */
function draftQuestionRefs(mixed $node): array
{
    if (! is_array($node)) {
        return [];
    }
    $refs = [];
    if (is_string($node['_notes']['question'] ?? null)) {
        $refs = array_map('trim', explode(',', $node['_notes']['question']));
    }
    foreach ($node as $key => $child) {
        if ($key !== '_questions') {
            array_push($refs, ...draftQuestionRefs($child));
        }
    }

    return $refs;
}

test('the drafts folder holds the four L117 drafts', function () {
    expect(array_keys(draftForms()))->toBe(DRAFT_FORMS);
});

test('every draft is a valid schema v2 definition', function () {
    foreach (draftForms() as $key => $draft) {
        expect(DefinitionUpgrader::isV2($draft), "{$key} is not marked v2")->toBeTrue()
            ->and(DefinitionUpgrader::toV2($draft))->toBe($draft)
            ->and(DefinitionValidator::issues($draft), "{$key} has validation issues")->toBe([])
            ->and($draft['key'])->toBe($key)
            ->and((new Definition($draft))->key())->toBe($key);

        // The engine walks every element: a blank report recalculates and checks without error.
        $definition = new Definition($draft);
        expect(Checks::evaluate($definition, Calculator::recalculate($definition, [])))->toBe([]);
    }
});

test('every draft lists its open questions, and every reference points at one of them', function () {
    foreach (draftForms() as $key => $draft) {
        $questions = $draft['_questions'] ?? null;
        expect($questions, "{$key} has no _questions")->toBeArray()->not->toBeEmpty();

        $ids = [];
        foreach ($questions as $question) {
            expect($question['id'] ?? null)->toBeString()->not->toBe('')
                ->and($question['text'] ?? null)->toBeString()->not->toBe('');
            $ids[] = $question['id'];
        }
        expect(array_unique($ids))->toHaveCount(count($ids), "{$key} repeats a question id");

        foreach (array_unique(draftQuestionRefs($draft)) as $ref) {
            expect($ids, "{$key} refers to unknown question {$ref}")->toContain($ref);
        }
    }
});

test('the INVENTORY P-questions are all carried by the drafts', function () {
    $ids = fn (string $key) => array_column(draftForms()[$key]['_questions'], 'id');

    expect($ids('pastoral_evaluation_q'))->toContain('P1', 'P2', 'P3', 'P4', 'P5');

    $health = array_unique([...$ids('health_local_church_q'), ...$ids('health_medical_camp'), ...$ids('health_camp_workers')]);
    expect($health)->toContain('P38', 'P39', 'P40', 'P41', 'P42', 'P43', 'P44', 'P69', 'P70')
        ->and($ids('health_local_church_q'))->toContain('P38', 'P39', 'P40', 'P69')
        ->and($ids('health_medical_camp'))->toContain('P41', 'P42', 'P43')
        ->and($ids('health_camp_workers'))->toContain('P44');
});

test('the two-sided Health forms keep their paper pages (D22)', function () {
    $pages = fn (string $key) => array_map(fn ($p) => [$p['no'], $p['sections']], draftForms()[$key]['pages']);

    expect($pages('health_local_church_q'))->toBe([
        [1, ['director', 'front']],
        [2, ['back', 'signed', 'cc']],
    ])->and($pages('health_medical_camp'))->toBe([
        [1, ['camp', 'services', 'clinical', 'other_clinical', 'other_clinical_more']],
        [2, ['conditions', 'sponsors', 'remarks', 'compiled_by', 'sign']],
    ]);
});

test('the per-event forms carry a placeholder cycle and say so', function () {
    foreach (['health_medical_camp', 'health_camp_workers'] as $key) {
        $draft = draftForms()[$key];
        $cycleQuestion = collect($draft['_questions'])->firstWhere('id', 'HC-N1');

        expect($draft['cycle'])->toBe('monthly')
            ->and($draft['_notes']['cycle'])->toContain('PLACEHOLDER')
            ->and($cycleQuestion['text'] ?? '')->toContain('Per-event cycle')->toContain('placeholder');
    }
});

test('the pastoral evaluation keeps the paper table: 10 numbered indicators and its 4 columns', function () {
    $section = draftForms()['pastoral_evaluation_q']['sections'][0];

    expect(array_column($section['rows'], 'no'))->toBe(['1', '2', '3', '4', '5', '6', '7', '8', '9', '10'])
        ->and(array_map(fn ($c) => $c['label']['en'], $section['columns']))->toBe(['Quarterly Target', 'Actual', 'Achievement', 'Comment'])
        ->and($section['row_label_column']['label']['en'])->toBe('Indicator');
});

test('the Health drafts calculate their totals and refuse more families of standard than visited', function () {
    $camp = new Definition(draftForms()['health_medical_camp']);
    $answers = Calculator::recalculate($camp, ['camp' => [
        'patients_sda' => 40, 'patients_non_sda' => 60, 'workers_professionals' => 6, 'workers_students' => 2,
    ]]);
    expect($answers['camp']['patients_total'])->toBe(100)
        ->and($answers['camp']['workers_total'])->toBe(8)
        ->and((float) $answers['camp']['ratio'])->toBe(12.5);

    $noWorkers = Calculator::recalculate($camp, ['camp' => ['patients_sda' => 5]]);
    expect($noWorkers['camp']['ratio'] ?? null)->toBeNull();

    $church = new Definition(draftForms()['health_local_church_q']);
    $answers = Calculator::recalculate($church, ['front' => [
        'camp_attended_sda' => 30, 'camp_attended_non_sda' => 12, 'afhm_visited' => 10, 'afhm_standard' => 4,
    ]]);
    expect($answers['front']['camp_attended_total'])->toBe(42)
        ->and(Checks::evaluate($church, $answers))->toBe([]);

    $answers['front']['afhm_standard'] = 11;
    expect(array_column(Checks::evaluate($church, $answers), 'id'))->toBe(['hl-afhm-standard']);
});

test('FormSeeder never publishes the drafts folder', function () {
    // The seeder reads only the top level of database/forms (and history/), never drafts/.
    $published = array_map(fn ($f) => basename($f, '.json'), glob(database_path('forms/*.json')) ?: []);
    expect(array_intersect($published, DRAFT_FORMS))->toBe([]);

    // The seeded test database has none of them, and a fresh seeder run adds none.
    $drafts = fn () => Form::withoutGlobalScope('conference')->whereIn('key', DRAFT_FORMS)->pluck('key')->all();
    expect($drafts())->toBe([]);
    (new FormSeeder)->run();
    expect($drafts())->toBe([])
        ->and(Form::withoutGlobalScope('conference')->where('key', 'district_monthly')->exists())->toBeTrue();
});
