<?php

use App\Forms\DefinitionValidator;
use App\Models\AppNotification;
use App\Models\AuditedPeriod;
use App\Models\AuditLog;
use App\Models\Church;
use App\Models\Conference;
use App\Models\District;
use App\Models\Form;
use App\Models\Giver;
use App\Models\Period;
use App\Models\Posting;
use App\Models\Setting;
use App\Models\Submission;
use App\Models\TreasuryWeekTotal;
use App\Models\User;
use App\Models\Zone;
use App\Notifications\SystemAlertNotification;
use App\Services\Accounts\PrivilegedAccounts;
use App\Services\AuditLogger;
use App\Services\Auth\SecondStep;
use App\Services\PermissionHolders;
use App\Services\SubmissionService;
use App\Services\System\Maintenance;
use App\Services\Treasury\Retention;
use App\Services\Treasury\RollupFill;
use App\Services\Treasury\TreasuryDocument;
use App\Services\Treasury\TreasuryRollups;
use App\Support\Access;
use App\Support\CurrentConference;
use App\Support\Settings\Registry;
use App\Support\Settings\Settings;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

require_once __DIR__.'/Phase10Helpers.php';

/*
 * The final finish (D97 to D103, L341, L342): the weekly report published with the owner's answers,
 * the Executive Treasurer's approval of the "Audited" mark, the register's totals, one Hope Channel
 * fund, the offering figure, retention that keeps everything, and system owners reading reports.
 */

function ffnH(User $user): array
{
    Auth::forgetGuards();
    Settings::instance()->forget();

    return test()->tokenHeaders($user);
}

function ffnIn(callable $fn): mixed
{
    return app(CurrentConference::class)->within(test()->cuc()->id, $fn);
}

/** A church in Makerere with its treasurer (posted to it alone), the district pastor and the weekly report. */
function ffnSetup(string $name): array
{
    $district = test()->district('Makerere');
    $church = ffnIn(fn () => Church::query()->create(['district_id' => $district->id, 'name' => $name, 'type' => 'organised']));
    $treasurer = test()->makeUser(Access::CHURCH_TREASURER);
    ffnPost($treasurer, $church);
    $pastor = test()->makeUser('district_pastor', $district);
    // D97: published by FormSeeder with the other forms; no proposal seeder is run.
    $form = ffnIn(fn () => Form::query()->where('key', 'church_weekly')->firstOrFail());

    return [$church, $treasurer, $pastor, $form];
}

function ffnPost(User $treasurer, Church $church): void
{
    ffnIn(fn () => Posting::query()->create([
        'user_id' => $treasurer->id, 'post_type' => Posting::TYPE_CHURCH, 'position' => Posting::CHURCH_TREASURER,
        'district_id' => $church->district_id, 'church_id' => $church->id, 'status' => 'active', 'starts_on' => now()->subDay()->toDateString(),
    ]));
}

function ffnSabbath(string $date): Period
{
    return Period::withoutGlobalScope('conference')->where('cycle', 'weekly')->where('starts_on', '<=', $date)->where('ends_on', '>=', $date)->firstOrFail();
}

function ffnMonth(string $start): Period
{
    return Period::withoutGlobalScope('conference')->where('cycle', 'monthly')->where('starts_on', $start)->firstOrFail();
}

function ffnGiver(Church $church, User $treasurer, string $name, string $gender = 'F'): Giver
{
    return ffnIn(fn () => Giver::query()->create([
        'conference_id' => $church->conference_id, 'church_id' => $church->id, 'name' => $name, 'name_normalised' => Giver::normalise($name),
        'gender' => $gender, 'notice_version' => 1, 'informed_at' => now(), 'added_by' => $treasurer->id,
    ]));
}

/** Draft, save and send one Sabbath with these cash-book rows (warnings acknowledged); $churchId for a treasurer of several. */
function ffnSend(User $treasurer, Form $form, string $sabbath, array $cashBook, ?int $churchId = null): Submission
{
    return ffnIn(function () use ($treasurer, $form, $sabbath, $cashBook, $churchId) {
        $draft = SubmissionService::draft($treasurer, $form, ffnSabbath($sabbath), $churchId);
        SubmissionService::saveDraft($draft, ['cash_book' => $cashBook, 'statement' => ['brought_forward' => 0, 'less_payment' => 0]], [], $treasurer);
        $warnings = array_column(array_filter(SubmissionService::preview($draft->refresh())['violations'], fn ($v) => $v['severity'] === 'warning'), 'id');

        return SubmissionService::submit($draft->refresh(), $treasurer, $warnings);
    });
}

/** The slip, then the pastor's confirmation: the week is final. */
function ffnFinal(Submission $week, User $treasurer, User $pastor, string $bankedOn): void
{
    test()->post("/api/v1/submissions/{$week->id}/attachments", [
        'file' => UploadedFile::fake()->create('slip.pdf', 20, 'application/pdf'), 'field_key' => 'deposit_slips', 'banking_date' => $bankedOn, 'amount' => '1000',
    ], ffnH($treasurer))->assertCreated();
    test()->postJson("/api/v1/submissions/{$week->id}/sign-off", [], ffnH($pastor))->assertOk();
}

/** A system owner as production makes one: no conference, its role on team 0, the second step set up. */
function ffnOwner(): User
{
    $owner = User::factory()->create(['conference_id' => null]);
    $registrar = app(PermissionRegistrar::class);
    $registrar->setPermissionsTeamId(0);
    $owner->assignRole(Access::SYSTEM_OWNER);
    $registrar->setPermissionsTeamId(null);
    test()->enrolSecondStep($owner);

    return $owner->fresh();
}

/** One final week-total line of a sent week, written as the sign-off writes it (amounts as decimal strings). */
function ffnWeekLine(Submission $week, string $sabbath, string $line, string $fund, string $kind, string $amount, string $remitted): void
{
    ffnIn(fn () => TreasuryWeekTotal::query()->create([
        'church_id' => $week->church_id, 'district_id' => $week->district_id, 'submission_id' => $week->id, 'revision_version' => 1,
        'sabbath_on' => $sabbath, 'line' => $line, 'fund_key' => $fund, 'kind' => $kind, 'amount' => $amount, 'remitted' => $remitted,
        'retained' => (string) BigDecimal::of($amount)->minus($remitted)->toScale(4), 'currency_code' => 'UGX', 'is_final' => true,
    ]));
}

// ---------------------------------------------------------------- 1. the weekly report (D97, L342.4)

