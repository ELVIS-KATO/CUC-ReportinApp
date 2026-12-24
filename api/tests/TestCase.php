<?php

namespace Tests;

use App\Models\Conference;
use App\Models\Department;
use App\Models\District;
use App\Models\Form;
use App\Models\FormVersion;
use App\Models\OfficerAssistant;
use App\Models\Period;
use App\Models\Posting;
use App\Models\User;
use App\Services\PeriodService;
use App\Services\ReportingRules;
use App\Services\Structure\StructureTimeline;
use App\Support\Access;
use App\Support\ConferenceClock;
use App\Support\CurrentConference;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Env;
use Spatie\Permission\PermissionRegistrar;

abstract class TestCase extends BaseTestCase
{
    /** With RefreshDatabase the seed runs once, after the migrations; each test then rolls back its own changes. */
    protected $seed = true;

    /**
     * The suite runs on a fixed date (D55: it must pass on any day for 20 years). Every test, and the
     * one-off seed, starts at this instant in conference time; a test that needs another date
     * travels there itself (`$this->travelTo(...)`), and `travelBack()` returns here, not to the
     * real date. Env CUC_TEST_NOW (e.g. "2027-03-15" or "2031-06-15 08:30") moves the instant to
     * prove the suite does not depend on it.
     */
    public const SUITE_NOW = '2026-11-15 10:00:00';

    /** The timezone SUITE_NOW is read in: the seeded conference's (setting calendar.timezone). */
    public const SUITE_TIMEZONE = 'Africa/Kampala';

    /** The instant every test starts at, in UTC like the app's timestamps. */
    public static function suiteNow(): CarbonImmutable
    {
        $override = Env::get('CUC_TEST_NOW');
        $at = is_string($override) && trim($override) !== '' ? trim($override) : self::SUITE_NOW;

        return CarbonImmutable::parse($at, self::SUITE_TIMEZONE)->utc();
    }

    protected function setUp(): void
    {
        // Before the application boots, so the seed (published versions, governing form shape,
        // policy rows) also runs on the suite's date.
        $this->travelTo(self::suiteNow());

        parent::setUp();
    }

    /**
     * A day under the 2026 rules, for tests pinned with onDate(): church_monthly is still monthly
     * (its quarterly version applies from 2027-01-01, D70) and a quarterly report may be sent once
     * the months are in ("monthlies first"; from Q1 2027 only after the quarter ends).
     */
    public const BEFORE_2027 = '2026-11-15 10:00:00';

    /**
     * Pin a test to a day in conference time, as if the suite had been seeded then: travel to $at,
     * create that year's and the next year's periods if missing, date the seeded form versions no
     * later than that day and let every form follow the version that governs it. For tests that
     * assert the behaviour of a given date (the 2026 rules, the 2027 switch), so they hold whatever
     * the suite's date. Call it first, before the test makes users, churches or reports.
     */
    protected function onDate(string $at): void
    {
        $this->travelTo(CarbonImmutable::parse($at, self::SUITE_TIMEZONE)->utc());
        $conference = $this->cuc();
        $year = ConferenceClock::now($conference->id)->year;
        app(CurrentConference::class)->within($conference->id, function () use ($conference, $year) {
            $months = Period::query()->where('cycle', 'monthly')->whereIn('year', [$year, $year + 1])->count();
            if ($months < 24) {
                PeriodService::generate($conference->id);
            }
            FormVersion::query()->where('published_at', '>', now())->update(['published_at' => now()]);
            Form::query()->get()->each->syncGoverningShape();
        });
        StructureTimeline::forget();
        app()->forgetInstance(ReportingRules::class);
    }

    /** Back to the suite's fixed instant, never to the real date. */
    public function travelBack()
    {
        $this->travelTo(self::suiteNow());

        return now();
    }

    protected function cuc(): Conference
    {
        return Conference::query()->where('slug', 'cuc')->firstOrFail();
    }

    protected function district(string $name, ?string $zoneCode = null): District
    {
        return District::withoutGlobalScope('conference')
            ->where('name', $name)
            ->when($zoneCode, fn ($q) => $q->whereHas('zone', fn ($z) => $z->withoutGlobalScope('conference')->where('code', $zoneCode)))
            ->firstOrFail();
    }

    /** An approved CUC user with one role, optionally posted (active) to a district. */
    protected function makeUser(string $role, ?District $district = null, string $position = 'district_pastor', array $attributes = []): User
    {
        $conference = $this->cuc();
        $user = User::factory()->create(['conference_id' => $conference->id, ...$attributes]);

        $registrar = app(PermissionRegistrar::class);
        $registrar->setPermissionsTeamId($conference->id);
        $user->assignRole($role);
        $registrar->setPermissionsTeamId(null);

        if ($district) {
            app(CurrentConference::class)->within($conference->id, fn () => Posting::query()->create([
                'user_id' => $user->id, 'post_type' => Posting::TYPE_DISTRICT, 'district_id' => $district->id, 'position' => $position,
                'status' => 'active', 'starts_on' => now()->subDay()->toDateString(),
            ]));
        }
        // Officers receive reports through their office (D27, D40): post them there, like production.
        if (in_array($role, Access::OFFICERS, true)) {
            $this->postToUnit($user, $role, 'holder');
        }
        // An assistant role grants nothing without a seat (fail closed): seat them, like
        // /admin/assistants does, under a stand-in officer with the default role grant.
        if ($role === Access::OFFICER_ASSISTANT) {
            OfficerAssistant::withoutGlobalScope('conference')->create([
                'conference_id' => $conference->id, 'assistant_user_id' => $user->id,
                'officer_user_id' => User::factory()->create(['conference_id' => $conference->id])->id, 'permissions' => null,
            ]);
        }

        return $user;
    }

    /** A current unit posting (department or office) for the user. */
    public function postToUnit(User $user, string $unitKey, string $position = 'director'): Posting
    {
        $conference = $this->cuc();

        return app(CurrentConference::class)->within($conference->id, fn () => Posting::query()->create([
            'user_id' => $user->id, 'post_type' => Posting::TYPE_UNIT, 'position' => $position,
            'department_id' => Department::query()->where('key', $unitKey)->value('id'),
            'status' => 'active', 'starts_on' => now()->subDay()->toDateString(),
        ]));
    }

    /** A current zone posting for the user. */
    public function postToZone(User $user, int $zoneId): Posting
    {
        return app(CurrentConference::class)->within($this->cuc()->id, fn () => Posting::query()->create([
            'user_id' => $user->id, 'post_type' => Posting::TYPE_ZONE, 'position' => Posting::ZONE_LEADER,
            'zone_id' => $zoneId, 'status' => 'active', 'starts_on' => now()->subDay()->toDateString(),
        ]));
    }

    /** @return array<string, string> */
    protected function tokenHeaders(User $user): array
    {
        return ['Authorization' => 'Bearer '.$user->createToken('test')->plainTextToken, 'Accept' => 'application/json'];
    }
}
