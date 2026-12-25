<?php

use App\Forms\DefinitionUpgrader;
use App\Models\Form;
use App\Models\FormVersion;
use App\Models\Period;
use App\Services\SubmissionService;
use App\Support\CurrentConference;
use Database\Seeders\FormSeeder;
use Illuminate\Support\Collection;

/** The seeded database publishes every definition in database/forms/. */
test('the form seeder publishes all form definitions', function () {
    // Counted from the folder, not a constant: adding a definition must not break this test.
    $files = glob(database_path('forms/*.json'));
    expect($files)->not->toBeEmpty();

    foreach ($files as $file) {
        $key = basename($file, '.json');
        $form = Form::withoutGlobalScope('conference')->where('key', $key)->first();
        expect($form, "form '{$key}' was not published")->not->toBeNull()
            ->and($form->status)->toBe('published')
            ->and($form->current_version_id)->not->toBeNull();
    }
});

/** FormSeeder's own publish step (the one `db:seed --class=FormSeeder` runs per file). */
function b2Publish(array $definition): void
{
    $conference = test()->cuc();
    app(CurrentConference::class)->within($conference->id, function () use ($definition) {
        (new ReflectionMethod(FormSeeder::class, 'publish'))->invoke(new FormSeeder, $definition);
    });
}

function b2Versions(string $key): Collection
{
    return FormVersion::withoutGlobalScope('conference')
        ->whereHas('form', fn ($q) => $q->withoutGlobalScope('conference')->where('key', $key))
        ->orderBy('version')->get();
}

/** The seeded database holds both Women's versions: the zone one (history) and the district one (L118). */
test('a fresh database gets the Women\'s zone version, then its district version', function () {
    $versions = b2Versions('womens_ministries_q');
    expect($versions->pluck('subject_level')->all())->toBe(['zone', 'district'])
        ->and($versions->pluck('version')->all())->toBe([1, 2])
        ->and(DefinitionUpgrader::isV2(json_decode($versions[0]->getRawOriginal('definition'), true)))->toBeFalse()
        ->and($versions[1]->getRawOriginal('definition'))->toBe(json_encode(
            json_decode(file_get_contents(database_path('forms/womens_ministries_q.json')), true), JSON_THROW_ON_ERROR));
});

/** L108, D45: a changed file is a new version; old versions and the drafts on them are never touched. */
test('republishing a changed definition adds a version and keeps old versions and drafts pinned', function () {
    $district = $this->district('Makerere');
    $pastor = $this->makeUser('district_pastor', $district);
    $form = Form::withoutGlobalScope('conference')->where('key', 'youth_q')->firstOrFail();
    $period = Period::withoutGlobalScope('conference')->where('cycle', 'quarterly')
        ->where('starts_on', '<=', now()->toDateString())->orderByDesc('starts_on')->firstOrFail();
    $draft = app(CurrentConference::class)->within($form->conference_id,
        fn () => SubmissionService::draft($pastor, $form, $period));
    $before = b2Versions('youth_q');
    $oldRow = $before->last()->getRawOriginal('definition');

    $changed = json_decode(file_get_contents(database_path('forms/youth_q.json')), true);
    $changed['print']['font_pt'] = 11;
    b2Publish($changed);
    b2Publish($changed); // the same file again: same checksum, nothing new

    $after = b2Versions('youth_q');
    expect($after)->toHaveCount($before->count() + 1)
        ->and($after->last()->version)->toBe($before->last()->version + 1)
        ->and($after->last()->created_by)->toBeNull()
        ->and($after->firstWhere('id', $before->last()->id)->getRawOriginal('definition'))->toBe($oldRow)
        ->and($form->fresh()->current_version_id)->toBe($after->last()->id)
        ->and($draft->fresh()->form_version_id)->toBe($before->last()->id);
});

/** A current version published through the form builder is never replaced by the seeder. */
test('the seeder skips a form whose current version was made in the form builder', function () {
    $admin = $this->makeUser('it_admin');
    $form = Form::withoutGlobalScope('conference')->where('key', 'youth_m')->firstOrFail();
    FormVersion::withoutGlobalScope('conference')->whereKey($form->current_version_id)->update(['created_by' => $admin->id]);
    $count = b2Versions('youth_m')->count();

    $changed = json_decode(file_get_contents(database_path('forms/youth_m.json')), true);
    $changed['print']['font_pt'] = 11;
    b2Publish($changed);

    expect(b2Versions('youth_m'))->toHaveCount($count)
        ->and($form->fresh()->current_version_id)->toBe($form->current_version_id);
});

/** Running the whole seeder again adds nothing: history files only go into a form with no version. */
test('running the form seeder again publishes nothing new', function () {
    $count = FormVersion::withoutGlobalScope('conference')->count();
    $this->seed(FormSeeder::class);

    expect(FormVersion::withoutGlobalScope('conference')->count())->toBe($count);
});