test('the weekly report takes the treasurer\'s one church without choosing and its header from the subject; the declaration checks Trust and Local against the notes and coins only (D97, L342.4)', function () {
    [$church, $treasurer, , $form] = ffnSetup('Header Church');
    $period = ffnSabbath('2026-11-07');
    $id = $this->postJson("/api/v1/forms/church_weekly/periods/{$period->id}/draft", [], ffnH($treasurer))->assertOk()->json('submission.id');
    $draft = ffnIn(fn () => Submission::query()->findOrFail($id));
    expect($draft->church_id)->toBe($church->id);
    $auto = $this->getJson("/api/v1/submissions/{$id}", ffnH($treasurer))->assertOk()->json('submission.auto_values');
    expect($auto['decl_head.decl_church'])->toBe('Header Church')->and($auto['decl_head.decl_district'])->toBe('Makerere')
        ->and((string) $auto['decl_head.decl_date'])->not->toBe('');

    // A treasurer of two churches chooses one.
    $both = $this->makeUser(Access::CHURCH_TREASURER);
    ffnPost($both, $church);
    $second = ffnIn(fn () => Church::query()->create(['district_id' => $church->district_id, 'name' => 'Second Church', 'type' => 'organised']));
    ffnPost($both, $second);
    $this->postJson("/api/v1/forms/church_weekly/periods/{$period->id}/draft", [], ffnH($both))->assertStatus(422)->assertJsonPath('error.code', 'church_required');
    $this->postJson("/api/v1/forms/church_weekly/periods/{$period->id}/draft", ['church_id' => $second->id], ffnH($both))->assertOk()
        ->assertJsonPath('submission.church_id', $second->id);

    // Tithe 100,000 and a combined group of 10,000 (5,000 remitted): Trust 105,000 and Local 5,000.
    $answers = [
        'cash_book' => [['giver' => ['loose' => true], 'receipt_no' => 1, 'fund_tithe' => 100000, 'fund_sabbath_school' => 3000, 'fund_divine_offering' => 7000]],
        'statement' => ['brought_forward' => 0, 'less_payment' => 0],
        // Foreign money and the bank's figure are not the notes and coins.
        'other_currencies' => [['currency' => 'USD', 'denomination' => '100', 'qty' => 1, 'amount' => 100, 'amount_ugx' => 370000]],
        'decl_totals' => ['total_bankings' => 90000],
    ];
    $save = function (array $answers) use ($draft, $treasurer) {
        return ffnIn(function () use ($draft, $answers, $treasurer) {
            SubmissionService::saveDraft($draft->refresh(), $answers, [], $treasurer);

            return [$draft->refresh(), collect(SubmissionService::preview($draft)['violations'])];
        });
    };
    [$saved, $violations] = $save($answers + ['cash' => []]);
    expect($saved->answers['decl_totals']['total_trust'] + $saved->answers['decl_totals']['total_local'])->toEqual(110000)
        ->and($saved->answers['decl_totals']['total_bankings'])->toEqual(90000);
    $mismatch = $violations->firstWhere('id', 'declaration_vs_cash_book');
    expect($mismatch['severity'])->toBe('warning')
        ->and($violations->pluck('id')->all())->not->toContain('total_bankings');

    // 2 x 50,000 and 1 x 10,000 in notes: the TOTAL CASH matches Trust + Local, whatever was banked.
    $cash = [];
    foreach ($saved->answers['cash'] as $k => $row) {
        if (is_int($k) && is_array($row)) {
            $row['qty'] = match ((int) $row['denomination']) {
                50000 => 2, 10000 => 1, default => null,
            };
            $cash[] = $row;
        }
    }
    [$matched, $violations] = $save(['cash' => $cash] + $answers);
    expect($violations->pluck('id')->all())->not->toContain('declaration_vs_cash_book')->not->toContain('total_bankings')
        ->and($matched->answers['decl_totals']['total_bankings'])->toEqual(90000);

    // No row number in any print (L342.4).
    $paper = $this->getJson("/api/v1/submissions/{$draft->id}/paper", ffnH($treasurer))->assertOk()->json('paper');
    foreach (collect($paper['blocks'])->where('kind', 'table') as $table) {
        expect(array_column($table['columns'], 'key'))->not->toContain('_no', "{$table['section']} prints a row number");
    }
});

// ---------------------------------------------------------------- 2. the approval of the "Audited" mark (D97 P53, L342.1)

test('an auditor\'s mark locks the period and waits for the Executive Treasurer, who approves it or returns it with a reason (D97 P53, L342.1)', function () {
    Storage::fake('local');
    [$church, $treasurer, $pastor, $form] = ffnSetup('Approval Church');
    $et = $this->makeUser('executive_treasurer');
    $auditor = $this->makeUser(Access::CHURCH_AUDITOR);
    $this->postJson('/api/v1/auditor-assignments', ['user_id' => $auditor->id, 'church_id' => $church->id, 'starts_on' => '2026-10-01'], ffnH($et))->assertCreated();
    $week = ffnSend($treasurer, $form, '2026-10-31', [['giver' => ['loose' => true], 'receipt_no' => 1, 'fund_tithe' => 5000]]);
    ffnFinal($week, $treasurer, $pastor, '2026-11-02');
    $draft = ffnIn(fn () => SubmissionService::draft($treasurer, $form, ffnSabbath('2026-10-24')));
    $october = ffnMonth('2026-10-01');
    $markIt = fn () => $this->postJson('/api/v1/audit/periods', ['church_id' => $church->id, 'period_id' => $october->id, 'note' => 'Books seen'], ffnH($auditor));
    $save = fn () => $this->putJson("/api/v1/submissions/{$draft->id}", ['answers' => [
        'cash_book' => [['giver' => ['loose' => true], 'receipt_no' => 2, 'fund_tithe' => 10]], 'statement' => ['brought_forward' => 0, 'less_payment' => 0],
    ]], ffnH($treasurer));
    $shown = fn () => $this->getJson("/api/v1/submissions/{$week->id}", ffnH($et))->assertOk()->json('submission');
    $told = fn (User $user, string $type) => AppNotification::withoutGlobalScope('conference')->where('user_id', $user->id)->where('type', $type)->count();
    $list = fn (User $user, string $query = '') => $this->getJson('/api/v1/audit/periods'.$query, ffnH($user));

    // The mark: awaiting, the period locked from it, the Executive Treasurer told.
    $mark = $markIt()->assertCreated()->json('audited_period');
    expect($mark)->toMatchArray(['status' => 'awaiting', 'approved' => null, 'returned' => null, 'can' => ['approve' => false, 'return' => false]])
        ->and($mark['church'])->toBe(['id' => $church->id, 'name' => 'Approval Church']);
    expect($told($et, 'period_audit_awaiting'))->toBe(1)->and($told($treasurer, 'period_audited'))->toBe(1);
    // L347 F4: told to the conference's holders of `audit.periods.approve`, by the permission.
    $awaitingTo = AppNotification::withoutGlobalScope('conference')->where('type', 'period_audit_awaiting')
        ->where('data->audited_period_id', $mark['id'])->pluck('user_id')->map(fn ($id) => (int) $id)->sort()->values()->all();
    expect($awaitingTo)->toBe(collect(PermissionHolders::ids($this->cuc()->id, 'audit.periods.approve'))->sort()->values()->all())
        ->and($awaitingTo)->toContain($et->id)->not->toContain($pastor->id)->not->toContain($treasurer->id);
    $save()->assertStatus(409)->assertJsonPath('error.code', 'period_audited');
    expect($shown()['closed'])->toBe('period_audited')
        ->and($shown()['sign_off']['audited'])->toMatchArray(['by' => $auditor->name, 'status' => 'awaiting', 'approved' => null]);
    $visit = collect($this->getJson('/api/v1/audit/churches', ffnH($auditor))->assertOk()->json('data'))->firstWhere('church.id', $church->id);
    expect($visit['last_audited']['status'])->toBe('awaiting');

    // The Executive Treasurer's list, oldest awaiting first, with what she may do.
    $awaiting = $list($et, '?status=awaiting')->assertOk()->json();
    expect($awaiting['meta'])->toMatchArray(['page' => 1, 'total' => 1])
        ->and($awaiting['data'][0])->toMatchArray(['id' => $mark['id'], 'status' => 'awaiting', 'can' => ['approve' => true, 'return' => true]])
        ->and($awaiting['data'][0]['district']['id'])->toBe($church->district_id);
    $list($pastor)->assertStatus(422)->assertJsonPath('error.details.field', 'church');
    $list($pastor, "?church={$church->id}")->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.can.approve', false);
    $list($et, '?status=late')->assertStatus(422);

    // Only she decides; a return needs a reason.
    $this->postJson("/api/v1/audit/periods/{$mark['id']}/approve", [], ffnH($auditor))->assertForbidden();
    $this->postJson("/api/v1/audit/periods/{$mark['id']}/return", ['reason' => 'No'], ffnH($pastor))->assertForbidden();
    $this->postJson("/api/v1/audit/periods/{$mark['id']}/return", [], ffnH($et))->assertStatus(422);
    $this->postJson('/api/v1/audit/periods/999999/approve', [], ffnH($et))->assertNotFound();

    // Returned: the mark and its lock are lifted; the final week stays final.
    $reason = 'The October slips do not match the bank';
    $returned = $this->postJson("/api/v1/audit/periods/{$mark['id']}/return", ['reason' => $reason], ffnH($et))->assertOk()->json('audited_period');
    expect($returned)->toMatchArray(['status' => 'returned', 'can' => ['approve' => false, 'return' => false]])
        ->and($returned['returned'])->toMatchArray(['by' => ['id' => $et->id, 'name' => $et->name], 'reason' => $reason]);
    $save()->assertOk();
    expect($shown()['closed'])->toBeNull()->and($shown()['sign_off']['audited'])->toBeNull()
        ->and($week->refresh()->finalised_at)->not->toBeNull();
    $this->postJson("/api/v1/audit/periods/{$mark['id']}/return", ['reason' => 'Again'], ffnH($et))
        ->assertStatus(409)->assertJsonPath('error.code', 'not_pending')->assertJsonPath('error.details.status', 'returned');
    expect(collect($list($et)->json('data'))->pluck('id')->all())->not->toContain($mark['id']);
    $back = $list($et, '?status=returned')->assertOk()->json('data');
    expect($back[0])->toMatchArray(['id' => $mark['id'], 'status' => 'returned'])->and($back[0]['returned']['reason'])->toBe($reason);
    // L347 F5: the district's pastors, told at the mark, are told their lock lifted too.
    expect($told($auditor, 'period_audit_returned'))->toBe(1)->and($told($treasurer, 'period_audit_returned'))->toBe(1)
        ->and($told($pastor, 'period_audited'))->toBe(1)->and($told($pastor, 'period_audit_returned'))->toBe(1);

    // Marked again, then approved: final, and nothing moves.
    $again = $markIt()->assertCreated()->json('audited_period');
    expect($again['id'])->not->toBe($mark['id'])->and($again['status'])->toBe('awaiting');
    $approved = $this->postJson("/api/v1/audit/periods/{$again['id']}/approve", ['note' => 'Seen and agreed'], ffnH($et))->assertOk()->json('audited_period');
    expect($approved['status'])->toBe('approved')->and($approved['approved'])->toMatchArray(['by' => ['id' => $et->id, 'name' => $et->name], 'note' => 'Seen and agreed']);
    $this->postJson("/api/v1/audit/periods/{$again['id']}/approve", [], ffnH($et))->assertStatus(409)->assertJsonPath('error.details.status', 'approved');
    $this->postJson("/api/v1/audit/periods/{$again['id']}/return", ['reason' => 'Too late'], ffnH($et))->assertStatus(409)->assertJsonPath('error.code', 'not_pending');
    $save()->assertStatus(409)->assertJsonPath('error.code', 'period_audited');
    expect($shown()['sign_off']['audited'])->toMatchArray(['status' => 'approved'])->and($shown()['sign_off']['audited']['approved']['by'])->toBe($et->name);
    expect($told($auditor, 'period_audit_approved'))->toBe(1)->and($told($treasurer, 'period_audit_approved'))->toBe(1)
        ->and($told($pastor, 'period_audit_approved'))->toBe(0)->and($told($et, 'period_audit_awaiting'))->toBe(2);
    expect(ffnIn(fn () => AuditedPeriod::query()->withTrashed()->where('church_id', $church->id)->orderBy('id')->get()->map(fn ($m) => [$m->status, $m->trashed()])->all()))
        ->toBe([['returned', true], ['approved', false]]);

    $audits = AuditLog::withoutGlobalScope('conference')->whereIn('action', ['audit_period.approve', 'audit_period.return'])->orderBy('id')->get();
    expect($audits->pluck('action')->all())->toBe(['audit_period.return', 'audit_period.approve'])
        ->and($audits->pluck('user_id')->unique()->values()->all())->toBe([$et->id])
        ->and($audits[1]->meta)->toMatchArray(['period_id' => $october->id, 'audited_period_id' => $again['id']]);

    // D53: the print never shows the approval's state.
    $paper = json_encode($this->getJson("/api/v1/submissions/{$week->id}/paper", ffnH($et))->assertOk()->json('paper'));
    expect($paper)->not->toContain('awaiting')->not->toContain('Seen and agreed')->not->toContain($reason);
});

