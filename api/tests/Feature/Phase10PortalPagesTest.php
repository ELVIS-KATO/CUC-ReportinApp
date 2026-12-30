<?php

use App\Http\Controllers\Owner\JobsController;
use App\Models\AuditLog;
use App\Models\Church;
use App\Models\Giver;
use App\Models\Incident;
use App\Models\IncidentStep;
use App\Models\SecurityFinding;
use App\Models\Translation;
use App\Models\User;
use App\Services\BackupService;
use App\Services\Translations\Terms;
use App\Services\Treasury\Retention;
use App\Support\Access;
use App\Support\ConferenceClock;
use App\Support\CurrentConference;
use App\Support\Owner\Format;
use App\Support\Owner\PortalAccess;
use App\Support\Settings\Registry;
use App\Support\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule as ConsoleSchedule;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

require_once __DIR__.'/Phase10Helpers.php';

/*
 * The owner portal's pages (L268 to L278): each opens for an owner, writes `portal.view` (a
 * user's page writes `portal.user_lookup` instead), and each action writes its own entry.
 */

beforeEach(function () {
    /** @var TestCase $this */
    $this->owner = p10Owner();
    p10SignIn($this->owner);
});

it('opens every page for an owner, with no script, and audits each read by its page name (L267.5)', function () {
    /** @var TestCase $this */
    $pages = [
        '/' => 'health', '/?range=hour' => 'health', '/?range=month' => 'health', '/logs' => 'logs', '/logs?level=error' => 'logs',
        '/requests' => 'requests', '/requests?status=slow' => 'requests', '/app-health' => 'app_health', '/app-versions' => 'app_versions',
        '/audit' => 'audit', '/audit?preset=giving_views' => 'audit', '/security' => 'security', '/security?state=reviewed' => 'security',
        '/incidents' => 'incidents', '/incidents/new' => 'incidents', '/platform' => 'platform', '/backups' => 'backups',
        '/users' => 'users', '/users?q='.urlencode($this->owner->email) => 'users', '/jobs' => 'jobs', '/maintenance' => 'maintenance',
        '/accounts' => 'accounts', '/accounts/new' => 'accounts', '/settings' => 'settings', '/retention' => 'retention',
        "/retention/confirm?conference_id={$this->cuc()->id}&action=confirm" => 'retention', '/alerts' => 'alerts',
    ];
    foreach ($pages as $path => $page) {
        $response = p10Get($path);
        expect($response->getStatusCode())->toBe(200, "GET {$path}: ".mb_substr((string) $response->getContent(), 0, 500));
        expect((string) $response->getContent())->not->toContain('<script', "GET {$path}")->not->toContain('style="', "GET {$path}");
    }
    expect(collect(p10Audits('portal.view'))->pluck('meta.page')->all())->toBe(array_values($pages));
    p10Get('/users?q='.urlencode($this->owner->email))->assertSee('/users/'.$this->owner->id, false);
});

it('shows an account by lookup, audited as portal.user_lookup and never as a view (L274.1)', function () {
    /** @var TestCase $this */
    $pastor = $this->makeUser('district_pastor', $this->district('Bunga Central'));
    p10Get('/users/'.$pastor->id)->assertOk()->assertSee($pastor->name)->assertSee('Bunga Central');
    expect(p10Audits('portal.user_lookup'))->toBe([['user_id' => $this->owner->id, 'conference_id' => $pastor->conference_id, 'meta' => ['account_id' => $pastor->id]]])
        ->and(p10Audits('portal.view'))->toBe([]);
    p10Get('/users/999999999')->assertNotFound();
    // Only an id, an email or a phone finds anyone: a name finds no one.
    p10Get('/users?q='.urlencode($pastor->name))->assertOk()->assertSee(__('owner.users.not_found'))->assertDontSee('/users/'.$pastor->id, false);
    p10Get('/users?q='.urlencode((string) $pastor->phone))->assertOk()->assertSee('/users/'.$pastor->id, false);
});

