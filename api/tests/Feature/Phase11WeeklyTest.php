<?php

use App\Forms\FundExpansion;
use App\Http\Controllers\Api\V1\ExportController;
use App\Models\AuditLog;
use App\Models\Church;
use App\Models\Form;
use App\Models\Giver;
use App\Models\Period;
use App\Models\Posting;
use App\Models\Submission;
use App\Models\SubmissionRevision;
use App\Models\TreasuryWeekTotal;
use App\Models\User;
use App\Services\SignOffService;
use App\Services\SubmissionService;
use App\Services\Treasury\RollupFill;
use App\Services\Treasury\TreasuryRollups;
use App\Support\Access;
use App\Support\CurrentConference;
use Carbon\CarbonImmutable;
use Database\Seeders\ProposedFormsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

/*
 * Phase 11 (L300 to L310): the proposed weekly report on a scratch database: the fund columns from
 * the setting, givers in the cash book, the slip before the pastor confirms, week totals with the
 * 50% split, roll-ups, the Official Use record, the usual-range check, findings and "Audited".
 */

function p11wH(User $user): array
{
    Auth::forgetGuards();

    return test()->tokenHeaders($user);
}

function p11wIn(callable $fn): mixed
{
    return app(CurrentConference::class)->within(test()->cuc()->id, $fn);
}

/** The church, its treasurer, the district pastor and the published proposal. */
function p11wSetup(string $name = 'Weekly Church'): array
{
    $district = test()->district('Makerere');
    $church = p11wIn(fn () => Church::query()->create(['district_id' => $district->id, 'name' => $name, 'type' => 'organised']));
    $treasurer = test()->makeUser(Access::CHURCH_TREASURER);
    p11wIn(fn () => Posting::query()->create([
        'user_id' => $treasurer->id, 'post_type' => Posting::TYPE_CHURCH, 'position' => Posting::CHURCH_TREASURER,
        'district_id' => $district->id, 'church_id' => $church->id, 'status' => 'active', 'starts_on' => now()->subDay()->toDateString(),
    ]));
    $pastor = test()->makeUser('district_pastor', $district);
    p11wIn(fn () => (new ProposedFormsSeeder)->run());
    $form = p11wIn(fn () => Form::query()->where('key', 'church_weekly')->firstOrFail());

    return [$church, $treasurer, $pastor, $form];
}

function p11wGiver(Church $church, User $treasurer, string $name, string $gender = 'F'): Giver
{
    return p11wIn(fn () => Giver::query()->create([
        'conference_id' => $church->conference_id, 'church_id' => $church->id, 'name' => $name, 'name_normalised' => Giver::normalise($name),
        'gender' => $gender, 'notice_version' => 1, 'informed_at' => now(), 'added_by' => $treasurer->id,
    ]));
}

function p11wSabbath(string $date): Period
{
    return Period::withoutGlobalScope('conference')->where('cycle', 'weekly')->where('starts_on', '<=', $date)->where('ends_on', '>=', $date)->firstOrFail();
}

/** Draft, save and send a week: rows of [giver, receipt, tithe, sabbath school, divine offering]. */
function p11wSend(User $treasurer, Form $form, Period $period, array $rows): Submission
{
    return p11wIn(function () use ($treasurer, $form, $period, $rows) {
        $draft = SubmissionService::draft($treasurer, $form, $period);
        $cash = array_map(fn ($r) => [
            'giver' => $r[0] === null ? ['loose' => true] : ['giver_id' => $r[0]->id], 'receipt_no' => $r[1],
            'fund_tithe' => $r[2], 'fund_sabbath_school' => $r[3], 'fund_divine_offering' => $r[4],
        ], $rows);
        SubmissionService::saveDraft($draft, ['cash_book' => $cash, 'statement' => ['brought_forward' => 0, 'less_payment' => 0]], [], $treasurer);
        $warnings = array_column(array_filter(SubmissionService::preview($draft->refresh())['violations'], fn ($v) => $v['severity'] === 'warning'), 'id');

        return SubmissionService::submit($draft->refresh(), $treasurer, $warnings);
    });
}

