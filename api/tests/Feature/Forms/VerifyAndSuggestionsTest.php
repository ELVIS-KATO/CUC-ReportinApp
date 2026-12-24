<?php

use App\Models\AuditLog;
use App\Models\Church;
use App\Models\Conference;
use App\Models\Form;
use App\Models\Period;
use App\Models\Submission;
use App\Models\SubmissionRevision;
use App\Models\User;
use App\Services\SubmissionService;
use App\Support\CurrentConference;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/*
 * L112, D13: the verify code printed on every sent version opens that version for viewers allowed
 * to see the report, and nobody else learns anything from it. D72, L113: "Fill from other reports"
 * offers figures the quarter's sent reports already hold, for blank cells only.
 */

function vfIn(callable $fn): mixed
{
    return app(CurrentConference::class)->within(test()->cuc()->id, $fn);
}

function vfHeaders(User $user): array
{
    Auth::forgetGuards();

    return test()->tokenHeaders($user);
}

/** A sabbath school quarterly report filled and sent through the service. */
function vfSent(User $pastor): Submission
{
    return vfIn(function () use ($pastor) {
        $form = Form::query()->where('key', 'sabbath_school_q')->firstOrFail();
        $period = Period::query()->where('cycle', 'quarterly')->where('starts_on', '<=', now()->toDateString())
            ->orderByDesc('starts_on')->firstOrFail();
        $submission = SubmissionService::draft($pastor, $form, $period);
        $answers = [
            'head' => ['coordinator_name' => 'Jane Nansubuga', 'coordinator_contact' => '0772000111'],
            'a' => ['a1' => 2, 'a2' => 1, 'a3' => 5, 'a5' => 3, 'a6' => 4, 'a7' => 5],
            'j' => ['j1' => 8, 'j2' => 5, 'j3' => 10, 'j4' => 6],
            'h' => ['h1' => 0, 'h2' => 0, 'h3' => 0, 'h4' => 0],
            'l' => ['l_declaration' => true, 'l_leader_name' => 'Test Pastor'],
        ];
        foreach (['b' => 9, 'c' => 9, 'd' => 7, 'e' => 8, 'f' => 6, 'g' => 7, 'i' => 6] as $section => $count) {
            for ($n = 1; $n <= $count; $n++) {
                $answers[$section]["{$section}{$n}"] = 0;
            }
        }
        SubmissionService::saveDraft($submission, $answers);
        $warnings = collect(SubmissionService::preview($submission->fresh())['violations'])->where('severity', 'warning')->pluck('id')->all();

        return SubmissionService::submit($submission->fresh(), $pastor, $warnings);
    });
}

function vfToken(Submission $submission, string $action = 'submit'): SubmissionRevision
{
    return vfIn(fn () => SubmissionRevision::query()->where('submission_id', $submission->id)->where('action', $action)->latest('version')->firstOrFail());
}

// ---------------------------------------------------------------- GET /verify/{token}

