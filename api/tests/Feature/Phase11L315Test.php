<?php

use App\Exceptions\AppException;
use App\Forms\DefinitionUpgrader;
use App\Forms\DefinitionValidator;
use App\Forms\FundExpansion;
use App\Models\AppNotification;
use App\Models\AuditFinding;
use App\Models\AuditLog;
use App\Models\Church;
use App\Models\Department;
use App\Models\District;
use App\Models\Form;
use App\Models\FormAudience;
use App\Models\Period;
use App\Models\Posting;
use App\Models\Submission;
use App\Models\SubmissionReceipt;
use App\Models\SubmissionRevision;
use App\Models\TreasuryWeekTotal;
use App\Models\User;
use App\Services\SignOffService;
use App\Services\Structure\StructureTimeline;
use App\Services\SubmissionService;
use App\Services\Treasury\Retention;
use App\Services\Treasury\RollupFill;
use App\Services\Treasury\TreasuryAccess;
use App\Support\Access;
use App\Support\CurrentConference;
use App\Support\Settings\Settings;
use Brick\Math\BigDecimal;
use Database\Seeders\ProposedFormsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;

/*
 * Phase 11, the Lead's decisions L315 after the independent review: ending an assignment only
 * shortens it; the client never names a church in a report; reading corrections on giving is
 * audited; nothing reopens an audited period; and the minors that change what the API answers.
 */

function p315H(User $user): array
{
    Auth::forgetGuards();
    Settings::instance()->forget();

    return test()->tokenHeaders($user);
}

function p315In(callable $fn): mixed
{
    return app(CurrentConference::class)->within(test()->cuc()->id, $fn);
}

/** A church in Makerere with its treasurer, the district pastor and the published proposal. */
function p315Setup(string $name): array
{
    $district = test()->district('Makerere');
    $church = p315In(fn () => Church::query()->create(['district_id' => $district->id, 'name' => $name, 'type' => 'organised']));
    StructureTimeline::forget();
    $treasurer = test()->makeUser(Access::CHURCH_TREASURER);
    p315In(fn () => Posting::query()->create([
        'user_id' => $treasurer->id, 'post_type' => Posting::TYPE_CHURCH, 'position' => Posting::CHURCH_TREASURER,
        'district_id' => $district->id, 'church_id' => $church->id, 'status' => 'active', 'starts_on' => now()->subDay()->toDateString(),
    ]));
    $pastor = test()->makeUser('district_pastor', $district);
    p315In(fn () => (new ProposedFormsSeeder)->run());
    $form = p315In(fn () => Form::query()->where('key', 'church_weekly')->firstOrFail());

    return [$church, $treasurer, $pastor, $form];
}

function p315Sabbath(string $date): Period
{
    return Period::withoutGlobalScope('conference')->where('cycle', 'weekly')->where('starts_on', '<=', $date)->where('ends_on', '>=', $date)->firstOrFail();
}

function p315Month(string $start): Period
{
    return Period::withoutGlobalScope('conference')->where('cycle', 'monthly')->where('starts_on', $start)->firstOrFail();
}

/** Draft, save and send one week with one cash-book line of tithe (loose cash unless a giver is named). */
function p315Send(User $treasurer, Form $form, string $sabbath, int $tithe, ?array $giver = null): Submission
{
    return p315In(function () use ($treasurer, $form, $sabbath, $tithe, $giver) {
        $draft = SubmissionService::draft($treasurer, $form, p315Sabbath($sabbath));
        SubmissionService::saveDraft($draft, ['cash_book' => [['giver' => $giver ?? ['loose' => true], 'receipt_no' => 1, 'fund_tithe' => $tithe]],
            'statement' => ['brought_forward' => 0, 'less_payment' => 0]], [], $treasurer);
        $warnings = array_column(array_filter(SubmissionService::preview($draft->refresh())['violations'], fn ($v) => $v['severity'] === 'warning'), 'id');

        return SubmissionService::submit($draft->refresh(), $treasurer, $warnings);
    });
}

/** The slip, then the pastor's confirmation: the week is final. */
function p315Final(Submission $week, User $treasurer, User $pastor, string $banked): void
{
    test()->post("/api/v1/submissions/{$week->id}/attachments", [
        'file' => UploadedFile::fake()->create('slip.pdf', 20, 'application/pdf'), 'field_key' => 'deposit_slips', 'banking_date' => $banked, 'amount' => '5000',
    ], p315H($treasurer))->assertCreated();
    test()->postJson("/api/v1/submissions/{$week->id}/sign-off", [], p315H($pastor))->assertOk();
}

/** A copy of a sent week for another church or Sabbath, with its week totals written as given. */
function p315Week(Submission $base, Church $church, string $sabbath, array $lines): Submission
{
    return p315In(function () use ($base, $church, $sabbath, $lines) {
        $copy = $base->replicate(['alive_key', 'subject_key', 'reference_no']);
        $copy->period_id = p315Sabbath($sabbath)->id;
        $copy->church_id = $church->id;
        $copy->district_id = $church->district_id;
        $copy->save();
        foreach ($lines as $fund => $amount) {
            TreasuryWeekTotal::query()->create([
                'church_id' => $church->id, 'district_id' => $church->district_id, 'submission_id' => $copy->id, 'revision_version' => 1,
                'sabbath_on' => $sabbath, 'line' => 'fund', 'fund_key' => $fund, 'kind' => 'trust', 'amount' => $amount, 'remitted' => $amount,
                'retained' => 0, 'currency_code' => 'UGX', 'is_final' => true,
            ]);
        }

        return $copy;
    });
}

function p315Assign(User $et, User $auditor, Church $church, array $extra = []): array
{
    return test()->postJson('/api/v1/auditor-assignments', ['user_id' => $auditor->id, 'church_id' => $church->id, 'starts_on' => '2026-10-01'] + $extra, p315H($et))
        ->assertCreated()->json('assignment');
}

function p315Views(User $user, string $action, string $context): int
{
    return AuditLog::withoutGlobalScope('conference')->where('user_id', $user->id)->where('action', $action)->where('meta->context', $context)->count();
}

