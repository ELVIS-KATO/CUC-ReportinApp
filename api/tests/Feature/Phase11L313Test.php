<?php

use App\Exceptions\AppException;
use App\Forms\DefinitionUpgrader;
use App\Forms\DefinitionValidator;
use App\Models\AuditedPeriod;
use App\Models\AuditFinding;
use App\Models\Church;
use App\Models\Form;
use App\Models\Period;
use App\Models\Posting;
use App\Models\Setting;
use App\Models\Submission;
use App\Models\SubmissionRevision;
use App\Models\TreasuryWeekTotal;
use App\Models\User;
use App\Services\SubmissionEditService;
use App\Services\SubmissionService;
use App\Services\Treasury\RollupFill;
use App\Support\Access;
use App\Support\CurrentConference;
use App\Support\Settings\Settings;
use Database\Seeders\ProposedFormsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

/*
 * Phase 11, the Lead's decisions L313.3 to L313.6: an audited period is closed (no audit adjustment
 * or new correction after the mark, no mark while a finding in it is not settled), the auditor's
 * views open with either permission, the analysis's title from org.short_name, and dashboard
 * figures summed from the final week totals of the live churches.
 */

function p313H(User $user): array
{
    Auth::forgetGuards();
    Settings::instance()->forget();

    return test()->tokenHeaders($user);
}

function p313In(callable $fn): mixed
{
    return app(CurrentConference::class)->within(test()->cuc()->id, $fn);
}

/** A church in Makerere with its treasurer, the district pastor and the published proposal. */
function p313Setup(string $name): array
{
    $district = test()->district('Makerere');
    $church = p313In(fn () => Church::query()->create(['district_id' => $district->id, 'name' => $name, 'type' => 'organised']));
    $treasurer = test()->makeUser(Access::CHURCH_TREASURER);
    p313In(fn () => Posting::query()->create([
        'user_id' => $treasurer->id, 'post_type' => Posting::TYPE_CHURCH, 'position' => Posting::CHURCH_TREASURER,
        'district_id' => $district->id, 'church_id' => $church->id, 'status' => 'active', 'starts_on' => now()->subDay()->toDateString(),
    ]));
    $pastor = test()->makeUser('district_pastor', $district);
    p313In(fn () => (new ProposedFormsSeeder)->run());
    $form = p313In(fn () => Form::query()->where('key', 'church_weekly')->firstOrFail());

    return [$church, $treasurer, $pastor, $form];
}

function p313Sabbath(string $date): Period
{
    return Period::withoutGlobalScope('conference')->where('cycle', 'weekly')->where('starts_on', '<=', $date)->where('ends_on', '>=', $date)->firstOrFail();
}

function p313Month(string $start): Period
{
    return Period::withoutGlobalScope('conference')->where('cycle', 'monthly')->where('starts_on', $start)->firstOrFail();
}

/** Draft, save and send one week with one loose-cash line of tithe. */
function p313Send(User $treasurer, Form $form, string $sabbath, int $tithe): Submission
{
    return p313In(function () use ($treasurer, $form, $sabbath, $tithe) {
        $draft = SubmissionService::draft($treasurer, $form, p313Sabbath($sabbath));
        SubmissionService::saveDraft($draft, ['cash_book' => [['giver' => ['loose' => true], 'receipt_no' => 1, 'fund_tithe' => $tithe]],
            'statement' => ['brought_forward' => 0, 'less_payment' => 0]], [], $treasurer);
        $warnings = array_column(array_filter(SubmissionService::preview($draft->refresh())['violations'], fn ($v) => $v['severity'] === 'warning'), 'id');

        return SubmissionService::submit($draft->refresh(), $treasurer, $warnings);
    });
}

