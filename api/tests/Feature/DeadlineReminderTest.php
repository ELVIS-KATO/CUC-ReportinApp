<?php

use App\Models\AppNotification;
use App\Models\District;
use App\Models\Form;
use App\Models\Period;
use App\Models\ReportingPolicy;
use App\Models\Submission;
use App\Models\User;
use App\Support\CurrentConference;
use Illuminate\Support\Carbon;

/** A period whose due date sits exactly $offsetDays from today (negative = past), unique year/number. */
function drPeriod(string $cycle, int $offsetDays, int $number): Period
{
    $today = Carbon::now('Africa/Kampala')->startOfDay();
    $due = $today->copy()->addDays($offsetDays);

    return Period::query()->create([
        'cycle' => $cycle, 'year' => 2090 + $number, 'number' => $number,
        'starts_on' => $due->copy()->subDays(40)->toDateString(),
        'ends_on' => $due->copy()->subDays(5)->toDateString(),
        'due_on' => $due->toDateString(),
        'label' => "Test {$cycle} {$number}",
    ]);
}

function drKey(Form $form, Period $period, string $type, int $id): string
{
    return "autoremind:{$form->key}:{$period->id}:{$type}:{$id}:".Carbon::now('Africa/Kampala')->toDateString();
}

function drReminders(User $user, string $key): int
{
    return AppNotification::query()->where('user_id', $user->id)->where('type', 'report_reminder')
        ->where('data->key', $key)->count();
}

function drZoneLeader(User $user, District $district): void
{
    test()->postToZone($user, $district->zone_id);
}

test('a district missing a monthly report due in exactly 7 days is reminded once per day', function () {
    $district = $this->district('Makerere');
    $masaka = $this->district('Masaka');
    $pastor = $this->makeUser('district_pastor', $district);
    $outsider = $this->makeUser('district_pastor', $masaka);

    $period = app(CurrentConference::class)->within($district->conference_id, fn () => drPeriod('monthly', 7, 1));

    $this->artisan('reports:notify-reminders')->assertSuccessful();
    $form = Form::withoutGlobalScope('conference')->where('key', 'district_monthly')->firstOrFail();
    $key = drKey($form, $period, 'district', $district->id);

    expect(drReminders($pastor, $key))->toBe(1);
    // The other district owes the same report — its pastor is reminded under his own subject key.
    $outsiderKey = drKey($form, $period, 'district', $masaka->id);
    expect(drReminders($outsider, $outsiderKey))->toBe(1);
    expect(drReminders($outsider, $key))->toBe(0);

    // Second run the same day is a no-op.
    $before = AppNotification::count();
    $this->artisan('reports:notify-reminders')->assertSuccessful();
    expect(AppNotification::count())->toBe($before);
});

test('reminders fire every day inside the default window and not outside it', function () {
    $district = $this->district('Makerere');
    $pastor = $this->makeUser('district_pastor', $district);

    // Default window (ReportingRules::DEFAULTS): 7 days before the due date to 5 days after, daily.
    [$in6, $out8, $out6After] = app(CurrentConference::class)->within($district->conference_id, fn () => [
        drPeriod('monthly', 6, 2),
        drPeriod('monthly', 8, 3),
        drPeriod('monthly', -6, 10),
    ]);

    $this->artisan('reports:notify-reminders')->assertSuccessful();
    $reminders = fn (Period $period) => AppNotification::query()->where('user_id', $pastor->id)
        ->where('type', 'report_reminder')->where('data->period_id', $period->id)->count();
    expect($reminders($in6))->toBeGreaterThan(0)
        ->and($reminders($out8))->toBe(0)
        ->and($reminders($out6After))->toBe(0);
});

test('a district with a submitted report gets no reminder', function () {
    $district = $this->district('Makerere');
    $pastor = $this->makeUser('district_pastor', $district);

    $masaka = $this->district('Masaka');
    $draftPastor = $this->makeUser('district_pastor', $masaka);

    [$period, $form] = app(CurrentConference::class)->within($district->conference_id, function () use ($district, $masaka, $pastor) {
        $period = drPeriod('monthly', 7, 4);
        $form = Form::query()->where('key', 'district_monthly')->firstOrFail();
        Submission::query()->create([
            'form_id' => $form->id, 'form_version_id' => $form->current_version_id, 'period_id' => $period->id,
            'subject_type' => 'district', 'district_id' => $district->id,
            'status' => 'submitted', 'answers' => [], 'submitted_by' => $pastor->id, 'submitted_at' => now(),
        ]);
        // A mere draft does not count as submitted.
        Submission::query()->create([
            'form_id' => $form->id, 'form_version_id' => $form->current_version_id, 'period_id' => $period->id,
            'subject_type' => 'district', 'district_id' => $masaka->id,
            'status' => 'draft', 'answers' => [],
        ]);

        return [$period, $form];
    });

    $this->artisan('reports:notify-reminders')->assertSuccessful();
    expect(drReminders($pastor, drKey($form, $period, 'district', $district->id)))->toBe(0);
    expect(drReminders($draftPastor, drKey($form, $period, 'district', $masaka->id)))->toBe(1);
});