test('ending an assignment only shortens it; a declined one is closed; one notice per confirmation (L315.1, L315.5.4)', function () {
    [$church] = p315Setup('Assigned Church');
    $et = $this->makeUser('executive_treasurer');
    $itAdmin = $this->makeUser('it_admin');
    $auditor = $this->makeUser(Access::CHURCH_AUDITOR);
    $assignment = p315Assign($et, $auditor, $church, ['ends_on' => '2026-12-31']);
    $end = fn (User $who, string $on) => $this->postJson("/api/v1/auditor-assignments/{$assignment['id']}/end", ['ends_on' => $on], p315H($who));

    // Neither the IT admin nor the Executive Treasurer extends it, and nobody ends it in the past.
    $end($itAdmin, '2027-03-31')->assertStatus(422)->assertJsonPath('error.details.field', 'ends_on');
    $end($et, '2027-01-01')->assertStatus(422);
    $end($itAdmin, '2026-11-01')->assertStatus(422);
    $end($itAdmin, '2026-11-30')->assertOk()->assertJsonPath('assignment.ends_on', '2026-11-30');
    // Nor revives the old end once shortened.
    $end($et, '2026-12-31')->assertStatus(422);
    $end($et, '2026-11-20')->assertOk()->assertJsonPath('assignment.ends_on', '2026-11-20');
    $log = AuditLog::withoutGlobalScope('conference')->where('action', 'auditor.end')->latest('id')->firstOrFail();
    expect($log->meta)->toMatchArray(['from' => '2026-11-30', 'to' => '2026-11-20']);

    // The IT admin's assignment waits; the Executive Treasurer declines it; it is closed.
    $other = p315In(fn () => Church::query()->create(['district_id' => $church->district_id, 'name' => 'Declined Church', 'type' => 'organised']));
    $pending = p315Assign($itAdmin, $auditor, $other);
    $this->postJson("/api/v1/auditor-assignments/{$pending['id']}/decline", [], p315H($et))->assertOk();
    $this->postJson("/api/v1/auditor-assignments/{$pending['id']}/end", ['ends_on' => '2026-12-01'], p315H($itAdmin))
        ->assertStatus(409)->assertJsonPath('error.code', 'assignment_closed')->assertJsonPath('error.details.status', 'declined');

    // Confirmed by the Executive Treasurer: the auditor is told once.
    $third = p315In(fn () => Church::query()->create(['district_id' => $church->district_id, 'name' => 'Confirmed Church', 'type' => 'organised']));
    $waiting = p315Assign($itAdmin, $auditor, $third);
    $this->postJson("/api/v1/auditor-assignments/{$waiting['id']}/confirm", [], p315H($et))->assertOk();
    $told = fn (string $type) => AppNotification::withoutGlobalScope('conference')->where('user_id', $auditor->id)->where('type', $type)->count();
    expect($told('auditor_assigned'))->toBe(2) // the first assignment and this one
        ->and($told('account_changed_by_admin'))->toBe(0);
});

test('the client never names a church: an invented row or block is dropped and never rolled up (L315.2)', function () {
    $makerere = test()->district('Makerere');
    [$church, $treasurer, $pastor, $weekly] = p315Setup('Own Church');
    $elsewhereDistrict = District::withoutGlobalScope('conference')->where('conference_id', test()->cuc()->id)->where('id', '!=', $makerere->id)->firstOrFail();
    $elsewhere = p315In(fn () => Church::query()->create(['district_id' => $elsewhereDistrict->id, 'name' => 'Elsewhere Church', 'type' => 'organised']));
    StructureTimeline::forget();
    foreach ([$church, $elsewhere] as $live) {
        $live->forceFill(['treasury_live_from' => '2026-07-01'])->save();
    }
    $base = p315Send($treasurer, $weekly, '2026-09-26', 1);
    p315Week($base, $church, '2026-10-03', ['tithe' => 1000]);
    p315Week($base, $elsewhere, '2026-10-10', ['tithe' => 777000]);

    $october = p315Month('2026-10-01');
    $id = $this->postJson("/api/v1/forms/monthly_financial/periods/{$october->id}/draft", [], p315H($pastor))->assertSuccessful()->json('submission.id');
    $own = 'church_'.$church->id;
    $forged = 'church_'.$elsewhere->id;
    $answers = $this->getJson("/api/v1/submissions/{$id}", p315H($pastor))->assertOk()->json('submission.answers');
    expect($answers['remittances'])->toHaveKey($own)->not->toHaveKey($forged);
    // A renamed row and an invented one, for a church of another district.
    $answers['remittances'][$own]['_church_id'] = $elsewhere->id;
    $answers['remittances'][$own]['_church_name'] = 'Renamed';
    $answers['remittances'][$forged] = ['_church_id' => $elsewhere->id, '_church_name' => 'Elsewhere Church', 'tithe' => 5];
    $saved = $this->putJson("/api/v1/submissions/{$id}", ['answers' => $answers], p315H($pastor))->assertOk()->json('submission.answers');
    expect($saved['remittances'])->not->toHaveKey($forged)
        ->and($saved['remittances'][$own]['_church_id'])->toBe($church->id)
        ->and($saved['remittances'][$own]['_church_name'])->toBe('Own Church')
        ->and($saved['remittances'][$own]['tithe'])->toEqual(1000);
    // A partial save naming a new row is dropped the same way.
    $this->putJson("/api/v1/submissions/{$id}", ['answers' => ['remittances' => [$forged => ['tithe' => 9]]], 'changed_paths' => ["remittances.{$forged}.tithe"]], p315H($pastor))
        ->assertOk()->assertJsonMissingPath("submission.answers.remittances.{$forged}");
    $stored = p315In(fn () => Submission::query()->with('formVersion')->findOrFail($id));
    expect($stored->answers['remittances'])->not->toHaveKey($forged);

    // The fill itself skips a church outside the report's district, whatever the answers say.
    [$filled, $meta] = p315In(fn () => RollupFill::apply($stored, (array) $stored->formVersion->definition, ['remittances' => [
        'x' => ['_church_id' => $elsewhere->id, 'tithe' => 5], $own => ['_church_id' => $church->id],
    ]]));
    expect($filled['remittances']['x']['tithe'])->toBe(5)->and($meta)->not->toHaveKey('remittances.x.tithe')
        ->and($meta)->toHaveKey("remittances.{$own}.tithe");

    // Blocks (L319.8): an invented church block of stewardship_q is dropped; a renamed one keeps its church.
    $q4 = Period::withoutGlobalScope('conference')->where('cycle', 'quarterly')->where('year', 2026)->where('number', 4)->firstOrFail();
    $sid = $this->postJson("/api/v1/forms/stewardship_q/periods/{$q4->id}/draft", [], p315H($pastor))->assertSuccessful()->json('submission.id');
    $blocks = $this->getJson("/api/v1/submissions/{$sid}", p315H($pastor))->assertOk()->json('submission.answers');
    $ownBlock = collect($blocks['church'])->filter(fn ($b) => is_array($b) && ($b['_church_id'] ?? null) === $church->id)->keys()->first();
    expect($ownBlock)->not->toBeNull()->and(collect($blocks['church'])->pluck('_church_id')->all())->not->toContain($elsewhere->id);
    $blocks['church'][$ownBlock]['_church_id'] = $elsewhere->id;
    $blocks['church']['b_forged'] = ['_church_id' => $elsewhere->id, '_church_name' => 'Elsewhere Church', 'tithes' => ['offering_given' => ['m1' => 9]]];
    $kept = $this->putJson("/api/v1/submissions/{$sid}", ['answers' => $blocks], p315H($pastor))->assertOk()->json('submission.answers');
    expect($kept['church'])->not->toHaveKey('b_forged')->and($kept['church'][$ownBlock]['_church_id'])->toBe($church->id)
        ->and(p315In(fn () => Submission::query()->findOrFail($sid))->answers['church'])->not->toHaveKey('b_forged');
});