// ---------------------------------------------------------------- 3. the register's totals (D98)

test('the register totals each giver and each fund, with a grand total, under its paper headings (D98, #19)', function () {
    Storage::fake('local');
    [$church, $treasurer, $pastor, $form] = ffnSetup('Register Totals Church');
    $ruth = ffnGiver($church, $treasurer, 'Achieng Ruth');
    $john = ffnGiver($church, $treasurer, 'Okello John', 'M');
    $first = ffnSend($treasurer, $form, '2026-10-24', [
        ['giver' => ['giver_id' => $ruth->id], 'receipt_no' => 1, 'fund_tithe' => 1000, 'fund_sabbath_school' => 200],
        ['giver' => ['loose' => true], 'receipt_no' => 2, 'fund_tithe' => 50],
    ]);
    ffnFinal($first, $treasurer, $pastor, '2026-10-26');
    $second = ffnSend($treasurer, $form, '2026-10-31', [
        ['giver' => ['giver_id' => $ruth->id], 'receipt_no' => 3, 'fund_tithe' => 500],
        ['giver' => ['giver_id' => $john->id], 'receipt_no' => 4, 'fund_divine_offering' => 300],
    ]);
    ffnFinal($second, $treasurer, $pastor, '2026-11-02');
    $october = ffnMonth('2026-10-01');
    $url = "/api/v1/treasury/register?church={$church->id}&period={$october->id}";

    $document = $this->getJson($url, ffnH($pastor))->assertOk()->json('document');
    $table = $document['tables'][0];
    $money = fn (string $v) => TreasuryDocument::money($v);
    expect(array_slice($table['head'], 0, 4))->toBe(['#', "Member's Name", 'Age', 'Sex'])->and(end($table['head']))->toBe('TOTAL')
        ->and(count($table['align']))->toBe(count($table['head']))->and(end($table['align']))->toBe('right')
        ->and($document['lines'])->toContain('CHURCH/COMPANY: Register Totals Church');
    expect(array_column($table['rows'], 1))->toBe(['Achieng Ruth', 'Okello John', 'Loose cash'])
        ->and(array_map(fn ($row) => end($row), $table['rows']))->toBe([$money('1700.0000'), $money('300.0000'), $money('50.0000')]);
    $tithe = array_search('Tithe', $table['head'], true);
    expect($table['foot'][$tithe])->toBe($money('1550.0000'))->and(end($table['foot']))->toBe($money('2050.0000'))
        ->and(count($table['foot']))->toBe(count($table['head']));

    $this->get(str_replace('register?', 'register.pdf?', $url), ffnH($pastor))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $file = $this->get(str_replace('register?', 'register.xlsx?', $url), ffnH($pastor))->assertOk();
    $sheet = IOFactory::load($file->getFile()->getPathname())->getActiveSheet();
    $found = ['header' => false, 'grand' => false];
    foreach ($sheet->getCoordinates() as $coordinate) {
        $cell = $sheet->getCell($coordinate);
        $found['header'] = $found['header'] || $cell->getValue() === 'TOTAL';
        $found['grand'] = $found['grand'] || ($cell->getDataType() === DataType::TYPE_NUMERIC && (float) $cell->getValue() === 2050.0);
    }
    expect($found)->toBe(['header' => true, 'grand' => true]);
});

// ---------------------------------------------------------------- 4. one Hope Channel fund (D100, L342.2)

