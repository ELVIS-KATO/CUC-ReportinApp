<?php

use App\Exceptions\AppException;
use App\Forms\DefinitionUpgrader;
use App\Models\Form;
use App\Models\FormVersion;
use App\Models\Period;
use App\Models\Submission;
use App\Models\User;
use App\Services\Export\PaperData;
use App\Services\SubmissionService;
use App\Support\CurrentConference;
use Database\Seeders\FormSeeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/*
 * Schema v2 through the stored pipeline (L106, L107): definitions read as v2 from any stored row,
 * new field types saved and checked, visible_if and the zero rule on save, preview, submit and print.
 */

function v2Within(callable $fn): mixed
{
    return app(CurrentConference::class)->within(test()->cuc()->id, $fn);
}

function v2Headers(User $user): array
{
    Auth::forgetGuards();

    return test()->tokenHeaders($user);
}

/** The engine's test definition, as a new version of sabbath_school_q (a form a pastor fills). */
function v2EngineDefinition(): array
{
    return [
        'schema_version' => 2,
        'key' => 'sabbath_school_q',
        'title' => ['en' => 'V2 ENGINE TEST'],
        'cycle' => 'quarterly',
        'subject_level' => 'district',
        'entry_mode' => 'district',
        'sections' => [
            ['key' => 'main', 'letter' => 'A', 'title' => ['en' => 'GENERAL'], 'layout' => 'fields', 'fields' => [
                ['key' => 'has_school', 'type' => 'yes_no', 'label' => ['en' => 'Has a school'], 'required' => true],
                ['key' => 'pupils', 'type' => 'integer', 'label' => ['en' => 'Pupils'], 'required' => true, 'visible_if' => '$has_school = true'],
                ['key' => 'members', 'type' => 'integer', 'label' => ['en' => 'Members'], 'required' => true, 'zero' => 'not_allowed'],
                ['key' => 'month_seen', 'type' => 'month', 'label' => ['en' => 'Month visited'], 'required' => true],
                ['key' => 'score', 'type' => 'rating', 'label' => ['en' => 'Score'], 'min' => 1, 'max' => 5],
                ['key' => 'pick', 'type' => 'single_choice', 'label' => ['en' => 'Pick'], 'options' => [
                    ['value' => 'a', 'label' => ['en' => 'Option A']], ['value' => 'b', 'label' => ['en' => 'Option B']],
                ]],
                ['key' => 'ticks', 'type' => 'checkbox_group', 'label' => ['en' => 'Ticks'], 'options' => [
                    ['value' => 'x', 'label' => ['en' => 'Ex']], ['value' => 'y', 'label' => ['en' => 'Why']],
                ]],
                ['key' => 'note', 'type' => 'static_text', 'text' => ['en' => 'Fill in ink.']],
            ]],
            ['key' => 'school', 'letter' => 'B', 'title' => ['en' => 'SCHOOL'], 'layout' => 'fields', 'visible_if' => '$has_school = true', 'fields' => [
                ['key' => 'teachers', 'type' => 'integer', 'label' => ['en' => 'Teachers'], 'required' => true],
            ]],
        ],
    ];
}

/** A draft of sabbath_school_q in the current quarter, pointed at a v2 version of the form. */
function v2Draft(User $pastor): Submission
{
    return v2Within(function () use ($pastor) {
        $form = Form::query()->where('key', 'sabbath_school_q')->firstOrFail();
        $period = Period::query()->where('cycle', 'quarterly')->where('starts_on', '<=', now()->toDateString())
            ->orderByDesc('starts_on')->firstOrFail();
        $submission = SubmissionService::draft($pastor, $form, $period);
        $definition = v2EngineDefinition();
        $version = FormVersion::query()->create([
            'form_id' => $form->id,
            'version' => (int) FormVersion::query()->where('form_id', $form->id)->max('version') + 1,
            'definition' => $definition, 'checksum' => hash('sha256', json_encode($definition)),
            'cycle' => 'quarterly', 'subject_level' => 'district',
        ]);
        $submission->forceFill(['form_version_id' => $version->id, 'answers' => []])->save();

        return $submission->fresh();
    });
}

/** The error code a send fails with, or null when it goes through. */
function v2SubmitError(Submission $submission, User $by, array $acknowledged = []): ?string
{
    try {
        v2Within(fn () => SubmissionService::submit($submission->fresh(), $by, $acknowledged));
    } catch (AppException $e) {
        return $e->errorCode;
    }

    return null;
}