test('the weekly report is published by FormSeeder with the owner\'s answers and the fund list expanded (D97, L342.4, L302.5)', function () {
    // D97: no longer a proposal; ProposedFormsSeeder stays for a later one (B22) and publishes nothing.
    expect(Form::withoutGlobalScope('conference')->where('key', 'church_weekly')->exists())->toBeTrue()
        ->and(glob(database_path('forms/proposed/*.json')) ?: [])->toBe([]);
    [, , , $form] = p11wSetup();
    $definition = p11wIn(fn () => $form->currentVersion->definition);
    $sections = collect($definition['sections'])->keyBy('key');
    $cashBook = $sections['cash_book'];
    $keys = array_column($cashBook['columns'], 'key');
    // P49: five church-named columns; P48: no "B No."; P51: no row number on any table.
    expect($keys)->toContain('giver', 'receipt_no', 'receipt_total', 'fund_tithe', 'fund_sabbath_school', 'local_1', 'local_5', 'combined_lcb')
        ->not->toContain('local_6')
        ->and($cashBook['columns_from']['expanded']['combined_local_pct'])->toBe(50)
        ->and($sections->has('head'))->toBeFalse()
        ->and(collect($definition['pages'])->flatMap(fn ($p) => $p['sections'])->all())->not->toContain('head')
        ->and($form->filler)->toBe('treasury')->and($form->requires_sign_off)->toBeTrue();
    foreach (['cash_book', 'cash', 'other_currencies', 'cheques'] as $table) {
        expect($sections[$table]['row_numbers'])->toBeFalse();
    }
    // P58: TOTAL BANKINGS is typed; one check, Trust + Local = TOTAL CASH.
    $bankings = collect($sections['decl_totals']['fields'])->firstWhere('key', 'total_bankings');
    expect($bankings['type'])->toBe('currency')->and($bankings)->not->toHaveKey('calc');
    $checks = collect($definition['checks'])->keyBy('id');
    expect($checks->has('total_bankings'))->toBeFalse()
        ->and($checks['declaration_vs_cash_book']['expr'])->toBe('abs(sum($total_trust, $total_local, 0) - sum(sumcol($cash.amount), 0)) > 0')
        ->and($checks['declaration_vs_cash_book']['severity'])->toBe('warning');
    // Every proposal mark is gone (D97).
    expect(json_encode($definition))->not->toContain('proposal');
    expect(FundExpansion::needed($definition))->toBeTrue();
    // The guard of the proposals' seeder still refuses a live database name.
    config(['database.connections.'.config('database.default').'.database' => 'cuc_v3']);
    expect(fn () => ProposedFormsSeeder::assertScratch())->toThrow(RuntimeException::class);
});

