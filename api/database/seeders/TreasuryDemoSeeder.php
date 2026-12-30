<?php

namespace Database\Seeders;

use App\Exceptions\AppException;
use App\Http\Controllers\Api\V1\SubmissionController;
use App\Http\Controllers\Api\V1\TreasuryController;
use App\Models\Attachment;
use App\Models\AuditedPeriod;
use App\Models\AuditFinding;
use App\Models\Church;
use App\Models\ChurchLocalFund;
use App\Models\Conference;
use App\Models\Form;
use App\Models\Period;
use App\Models\Posting;
use App\Models\Submission;
use App\Models\User;
use App\Services\ReportScope;
use App\Services\SignOffService;
use App\Services\Structure\StructureTimeline;
use App\Services\SubmissionService;
use App\Services\Treasury\AuditorAssignments;
use App\Services\Treasury\AuditWork;
use App\Services\Treasury\Givers;
use App\Services\Treasury\LocalFunds;
use App\Services\Treasury\SignOffRequirements;
use App\Services\Treasury\TreasuryRollups;
use App\Support\Access;
use App\Support\ConferenceClock;
use App\Support\CurrentConference;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Spatie\Permission\PermissionRegistrar;

/**
 * The treasury showcase for the owner's look at the system as each user (D104), run once after
 * DemoDataSeeder on a scratch copy. SCRATCH DATABASES ONLY: it refuses production, DB_URL and any
 * database whose name is not a scratch name (ProposedFormsSeeder's rule: that of
 * tools/e2e-enrol-second-step.php, with cuc_v3_testing_<suffix>). cuc_v3 and cuc_v3_demo are never touched.
 *
 * Everything is made through the system's own services, on the day it would have happened (the
 * clock is moved for each step and put back at the end), so totals, roll-ups, history, audit rows
 * and notices are what real use writes:
 * - the church of church.treasurer@cuc.org (Kireka) live from 1 October 2026, three approved local
 *   funds, 25 givers reused across the weeks, a weekly report for every Sabbath from 3 October to
 *   26 December: final up to 12 December (one returned and sent again), 19 December sent and
 *   waiting for the pastor, 26 December a draft of the assistant treasurer; a bank slip on each
 *   sent week;
 * - two more churches of the district live from 1 December, with treasurer.two@cuc.org posted as
 *   assistant treasurer to both (the church picker), weeks in each;
 * - auditor@cuc.org on the first church: October marked and approved by the Executive Treasurer,
 *   November marked and waiting, one finding on a November week settled first;
 * - the pastor's November monthly financial report and Q4 stewardship and church tithe reports as
 *   drafts (where the demo data has not sent them), so their roll-up figures come from the final
 *   weeks. church_monthly has no roll-up before 2027 (its quarterly version applies from 1 January).
 *
 * Not idempotent: a second run stops before it writes anything. Every new account's password is
 * demo123. It prints the accounts, their roles and churches; never an amount or a giver's name.
 */
class TreasuryDemoSeeder extends Seeder
{
    public const PASSWORD = DemoDataSeeder::PASSWORD;

    /** The scratch names ProposedFormsSeeder accepts: tools/e2e-enrol-second-step.php's, and cuc_v3_testing_<suffix>. */
    public const SCRATCH = ProposedFormsSeeder::SCRATCH;

    /** The latest local time a step is dated; the clock must have passed it. */
    public const LAST_STEP = '2026-12-28 16:00';

    public const LIVE_FROM = '2026-10-01';

    public const SECOND_LIVE_FROM = '2026-12-01';

    /** The Sabbaths of the first church, 3 October to 26 December 2026. */
    public const SABBATHS = ['2026-10-03', '2026-10-10', '2026-10-17', '2026-10-24', '2026-10-31', '2026-11-07', '2026-11-14',
        '2026-11-21', '2026-11-28', '2026-12-05', '2026-12-12', '2026-12-19', '2026-12-26'];

    /** The week returned by the pastor and sent again (History shows it). */
    public const RETURNED_WEEK = '2026-10-17';

    /** The week with a finding (November, settled before the month is marked). */
    public const FINDING_WEEK = '2026-11-14';

    private const LOCAL_FUNDS = ['Building Fund', 'Choir', 'Youth Camp'];

    /** @var list<array{0: string, 1: string}> name, gender */
    private const GIVERS_FIRST = [
        ['Mukasa Samuel', 'M'], ['Nakato Sarah', 'F'], ['Ssemwanga Peter', 'M'], ['Namubiru Grace', 'F'], ['Kigozi David', 'M'],
        ['Nansubuga Ruth', 'F'], ['Okello James', 'M'], ['Nakimuli Esther', 'F'], ['Mugerwa Joseph', 'M'], ['Babirye Florence', 'F'],
        ['Kiwanuka Daniel', 'M'], ['Nalwoga Harriet', 'F'], ['Sserunkuma Moses', 'M'], ['Namayanja Joy', 'F'], ['Kavuma Isaac', 'M'],
        ['Nabukeera Agnes', 'F'], ['Lubega Henry', 'M'], ['Nakiganda Irene', 'F'], ['Wasswa Emmanuel', 'M'], ['Namugerwa Lilian', 'F'],
        ['Kizito George', 'M'], ['Nabunya Proscovia', 'F'], ['Tumusiime Richard', 'M'], ['Atuhaire Judith', 'F'], ['Ssekandi John', 'M'],
    ];