test('reading a correction on giving is audited once an hour and never cached (L315.3)', function () {
    [$church, $treasurer, $pastor, $form] = p315Setup('Findings Church');
    $et = $this->makeUser('executive_treasurer');
    $auditor = $this->makeUser(Access::CHURCH_AUDITOR);
    p315Assign($et, $auditor, $church);
    $sent = p315Send($treasurer, $form, '2026-10-31', 5000);

    $raised = $this->postJson("/api/v1/submissions/{$sent->id}/findings", [
        'note' => 'Tithe counted twice', 'correction' => ['path' => 'cash_book.0.fund_tithe', 'value' => 2500],
    ], p315H($auditor))->assertCreated();
    expect($raised->headers->get('Cache-Control'))->toContain('no-store')->and($raised->headers->has('ETag'))->toBeFalse()
        ->and($raised->json('finding.correction.old'))->toEqual(5000)
        ->and(p315Views($auditor, 'giving.view', 'findings'))->toBe(1);

    $list = $this->getJson("/api/v1/submissions/{$sent->id}/findings", p315H($auditor))->assertOk();
    expect($list->headers->get('Cache-Control'))->toContain('no-store')->and($list->headers->has('ETag'))->toBeFalse()
        ->and(p315Views($auditor, 'giving.view', 'findings'))->toBe(1); // within the hour: not again

    $mine = $this->getJson('/api/v1/findings', p315H($treasurer))->assertOk();
    expect($mine->json('data.0.correction.new'))->toEqual(2500)->and($mine->headers->get('Cache-Control'))->toContain('no-store')
        ->and(p315Views($treasurer, 'giving.view', 'findings'))->toBe(1);
    $answered = $this->postJson("/api/v1/findings/{$raised->json('finding.id')}/answer", ['response' => 'accept', 'note' => 'Agreed'], p315H($treasurer))->assertOk();
    expect($answered->headers->get('Cache-Control'))->toContain('no-store');

    $log = AuditLog::withoutGlobalScope('conference')->where('user_id', $auditor->id)->where('action', 'giving.view')->firstOrFail();
    expect($log->subject_type)->toBe('submission')->and((int) $log->subject_id)->toBe($sent->id)->and($log->meta['rows'])->toBe(1);
});

test('nothing reopens an audited period: the mark waits for every sent week, then return, sign-off, draft and send are refused (L315.4)', function () {
    Storage::fake('local');
    [$church, $treasurer, $pastor, $form] = p315Setup('Closed Church');
    $et = $this->makeUser('executive_treasurer');
    $auditor = $this->makeUser(Access::CHURCH_AUDITOR);
    p315Assign($et, $auditor, $church);
    $october = p315Send($treasurer, $form, '2026-10-31', 5000);
    $mark = fn () => $this->postJson('/api/v1/audit/periods', ['church_id' => $church->id, 'period_id' => p315Month('2026-10-01')->id], p315H($auditor));

    $mark()->assertStatus(409)->assertJsonPath('error.code', 'weeks_open')
        ->assertJsonPath('error.details.count', 1)->assertJsonPath('error.details.submission_ids', [$october->id]);
    p315Final($october, $treasurer, $pastor, '2026-11-02');
    // A pastor may still return a final week of a period not audited (N4); returned, it holds the mark too.
    $this->postJson("/api/v1/submissions/{$october->id}/return", ['note' => 'Recount the cash'], p315H($pastor))->assertOk();
    $mark()->assertStatus(409)->assertJsonPath('error.code', 'weeks_open');
    p315In(fn () => SubmissionService::submit($october->refresh(), $treasurer, array_column(array_filter(
        SubmissionService::preview($october->refresh())['violations'], fn ($v) => $v['severity'] === 'warning'), 'id')));
    $this->postJson("/api/v1/submissions/{$october->id}/sign-off", [], p315H($pastor))->assertOk();
    $mark()->assertCreated();

    // After the mark nothing reopens the week.
    $show = $this->getJson("/api/v1/submissions/{$october->id}", p315H($pastor))->assertOk()->json();
    $can = data_get($show, 'can') ?? data_get($show, 'submission.can');
    expect($can['return'])->toBeFalse()->and($can['sign_off'])->toBeFalse();
    $this->postJson("/api/v1/submissions/{$october->id}/return", ['note' => 'Again'], p315H($pastor))
        ->assertStatus(409)->assertJsonPath('error.code', 'period_audited')->assertJsonPath('error.details.by', $auditor->name);
    $this->postJson("/api/v1/submissions/{$october->id}/sign-off", [], p315H($pastor))->assertStatus(409)->assertJsonPath('error.code', 'period_audited');
    expect($october->refresh()->finalised_at)->not->toBeNull()->and($october->status)->toBe('submitted');

    // A week of October not sent at the mark is not started, saved or sent (B20).
    $refused = fn (callable $fn) => p315In(function () use ($fn) {
        try {
            $fn();
        } catch (AppException $e) {
            return [$e->status, $e->errorCode];
        }

        return null;
    });
    expect($refused(fn () => SubmissionService::draft($treasurer, $form, p315Sabbath('2026-10-24'))))->toBe([409, 'period_audited']);
    // A draft opened before the mark (written as the draft route writes it) is neither saved nor sent.
    $early = p315In(function () use ($october) {
        $copy = $october->replicate(['alive_key', 'subject_key', 'reference_no', 'finalised_at', 'submitted_at', 'submitted_by', 'first_submitted_at']);
        $copy->period_id = p315Sabbath('2026-10-17')->id;
        $copy->status = 'draft';
        $copy->save();

        return $copy;
    });
    expect($refused(fn () => SubmissionService::saveDraft($early, ['cash_book' => [['giver' => ['loose' => true], 'receipt_no' => 9, 'fund_tithe' => 1]]], null, $treasurer)))
        ->toBe([409, 'period_audited'])
        ->and($refused(fn () => SubmissionService::submit($early, $treasurer)))->toBe([409, 'period_audited']);
});

test('similar names are for the treasurers; reading merge proposals is audited once an hour (L315.5.1, L315.5.2)', function () {
    [$church, $treasurer, $pastor] = p315Setup('Merge Church');
    $version = $this->getJson('/api/v1/givers/notice', p315H($treasurer))->assertOk()->json('version');
    $add = fn (string $name, array $extra = []) => $this->postJson("/api/v1/churches/{$church->id}/givers",
        ['name' => $name, 'gender' => 'M', 'notice_version' => $version, 'informed' => true, ...$extra], p315H($treasurer))->assertCreated()->json('giver');
    $a = $add('Okello Peter');
    $b = $add('Okelo Peter', ['similar_seen' => true]);
    $this->getJson("/api/v1/churches/{$church->id}/givers/similar?name=Okello", p315H($pastor))->assertForbidden();
    $similar = $this->getJson("/api/v1/churches/{$church->id}/givers/similar?name=Okello", p315H($treasurer))->assertOk();
    expect($similar->headers->get('Cache-Control'))->toContain('no-store');

    $this->postJson("/api/v1/churches/{$church->id}/giver-merges", ['keep_id' => $a['id'], 'merge_id' => $b['id']], p315H($treasurer))->assertCreated();
    $first = $this->getJson('/api/v1/giver-merges?status=pending', p315H($pastor))->assertOk();
    expect($first->json('data'))->toHaveCount(1)->and($first->headers->get('Cache-Control'))->toContain('no-store');
    $this->getJson('/api/v1/giver-merges?status=pending', p315H($pastor))->assertOk();
    expect(p315Views($pastor, 'givers.view', 'merges'))->toBe(1);
    // Another district's pastor sees none of them (filtered in the query).
    $stranger = $this->makeUser('district_pastor', District::withoutGlobalScope('conference')->where('conference_id', test()->cuc()->id)
        ->where('id', '!=', $church->district_id)->firstOrFail());
    expect($this->getJson('/api/v1/giver-merges', p315H($stranger))->assertOk()->json('data'))->toBe([]);
});

