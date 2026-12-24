<?php

use App\Models\Church;
use App\Models\District;
use App\Models\Form;
use App\Models\Period;
use App\Services\Export\PaperData;
use App\Services\Structure\StructureTimeline;
use App\Services\SubmissionService;
use App\Support\CurrentConference;
use Spatie\Permission\PermissionRegistrar;

/*
 * R11: the District Leader's A items "Number of Organized Churches", "Companies" and
 * "Congregations" are read-only prefills from the church register (L82). They are set when the
 * draft is created; a save that does not echo them back (the app, the demo seeder) used to drop
 * them, so the print showed blanks. Now a read-only prefilled value is the server's: a save keeps
 * it, never takes the client's figure, and fills it again when an earlier save had dropped it.
 */

function ropIn(callable $fn): mixed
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

test('the register counts of a District Leader draft survive every save and print in section A (R11)', function () {
    $period = ropIn(fn () => Period::query()->where('cycle', 'monthly')->where('year', 2026)->where('number', 10)->firstOrFail());
    $start = $period->starts_on->toDateString();
    $district = $this->district('Makerere');
    // Churches of the register, listed from the conference's first period (two organised, one company).
    ropIn(function () use ($district) {
        foreach ([['ROP Kasubi', 'organised'], ['ROP Nateete', 'organised'], ['ROP Mengo', 'company']] as [$name, $type]) {
            Church::query()->create(['district_id' => $district->id, 'name' => $name, 'type' => $type]);
        }
    });
    $listed = StructureTimeline::churchIds($district->id, $start, $this->cuc()->id);
    $types = Church::withoutGlobalScope('conference')->whereIn('id', $listed)->pluck('type')->countBy();
    $expected = ['a_organised_churches' => (int) ($types['organised'] ?? 0), 'a_companies' => (int) ($types['company'] ?? 0), 'a_congregations' => count($listed)];
    expect($expected['a_organised_churches'])->toBeGreaterThanOrEqual(2)->and($expected['a_companies'])->toBeGreaterThanOrEqual(1);

    $pastor = $this->makeUser('district_pastor', $district);
    $draft = ropIn(fn () => SubmissionService::draft($pastor, Form::query()->where('key', 'district_monthly')->firstOrFail(), $period));
    expect($draft->answers['a'])->toMatchArray($expected);

    // A full replace without the counts and with a forged figure, as a client could send.
    $answers = $draft->answers;
    unset($answers['a']['a_companies'], $answers['a']['a_congregations']);
    $answers['a']['a_organised_churches'] = 999;
    $answers['a']['a_members'] = 321;
    $saved = ropIn(fn () => SubmissionService::saveDraft($draft, $answers, [], $pastor));
    expect($saved->answers['a'])->toMatchArray([...$expected, 'a_members' => 321]);

    // A draft an earlier save left without them (the demo report #86) gets them back on its next save.
    ropIn(fn () => $saved->forceFill(['answers' => [...$saved->answers, 'a' => ['a_members' => 321]]])->save());
    $healed = ropIn(fn () => SubmissionService::saveDraft($saved->fresh(), ['a' => ['a_members' => 322]], [], $pastor));
    expect($healed->answers['a'])->toMatchArray([...$expected, 'a_members' => 322]);

    // The paper model of the draft prints them; the leader and the date wait for the send.
    $lines = collect(collect(ropIn(fn () => PaperData::build($healed->fresh(), $this->makeUser('president')))['blocks'])
        ->firstWhere(fn ($b) => $b['kind'] === 'lines' && $b['section'] === 'a')['items'])->keyBy('label');
    expect($lines['Number of Organized Churches']['value'])->toBe((string) $expected['a_organised_churches'])
        ->and($lines['Number of Companies']['value'])->toBe((string) $expected['a_companies'])
        ->and($lines['Number of Congregations']['value'])->toBe((string) $expected['a_congregations'])
        ->and($lines['Church District']['value'])->toBe($district->name)
        ->and($lines['Name of District Leader']['value'])->toBeNull()
        ->and($lines['Date of Submission']['value'])->toBeNull();
});