it('names roles and positions by the organisation\'s terms, and statuses by their labels, never their keys (L283.16, L285.2)', function () {
    /** @var TestCase $this */
    $cuc = $this->cuc()->id;
    $pastor = $this->makeUser('district_pastor', $this->district('Bunga Central'));
    $treasurer = $this->makeUser('executive_treasurer');
    app(CurrentConference::class)->within($cuc, fn () => Translation::query()->create([
        'conference_id' => $cuc, 'locale' => 'en', 'namespace' => 'term', 'key' => 'role.district_pastor', 'value' => 'Pastor of the District',
    ]));
    Terms::forget();

    $page = (string) p10Get('/users/'.$pastor->id)->assertOk()->getContent();
    expect($page)->toContain('<dd>Pastor of the District</dd>')->toContain('<td>Pastor of the District</td>')
        ->toContain('<td>'.__('owner.posting_status.active').'</td>')->toContain(__('owner.account_status.approved'))
        ->not->toContain('<td>district_pastor</td>')->not->toContain('<td>active</td>')->not->toContain('(district)');
    $office = (string) p10Get('/accounts/'.$treasurer->id)->assertOk()->getContent();
    expect($office)->toContain('<dd>'.Access::ROLES['executive_treasurer'].'</dd>')->toContain('<td>'.__('owner.positions.holder').'</td>')
        ->toContain('('.__('owner.post_types.unit').')')->not->toContain('<td>holder</td>');
    expect((string) p10Get('/accounts')->assertOk()->getContent())->toContain(Access::ROLES['system_owner'])->not->toContain('>system_owner<');
});

it('marks a security finding reviewed with a note that stays out of the audit (L271.2)', function () {
    /** @var TestCase $this */
    $finding = SecurityFinding::query()->create([
        'rule' => 'account_failures', 'user_id' => $this->owner->id, 'conference_id' => $this->cuc()->id, 'window_key' => '2026-11-15T09',
        'dedupe_hash' => hash('sha256', 'p10-finding'), 'details' => ['count' => 12, 'hours' => 1], 'found_at' => now(),
    ]);
    p10Get('/security')->assertOk()->assertSee(__('owner.security.rules.account_failures'));
    p10Post("/security/{$finding->id}/review", ['note' => 'x'])->assertSessionHasErrors('note');
    p10Post("/security/{$finding->id}/review", ['note' => 'Checked with the treasurer by phone'])->assertRedirect(p10Url('/security'));

    $finding->refresh();
    expect($finding->reviewed_by)->toBe($this->owner->id)->and($finding->review_note)->toBe('Checked with the treasurer by phone')
        ->and(p10Audits('portal.finding_reviewed'))->toBe([['user_id' => $this->owner->id, 'conference_id' => $this->cuc()->id,
            'meta' => ['finding_id' => $finding->id, 'rule' => 'account_failures']]]);
    p10Get('/security?state=reviewed')->assertOk()->assertSee('Checked with the treasurer by phone');
});

it('records an incident with the checklist of the setting, ticks its steps and closes it, never deleting it (L271.3)', function () {
    /** @var TestCase $this */
    p10Post('/incidents', ['found_at' => '2026-11-15T08:30', 'categories' => ['giving', 'nonsense'], 'summary' => 'Laptop lost'])
        ->assertSessionHasErrors('categories.1');
    p10Post('/incidents', ['found_at' => '2026-11-15T08:30', 'categories' => ['giving', 'accounts'], 'summary' => 'Laptop lost',
        'handled_by' => $this->owner->id])->assertRedirect();
    $incident = Incident::query()->sole();
    expect($incident->categories)->toBe(['giving', 'accounts'])->and($incident->steps()->count())->toBe(count(Registry::BREACH_STEPS))
        ->and(p10Audits('portal.incident_created')[0]['meta'])->toBe(['incident_id' => $incident->id, 'categories' => ['giving', 'accounts']]);

    p10Get("/incidents/{$incident->id}")->assertOk()->assertSee('Notify the Personal Data Protection Office')->assertSee(__('owner.incidents.law'));
    $step = $incident->steps()->orderBy('position')->first();
    p10Post("/incidents/{$incident->id}/steps/{$step->position}", ['done_on' => '2026-11-15', 'note' => 'Wiped remotely'])->assertRedirect();
    expect(IncidentStep::query()->find($step->id)->done_on->toDateString())->toBe('2026-11-15')
        ->and(p10Audits('portal.incident_step')[0]['meta'])->toBe(['incident_id' => $incident->id, 'step' => $step->position]);

    p10Post("/incidents/{$incident->id}/close")->assertRedirect();
    expect($incident->fresh()->status)->toBe(Incident::CLOSED)->and(p10Audits('portal.incident_closed'))->toHaveCount(1);
    p10Get('/incidents')->assertOk()->assertSee('Laptop lost');

    // A changed checklist applies to the next incident only.
    p10Post('/settings', ['privacy__breach_steps' => "Contain it\nCall the lawyer"])->assertSessionHasNoErrors();
    expect(Settings::instance()->system('privacy.breach_steps'))->toBe(['Contain it', 'Call the lawyer']);
    p10Post('/incidents', ['found_at' => '2026-11-15T09:00', 'categories' => ['other'], 'summary' => 'Second']);
    expect(Incident::query()->latest('id')->first()->steps()->count())->toBe(2)->and($incident->steps()->count())->toBe(count(Registry::BREACH_STEPS));
});