test('retention takes names from revisions and corrections too; a shorter period needs a new confirmation (L315.5.3)', function () {
    [$church, $treasurer, , $form] = p315Setup('Retention Church');
    $owner = $this->makeUser('system_owner');
    $itAdmin = $this->makeUser('it_admin');
    $et = $this->makeUser('executive_treasurer');
    $auditor = $this->makeUser(Access::CHURCH_AUDITOR);
    p315Assign($et, $auditor, $church);
    $version = $this->getJson('/api/v1/givers/notice', p315H($treasurer))->assertOk()->json('version');
    $add = fn (string $name, string $gender) => $this->postJson("/api/v1/churches/{$church->id}/givers",
        ['name' => $name, 'gender' => $gender, 'notice_version' => $version, 'informed' => true, 'similar_seen' => true], p315H($treasurer))->assertCreated()->json('giver');
    $sarah = $add('Nakato Sarah', 'F');
    $john = $add('Ssemwogerere John', 'M');
    $sent = p315Send($treasurer, $form, '2026-10-31', 5000, ['giver_id' => $sarah['id']]);
    // An edit's revision keeps the answers before it.
    p315In(fn () => SubmissionRevision::query()->create([
        'conference_id' => $sent->conference_id, 'submission_id' => $sent->id, 'version' => 99, 'action' => 'edit', 'actor_id' => $treasurer->id,
        'snapshot' => ['answers' => $sent->answers, 'previous_answers' => $sent->answers, 'status' => 'submitted'],
    ]));
    $this->postJson("/api/v1/submissions/{$sent->id}/findings", [
        'note' => 'Another giver', 'correction' => ['path' => 'cash_book.0.giver', 'value' => ['giver_id' => $john['id']]],
    ], p315H($auditor))->assertCreated();

    $conference = $this->cuc();
    // A conference that removes names after its period (D101: the default keeps everything, FinalFinishTest).
    Settings::instance()->write($conference->id, 'privacy.retention', ['giving_rows' => ['years' => 7, 'action' => 'anonymise']]);
    $confirm = fn () => $this->postJson('/api/v1/admin/privacy/retention-confirmed', ['conference_id' => $conference->id, 'confirmed' => true, 'note' => 'Owner approved'], p315H($owner))->assertOk();
    $confirmed = function () use ($conference) {
        Settings::instance()->forget();

        return Settings::instance()->get('privacy.retention_confirmed', $conference->id);
    };
    $confirm();
    $this->putJson('/api/v1/admin/settings', ['values' => ['privacy.retention' => ['giving_rows' => ['years' => 1, 'action' => 'anonymise']]]], p315H($itAdmin))->assertOk();
    expect($confirmed())->toBeFalse();
    $cleared = AuditLog::withoutGlobalScope('conference')->where('action', 'privacy.retention.confirm')->latest('id')->firstOrFail();
    expect($cleared->user_id)->toBe($itAdmin->id)->and($cleared->meta)->toMatchArray(['confirmed' => false, 'reason' => 'retention_lowered', 'years' => ['old' => 7, 'new' => 1]]);
    // Raising it keeps a confirmation.
    $confirm();
    $this->putJson('/api/v1/admin/settings', ['values' => ['privacy.retention' => ['giving_rows' => ['years' => 2, 'action' => 'anonymise']]]], p315H($itAdmin))->assertOk();
    expect($confirmed())->toBeTrue();

    // Three years on, the October 2026 week is past two years after its year: every copy loses the name.
    $this->travelTo(now()->addYears(3));
    $result = p315In(fn () => Retention::run((int) $conference->id));
    expect($result['confirmed'])->toBeTrue()->and($result['rows'])->toBeGreaterThanOrEqual(1);
    $sent->refresh();
    $revision = SubmissionRevision::withoutGlobalScope('conference')->where('submission_id', $sent->id)->where('version', 99)->firstOrFail();
    $finding = AuditFinding::withoutGlobalScope('conference')->where('submission_id', $sent->id)->firstOrFail();
    expect($sent->answers['cash_book'][0]['giver'])->toBe(Retention::ANONYMISED)
        ->and($revision->snapshot['answers']['cash_book'][0]['giver'])->toBe(Retention::ANONYMISED)
        ->and($revision->snapshot['previous_answers']['cash_book'][0]['giver'])->toBe(Retention::ANONYMISED)
        ->and($finding->correction['old'])->toBe(Retention::ANONYMISED)->and($finding->correction['new'])->toBe(Retention::ANONYMISED)
        ->and($sent->answers['cash_book'][0]['fund_tithe'])->toEqual(5000);
});

test('the documents say left, center or right; their Excel files hold numbers laid out as the paper exports (L315.5.6, L315.5.11)', function () {
    Storage::fake('local');
    [$church, $treasurer, $pastor, $form] = p315Setup('Register Church');
    $week = p315Send($treasurer, $form, '2026-10-31', 1250000);
    p315Final($week, $treasurer, $pastor, '2026-11-02');
    $october = p315Month('2026-10-01');

    $register = $this->getJson("/api/v1/treasury/register?church={$church->id}&period={$october->id}", p315H($pastor))->assertOk()->json('document');
    expect($register['tables'][0]['align'][0])->toBe('right')->and($register['tables'][0]['align'][1])->toBe('left')
        ->and(array_unique($register['tables'][0]['align']))->each->toBeIn(['left', 'center', 'right']);
    $analysis = $this->getJson("/api/v1/treasury/analysis?district={$church->district_id}&year=2026", p315H($pastor))->assertOk()->json('document');
    expect(collect($analysis['tables'])->pluck('align')->flatten()->unique()->values()->all())->each->toBeIn(['left', 'right']);

    $file = $this->get("/api/v1/treasury/register.xlsx?church={$church->id}&period={$october->id}", p315H($pastor))->assertOk();
    $sheet = IOFactory::load($file->getFile()->getPathname())->getActiveSheet();
    $money = null;
    foreach ($sheet->getCoordinates() as $coordinate) {
        $cell = $sheet->getCell($coordinate);
        if ($cell->getDataType() === DataType::TYPE_NUMERIC && (float) $cell->getValue() === 1250000.0) {
            $money ??= $coordinate; // the address: a Cell object reads the sheet's current address
        }
    }
    expect($money)->not->toBeNull()
        ->and($sheet->getStyle($money)->getNumberFormat()->getFormatCode())->toBe('#,##0.00')
        ->and($sheet->getFreezePane())->not->toBeNull()
        ->and($sheet->getPageSetup()->getOrientation())->toBe('landscape')
        ->and($sheet->getPageSetup()->getFitToWidth())->toBe(1);
});