test('a verify code opens that version for allowed viewers and says when a later version exists', function () {
    $pastor = $this->makeUser('district_pastor', $this->district('Makerere'));
    $sent = vfSent($pastor);
    $first = vfToken($sent);
    $officer = $this->makeUser('president');

    $response = $this->getJson("/api/v1/verify/{$first->verify_token}", vfHeaders($officer))->assertOk();
    expect($response->json('verify'))->toMatchArray([
        'submission_id' => $sent->id, 'reference_no' => $sent->reference_no, 'revision' => $first->version,
        'latest_revision' => $first->version, 'is_latest' => true, 'period' => $sent->period->label, 'subject' => 'Makerere',
    ])
        ->and($response->json('verify.form.key'))->toBe('sabbath_school_q')
        ->and($response->json('verify.sent_at'))->toBeString()
        ->and($response->json('paper.footer.verify.code'))->toBe($first->verify_token)
        ->and($response->json('paper.submission.revision'))->toBe($first->version);

    // The pastor's own report, from the district: allowed too.
    $this->getJson("/api/v1/verify/{$first->verify_token}", vfHeaders($pastor))->assertOk();

    // Audited, the code itself never written down.
    $audit = AuditLog::withoutGlobalScope('conference')->where('action', 'submission.verify')->where('subject_id', (string) $sent->id)->latest('id')->firstOrFail();
    expect($audit->meta['revision'])->toBe($first->version)
        ->and(json_encode($audit->meta))->not->toContain($first->verify_token);

    // An edit makes a new version with its own code; the first print now says it is not the latest.
    $this->postJson("/api/v1/submissions/{$sent->id}/edits", ['answers' => ['a' => ['a1' => 6]], 'changed_paths' => ['a.a1']], vfHeaders($pastor))->assertOk();
    $edit = vfToken($sent, 'edit');
    expect($edit->verify_token)->toMatch('/^[A-Za-z0-9]{32}$/')->not->toBe($first->verify_token);
    $old = $this->getJson("/api/v1/verify/{$first->verify_token}", vfHeaders($officer))->assertOk();
    expect($old->json('verify'))->toMatchArray(['revision' => $first->version, 'latest_revision' => $edit->version, 'is_latest' => false]);
    $new = $this->getJson("/api/v1/verify/{$edit->verify_token}", vfHeaders($officer))->assertOk();
    expect($new->json('verify.is_latest'))->toBeTrue()->and($new->json('paper.footer.edited.count'))->toBe(1);
});

test('anyone else, an unknown, a malformed or another conference\'s code gets the same plain not available', function () {
    $pastor = $this->makeUser('district_pastor', $this->district('Makerere'));
    $sent = vfSent($pastor);
    $token = vfToken($sent)->verify_token;
    $expected = ['error' => ['code' => 'not_available', 'message' => 'This report is not available to you.', 'details' => null]];

    $outsider = $this->makeUser('district_pastor', $this->district('Wakiso'));
    $admin = $this->makeUser('it_admin'); // no report-viewing permission (D62)
    $refused = $this->getJson("/api/v1/verify/{$token}", vfHeaders($outsider))->assertNotFound()->json();
    $this->getJson("/api/v1/verify/{$token}", vfHeaders($admin))->assertNotFound()->assertExactJson($expected);
    $unknown = $this->getJson('/api/v1/verify/'.Str::random(32), vfHeaders($outsider))->assertNotFound()->json();
    $malformed = $this->getJson('/api/v1/verify/not-a-code', vfHeaders($outsider))->assertNotFound()->json();
    expect($refused)->toBe($expected)->and($unknown)->toBe($expected)->and($malformed)->toBe($expected);

    // A code of another conference's report is unknown here.
    $other = Conference::query()->create(['name' => 'Other Conference VF', 'slug' => 'other-vf']);
    DB::table('submission_revisions')->where('verify_token', $token)->update(['conference_id' => $other->id]);
    $this->getJson("/api/v1/verify/{$token}", vfHeaders($this->makeUser('president')))->assertNotFound()->assertExactJson($expected);

    // Sign-in is required.
    Auth::forgetGuards();
    $this->getJson("/api/v1/verify/{$token}")->assertUnauthorized();
});

test('verify is rate limited per user', function () {
    $user = $this->makeUser('president');
    $headers = vfHeaders($user);
    for ($i = 0; $i < 30; $i++) {
        $this->getJson('/api/v1/verify/'.Str::random(32), $headers)->assertNotFound();
    }
    $this->getJson('/api/v1/verify/'.Str::random(32), $headers)->assertStatus(429);
});

// ---------------------------------------------------------------- GET /submissions/{id}/suggestions (D72)