it('runs the mail, PDF and Excel checks and audits each with its result and time (L272.4)', function () {
    /** @var TestCase $this */
    foreach (['mail', 'pdf', 'excel'] as $service) {
        p10Post("/platform/checks/{$service}")->assertRedirect(p10Url('/platform'))->assertSessionHas('check.ok', true);
    }
    p10Post('/platform/checks/shell')->assertNotFound();
    $checks = collect(p10Audits('portal.service_check'))->pluck('meta');
    expect($checks->pluck('service')->all())->toBe(['mail', 'pdf', 'excel'])->and($checks->pluck('ok')->unique()->all())->toBe([true])
        ->and($checks->every(fn ($m) => is_int($m['ms'])))->toBeTrue();
    p10Get('/platform')->assertOk()->assertSee('OWNER_PORTAL_HOST')->assertDontSee((string) config('app.key'));
});

it('records a restore test and hands out only an encrypted backup, both audited as the API\'s with via portal (L273)', function () {
    /** @var TestCase $this */
    $backup = app(BackupService::class)->run($this->owner, 'manual');
    expect($backup->status)->toBe('succeeded');

    p10Get("/backups/{$backup->id}")->assertOk();
    p10Post("/backups/{$backup->id}/restore-tests", ['tested_on' => '2026-11-15', 'result' => 'passed', 'notes' => 'Restored on a laptop'])
        ->assertRedirect(p10Url("/backups/{$backup->id}"));
    $test = collect(p10Audits('backup.restore_test'))->last();
    expect($test['user_id'])->toBe($this->owner->id)->and($test['meta']['via'] ?? null)->toBe('portal');

    $download = p10Get("/backups/{$backup->id}/download")->assertOk();
    expect(collect(p10Audits('backup.download'))->last()['meta'])->toBe(['via' => 'portal']);
    expect($download->headers->get('Content-Disposition'))->toContain('attachment');

    $backup->forceFill(['encrypted' => false])->save();
    p10Get("/backups/{$backup->id}/download")->assertRedirect();
    expect(p10Audits('backup.download'))->toHaveCount(1);
});

it('summarises a failed job\'s error as its class only, with the SQLSTATE and driver code of a database error (L283.1, L284.3)', function () {
    expect(JobsController::summary("RuntimeException: Mail to member 'Zebedee Quillfeather-Okwonga' failed for 73409 in D:\\app\\Jobs\\SendReceipt.php:12"))
        ->toBe('RuntimeException')
        ->and(JobsController::summary('RuntimeException: Mail to member Zebedee Quillfeather-Okwonga failed for 73409'))->toBe('RuntimeException')
        ->and(JobsController::summary('Illuminate\\Database\\QueryException: SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry '
            ."'Zebedee' for key 'users_email_unique' (Connection: mysql, SQL: insert into users values ('Zebedee', 73409))"))
        ->toBe('Illuminate\\Database\\QueryException: SQLSTATE[23000] driver code 1062')
        ->and(JobsController::summary('PDOException: SQLSTATE[HY000] [2002] Connection refused'))->toBe('PDOException: SQLSTATE[HY000] driver code 2002')
        ->and(JobsController::summary('\\App\\Exceptions\\AppException: Zebedee'))->toBe('App\\Exceptions\\AppException')
        // A first word that is not a class is never shown: a name could start the line.
        ->and(JobsController::summary('Zebedee Quillfeather failed for 73409'))->toBe('(unknown)')
        ->and(JobsController::summary('Zebedee: failed'))->toBe('(unknown)')
        ->and(JobsController::summary(''))->toBe('(unknown)');
});