test('the account names its right to the analysis; the weeks list totals only final weeks; weeks_final ignores the fund (L315.5.5, L315.5.10, L315.6)', function () {
    Storage::fake('local');
    [$church, $treasurer, $pastor, $form] = p315Setup('Abilities Church');
    $et = $this->makeUser('executive_treasurer');
    $itAdmin = $this->makeUser('it_admin');
    $ability = fn (User $u) => $this->getJson('/api/v1/me', p315H($u))->assertOk()->json('user.abilities.treasury_analysis');
    expect($ability($et))->toBeTrue()->and($ability($pastor))->toBeTrue()->and($ability($itAdmin))->toBeFalse()
        ->and($ability($treasurer))->toBeFalse();

    $week = p315Send($treasurer, $form, '2026-10-31', 7000);
    p315Final($week, $treasurer, $pastor, '2026-11-02');
    $row = fn () => collect($this->getJson("/api/v1/treasury/weekly?church={$church->id}&from=2026-10-01&to=2026-10-31", p315H($et))->assertOk()->json('data'))
        ->firstWhere('submission_id', $week->id);
    expect($row()['status'])->toBe('final')->and($row()['total'])->toBe('7000.0000');
    $rollups = $this->getJson("/api/v1/treasury/rollups?church={$church->id}&from=2026-10-01&to=2026-10-31&fund=adra", p315H($et))->assertOk()->json('data');
    // The week has nothing for ADRA (its line is zero), and still counts as confirmed.
    expect(collect($rollups[0]['totals'])->every(fn (array $t) => $t['fund'] === 'adra' && $t['amount'] === '0.0000'))->toBeTrue()
        ->and($rollups[0]['weeks_final'])->toBe(1);
    // Not final any more (an edit clears the pastor): no total.
    p315In(fn () => SignOffService::clear($week->refresh(), 'edited', [SignOffService::PASTOR]));
    expect($row()['status'])->toBe('sent')->and($row()['total'])->toBeNull();
});

test('a label keeps its percentage token, so a republish fills the new percentage (L315.5.12, B19)', function () {
    [, , , $form] = p315Setup('Label Church');
    $conference = (int) test()->cuc()->id;
    $published = p315In(fn () => $form->currentVersion->definition);
    $column = fn (array $d) => collect(collect($d['sections'])->firstWhere('key', 'cash_book')['columns'])->firstWhere('key', 'combined_lcb');
    expect($column($published)['label'])->toBe(['en' => 'Combined Offering (LCB) 50%'])
        ->and($column($published)['label_template'])->toBe(['label' => ['en' => 'Combined Offering (LCB) {local_pct}%'], 'pct' => 50]);

    // The percentage changes; the version is published again (the builder's draft is a copy of it).
    p315In(fn () => Settings::instance()->write($conference, 'money.combined_local_pct', 40));
    Settings::instance()->forget();
    $again = p315In(fn () => FundExpansion::expand($published, $conference));
    expect($column($again)['label'])->toBe(['en' => 'Combined Offering (LCB) 40%'])
        ->and($column($again)['label_template'])->toBe(['label' => ['en' => 'Combined Offering (LCB) {local_pct}%'], 'pct' => 40]);

    // A title is kept the same way; a label changed in the builder becomes the new template.
    $definition = ['sections' => [['key' => 'cash_book', 'layout' => 'repeating_table', 'title' => ['en' => 'Local {local_pct}%'], 'columns' => [
        ['key' => 'combined_lcb', 'type' => 'currency', 'label' => ['en' => 'Combined Offering (LCB) {local_pct}%']],
        ['key' => 'plain', 'type' => 'currency', 'label' => ['en' => 'Plain']],
    ]]]];
    $fifty = FundExpansion::expandWith($definition, [], 50, 0);
    expect($fifty['sections'][0]['title'])->toBe(['en' => 'Local 50%'])
        ->and($fifty['sections'][0]['title_template'])->toBe(['label' => ['en' => 'Local {local_pct}%'], 'pct' => 50])
        ->and($fifty['sections'][0]['columns'][1])->not->toHaveKey('label_template');
    expect(FundExpansion::expandWith($fifty, [], 40, 0)['sections'][0]['title'])->toBe(['en' => 'Local 40%']);
    $fifty['sections'][0]['columns'][0]['label'] = ['en' => 'Combined Offering (LCB) half'];
    $edited = FundExpansion::expandWith($fifty, [], 30, 0);
    expect($edited['sections'][0]['columns'][0]['label'])->toBe(['en' => 'Combined Offering (LCB) half'])
        ->and($edited['sections'][0]['columns'][0])->not->toHaveKey('label_template');
});

test('the validator checks a matrix row\'s parts, keeps such roll-ups in blocks, and checks server-check params (L315.5.13)', function () {
    $stewardship = DefinitionUpgrader::toV2(json_decode(file_get_contents(database_path('forms/stewardship_q.json')), true));
    $codesAt = fn (array $d) => collect(DefinitionValidator::issues($d))->filter(fn ($i) => in_array($i['code'], ['invalid_rollup', 'invalid_server_check'], true))
        ->map(fn ($i) => $i['code'].'@'.$i['path'])->values()->all();
    expect($codesAt($stewardship))->toBe([]);

    $matrix = null;
    $where = null;
    foreach ($stewardship['sections'] as $s => $section) {
        foreach ($section['block_sections'] ?? [] as $b => $sub) {
            foreach ($sub['rows'] ?? [] as $r => $row) {
                if (isset($row['rollup'])) {
                    [$matrix, $where] = [$sub, [$s, $b, $r]];
                }
            }
        }
    }
    expect($matrix)->not->toBeNull();
    // A part naming a column the matrix does not have.
    $bad = $stewardship;
    $bad['sections'][$where[0]]['block_sections'][$where[1]]['rows'][$where[2]]['rollup']['parts']['m9'] = 'month_1';
    expect(implode(' ', $codesAt($bad)))->toContain('invalid_rollup@');
    // The same matrix outside blocks.
    $top = $matrix;
    $top['key'] = 'x_'.$matrix['key'];
    $top['rows'] = array_map(fn ($row) => ['key' => 'x_'.$row['key']] + $row, $matrix['rows']);
    $outside = $stewardship;
    $outside['sections'][] = $top;
    $n = count($outside['sections']) - 1;
    expect(collect($codesAt($outside))->contains(fn ($c) => str_starts_with($c, "invalid_rollup@sections[{$n}].rows[")))->toBeTrue();

    $weekly = DefinitionUpgrader::toV2(json_decode(file_get_contents(database_path('forms/church_weekly.json')), true));
    $withParams = function (array $params) use ($weekly) {
        foreach ($weekly['checks'] as $i => $check) {
            if (($check['server'] ?? null) === 'usual_range') {
                $weekly['checks'][$i]['params'] = $params;
            }
        }

        return collect(DefinitionValidator::issues($weekly))->pluck('code')->contains('invalid_server_check');
    };
    expect($withParams(['of' => 'cash_book', 'lookback' => 12, 'min_weeks' => 6, 'mad' => 4, 'ratio' => 2]))->toBeFalse()
        ->and($withParams(['lookback' => 99]))->toBeTrue()
        ->and($withParams(['of' => 'nowhere']))->toBeTrue()
        ->and($withParams(['window' => 3]))->toBeTrue()
        ->and($withParams(['mad' => '4']))->toBeTrue();
});