function v2Valid(array $overrides = []): array
{
    return array_replace_recursive([
        'main' => ['has_school' => false, 'members' => 12, 'month_seen' => '2026-10', 'score' => 4, 'pick' => 'a', 'ticks' => ['x']],
    ], $overrides);
}

test('a stored v1 definition reads as v2 and its row is never rewritten', function () {
    v2Within(function () {
        // The stewardship report as it was stored before the definitions became v2 (stage B2),
        // published under a test key the way FormSeeder publishes a file.
        $definition = json_decode((string) file_get_contents(base_path('tests/Fixtures/forms-v1/stewardship_q.json')), true, flags: JSON_THROW_ON_ERROR);
        $definition['key'] = 'v2engine_stewardship_q';
        (new ReflectionMethod(FormSeeder::class, 'publish'))->invoke(new FormSeeder, $definition);
        $form = Form::query()->where('key', 'v2engine_stewardship_q')->firstOrFail();
        $version = $form->currentVersion;
        $raw = DB::table('form_versions')->where('id', $version->id)->value('definition');

        expect(json_decode($raw, true))->not->toHaveKey('schema_version')
            ->and($version->definition['schema_version'])->toBe(2)
            ->and($version->definition['entry_mode'])->toBe('both')
            ->and($version->definition)->not->toHaveKey('scope_switch')
            ->and($version->isDirty('definition'))->toBeFalse();

        // Saving another column leaves the stored definition byte for byte as it was (D45).
        $version->forceFill(['applies_to_current_period' => true])->save();
        expect(DB::table('form_versions')->where('id', $version->id)->value('definition'))->toBe($raw);
    });
});

test('the form sent to the app is v2', function () {
    $pastor = $this->makeUser('district_pastor', $this->district('Makerere'));

    $response = $this->getJson('/api/v1/forms/district_monthly', v2Headers($pastor))->assertOk();
    expect($response->json('definition.schema_version'))->toBe(2)
        ->and($response->json('definition.entry_mode'))->toBe('district')
        ->and($response->json('definition.sections.0.letter'))->toBe('A')
        ->and($response->json('definition.sections.0.title.en'))->toBe('GENERAL INFORMATION')
        ->and($response->json('definition.sections.0'))->not->toHaveKey('visible_to')
        ->and($response->json('definition.print'))->not->toHaveKey('template');
});

test('a draft keeps an unknown option and normalises the new types; submit refuses the unknown option', function () {
    $pastor = $this->makeUser('district_pastor', $this->district('Makerere'));
    $submission = v2Draft($pastor);

    $saved = v2Within(fn () => SubmissionService::saveDraft($submission, v2Valid(['main' => [
        'pick' => 'offline-value', 'ticks' => ['x', 'x', 'w', ''], 'month_seen' => '2026-10-17', 'score' => '4', 'note' => 'ignored',
    ]])));
    // D45: what was typed offline is never lost on a draft save.
    expect($saved->answers['main']['pick'])->toBe('offline-value')
        ->and($saved->answers['main']['ticks'])->toBe(['x', 'w'])
        ->and($saved->answers['main']['month_seen'])->toBe('2026-10')
        ->and($saved->answers['main']['score'])->toBe(4)
        ->and($saved->answers['main'])->not->toHaveKey('note');

    $preview = v2Within(fn () => SubmissionService::preview($saved));
    expect(array_column($preview['violations'], 'id'))->toBe(['invalid_option.main.pick', 'invalid_option.main.ticks']);

    expect(v2SubmitError($saved, $pastor))->toBe('check_failed')
        ->and($saved->fresh()->status)->toBe('draft');
});

test('zero not_allowed must be acknowledged; hidden items are not required and their values stay', function () {
    $pastor = $this->makeUser('district_pastor', $this->district('Makerere'));
    $submission = v2Draft($pastor);

    // pupils and the whole school section are hidden (has_school is false): not required,
    // not checked, kept.
    $saved = v2Within(fn () => SubmissionService::saveDraft($submission, v2Valid(['main' => ['members' => 0, 'pupils' => 40]])));
    expect((float) $saved->completeness_pct)->toBe(100.0);

    $preview = v2Within(fn () => SubmissionService::preview($saved));
    expect($preview['violations'])->toHaveCount(1)
        ->and($preview['violations'][0]['id'])->toBe('zero_not_allowed.main.members')
        ->and($preview['violations'][0]['severity'])->toBe('warning');

    expect(v2SubmitError($saved, $pastor))->toBe('warnings_unacknowledged')
        ->and($saved->fresh()->status)->toBe('draft');

    $sent = v2Within(fn () => SubmissionService::submit($saved->fresh(), $pastor, ['zero_not_allowed.main.members']));
    expect($sent->status)->toBe('submitted')
        ->and($sent->answers['main']['pupils'])->toBe(40);
});