test('a week is sent, waits for its slip, is confirmed and writes its totals with the 50% split (L305, L307)', function () {
    Storage::fake('local');
    [$church, $treasurer, $pastor, $form] = p11wSetup();
    $ruth = p11wGiver($church, $treasurer, 'Achieng Ruth');
    $period = p11wSabbath('2026-11-14');

    $sent = p11wSend($treasurer, $form, $period, [[$ruth, 101, 100000, 3001, 7000], [null, 102, 0, 1000, 2000]]);
    expect($sent->status)->toBe('submitted');
    $row = $sent->answers['cash_book'][0];
    expect($row['giver'])->toBe(['giver_id' => $ruth->id, 'name' => 'Achieng Ruth', 'gender' => 'F']);
    expect($sent->answers['cash_book'][1]['giver'])->toBe(['loose' => true]);

    // A second send is refused (D63).
    $this->postJson("/api/v1/submissions/{$sent->id}/submit", [], p11wH($treasurer))->assertStatus(409)->assertJsonPath('error.code', 'already_sent');

    $show = $this->getJson("/api/v1/submissions/{$sent->id}", p11wH($pastor))->assertOk();
    expect($show->json('submission.sign_off.deposit_slip_missing') ?? $show->json('sign_off.deposit_slip_missing'))->toBeTrue();
    $this->postJson("/api/v1/submissions/{$sent->id}/sign-off", [], p11wH($pastor))
        ->assertStatus(409)->assertJsonPath('error.code', 'deposit_slip_required')->assertJsonPath('error.details.field', 'deposit_slips');

    // The slip after send: a banking date and an amount are required.
    $file = fn () => UploadedFile::fake()->create('slip.pdf', 20, 'application/pdf');
    $this->post("/api/v1/submissions/{$sent->id}/attachments", ['file' => $file(), 'field_key' => 'deposit_slips'], p11wH($treasurer))->assertStatus(422);
    $slip = $this->post("/api/v1/submissions/{$sent->id}/attachments", [
        'file' => $file(), 'field_key' => 'deposit_slips', 'banking_date' => '2026-11-15', 'amount' => '113001.00',
    ], p11wH($treasurer))->assertCreated()->json('attachment');
    expect($slip['banking_date'])->toBe('2026-11-15')->and($slip['amount'])->toBe('113001.0000');
    $this->patchJson("/api/v1/attachments/{$slip['id']}", ['amount' => '113001.5'], p11wH($treasurer))->assertOk()->assertJsonPath('attachment.amount', '113001.5000');

    $this->postJson("/api/v1/submissions/{$sent->id}/sign-off", [], p11wH($pastor))->assertOk();
    $final = $sent->refresh();
    expect($final->finalised_at)->not->toBeNull();
    $this->post("/api/v1/submissions/{$sent->id}/attachments", ['file' => $file(), 'field_key' => 'deposit_slips', 'banking_date' => '2026-11-15', 'amount' => '1'], p11wH($treasurer))
        ->assertStatus(409)->assertJsonPath('error.code', 'finalised');

    $totals = TreasuryWeekTotal::withoutGlobalScope('conference')->where('submission_id', $sent->id)->get()->keyBy(fn ($t) => $t->line.':'.$t->fund_key);
    expect((string) $totals['fund:tithe']->amount)->toBe('100000.0000')
        ->and((string) $totals['fund:tithe']->remitted)->toBe('100000.0000')
        ->and($totals['fund:tithe']->sabbath_on->toDateString())->toBe('2026-11-14')
        ->and($totals['fund:tithe']->is_final)->toBeTrue();
    // Combined group: 4001 + 9000 = 13001; remitted round(13001 * 0.5) = 6501 in UGX's units (L319.4), local the rest.
    expect((string) $totals['group:combined_offering']->amount)->toBe('13001.0000')
        ->and((string) $totals['group:combined_offering']->remitted)->toBe('6501.0000')
        ->and((string) $totals['group:combined_offering']->retained)->toBe('6500.0000');

    $sum = fn (array $selector, string $measure) => TreasuryRollups::sum([$church->id], '2026-11-01', '2026-11-30', $selector, $measure)['value'];
    expect($sum(['fund' => 'tithe'], 'total'))->toBe('100000.0000')
        ->and($sum([], 'total'))->toBe('113001.0000')
        ->and($sum([], 'remitted'))->toBe('106501.0000')
        ->and($sum(['kind' => 'combined'], 'local'))->toBe('6500.0000');

    // The register (#19): one row per giver and one for loose cash, D2 only, audited (L308).
    $november = Period::withoutGlobalScope('conference')->where('cycle', 'monthly')->where('starts_on', '2026-11-01')->firstOrFail();
    $views = AuditLog::withoutGlobalScope('conference')->where('action', 'giving.view')->count();
    $register = $this->getJson("/api/v1/treasury/register?church={$church->id}&period={$november->id}", p11wH($pastor))
        ->assertOk()->assertHeader('Cache-Control', 'no-store, private')->json();
    $rows = $register['document']['tables'][0]['rows'];
    // The paper's columns: No., Member's Name, Age (blank, D93), Sex; its heading as corrected (79).
    expect(array_slice($register['document']['tables'][0]['head'], 0, 4))->toBe(['#', "Member's Name", 'Age', 'Sex'])
        ->and($register['document']['lines'])->toContain('Total Members Involved in Tithes and Offerings: 1');
    expect(array_column($rows, 1))->toBe(['Achieng Ruth', 'Loose cash'])->and($rows[0][2])->toBe('')->and($rows[0][3])->toBe('F')
        ->and($register['meta']['weeks_final'])->toBe(1)->and($register['meta']['givers'])->toBe(1);
    expect(AuditLog::withoutGlobalScope('conference')->where('action', 'giving.view')->count())->toBe($views + 1);
    $this->get("/api/v1/treasury/register.pdf?church={$church->id}&period={$november->id}", p11wH($pastor))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->getJson("/api/v1/treasury/register?church={$church->id}&period={$november->id}", p11wH($this->makeUser('departmental_director')))->assertForbidden();
    // The analysis (#20): no names, by month. October has tithe 50,000 and camp meeting 2,000;
    // November camp meeting is 0, so its variance is blank, never -100.00 (corrections 81, 82).
    $october = p11wIn(function () use ($sent) {
        $copy = $sent->replicate(['alive_key', 'subject_key', 'reference_no']);
        $copy->period_id = p11wSabbath('2026-10-31')->id;
        $copy->save();

        return $copy;
    });
    foreach (['tithe' => 50000, 'camp_meeting_offering' => 2000] as $fund => $amount) {
        p11wIn(fn () => TreasuryWeekTotal::query()->create([
            'church_id' => $church->id, 'district_id' => $church->district_id, 'submission_id' => $october->id, 'revision_version' => 1,
            'sabbath_on' => '2026-10-31', 'line' => 'fund', 'fund_key' => $fund, 'kind' => 'trust', 'amount' => $amount, 'remitted' => $amount,
            'retained' => 0, 'currency_code' => 'UGX', 'is_final' => true,
        ]));
    }
    $analysis = $this->getJson("/api/v1/treasury/analysis?district={$church->district_id}&year=2026", p11wH($this->makeUser('executive_treasurer')))->assertOk()->json();
    $block = collect($analysis['document']['tables'])->firstWhere('caption', 'Weekly Church');
    $lines = collect($block['rows'])->keyBy(0);
    expect($block['rows'][0][0])->toBe('Tithe')->and($block['rows'][0][11])->toBe('100,000.00')->and(json_encode($analysis))->not->toContain('Achieng');
    expect($lines['Tithe Variance'][11])->toBe('100.00')->and($lines['Tithe Variance'][10])->toBe('')
        ->and($lines['Camp Meeting Offering'][11])->toBe('0.00')->and($lines['Camp Meeting Offering Variance'][11])->toBe('')
        ->and(json_encode($block['rows']))->not->toContain('-100.00')->not->toContain('%');

    // Not final again after a return clears the confirmation.
    p11wIn(fn () => SignOffService::clear($final, 'returned'));
    expect(TreasuryWeekTotal::withoutGlobalScope('conference')->where('submission_id', $sent->id)->where('is_final', true)->count())->toBe(0);
});