test('a confirmed or final week asks for no confirmation; calculated money prints grouped; the paper has no slips (L316.1.1 to L316.1.3)', function () {
    Storage::fake('local');
    [, $treasurer, $pastor, $form] = p315Setup('Paper Church');
    $week = p315Send($treasurer, $form, '2026-10-31', 5000);
    $can = fn () => $this->getJson("/api/v1/submissions/{$week->id}", p315H($pastor))->assertOk()->json('submission.can.sign_off');
    expect($can())->toBeTrue();
    p315Final($week, $treasurer, $pastor, '2026-11-02');
    expect($can())->toBeFalse()->and($week->refresh()->finalised_at)->not->toBeNull();

    $paper = $this->getJson("/api/v1/submissions/{$week->id}/paper", p315H($pastor))->assertOk()->json('paper');
    $cells = [];
    $walk = function (mixed $node) use (&$walk, &$cells): void {
        if (! is_array($node)) {
            return;
        }
        if (array_key_exists('num', $node) && array_key_exists('text', $node)) {
            $cells[] = $node;
        }
        foreach ($node as $child) {
            $walk($child);
        }
    };
    $walk($paper['blocks']);
    // The typed tithe and the totals worked out from it print alike.
    $fiveThousand = collect($cells)->filter(fn (array $c) => (float) $c['num'] === 5000.0);
    expect($fiveThousand->count())->toBeGreaterThanOrEqual(3)
        ->and($fiveThousand->pluck('text')->unique()->values()->all())->toBe(['5,000'])
        ->and($fiveThousand->pluck('money')->unique()->values()->all())->toBe([true])
        // A count stays a plain number.
        ->and(collect($cells)->contains(fn (array $c) => (float) $c['num'] === 1.0 && $c['text'] === '1' && $c['money'] === false))->toBeTrue()
        ->and(json_encode($paper['blocks']))->not->toContain('Deposit slips');
});

test('My Forms keeps a treasury form to the 4 weeks before the current one and none before the church\'s treasury start (L316.1.4, B21)', function () {
    [$church, $treasurer, , $form] = p315Setup('Window Church');
    p315In(fn () => Posting::query()->where('user_id', $treasurer->id)->update(['starts_on' => '2026-01-01']));
    $weeks = fn () => collect($this->getJson('/api/v1/my/forms', p315H($treasurer))->assertOk()->json('data'))
        ->where('form.key', 'church_weekly')->pluck('period')->sortBy('ends_on')->values();
    $all = $weeks();
    expect($all)->toHaveCount(5);

    // The oldest is started; the church's treasury starts with the fourth: the two between go.
    p315In(fn () => SubmissionService::draft($treasurer, $form, Period::withoutGlobalScope('conference')->findOrFail($all[0]['id'])));
    $church->forceFill(['treasury_live_from' => $all[3]['ends_on']])->save();
    expect($weeks()->pluck('ends_on')->all())->toBe([$all[0]['ends_on'], $all[3]['ends_on'], $all[4]['ends_on']]);
});

test('church_rows says which churches the weekly reports fill, with their final Sabbaths (L316.3.1)', function () {
    [$church, $treasurer, $pastor, $weekly] = p315Setup('Source Church');
    $church->forceFill(['treasury_live_from' => '2026-07-01'])->save();
    $base = p315Send($treasurer, $weekly, '2026-09-26', 1);
    p315Week($base, $church, '2026-10-03', ['tithe' => 1000]);
    p315Week($base, $church, '2026-10-10', ['tithe' => 2000]);

    $october = p315Month('2026-10-01');
    $id = $this->postJson("/api/v1/forms/monthly_financial/periods/{$october->id}/draft", [], p315H($pastor))->assertSuccessful()->json('submission.id');
    $rows = collect($this->getJson("/api/v1/submissions/{$id}", p315H($pastor))->assertOk()->json('submission.church_rows'));
    expect($rows->firstWhere('church_id', $church->id)['weekly'])->toBe(['weeks_final' => 2, 'weeks_expected' => 5])
        ->and($rows->reject(fn (array $r) => $r['church_id'] === $church->id)->pluck('weekly')->filter()->all())->toBe([]);
});

test('the offline store\'s read is audited as offline_store; the parameter widens nothing (L318, L220.4)', function () {
    [$church, $treasurer, , $form] = p315Setup('Offline Church');
    $draft = p315In(fn () => SubmissionService::draft($treasurer, $form, p315Sabbath('2026-11-14')));
    $read = fn (User $who, string $query = '') => $this->getJson("/api/v1/submissions/{$draft->id}{$query}", p315H($who));
    $rows = fn (User $who) => AuditLog::withoutGlobalScope('conference')->where('user_id', $who->id)->where('action', 'giving.view')
        ->where('subject_id', (string) $draft->id)->get()->pluck('meta.context')->all();

    $stored = $read($treasurer, '?for=offline')->assertOk();
    expect($stored->headers->get('Cache-Control'))->toContain('no-store')->and($stored->headers->has('ETag'))->toBeFalse()
        ->and($rows($treasurer))->toBe(['offline_store']);
    $read($treasurer)->assertOk();
    $read($treasurer, '?for=elsewhere')->assertOk();
    expect($rows($treasurer))->toBe(['offline_store', 'submission.show', 'submission.show']);

    // Readers without the right are refused as before, and nothing is written for them.
    $stranger = $this->makeUser('district_pastor', District::withoutGlobalScope('conference')->where('conference_id', test()->cuc()->id)
        ->where('id', '!=', $church->district_id)->firstOrFail());
    $itAdmin = $this->makeUser('it_admin');
    foreach ([$stranger, $itAdmin] as $who) {
        $read($who, '?for=offline')->assertForbidden();
        expect($rows($who))->toBe([]);
    }
});

test('the offline store\'s read of a sent report records no receipt; an opening does (L320.3, D75)', function () {
    [, $treasurer, , $form] = p315Setup('Receipt Church');
    $sent = p315Send($treasurer, $form, '2026-10-31', 5000);
    $recipient = $this->makeUser('executive_treasurer');
    $this->postToUnit($recipient, 'executive_treasurer');
    $receipts = fn () => SubmissionReceipt::withoutGlobalScope('conference')->where('submission_id', $sent->id)->get();

    $this->getJson("/api/v1/submissions/{$sent->id}?for=offline", p315H($recipient))->assertOk();
    expect($receipts())->toHaveCount(0)->and($sent->refresh()->received_at)->toBeNull();
    $this->getJson("/api/v1/submissions/{$sent->id}", p315H($recipient))->assertOk();
    expect($receipts())->toHaveCount(1)->and($receipts()->first()->source)->toBe('auto');
});

/** Every printed cell of a paper model (`{text, num, money}`). */
function p315Cells(array $node): array
{
    $cells = [];
    if (array_key_exists('num', $node) && array_key_exists('text', $node)) {
        $cells[] = $node;
    }
    foreach ($node as $child) {
        if (is_array($child)) {
            array_push($cells, ...p315Cells($child));
        }
    }

    return $cells;
}