/** A copy of a sent week for another church or Sabbath, with its week totals written as given. */
function p313Week(Submission $base, Church $church, string $sabbath, array $lines, bool $final = true, string $currency = 'UGX'): Submission
{
    return p313In(function () use ($base, $church, $sabbath, $lines, $final, $currency) {
        $copy = $base->replicate(['alive_key', 'subject_key', 'reference_no']);
        $copy->period_id = p313Sabbath($sabbath)->id;
        $copy->church_id = $church->id;
        $copy->district_id = $church->district_id;
        $copy->save();
        foreach ($lines as $fund => $amount) {
            TreasuryWeekTotal::query()->create([
                'church_id' => $church->id, 'district_id' => $church->district_id, 'submission_id' => $copy->id, 'revision_version' => 1,
                'sabbath_on' => $sabbath, 'line' => 'fund', 'fund_key' => $fund, 'kind' => 'trust', 'amount' => $amount, 'remitted' => $amount,
                'retained' => 0, 'currency_code' => $currency, 'is_final' => $final,
            ]);
        }

        return $copy;
    });
}

function p313Assign(User $et, User $auditor, Church $church): void
{
    test()->postJson('/api/v1/auditor-assignments', ['user_id' => $auditor->id, 'church_id' => $church->id, 'starts_on' => '2026-10-01'], p313H($et))->assertCreated();
}

test('a period is marked only once its findings are settled, and nothing changes after the mark (L313.3, B15)', function () {
    Storage::fake('local');
    [$church, $treasurer, $pastor, $form] = p313Setup('Settled Church');
    $et = $this->makeUser('executive_treasurer');
    $auditor = $this->makeUser(Access::CHURCH_AUDITOR);
    p313Assign($et, $auditor, $church);
    $october = p313Send($treasurer, $form, '2026-10-31', 5000);
    $november = p313Send($treasurer, $form, '2026-11-07', 6000);
    $raise = fn (Submission $s, array $body) => $this->postJson("/api/v1/submissions/{$s->id}/findings", ['note' => 'Seen at the visit'] + $body, p313H($auditor));
    $mark = fn () => $this->postJson('/api/v1/audit/periods', ['church_id' => $church->id, 'period_id' => p313Month('2026-10-01')->id], p313H($auditor));

    $corrected = $raise($october, ['correction' => ['path' => 'cash_book.0.fund_tithe', 'value' => 2500]])->assertCreated()->json('finding');
    $raise($november, ['path' => 'cash_book.0.receipt_no'])->assertCreated(); // November's finding does not hold October
    $mark()->assertStatus(409)->assertJsonPath('error.code', 'findings_open')
        ->assertJsonPath('error.details.count', 1)->assertJsonPath('error.details.finding_ids', [$corrected['id']]);

    // Disputed is not settled; the pastor's confirmation closes it, not applied.
    $this->postJson("/api/v1/findings/{$corrected['id']}/answer", ['response' => 'dispute', 'note' => 'Counted once'], p313H($treasurer))->assertOk();
    $mark()->assertStatus(409)->assertJsonPath('error.code', 'findings_open');
    $this->postJson("/api/v1/findings/{$corrected['id']}/confirm", [], p313H($pastor))->assertOk()->assertJsonPath('finding.outcome', 'not_applied');

    // Accepted but not yet confirmed is not settled either.
    $note = $raise($october, ['path' => 'cash_book.0.receipt_no'])->assertCreated()->json('finding');
    $this->postJson("/api/v1/findings/{$note['id']}/answer", ['response' => 'accept', 'note' => 'Yes'], p313H($treasurer))->assertOk();
    $mark()->assertStatus(409)->assertJsonPath('error.details.finding_ids', [$note['id']]);
    $this->postJson("/api/v1/findings/{$note['id']}/confirm", [], p313H($pastor))->assertOk();
    // L315.4: and once October's sent week is final (its slip, then the pastor).
    $mark()->assertStatus(409)->assertJsonPath('error.code', 'weeks_open')->assertJsonPath('error.details.submission_ids', [$october->id]);
    $this->post("/api/v1/submissions/{$october->id}/attachments", [
        'file' => UploadedFile::fake()->create('slip.pdf', 20, 'application/pdf'), 'field_key' => 'deposit_slips', 'banking_date' => '2026-11-02', 'amount' => '5000',
    ], p313H($treasurer))->assertCreated();
    $this->postJson("/api/v1/submissions/{$october->id}/sign-off", [], p313H($pastor))->assertOk();
    $mark()->assertCreated();

    // After the mark: a correction is refused at once (B15); a finding without one may still be raised (B6).
    $raise($october, ['correction' => ['path' => 'cash_book.0.fund_tithe', 'value' => 1]])
        ->assertStatus(409)->assertJsonPath('error.code', 'period_audited')->assertJsonPath('error.details.by', $auditor->name);
    $raise($october, ['note' => 'The mark was early'])->assertCreated();
    expect($october->refresh()->answers['cash_book'][0]['fund_tithe'])->toEqual(5000);
});