test('Hope Channel and Hope TV are one fund: seeded once, and the migration folds every stored copy (D100, L342.2)', function () {
    $cuc = $this->cuc();
    $funds = collect((array) Settings::instance()->get('money.fund_columns', $cuc->id))->keyBy('key');
    expect($funds)->not->toHaveKey('hope_tv')->and($funds['hope_channel']['label']['en'])->toBe('Hope Channel TV Uganda')
        ->and($funds['hope_channel']['active'])->toBeTrue();

    // Stored as before the change: both funds (Hope Channel switched off), only Hope TV, a relabelled Hope Channel.
    $row = fn (int $conference, string $key) => Setting::withoutGlobalScope('conference')->where('conference_id', $conference)->where('key', $key)->first();
    $store = function (int $conference, string $key, mixed $value) use ($row) {
        $existing = $row($conference, $key);
        $existing ? $existing->update(['value' => $value]) : Setting::withoutGlobalScope('conference')->create(['conference_id' => $conference, 'key' => $key, 'value' => $value]);
    };
    $tithe = ['key' => 'tithe', 'label' => ['en' => 'Tithe'], 'kind' => 'trust', 'order' => 10, 'active' => true];
    $store($cuc->id, 'money.fund_columns', [$tithe,
        ['key' => 'hope_channel', 'label' => ['en' => 'Hope Channel'], 'kind' => 'trust', 'order' => 110, 'active' => false],
        ['key' => 'hope_tv', 'label' => ['en' => 'Hope TV'], 'kind' => 'trust', 'order' => 120, 'active' => true]]);
    $two = Conference::query()->create(['name' => 'Fold Two Conference', 'slug' => 'fold-two']);
    $store($two->id, 'money.fund_columns', [['key' => 'hope_tv', 'label' => ['en' => 'Hope TV Kampala'], 'kind' => 'trust', 'order' => 120, 'active' => false]]);
    $three = Conference::query()->create(['name' => 'Fold Three Conference', 'slug' => 'fold-three']);
    $relabelled = [['key' => 'hope_channel', 'label' => ['en' => 'Hope Channel Uganda'], 'kind' => 'trust', 'order' => 110, 'active' => true]];
    $store($three->id, 'money.fund_columns', $relabelled);
    $figures = (array) $row($cuc->id, 'dashboard.figures')->value;
    $store($cuc->id, 'dashboard.figures', ['tithe_remitted' => ['source' => 'treasury', 'fund' => 'hope_tv', 'measure' => 'remitted']] + $figures);

    // Week totals: one report with both lines, one with Hope TV alone.
    [$church, $treasurer, , $form] = ffnSetup('Hope Church');
    $both = ffnSend($treasurer, $form, '2026-10-03', [['giver' => ['loose' => true], 'receipt_no' => 1, 'fund_tithe' => 1]]);
    $alone = ffnSend($treasurer, $form, '2026-10-10', [['giver' => ['loose' => true], 'receipt_no' => 2, 'fund_tithe' => 1]]);
    ffnWeekLine($both, '2026-10-03', 'fund', 'hope_channel', 'trust', '100.2500', '100.2500');
    ffnWeekLine($both, '2026-10-03', 'fund', 'hope_tv', 'trust', '50.5000', '50.5000');
    ffnWeekLine($alone, '2026-10-10', 'fund', 'hope_tv', 'trust', '70.0000', '70.0000');

    (require database_path('migrations/2026_12_30_300003_fold_hope_tv_into_hope_channel.php'))->up();

    expect($row($cuc->id, 'money.fund_columns')->fresh()->value)->toBe([$tithe,
        ['key' => 'hope_channel', 'label' => ['en' => 'Hope Channel TV Uganda'], 'kind' => 'trust', 'order' => 110, 'active' => true]])
        ->and($row($two->id, 'money.fund_columns')->fresh()->value)->toBe([['key' => 'hope_channel', 'label' => ['en' => 'Hope TV Kampala'], 'kind' => 'trust', 'order' => 120, 'active' => false]])
        ->and($row($three->id, 'money.fund_columns')->fresh()->value)->toBe($relabelled)
        ->and($row($cuc->id, 'dashboard.figures')->fresh()->value['tithe_remitted'])->toBe(['source' => 'treasury', 'fund' => 'hope_channel', 'measure' => 'remitted']);
    $lines = fn (Submission $s) => TreasuryWeekTotal::withoutGlobalScope('conference')->withTrashed()->where('submission_id', $s->id)->orderBy('id')->get()
        ->map(fn ($l) => [$l->fund_key, (string) $l->amount, (string) $l->remitted, $l->trashed()])->all();
    expect($lines($both))->toBe([['hope_channel', '150.7500', '150.7500', false], ['hope_tv', '50.5000', '50.5000', true]])
        ->and($lines($alone))->toBe([['hope_channel', '70.0000', '70.0000', false]]);

    // monthly_financial's Hope TV column reads the one fund.
    $definition = json_decode((string) file_get_contents(database_path('forms/monthly_financial.json')), true);
    $columns = collect($definition['sections'])->flatMap(fn ($s) => $s['columns'] ?? [])->keyBy('key');
    expect($columns['hope_tv']['rollup']['fund'])->toBe('hope_channel');
});

// ---------------------------------------------------------------- 5. the offering figure and the camp meeting year (D99, L341.3, L341.4, L342.5)

test('an offering figure is every fund except tithe, the combined offering is the remitted half, and the camp meeting counts by calendar year (D99, L342.5, L341.3, L341.4)', function () {
    [$church, $treasurer, , $form] = ffnSetup('Offering Church');
    $week = ffnSend($treasurer, $form, '2026-10-03', [['giver' => ['loose' => true], 'receipt_no' => 1, 'fund_tithe' => 1]]);
    foreach ([['fund', 'tithe', 'trust', '1000', '1000'], ['fund', 'sabbath_school', 'combined', '200', '100'], ['fund', 'divine_offering', 'combined', '300', '150'],
        ['fund', 'local_offering', 'local', '40', '0'], ['fund', 'local_1', 'local', '25', '0'], ['group', 'combined_offering', 'combined', '500', '250']] as $line) {
        ffnWeekLine($week, '2026-10-03', ...$line);
    }
    $sum = fn (array $selector, string $measure = 'total') => ffnIn(fn () => TreasuryRollups::sum([$church->id], '2026-10-01', '2026-10-31', $selector, $measure)['value']);
    // Trust, combined and local funds and the church's own columns; the group line is not counted twice.
    expect($sum(['except' => ['tithe']]))->toBe('565.0000')
        ->and($sum(['except' => ['tithe', 'local_1']]))->toBe('540.0000')
        ->and($sum(['group' => 'combined_offering'], 'remitted'))->toBe('250.0000');

    // A dashboard figure may name it, with the measure total only.
    $cuc = $this->cuc()->id;
    $error = fn (array $source) => TreasuryRollups::sourceError($cuc, ['source' => 'treasury'] + $source);
    expect($error(['except' => ['tithe'], 'measure' => 'total']))->toBeNull()
        ->and($error(['except' => ['tithe'], 'measure' => 'remitted']))->toBeString()
        ->and($error(['except' => ['no_such_fund']]))->toBeString()
        ->and($error(['except' => []]))->toBeString()
        ->and($error(['except' => ['tithe'], 'fund' => 'tithe']))->toBeString();
    $figures = (array) ffnIn(fn () => Setting::query()->where('key', 'dashboard.figures')->firstOrFail()->value);
    $this->putJson('/api/v1/admin/settings', ['values' => ['dashboard.figures' => [...$figures,
        'tithe_received' => ['source' => 'treasury', 'except' => ['tithe'], 'measure' => 'remitted']]]], ffnH($this->makeUser('it_admin')))
        ->assertStatus(422)->assertJsonPath('error.details.0.field', 'values.dashboard.figures');

    // A form's roll-up: `except` with the measure total only; `calendar_ytd` is a part.
    $definition = json_decode((string) file_get_contents(database_path('forms/church_monthly.json')), true);
    $codes = fn (array $d) => collect(DefinitionValidator::issues($d))->pluck('code')->all();
    $with = function (array $rollup) use ($definition) {
        foreach ($definition['sections'] as $s => $section) {
            foreach ($section['columns'] ?? [] as $c => $column) {
                if ($column['key'] === 'offering_ytd') {
                    $definition['sections'][$s]['columns'][$c]['rollup'] = $rollup;
                }
            }
        }

        return $definition;
    };
    expect($codes($definition))->not->toContain('invalid_rollup')
        ->and($codes($with(['except' => ['tithe'], 'measure' => 'remitted', 'part' => 'period'])))->toContain('invalid_rollup')
        ->and($codes($with(['except' => [], 'measure' => 'total', 'part' => 'period'])))->toContain('invalid_rollup')
        ->and($codes($with(['except' => ['tithe'], 'measure' => 'total', 'part' => 'calendar_ytd'])))->not->toContain('invalid_rollup')
        ->and($codes($with(['except' => ['tithe'], 'measure' => 'total', 'part' => 'last_year'])))->toContain('invalid_rollup');

    // With an April fiscal year, a 2027 Q1 report's year so far starts in April 2026; the camp meeting's in January 2027.
    Settings::instance()->write($cuc, 'calendar.fiscal_year_start_month', ['history' => [['value' => 4, 'from' => null]]]);
    $q1 = Period::withoutGlobalScope('conference')->where('cycle', 'quarterly')->where('year', 2027)->where('number', 1)->firstOrFail();
    expect(RollupFill::range($q1, 'ytd', $cuc))->toBe(['2026-04-01', '2027-03-31'])
        ->and(RollupFill::range($q1, 'calendar_ytd', $cuc))->toBe(['2027-01-01', '2027-03-31']);
});

// ---------------------------------------------------------------- 6. retention keeps everything (D101, L342.6)