test('an audited week offers no edit and takes no edit request (L319.1)', function () {
    Storage::fake('local');
    [$church, $treasurer, $pastor, $form] = p315Setup('Edit Church');
    $et = $this->makeUser('executive_treasurer');
    $auditor = $this->makeUser(Access::CHURCH_AUDITOR);
    p315Assign($et, $auditor, $church);
    $week = p315Send($treasurer, $form, '2026-10-31', 5000);
    p315Final($week, $treasurer, $pastor, '2026-11-02');
    $can = fn () => $this->getJson("/api/v1/submissions/{$week->id}", p315H($treasurer))->assertOk()->json('submission.can');
    expect($can()['edit'] || $can()['request_edit'])->toBeTrue();

    $this->postJson('/api/v1/audit/periods', ['church_id' => $church->id, 'period_id' => p315Month('2026-10-01')->id], p315H($auditor))->assertCreated();
    expect($can())->toMatchArray(['edit' => false, 'request_edit' => false]);
    $this->postJson("/api/v1/submissions/{$week->id}/edit-requests", ['reason' => 'A late receipt'], p315H($treasurer))
        ->assertStatus(409)->assertJsonPath('error.code', 'period_audited')->assertJsonPath('error.details.by', $auditor->name);
});

test('My Forms leaves out an audited month\'s unsent week and lists a started one as closed (L319.2)', function () {
    [$church, $treasurer, , $form] = p315Setup('Closed Weeks Church');
    p315In(fn () => Posting::query()->where('user_id', $treasurer->id)->update(['starts_on' => '2026-01-01']));
    $et = $this->makeUser('executive_treasurer');
    $auditor = $this->makeUser(Access::CHURCH_AUDITOR);
    p315Assign($et, $auditor, $church);
    $started = p315In(fn () => SubmissionService::draft($treasurer, $form, p315Sabbath('2026-10-31')));
    $this->postJson('/api/v1/audit/periods', ['church_id' => $church->id, 'period_id' => p315Month('2026-10-01')->id], p315H($auditor))->assertCreated();

    $all = collect($this->getJson('/api/v1/my/forms', p315H($treasurer))->assertOk()->json('data'));
    $weeks = $all->where('form.key', 'church_weekly')->keyBy('period.ends_on');
    expect($weeks)->not->toHaveKey('2026-10-24')
        ->and($weeks['2026-10-31']['closed'])->toBe('period_audited')->and($weeks['2026-10-31']['submission_id'])->toBe($started->id)
        ->and($weeks->where('closed', null)->count())->toBe($weeks->count() - 1);
    // A closed draft is not due.
    $due = collect($this->getJson('/api/v1/me/summary', p315H($treasurer))->assertOk()->json('tiles'))->firstWhere('key', 'reports_due')['value'];
    expect($due)->toBe($all->where('closed', null)->whereNotIn('display_status', ['submitted', 'late'])->count());
});

test('roll-ups follow section routing: a viewer routed only the details gets no remittances figures (L319.3)', function () {
    [$church, $treasurer, $pastor, $weekly] = p315Setup('Routed Church');
    $church->forceFill(['treasury_live_from' => '2026-07-01'])->save();
    $base = p315Send($treasurer, $weekly, '2026-09-26', 1);
    p315Week($base, $church, '2026-10-03', ['tithe' => 1000]);
    $october = p315Month('2026-10-01');
    $id = $this->postJson("/api/v1/forms/monthly_financial/periods/{$october->id}/draft", [], p315H($pastor))->assertSuccessful()->json('submission.id');
    $answers = $this->getJson("/api/v1/submissions/{$id}", p315H($pastor))->assertOk()->json('submission.answers');
    $answers['details']['pastor_name'] = 'District Pastor';
    $this->putJson("/api/v1/submissions/{$id}", ['answers' => $answers], p315H($pastor))->assertOk();
    p315In(function () use ($id, $pastor) {
        $draft = Submission::query()->findOrFail($id);
        $warnings = array_column(array_filter(SubmissionService::preview($draft)['violations'], fn ($v) => $v['severity'] === 'warning'), 'id');
        SubmissionService::submit($draft->refresh(), $pastor, $warnings);
    });
    $health = $this->makeUser('departmental_director');
    $this->postToUnit($health, 'health_ministries');
    p315In(fn () => FormAudience::query()->create([
        'form_id' => Form::query()->where('key', 'monthly_financial')->value('id'), 'department_id' => Department::query()->where('key', 'health_ministries')->value('id'),
        'audience' => FormAudience::AUDIENCE_UNIT, 'relation' => FormAudience::RECIPIENT, 'section_key' => 'details',
    ]));
    $own = "remittances.church_{$church->id}.tithe";

    $routed = $this->getJson("/api/v1/submissions/{$id}", p315H($health))->assertOk()->json('submission');
    expect($routed['answers'])->not->toHaveKey('remittances')
        ->and(collect(array_keys((array) $routed['rollups']))->filter(fn ($k) => str_starts_with((string) $k, 'remittances.'))->all())->toBe([])
        ->and(collect($routed['church_rows'] ?? [])->pluck('weekly')->filter()->all())->toBe([]);
    // The pastor, who gets every section, still sees them.
    $mine = $this->getJson("/api/v1/submissions/{$id}", p315H($pastor))->assertOk()->json('submission');
    expect((array) $mine['rollups'])->toHaveKey($own)
        ->and(collect($mine['church_rows'])->firstWhere('church_id', $church->id)['weekly'])->toBe(['weeks_final' => 1, 'weeks_expected' => 5]);
});

test('the 50% shares add up in the currency\'s units: 1,001 is 501 remitted and 500 local, stored and printed (L319.4)', function () {
    Storage::fake('local');
    [, $treasurer, $pastor, $form] = p315Setup('Split Church');
    $cashBook = collect(p315In(fn () => $form->currentVersion->definition)['sections'])->firstWhere('key', 'cash_book');
    expect($cashBook['columns_from']['expanded']['share_places'])->toBe(0);
    $week = p315In(function () use ($treasurer, $form) {
        $draft = SubmissionService::draft($treasurer, $form, p315Sabbath('2026-10-31'));
        SubmissionService::saveDraft($draft, ['cash_book' => [['giver' => ['loose' => true], 'receipt_no' => 1, 'fund_sabbath_school' => 1001]],
            'statement' => ['brought_forward' => 0, 'less_payment' => 0]], [], $treasurer);
        $warnings = array_column(array_filter(SubmissionService::preview($draft->refresh())['violations'], fn ($v) => $v['severity'] === 'warning'), 'id');

        return SubmissionService::submit($draft->refresh(), $treasurer, $warnings);
    });
    expect($week->answers['cash_book'][0]['combined_lcb'])->toEqual(500);
    p315Final($week, $treasurer, $pastor, '2026-11-02');
    $group = TreasuryWeekTotal::withoutGlobalScope('conference')->where('submission_id', $week->id)->where('line', 'group')->firstOrFail();
    expect((string) $group->amount)->toBe('1001.0000')->and((string) $group->remitted)->toBe('501.0000')->and((string) $group->retained)->toBe('500.0000');

    $cells = collect(p315Cells($this->getJson("/api/v1/submissions/{$week->id}/paper", p315H($pastor))->assertOk()->json('paper.blocks')));
    $printed = fn (int $n) => $cells->filter(fn (array $c) => (float) $c['num'] === (float) $n);
    expect($printed(501)->isNotEmpty())->toBeTrue()->and($printed(500)->isNotEmpty())->toBeTrue()
        ->and($printed(501)->pluck('text')->unique()->values()->all())->toBe(['501'])
        ->and($printed(500)->pluck('text')->unique()->values()->all())->toBe(['500'])
        ->and($cells->contains(fn (array $c) => fmod((float) $c['num'], 1.0) !== 0.0))->toBeFalse();
});

