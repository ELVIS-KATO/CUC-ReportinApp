<?php

use App\Models\Backup;
use App\Models\Form;
use App\Models\Period;
use App\Models\Posting;
use App\Models\User;
use App\Services\SubmissionService;
use App\Support\CurrentConference;
use Illuminate\Support\Facades\Auth;

use function Pest\Laravel\getJson;

beforeEach(function () {
    $this->admin = $this->makeUser('it_admin');
    $this->pastor = $this->makeUser('district_pastor', $this->district('Bunga Central'));
    Auth::forgetGuards();
});

// ---------- GET /admin/overview ----------

it('returns every block with the seeded counts for an admin', function () {
    User::factory()->count(2)->create([
        'conference_id' => $this->cuc()->id, 'status' => 'pending',
    ]);

    $res = getJson('/api/v1/admin/overview', $this->tokenHeaders($this->admin))->assertOk();

    $res->assertJsonStructure([
        'attention' => [
            'pending_approvals', 'backup_never_downloaded', 'backup_days_since_download',
            'duplicate_pastor_districts',
        ],
        'users' => ['active', 'pending'],
        'teams' => ['departments', 'active_delegations'],
        'reference' => ['default_currency', 'targets_year', 'targets_set'],
        'comms' => ['next_reminder_on'],
        'forms' => ['published', 'draft_versions'],
        'system' => ['last_backup_days', 'storage_used_pct'],
    ]);

    expect($res->json('attention.pending_approvals'))->toBe(2)
        ->and($res->json('users.pending'))->toBe(2)
        ->and($res->json('users.active'))->toBeGreaterThanOrEqual(1)
        ->and($res->json('attention'))->not->toHaveKey('returned_open') // report status needs reports.view.all (D2, D62)
        ->and($res->json('attention.duplicate_pastor_districts'))->toBe([])
        ->and($res->json('teams.departments'))->toBeGreaterThan(0)
        ->and($res->json('forms.published'))->toBeGreaterThan(0);
});

it('counts backup age and keeps report status out of the IT admin overview', function () {
    $conference = $this->cuc();
    app(CurrentConference::class)->within($conference->id, function () {
        Backup::query()->create([
            'path' => 'backups/old.zip', 'size' => 100,
            'downloaded_at' => now()->subDays(10),
        ]);
        $period = Period::query()->where('cycle', 'quarterly')->firstOrFail();
        $submission = SubmissionService::draft(
            $this->pastor,
            Form::query()->where('key', 'secretary_stats_q')->firstOrFail(),
            $period
        );
        $submission->update(['status' => 'returned']);
    });

    $res = getJson('/api/v1/admin/overview', $this->tokenHeaders($this->admin))->assertOk();
    expect($res->json('attention.backup_days_since_download'))->toBe(10)
        ->and($res->json('attention.backup_never_downloaded'))->toBeFalse()
        ->and($res->json('attention'))->not->toHaveKey('returned_open');
});

it('flags districts where a pending pastor claim conflicts with the active pastor', function () {
    $district = $this->district('Bunga Central'); // already has the active $this->pastor
    $claimant = $this->makeUser('district_pastor', attributes: ['status' => 'pending']);
    app(CurrentConference::class)->within($this->cuc()->id, fn () => Posting::query()->create([
        'user_id' => $claimant->id, 'district_id' => $district->id,
        'position' => 'district_pastor', 'status' => 'pending',
    ]));

    $res = getJson('/api/v1/admin/overview', $this->tokenHeaders($this->admin))->assertOk();
    $dupes = collect($res->json('attention.duplicate_pastor_districts'));
    expect($dupes->pluck('id'))->toContain($district->id);

    // Rejecting the claim resolves the flag.
    Posting::query()->where('user_id', $claimant->id)->update(['status' => 'ended', 'ends_on' => now()->toDateString()]);
    $res = getJson('/api/v1/admin/overview', $this->tokenHeaders($this->admin))->assertOk();
    expect(collect($res->json('attention.duplicate_pastor_districts'))->pluck('id'))
        ->not->toContain($district->id);
});

it('omits blocks a pastor has no permission for', function () {
    $res = getJson('/api/v1/admin/overview', $this->tokenHeaders($this->pastor))->assertOk();
    $body = $res->json();
    expect($body)->not->toHaveKeys(['users', 'teams', 'reference', 'comms', 'forms', 'system', 'attention']);
});

// ---------- GET /me/summary ----------

it('gives an approval-holder the pending-approvals and received-reports tiles', function () {
    $res = getJson('/api/v1/me/summary', $this->tokenHeaders($this->admin))->assertOk();
    $tiles = collect($res->json('tiles'));
    expect($tiles->pluck('key'))->toContain('pending_approvals')
        ->toContain('last_sign_in');
    // The IT admin holds no reports.view.all (D62), so no reports_received tile.
    expect($tiles->pluck('key'))->not->toContain('reports_received');
    $last = $tiles->firstWhere('key', 'last_sign_in');
    expect($last['value'])->toBeString();
});

it('gives a pastor due/submitted tiles and no approval tile', function () {
    $res = getJson('/api/v1/me/summary', $this->tokenHeaders($this->pastor))->assertOk();
    $tiles = collect($res->json('tiles'));
    expect($tiles->pluck('key'))->not->toContain('pending_approvals')
        ->and($tiles->pluck('key'))->toContain('reports_due', 'submitted_ytd', 'last_sign_in');
    $due = $tiles->firstWhere('key', 'reports_due');
    expect($due['value'])->toBeInt()->toBeGreaterThanOrEqual(0);
});
