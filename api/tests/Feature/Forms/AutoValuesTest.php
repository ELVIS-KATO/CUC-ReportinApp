<?php

use App\Models\Department;
use App\Models\Form;
use App\Models\Period;
use App\Models\Posting;
use App\Models\Submission;
use App\Models\SubmissionRevision;
use App\Models\User;
use App\Services\Export\PaperData;
use App\Support\ConferenceClock;
use App\Support\CurrentConference;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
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

test('a viewer cut from a section gets no auto values from it, as its print has none (L135, D27, R3-8)', function () {
    $district = $this->district('Makerere');
    $sent = avReport('district_monthly', 'monthly', 'submitted', $this->makeUser('district_pastor', $district));

    // Personal Ministries is routed to A, C and F: it gets A's values.
    $seesA = $this->makeUser('departmental_director');
    $this->postToUnit($seesA, 'personal_ministry_amr_men');
    $this->getJson("/api/v1/submissions/{$sent->id}", avHeaders($seesA))->assertOk()
        ->assertJson(['submission' => ['auto_values' => ['a.a_district' => $district->name, 'a.a_zone' => $district->zone->name]]]);

    // Education is routed to A and G; without its A row it sees G only, and gets nothing from A.
    $cut = $this->makeUser('departmental_director');
    $this->postToUnit($cut, 'education_parl');
    avIn(fn () => DB::table('form_audiences')->where('form_id', $sent->form_id)->where('section_key', 'a')
        ->where('department_id', Department::query()->where('key', 'education_parl')->value('id'))->delete());

    $response = $this->getJson("/api/v1/submissions/{$sent->id}", avHeaders($cut))->assertOk();
    expect(collect($response->json('submission.definition.sections'))->pluck('key')->all())->not->toContain('a')
        ->and($response->getContent())->toContain('"auto_values":{}');
    $printed = avIn(fn () => PaperData::build($sent, $cut));
    expect(collect($printed['blocks'])->pluck('section')->filter()->unique()->values()->all())->not->toContain('a');
});

test('a returned, resubmitted and edited report names the sender of the latest send, as its print (L135, L133, R3-8)', function () {
    $district = $this->district('Makerere');
    $pastor = $this->makeUser('district_pastor', $district);
    $associate = $this->makeUser('district_pastor', $district, Posting::ASSOCIATE_PASTOR);
    $president = $this->makeUser('president');
    $sent = avReport('district_monthly', 'monthly', 'submitted', $pastor);
    $leader = fn (Submission $s) => [
        $this->getJson("/api/v1/submissions/{$s->id}", avHeaders($president))->assertOk()->json('submission.auto_values'),
        avPrinted($s->fresh(), 'a'),
    ];

    // Returned: the report is the pastor's last send until it is sent again.
    $returned = $this->postJson("/api/v1/submissions/{$sent->id}/return", ['note' => 'Please check the members.'], avHeaders($president))
        ->assertOk()->json('submission');
    expect($returned['status'])->toBe('returned')->and($returned['auto_values']['a.a_leader_name'])->toBe($pastor->name);
    [$auto, $printed] = $leader($sent);
    expect($auto['a.a_leader_name'])->toBe($pastor->name)->and($printed['Name of District Leader'])->toBe($pastor->name)
        ->and($auto['a.a_submission_date'])->toBe($printed['Date of Submission']);

    // Resubmitted by the associate a day later, then edited by the President: the associate sent it.
    $this->travel(1)->days();
    avIn(function () use ($sent, $associate, $president) {
        $sent->refresh()->forceFill(['status' => 'submitted', 'submitted_by' => $associate->id, 'submitted_at' => now()])->save();
        foreach ([['resubmit', $associate], ['edit', $president]] as [$action, $actor]) {
            SubmissionRevision::create([
                'conference_id' => $sent->conference_id, 'submission_id' => $sent->id, 'version' => $sent->revisions()->max('version') + 1,
                'snapshot' => ['answers' => [], 'status' => 'submitted', 'warnings' => [], 'warning_notes' => []],
                'action' => $action, 'actor_id' => $actor->id,
            ]);
        }
    });
    expect($sent->fresh()->status)->toBe('submitted');
    [$auto, $printed] = $leader($sent);
    expect($auto['a.a_leader_name'])->toBe($associate->name)
        ->and($printed['Name of District Leader'])->toBe($associate->name)
        ->and($auto['a.a_submission_date'])->toBe($printed['Date of Submission'])
        ->and($auto['a.a_submission_date'])->toBe(now()->setTimezone(ConferenceClock::timezone((int) $sent->conference_id))->format('d/m/Y'));
});
