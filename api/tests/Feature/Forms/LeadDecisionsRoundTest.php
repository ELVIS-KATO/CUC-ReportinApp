<?php

use App\Models\Church;
use App\Models\Form;
use App\Models\Period;
use App\Models\Submission;
use App\Models\User;
use App\Services\Export\PaperData;
use App\Services\SubmissionService;
use App\Support\CurrentConference;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\PermissionRegistrar;

/*
 * Phase 4 Lead decisions after the build (L120-L132), the backend side: `received_by` on a report
 * (L123); the stewardship sign-off by pastor and treasurer under the paper's heading (L124);
 * typed names for development_h's signers who are not app users (L125); the INVENTORY labels
 * (L127); the demo dataset fills every published form, keyless headings included.
 */

function ldIn(callable $fn): mixed
{
    $registrar = app(PermissionRegistrar::class);
    $previous = $registrar->getPermissionsTeamId();
    $id = test()->cuc()->id;
    $registrar->setPermissionsTeamId($id);
    try {
        return app(CurrentConference::class)->within($id, $fn);
    } finally {
        $registrar->setPermissionsTeamId($previous);
    }
}

function ldHeaders(User $user): array
{
    Auth::forgetGuards();

    return test()->tokenHeaders($user);
}

function ldStored(string $formKey, string $cycle, array $attributes = []): Submission
{
    return ldIn(function () use ($formKey, $cycle, $attributes) {
        $form = Form::query()->where('key', $formKey)->firstOrFail();
        $period = Period::query()->where('cycle', $cycle)->where('starts_on', '<=', now()->toDateString())->orderByDesc('starts_on')->firstOrFail();

        return Submission::query()->create([
            'form_id' => $form->id, 'form_version_id' => ($form->versionForPeriod($period) ?? $form->currentVersion)->id,
            'period_id' => $period->id, 'subject_type' => 'district', 'district_id' => test()->district('Makerere')->id,
            'zone_id' => test()->district('Makerere')->zone_id, 'status' => 'submitted', 'answers' => [],
            'reference_no' => 'LD-'.$formKey.'-'.$period->id, 'submitted_at' => now(), ...$attributes,
        ]);
    });
}

/** The current definition of a published form, as FormSeeder published it. */
function ldDefinition(string $key): array
{
    return ldIn(fn () => Form::query()->where('key', $key)->firstOrFail()->currentVersion->definition);
}

/**
 * The published forms a district pastor fills, from the files (one case per form). The church's
 * weekly report (D97, a church treasurer's) has its own end-to-end tests in Phase11WeeklyTest.
 */
function ldPublishedForms(): array
{
    $files = array_filter(glob(dirname(__DIR__, 3).'/database/forms/*.json'),
        fn ($f) => (json_decode((string) file_get_contents($f), true)['subject_level'] ?? null) !== 'church');
    $keys = array_values(array_map(fn ($f) => basename($f, '.json'), $files));
    sort($keys);

    return $keys;
}

test('the report details name who received it, and null before it is received (L123)', function () {
    $receiver = $this->makeUser('president');
    $received = ldStored('district_monthly', 'monthly', ['received_at' => now(), 'received_by' => $receiver->id]);
    $notYet = ldStored('sabbath_school_q', 'quarterly');
    $viewer = $this->makeUser('president');

    $this->getJson("/api/v1/submissions/{$received->id}", ldHeaders($viewer))->assertOk()
        ->assertJsonPath('submission.received_by', ['id' => $receiver->id, 'name' => $receiver->name]);
    $this->getJson("/api/v1/submissions/{$notYet->id}", ldHeaders($viewer))->assertOk()
        ->assertJsonPath('submission.received_by', null);
});