it('shows failed jobs without their payload, and retries or forgets one after a confirm page (L274.2)', function () {
    /** @var TestCase $this */
    $uuid = (string) Str::uuid();
    $other = (string) Str::uuid();
    foreach ([$uuid, $other] as $id) {
        DB::table('failed_jobs')->insert([
            'uuid' => $id, 'connection' => 'database', 'queue' => 'default',
            // As a queued job is kept: its command serialized, with what it carried.
            'payload' => json_encode(['uuid' => $id, 'displayName' => 'App\\Jobs\\SendReceipt', 'data' => ['commandName' => 'App\\Jobs\\SendReceipt',
                'command' => serialize((object) ['note' => 'secret giving 7340921 for Zebedee'])]]),
            'exception' => "RuntimeException: Mail to treasurer@example.org failed for 7340921 in /app/Jobs/SendReceipt.php:12\n#0 {main}",
            'failed_at' => now(),
        ]);
    }
    $page = p10Get('/jobs')->assertOk()->assertSee('App\\Jobs\\SendReceipt')->assertSee('RuntimeException');
    expect((string) $page->getContent())->not->toContain('7340921')->not->toContain('treasurer@example.org')->not->toContain('Zebedee')
        ->not->toContain('Mail to');

    p10Get("/jobs/{$uuid}/confirm?action=retry")->assertOk()->assertSee($uuid);
    // L283.8: the confirm page is a read too, recorded with its action only.
    expect(collect(p10Audits('portal.view'))->pluck('meta')->all())->toBe([
        ['page' => 'jobs', 'filters' => []], ['page' => 'jobs', 'filters' => ['confirm' => 'retry']],
    ]);
    p10Post("/jobs/{$uuid}/retry")->assertRedirect(p10Url('/jobs'));
    expect(DB::table('failed_jobs')->where('uuid', $uuid)->exists())->toBeFalse()
        ->and(DB::table('jobs')->count())->toBe(1);
    p10Post("/jobs/{$other}/forget")->assertRedirect(p10Url('/jobs'));
    expect(DB::table('failed_jobs')->count())->toBe(0)
        ->and(collect(p10Audits('portal.job_retry'))->pluck('meta')->all())->toBe([['job' => 'App\\Jobs\\SendReceipt']])
        ->and(collect(p10Audits('portal.job_forget'))->pluck('meta')->all())->toBe([['job' => 'App\\Jobs\\SendReceipt']]);
    p10Post("/jobs/{$other}/forget")->assertNotFound();
});

it('sets the minimum app versions and store links, refusing a version that is not one (L274.4)', function () {
    /** @var TestCase $this */
    p10Post('/app-versions', ['app_min_version_android' => 'one', 'app_min_version_ios' => '', 'app_store_url_android' => '', 'app_store_url_ios' => ''])
        ->assertSessionHasErrors();
    p10Post('/app-versions', ['app_min_version_android' => '1.4.0', 'app_min_version_ios' => '', 'app_store_url_android' => 'https://play.google.com/store/apps/details?id=org.cuc.reports',
        'app_store_url_ios' => ''])->assertRedirect(p10Url('/app-versions'))->assertSessionHasNoErrors();
    expect(Settings::instance()->system('app.min_version.android'))->toBe('1.4.0')
        ->and(collect(p10Audits('settings.update'))->pluck('meta.key')->all())->toBe(['app.min_version.android', 'app.store_url.android']);
    $this->getJson('http://localhost/api/v1/config')->assertOk()->assertJsonPath('app.min_version.android', '1.4.0');
});

it('saves the system settings as a whole, refusing every change when one is wrong (L278)', function () {
    /** @var TestCase $this */
    p10Post('/settings', ['health__slow_query_ms' => '50', 'alerts__error_spike_count' => '30'])->assertSessionHasErrors('values.health.slow_query_ms');
    expect(Settings::instance()->system('alerts.error_spike_count'))->toBe(20);
    p10Post('/settings', ['health__slow_query_ms' => '800', 'alerts__error_spike_count' => '30', 'portal__sentry_url' => 'http://insecure.example'])
        ->assertSessionHasErrors('values.portal.sentry_url');
    p10Post('/settings', ['health__slow_query_ms' => '800', 'alerts__error_spike_count' => '30', 'portal__sentry_url' => 'https://cuc.sentry.io/issues/'])
        ->assertSessionHasNoErrors()->assertSessionHas('status', __('owner.saved', ['count' => 3]));
    expect(Settings::instance()->system('health.slow_query_ms'))->toBe(800)
        ->and(collect(p10Audits('settings.update'))->pluck('meta.key')->sort()->values()->all())
        ->toBe(['alerts.error_spike_count', 'health.slow_query_ms', 'portal.sentry_url']);
    // An IT admin setting is not a portal setting.
    p10Post('/settings', ['session__phone_idle_days' => '2'])->assertSessionHas('status', __('owner.saved_none'));
    expect(Settings::instance()->system('session.phone_idle_days'))->toBe(Settings::defaultOf('session.phone_idle_days'));
});