test('an accepted correction is not applied once its period is audited, even if accepted before the mark (L313.3)', function () {
    [$church, $treasurer, $pastor, $form] = p313Setup('Closed Church');
    $et = $this->makeUser('executive_treasurer');
    $auditor = $this->makeUser(Access::CHURCH_AUDITOR);
    p313Assign($et, $auditor, $church);
    $sent = p313Send($treasurer, $form, '2026-10-31', 5000);
    $finding = $this->postJson("/api/v1/submissions/{$sent->id}/findings", [
        'note' => 'Tithe counted twice', 'correction' => ['path' => 'cash_book.0.fund_tithe', 'value' => 2500],
    ], p313H($auditor))->assertCreated()->json('finding');
    $this->postJson("/api/v1/findings/{$finding['id']}/answer", ['response' => 'accept', 'note' => 'Agreed'], p313H($treasurer))->assertOk();
    // A mark that came first (written as the mark writes it, without its findings check).
    $october = p313Month('2026-10-01');
    p313In(fn () => AuditedPeriod::query()->create([
        'church_id' => $church->id, 'period_id' => $october->id, 'starts_on' => '2026-10-01', 'ends_on' => '2026-10-31',
        'auditor_id' => $auditor->id, 'audited_at' => now(),
    ]));

    $this->postJson("/api/v1/findings/{$finding['id']}/confirm", [], p313H($pastor))
        ->assertStatus(409)->assertJsonPath('error.code', 'period_audited')->assertJsonPath('error.details.by', $auditor->name);
    expect(p313In(fn () => AuditFinding::query()->findOrFail($finding['id'])->status))->toBe(AuditFinding::ACCEPTED)
        ->and($sent->refresh()->answers['cash_book'][0]['fund_tithe'])->toEqual(5000)->and($sent->edit_count)->toBe(0)
        ->and(SubmissionRevision::withoutGlobalScope('conference')->where('submission_id', $sent->id)->where('action', 'audit_adjustment')->exists())->toBeFalse();
    // The adjustment itself refuses too, whoever calls it.
    $refused = p313In(function () use ($sent, $pastor, $finding) {
        try {
            SubmissionEditService::auditAdjustment($sent, $pastor, (int) $finding['id'], 'cash_book.0.fund_tithe', 2500);
        } catch (AppException $e) {
            return [$e->status, $e->errorCode];
        }

        return null;
    });
    expect($refused)->toBe([409, 'period_audited']);
});

test('the auditor\'s views open with either auditor permission; the assignment decides the churches (L313.4)', function () {
    [$church] = p313Setup('Visit Church');
    // The Executive Treasurer holds audit.findings.raise and not audit.periods.mark (RBAC_MATRIX).
    $et = $this->makeUser('executive_treasurer');
    $this->getJson('/api/v1/audit/churches', p313H($et))->assertOk()->assertJsonPath('data', []);
    $this->getJson("/api/v1/audit/churches/{$church->id}/weekly", p313H($et))->assertForbidden();
    $this->getJson("/api/v1/audit/churches/{$church->id}/exceptions", p313H($et))->assertForbidden();
    $this->getJson('/api/v1/audit/churches', p313H($this->makeUser('departmental_director')))->assertForbidden();

    $auditor = $this->makeUser(Access::CHURCH_AUDITOR);
    p313Assign($et, $auditor, $church);
    $this->getJson('/api/v1/audit/churches', p313H($auditor))->assertOk()->assertJsonPath('data.0.church.id', $church->id);
    $this->getJson("/api/v1/audit/churches/{$church->id}/weekly", p313H($auditor))->assertOk();
});