test('stewardship: the pastor and the treasurer confirm under "Signatures and Rubber Stamp"; no typed treasurer name (L124, D3)', function () {
    $definition = ldDefinition('stewardship_q');
    $inner = collect($definition['sections'][0]['block_sections'])->keyBy('key');

    expect($inner['sign']['title']['en'])->toBe('Signatures and Rubber Stamp')
        ->and(array_column($inner['sign']['fields'], 'key'))->toBe(['declaration'])
        ->and($inner['sign_off']['entries'])->toBe([
            ['role' => 'pastor', 'label' => ['en' => 'District Leader']],
            ['role' => 'treasurer', 'label' => ['en' => 'Local church Treasurer']],
        ])
        // The sign-off follows the heading directly, so the confirmations print in its place.
        ->and(array_search('sign_off', $inner->keys()->all(), true))->toBe(array_search('sign', $inner->keys()->all(), true) + 1);

    // The paper prints both confirmation lines under the heading, dotted until confirmed.
    $submission = ldStored('stewardship_q', 'quarterly', ['answers' => ['church' => ['_district' => ['sign' => ['declaration' => true]]]]]);
    $model = ldIn(fn () => PaperData::build($submission->fresh(), $this->makeUser('president')));
    $kinds = collect($model['blocks'])->map(fn ($b) => [$b['kind'], $b['title'] ?? null])->all();
    $heading = collect($kinds)->search(fn ($k) => $k === ['section_title', 'Signatures and Rubber Stamp']);
    $signOff = collect($model['blocks'])->firstWhere('kind', 'sign_off');
    expect($heading)->not->toBeFalse()
        ->and(array_column($signOff['entries'], 'role'))->toBe(['pastor', 'treasurer'])
        ->and(array_column($signOff['entries'], 'name'))->toBe([null, null])
        ->and(json_encode($model))->not->toContain('Local church Treasurer, Name');
});

test('development_h keeps typed names for its signers who are not app users; only the district leader confirms (L125)', function () {
    $sections = collect(ldDefinition('development_h')['sections'])->keyBy('key');

    expect(collect($sections['sign']['fields'])->pluck('type', 'key')->all())
        ->toBe(['dev_director' => 'text', 'treasurer' => 'text', 'declaration' => 'declaration'])
        ->and($sections['sign_off']['entries'])->toHaveCount(1)
        ->and($sections['sign_off']['entries'][0]['role'])->toBe('submitter');
});

test('labels follow the INVENTORY corrections, keys unchanged (L127)', function () {
    $women = collect(ldDefinition('womens_ministries_q')['sections'])->flatMap(fn ($s) => $s['fields'] ?? [])->keyBy('key');
    expect($women['reclaimed']['label']['en'])->toBe('Reclaimed Members')
        ->and($women['training_seminars']['label']['en'])->toBe('Training Seminars');

    $projects = collect(ldDefinition('development_h')['sections'])->firstWhere('key', 'projects');
    $rows = collect([...($projects['rows'] ?? []), ...($projects['fields'] ?? [])])->keyBy('key');
    expect($rows['p_p']['label']['en'])->toContain('fundraisers')->not->toContain('fundraisings')
        ->and($rows['p_q']['label']['en'])->toBe('Total amount generated from local church development fundraisers');
});

test('the demo dataset fills and saves every published form, keyless headings included', function (string $key) {
    if (in_array($key, ['womens_ministries_q', 'church_monthly'], true)) {
        // Their current versions govern from Q1 2027 (L118, D70).
        $this->onDate('2027-04-15 10:00:00');
    }
    $district = $this->district('Makerere');
    ldIn(function () use ($district) {
        foreach (['LD Church One', 'LD Church Two'] as $name) {
            Church::query()->create(['district_id' => $district->id, 'name' => $name, 'type' => 'organised']);
        }
    });
    $pastor = $this->makeUser('district_pastor', $district);
    $form = ldIn(fn () => Form::query()->where('key', $key)->firstOrFail());
    $period = ldIn(fn () => Period::query()->where('cycle', $form->currentVersion->cycle)->where('ends_on', '<', now()->toDateString())
        ->orderByDesc('starts_on')->get()->first(fn (Period $p) => $form->versionForPeriod($p)?->subject_level === 'district'));
    $draft = ldIn(fn () => SubmissionService::draft($pastor, $form, $period));

    $seeder = new DemoDataSeeder;
    $answers = (fn (Submission $s) => $this->generateAnswers($s))->call($seeder, $draft);
    $saved = ldIn(fn () => SubmissionService::saveDraft($draft, $answers, [], $pastor));

    expect($saved->answers)->toBeArray()->not->toBe([]);
    // No answer is stored under a keyless marker.
    foreach ($draft->formVersion->definition['sections'] as $section) {
        foreach ($section['fields'] ?? [] as $field) {
            if (! isset($field['key'])) {
                expect(array_keys($saved->answers[$section['key']] ?? []))->not->toContain('');
            }
        }
    }
})->with(ldPublishedForms());