it('acts on a privileged account after a confirm page, with the API\'s audit marked via portal, never on one\'s own (L275)', function () {
    /** @var TestCase $this */
    $admin = $this->makeUser('it_admin');
    $this->enrolSecondStep($admin);
    $pastor = $this->makeUser('district_pastor', $this->district('Bunga Central'));

    p10Get('/accounts')->assertOk()->assertSee($admin->name)->assertDontSee($pastor->name);
    p10Get("/accounts/{$pastor->id}")->assertNotFound();
    p10Get("/accounts/{$this->owner->id}")->assertOk()->assertSee(__('owner.accounts.self'));
    p10Get("/accounts/{$this->owner->id}/confirm/suspend")->assertRedirect(p10Url("/accounts/{$this->owner->id}"));
    p10Post("/accounts/{$this->owner->id}/suspend", ['until' => '2026-12-01', 'reason' => 'Testing'])->assertSessionHasErrors('action');

    p10Get("/accounts/{$admin->id}/confirm/suspend")->assertOk()->assertSee($admin->name)->assertSee('name="until"', false);
    p10Post("/accounts/{$admin->id}/suspend", ['until' => '2026-12-01', 'reason' => 'On leave'])->assertRedirect(p10Url("/accounts/{$admin->id}"));
    expect($admin->fresh()->status)->toBe('suspended');
    p10Post("/accounts/{$admin->id}/unsuspend")->assertRedirect(p10Url("/accounts/{$admin->id}"));
    expect($admin->fresh()->status)->toBe('approved');

    $reset = p10Post("/accounts/{$admin->id}/reset-password")->assertOk();
    expect($reset->headers->get('Cache-Control'))->toContain('no-store')->and($admin->fresh()->must_change_password)->toBeTrue();
    expect(p10Audits('user.reset_password')[0]['meta'])->toBe(['via' => 'portal']);

    p10Post("/accounts/{$admin->id}/reset-second-step", ['reason' => 'Lost the phone'])->assertRedirect(p10Url("/accounts/{$admin->id}"));
    expect($admin->fresh()->totp_confirmed_at)->toBeNull();
    p10Post("/accounts/{$admin->id}/email", ['email' => 'p10.new.admin@example.test'])->assertRedirect(p10Url("/accounts/{$admin->id}"));
    expect($admin->fresh()->email)->toBe('p10.new.admin@example.test');
    p10Post("/accounts/{$admin->id}/deactivate")->assertRedirect();
    expect($admin->fresh()->status)->toBe('deactivated');
    p10Post("/accounts/{$admin->id}/reactivate")->assertRedirect();
    expect($admin->fresh()->status)->toBe('approved');

    $actions = collect(DB::table('audit_logs')->where('action', 'like', 'portal.account.%')->orderBy('id')->pluck('action'))->all();
    expect($actions)->toBe(['portal.account.suspend', 'portal.account.unsuspend', 'portal.account.reset_password',
        'portal.account.reset_second_step', 'portal.account.email', 'portal.account.deactivate', 'portal.account.reactivate']);
    expect(collect(p10Audits('portal.account.suspend'))->first())->toBe(['user_id' => $this->owner->id, 'conference_id' => $admin->conference_id,
        'meta' => ['account_id' => $admin->id]]);
});

it('creates an IT admin or officer account, never a system owner, and posts an officer (L275.4)', function () {
    /** @var TestCase $this */
    $conference = $this->cuc();
    p10Post('/accounts', ['role' => 'system_owner', 'conference_id' => $conference->id, 'name' => 'Not Allowed', 'email' => 'p10.no@example.test'])
        ->assertSessionHasErrors();
    expect(User::query()->where('email', 'p10.no@example.test')->exists())->toBeFalse();

    $created = p10Post('/accounts', ['role' => 'it_admin', 'conference_id' => $conference->id, 'name' => 'Portal Made Admin', 'email' => 'p10.made@example.test'])
        ->assertOk()->assertSee(__('owner.accounts.created'));
    $user = User::query()->where('email', 'p10.made@example.test')->sole();
    expect($user->conference_id)->toBe($conference->id)->and($user->must_change_password)->toBeTrue()
        ->and(p10Audits('portal.account.create')[0]['meta'])->toBe(['account_id' => $user->id])
        ->and(p10Audits('user.create')[0]['meta'])->toMatchArray(['role' => 'it_admin', 'via' => 'portal']);
    expect($created->headers->get('Cache-Control'))->toContain('no-store');

    $officer = $this->makeUser('executive_secretary');
    p10Post("/accounts/{$officer->id}/post", ['office' => 'executive_treasurer', 'starts_on' => '2026-11-16'])->assertRedirect(p10Url("/accounts/{$officer->id}"));
    expect(p10Audits('portal.account.post'))->toHaveCount(1);
    p10Get("/accounts/{$officer->id}")->assertOk();
});