test('post-deadline reminder fires 5 days after due and does not collide with the overdue sweep', function () {
    $district = $this->district('Makerere');
    $pastor = $this->makeUser('district_pastor', $district);

    $period = app(CurrentConference::class)->within($district->conference_id, fn () => drPeriod('monthly', -5, 5));

    $this->artisan('reports:notify-reminders')->assertSuccessful();
    $this->artisan('reports:notify-overdue')->assertSuccessful();

    $form = Form::withoutGlobalScope('conference')->where('key', 'district_monthly')->firstOrFail();
    expect(drReminders($pastor, drKey($form, $period, 'district', $district->id)))->toBe(1);
    // The overdue sweep independently notifies about the same form+period+subject.
    $overdueKey = "overdue:{$form->key}:{$period->id}:district:{$district->id}";
    expect(AppNotification::query()->where('user_id', $pastor->id)->where('type', 'report_overdue')
        ->where('data->key', $overdueKey)->count())->toBe(1);
});

test('a stored reminders policy replaces the default window', function () {
    $district = $this->district('Makerere');
    $pastor = $this->makeUser('district_pastor', $district);

    app(CurrentConference::class)->within($district->conference_id, function () {
        // Effective long before the crafted periods start, so it governs them (D33).
        ReportingPolicy::query()->create([
            'scope' => 'cycle', 'cycle' => 'monthly', 'key' => 'reminders', 'effective_from' => '2001-01-01',
            'value' => ['start_days_before' => 3, 'every_days' => 1, 'continue_days_after' => 0, 'weekdays' => null],
        ]);
        drPeriod('monthly', 7, 6);   // inside the default window only — must NOT fire anymore
        drPeriod('monthly', 3, 7);   // first day of the stored window — must fire
        drPeriod('monthly', -5, 8);  // after the due date — the stored window stops on it
    });

    $this->artisan('reports:notify-reminders')->assertSuccessful();
    $form = Form::withoutGlobalScope('conference')->where('key', 'district_monthly')->firstOrFail();

    // Number collides with real month numbers — the crafted rows carry unique far-future years.
    $p7 = Period::withoutGlobalScope('conference')->where('year', 2096)->where('cycle', 'monthly')->firstOrFail();
    $p3 = Period::withoutGlobalScope('conference')->where('year', 2097)->where('cycle', 'monthly')->firstOrFail();
    $p5 = Period::withoutGlobalScope('conference')->where('year', 2098)->where('cycle', 'monthly')->firstOrFail();
    expect(drReminders($pastor, drKey($form, $p7, 'district', $district->id)))->toBe(0);
    expect(drReminders($pastor, drKey($form, $p3, 'district', $district->id)))->toBe(1);
    expect(drReminders($pastor, drKey($form, $p5, 'district', $district->id)))->toBe(0);
});

test('zone-level forms remind the zone leader, not district pastors', function () {
    $district = $this->district('Makerere');
    $pastor = $this->makeUser('district_pastor', $district);
    $zoneLeader = $this->makeUser('zone_leader', $district, 'zone_leader');
    drZoneLeader($zoneLeader, $district);

    $period = app(CurrentConference::class)->within($district->conference_id, fn () => drPeriod('quarterly', 7, 9));

    $this->artisan('reports:notify-reminders')->assertSuccessful();

    $form = Form::withoutGlobalScope('conference')->where('key', 'womens_ministries_q')->firstOrFail();
    expect($form->subject_level)->toBe('zone');
    expect(drReminders($zoneLeader, drKey($form, $period, 'zone', $district->zone_id)))->toBe(1);
    // The pastor is reminded about the district-level quarterly forms sharing this period,
    // but never about the zone-level one — that report is the zone leader's job.
    expect(AppNotification::query()->where('user_id', $pastor->id)->where('type', 'report_reminder')
        ->where('data->form', 'womens_ministries_q')->where('data->period_id', $period->id)->count())->toBe(0);
});

test('dueOn is anchored in Africa/Kampala so end-of-day lateness follows Kampala time', function () {
    $form = Form::withoutGlobalScope('conference')->where('key', 'district_monthly')->firstOrFail();
    $period = new Period(['due_on' => '2024-10-05', 'ends_on' => '2024-09-30']);

    $due = $form->dueOn($period);
    expect($due->timezoneName)->toBe('Africa/Kampala');
    expect($due->toDateString())->toBe('2024-10-05');

    try {
        // 22:30 UTC on the 5th is already 01:30 on the 6th in Kampala — the deadline has passed
        // even though the UTC calendar still shows the 5th.
        Carbon::setTestNow(Carbon::parse('2024-10-05 22:30:00', 'UTC'));
        expect($form->dueOn($period)->endOfDay()->isPast())->toBeTrue();

        // 20:00 UTC on the 5th is 23:00 in Kampala — the 5th has not ended yet.
        Carbon::setTestNow(Carbon::parse('2024-10-05 20:00:00', 'UTC'));
        expect($form->dueOn($period)->endOfDay()->isPast())->toBeFalse();
    } finally {
        Carbon::setTestNow();
    }
});

test('manual reminder for a zone-level form reaches zone leaders (zones have no status column)', function () {
    $district = $this->district('Makerere');
    $officer = $this->makeUser('executive_secretary');
    $zoneLeader = $this->makeUser('zone_leader', $district, 'zone_leader');
    drZoneLeader($zoneLeader, $district);

    $form = Form::withoutGlobalScope('conference')->where('key', 'womens_ministries_q')->firstOrFail();
    $period = Period::withoutGlobalScope('conference')->where('cycle', 'quarterly')->firstOrFail();

    $response = $this->postJson('/api/v1/admin/reminders', [
        'form_key' => $form->key,
        'period_id' => $period->id,
    ], $this->tokenHeaders($officer));

    $response->assertOk();
    expect(AppNotification::query()->where('user_id', $zoneLeader->id)->where('type', 'report_reminder')
        ->where('data->form', $form->key)->where('data->period_id', $period->id)->exists())->toBeTrue();
});