test('retention keeps everything by default: the job removes nothing, even confirmed, and says so; the portal says so too (D101, L342.6)', function () {
    /** @var TestCase $this */
    [$church, $treasurer, , $form] = ffnSetup('Kept Church');
    $cuc = $this->cuc();
    expect(Settings::instance()->get('privacy.retention', $cuc->id))->toBe(['giving_rows' => ['years' => 5, 'action' => 'keep']]);

    // The giver notice placeholder says so too, and names everyone who sees giving (D101, Q33).
    $notice = $this->getJson('/api/v1/givers/notice', ffnH($treasurer))->assertOk()->json();
    expect($notice['placeholder'])->toBeTrue()->and($notice['text'])->toBe(Registry::GIVER_NOTICE)
        ->toContain('the church treasurer and assistant treasurer, the district pastor and associate pastors, the conference officers, the church\'s auditors and the system\'s owners.')
        ->toContain('They are kept with the church\'s records; nothing is removed.')
        ->not->toContain('7 years')->not->toContain('your name is removed');

    $ruth = ffnGiver($church, $treasurer, 'Kept Ruth');
    $sent = ffnSend($treasurer, $form, '2026-10-31', [['giver' => ['giver_id' => $ruth->id], 'receipt_no' => 1, 'fund_tithe' => 5000]]);

    $this->artisan('privacy:retention', ['--conference' => $cuc->id])
        ->expectsOutputToContain("Conference {$cuc->id}: Kept: nothing is removed")->assertSuccessful();
    $run = AuditLog::withoutGlobalScope('conference')->where('action', 'privacy.retention.run')->latest('id')->firstOrFail();
    expect($run->meta)->toMatchArray(['kept' => true, 'rows' => 0, 'givers' => 0]);

    // The portal: kept, and a confirmation that changes nothing.
    p10SignIn(p10Owner());
    p10Get('/retention')->assertOk()->assertSee(__('owner.retention.actions.keep'))->assertSee(__('owner.retention.kept_effect'))
        ->assertSee(__('owner.retention.years', ['years' => 5]))->assertDontSee('Kept Ruth');
    p10Get("/retention/confirm?conference_id={$cuc->id}&action=confirm")->assertOk()
        ->assertSee(__('owner.retention.confirm_kept', ['conference' => $cuc->name]))->assertDontSee(__('owner.retention.removes'));
    p10Post('/retention', ['conference_id' => $cuc->id, 'confirmed' => '1', 'note' => 'Keep as it is'])->assertSessionHasNoErrors();
    Settings::instance()->forget();
    expect(Settings::instance()->get('privacy.retention_confirmed', $cuc->id))->toBeTrue();

    // Years later, confirmed: still nothing removed.
    $this->travelTo(now()->addYears(9));
    $result = ffnIn(fn () => Retention::run((int) $cuc->id));
    expect($result)->toMatchArray(['kept' => true, 'confirmed' => true, 'rows' => 0, 'givers' => 0]);
    expect($sent->refresh()->answers['cash_book'][0]['giver'])->toMatchArray(['giver_id' => $ruth->id, 'name' => 'Kept Ruth']);
    $this->travelTo(TestCase::suiteNow());

    // The setting takes keep or anonymise; the change to anonymise is a new decision (B26).
    $admin = $this->makeUser('it_admin');
    $put = fn (array $rule) => $this->putJson('/api/v1/admin/settings', ['values' => ['privacy.retention' => ['giving_rows' => $rule]]], ffnH($admin));
    $put(['years' => 5, 'action' => 'delete'])->assertStatus(422);
    $put(['years' => 5])->assertStatus(422);
    $put(['years' => 6, 'action' => 'keep'])->assertOk();
    Settings::instance()->forget();
    expect(Settings::instance()->get('privacy.retention_confirmed', $cuc->id))->toBeTrue();
    $put(['years' => 6, 'action' => 'anonymise'])->assertOk();
    Settings::instance()->forget();
    expect(Settings::instance()->get('privacy.retention_confirmed', $cuc->id))->toBeFalse();
    $cleared = AuditLog::withoutGlobalScope('conference')->where('action', 'privacy.retention.confirm')->latest('id')->firstOrFail();
    expect($cleared->user_id)->toBe($admin->id)->and($cleared->meta)->toMatchArray(['confirmed' => false, 'action' => ['old' => 'keep', 'new' => 'anonymise']]);
    $this->artisan('privacy:retention', ['--conference' => $cuc->id])->expectsOutputToContain('Would anonymise (not confirmed)')->assertSuccessful();
});

// ---------------------------------------------------------------- 7. system owners read reports (D101 Q33, L342.3)

test('a system owner reads every report of the home conference, giving by name included, read-only and audited (D101 Q33, L342.3)', function () {
    Storage::fake('local');
    [$church, $treasurer, $pastor, $form] = ffnSetup('Owner Read Church');
    $ruth = ffnGiver($church, $treasurer, 'Nansubuga Ruth');
    $week = ffnSend($treasurer, $form, '2026-11-07', [['giver' => ['giver_id' => $ruth->id], 'receipt_no' => 1, 'fund_tithe' => 4000]]);
    $cuc = $this->cuc();
    $owner = ffnOwner();
    expect($owner->getAttributes()['conference_id'])->toBeNull()->and(Settings::instance()->homeConferenceId())->toBe($cuc->id);

    $me = $this->getJson('/api/v1/me', ffnH($owner))->assertOk()->json('user');
    expect($me['reading_conference'])->toMatchArray(['id' => $cuc->id, 'name' => $cuc->name])->and($me['conference'])->toBeNull()
        ->and($me['permissions'])->toContain('reports.view.all', 'reports.export', 'giving.view')
        ->and($me['permissions'])->not->toContain('reports.fill.church', 'reports.sign_off', 'reports.return', 'treasury.workspace', 'audit.periods.approve', 'givers.view')
        ->and($me['abilities']['treasury_analysis'])->toBeTrue();
    $config = $this->getJson('/api/v1/config', ffnH($owner))->assertOk()->json('signed_in');
    expect($config)->not->toBeNull()->and($config['app_lock_minutes'])->toBeInt();

    // The report, giving by name included: no-store, no ETag, and the opening audited (G1, D2).
    $views = fn () => AuditLog::withoutGlobalScope('conference')->where('action', 'giving.view')->where('user_id', $owner->id);
    $show = $this->getJson("/api/v1/submissions/{$week->id}", ffnH($owner))->assertOk();
    expect($show->json('submission.answers.cash_book.0.giver'))->toMatchArray(['giver_id' => $ruth->id, 'name' => 'Nansubuga Ruth'])
        ->and($show->headers->get('Cache-Control'))->toContain('no-store')->and($show->headers->has('ETag'))->toBeFalse()
        ->and($views()->count())->toBe(1)->and($views()->first()->conference_id)->toBe($cuc->id);
    expect(collect($this->getJson('/api/v1/submissions?form=church_weekly', ffnH($owner))->assertOk()->json('data'))->pluck('id'))->toContain($week->id);
    $this->get("/api/v1/submissions/{$week->id}/pdf", ffnH($owner))->assertOk();
    $this->getJson("/api/v1/submissions/{$week->id}/paper", ffnH($owner))->assertOk();
    $this->getJson('/api/v1/dashboard', ffnH($owner))->assertOk();
    $november = ffnMonth('2026-11-01');
    $this->getJson("/api/v1/treasury/register?church={$church->id}&period={$november->id}", ffnH($owner))->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    $this->getJson("/api/v1/treasury/analysis?district={$church->district_id}&year=2026", ffnH($owner))->assertOk();

    // Read-only: no fill, save, send, sign-off, return, finding, mark or approval; no workspace and no givers list.
    $before = $week->refresh()->only(['status', 'answers', 'answers_version', 'finalised_at']);
    $refused = [
        $this->putJson("/api/v1/submissions/{$week->id}", ['answers' => ['cash_book' => []]], ffnH($owner)),
        $this->postJson("/api/v1/submissions/{$week->id}/return", ['note' => 'Read only'], ffnH($owner)),
        $this->postJson("/api/v1/submissions/{$week->id}/sign-off", [], ffnH($owner)),
        $this->postJson("/api/v1/submissions/{$week->id}/findings", ['note' => 'Read only'], ffnH($owner)),
        $this->postJson("/api/v1/forms/church_weekly/periods/{$november->id}/draft", ['church_id' => $church->id], ffnH($owner)),
        $this->postJson('/api/v1/audit/periods', ['church_id' => $church->id, 'period_id' => ffnMonth('2026-10-01')->id], ffnH($owner)),
        $this->postJson('/api/v1/audit/periods/1/approve', [], ffnH($owner)),
        $this->getJson("/api/v1/treasury/weekly?church={$church->id}", ffnH($owner)),
        $this->getJson("/api/v1/churches/{$church->id}/givers", ffnH($owner)),
        $this->getJson('/api/v1/audit/periods', ffnH($owner)),
    ];
    foreach ($refused as $i => $response) {
        expect($response->status())->toBeIn([403, 404, 422], "request {$i}");
    }
    expect($week->refresh()->only(['status', 'answers', 'answers_version', 'finalised_at']))->toEqual($before)
        ->and(User::query()->whereKey($owner->id)->value('conference_id'))->toBeNull();

    // The IT admin's rule does not change (D69).
    $this->getJson("/api/v1/submissions/{$week->id}", ffnH($this->makeUser('it_admin')))->assertForbidden();
    // The audit log still hides report notes from a system owner (B29): the portal stays free of report content.
    AuditLogger::record('submission.return', $cuc->id, $pastor->id, 'submission', $week->id, ['reference_no' => 'FFN-1', 'note' => 'Check Nansubuga Ruth']);
    $entry = collect($this->getJson('/api/v1/admin/audit-logs?action=submission.return', ffnH($owner))->assertOk()->json('data'))
        ->firstWhere('subject.id', (string) $week->id);
    expect($entry['meta']['note'])->toBeNull()->and($entry['redacted'])->toBe(['note']);

    // Only reading routes read a conference for a system owner.
    $writes = collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => in_array('owner.reading', $r->gatherMiddleware(), true))
        ->reject(fn ($r) => array_diff($r->methods(), ['GET', 'HEAD']) === [])->map(fn ($r) => implode('|', $r->methods()).' '.$r->uri())->values()->all();
    expect($writes)->toBe([])
        ->and(collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => in_array('owner.reading', $r->gatherMiddleware(), true))->count())->toBeGreaterThanOrEqual(30);
});