test('the Executive Treasurer records the Official Use receipt; others cannot (L305.4, B2)', function () {
    Storage::fake('local');
    [$church, $treasurer, , $form] = p11wSetup('Receipt Church');
    $sent = p11wSend($treasurer, $form, p11wSabbath('2026-11-14'), [[null, 1, 5000, 0, 0]]);
    $et = $this->makeUser('executive_treasurer');
    $president = $this->makeUser('president');
    $body = ['received_by' => 'Office cashier', 'date' => '2026-11-15', 'receipt_no' => 'R-0042'];
    $this->putJson("/api/v1/submissions/{$sent->id}/conference-receipt", $body, p11wH($president))->assertForbidden();
    $this->putJson("/api/v1/submissions/{$sent->id}/conference-receipt", $body, p11wH($et))
        ->assertOk()->assertJsonPath('sign_off.conference_receipt.receipt_no', 'R-0042')->assertJsonPath('sign_off.conference_receipt.recorded_by.id', $et->id);
    expect($sent->refresh()->status)->toBe('submitted');
    $this->deleteJson("/api/v1/submissions/{$sent->id}/conference-receipt", [], p11wH($et))->assertOk()->assertJsonPath('sign_off.conference_receipt', null);
    expect(AuditLog::withoutGlobalScope('conference')->whereIn('action', ['treasury.receipt.record', 'treasury.receipt.clear'])->count())->toBe(2);

    // B5: the whole report is landscape; the declaration alone is portrait, from the same model.
    $this->get("/api/v1/submissions/{$sent->id}/pdf", p11wH($et))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $declaration = $this->get("/api/v1/submissions/{$sent->id}/pdf?part=declaration", p11wH($et))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($declaration->headers->get('Content-Disposition'))->toContain('-declaration.pdf');
    $this->get("/api/v1/submissions/{$sent->id}/pdf?part=other", p11wH($et))->assertStatus(422);
});