test('the analysis takes its title from the conference\'s short name (L313.5)', function () {
    [$church] = p313Setup('Title Church');
    $et = $this->makeUser('executive_treasurer');
    $url = "/api/v1/treasury/analysis?district={$church->district_id}&year=2026";
    $short = (string) p313In(fn () => Settings::instance()->get('org.short_name'));
    expect($short)->not->toBe('');
    $this->getJson($url, p313H($et))->assertOk()->assertJsonPath('document.title', $short.' Sabbath Collections District Analysis');

    p313In(fn () => Setting::query()->where('key', 'org.short_name')->firstOrFail()->update(['value' => 'Test Field']));
    $this->getJson($url, p313H($et))->assertOk()->assertJsonPath('document.title', 'Test Field Sabbath Collections District Analysis');
    expect(__('cuc.treasury.analysis_title'))->not->toContain('CUC');
});

test('a dashboard figure from the weekly reports sums the final weeks of the live churches in view, month by month (L313.6, B16)', function () {
    [$church, $treasurer, $pastor, $form] = p313Setup('Live Church');
    $base = p313Send($treasurer, $form, '2026-09-26', 1);
    $late = p313In(fn () => Church::query()->create(['district_id' => $church->district_id, 'name' => 'Later Church', 'type' => 'organised']));
    $never = p313In(fn () => Church::query()->create(['district_id' => $church->district_id, 'name' => 'Paper Church', 'type' => 'organised']));
    $church->forceFill(['treasury_live_from' => '2026-10-01'])->save();
    $late->forceFill(['treasury_live_from' => '2026-10-15'])->save();
    p313Week($base, $church, '2026-10-03', ['tithe' => '10000.2500', 'sabbath_school' => 400]);
    p313Week($base, $church, '2026-10-17', ['tithe' => 99999], final: false);
    p313Week($base, $church, '2026-10-24', ['tithe' => 7], currency: 'USD');
    p313Week($base, $church, '2026-10-31', ['tithe' => '20000.2500']);
    p313Week($base, $church, '2026-11-07', ['tithe' => 5000]);
    p313Week($base, $late, '2026-10-24', ['tithe' => 300]);   // October: not live on the 1st
    p313Week($base, $late, '2026-11-14', ['tithe' => 1000]);
    p313Week($base, $never, '2026-10-10', ['tithe' => 70000]); // never live

    $admin = $this->makeUser('it_admin');
    $figures = (array) p313In(fn () => Setting::query()->where('key', 'dashboard.figures')->firstOrFail()->value);
    $put = fn (array $values) => $this->putJson('/api/v1/admin/settings', ['values' => ['dashboard.figures' => $values]], p313H($admin));
    $put([...$figures, 'tithe_target' => ['source' => 'treasury', 'fund' => 'tithe']])
        ->assertStatus(422)->assertJsonPath('error.details.0.field', 'values.dashboard.figures');
    $weekly = ['source' => 'treasury', 'fund' => 'tithe', 'measure' => 'total'];
    $put([...$figures, 'tithe_received' => $weekly, 'tithe_received_m1' => $weekly, 'tithe_received_m2' => $weekly, 'tithe_received_m3' => $weekly])->assertOk();

    $kpi = fn (string $query) => collect($this->getJson('/api/v1/dashboard?'.$query, p313H($pastor))->assertOk()->json('kpis'))->keyBy('key')['tithe'];
    expect($kpi('range=month&month=2026-10'))->toMatchArray(['value' => 30000.5, 'source_cycle' => 'monthly', 'range' => 'month', 'unit' => 'UGX']);
    expect($kpi('range=month&month=2026-11')['value'])->toEqual(6000)
        ->and($kpi('range=month&month=2026-09')['value'])->toBeIn([null, 0, 0.0]);
    $quarter = $kpi('range=quarter&month=2026-11');
    expect($quarter['value'])->toEqual(36000.5)->and($quarter['source_cycle'])->toBe('monthly')
        ->and(end($quarter['spark']))->toEqual(36000.5);
});

/** Every `rollup` of a definition by answer path (`*` for a block). */
function p313Rollups(array $sections, string $prefix, array &$out): void
{
    foreach ($sections as $section) {
        $at = $prefix.$section['key'];
        foreach ([...($section['fields'] ?? []), ...($section['columns'] ?? []), ...($section['rows'] ?? [])] as $element) {
            if (is_array($element) && isset($element['rollup'])) {
                $out[$at.'.'.$element['key']] = $element['rollup'];
            }
        }
        p313Rollups($section['block_sections'] ?? [], $at.'.*.', $out);
    }
}