it('shows the retention of givers\' names and lets a system owner confirm it on a confirm page, with the API\'s rules and audit, marked via portal (L340.4, L340.6, D47)', function () {
    /** @var TestCase $this */
    $cuc = $this->cuc();
    // A conference that removes names after 7 years (D101: the default keeps everything, FinalFinishTest).
    Settings::instance()->write($cuc->id, 'privacy.retention', ['giving_rows' => ['years' => 7, 'action' => 'anonymise']]);
    $confirmed = function () use ($cuc) {
        Settings::instance()->forget();

        return Settings::instance()->get('privacy.retention_confirmed', $cuc->id);
    };
    $page = "/retention/confirm?conference_id={$cuc->id}&action=";
    // A giver on a church's list: no page shows a name.
    $church = app(CurrentConference::class)->within($cuc->id, fn () => Church::query()->create([
        'district_id' => $this->district('Makerere')->id, 'name' => 'P10 Retention Church', 'type' => 'organised',
    ]));
    app(CurrentConference::class)->within($cuc->id, fn () => Giver::query()->create([
        'conference_id' => $cuc->id, 'church_id' => $church->id, 'name' => SENTINEL_MEMBER, 'name_normalised' => Giver::normalise(SENTINEL_MEMBER),
        'gender' => 'M', 'notice_version' => 1, 'informed_at' => now(), 'added_by' => $this->owner->id,
    ]));

    // The list: the period and its state, and a link to the confirm page; the change is not made there.
    p10Get('/retention')->assertOk()->assertSee($cuc->name)->assertSee(__('owner.retention.types.giving_rows'))
        ->assertSee(__('owner.retention.years', ['years' => 7]))->assertSee(__('owner.retention.not_confirmed'))
        ->assertSee(__('owner.retention.never'))->assertSee('href="'.e($page.'confirm').'"', false)
        ->assertDontSee('name="note"', false)->assertDontSee(SENTINEL_MEMBER)->assertDontSee('Quillfeather');
    // L340.6: the confirm page names the conference, what goes and from which year, and holds the form.
    // L340.8: the year the next run removes, worked out at that run's time (the suite's 15 November: the 1 December run).
    $next = Retention::nextRunAt();
    $year = (int) substr(Retention::cutoff($cuc->id, $next), 0, 4) - 1;
    p10Get($page.'confirm')->assertOk()
        ->assertSee(__('owner.retention.confirm_text', ['conference' => $cuc->name, 'date' => Format::time($next), 'year' => $year]))
        ->assertSee(__('owner.retention.confirm_reach'))->assertSee(__('owner.retention.removes_year', ['year' => $year]))
        ->assertSee('name="note"', false)->assertSee('name="_token"', false)->assertSee('href="/retention"', false)
        ->assertDontSee(SENTINEL_MEMBER)->assertDontSee('Quillfeather');
    expect(collect(p10Audits('portal.view'))->pluck('meta')->all())->toBe([
        ['page' => 'retention', 'filters' => []],
        ['page' => 'retention', 'filters' => ['confirm' => 'confirm', 'conference_id' => $cuc->id]],
    ])->and($confirmed())->toBeFalse();
    p10Get('/retention/confirm?conference_id=999999&action=confirm')->assertNotFound();
    p10Get($page.'delete')->assertNotFound();
    p10Get('/retention/confirm?action=confirm')->assertNotFound();

    // The API's rules: a note is required, and a refusal goes back to the confirm page.
    p10Post('/retention', ['conference_id' => $cuc->id, 'confirmed' => '1', 'note' => ''])->assertRedirect(p10Url($page.'confirm'))->assertSessionHasErrors('note');
    p10Post('/retention', ['conference_id' => $cuc->id, 'confirmed' => 'maybe', 'note' => 'Approved'])->assertSessionHasErrors('confirmed');
    p10Post('/retention', ['conference_id' => 'all', 'confirmed' => '1', 'note' => 'Approved'])->assertRedirect(p10Url('/retention'))->assertSessionHasErrors('conference_id');
    expect($confirmed())->toBeFalse()->and(p10Audits('privacy.retention.confirm'))->toBe([]);
    p10Post('/retention', ['conference_id' => 999999, 'confirmed' => '1', 'note' => 'Approved'])->assertNotFound();

    p10Post('/retention', ['conference_id' => $cuc->id, 'confirmed' => '1', 'note' => 'Approved by the officers'])
        ->assertRedirect(p10Url('/retention'))->assertSessionHasNoErrors()->assertSessionHas('status', __('owner.retention.done_confirmed'));
    expect($confirmed())->toBeTrue()->and(p10Audits('privacy.retention.confirm'))->toBe([
        ['user_id' => $this->owner->id, 'conference_id' => $cuc->id, 'meta' => ['confirmed' => true, 'note' => 'Approved by the officers', 'via' => 'portal']],
    ]);
    p10Get('/retention')->assertOk()->assertSee(__('owner.retention.confirmed'))->assertSee('href="'.e($page.'withdraw').'"', false)
        ->assertDontSee(__('owner.retention.never'))->assertDontSee(SENTINEL_MEMBER);

    // A shorter period set by the IT admin clears it, and the pages say why and from which year now.
    Auth::forgetGuards();
    $this->putJson('http://localhost/api/v1/admin/settings', ['values' => ['privacy.retention' => ['giving_rows' => ['years' => 5, 'action' => 'anonymise']]]],
        $this->tokenHeaders($this->makeUser('it_admin')))->assertOk();
    expect($confirmed())->toBeFalse();
    $cleared = AuditLog::query()->where('action', 'privacy.retention.confirm')->latest('id')->firstOrFail();
    p10Get('/retention')->assertOk()->assertSee(__('owner.retention.years', ['years' => 5]))->assertSee(__('owner.retention.not_confirmed'))
        ->assertSee(__('owner.retention.changes.lowered', ['at' => Format::time($cleared->created_at)]));
    p10Get($page.'confirm')->assertOk()->assertSee(__('owner.retention.removes_year', ['year' => $year + 2]));

    // Confirmed again; the withdrawal has its confirm page too (as maintenance's end has).
    p10Post('/retention', ['conference_id' => $cuc->id, 'confirmed' => '1', 'note' => 'Five years approved'])->assertSessionHasNoErrors();
    p10Get($page.'withdraw')->assertOk()->assertSee(__('owner.retention.withdraw_text', ['conference' => $cuc->name]))
        ->assertDontSee(__('owner.retention.removes'))->assertSee('name="confirmed" value="0"', false);
    p10Post('/retention', ['conference_id' => $cuc->id, 'confirmed' => '0', 'note' => ''])->assertRedirect(p10Url($page.'withdraw'))->assertSessionHasErrors('note');
    expect($confirmed())->toBeTrue();
    p10Post('/retention', ['conference_id' => $cuc->id, 'confirmed' => '0', 'note' => 'On hold'])
        ->assertSessionHas('status', __('owner.retention.done_withdrawn'));
    expect($confirmed())->toBeFalse()
        ->and(collect(p10Audits('privacy.retention.confirm'))->where('meta.via', 'portal')->pluck('meta.confirmed')->all())->toBe([true, true, false])
        ->and(collect(p10Audits('portal.view'))->pluck('meta.filters.confirm')->filter()->values()->all())->toBe(['confirm', 'confirm', 'withdraw']);
});