test('a system owner without the reading grant, or with a conference of its own, reads as before (L342.3)', function () {
    Storage::fake('local');
    [, $treasurer, , $form] = ffnSetup('Grant Church');
    $week = ffnSend($treasurer, $form, '2026-11-07', [['giver' => ['loose' => true], 'receipt_no' => 1, 'fund_tithe' => 10]]);
    $owner = ffnOwner();
    expect($owner->ownerReadingConferenceId())->toBe($this->cuc()->id);
    // The grant is the role's: without `reports.view.all` the account reads no conference.
    $role = Role::query()->where('name', Access::SYSTEM_OWNER)->whereNull('conference_id')->firstOrFail();
    $role->revokePermissionTo('reports.view.all');
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    expect($owner->fresh()->ownerReadingConferenceId())->toBeNull();
    $this->getJson("/api/v1/submissions/{$week->id}", ffnH($owner->fresh()))->assertNotFound();
    $this->getJson('/api/v1/me', ffnH($owner->fresh()))->assertOk()->assertJsonPath('user.reading_conference', null);
    // Every other account: a conference of its own is never read as another.
    expect($treasurer->ownerReadingConferenceId())->toBeNull()->and($this->makeUser('system_owner')->ownerReadingConferenceId())->toBeNull();
});

test('a system owner reads the home conference\'s zones and districts and a church\'s local funds, read-only (D101, L342.3)', function () {
    /** @var TestCase $this */
    [$church, $treasurer] = ffnSetup('Funds Church');
    $this->postJson("/api/v1/churches/{$church->id}/local-funds", ['label' => 'Building Fund'], ffnH($treasurer))->assertCreated();
    $other = Conference::query()->create(['name' => 'Other Conference FF', 'slug' => 'other-ff']);
    $otherChurch = app(CurrentConference::class)->within($other->id, function () {
        $zone = Zone::query()->create(['code' => 'OZF', 'name' => 'Other Zone FF', 'type' => 'zone', 'sort' => 1]);
        $district = District::query()->create(['zone_id' => $zone->id, 'name' => 'Other District FF']);

        return Church::query()->create(['district_id' => $district->id, 'name' => 'Other Church FF', 'type' => 'organised']);
    });
    $owner = ffnOwner();

    // Both are reading routes, and neither URI's write sibling is.
    $reading = collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => in_array('owner.reading', $r->gatherMiddleware(), true))
        ->map(fn ($r) => implode('|', $r->methods()).' '.$r->uri())->values()->all();
    expect($reading)->toContain('GET|HEAD api/v1/directory/org')->toContain('GET|HEAD api/v1/churches/{church}/local-funds')
        ->not->toContain('POST api/v1/churches/{church}/local-funds');

    // The tree: the home conference's, as its officers see it, never another conference's.
    $tree = $this->getJson('/api/v1/directory/org', ffnH($owner))->assertOk()->json('zones');
    expect($tree)->not->toBe([])->and($tree)->toBe($this->getJson('/api/v1/directory/org', ffnH($treasurer))->assertOk()->json('zones'))
        ->and(collect($tree)->pluck('districts')->flatten(1)->pluck('name')->all())->toContain('Makerere')->not->toContain('Other District FF')
        ->and(collect($tree)->pluck('name')->all())->not->toContain('Other Zone FF');

    // A church's local funds, for the names of its local columns; another conference's church is not found.
    $funds = $this->getJson("/api/v1/churches/{$church->id}/local-funds", ffnH($owner))->assertOk()->json();
    expect($funds['max'])->toBe(5)->and(collect($funds['data'])->pluck('label')->all())->toBe(['Building Fund']);
    $this->getJson("/api/v1/churches/{$otherChurch->id}/local-funds", ffnH($owner))->assertNotFound();

    // Read-only: proposing a fund is refused, and nothing was added.
    expect($this->postJson("/api/v1/churches/{$church->id}/local-funds", ['label' => 'Owner Fund'], ffnH($owner))->status())->toBeIn([403, 404, 422]);
    expect(collect($this->getJson("/api/v1/churches/{$church->id}/local-funds", ffnH($treasurer))->assertOk()->json('data'))->pluck('label')->all())->toBe(['Building Fund'])
        ->and($owner->fresh()->conference_id)->toBeNull();

    // Unchanged for an account without a conference that is not a reading system owner: no tree, no church.
    $global = User::factory()->create(['conference_id' => null]);
    $this->getJson('/api/v1/directory/org', ffnH($global))->assertOk()->assertExactJson(['zones' => []]);
    $this->getJson("/api/v1/churches/{$church->id}/local-funds", ffnH($global))->assertNotFound();
    $role = Role::query()->where('name', Access::SYSTEM_OWNER)->whereNull('conference_id')->firstOrFail();
    $role->revokePermissionTo('reports.view.all');
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->getJson('/api/v1/directory/org', ffnH($owner->fresh()))->assertOk()->assertExactJson(['zones' => []]);
    $this->getJson("/api/v1/churches/{$church->id}/local-funds", ffnH($owner->fresh()))->assertNotFound();
});

