<?php

use App\Models\Form;
use App\Models\Period;
use App\Models\Posting;
use App\Models\Submission;
use App\Models\SubmissionRevision;
use App\Models\SubmissionSignoff;
use App\Models\User;
use App\Services\Export\PaperData;
use App\Support\CurrentConference;
use Spatie\Permission\PermissionRegistrar;

/*
 * R3 (L124, D3, D24): the stewardship report is a district report, so nothing records a pastor or
 * treasurer confirmation on it yet. Until the Lead decides how it is recorded, the District Leader
 * line prints the district pastor (or associate) who sent the version, with the date it was sent;
 * a recorded pastor confirmation wins, and a sender who is not of the district's pastorate leaves
 * the line dotted. The treasurer's line stays dotted.
 */

function ssIn(callable $fn): mixed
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

/** A stewardship report of quarter $quarter of 2026 for Makerere, two churches, sent by $sender (a submit revision). */
function ssSent(User $sender, int $quarter = 3): Submission
{
    return ssIn(function () use ($sender, $quarter) {
        $district = test()->district('Makerere');
        $period = Period::query()->where('cycle', 'quarterly')->where('year', 2026)->where('number', $quarter)->firstOrFail();
        $form = Form::query()->where('key', 'stewardship_q')->firstOrFail();
        $answers = ['church' => [
            'c1' => ['_church_id' => 920001, '_church_name' => 'Kasubi', 'sign' => ['declaration' => true]],
            'c2' => ['_church_id' => 920002, '_church_name' => 'Nateete', 'sign' => ['declaration' => true]],
        ]];
        $submission = Submission::query()->create([
            'form_id' => $form->id, 'form_version_id' => ($form->versionForPeriod($period) ?? $form->currentVersion)->id,
            'period_id' => $period->id, 'subject_type' => 'district', 'district_id' => $district->id, 'zone_id' => $district->zone_id,
            'status' => 'submitted', 'answers' => $answers, 'reference_no' => 'SS-'.$sender->id,
            'submitted_at' => now(), 'submitted_by' => $sender->id,
        ]);
        SubmissionRevision::create([
            'conference_id' => $submission->conference_id, 'submission_id' => $submission->id, 'version' => 1,
            'snapshot' => ['answers' => $answers, 'status' => 'submitted', 'warnings' => [], 'warning_notes' => []],
            'action' => 'submit', 'actor_id' => $sender->id,
        ]);

        return $submission->fresh();
    });
}

/** @return list<array<string, mixed>> the sign-off entries of every church block */
function ssEntries(Submission $submission, User $viewer): array
{
    $model = ssIn(fn () => PaperData::build($submission, $viewer));

    return collect($model['blocks'])->where('kind', 'sign_off')->pluck('entries')->all();
}

test('a sent stewardship report prints the district leader who sent it, with the date, under every church (R3)', function () {
    $district = $this->district('Makerere');
    $president = $this->makeUser('president');
    $at = now()->setTimezone('Africa/Kampala')->format('Y-m-d');

    foreach (['district_pastor' => 3, 'associate_pastor' => 2] as $position => $quarter) {
        $pastor = $this->makeUser('district_pastor', $district, $position);
        $blocks = ssEntries(ssSent($pastor, $quarter), $president);
        expect($blocks)->toHaveCount(2);
        foreach ($blocks as $entries) {
            $byRole = collect($entries)->keyBy('role');
            expect($byRole['pastor']['label'])->toBe('District Leader')
                ->and($byRole['pastor']['name'])->toBe($pastor->name, $position)
                ->and(substr((string) $byRole['pastor']['at'], 0, 10))->toBe($at)
                // Nothing records the church treasurer on a district report: the line stays dotted.
                ->and($byRole['treasurer']['name'])->toBeNull()
                ->and($byRole['treasurer']['at'])->toBeNull();
        }
    }
});

test('a recorded pastor confirmation wins over the sender; a sender outside the district\'s pastorate is not printed (R3)', function () {
    $district = $this->district('Makerere');
    $president = $this->makeUser('president');
    $pastor = $this->makeUser('district_pastor', $district);

    // Confirmed in the app by another associate: that confirmation prints.
    $associate = $this->makeUser('district_pastor', $district, 'associate_pastor');
    $sent = ssSent($pastor);
    ssIn(fn () => SubmissionSignoff::query()->create([
        'conference_id' => $sent->conference_id, 'submission_id' => $sent->id, 'side' => 'pastor', 'user_id' => $associate->id, 'signed_at' => now(),
    ]));
    expect(collect(ssEntries($sent->fresh(), $president)[0])->keyBy('role')['pastor']['name'])->toBe($associate->name);

    // A pastor of another district, and an officer, are not this district's leader.
    $other = $this->makeUser('district_pastor', $this->district('Masaka'));
    foreach ([2 => $other, 1 => $president] as $quarter => $sender) {
        expect(collect(ssEntries(ssSent($sender, $quarter), $president)[0])->keyBy('role')['pastor']['name'])->toBeNull();
    }

    // A pastor whose posting there had ended before the send is not printed either.
    $former = $this->makeUser('district_pastor');
    ssIn(fn () => Posting::query()->create([
        'user_id' => $former->id, 'post_type' => 'district', 'district_id' => $district->id, 'position' => 'district_pastor',
        'status' => 'ended', 'starts_on' => now()->subYear()->toDateString(), 'ends_on' => now()->subMonth()->toDateString(),
    ]));
    expect(collect(ssEntries(ssSent($former, 4), $president)[0])->keyBy('role')['pastor']['name'])->toBeNull();
});