test('fill from other reports offers the quarter\'s sent figures for blank cells only', function () {
    $this->onDate(TestCase::BEFORE_2027);
    $district = $this->district('Makerere');
    $pastor = $this->makeUser('district_pastor', $district);
    $q1 = vfIn(fn () => Period::query()->where('cycle', 'quarterly')->where('year', 2027)->where('number', 1)->firstOrFail());
    vfIn(function () use ($district) {
        foreach (['VF Church One', 'VF Church Two'] as $name) {
            Church::query()->create(['district_id' => $district->id, 'name' => $name, 'type' => 'organised']);
        }
    });
    $draft = vfIn(fn () => SubmissionService::draft($pastor, Form::query()->where('key', 'church_monthly')->firstOrFail(), $q1));
    $rows = collect($draft->answers['stats'])->filter(fn ($r, $k) => $k !== '_totals' && is_array($r) && isset($r['_church_id']));
    expect($rows->count())->toBeGreaterThan(1);
    [$firstKey, $secondKey] = $rows->keys()->take(2)->all();
    $firstChurch = (int) $rows[$firstKey]['_church_id'];
    $secondChurch = (int) $rows[$secondKey]['_church_id'];

    // The pastor already typed the second church's membership: never offered again.
    $answers = $draft->answers;
    $answers['stats'][$secondKey]['memberships'] = 60;
    $draft->forceFill(['answers' => $answers])->save();

    $stored = fn (string $key, array $answers, int $districtId, string $status = 'submitted') => vfIn(function () use ($key, $answers, $districtId, $status, $q1) {
        $form = Form::query()->where('key', $key)->firstOrFail();

        return Submission::query()->create([
            'form_id' => $form->id, 'form_version_id' => $form->current_version_id, 'period_id' => $q1->id,
            'subject_type' => 'district', 'district_id' => $districtId, 'status' => $status, 'answers' => $answers,
            'reference_no' => $status === 'draft' ? null : 'VF-'.$key.'-'.$districtId, 'submitted_at' => now(),
        ]);
    });
    $stats = $stored('secretary_stats_q', ['stats' => [
        'r1' => ['_church_id' => $firstChurch, '_church_name' => 'One', '3c' => 55, '4a' => 2],
        'r2' => ['_church_id' => $secondChurch, '_church_name' => 'Two', '3c' => 66, '4a' => 0],
    ]], $district->id);
    $tithe = $stored('church_tithe_q', ['tithe' => ['r1' => ['_church_id' => $firstChurch, 'total_received' => 750000]]], $district->id);
    // Another district's report and a draft of this district are never read.
    $stored('secretary_stats_q', ['stats' => ['r1' => ['_church_id' => $firstChurch, '3c' => 999]]], $this->district('Wakiso')->id);

    $cells = collect($this->getJson("/api/v1/submissions/{$draft->id}/suggestions", vfHeaders($pastor))->assertOk()->json('cells'))->keyBy('path');
    expect($cells["stats.{$firstKey}.memberships"])->toBe([
        'path' => "stats.{$firstKey}.memberships", 'value' => 55,
        'source' => ['form_key' => 'secretary_stats_q', 'reference_no' => $stats->reference_no],
    ])
        ->and($cells["stats.{$firstKey}.baptisms_ytd"]['value'])->toBe(2)
        ->and($cells["stats.{$secondKey}.baptisms_ytd"]['value'])->toBe(0)
        ->and($cells["stats.{$firstKey}.tithe_ytd"]['value'])->toBe(750000)
        ->and($cells["stats.{$firstKey}.tithe_ytd"]['source']['form_key'])->toBe('church_tithe_q')
        ->and($cells)->not->toHaveKey("stats.{$secondKey}.memberships")
        ->and($cells)->not->toHaveKey("stats.{$secondKey}.tithe_ytd")
        ->and($cells->pluck('value'))->not->toContain(999)
        ->and($tithe->fresh()->answers)->toBe($tithe->answers);

    // Nothing is written to the report: the app applies a suggestion to a blank cell itself.
    expect($draft->fresh()->answers)->toBe($answers);

    // Only the report's fillers ask.
    $outsider = $this->makeUser('district_pastor', $this->district('Wakiso'));
    $this->getJson("/api/v1/submissions/{$draft->id}/suggestions", vfHeaders($outsider))->assertForbidden();
});

test('a report with no figure mapped to another report gets no suggestions', function () {
    $pastor = $this->makeUser('district_pastor', $this->district('Makerere'));
    $sent = vfSent($pastor);
    $this->getJson("/api/v1/submissions/{$sent->id}/suggestions", vfHeaders($pastor))->assertOk()->assertExactJson(['cells' => []]);
});
