<?php

use App\Models\AppNotification;
use App\Models\AuditLog;
use App\Models\Form;
use App\Models\FormRequest;
use App\Models\Period;
use App\Models\User;
use App\Support\CurrentConference;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Phase 5, B6 (D27, D45, L145; design section 8 item 3): a retired form takes no new report from
 * its retirement date, leaves the fillable lists, reminders and overdue notices, and keeps every
 * old report readable; a draft already started can still be saved, synced and sent; unretiring
 * brings it back; nothing is deleted; both need the owner's request.
 */
beforeEach(function () {
    $this->admin = $this->makeUser('it_admin');
    $this->director = $this->makeUser('departmental_director');
    $this->postToUnit($this->director, 'youth_chaplaincy_music'); // owns youth_q (quarterly) and youth_m (monthly)
    $this->makerere = $this->district('Makerere');
    $this->pastor = $this->makeUser('district_pastor', $this->makerere);
});

function p5rtAs(User $user): array
{
    Auth::forgetGuards();

    return test()->tokenHeaders($user);
}

function p5rtIn(callable $fn): mixed
{
    return app(CurrentConference::class)->within(test()->cuc()->id, $fn);
}

function p5rtCurrent(string $cycle): Period
{
    return p5rtIn(fn () => Period::query()->where('cycle', $cycle)->where('starts_on', '<=', now()->toDateString())->orderByDesc('starts_on')->firstOrFail());
}

function p5rtForm(string $key): Form
{
    return p5rtIn(fn () => Form::query()->where('key', $key)->firstOrFail());
}

/** A request of the owner unit, made through the API. */
function p5rtRequest(string $kind = 'retire', string $formKey = 'youth_m', ?User $by = null, string $unit = 'youth_chaplaincy_music'): int
{
    return test()->postJson('/api/v1/form-requests', [
        'kind' => $kind, 'unit_key' => $unit, 'form_key' => $formKey, 'title' => 'Retire it', 'details' => 'No longer on paper',
    ], p5rtAs($by ?? test()->director))->assertCreated()->json('request.id');
}

function p5rtRetire(string $formKey = 'youth_m', ?int $fromPeriodId = null): array
{
    return test()->postJson("/api/v1/design/forms/{$formKey}/retire", array_filter([
        'request_id' => p5rtRequest('retire', $formKey), 'from_period_id' => $fromPeriodId,
    ]), p5rtAs(test()->admin))->assertOk()->json();
}

/** Full answers for youth_m (every row is required). */
function p5rtYouthAnswers(): array
{
    return ['a' => ['a1' => 3, 'a2' => 2, 'a3' => 1], 'b' => ['b1' => 4, 'b2' => 5], 'c' => ['c1' => 1, 'c2' => 1, 'c3' => 1, 'c4' => 1, 'c5' => 1, 'c6' => 1]];
}

