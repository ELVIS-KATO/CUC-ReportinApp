<?php

use App\Models\Form;
use App\Models\Period;
use App\Models\Submission;
use App\Models\SubmissionRevision;
use App\Models\User;
use App\Services\Export\PaperData;
use App\Support\CurrentConference;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\PermissionRegistrar;

/*
 * L135: the fill screen shows the values the system fills in. GET /submissions/{id} carries
 * `auto_values`, "<section>.<field>" => text, for the `auto` fields with a `source` (leader,
 * district, zone, date, the Women's entity), the same text the print shows; a value the print
 * leaves dotted (a draft's leader and date) is left out.
 */

function avIn(callable $fn): mixed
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

function avHeaders(User $user): array
{
    Auth::forgetGuards();

    return test()->tokenHeaders($user);
}

/** A Makerere report of the form's current version; a sent one has the submit revision of $sender. */
function avReport(string $formKey, string $cycle, string $status, ?User $sender = null): Submission
{
    return avIn(function () use ($formKey, $cycle, $status, $sender) {
        $district = test()->district('Makerere');
        $form = Form::query()->where('key', $formKey)->firstOrFail();
        $period = Period::query()->where('cycle', $cycle)->where('starts_on', '<=', now()->toDateString())->orderByDesc('starts_on')->firstOrFail();
        $submission = Submission::query()->create([
            'form_id' => $form->id, 'form_version_id' => $form->currentVersion->id, 'period_id' => $period->id,
            'subject_type' => 'district', 'district_id' => $district->id, 'zone_id' => $district->zone_id,
            'status' => $status, 'answers' => [], 'reference_no' => $status === 'draft' ? null : 'AV-'.$formKey,
            'submitted_at' => $status === 'draft' ? null : now(), 'submitted_by' => $sender?->id,
        ]);
        if ($status !== 'draft') {
            SubmissionRevision::create([
                'conference_id' => $submission->conference_id, 'submission_id' => $submission->id, 'version' => 1,
                'snapshot' => ['answers' => [], 'status' => 'submitted', 'warnings' => [], 'warning_notes' => []],
                'action' => 'submit', 'actor_id' => $sender?->id,
            ]);
        }

        return $submission->fresh();
    });
}

/** The printed value of each `lines` item of a section, by label. */
function avPrinted(Submission $submission, string $section): array
{
    $model = avIn(fn () => PaperData::build($submission, test()->makeUser('president')));

    return collect($model['blocks'])->filter(fn ($b) => $b['kind'] === 'lines' && $b['section'] === $section)
        ->flatMap(fn ($b) => $b['items'])->pluck('value', 'label')->all();
}

test('a sent District Leader report gives the fill screen the leader, district, zone and date the print shows (L135)', function () {
    $district = $this->district('Makerere');
    $pastor = $this->makeUser('district_pastor', $district);
    $sent = avReport('district_monthly', 'monthly', 'submitted', $pastor);

    $auto = $this->getJson("/api/v1/submissions/{$sent->id}", avHeaders($this->makeUser('president')))
        ->assertOk()->json('submission.auto_values');
    $printed = avPrinted($sent, 'a');

    expect($auto)->toBe([
        'a.a_leader_name' => $pastor->name,
        'a.a_district' => $district->name,
        'a.a_zone' => $district->zone->name,
        'a.a_submission_date' => $printed['Date of Submission'],
    ])
        ->and($printed['Name of District Leader'])->toBe($pastor->name)
        ->and($printed['Church District'])->toBe($district->name)
        ->and($printed['Station/Zone'])->toBe($district->zone->name)
        ->and($auto['a.a_submission_date'])->toMatch('#^\d{2}/\d{2}/\d{4}$#');
});

test('a draft has no leader or date yet, as its print; the district and zone are there (L135)', function () {
    $district = $this->district('Makerere');
    $pastor = $this->makeUser('district_pastor', $district);
    $draft = avReport('district_monthly', 'monthly', 'draft');

    $this->getJson("/api/v1/submissions/{$draft->id}", avHeaders($pastor))->assertOk()
        ->assertJsonPath('submission.auto_values', ['a.a_district' => $district->name, 'a.a_zone' => $district->zone->name]);
    $printed = avPrinted($draft, 'a');
    expect($printed['Name of District Leader'])->toBeNull()->and($printed['Date of Submission'])->toBeNull();

    // Every full submission payload carries it, the save answer too.
    $this->putJson("/api/v1/submissions/{$draft->id}", ['answers' => ['a' => ['a_members' => 120]]], avHeaders($pastor))
        ->assertOk()->assertJsonPath('submission.auto_values', ['a.a_district' => $district->name, 'a.a_zone' => $district->zone->name]);
});

test('the Women\'s report gives the entity name; a form without auto fields gives an empty object (L135)', function () {
    $district = $this->district('Makerere');
    $womens = avReport('womens_ministries_q', 'quarterly', 'submitted', $this->makeUser('district_pastor', $district));
    $president = $this->makeUser('president');

    $this->getJson("/api/v1/submissions/{$womens->id}", avHeaders($president))->assertOk()
        ->assertJsonPath('submission.auto_values', ['report.entity' => $district->name]);
    // The print shows the same name in the entity cell of the report's section.
    $cells = collect(avIn(fn () => PaperData::build($womens, $president))['blocks'])->where('section', 'report')
        ->flatMap(fn ($b) => [...collect($b['rows'] ?? [])->flatMap(fn ($r) => $r['cells']), ...($b['items'] ?? [])]);
    expect($cells->contains(fn ($c) => ($c['text'] ?? $c['value'] ?? null) === $district->name))->toBeTrue();

    $youth = avReport('youth_m', 'monthly', 'submitted', $this->makeUser('district_pastor', $district));
    $response = $this->getJson("/api/v1/submissions/{$youth->id}", avHeaders($president))->assertOk();
    expect($response->getContent())->toContain('"auto_values":{}');
});