test('the weekly report prints as its two papers, in their own words (P47, P53, P54, P57, P59, P60)', function () {
    [$church, $treasurer, , $form] = p11wSetup('Paper Church');
    $ruth = p11wGiver($church, $treasurer, 'Achieng Ruth');
    $sent = p11wSend($treasurer, $form, p11wSabbath('2026-11-14'), [[$ruth, 7, 5000, 0, 0]]);
    $et = $this->makeUser('executive_treasurer');
    // Through the route, so the viewer's rights (D2) decide the giving sections as in the app.
    $paper = $this->getJson("/api/v1/submissions/{$sent->id}/paper", p11wH($et))->assertOk()->json('paper');

    // The cash book's title and header; the declaration on its own page under the letterhead.
    expect($paper['title'])->toBe("Church Treasurer's Cash Book")
        ->and(array_column($paper['title_block'], 'label'))->toBe(['SDA Church', 'Date']);
    $blocks = $paper['blocks'];
    $at = collect($blocks)->search(fn ($b) => ! empty($b['letterhead']));
    expect($at)->toBeInt()->and($blocks[$at]['title'])->toBe('LOCAL CHURCH TREASURY CASH DECLARATION FORM')
        ->and($blocks[$at]['page_title'])->toBeTrue()->and($blocks[$at - 1]['kind'])->toBe('page_break')
        ->and(collect($blocks)->filter(fn ($b) => ! empty($b['letterhead']))->count())->toBe(1);

    // The paper's columns and total rows: Name and Gender M/F apart; TOTAL CASH, TOTAL CHEQUES/EFT/MOMO.
    // D97 (L342.4): no row number in any print.
    $tables = collect($blocks)->where('kind', 'table')->keyBy('section');
    // D105: the conference's funds do not fit one table: the cash book prints in its two parts.
    $parts = collect($blocks)->where('kind', 'table')->where('section', 'cash_book')->values();
    $heads = $parts->map(fn ($t) => array_column($t['header_rows'][0], 'text'))->all();
    expect($parts)->toHaveCount(2)
        ->and(array_slice($heads[0], 0, 5))->toBe(['Name', 'Gender M/F', 'Receipt Number', 'Receipt Total', 'Tithe'])
        ->and(array_slice($heads[1], 0, 3))->toBe(['Name', 'Gender M/F', 'Receipt Number'])
        ->and($heads[1][count($heads[1]) - 1])->toBe('Combined Offering (LCB) 50%');
    foreach ($parts as $part) {
        expect(array_slice(array_column($part['rows'][0]['cells'], 'text'), 0, 3))->toBe(['Achieng Ruth', 'F', '7'])
            ->and($part['totals']['cells'][0])->toMatchArray(['text' => 'TOTAL', 'colspan' => 3])
            ->and(count($part['totals']['cells']) + 2)->toBe(count($part['columns']));
    }
    $total = fn (string $section) => $tables[$section]['totals']['cells'][0];
    expect($total('cash'))->toMatchArray(['text' => 'TOTAL CASH', 'colspan' => 2])
        ->and($total('cheques'))->toMatchArray(['text' => 'TOTAL CHEQUES/EFT/MOMO', 'colspan' => 2]);
    expect(array_column($tables['cash']['header_rows'][0], 'text'))->toBe(['DENOMINATION (UGX)', 'QTY', 'AMOUNT']);
    $remitted = array_column(array_column($tables['remitted']['rows'], 'cells'), 0);
    expect(array_column($remitted, 'text'))->toContain('Combined Offerings - 50%', 'Total Remitted');

    // Only the treasurer and the pastor sign; Note 2 in its own place, Note 1 not printed.
    $json = json_encode($paper);
    expect($json)->not->toContain('District Treasurer')->not->toContain('Conference Auditor')->not->toContain('STEWARDSHIP')
        ->not->toContain('FIRST ELDER')->not->toContain('STAMPED');
    expect(end($blocks))->toMatchArray(['kind' => 'note', 'text' => 'The pastor confirms after the deposit slip is attached.']);

    // B5: the declaration alone carries its own title and header lines, not the cash book's.
    $declaration = (new ReflectionMethod(ExportController::class, 'declarationOnly'))->invoke(null, $paper);
    expect($declaration['title'])->toBe('LOCAL CHURCH TREASURY CASH DECLARATION FORM')->and($declaration['title_block'])->toBe([])
        ->and($declaration['page']['orientation'])->toBe('portrait')
        ->and(collect($declaration['blocks'])->contains(fn ($b) => ! empty($b['letterhead'])))->toBeFalse()
        ->and(collect($declaration['blocks'])->where('kind', 'table')->pluck('section')->all())->not->toContain('cash_book');
    $lines = collect($declaration['blocks'])->where('kind', 'lines')->first();
    expect(json_encode($lines))->toContain('DATE')->toContain('CHURCH')->toContain('Paper Church')->toContain('Receipt No. From');
});