it('keeps the retention pages from an IT admin and an officer, and the confirmation from anyone but a system owner (L340.4, L340.6)', function () {
    /** @var TestCase $this */
    $cuc = $this->cuc();
    $admin = $this->makeUser('it_admin');
    $officer = $this->makeUser('executive_treasurer');
    $page = "/retention/confirm?conference_id={$cuc->id}&action=confirm";
    p10Post('/sign-out')->assertRedirect();
    p10Get('/retention')->assertRedirect(p10Url('/sign-in'));
    p10Get($page)->assertRedirect(p10Url('/sign-in'));
    p10Post('/retention', ['conference_id' => $cuc->id, 'confirmed' => '1', 'note' => 'Approved'])->assertRedirect(p10Url('/sign-in'));
    // The control: the same hand-made session lets a system owner in.
    $this->withSession([
        Auth::guard('owner')->getName() => $this->owner->id, PortalAccess::SIGNED_IN_AT => now()->getTimestamp(),
        PortalAccess::LAST_SEEN_AT => now()->getTimestamp(), PortalAccess::FINGERPRINT => PortalAccess::fingerprint($this->owner->fresh()),
    ]);
    p10Get('/retention')->assertOk();
    p10Get($page)->assertOk();
    foreach ([$admin, $officer] as $user) {
        $this->enrolSecondStep($user);
        // Neither can sign in to the portal ...
        p10Post('/sign-in', ['identifier' => $user->email, 'password' => 'password'])->assertSessionHasErrors(['identifier' => __('owner.sign_in.not_owner')]);
        // ... and a portal session made for them by hand is ended at the door (EnsureSystemOwner).
        $forged = fn () => $this->withSession([
            Auth::guard('owner')->getName() => $user->id, PortalAccess::SIGNED_IN_AT => now()->getTimestamp(),
            PortalAccess::LAST_SEEN_AT => now()->getTimestamp(), PortalAccess::FINGERPRINT => PortalAccess::fingerprint($user->fresh()),
        ]);
        $forged();
        p10Get('/retention')->assertRedirect(p10Url('/sign-in'))->assertSessionHas('status', __('owner.sign_in.ended'));
        $forged();
        p10Get($page)->assertRedirect(p10Url('/sign-in'))->assertSessionHas('status', __('owner.sign_in.ended'));
        $forged();
        p10Post('/retention', ['conference_id' => $cuc->id, 'confirmed' => '1', 'note' => 'Approved'])->assertRedirect(p10Url('/sign-in'))
            ->assertSessionHas('status', __('owner.sign_in.ended'));
        // The app's route refuses them too, and so does the service.
        Auth::forgetGuards();
        $this->postJson('http://localhost/api/v1/admin/privacy/retention-confirmed', ['conference_id' => $cuc->id, 'confirmed' => true, 'note' => 'Approved'],
            $this->tokenHeaders($user))->assertForbidden();
        expect(fn () => Retention::confirm($user, ['conference_id' => $cuc->id, 'confirmed' => true, 'note' => 'Approved']))
            ->toThrow(HttpException::class);
    }
    Settings::instance()->forget();
    expect(Settings::instance()->get('privacy.retention_confirmed', $cuc->id))->toBeFalse()
        ->and(p10Audits('privacy.retention.confirm'))->toBe([]);
});