    /** @var list<array{0: string, 1: string}> */
    private const GIVERS_SECOND = [
        ['Byaruhanga Fred', 'M'], ['Nampiima Dorothy', 'F'], ['Mawanda Charles', 'M'], ['Nakanwagi Susan', 'F'], ['Lutwama Wilson', 'M'],
        ['Nakazzi Beatrice', 'F'], ['Ssempala Kenneth', 'M'], ['Namono Alice', 'F'], ['Kasirye Thomas', 'M'], ['Nabirye Victoria', 'F'],
    ];

    /** @var list<array{0: string, 1: string}> */
    private const GIVERS_THIRD = [
        ['Mubiru Patrick', 'M'], ['Nakaweesi Norah', 'F'], ['Sserwadda Micheal', 'M'], ['Nanyonga Rebecca', 'F'],
        ['Kalibbala Ronald', 'M'], ['Nalubega Mary', 'F'], ['Kyeyune Abraham', 'M'], ['Namatovu Rose', 'F'],
    ];

    private int $conferenceId;

    private string $timezone;

    private Form $weekly;

    private Church $first;

    private Church $second;

    private Church $third;

    private User $treasurer;

    private User $secondTreasurer;

    private User $thirdTreasurer;

    private User $assistant;

    private User $treasurerTwo;

    private User $auditor;

    private User $pastor;

    private User $executiveTreasurer;

    private User $admin;

    /** @var array<string, array<int, int>> giver ids by church key and list index */
    private array $givers = ['first' => [], 'second' => [], 'third' => []];

    /** @var array<string, int> the last balance at the end of a week, by church key */
    private array $balances = [];

    /** @var array<string, Submission> the weeks by church key and Sabbath */
    private array $weeks = [];

    /** @var list<array{0: string, 1: int, 2: callable}> */
    private array $steps = [];

    /** @var list<string> */
    private array $notes = [];