test('the four shared forms fill from the weekly totals only where a label names one fund, one group or every fund but tithe (L313.7, B17, L341.3, L342.5)', function () {
    $definitions = p313In(fn () => Form::query()->whereIn('key', ['church_tithe_q', 'stewardship_q', 'church_monthly', 'monthly_financial'])
        ->with('currentVersion')->get()->mapWithKeys(fn (Form $f) => [$f->key => $f->currentVersion->definition])->all());
    $found = [];
    foreach ($definitions as $key => $definition) {
        $paths = [];
        p313Rollups($definition['sections'], '', $paths);
        foreach ($paths as $path => $rollup) {
            $found["{$key}:{$path}"] = $rollup;
        }
    }
    $month = fn (string $fund, string $measure, string $part) => ['fund' => $fund, 'measure' => $measure, 'part' => $part];
    $expected = [
        'church_tithe_q:tithe.m1_received' => $month('tithe', 'total', 'month_1'),
        'church_tithe_q:tithe.m1_remitted' => $month('tithe', 'remitted', 'month_1'),
        'church_tithe_q:tithe.m2_received' => $month('tithe', 'total', 'month_2'),
        'church_tithe_q:tithe.m2_remitted' => $month('tithe', 'remitted', 'month_2'),
        'church_tithe_q:tithe.m3_received' => $month('tithe', 'total', 'month_3'),
        'church_tithe_q:tithe.m3_remitted' => $month('tithe', 'remitted', 'month_3'),
        'stewardship_q:church.*.tithes.tithe_returned' => ['fund' => 'tithe', 'measure' => 'total', 'parts' => ['m1' => 'month_1', 'm2' => 'month_2', 'm3' => 'month_3']],
        // D99 (L342.5): the offering given is every fund except tithe.
        'stewardship_q:church.*.tithes.offering_given' => ['except' => ['tithe'], 'measure' => 'total', 'parts' => ['m1' => 'month_1', 'm2' => 'month_2', 'm3' => 'month_3']],
        'church_monthly:stats.offering_ytd' => ['except' => ['tithe'], 'measure' => 'total', 'part' => 'period'],
        'church_monthly:stats.tithe_ytd' => $month('tithe', 'total', 'period'),
        'church_monthly:stats.kireka_ytd' => $month('kireka_hospital', 'total', 'period'),
        // L341.4: the camp meeting is counted by calendar year.
        'church_monthly:stats.camp_offering_ytd' => $month('camp_meeting_offering', 'total', 'calendar_ytd'),
        'church_monthly:stats.camp_expense_ytd' => $month('camp_meeting_expense', 'total', 'calendar_ytd'),
        'monthly_financial:remittances.tithe' => $month('tithe', 'remitted', 'period'),
        'monthly_financial:remittances.camp_off' => $month('camp_meeting_offering', 'remitted', 'period'),
        'monthly_financial:remittances.sabbath_13' => $month('thirteenth_sabbath', 'remitted', 'period'),
        'monthly_financial:remittances.prime' => $month('prime_radio', 'remitted', 'period'),
        // D100 (L342.2): the Hope column is the one Hope Channel fund.
        'monthly_financial:remittances.hope_tv' => $month('hope_channel', 'remitted', 'period'),
        'monthly_financial:remittances.adra' => $month('adra', 'remitted', 'period'),
        // L341.3: the combined offering is the remitted half of the group; KAH is the Kireka fund (B24).
        'monthly_financial:remittances.combined_offering' => ['group' => 'combined_offering', 'measure' => 'remitted', 'part' => 'period'],
        'monthly_financial:remittances.kah' => $month('kireka_hospital', 'remitted', 'period'),
    ];
    ksort($found);
    ksort($expected);
    expect($found)->toBe($expected);
    // B4: a matrix row takes `parts` (one part per column), never `part`.
    $bad = $definitions['stewardship_q'];
    foreach ($bad['sections'] as $s => $section) {
        foreach ($section['block_sections'] ?? [] as $b => $sub) {
            foreach ($sub['rows'] ?? [] as $r => $row) {
                if (isset($row['rollup'])) {
                    $bad['sections'][$s]['block_sections'][$b]['rows'][$r]['rollup'] = ['fund' => 'tithe', 'part' => 'month_1'];
                }
            }
        }
    }
    $codes = fn (array $d) => collect(DefinitionValidator::issues(DefinitionUpgrader::toV2($d)))->pluck('code')->all();
    expect($codes($definitions['stewardship_q']))->not->toContain('invalid_rollup')->and($codes($bad))->toContain('invalid_rollup');

    // A live church: the mapped fields are filled from its final weeks, the others stay as typed.
    [$church, $treasurer, , $form] = p313Setup('Shared Church');
    $base = p313Send($treasurer, $form, '2026-09-26', 1);
    $church->forceFill(['treasury_live_from' => '2026-07-01'])->save();
    p313Week($base, $church, '2026-09-05', ['camp_meeting_offering' => 500]);
    $october = p313Week($base, $church, '2026-10-03', ['tithe' => 1000, 'camp_meeting_offering' => 200, 'thirteenth_sabbath' => 30, 'prime_radio' => 4,
        'hope_channel' => 5, 'adra' => 6, 'kireka_hospital' => 70, 'camp_meeting_expense' => 80, 'sabbath_school' => 900]);
    // The combined offering's group line (half remitted); `except` reads fund lines only, so it is not counted twice.
    p313In(fn () => TreasuryWeekTotal::query()->create([
        'church_id' => $church->id, 'district_id' => $church->district_id, 'submission_id' => $october->id, 'revision_version' => 1,
        'sabbath_on' => '2026-10-03', 'line' => 'group', 'fund_key' => 'combined_offering', 'kind' => 'combined', 'amount' => 900, 'remitted' => 450,
        'retained' => 450, 'currency_code' => 'UGX', 'is_final' => true,
    ]));
    p313Week($base, $church, '2026-11-07', ['tithe' => 2000]);
    $fill = function (string $key, Period $period, array $answers) use ($definitions, $church) {
        $submission = new Submission(['conference_id' => $church->conference_id, 'district_id' => $church->district_id]);
        $submission->setRelation('period', $period);

        return p313In(fn () => RollupFill::apply($submission, $definitions[$key], $answers))[0];
    };
    $q4 = Period::withoutGlobalScope('conference')->where('cycle', 'quarterly')->where('year', 2026)->where('number', 4)->firstOrFail();

    $row = $fill('monthly_financial', p313Month('2026-10-01'), ['remittances' => ['r1' => ['_church_id' => $church->id, 'tithe' => 1, 'kah' => 33, 'combined_offering' => 44]]]);
    expect($row['remittances']['r1'])->toMatchArray(['tithe' => 1000, 'camp_off' => 200, 'sabbath_13' => 30, 'prime' => 4, 'hope_tv' => 5, 'adra' => 6,
        'kah' => 70, 'combined_offering' => 450]);
    $row = $fill('church_monthly', $q4, ['stats' => ['r1' => ['_church_id' => $church->id, 'offering_ytd' => 55]]]);
    // Every fund but tithe in Q4: 200 + 30 + 4 + 5 + 6 + 70 + 80 + 900 (September's 500 is outside the quarter).
    expect($row['stats']['r1'])->toMatchArray(['tithe_ytd' => 3000.0, 'kireka_ytd' => 70.0, 'camp_offering_ytd' => 700.0, 'camp_expense_ytd' => 80.0, 'offering_ytd' => 1295.0]);
    $row = $fill('church_tithe_q', $q4, ['tithe' => ['r1' => ['_church_id' => $church->id, 'quarterly_target' => 9]]]);
    expect($row['tithe']['r1'])->toMatchArray(['m1_received' => 1000.0, 'm1_remitted' => 1000.0, 'm2_received' => 2000.0, 'm3_received' => 0.0, 'quarterly_target' => 9]);
    $row = $fill('stewardship_q', $q4, ['church' => ['b1' => ['_church_id' => $church->id, 'tithes' => ['offering_given' => ['m1' => 9]]]]]);
    expect($row['church']['b1']['tithes'])->toMatchArray(['tithe_returned' => ['m1' => 1000.0, 'm2' => 2000.0, 'm3' => 0.0], 'offering_given' => ['m1' => 1295.0, 'm2' => 0.0, 'm3' => 0.0]]);
});