test('an amount far outside the church\'s usual range is a server warning at the dry run (L306)', function () {
    [$church, $treasurer, , $form] = p11wSetup('Range Church');
    $earlier = p11wSend($treasurer, $form, p11wSabbath('2026-10-31'), [[null, 1, 100000, 0, 0]]);
    // Six earlier final weeks of tithe around 100,000, the Sabbaths before 31 October.
    foreach ([95000, 100000, 102000, 98000, 101000, 99000] as $i => $amount) {
        $sabbath = CarbonImmutable::parse('2026-10-24')->subWeeks($i)->toDateString();
        // One report per week (a week's totals are one row per fund of one report).
        $week = p11wIn(function () use ($earlier, $sabbath) {
            $copy = $earlier->replicate(['alive_key', 'subject_key', 'reference_no']);
            $copy->period_id = p11wSabbath($sabbath)->id;
            $copy->save();

            return $copy;
        });
        p11wIn(fn () => TreasuryWeekTotal::query()->create([
            'church_id' => $church->id, 'district_id' => $church->district_id,
            'submission_id' => $week->id, 'revision_version' => 1, 'sabbath_on' => $sabbath,
            'line' => 'fund', 'fund_key' => 'tithe', 'kind' => 'trust', 'amount' => $amount, 'remitted' => $amount, 'retained' => 0,
            'currency_code' => 'UGX', 'is_final' => true,
        ]));
    }
    $violations = p11wIn(function () use ($treasurer, $form) {
        $draft = SubmissionService::draft($treasurer, $form, p11wSabbath('2026-11-14'));
        SubmissionService::saveDraft($draft, ['cash_book' => [['giver' => ['loose' => true], 'receipt_no' => 1, 'fund_tithe' => 5000000]]], [], $treasurer);

        return SubmissionService::preview($draft->refresh())['violations'];
    });
    $range = collect($violations)->firstWhere('id', 'usual_range.tithe');
    expect($range)->not->toBeNull()->and($range['severity'])->toBe('warning')->and($range['server'])->toBeTrue()
        ->and($range['meta']['median'])->toBe('99500.0000')->and($range['meta']['weeks'])->toBe(6);
});