it('names the date of the next run and the year it removes, worked out at that run\'s time, as the run itself does (L340.8)', function () {
    /** @var TestCase $this */
    $cuc = $this->cuc();
    $tz = ConferenceClock::timezone($cuc->id);
    $page = "/retention/confirm?conference_id={$cuc->id}&action=confirm";
    // Kept 7 years, then anonymised (D101: the default keeps everything). The page, opened at each moment, names the run and the year.
    Settings::instance()->write($cuc->id, 'privacy.retention', ['giving_rows' => ['years' => 7, 'action' => 'anonymise']]);
    $cases = [
        '2026-12-01 02:00' => ['2026-12-01 03:30', 2018], // the 1st before the run's time: today's run
        '2026-12-01 04:00' => ['2027-01-01 03:30', 2019], // the 1st after it: next month's, past 1 January
        '2026-12-30 12:00' => ['2027-01-01 03:30', 2019], // late December: the January run's year, not today's (2018)
    ];
    foreach ($cases as $at => [$run, $year]) {
        $this->travelTo(CarbonImmutable::parse($at, $tz));
        expect(Retention::nextRunAt()->setTimezone($tz)->format('Y-m-d H:i'))->toBe($run, "opened {$at}")
            ->and(Retention::state($cuc)['last_year'])->toBe($year, "opened {$at}");
        p10SignIn($this->owner);
        p10Get($page)->assertOk()
            ->assertSee(__('owner.retention.confirm_text', ['conference' => $cuc->name, 'date' => $run, 'year' => $year]))
            ->assertSee(__('owner.retention.removes_year', ['year' => $year]))
            ->assertSee('<dd>'.$run.'</dd>', false);
    }
    // The monthly run itself still works its cutoff out at its own time: what the page named.
    foreach ($cases as [$run, $year]) {
        $this->travelTo(CarbonImmutable::parse($run, $tz));
        expect((int) substr(Retention::cutoff($cuc->id), 0, 4) - 1)->toBe($year, "run {$run}")
            ->and(app(CurrentConference::class)->within($cuc->id, fn () => Retention::run((int) $cuc->id))['cutoff'])->toBe(($year + 1).'-01-01');
    }
    // The schedule reads the same day and time.
    $event = collect(app(ConsoleSchedule::class)->events())->first(fn ($e) => str_contains((string) $e->command, 'privacy:retention'));
    expect($event->expression)->toBe('30 3 1 * *')->and($event->timezone)->toBe(ConferenceClock::scheduleTimezone())
        ->and([Retention::RUN_DAY, Retention::RUN_TIME])->toBe([1, '03:30']);
});