test('retiring needs a retire request of the owner unit; it applies from the next period by default (L145)', function () {
    $this->postJson('/api/v1/design/forms/youth_m/retire', [], p5rtAs($this->admin))->assertStatus(422);
    $change = p5rtRequest('change');
    $this->postJson('/api/v1/design/forms/youth_m/retire', ['request_id' => $change], p5rtAs($this->admin))
        ->assertStatus(422)->assertJsonPath('error.code', 'owner_request_required');
    $otherForm = p5rtRequest('retire', 'youth_q');
    $this->postJson('/api/v1/design/forms/youth_m/retire', ['request_id' => $otherForm], p5rtAs($this->admin))
        ->assertStatus(422)->assertJsonPath('error.code', 'owner_request_required');
    // A retire request of another unit (made directly: the API refuses it with not_owner).
    $foreign = p5rtIn(fn () => FormRequest::query()->create([
        'kind' => 'retire', 'form_id' => p5rtForm('youth_m')->id, 'unit_id' => p5rtForm('womens_ministries_q')->department_id,
        'title' => 'Not ours', 'details' => 'x', 'requested_by' => $this->director->id,
    ]));
    $this->postJson('/api/v1/design/forms/youth_m/retire', ['request_id' => $foreign->id], p5rtAs($this->admin))
        ->assertStatus(422)->assertJsonPath('error.code', 'owner_request_required');
    $declined = p5rtRequest();
    $this->postJson("/api/v1/design/requests/{$declined}/decline", ['note' => 'Keep it'], p5rtAs($this->admin))->assertOk();
    $this->postJson('/api/v1/design/forms/youth_m/retire', ['request_id' => $declined], p5rtAs($this->admin))
        ->assertStatus(422)->assertJsonPath('error.code', 'owner_request_required');

    // The period must be one of the form's cycle that has not ended.
    $request = p5rtRequest();
    $quarter = p5rtCurrent('quarterly');
    $past = p5rtIn(fn () => Period::query()->where('cycle', 'monthly')->where('ends_on', '<', now()->toDateString())->orderByDesc('ends_on')->firstOrFail());
    foreach ([$quarter->id, $past->id, 999999] as $periodId) {
        $this->postJson('/api/v1/design/forms/youth_m/retire', ['request_id' => $request, 'from_period_id' => $periodId], p5rtAs($this->admin))
            ->assertStatus(422)->assertJsonPath('error.code', 'invalid_period');
    }

    $next = p5rtIn(fn () => Period::query()->where('cycle', 'monthly')->where('starts_on', '>', now()->toDateString())->orderBy('starts_on')->firstOrFail());
    $this->postJson('/api/v1/design/forms/youth_m/retire', ['request_id' => $request], p5rtAs($this->admin))->assertOk()
        ->assertJson(['status' => 'retired', 'retired_from' => $next->starts_on->toDateString()]);
    expect(p5rtIn(fn () => FormRequest::query()->findOrFail($request))->status)->toBe('published');
    $audit = AuditLog::withoutGlobalScope('conference')->where('action', 'form.retire')->sole()->meta;
    expect($audit)->toBe([
        'before' => ['status' => 'published', 'retired_from' => null],
        'after' => ['status' => 'retired', 'retired_from' => $next->starts_on->toDateString()],
        'request_id' => $request,
    ]);
    $detail = $this->getJson('/api/v1/design/forms/youth_m', p5rtAs($this->admin))->assertOk()->json();
    expect($detail['state'])->toBe('retired')->and($detail['retired']['from'])->toBe($next->starts_on->toDateString())
        ->and($detail['retired']['by']['id'])->toBe($this->admin->id)->and($detail['retired']['request_id'])->toBe($request);

    $this->postJson('/api/v1/design/forms/youth_m/retire', ['request_id' => p5rtRequest()], p5rtAs($this->admin))
        ->assertStatus(409)->assertJsonPath('error.code', 'already_retired');
    // Until the next month starts, the current month still takes new reports.
    $this->postJson('/api/v1/forms/youth_m/periods/'.p5rtCurrent('monthly')->id.'/draft', [], p5rtAs($this->pastor))->assertOk();

    // A form never published cannot be retired.
    $this->postJson('/api/v1/design/forms', [
        'key' => 'p5_rt_new', 'title' => 'NEW', 'cycle' => 'monthly', 'subject_level' => 'district', 'owner_department' => 'youth_chaplaincy_music',
    ], p5rtAs($this->admin))->assertCreated();
    $this->postJson('/api/v1/design/forms/p5_rt_new/retire', ['request_id' => $request], p5rtAs($this->admin))
        ->assertStatus(409)->assertJsonPath('error.code', 'not_published');
    // Only the IT admin retires.
    $this->postJson('/api/v1/design/forms/youth_q/retire', ['request_id' => $request], p5rtAs($this->director))->assertForbidden();
});

test('a retired form leaves the fillable lists, My Forms and the reminders; a new draft is form_retired', function () {
    $current = p5rtCurrent('monthly');
    p5rtRetire('youth_m', $current->id);

    $open = collect($this->getJson('/api/v1/forms', p5rtAs($this->pastor))->assertOk()->json('data'));
    expect($open->pluck('key')->all())->not->toContain('youth_m')->toContain('youth_q');
    $readable = collect($this->getJson('/api/v1/forms?include_retired=1', p5rtAs($this->pastor))->assertOk()->json('data'));
    expect($readable->firstWhere('key', 'youth_m'))->toMatchArray(['status' => 'retired', 'retired_from' => $current->starts_on->toDateString()]);
    $this->getJson('/api/v1/forms/youth_m', p5rtAs($this->pastor))->assertOk()
        ->assertJsonPath('form.status', 'retired')->assertJsonPath('form.retired_from', $current->starts_on->toDateString());

    $mine = collect($this->getJson('/api/v1/my/forms', p5rtAs($this->pastor))->assertOk()->json('data'));
    expect($mine->pluck('form.key')->all())->not->toContain('youth_m')->toContain('youth_q');

    $this->postJson("/api/v1/forms/youth_m/periods/{$current->id}/draft", [], p5rtAs($this->pastor))
        ->assertStatus(422)->assertJsonPath('error.code', 'form_retired');
    $this->postJson('/api/v1/admin/reminders', ['form_key' => 'youth_m', 'period_id' => $current->id], p5rtAs($this->admin))
        ->assertStatus(422)->assertJsonPath('error.code', 'form_retired');
});