test('a live church\'s rollup figure is the sum of its final weeks (L307.4)', function () {
    [$church, $treasurer, , $form] = p11wSetup('Rollup Church');
    $week = p11wSend($treasurer, $form, p11wSabbath('2026-11-07'), [[null, 1, 10, 0, 0]]);
    $quarter = Period::withoutGlobalScope('conference')->where('cycle', 'quarterly')->where('year', 2026)->where('number', 4)->firstOrFail();
    expect(RollupFill::range($quarter, 'month_2', (int) $church->conference_id))->toBe(['2026-11-01', '2026-11-30'])
        ->and(RollupFill::sabbaths('2026-11-01', '2026-11-30'))->toBe(4);
    p11wIn(fn () => TreasuryWeekTotal::query()->create([
        'church_id' => $church->id, 'district_id' => $church->district_id, 'submission_id' => $week->id,
        'revision_version' => 1, 'sabbath_on' => '2026-11-07', 'line' => 'fund', 'fund_key' => 'tithe', 'kind' => 'trust',
        'amount' => '1250.1250', 'remitted' => '1250.1250', 'retained' => 0, 'currency_code' => 'UGX', 'is_final' => true,
    ]));
    $definition = ['sections' => [['key' => 'tithe', 'layout' => 'church_table', 'columns' => [
        ['key' => 'm2_received', 'type' => 'currency', 'rollup' => ['fund' => 'tithe', 'measure' => 'total', 'part' => 'month_2']],
    ]]]];
    $submission = new Submission(['conference_id' => $church->conference_id, 'district_id' => $church->district_id]);
    $submission->setRelation('period', $quarter);
    $answers = ['tithe' => ['c1' => ['_church_id' => $church->id, 'm2_received' => 9]]];
    // Not live: typed as before.
    [$same, $meta] = p11wIn(fn () => RollupFill::apply($submission, $definition, $answers));
    expect($same)->toBe($answers)->and($meta)->toBe([]);
    $church->forceFill(['treasury_live_from' => '2026-10-01'])->save();
    [$filled, $meta] = p11wIn(fn () => RollupFill::apply($submission, $definition, $answers));
    expect($filled['tithe']['c1']['m2_received'])->toBe(1250.125)
        ->and($meta['tithe.c1.m2_received'])->toMatchArray(['value' => '1250.1250', 'weeks_final' => 1, 'weeks_expected' => 4, 'locked' => true]);
});

test('an auditor\'s accepted finding is an audit adjustment; an audited period refuses edits (L310.4, L310.5)', function () {
    Storage::fake('local');
    [$church, $treasurer, $pastor, $form] = p11wSetup('Finding Church');
    $et = $this->makeUser('executive_treasurer');
    $auditor = $this->makeUser(Access::CHURCH_AUDITOR);
    $this->postJson('/api/v1/auditor-assignments', ['user_id' => $auditor->id, 'church_id' => $church->id, 'starts_on' => '2026-10-01'], p11wH($et))->assertCreated();
    $sent = p11wSend($treasurer, $form, p11wSabbath('2026-10-31'), [[null, 1, 5000, 0, 0]]);

    $finding = $this->postJson("/api/v1/submissions/{$sent->id}/findings", [
        'note' => 'Tithe counted twice', 'correction' => ['path' => 'cash_book.0.fund_tithe', 'value' => 2500],
    ], p11wH($auditor))->assertCreated()->json('finding');
    expect($finding['status'])->toBe('open')->and($finding['correction']['old'])->toEqual(5000);
    $this->postJson("/api/v1/findings/{$finding['id']}/confirm", [], p11wH($pastor))->assertStatus(409)->assertJsonPath('error.code', 'finding_not_answered');
    $this->postJson("/api/v1/findings/{$finding['id']}/answer", ['response' => 'accept', 'note' => 'Agreed'], p11wH($treasurer))
        ->assertOk()->assertJsonPath('finding.status', 'accepted');
    $this->postJson("/api/v1/findings/{$finding['id']}/answer", ['response' => 'accept', 'note' => 'Again'], p11wH($treasurer))
        ->assertStatus(409)->assertJsonPath('error.code', 'finding_answered');
    $closed = $this->postJson("/api/v1/findings/{$finding['id']}/confirm", [], p11wH($pastor))->assertOk()->json('finding');
    expect($closed['status'])->toBe('closed')->and($closed['outcome'])->toBe('applied')->and($closed['answer']['response'])->toBe('accept');
    $sent->refresh();
    expect($sent->answers['cash_book'][0]['fund_tithe'])->toEqual(2500)->and($sent->status)->toBe('submitted')->and($sent->edit_count)->toBe(1);
    expect(SubmissionRevision::withoutGlobalScope('conference')->where('submission_id', $sent->id)->where('action', 'audit_adjustment')->exists())->toBeTrue();

    // L315.4: an auditor marks a complete period, so October's week is confirmed first.
    $this->post("/api/v1/submissions/{$sent->id}/attachments", [
        'file' => UploadedFile::fake()->create('slip.pdf', 20, 'application/pdf'), 'field_key' => 'deposit_slips', 'banking_date' => '2026-11-02', 'amount' => '2500',
    ], p11wH($treasurer))->assertCreated();
    $this->postJson("/api/v1/submissions/{$sent->id}/sign-off", [], p11wH($pastor))->assertOk();
    $sent->refresh();

    // October is audited: edits answer 409 period_audited.
    $october = Period::withoutGlobalScope('conference')->where('cycle', 'monthly')->where('starts_on', '2026-10-01')->firstOrFail();
    $this->postJson('/api/v1/audit/periods', ['church_id' => $church->id, 'period_id' => $october->id], p11wH($auditor))->assertCreated();
    $this->postJson('/api/v1/audit/periods', ['church_id' => $church->id, 'period_id' => $october->id], p11wH($auditor))->assertStatus(409)->assertJsonPath('error.code', 'period_audited');
    $this->postJson("/api/v1/submissions/{$sent->id}/edits", ['answers' => $sent->answers, 'changed_paths' => ['cash_book.0.receipt_no'], 'base_version' => $sent->answers_version], p11wH($treasurer))
        ->assertStatus(409)->assertJsonPath('error.code', 'period_audited');
    $show = $this->getJson("/api/v1/submissions/{$sent->id}", p11wH($auditor))->assertOk()->json();
    expect(data_get($show, 'sign_off.audited.by') ?? data_get($show, 'submission.sign_off.audited.by'))->toBe($auditor->name);
});