test('a treasurer of two churches gets each church\'s weekly reports in My Forms and in reports due; one church and a pastor are unchanged (L346)', function () {
    /** @var TestCase $this */
    [$alpha, $both, $pastor, $form] = ffnSetup('Alpha Church');
    $beta = ffnIn(fn () => Church::query()->create(['district_id' => $alpha->district_id, 'name' => 'Beta Church', 'type' => 'organised']));
    ffnPost($both, $beta);
    $solo = $this->makeUser(Access::CHURCH_TREASURER);
    ffnPost($solo, $alpha);
    $week = ffnSabbath('2026-11-07');
    [$alphaDraft, $betaDraft] = ffnIn(fn () => [SubmissionService::draft($both, $form, $week, $alpha->id), SubmissionService::draft($both, $form, $week, $beta->id)]);
    // Beta's November is audited: its started week is closed (L319.2), Alpha's is not.
    ffnIn(fn () => AuditedPeriod::query()->create(['church_id' => $beta->id, 'period_id' => ffnMonth('2026-11-01')->id,
        'starts_on' => '2026-11-01', 'ends_on' => '2026-11-10', 'auditor_id' => $pastor->id, 'audited_at' => now()]));

    $weekly = fn (User $u) => collect($this->getJson('/api/v1/my/forms', ffnH($u))->assertOk()->json('data'))->where('form.key', 'church_weekly')->values();
    $mine = $weekly($both);
    $of = fn (Church $c, int $periodId) => $mine->filter(fn ($i) => $i['subject']['id'] === $c->id && $i['period']['id'] === $periodId)->values();
    expect($of($alpha, $week->id))->toHaveCount(1)->and($of($beta, $week->id))->toHaveCount(1)
        ->and($of($alpha, $week->id)[0]['subject'])->toBe(['type' => 'church', 'id' => $alpha->id, 'name' => 'Alpha Church'])
        ->and($of($alpha, $week->id)[0]['submission_id'])->toBe($alphaDraft->id)->and($of($alpha, $week->id)[0]['closed'])->toBeNull()
        ->and($of($beta, $week->id)[0]['subject'])->toBe(['type' => 'church', 'id' => $beta->id, 'name' => 'Beta Church'])
        ->and($of($beta, $week->id)[0]['submission_id'])->toBe($betaDraft->id)->and($of($beta, $week->id)[0]['closed'])->toBe('period_audited');
    // The current week, for each church, with nothing started; one item per church and period, no other church.
    $current = $mine->firstWhere('submission_id', null)['period']['id'];
    expect($of($alpha, $current))->toHaveCount(1)->and($of($beta, $current))->toHaveCount(1)
        ->and($mine->pluck('subject.id')->unique()->sort()->values()->all())->toBe(collect([$alpha->id, $beta->id])->sort()->values()->all())
        ->and($mine->map(fn ($i) => $i['subject']['id'].'|'.$i['period']['id'])->duplicates()->all())->toBe([]);

    // Reports due counts both churches' unsent weeks, and not the closed one.
    $due = fn (User $u) => collect($this->getJson('/api/v1/me/summary', ffnH($u))->assertOk()->json('tiles'))->firstWhere('key', 'reports_due')['value'];
    $open = $mine->filter(fn ($i) => $i['display_status'] !== 'submitted' && $i['closed'] === null);
    expect($due($both))->toBe($open->count())->and($open->pluck('subject.id')->unique()->count())->toBe(2);

    // One church: its own weeks as before, now with the church's name; the draft is the church's, whoever started it.
    $soloItems = $weekly($solo);
    expect($soloItems)->not->toBeEmpty()->and($soloItems->pluck('subject')->unique()->values()->all())->toBe([['type' => 'church', 'id' => $alpha->id, 'name' => 'Alpha Church']])
        ->and($soloItems->firstWhere('period.id', $week->id)['submission_id'])->toBe($alphaDraft->id)
        ->and($due($solo))->toBeLessThan($due($both));

    // A pastor fills by district: one subject per form and period, no church fan-out, no name.
    $pastorItems = collect($this->getJson('/api/v1/my/forms', ffnH($pastor))->assertOk()->json('data'));
    expect($pastorItems)->not->toBeEmpty()->and($pastorItems->pluck('subject.type')->unique()->values()->all())->toBe(['district'])
        ->and($pastorItems->pluck('subject.id')->unique()->values()->all())->toBe([$alpha->district_id])
        ->and($pastorItems->contains(fn ($i) => array_key_exists('name', $i['subject'])))->toBeFalse()
        ->and($pastorItems->map(fn ($i) => $i['form']['key'].'|'.$i['period']['id'])->duplicates()->all())->toBe([]);
});

test('the reports list narrows to one church and refuses a church outside the caller\'s view, as the district filter does (L346)', function () {
    /** @var TestCase $this */
    [$alpha, $both, , $form] = ffnSetup('Gamma Church');
    $beta = ffnIn(fn () => Church::query()->create(['district_id' => $alpha->district_id, 'name' => 'Delta Church', 'type' => 'organised']));
    ffnPost($both, $beta);
    $sentAlpha = ffnSend($both, $form, '2026-10-31', [['giver' => ['loose' => true], 'receipt_no' => 1, 'fund_tithe' => 100]], $alpha->id);
    $sentBeta = ffnSend($both, $form, '2026-10-31', [['giver' => ['loose' => true], 'receipt_no' => 1, 'fund_tithe' => 200]], $beta->id);
    $elsewhere = ffnIn(fn () => Church::query()->create(['district_id' => District::query()->where('id', '!=', $alpha->district_id)->value('id'), 'name' => 'Elsewhere Church', 'type' => 'organised']));
    $other = Conference::query()->create(['name' => 'Other Conference L346', 'slug' => 'other-l346']);
    $otherChurch = app(CurrentConference::class)->within($other->id, function () {
        $zone = Zone::query()->create(['code' => 'OZL', 'name' => 'Other Zone L346', 'type' => 'zone', 'sort' => 1]);
        $district = District::query()->create(['zone_id' => $zone->id, 'name' => 'Other District L346']);

        return Church::query()->create(['district_id' => $district->id, 'name' => 'Other Church L346', 'type' => 'organised']);
    });
    $officer = $this->makeUser(Access::EXECUTIVE_SECRETARY);
    $list = fn (User $u, string $query) => $this->getJson("/api/v1/submissions?form=church_weekly&{$query}", ffnH($u));

    // The treasurer: each church's reports, and both without the filter.
    $ids = fn ($r) => collect($r->assertOk()->json('data'))->pluck('id')->all();
    expect($ids($list($both, "church={$alpha->id}")))->toBe([$sentAlpha->id])
        ->and($ids($list($both, "church={$beta->id}")))->toBe([$sentBeta->id])
        ->and($ids($list($both, '')))->toContain($sentAlpha->id)->toContain($sentBeta->id)
        ->and(collect($list($both, "church={$alpha->id}")->json('data'))->pluck('church_id')->unique()->all())->toBe([$alpha->id]);
    // A church of another district, another conference's church and an unknown id are refused to them.
    foreach ([$elsewhere->id, $otherChurch->id, 999999] as $id) {
        $list($both, "church={$id}")->assertForbidden()->assertJsonPath('error.code', 'forbidden')->assertJsonPath('error.message', 'This church is outside your scope.');
    }
    // An officer sees every church: any id narrows, and one that is not theirs to see finds nothing.
    expect($ids($list($officer, "church={$beta->id}")))->toBe([$sentBeta->id])
        ->and($ids($list($officer, "church={$otherChurch->id}")))->toBe([])
        ->and($ids($list($officer, 'church=999999')))->toBe([]);
    // The month strip counts the same rows.
    expect(array_sum($list($officer, "church={$alpha->id}&year=2026")->assertOk()->json('meta.months')))->toBe(1);
    // Not an id: refused.
    $list($officer, 'church=abc')->assertStatus(422)->assertJsonPath('error.code', 'validation_failed');
    $list($officer, 'church=0')->assertStatus(422)->assertJsonPath('error.code', 'validation_failed');
});

// ---------------------------------------------------------------- after the API review (L347)

test('a system owner\'s roles are read in its own team on a reading route, so maintenance lets it through (L347 F1)', function () {
    /** @var TestCase $this */
    [, $treasurer, $pastor, $form] = ffnSetup('Maintenance Church');
    $week = ffnSend($treasurer, $form, '2026-11-07', [['giver' => ['loose' => true], 'receipt_no' => 1, 'fund_tithe' => 10]]);
    $owner = ffnOwner();
    // The accessor answers the conference read; the roles stay the global account's.
    $reading = $owner->fresh();
    $reading->readAs($this->cuc()->id);
    expect($reading->conference_id)->toBe($this->cuc()->id)->and($reading->teamId())->toBe(0)->and($reading->isGlobal())->toBeTrue()
        ->and($reading->storedConferenceId())->toBeNull()->and(SecondStep::roleNames($reading))->toBe([Access::SYSTEM_OWNER])
        ->and(Maintenance::exempt($reading))->toBeTrue()->and(SecondStep::requiredFor($reading))->toBeTrue();

    Maintenance::start($owner, 'Upgrading the server', null, null);
    try {
        $this->getJson("/api/v1/submissions/{$week->id}", ffnH($owner))->assertOk()->assertJsonPath('submission.id', $week->id);
        $this->getJson('/api/v1/dashboard', ffnH($owner))->assertOk();
        $this->getJson('/api/v1/submissions', ffnH($owner))->assertOk();
        $this->getJson('/api/v1/me', ffnH($owner))->assertOk();
        // Everyone else still gets the maintenance answer.
        $this->getJson('/api/v1/dashboard', ffnH($pastor))->assertStatus(503)->assertJsonPath('error.code', 'maintenance');
    } finally {
        Maintenance::end($owner);
        Maintenance::forget();
    }
});