test('reminders and overdue notices skip the periods a retired form is closed for', function () {
    $this->makeUser('president');
    $today = Carbon::now('Africa/Kampala')->startOfDay();
    [$soon, $late] = p5rtIn(fn () => [
        // Due in 7 days: inside the default reminder window; not ended, so it can be the retirement start.
        Period::query()->create(['cycle' => 'monthly', 'year' => 2095, 'number' => 1, 'label' => 'Test soon',
            'starts_on' => $today->copy()->subDays(33)->toDateString(), 'ends_on' => $today->copy()->addDays(2)->toDateString(),
            'due_on' => $today->copy()->addDays(7)->toDateString()]),
        // Overdue by 5 days, starting after that.
        Period::query()->create(['cycle' => 'monthly', 'year' => 2096, 'number' => 1, 'label' => 'Test late',
            'starts_on' => $today->copy()->subDays(20)->toDateString(), 'ends_on' => $today->copy()->subDays(15)->toDateString(),
            'due_on' => $today->copy()->subDays(5)->toDateString()]),
    ]);
    $retired = p5rtRetire('youth_m', $soon->id);
    expect($retired['retired_from'])->toBe($soon->starts_on->toDateString());

    $this->artisan('reports:notify-reminders')->assertSuccessful();
    $this->artisan('reports:notify-overdue')->assertSuccessful();
    $sent = fn (string $type, string $form, Period $period) => AppNotification::withoutGlobalScope('conference')->where('type', $type)
        ->where('data->key', 'like', "%:{$form}:{$period->id}:%")->count();
    // district_monthly (monthly, still published) is chased in both periods; youth_m in neither.
    expect($sent('report_reminder', 'district_monthly', $soon))->toBeGreaterThan(0)
        ->and($sent('report_reminder', 'youth_m', $soon))->toBe(0)
        ->and($sent('report_overdue', 'district_monthly', $late))->toBeGreaterThan(0)
        ->and($sent('report_overdue', 'youth_m', $late))->toBe(0);
});

test('a draft already started in a closed period can still be saved, synced offline and sent (D45)', function () {
    $current = p5rtCurrent('monthly');
    $draft = $this->postJson("/api/v1/forms/youth_m/periods/{$current->id}/draft", [], p5rtAs($this->pastor))->assertOk()->json('submission');
    p5rtRetire('youth_m', $current->id);

    // Opening it again finds the same draft; My Forms still lists it so it can be finished.
    $this->postJson("/api/v1/forms/youth_m/periods/{$current->id}/draft", [], p5rtAs($this->pastor))->assertOk()->assertJsonPath('submission.id', $draft['id']);
    expect(collect($this->getJson('/api/v1/my/forms', p5rtAs($this->pastor))->json('data'))->pluck('submission_id')->all())->toContain($draft['id']);

    $answers = p5rtYouthAnswers();
    $saved = $this->putJson("/api/v1/submissions/{$draft['id']}", ['answers' => $answers], p5rtAs($this->pastor))->assertOk()->json('submission');
    // An offline batch: changed paths against the version the phone last saw.
    $answers['a']['a1'] = 9;
    $this->putJson("/api/v1/submissions/{$draft['id']}", [
        'answers' => $answers, 'changed_paths' => ['a.a1'], 'base_version' => $saved['answers_version'],
    ], p5rtAs($this->pastor))->assertOk()->assertJsonPath('submission.answers.a.a1', 9);
    $this->postJson("/api/v1/submissions/{$draft['id']}/submit", [], p5rtAs($this->pastor))->assertOk()->assertJsonPath('submission.status', 'submitted');
});