test('an assignment not started is cancelled by ending it the day before; the IT admin withdraws a pending one (L319.5)', function () {
    [$church, $treasurer, , $form] = p315Setup('Cancel Church');
    $et = $this->makeUser('executive_treasurer');
    $itAdmin = $this->makeUser('it_admin');
    $auditor = $this->makeUser(Access::CHURCH_AUDITOR);
    $assign = fn (User $by, Church $at, string $starts) => $this->postJson('/api/v1/auditor-assignments',
        ['user_id' => $auditor->id, 'church_id' => $at->id, 'starts_on' => $starts], p315H($by))->assertCreated()->json('assignment');
    $end = fn (User $who, array $a, string $on) => $this->postJson("/api/v1/auditor-assignments/{$a['id']}/end", ['ends_on' => $on], p315H($who));

    $later = $assign($et, $church, '2026-11-20');
    $end($et, $later, '2026-11-19')->assertOk()->assertJsonPath('assignment.status', 'cancelled')->assertJsonPath('assignment.ends_on', '2026-11-19');
    $log = AuditLog::withoutGlobalScope('conference')->where('action', 'auditor.cancel')->latest('id')->firstOrFail();
    expect($log->meta)->toMatchArray(['auditor_assignment_id' => $later['id'], 'to' => '2026-11-19', 'pending' => false]);
    $end($et, $later, '2026-11-30')->assertStatus(409)->assertJsonPath('error.code', 'assignment_closed')->assertJsonPath('error.details.status', 'cancelled');

    // A pending one the IT admin made, past its start: only they withdraw it so; it cannot be confirmed after.
    $other = p315In(fn () => Church::query()->create(['district_id' => $church->district_id, 'name' => 'Pending Church', 'type' => 'organised']));
    $pending = $assign($itAdmin, $other, '2026-11-01');
    $end($et, $pending, '2026-10-31')->assertStatus(422)->assertJsonPath('error.details.field', 'ends_on');
    $end($itAdmin, $pending, '2026-10-31')->assertOk()->assertJsonPath('assignment.status', 'cancelled');
    $this->postJson("/api/v1/auditor-assignments/{$pending['id']}/confirm", [], p315H($et))
        ->assertStatus(409)->assertJsonPath('error.code', 'not_pending')->assertJsonPath('error.details.status', 'cancelled');
    $cancelled = collect($this->getJson('/api/v1/auditor-assignments?status=cancelled', p315H($et))->assertOk()->json('data'))->pluck('id')->sort()->values()->all();
    expect($cancelled)->toBe(collect([$later['id'], $pending['id']])->sort()->values()->all());

    // On the day it would have started, the auditor reads nothing of the church.
    $sent = p315Send($treasurer, $form, '2026-10-31', 5000);
    $this->travelTo(now()->setDate(2026, 11, 20));
    expect(TreasuryAccess::isAuditorOf($auditor->refresh(), (int) $church->id, '2026-11-20'))->toBeFalse();
    $this->getJson("/api/v1/submissions/{$sent->id}", p315H($auditor))->assertForbidden();
    expect(AuditLog::withoutGlobalScope('conference')->where('user_id', $auditor->id)->where('action', 'giving.view')->count())->toBe(0);
});

test('the audit report PDF writes giving.view for each report whose giver-row corrections it prints (L319.8)', function () {
    [$church, $treasurer, , $form] = p315Setup('Report Church');
    $et = $this->makeUser('executive_treasurer');
    $auditor = $this->makeUser(Access::CHURCH_AUDITOR);
    p315Assign($et, $auditor, $church);
    $sent = p315Send($treasurer, $form, '2026-10-31', 5000);
    $this->postJson("/api/v1/submissions/{$sent->id}/findings", [
        'note' => 'Tithe counted twice', 'correction' => ['path' => 'cash_book.0.fund_tithe', 'value' => 2500],
    ], p315H($auditor))->assertCreated();
    $this->postJson("/api/v1/submissions/{$sent->id}/findings", ['note' => 'The receipt book was not shown'], p315H($auditor))->assertCreated();

    $pdf = $this->get("/api/v1/audit/churches/{$church->id}/report.pdf?period=".p315Month('2026-10-01')->id, p315H($auditor))->assertOk();
    expect($pdf->headers->get('Cache-Control'))->toContain('no-store');
    $reads = AuditLog::withoutGlobalScope('conference')->where('user_id', $auditor->id)->where('action', 'giving.view')->where('meta->context', 'audit_report')->get();
    expect($reads)->toHaveCount(1)->and((int) $reads[0]->subject_id)->toBe($sent->id)->and($reads[0]->meta['rows'])->toBe(1);
});

test('a combined group is rounded once and its funds\' remitted lines are allotted from it by largest remainder (L321.2)', function () {
    Storage::fake('local');
    [, $treasurer, $pastor, $form] = p315Setup('Allot Church');
    $week = p315In(function () use ($treasurer, $form) {
        $draft = SubmissionService::draft($treasurer, $form, p315Sabbath('2026-10-31'));
        SubmissionService::saveDraft($draft, ['cash_book' => [['giver' => ['loose' => true], 'receipt_no' => 1, 'fund_sabbath_school' => 1001, 'fund_divine_offering' => 1001]],
            'statement' => ['brought_forward' => 0, 'less_payment' => 0]], [], $treasurer);
        $warnings = array_column(array_filter(SubmissionService::preview($draft->refresh())['violations'], fn ($v) => $v['severity'] === 'warning'), 'id');

        return SubmissionService::submit($draft->refresh(), $treasurer, $warnings);
    });
    p315Final($week, $treasurer, $pastor, '2026-11-02');
    $lines = TreasuryWeekTotal::withoutGlobalScope('conference')->where('submission_id', $week->id)->get()->keyBy(fn ($t) => $t->line.':'.$t->fund_key);
    $group = $lines['group:combined_offering'];
    $funds = $lines->filter(fn ($t) => $t->line === 'fund' && $t->kind === 'combined');
    $add = fn (string $column) => (string) $funds->reduce(fn ($carry, $t) => $carry->plus((string) $t->{$column}), BigDecimal::zero())->toScale(4);

    expect((string) $group->amount)->toBe('2002.0000')->and((string) $group->remitted)->toBe('1001.0000')->and((string) $group->retained)->toBe('1001.0000')
        // 500.5 each: the unit left goes to the first in the fund list (a tie).
        ->and((string) $lines['fund:sabbath_school']->remitted)->toBe('501.0000')->and((string) $lines['fund:sabbath_school']->retained)->toBe('500.0000')
        ->and((string) $lines['fund:divine_offering']->remitted)->toBe('500.0000')->and((string) $lines['fund:divine_offering']->retained)->toBe('501.0000')
        ->and($add('remitted'))->toBe('1001.0000')->and($add('retained'))->toBe((string) $group->retained);
});