test('a system owner account reads content: a change to it is on the officers\' feed and told to the other owners (L347 F2)', function () {
    /** @var TestCase $this */
    Notification::fake();
    config(['backup.owner_alert_emails' => '']);
    $first = ffnOwner();
    $second = ffnOwner();
    $secretary = $this->makeUser(Access::EXECUTIVE_SECRETARY);
    $cuc = $this->cuc()->id;

    // A new owner account, at the console; a temporary password at the console; a second-step reset by another owner.
    expect(Artisan::call('users:privileged', ['action' => 'create', '--role' => Access::SYSTEM_OWNER, '--name' => 'Third Owner L347',
        '--email' => 'ffn.third.owner@example.test', '--by' => 'Owner At Console', '--conference' => 'cuc']))->toBe(0);
    $third = User::query()->where('email', 'ffn.third.owner@example.test')->sole();
    expect($third->storedConferenceId())->toBeNull();
    expect(Artisan::call('users:privileged', ['action' => 'reset-password', 'target' => (string) $second->id, '--by' => 'Owner At Console', '--conference' => 'cuc']))->toBe(0);
    app(PrivilegedAccounts::class)->resetSecondStep($second->fresh(), 'Lost the phone', $first);

    $entries = AuditLog::withoutGlobalScope('conference')->where('action', 'account.changed_by_owner')->orderBy('id')->get();
    expect($entries->map(fn ($a) => [(int) $a->subject_id, $a->meta['change']])->all())
        ->toBe([[$third->id, 'created'], [$second->id, 'password_reset'], [$second->id, 'second_step_reset']])
        ->and($entries->pluck('conference_id')->unique()->values()->all())->toBe([$cuc]);
    $feed = collect($this->getJson('/api/v1/staff/account-changes', ffnH($secretary))->assertOk()->json('data'));
    $owners = $feed->whereIn('account.id', [$second->id, $third->id])->values();
    expect($owners->pluck('change')->all())->toBe(['second_step_reset', 'password_reset', 'created'])
        ->and($owners->pluck('account.roles')->unique()->values()->all())->toBe([[Access::SYSTEM_OWNER]])
        ->and($owners[0])->toMatchArray(['kind' => 'account_changed_by_owner', 'via' => 'portal', 'by' => ['id' => $first->id, 'name' => $first->name]])
        ->and($owners[1])->toMatchArray(['via' => 'console', 'by' => ['id' => null, 'name' => 'Owner At Console']]);
    // The other owners are told; never the owner who made the change.
    Notification::assertSentTo($third, SystemAlertNotification::class, fn (SystemAlertNotification $n) => $n->type === 'account_changed_by_owner'
        && $n->replace['account'] === (string) $second->id && $n->replace['who'] === $first->name);
    Notification::assertNotSentTo($first, SystemAlertNotification::class, fn (SystemAlertNotification $n) => $n->replace['who'] === $first->name);
});

test('a system owner\'s summary has no reports received tile; an officer\'s still has it (L347 F3)', function () {
    /** @var TestCase $this */
    $tiles = fn (User $u) => collect($this->getJson('/api/v1/me/summary', ffnH($u))->assertOk()->json('tiles'))->pluck('key')->all();
    expect($tiles(ffnOwner()))->not->toContain('reports_received')->toContain('last_sign_in')
        ->and($tiles($this->makeUser(Access::PRESIDENT)))->toContain('reports_received');
});

test('a decision on the mark of a church removed since still answers, naming the church (L347 F6)', function () {
    /** @var TestCase $this */
    [$church, $treasurer, $pastor] = ffnSetup('Removed Church');
    $et = $this->makeUser(Access::EXECUTIVE_TREASURER);
    $auditor = $this->makeUser(Access::CHURCH_AUDITOR);
    $marks = ffnIn(fn () => collect(['2026-09-01', '2026-10-01'])->map(fn ($month) => AuditedPeriod::query()->create([
        'church_id' => $church->id, 'period_id' => ffnMonth($month)->id, 'starts_on' => $month,
        'ends_on' => CarbonImmutable::parse($month)->endOfMonth()->toDateString(), 'auditor_id' => $auditor->id, 'audited_at' => now(),
    ])));
    ffnIn(fn () => $church->delete());

    $this->postJson("/api/v1/audit/periods/{$marks[0]->id}/approve", [], ffnH($et))->assertOk()
        ->assertJsonPath('audited_period.status', 'approved')->assertJsonPath('audited_period.church.name', 'Removed Church');
    $this->postJson("/api/v1/audit/periods/{$marks[1]->id}/return", ['reason' => 'Church closed'], ffnH($et))->assertOk()
        ->assertJsonPath('audited_period.status', 'returned');
    $told = fn (User $user, string $type) => AppNotification::withoutGlobalScope('conference')->where('user_id', $user->id)->where('type', $type)->count();
    expect($told($auditor, 'period_audit_approved'))->toBe(1)->and($told($treasurer, 'period_audit_returned'))->toBe(1)
        ->and($told($pastor, 'period_audit_returned'))->toBe(1);
});

// ---------------------------------------------------------------- 9. fill rights (the app review's finding 7)

test('a report says whether its caller may fill it now: its filler on a draft or a returned week, never a reader, a sent week or an audited period (final finish 9, G1)', function () {
    /** @var TestCase $this */
    Storage::fake('local');
    [$church, $treasurer, $pastor, $form] = ffnSetup('FF Fill Rights Church');
    $giver = ffnGiver($church, $treasurer, 'Namata Rose');
    $rows = fn (int $receipt) => [['giver' => ['giver_id' => $giver->id], 'receipt_no' => $receipt, 'fund_tithe' => 10000]];
    $sent = ffnSend($treasurer, $form, '2026-10-31', $rows(1));
    $returned = ffnSend($treasurer, $form, '2026-11-07', $rows(2));
    $this->postJson("/api/v1/submissions/{$returned->id}/return", ['note' => 'Please check the tithe.'], ffnH($pastor))->assertOk()
        ->assertJsonPath('submission.can.fill', false);
    // The draft answer: its filler may fill it.
    $draft = $this->postJson('/api/v1/forms/church_weekly/periods/'.ffnSabbath('2026-11-14')->id.'/draft', [], ffnH($treasurer))->assertOk()->json('submission');
    expect($draft['can']['fill'])->toBeTrue();
    // A started week of an audited month is closed, whoever opens it.
    $closed = ffnIn(fn () => SubmissionService::draft($treasurer, $form, ffnSabbath('2026-10-24')));
    ffnIn(fn () => AuditedPeriod::query()->create(['church_id' => $church->id, 'period_id' => ffnMonth('2026-10-01')->id,
        'starts_on' => '2026-10-01', 'ends_on' => '2026-10-31', 'auditor_id' => $pastor->id, 'audited_at' => now()]));

    $fill = fn (int $id, User $user) => $this->getJson("/api/v1/submissions/{$id}", ffnH($user))->assertOk()->json('submission.can.fill');
    $officer = $this->makeUser(Access::EXECUTIVE_TREASURER);
    expect($fill($draft['id'], $treasurer))->toBeTrue()
        ->and($fill($returned->id, $treasurer))->toBeTrue()
        // Readers of the returned week: the pastor who returned it and an officer.
        ->and($fill($returned->id, $pastor))->toBeFalse()
        ->and($fill($returned->id, $officer))->toBeFalse()
        ->and($fill($sent->id, $treasurer))->toBeFalse()
        ->and($fill($closed->id, $treasurer))->toBeFalse();
    // The save still refuses a reader.
    $this->putJson("/api/v1/submissions/{$returned->id}", ['answers' => ['cash_book' => $rows(2)]], ffnH($pastor))->assertForbidden();

    // The list rows and My Forms carry it too.
    $list = collect($this->getJson('/api/v1/submissions', ffnH($treasurer))->assertOk()->json('data'))->keyBy('id');
    expect($list[$returned->id]['can']['fill'])->toBeTrue()->and($list[$sent->id]['can']['fill'])->toBeFalse();
    $mine = collect($this->getJson('/api/v1/my/forms?include_past=1', ffnH($treasurer))->assertOk()->json('data'))
        ->where('form.key', 'church_weekly')->keyBy('submission_id');
    expect($mine[$draft['id']]['can'])->toBe(['fill' => true])
        ->and($mine[$returned->id]['can'])->toBe(['fill' => true])
        ->and($mine[$sent->id]['can'])->toBe(['fill' => false])
        ->and($mine[$closed->id]['can'])->toBe(['fill' => false])
        ->and($mine[$closed->id]['closed'])->toBe('period_audited');
});
