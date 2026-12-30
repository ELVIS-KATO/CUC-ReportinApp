<?php

use App\Models\Attachment;
use App\Models\AuditedPeriod;
use App\Models\AuditFinding;
use App\Models\AuditorAssignment;
use App\Models\Church;
use App\Models\ChurchLocalFund;
use App\Models\Form;
use App\Models\Giver;
use App\Models\Period;
use App\Models\Posting;
use App\Models\Submission;
use App\Models\User;
use App\Services\Structure\StructureTimeline;
use App\Support\Access;
use App\Support\CurrentConference;
use Database\Seeders\TreasuryDemoSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/*
 * The treasury showcase for the owner's look at the system (D104): run on a scratch copy after
 * DemoDataSeeder, it makes its weeks, marks and accounts through the system's own services, prints
 * accounts only, refuses production and any database that is not a scratch one, and stops clearly
 * on a second run.
 */

function tdIn(callable $fn): mixed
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

test('the treasury demo fills a live church\'s weeks, the audit marks and the accounts through the services, prints no figures and stops on a second run (D104)', function () {
    /** @var TestCase $this */
    expect(preg_match(TreasuryDemoSeeder::SCRATCH, 'cuc_v3'))->toBe(0)
        ->and(preg_match(TreasuryDemoSeeder::SCRATCH, 'cuc_v3_demo'))->toBe(0)
        ->and(preg_match(TreasuryDemoSeeder::SCRATCH, 'cuc_v3_e2e_owner'))->toBe(1)
        ->and(preg_match(TreasuryDemoSeeder::SCRATCH, 'cuc_v3_testing'))->toBe(1);
    $this->app['env'] = 'production';
    try {
        expect(fn () => (new TreasuryDemoSeeder)->run())->toThrow(RuntimeException::class, 'APP_ENV is production');
    } finally {
        $this->app['env'] = 'testing';
    }

    $this->onDate('2026-12-30 10:00:00');
    Storage::fake('local');
    // What DemoDataSeeder leaves in the showcase district: three churches with a treasurer each,
    // the district pastor, the Executive Treasurer and the IT admin, posted long before October.
    $district = $this->district('Kireka');
    $churches = tdIn(fn () => collect(['TD Kireka Central', 'TD Kireka Hill', 'TD Kireka Valley'])
        ->map(fn (string $name) => Church::query()->create(['district_id' => $district->id, 'name' => $name, 'type' => 'organised'])));
    StructureTimeline::forget();
    foreach (['church.treasurer@cuc.org', 'treasurer.hill@cuc.org', 'treasurer.valley@cuc.org'] as $i => $email) {
        $treasurer = $this->makeUser(Access::CHURCH_TREASURER, attributes: ['email' => $email]);
        tdIn(fn () => Posting::query()->create(['user_id' => $treasurer->id, 'post_type' => Posting::TYPE_CHURCH, 'church_id' => $churches[$i]->id,
            'district_id' => $district->id, 'position' => Posting::CHURCH_TREASURER, 'status' => 'active', 'starts_on' => '2025-12-30']));
    }
    $pastor = $this->makeUser(Access::DISTRICT_PASTOR, attributes: ['email' => 'pastor@cuc.org']);
    tdIn(fn () => Posting::query()->create(['user_id' => $pastor->id, 'post_type' => Posting::TYPE_DISTRICT, 'district_id' => $district->id,
        'position' => 'district_pastor', 'status' => 'active', 'starts_on' => '2024-12-30']));
    $executive = $this->makeUser(Access::EXECUTIVE_TREASURER, attributes: ['email' => 'treasurer@cuc.org']);
    $this->makeUser(Access::IT_ADMIN, attributes: ['email' => 'admin@cuc.org']);

    expect(Artisan::call('db:seed', ['--class' => TreasuryDemoSeeder::class, '--force' => true]))->toBe(0);
    $output = Artisan::output();

    [$first, $second, $third] = $churches->map(fn (Church $c) => tdIn(fn () => $c->fresh()))->all();
    $weekly = tdIn(fn () => Form::query()->where('key', 'church_weekly')->firstOrFail());
    $weeks = tdIn(fn () => Submission::query()->with('period')->where('form_id', $weekly->id)->where('church_id', $first->id)->get()
        ->keyBy(fn (Submission $s) => $s->period->ends_on->toDateString()));

    // The live church: its start, its local funds, its givers and a week for every Sabbath.
    expect($first->treasury_live_from->toDateString())->toBe('2026-10-01')
        ->and($second->treasury_live_from->toDateString())->toBe('2026-12-01')
        ->and($third->treasury_live_from->toDateString())->toBe('2026-12-01')
        ->and(tdIn(fn () => ChurchLocalFund::query()->where('church_id', $first->id)->where('status', ChurchLocalFund::APPROVED)->orderBy('slot')->pluck('label')->all()))
        ->toBe(['Building Fund', 'Choir', 'Youth Camp'])
        ->and(tdIn(fn () => Giver::query()->where('church_id', $first->id)->count()))->toBe(25)
        ->and($weeks->keys()->sort()->values()->all())->toBe(TreasuryDemoSeeder::SABBATHS);
    $final = $weeks->filter(fn (Submission $s) => $s->finalised_at !== null)->keys()->sort()->values()->all();
    expect($final)->toBe(array_slice(TreasuryDemoSeeder::SABBATHS, 0, 11))
        ->and($weeks['2026-12-19']->status)->toBe('submitted')->and($weeks['2026-12-19']->finalised_at)->toBeNull()
        ->and($weeks['2026-12-26']->status)->toBe('draft');
    // Givers are reused across the weeks (the type-ahead), and the sent weeks carry a slip each.
    $rowsOf = fn (Submission $s) => collect($s->answers['cash_book'] ?? [])->filter(fn ($r) => is_array($r) && isset($r['giver']));
    expect($rowsOf($weeks['2026-10-03'])->count())->toBeGreaterThan(10)
        ->and($rowsOf($weeks['2026-12-05'])->pluck('giver.giver_id')->intersect($rowsOf($weeks['2026-10-03'])->pluck('giver.giver_id'))->count())->toBeGreaterThan(8);
    $slips = tdIn(fn () => Attachment::query()->whereIn('submission_id', $weeks->pluck('id'))->where('field_key', 'deposit_slips')->get());
    expect($slips->pluck('submission_id')->unique()->count())->toBe(12);
    Storage::disk('local')->assertExists($slips->first()->path);
    // The week returned and sent again: its history.
    $returned = $weeks[TreasuryDemoSeeder::RETURNED_WEEK];
    expect(tdIn(fn () => $returned->revisions()->orderBy('version')->pluck('action')->all()))->toBe(['submit', 'return', 'resubmit'])
        ->and($returned->finalised_at)->not->toBeNull();
    // A cheque week and a foreign-notes week.
    expect($weeks['2026-11-07']->answers['cheques'][0]['kind'] ?? null)->toBe('cheque')
        ->and($weeks['2026-12-05']->answers['other_currencies'][0]['currency'] ?? null)->toBe('USD');

    // The second and third churches: treasurer.two on both, weeks in each.
    $two = tdIn(fn () => User::query()->where('email', 'treasurer.two@cuc.org')->firstOrFail());
    expect(tdIn(fn () => $two->currentChurchIds()->sort()->values()->all()))->toBe(collect([$second->id, $third->id])->sort()->values()->all());
    $others = tdIn(fn () => Submission::query()->where('form_id', $weekly->id)->whereIn('church_id', [$second->id, $third->id])->get());
    expect($others->where('church_id', $second->id)->whereNotNull('finalised_at')->count())->toBe(2)
        ->and($others->where('church_id', $third->id)->whereNotNull('finalised_at')->count())->toBe(2)
        ->and($others->where('church_id', $second->id)->where('status', 'submitted')->whereNull('finalised_at')->first()?->submitted_by)->toBe($two->id)
        ->and($others->where('church_id', $third->id)->where('status', 'draft')->count())->toBe(1);
    $assistant = tdIn(fn () => User::query()->where('email', 'assistant.treasurer@cuc.org')->firstOrFail());
    expect(tdIn(fn () => $assistant->currentChurchIds()->all()))->toBe([$first->id])
        ->and($weeks['2026-12-26']->created_at->toDateString())->toBe('2026-12-27');

    // The auditor: October approved by the Executive Treasurer, November waiting; the finding settled first.
    $auditor = tdIn(fn () => User::query()->where('email', 'auditor@cuc.org')->firstOrFail());
    $marks = tdIn(fn () => AuditedPeriod::query()->where('church_id', $first->id)->with('period')->get()->keyBy(fn ($m) => $m->starts_on->toDateString()));
    expect(tdIn(fn () => AuditorAssignment::query()->where('user_id', $auditor->id)->whereNotNull('confirmed_at')->value('church_id')))->toBe($first->id)
        ->and($marks['2026-10-01']->status)->toBe(AuditedPeriod::APPROVED)->and($marks['2026-10-01']->approved_by)->toBe($executive->id)
        ->and($marks['2026-11-01']->status)->toBe(AuditedPeriod::AWAITING)
        ->and(tdIn(fn () => AuditFinding::query()->where('church_id', $first->id)->pluck('status')->all()))->toBe([AuditFinding::CLOSED])
        ->and(DB::table('app_notifications')->where('user_id', $executive->id)->where('type', 'period_audit_awaiting')->count())->toBe(2);

    // The pastor's monthly financial report for November: the live church's figures from its final weeks.
    $november = tdIn(fn () => Period::query()->where('cycle', 'monthly')->where('starts_on', '2026-11-01')->firstOrFail());
    $monthly = tdIn(fn () => Submission::query()->where('form_id', Form::query()->where('key', 'monthly_financial')->value('id'))
        ->where('period_id', $november->id)->where('district_id', $district->id)->firstOrFail());
    expect($monthly->status)->toBe('draft');

    // New accounts use demo123; the output lists accounts and never a figure or a giver's name.
    expect(Hash::check('demo123', $auditor->password))->toBeTrue()
        ->and($output)->toContain('auditor@cuc.org')->toContain('treasurer.two@cuc.org')->toContain('assistant.treasurer@cuc.org')
        ->not->toMatch('/\d{1,3},\d{3}/')->not->toContain('Mukasa Samuel')->not->toContain('Nakato Sarah');

    // A second run stops before it writes anything.
    $count = DB::table('submissions')->count();
    expect(fn () => (new TreasuryDemoSeeder)->run())->toThrow(RuntimeException::class, 'has run on this database already')
        ->and(DB::table('submissions')->count())->toBe($count);
});