test('the workspace lists the weeks and their exceptions; the auditor sees a visit list (L309, L310.6)', function () {
    [$church, $treasurer, , $form] = p11wSetup('Workspace Church');
    $sent = p11wSend($treasurer, $form, p11wSabbath('2026-10-31'), [[null, 1, 7000, 0, 0]]);
    $et = $this->makeUser('executive_treasurer');
    $director = $this->makeUser('departmental_director');
    $weekly = $this->getJson("/api/v1/treasury/weekly?church={$church->id}&from=2026-10-01&to=2026-11-30", p11wH($et))->assertOk()->json('data');
    expect($weekly)->toHaveCount(1)->and($weekly[0]['status'])->toBe('sent')->and($weekly[0]['sabbath'])->toBe('2026-10-31')
        ->and($weekly[0]['deposit_slip_missing'])->toBeTrue()->and($weekly[0]['submission_id'])->toBe($sent->id);
    $types = array_column($this->getJson("/api/v1/treasury/exceptions?church={$church->id}&from=2026-10-01&to=2026-11-30", p11wH($et))->assertOk()->json('data'), 'type');
    expect($types)->toContain('slip_missing', 'late_banking');
    $this->getJson('/api/v1/treasury/weekly', p11wH($director))->assertForbidden();
    $this->getJson('/api/v1/treasury/exceptions?type=nonsense', p11wH($et))->assertStatus(422);

    $auditor = $this->makeUser(Access::CHURCH_AUDITOR);
    $this->postJson('/api/v1/auditor-assignments', ['user_id' => $auditor->id, 'church_id' => $church->id, 'starts_on' => '2026-10-01'], p11wH($et))->assertCreated();
    $visits = $this->getJson('/api/v1/audit/churches', p11wH($auditor))->assertOk()->json('data');
    expect($visits[0]['church']['id'])->toBe($church->id)->and($visits[0]['open_exceptions'])->toBeGreaterThanOrEqual(2);
    $this->getJson("/api/v1/audit/churches/{$church->id}/weekly", p11wH($auditor))->assertOk()->assertJsonPath('meta.total', 1);
    $other = p11wIn(fn () => Church::query()->create(['district_id' => $church->district_id, 'name' => 'Not Assigned', 'type' => 'organised']));
    $this->getJson("/api/v1/audit/churches/{$other->id}/weekly", p11wH($auditor))->assertForbidden();
});