    public function run(): void
    {
        $this->refuseOutsideScratch();
        $conference = Conference::query()->where('slug', 'cuc')->firstOrFail();
        $this->conferenceId = (int) $conference->id;
        $this->timezone = ConferenceClock::timezone($this->conferenceId);
        if (now()->lt(CarbonImmutable::parse(self::LAST_STEP, $this->timezone))) {
            throw new RuntimeException('TreasuryDemoSeeder: the data is dated up to '.self::LAST_STEP.'; run it on or after that day.');
        }

        $registrar = app(PermissionRegistrar::class);
        $team = $registrar->getPermissionsTeamId();
        $mutable = Carbon::getTestNow();
        $immutable = CarbonImmutable::getTestNow();
        $registrar->setPermissionsTeamId($this->conferenceId);
        try {
            app(CurrentConference::class)->within($this->conferenceId, function () {
                $this->findPeople();
                $this->plan();
                usort($this->steps, fn (array $a, array $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
                foreach ($this->steps as [$at, , $step]) {
                    $this->travel($at);
                    $step();
                }
            });
        } finally {
            Carbon::setTestNow($mutable);
            CarbonImmutable::setTestNow($immutable);
            $registrar->setPermissionsTeamId($team);
            StructureTimeline::forget();
        }

        app(CurrentConference::class)->within($this->conferenceId, fn () => $this->report());
    }

    // ---------------------------------------------------------------- guards

    private function refuseOutsideScratch(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('TreasuryDemoSeeder refused: APP_ENV is production.');
        }
        $url = (string) (getenv('DB_URL') ?: config('database.connections.'.config('database.default').'.url') ?? '');
        if ($url !== '') {
            throw new RuntimeException('TreasuryDemoSeeder refused: DB_URL is set. Name the scratch database with DB_DATABASE only.');
        }
        $database = (string) (DB::selectOne('SELECT DATABASE() AS name')->name ?? '');
        if (preg_match(self::SCRATCH, $database) !== 1) {
            throw new RuntimeException("TreasuryDemoSeeder refused: '{$database}' is not a scratch database (cuc_v3_pNshots, cuc_v3_e2e..., cuc_v3_testing).");
        }
    }

    private function refuseSecondRun(): void
    {
        $done = User::query()->whereIn('email', ['auditor@cuc.org', 'assistant.treasurer@cuc.org', 'treasurer.two@cuc.org'])->exists()
            || $this->first->treasury_live_from !== null
            || Submission::query()->where('form_id', $this->weekly->id)->where('church_id', $this->first->id)->exists();
        if ($done) {
            throw new RuntimeException('TreasuryDemoSeeder has run on this database already (the auditor, the assistant treasurer or the first church\'s weeks exist). Rebuild the scratch copy to run it again.');
        }
    }

    // ---------------------------------------------------------------- people and places

    private function findPeople(): void
    {
        $this->weekly = Form::query()->where('key', 'church_weekly')->firstOrFail();
        $this->treasurer = $this->existing('church.treasurer@cuc.org');
        $posting = Posting::query()->current()->where('user_id', $this->treasurer->id)->where('post_type', Posting::TYPE_CHURCH)
            ->where('position', Posting::CHURCH_TREASURER)->orderBy('id')->first()
            ?? throw new RuntimeException('TreasuryDemoSeeder: church.treasurer@cuc.org holds no church treasurer posting. Run DemoDataSeeder first.');
        $this->first = Church::query()->findOrFail($posting->church_id);
        $this->refuseSecondRun();
        $district = (int) $this->first->district_id;

        $pastorPosting = Posting::query()->activePastorate()->where('district_id', $district)->where('position', 'district_pastor')
            ->orderBy('id')->first() ?? throw new RuntimeException('TreasuryDemoSeeder: the district of the first church has no district pastor.');
        $this->pastor = User::query()->findOrFail($pastorPosting->user_id);
        $this->executiveTreasurer = $this->existing('treasurer@cuc.org');
        if (! $this->executiveTreasurer->hasRole(Access::EXECUTIVE_TREASURER)) {
            throw new RuntimeException('TreasuryDemoSeeder: treasurer@cuc.org is not the Executive Treasurer.');
        }
        $this->admin = User::query()->where('email', 'admin@cuc.org')->first()
            ?? User::query()->role(Access::IT_ADMIN)->orderBy('id')->first()
            ?? throw new RuntimeException('TreasuryDemoSeeder: no IT admin account.');

        // The next two churches of the district by name, each with its own treasurer.
        $listed = StructureTimeline::churchIds($district, ConferenceClock::today($this->conferenceId), $this->conferenceId);
        $others = Church::query()->whereIn('id', $listed)->whereKeyNot($this->first->id)->orderBy('name')->get()
            ->map(fn (Church $c) => [$c, $this->treasurerOf($c)])->filter(fn (array $pair) => $pair[1] !== null)->values();
        if ($others->count() < 2) {
            throw new RuntimeException('TreasuryDemoSeeder: the district needs two more churches with a treasurer.');
        }
        [$this->second, $this->secondTreasurer] = $others[0];
        [$this->third, $this->thirdTreasurer] = $others[1];
        foreach ([$this->first, $this->second, $this->third] as $church) {
            if (Posting::query()->current()->where('post_type', Posting::TYPE_CHURCH)->where('church_id', $church->id)
                ->where('position', Posting::ASSISTANT_TREASURER)->exists()) {
                throw new RuntimeException("TreasuryDemoSeeder: {$church->name} has an assistant treasurer already (one holder per seat).");
            }
        }
    }

    private function existing(string $email): User
    {
        return User::query()->where('email', $email)->where('conference_id', $this->conferenceId)->first()
            ?? throw new RuntimeException("TreasuryDemoSeeder: {$email} is missing. Run DatabaseSeeder, ChurchRegisterSeeder and DemoDataSeeder first.");
    }

    private function treasurerOf(Church $church): ?User
    {
        $posting = Posting::query()->current()->where('post_type', Posting::TYPE_CHURCH)->where('church_id', $church->id)
            ->where('position', Posting::CHURCH_TREASURER)->orderBy('id')->first();

        return $posting ? User::query()->find($posting->user_id) : null;
    }

    /** An approved account (as DemoDataSeeder makes them), approved by $decider when someone approves it. */
    private function account(string $name, string $email, string $role, ?User $decider): User
    {
        $user = User::query()->create([
            'conference_id' => $this->conferenceId, 'email' => $email, 'name' => $name, 'password' => self::PASSWORD,
            'status' => 'approved', 'policy_accepted_at' => now(),
            'decided_by' => $decider?->id, 'decided_at' => $decider ? now() : null,
        ]);
        $user->assignRole($role);

        return $user;
    }

    private function post(User $user, Church $church, string $position, string $from): void
    {
        Posting::query()->create([
            'conference_id' => $this->conferenceId, 'user_id' => $user->id, 'post_type' => Posting::TYPE_CHURCH,
            'church_id' => $church->id, 'district_id' => $church->district_id, 'position' => $position,
            'status' => 'active', 'starts_on' => $from,
        ]);
    }

    // ---------------------------------------------------------------- the plan

    private function plan(): void
    {
        // September: the accounts, the treasury start and the local funds.
        $this->at('2026-09-15 09:00', function () {
            $this->assistant = $this->account('Mrs. Agnes Nakalema', 'assistant.treasurer@cuc.org', Access::CHURCH_TREASURER, $this->pastor);
            $this->post($this->assistant, $this->first, Posting::ASSISTANT_TREASURER, '2026-09-15');
        });
        $this->at('2026-09-28 10:00', function () {
            TreasuryController::setLiveFrom($this->first, self::LIVE_FROM, (int) $this->admin->id);
            foreach (self::LOCAL_FUNDS as $label) {
                LocalFunds::propose($this->treasurer, $this->first, $label);
            }
        });
        $this->at('2026-09-29 09:30', function () {
            foreach (ChurchLocalFund::query()->where('church_id', $this->first->id)->where('status', ChurchLocalFund::PENDING)->orderBy('slot')->get() as $fund) {
                LocalFunds::decide($this->pastor, $fund, true, null);
            }
        });

        // The givers of the first church: most at the first week, some join later.
        $this->at('2026-10-04 09:30', fn () => $this->addGivers('first', $this->first, $this->treasurer, self::GIVERS_FIRST, 0, 18));
        $this->at('2026-10-18 09:30', fn () => $this->addGivers('first', $this->first, $this->treasurer, self::GIVERS_FIRST, 18, 22));
        $this->at('2026-11-08 09:30', fn () => $this->addGivers('first', $this->first, $this->treasurer, self::GIVERS_FIRST, 22, 25));

        // The first church's weeks.
        $receipt = 4101;
        foreach (self::SABBATHS as $index => $sabbath) {
            $plan = $this->weekPlan('first', $index, $sabbath, $receipt);
            $receipt += count($plan['rows']);
            $sunday = $this->day($sabbath, 1);
            $sender = $sabbath === '2026-12-12' || $sabbath === '2026-12-26' ? 'assistant' : 'treasurer';
            if ($sabbath === '2026-12-26') {
                // A draft in progress: the cash book only, the count not yet made.
                $this->at("{$sunday} 10:00", fn () => $this->saveWeek('first', $sabbath, $this->assistant, $plan, false));

                continue;
            }
            $this->at("{$sunday} 10:00", fn () => $this->saveWeek('first', $sabbath, $this->{$sender}, $plan, true));
            if ($sabbath === self::RETURNED_WEEK) {
                // The first count was short by one note; the pastor returns it and it is sent again.
                $this->at("{$sunday} 16:00", fn () => $this->send('first', $sabbath, $this->treasurer, ['declaration_vs_cash_book' => 'Counted twice; we will check the count again with the deacons.']));
                $this->at($this->day($sabbath, 2).' 11:30', fn () => $this->slip('first', $sabbath, $this->treasurer, $this->day($sabbath, 2), $plan));
                $this->at($this->day($sabbath, 2).' 17:00', fn () => $this->returnWeek('first', $sabbath, 'The cash count does not agree with the cash book. Please count the notes again and correct the declaration.'));
                $this->at($this->day($sabbath, 3).' 10:00', fn () => $this->correct('first', $sabbath, $plan));
                $this->at($this->day($sabbath, 3).' 10:30', fn () => $this->send('first', $sabbath, $this->treasurer));
                $this->at($this->day($sabbath, 4).' 09:00', fn () => $this->confirm('first', $sabbath));

                continue;
            }
            $notes = $plan['cheque'] !== null || $plan['foreign'] !== null
                ? ['declaration_vs_cash_book' => $plan['cheque'] !== null ? 'One giver paid by cheque; it is listed under the cheques.' : 'One giver gave in US dollars; they are listed under the other currencies.']
                : [];
            $this->at("{$sunday} 16:00", fn () => $this->send('first', $sabbath, $this->{$sender}, $notes));
            $this->at($this->day($sabbath, 2).' 11:30', fn () => $this->slip('first', $sabbath, $this->{$sender}, $this->day($sabbath, 2), $plan));
            if ($sabbath !== '2026-12-19') {
                $this->at($this->day($sabbath, 3).' 09:00', fn () => $this->confirm('first', $sabbath));
            }
        }

        // The auditor, October audited and approved.
        $this->at('2026-10-27 14:00', function () {
            $this->auditor = $this->account('Mr. Ronald Ssebuliba', 'auditor@cuc.org', Access::CHURCH_AUDITOR, null);
        });
        $this->at('2026-10-28 10:00', fn () => AuditorAssignments::assign($this->executiveTreasurer, [
            'user_id' => $this->auditor->id, 'church_id' => $this->first->id, 'starts_on' => '2026-10-01', 'ends_on' => '2027-01-31',
        ]));
        $this->at('2026-11-05 10:00', fn () => AuditWork::markPeriod($this->auditor, $this->first, $this->month('2026-10-01'), 'Receipts, cash book and bank slips checked.'));
        $this->at('2026-11-06 15:00', function () {
            $mark = AuditedPeriod::query()->where('church_id', $this->first->id)->where('period_id', $this->month('2026-10-01')->id)->firstOrFail();
            AuditWork::approvePeriod($this->executiveTreasurer, (int) $mark->id, 'Seen and agreed.');
        });

        // November: a finding on one week, settled, then the month marked and waiting.
        $this->at('2026-12-02 11:00', function () {
            AuditWork::raise($this->auditor, $this->weeks['first|'.self::FINDING_WEEK]->fresh(), [
                'path' => 'cash_book.2.fund_tithe',
                'note' => 'The receipt book copy of this receipt shows a smaller tithe than the cash book row. Please check.',
            ]);
        });
        $this->at('2026-12-03 10:00', fn () => AuditWork::answer($this->treasurer, $this->finding(), 'dispute',
            'The receipt book copy is smudged; the giver\'s envelope and the bank slip agree with the cash book.'));
        $this->at('2026-12-04 09:00', fn () => AuditWork::confirm($this->pastor, $this->finding(), 'Checked the envelope with the treasurer; the cash book is right.'));
        $this->at('2026-12-09 11:00', fn () => AuditWork::markPeriod($this->auditor, $this->first, $this->month('2026-11-01'), 'Receipts, cash book and bank slips checked; one finding settled.'));

        // The two other churches: live from December, treasurer.two posted to both.
        $this->at('2026-11-20 09:00', function () {
            $this->treasurerTwo = $this->account('Mr. Brian Kakooza', 'treasurer.two@cuc.org', Access::CHURCH_TREASURER, $this->pastor);
            $this->post($this->treasurerTwo, $this->second, Posting::ASSISTANT_TREASURER, '2026-11-20');
            $this->post($this->treasurerTwo, $this->third, Posting::ASSISTANT_TREASURER, '2026-11-20');
        });
        $this->at('2026-11-25 10:00', function () {
            TreasuryController::setLiveFrom($this->second, self::SECOND_LIVE_FROM, (int) $this->admin->id);
            TreasuryController::setLiveFrom($this->third, self::SECOND_LIVE_FROM, (int) $this->admin->id);
        });
        $this->at('2026-12-06 09:00', fn () => $this->addGivers('second', $this->second, $this->secondTreasurer, self::GIVERS_SECOND, 0, count(self::GIVERS_SECOND)));
        $this->at('2026-12-06 09:05', fn () => $this->addGivers('third', $this->third, $this->treasurerTwo, self::GIVERS_THIRD, 0, count(self::GIVERS_THIRD)));
        $receipts = ['second' => 1201, 'third' => 761];
        foreach (['2026-12-05', '2026-12-12', '2026-12-19'] as $index => $sabbath) {
            foreach (['second', 'third'] as $key) {
                $plan = $this->weekPlan($key, $index, $sabbath, $receipts[$key]);
                $receipts[$key] += count($plan['rows']);
                $sender = $key === 'third' || $sabbath === '2026-12-19' ? 'treasurerTwo' : 'secondTreasurer';
                $sunday = $this->day($sabbath, 1);
                if ($key === 'third' && $sabbath === '2026-12-19') {
                    $this->at("{$sunday} 18:00", fn () => $this->saveWeek($key, $sabbath, $this->treasurerTwo, $plan, false));

                    continue;
                }
                $this->at("{$sunday} 11:00", fn () => $this->saveWeek($key, $sabbath, $this->{$sender}, $plan, true));
                $this->at("{$sunday} 17:00", fn () => $this->send($key, $sabbath, $this->{$sender}));
                $this->at($this->day($sabbath, 2).' 14:00', fn () => $this->slip($key, $sabbath, $this->{$sender}, $this->day($sabbath, 2), $plan));
                if ($sabbath !== '2026-12-19') {
                    $this->at($this->day($sabbath, 3).' 10:00', fn () => $this->confirm($key, $sabbath));
                }
            }
        }

        // The pastor's roll-up reports for the first church's figures, as drafts.
        $this->at('2026-12-28 15:00', fn () => $this->rollupDraft('monthly_financial', 'monthly', '2026-11-01'));
        $this->at('2026-12-28 15:30', fn () => $this->rollupDraft('stewardship_q', 'quarterly', '2026-10-01'));
        $this->at('2026-12-28 16:00', fn () => $this->rollupDraft('church_tithe_q', 'quarterly', '2026-10-01'));
    }

    /** A step at a Kampala local time; steps run in time order (ties in the order planned). */
    private function at(string $local, callable $step): void
    {
        $this->steps[] = [CarbonImmutable::parse($local, $this->timezone)->utc()->format('Y-m-d H:i:s'), count($this->steps), $step];
    }

    private function travel(string $utc): void
    {
        $at = Carbon::parse($utc, 'UTC');
        Carbon::setTestNow($at);
        CarbonImmutable::setTestNow(CarbonImmutable::parse($utc, 'UTC'));
    }

    private function day(string $date, int $days): string
    {
        return CarbonImmutable::parse($date)->addDays($days)->toDateString();
    }

    private function month(string $start): Period
    {
        return Period::query()->where('cycle', 'monthly')->where('starts_on', $start)->firstOrFail();
    }

    private function finding(): AuditFinding
    {
        return AuditFinding::query()->where('submission_id', $this->weeks['first|'.self::FINDING_WEEK]->id)->latest('id')->firstOrFail();
    }

    /** @param list<array{0: string, 1: string}> $list */
    private function addGivers(string $key, Church $church, User $treasurer, array $list, int $from, int $to): void
    {
        $version = Givers::noticeVersion($this->conferenceId);
        for ($i = $from; $i < $to; $i++) {
            [$name, $gender] = $list[$i];
            $this->givers[$key][$i] = (int) Givers::create($treasurer, $church, [
                'name' => $name, 'gender' => $gender, 'notice_version' => $version, 'informed' => true, 'similar_seen' => true,
            ])->id;
        }
    }

    // ---------------------------------------------------------------- the weeks' figures

    /**
     * The figures of one week, decided before anything runs (a fixed seed per church and week),
     * in whole shillings: givers by list index with their receipt and funds, a cheque or foreign
     * notes on two weeks, a local payment on some.
     *
     * @return array{rows: list<array{giver: int, receipt: int, funds: array<string, int>}>, cheque: ?array, foreign: ?array, payment: int, opening: int, short: bool}
     */
    private function weekPlan(string $key, int $index, string $sabbath, int $receipt): array
    {
        mt_srand(crc32("{$key}|{$sabbath}"));
        $count = ['first' => 25, 'second' => count(self::GIVERS_SECOND), 'third' => count(self::GIVERS_THIRD)][$key];
        $joined = $key !== 'first' ? $count : ($sabbath < '2026-10-17' ? 18 : ($sabbath < '2026-11-07' ? 22 : 25));
        $regular = $key === 'first' ? 10 : 4;
        $scale = $key === 'first' ? 1 : 2;
        $tithes = [250000, 180000, 120000, 90000, 300000, 60000, 150000, 75000, 45000, 200000];
        $pick = fn (int $lo, int $hi, int $step) => $step * mt_rand(intdiv($lo, $step), intdiv($hi, $step));

        $rows = [];
        for ($g = 0; $g < $joined; $g++) {
            if ($g >= $regular && mt_rand(1, 100) > 55) {
                continue;
            }
            $funds = [];
            if ($g < $regular) {
                $funds['fund_tithe'] = intdiv($tithes[$g % 10] + $pick(0, 40000, 5000), $scale * 1000) * 1000;
            } elseif (mt_rand(1, 100) <= 60) {
                $funds['fund_tithe'] = $pick(20000, 100000, 10000);
            }
            $chance = fn (int $pct) => mt_rand(1, 100) <= $pct;
            if ($chance(70)) {
                $funds['fund_sabbath_school'] = $pick(2000, 10000, 1000);
            }
            if ($chance(8)) {
                $funds['fund_birthday_thanks'] = $pick(5000, 20000, 1000);
            }
            if ($chance(30)) {
                $funds['fund_divine_offering'] = $pick(2000, 10000, 1000);
            }
            if ($chance(10)) {
                $funds['fund_camp_meeting_offering'] = $pick(10000, 50000, 5000);
            }
            if ($chance(60)) {
                $funds['fund_local_offering'] = $pick(1000, 10000, 1000);
            }
            if ($key === 'first') {
                if ($chance(20)) {
                    $funds['local_1'] = $pick(20000, 200000, 10000);
                }
                if ($chance(10)) {
                    $funds['local_2'] = $pick(5000, 20000, 5000);
                }
                if ($sabbath >= '2026-11-14' && $chance(25)) {
                    $funds['local_3'] = $pick(10000, 50000, 5000);
                }
            }
            foreach (['fund_prime_radio' => [5, 5000, 20000], 'fund_hope_channel' => [4, 5000, 20000], 'fund_adra' => [4, 10000, 30000],
                'fund_kireka_hospital' => [3, 10000, 50000], 'fund_cuc_media_center' => [3, 5000, 20000], 'fund_gc_session' => [2, 10000, 20000]] as $column => [$pct, $lo, $hi]) {
                if ($chance($pct)) {
                    $funds[$column] = $pick($lo, $hi, 5000);
                }
            }
            if ($sabbath === '2026-12-26' && $chance(60)) {
                $funds['fund_thirteenth_sabbath'] = $pick(5000, 30000, 5000);
            }
            if ($funds === []) {
                $funds['fund_sabbath_school'] = 5000;
            }
            $rows[] = ['giver' => $g, 'receipt' => 0, 'funds' => $funds];
        }
        // The receipts follow the order of the book, one per giver.
        foreach ($rows as $i => $row) {
            $rows[$i]['receipt'] = $receipt + $i;
        }

        $cheque = null;
        $foreign = null;
        if ($key === 'first' && $sabbath === '2026-11-07') {
            // One giver's tithe by cheque, in the cash book and under the cheques, not in the count.
            $rows[4]['funds']['fund_tithe'] = 1200000;
            $cheque = ['row' => 4, 'reference' => 'CHQ 004512', 'amount' => 1200000];
        }
        if ($key === 'first' && $sabbath === '2026-12-05') {
            // A visitor's tithe in US dollars: in the cash book in shillings, under the other currencies.
            $rows[9]['funds']['fund_tithe'] = 370000;
            $foreign = ['row' => 9, 'currency' => 'USD', 'denomination' => '50', 'qty' => 2, 'amount' => '100', 'amount_ugx' => 370000];
        }
        $payments = $key === 'first' ? [1 => 85000, 4 => 60000, 8 => 400000, 10 => 250000] : [1 => 40000];

        return [
            'rows' => $rows, 'cheque' => $cheque, 'foreign' => $foreign, 'payment' => $payments[$index] ?? 0,
            'opening' => ['first' => 1250000, 'second' => 480000, 'third' => 230000][$key],
            'short' => $key === 'first' && $sabbath === self::RETURNED_WEEK,
        ];
    }

    /** Whole shillings of the week counted in notes and coins: the cash book less the cheque and the foreign notes. */
    private function cashTotal(array $plan): int
    {
        $total = 0;
        foreach ($plan['rows'] as $row) {
            $total += array_sum($row['funds']);
        }

        return $total - (int) ($plan['cheque']['amount'] ?? 0) - (int) ($plan['foreign']['amount_ugx'] ?? 0);
    }

    /** The count by denomination (largest first), with one note fewer when the first count was short. */
    private function cashCount(array $draftRows, int $total, bool $short): array
    {
        $rows = [];
        $left = $total;
        foreach ($draftRows as $row) {
            $value = $this->whole($row['denomination'] ?? 0);
            $qty = $value > 0 ? intdiv($left, $value) : 0;
            $left -= $qty * $value;
            $rows[] = [...$row, 'qty' => $qty];
        }
        if ($left !== 0) {
            throw new RuntimeException('TreasuryDemoSeeder: a week\'s cash does not break into the denominations.');
        }
        if ($short) {
            foreach ($rows as $i => $row) {
                if ($row['qty'] > 0 && $this->whole($row['denomination']) <= 10000) {
                    $rows[$i]['qty']--;
                    break;
                }
            }
        }

        return $rows;
    }

    /** A whole number from a stored answer (an integer, or a decimal string with no fraction). */
    private function whole(mixed $value): int
    {
        $text = is_string($value) ? trim($value) : (string) $value;
        if (preg_match('/^(-?\d+)(\.0+)?$/', $text, $m) !== 1) {
            throw new RuntimeException('TreasuryDemoSeeder: a stored figure is not a whole number of shillings.');
        }

        return (int) $m[1];
    }

    // ---------------------------------------------------------------- the weeks' steps

    private function period(string $sabbath): Period
    {
        return Period::query()->where('cycle', 'weekly')->where('ends_on', $sabbath)->firstOrFail();
    }

    private function church(string $key): Church
    {
        return ['first' => $this->first, 'second' => $this->second, 'third' => $this->third][$key];
    }

    /** Draft and save a week as its filler would: the cash book, then (when complete) the count and the breakdown. */
    private function saveWeek(string $key, string $sabbath, User $user, array $plan, bool $complete): void
    {
        $church = $this->church($key);
        $draft = SubmissionService::draft($user, $this->weekly, $this->period($sabbath), (int) $church->id);
        $this->mayFill($user, $draft);
        $rows = [];
        foreach ($plan['rows'] as $row) {
            $rows[] = ['giver' => ['giver_id' => $this->givers[$key][$row['giver']]], 'receipt_no' => $row['receipt'], ...$row['funds']];
        }
        $answers = [
            'cash_book' => $rows,
            'statement' => ['brought_forward' => $this->balances[$key] ?? $plan['opening'], 'less_payment' => $plan['payment'] ?: null],
        ];
        if ($complete) {
            $denominations = array_values(array_filter((array) ($draft->answers['cash'] ?? []), fn ($r, $k) => is_array($r) && ! str_starts_with((string) $k, '_'), ARRAY_FILTER_USE_BOTH));
            $answers['cash'] = $this->cashCount($denominations, $this->cashTotal($plan), $plan['short']);
            $answers['other_currencies'] = $plan['foreign'] === null ? [] : [array_diff_key($plan['foreign'], ['row' => 1])];
            $answers['cheques'] = $plan['cheque'] === null ? [] : [['kind' => 'cheque', 'reference' => $plan['cheque']['reference'], 'amount' => $plan['cheque']['amount']]];
            // Everything taken in is banked: the notes and coins, the cheque and the foreign notes.
            $answers['decl_totals'] = ['total_bankings' => $this->cashTotal($plan) + (int) ($plan['cheque']['amount'] ?? 0) + (int) ($plan['foreign']['amount_ugx'] ?? 0)];
        }
        $saved = SubmissionService::saveDraft($draft, $answers, [], $user);
        if ($complete) {
            // The second save: the breakdown of the balance and what was remitted, read from the figures the first save worked out.
            $stored = (array) $saved->answers;
            $balance = $this->whole($stored['statement']['balance_end'] ?? 0);
            $remitted = $this->whole($stored['remitted']['total_remitted'] ?? 0);
            $inHand = min($balance, 100000);
            $stored['statement']['cash_in_hand'] = $inHand;
            $stored['statement']['cash_at_bank'] = $balance - $inHand;
            $stored['funds_remitted'] = [...(array) ($stored['funds_remitted'] ?? []),
                'bankslips_cash' => $remitted - (int) ($plan['cheque']['amount'] ?? 0),
                'bankslips_cheques' => (int) ($plan['cheque']['amount'] ?? 0) ?: null];
            $saved = SubmissionService::saveDraft($saved->fresh(), $stored, [], $user);
            $this->balances[$key] = $balance;
        }
        $this->weeks["{$key}|{$sabbath}"] = $saved;
    }

    private function mayFill(User $user, Submission $submission): void
    {
        if (! ReportScope::canFillSubmission($user->fresh(), $submission->fresh())) {
            throw new RuntimeException("TreasuryDemoSeeder: {$user->email} may not fill a week of {$this->church((string) $this->keyOf($submission))->name}.");
        }
    }

    private function keyOf(Submission $submission): string
    {
        return match ((int) $submission->church_id) {
            (int) $this->first->id => 'first', (int) $this->second->id => 'second', default => 'third',
        };
    }

    /** Send as the app does: the checks run, every warning acknowledged (with the note given). */
    private function send(string $key, string $sabbath, User $user, array $notes = []): void
    {
        $submission = $this->weeks["{$key}|{$sabbath}"]->fresh();
        $this->mayFill($user, $submission);
        $violations = SubmissionService::preview($submission)['violations'] ?? [];
        $errors = array_filter($violations, fn ($v) => ($v['severity'] ?? null) === 'error');
        if ($errors !== []) {
            throw new RuntimeException('TreasuryDemoSeeder: a week fails a check ('.implode(', ', array_column($errors, 'id')).').');
        }
        $warnings = array_values(array_column(array_filter($violations, fn ($v) => ($v['severity'] ?? null) === 'warning'), 'id'));
        $this->weeks["{$key}|{$sabbath}"] = SubmissionService::submit($submission, $user, $warnings, $notes);
    }

    /** A deposit slip (a small generated picture), with its banking date and amount, as the slip upload stores it. */
    private function slip(string $key, string $sabbath, User $user, string $bankingDate, array $plan): void
    {
        $submission = $this->weeks["{$key}|{$sabbath}"]->fresh();
        $this->mayFill($user, $submission);
        $fields = SignOffRequirements::slipFields((array) $submission->formVersion->definition);
        if ($fields === [] || $submission->finalised_at !== null || SignOffRequirements::auditedPeriod($submission) !== null) {
            throw new RuntimeException('TreasuryDemoSeeder: a slip cannot be added to this week.');
        }
        $content = $this->slipPicture($this->church($key)->name, $bankingDate);
        $path = 'attachments/'.$submission->id.'/'.Str::uuid().'.png';
        Storage::put($path, $content);
        Attachment::query()->create([
            'submission_id' => $submission->id, 'field_key' => $fields[0], 'path' => $path, 'mime' => 'image/png',
            'size' => strlen($content), 'checksum' => hash('sha256', $content), 'uploaded_by' => $user->id,
            'banking_date' => $bankingDate,
            'amount' => (string) ($this->cashTotal($plan) + (int) ($plan['cheque']['amount'] ?? 0) + (int) ($plan['foreign']['amount_ugx'] ?? 0)),
            'currency_code' => TreasuryRollups::currency($this->conferenceId),
        ]);
    }

    private function slipPicture(string $church, string $date): string
    {
        if (! function_exists('imagecreatetruecolor')) {
            // A plain 1x1 white picture where GD is missing.
            return (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVR4nGP4//8/AAX+Av4N70a4AAAAAElFTkSuQmCC');
        }
        $image = imagecreatetruecolor(360, 180);
        $white = imagecolorallocate($image, 255, 255, 255);
        $ink = imagecolorallocate($image, 30, 60, 120);
        imagefilledrectangle($image, 0, 0, 359, 179, $white);
        imagerectangle($image, 4, 4, 355, 175, $ink);
        imagestring($image, 5, 16, 20, 'BANK DEPOSIT SLIP (DEMO)', $ink);
        imagestring($image, 3, 16, 60, Str::limit(Str::ascii($church), 44, ''), $ink);
        imagestring($image, 3, 16, 90, 'Banked on '.$date, $ink);
        imagestring($image, 2, 16, 140, 'Demonstration copy, not a real slip', $ink);
        ob_start();
        imagepng($image);
        $png = (string) ob_get_clean();
        imagedestroy($image);

        return $png;
    }

    private function confirm(string $key, string $sabbath): void
    {
        $this->weeks["{$key}|{$sabbath}"] = SignOffService::pastorSignOff($this->weeks["{$key}|{$sabbath}"]->fresh(), $this->pastor->fresh());
    }

    private function returnWeek(string $key, string $sabbath, string $note): void
    {
        $submission = $this->weeks["{$key}|{$sabbath}"]->fresh();
        if (! SubmissionController::mayReturn($this->pastor->fresh(), $submission)) {
            throw new RuntimeException('TreasuryDemoSeeder: the pastor may not return this week.');
        }
        $this->weeks["{$key}|{$sabbath}"] = SubmissionService::returnToAuthor($submission, $this->pastor, $note);
    }

    /** The treasurer counts again: the declaration now matches the cash book. */
    private function correct(string $key, string $sabbath, array $plan): void
    {
        $submission = $this->weeks["{$key}|{$sabbath}"]->fresh();
        $this->mayFill($this->treasurer, $submission);
        $stored = (array) $submission->answers;
        $denominations = array_values(array_filter((array) ($stored['cash'] ?? []), fn ($r, $k) => is_array($r) && ! str_starts_with((string) $k, '_'), ARRAY_FILTER_USE_BOTH));
        $stored['cash'] = $this->cashCount($denominations, $this->cashTotal($plan), false);
        $this->weeks["{$key}|{$sabbath}"] = SubmissionService::saveDraft($submission, $stored, [], $this->treasurer);
    }

    /** The pastor's district report as a draft; its roll-up figures are filled from the final weeks at the save. */
    private function rollupDraft(string $formKey, string $cycle, string $start): void
    {
        $form = Form::query()->where('key', $formKey)->first();
        $period = Period::query()->where('cycle', $cycle)->where('starts_on', $start)->first();
        if ($form === null || $period === null || $form->versionForPeriod($period) === null) {
            $this->notes[] = "{$formKey}: no version governs {$start}; no draft made.";

            return;
        }
        try {
            $draft = SubmissionService::draft($this->pastor, $form, $period);
        } catch (AppException $e) {
            $this->notes[] = "{$formKey} {$period->label}: no draft made ({$e->getMessage()}).";

            return;
        }
        if ($draft->status === 'submitted') {
            $this->notes[] = "{$formKey} {$period->label}: already sent by the demo data; its figures stay as sent.";

            return;
        }
        SubmissionService::saveDraft($draft, (array) ($draft->answers ?? []), [], $this->pastor);
        $this->notes[] = "{$formKey} {$period->label}: a draft of {$this->pastor->email} with the roll-up figures filled.";
    }

    // ---------------------------------------------------------------- the account list

    private function report(): void
    {
        if ($this->command === null) {
            return;
        }
        $people = [
            [$this->treasurer, 'church treasurer'], [$this->assistant, 'assistant treasurer (new)'],
            [$this->secondTreasurer, 'church treasurer'], [$this->treasurerTwo, 'assistant treasurer of two churches (new)'],
            [$this->thirdTreasurer, 'church treasurer'], [$this->auditor, 'church auditor (new)'],
            [$this->pastor, 'district pastor'], [$this->executiveTreasurer, 'Executive Treasurer'], [$this->admin, 'IT admin'],
        ];
        $rows = [];
        foreach ($people as [$user, $what]) {
            $churches = Church::query()->whereIn('id', Posting::query()->where('user_id', $user->id)->where('post_type', Posting::TYPE_CHURCH)->pluck('church_id'))
                ->orderBy('name')->pluck('name')->implode(', ');
            if ($user->is($this->auditor)) {
                $churches = $this->first->name.' (assigned)';
            }
            $rows[] = [$user->email, $user->name, $what, $churches];
        }
        $this->command->info('Treasury demo seeded. New accounts use the password '.self::PASSWORD.'; give them the second step with tools/e2e-enrol-second-step.php.');
        $this->command->table(['Email', 'Name', 'Role', 'Churches'], $rows);
        foreach ($this->notes as $note) {
            $this->command->line(' - '.$note);
        }
    }
}