test('old reports of a retired form stay readable everywhere: report, paper, PDF, Excel, district page and dashboard', function () {
    $month = p5rtCurrent('monthly');
    $sent = $this->postJson("/api/v1/forms/youth_m/periods/{$month->id}/draft", [], p5rtAs($this->pastor))->assertOk()->json('submission.id');
    $this->putJson("/api/v1/submissions/{$sent}", ['answers' => p5rtYouthAnswers()], p5rtAs($this->pastor))->assertOk();
    $this->postJson("/api/v1/submissions/{$sent}/submit", [], p5rtAs($this->pastor))->assertOk();
    $quarter = p5rtCurrent('quarterly');
    $quarterly = $this->postJson("/api/v1/forms/youth_q/periods/{$quarter->id}/draft", [], p5rtAs($this->pastor))->assertOk()->json('submission.id');
    p5rtRetire('youth_m', $month->id);
    p5rtRetire('youth_q', $quarter->id);

    foreach ([$this->pastor, $this->director] as $reader) {
        $this->getJson("/api/v1/submissions/{$sent}", p5rtAs($reader))->assertOk()->assertJsonPath('submission.answers.a.a1', 3);
        $this->getJson("/api/v1/submissions/{$sent}/paper", p5rtAs($reader))->assertOk();
        expect($this->get("/api/v1/submissions/{$sent}/pdf", p5rtAs($reader))->assertOk()->getContent())->toContain('%PDF');
        $this->get("/api/v1/submissions/{$sent}/xlsx", p5rtAs($reader))->assertOk();
    }
    // The district's quarter page keeps the report already started, and offers nothing new elsewhere.
    $q = $quarter->number;
    $page = $this->getJson("/api/v1/districts/{$this->makerere->id}/quarter?year={$quarter->year}&quarter={$q}", p5rtAs($this->pastor))->assertOk()->json();
    expect(collect($page['forms'])->firstWhere('form.key', 'youth_q')['submission_id'])->toBe($quarterly);
    $masaka = $this->district('Masaka');
    $other = $this->makeUser('district_pastor', $masaka);
    $page = $this->getJson("/api/v1/districts/{$masaka->id}/quarter?year={$quarter->year}&quarter={$q}", p5rtAs($other))->assertOk()->json();
    expect(collect($page['forms'])->pluck('form.key')->all())->not->toContain('youth_q');

    // The owner's dashboard still counts both forms.
    $dashboard = $this->getJson('/api/v1/dashboard', p5rtAs($this->director))->assertOk()->json();
    expect($dashboard['role_view'])->toBe('department')
        ->and(collect($dashboard['period_summaries'])->pluck('form_key')->all())->toContain('youth_m', 'youth_q');
});

test('unretire brings the form back on an owner request; no row is ever deleted', function () {
    $form = p5rtForm('youth_m');
    $month = p5rtCurrent('monthly');
    $this->postJson("/api/v1/forms/youth_m/periods/{$month->id}/draft", [], p5rtAs($this->pastor))->assertOk();
    $counts = fn () => [
        DB::table('forms')->where('id', $form->id)->count(),
        DB::table('form_versions')->where('form_id', $form->id)->count(),
        DB::table('submissions')->where('form_id', $form->id)->count(),
        DB::table('form_audiences')->where('form_id', $form->id)->count(),
        DB::table('submission_revisions')->whereIn('submission_id', DB::table('submissions')->where('form_id', $form->id)->select('id'))->count(),
    ];
    $before = $counts();

    $this->postJson('/api/v1/design/forms/youth_m/unretire', ['request_id' => p5rtRequest('change')], p5rtAs($this->admin))
        ->assertStatus(409)->assertJsonPath('error.code', 'not_retired');
    p5rtRetire('youth_m', $month->id);
    $this->postJson('/api/v1/design/forms/youth_m/unretire', [], p5rtAs($this->admin))->assertStatus(422);
    $settings = p5rtRequest('settings');
    $this->postJson('/api/v1/design/forms/youth_m/unretire', ['request_id' => $settings], p5rtAs($this->admin))
        ->assertStatus(422)->assertJsonPath('error.code', 'owner_request_required');

    $change = p5rtRequest('change');
    $this->postJson('/api/v1/design/forms/youth_m/unretire', ['request_id' => $change], p5rtAs($this->admin))->assertOk()
        ->assertJson(['status' => 'published', 'retired_from' => null]);
    expect(p5rtIn(fn () => FormRequest::query()->findOrFail($change))->status)->toBe('published')
        ->and(AuditLog::withoutGlobalScope('conference')->where('action', 'form.unretire')->sole()->meta)->toBe([
            'before' => ['status' => 'retired', 'retired_from' => $month->starts_on->toDateString()],
            'after' => ['status' => 'published', 'retired_from' => null],
            'request_id' => $change,
        ]);
    $this->getJson('/api/v1/design/forms/youth_m', p5rtAs($this->admin))->assertOk()->assertJsonPath('retired', null)->assertJsonPath('state', 'published');
    expect(collect($this->getJson('/api/v1/forms', p5rtAs($this->pastor))->json('data'))->pluck('key')->all())->toContain('youth_m');
    $masaka = $this->makeUser('district_pastor', $this->district('Masaka'));
    $this->postJson("/api/v1/forms/youth_m/periods/{$month->id}/draft", [], p5rtAs($masaka))->assertOk();

    expect($counts())->toBe([$before[0], $before[1], $before[2] + 1, $before[3], $before[4]]);
});