test('showing a hidden section makes it required again', function () {
    $pastor = $this->makeUser('district_pastor', $this->district('Makerere'));
    $saved = v2Within(fn () => SubmissionService::saveDraft(v2Draft($pastor), v2Valid(['main' => ['has_school' => true]])));

    $preview = v2Within(fn () => SubmissionService::preview($saved));
    expect($preview['completeness']['missing'])->toEqualCanonicalizing(['pupils', 'teachers']);
});

test('the print leaves hidden items out, shows the section letter and prints option labels and months', function () {
    $pastor = $this->makeUser('district_pastor', $this->district('Makerere'));
    $saved = v2Within(fn () => SubmissionService::saveDraft(v2Draft($pastor), v2Valid(['main' => ['pupils' => 40, 'ticks' => ['x', 'y']]])));

    $paper = v2Within(fn () => PaperData::build($saved->fresh()));
    $titles = collect($paper['blocks'])->where('kind', 'section_title');
    expect($titles->pluck('letter')->all())->toBe(['A'])
        ->and($titles->pluck('title')->all())->toBe(['GENERAL']);

    $rows = collect($paper['blocks'])->where('kind', 'lines')->flatMap(fn ($b) => $b['items'])->mapWithKeys(fn ($i) => [$i['label'] => $i['value']]);
    expect($rows)->not->toHaveKey('Pupils')
        ->and($rows['Pick'])->toBe('Option A')
        ->and($rows['Ticks'])->toBe('☑ Ex   ☑ Why') // the paper's tick boxes (paper-F14)
        ->and($rows['Month visited'])->toBe('October 2026')
        ->and($rows['Score'])->toBe('4 / 5')
        ->and(collect($paper['blocks'])->firstWhere('kind', 'note')['text'])->toBe('Fill in ink.');
});

test('the form builder stores drafts as v2 and reports issues with codes', function () {
    $admin = $this->makeUser('it_admin');
    $definition = v2Within(fn () => Form::query()->where('key', 'youth_q')->firstOrFail()->currentVersion->definition);

    // A v1 document (the old builder) is upgraded before it is stored.
    $v1 = $definition;
    unset($v1['schema_version'], $v1['entry_mode']);
    $v1['scope_switch'] = null;
    $this->putJson('/api/v1/design/forms/youth_q/draft', ['definition' => $v1], v2Headers($admin))->assertOk();
    $draft = v2Within(fn () => Form::query()->where('key', 'youth_q')->firstOrFail()->draftVersion());
    $raw = json_decode(DB::table('form_versions')->where('id', $draft->id)->value('definition'), true);
    expect($raw['schema_version'])->toBe(2)
        ->and($raw)->not->toHaveKey('scope_switch');

    $bad = $definition;
    $bad['sections'][0]['rows'][] = ['key' => 'pick_bad', 'type' => 'single_choice', 'label' => ['en' => 'Pick']];
    $bad['print'] = ['font_pt' => 6];
    // Phase 5 (L143): a draft saves on the structural checks; the strict issues come back with it.
    $response = $this->putJson('/api/v1/design/forms/youth_q/draft', ['definition' => $bad], v2Headers($admin))->assertOk();
    $errors = collect($response->json('issues'))->where('severity', 'error');
    expect($errors->pluck('code')->all())->toEqualCanonicalizing(['invalid_font_pt', 'missing_options'])
        ->and($errors->pluck('path')->all())->toContain('print.font_pt');
    $structural = $bad;
    $structural['sections'][0]['rows'][] = ['type' => 'integer', 'label' => ['en' => 'No key']];
    $this->putJson('/api/v1/design/forms/youth_q/draft', ['definition' => $structural], v2Headers($admin))
        ->assertStatus(422)->assertJsonPath('error.code', 'definition_invalid')->assertJsonPath('error.details.0.code', 'missing_field_key');
});

test('the upgrader runs once per read and never changes a v2 row', function () {
    v2Within(function () {
        $form = Form::query()->where('key', 'youth_m')->firstOrFail();
        $definition = DefinitionUpgrader::toV2($form->currentVersion->definition);
        expect($definition)->toBe($form->currentVersion->definition);
    });
});
