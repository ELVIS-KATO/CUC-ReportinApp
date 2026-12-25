<?php

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Form;
use App\Models\Period;
use App\Models\Submission;
use App\Services\ReportingRules;
use App\Support\CurrentConference;
use Database\Seeders\FormSeeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

beforeEach(function () {
    $this->admin = $this->makeUser('it_admin');
    $this->officer = $this->makeUser('executive_secretary');
    $this->pastor = $this->makeUser('district_pastor', $this->district('Bunga Central'));
    $this->departmental = $this->makeUser('departmental_director');
    $this->department = Department::withoutGlobalScope('conference')->where('key', 'personal_ministry_amr_men')->firstOrFail();
    DB::table('department_users')->insert([
        'conference_id' => $this->cuc()->id,
        'department_id' => $this->department->id,
        'user_id' => $this->departmental->id,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    // Phase 5 (L141): the owner's director approves a version before it is published.
    $this->postToUnit($this->departmental, 'personal_ministry_amr_men');
    Auth::forgetGuards();
});

/** Phase 5 (L142, L148): send the draft for review and have the owner approve it unchanged. */
function designApproved(string $key, array $adminHeaders): void
{
    postJson("/api/v1/design/forms/{$key}/submit-review", [], $adminHeaders)->assertOk();
    Auth::forgetGuards();
    $draft = Form::withoutGlobalScope('conference')->where('key', $key)->firstOrFail()->versions()
        ->withoutGlobalScope('conference')->whereNull('published_at')->latest('version')->firstOrFail();
    postJson("/api/v1/form-reviews/{$draft->id}/approve", ['checksum' => $draft->checksum, 'applies_to_current_period' => false],
        test()->tokenHeaders(test()->departmental))->assertCreated();
    Auth::forgetGuards();
}

// ---------- access ----------

it('lets only forms.design holders (the IT admin) design forms', function () {
    $all = getJson('/api/v1/design/forms', $this->tokenHeaders($this->admin))->assertOk()->json('data');
    expect(count($all))->toBe(Form::query()->count());

    // Officers and directors request forms; they no longer design them (D4, N12).
    foreach ([$this->officer, $this->departmental, $this->pastor] as $user) {
        Auth::forgetGuards();
        getJson('/api/v1/design/forms', $this->tokenHeaders($user))->assertForbidden();
    }
});

it('forbids a departmental director from opening any form in the designer', function () {
    getJson('/api/v1/design/forms/district_monthly', $this->tokenHeaders($this->departmental))->assertForbidden();
    Auth::forgetGuards();
    getJson('/api/v1/design/forms/sabbath_school_q', $this->tokenHeaders($this->departmental))->assertForbidden();
});

// ---------- draft editing ----------

it('saves a draft, reports structured issues, and audits every save', function () {
    $res = getJson('/api/v1/design/forms/sabbath_school_q', $this->tokenHeaders($this->admin))->assertOk();
    $definition = $res->json('published.definition');
    expect($res->json('draft'))->toBeNull();

    // A broken formula gives an issue at the element path.
    $bad = $definition;
    $bad['sections'][1]['rows'][0]['calc'] = 'sum(';
    putJson('/api/v1/design/forms/sabbath_school_q/draft', ['definition' => $bad], $this->tokenHeaders($this->admin))
        ->assertStatus(422)
        ->assertJsonPath('error.details.0.path', 'sections[1].rows[0].calc');
    Auth::forgetGuards();

    $good = $definition;
    $good['sections'][1]['rows'][0]['label']['en'] = 'Edited label';
    putJson('/api/v1/design/forms/sabbath_school_q/draft', ['definition' => $good], $this->tokenHeaders($this->admin))
        ->assertOk()->assertJsonPath('version', $res->json('published.version') + 1);

    Auth::forgetGuards();
    $again = getJson('/api/v1/design/forms/sabbath_school_q', $this->tokenHeaders($this->admin))->assertOk();
    expect($again->json('draft.definition.sections.1.rows.0.label.en'))->toBe('Edited label');
    expect(AuditLog::where('action', 'form.draft.save')->count())->toBe(1);
});

// ---------- publish + versioning ----------

it('applies a published version only to periods that have not opened', function () {
    $officer = $this->tokenHeaders($this->admin);
    $form = Form::withoutGlobalScope('conference')->where('key', 'sabbath_school_q')->firstOrFail();
    $oldVersion = $form->current_version_id;

    // Draft in an open quarter keeps the version it was created with.
    $openPeriod = Period::withoutGlobalScope('conference')->where('cycle', 'quarterly')->where('starts_on', '<=', now()->toDateString())->orderByDesc('starts_on')->firstOrFail();
    $draftRes = postJson("/api/v1/forms/sabbath_school_q/periods/{$openPeriod->id}/draft", [], $this->tokenHeaders($this->pastor))->assertOk();
    Auth::forgetGuards();

    $definition = getJson('/api/v1/design/forms/sabbath_school_q', $officer)->json('published.definition');
    $definition['sections'][1]['rows'][0]['label']['en'] = 'Builder-edited label';
    putJson('/api/v1/design/forms/sabbath_school_q/draft', ['definition' => $definition], $officer)->assertOk();
    Auth::forgetGuards();
    designApproved('sabbath_school_q', $officer);
    $pub = postJson('/api/v1/design/forms/sabbath_school_q/publish', [], $officer)->assertOk();
    expect($pub->json('version'))->toBeGreaterThan(1);

    // The draft created before publish still points at the old version.
    $submission = Submission::withoutGlobalScope('conference')->findOrFail($draftRes->json('submission.id'));
    expect($submission->form_version_id)->toBe($oldVersion);

    // A NEW draft in the same already-open period still uses the pre-publish version.
    $other = $this->makeUser('district_pastor', $this->district('Makerere'));
    Auth::forgetGuards();
    $res2 = postJson("/api/v1/forms/sabbath_school_q/periods/{$openPeriod->id}/draft", [], $this->tokenHeaders($other))->assertOk();
    expect(Submission::withoutGlobalScope('conference')->findOrFail($res2->json('submission.id'))->form_version_id)->toBe($oldVersion);
});

it('discards a draft without touching the published version', function () {
    $officer = $this->tokenHeaders($this->admin);
    $form = Form::withoutGlobalScope('conference')->where('key', 'sabbath_school_q')->firstOrFail();
    $definition = getJson('/api/v1/design/forms/sabbath_school_q', $officer)->json('published.definition');
    putJson('/api/v1/design/forms/sabbath_school_q/draft', ['definition' => $definition], $officer)->assertOk();
    Auth::forgetGuards();
    deleteJson('/api/v1/design/forms/sabbath_school_q/draft', [], $officer)->assertOk();
    expect($form->fresh()->draftVersion())->toBeNull()
        ->and(AuditLog::where('action', 'form.draft.discard')->exists())->toBeTrue();
});

// ---------- new form from template ----------

it('creates a form from the starter template and serves the template list', function () {
    getJson('/api/v1/design/templates', $this->tokenHeaders($this->admin))
        ->assertOk()->assertJsonFragment(['key' => 'starter_departmental_q']);
    Auth::forgetGuards();

    $res = postJson('/api/v1/design/forms', [
        'key' => 'education_q', 'title' => 'EDUCATION AND PARL QUARTERLY REPORT',
        'cycle' => 'quarterly', 'subject_level' => 'district',
        'owner_department' => $this->department->key,
        'template' => 'starter_departmental_q',
    ], $this->tokenHeaders($this->admin))->assertCreated();

    $form = Form::withoutGlobalScope('conference')->where('key', 'education_q')->firstOrFail();
    expect($form->status)->toBe('draft')
        ->and($form->current_version_id)->toBeNull()
        ->and($res->json('draft.definition.sections'))->toHaveCount(4);
    expect(AuditLog::where('action', 'form.create')->exists())->toBeTrue();

    // A departmental designer cannot create a form owned by another department.
    Auth::forgetGuards();
    postJson('/api/v1/design/forms', [
        'key' => 'other_dept_q', 'title' => 'X', 'cycle' => 'quarterly', 'subject_level' => 'district',
    ], $this->tokenHeaders($this->departmental))->assertForbidden();
});

// ---------- formula tester ----------

it('evaluates formulas server-side with answers and reports parse errors', function () {
    $res = postJson('/api/v1/design/formula/test', [
        'expr' => 'pct($a, $b)', 'answers' => ['a' => 30, 'b' => 120],
    ], $this->tokenHeaders($this->admin))->assertOk();
    expect($res->json('value'))->toEqual(25.0)->and($res->json('error'))->toBeNull();

    Auth::forgetGuards();
    $bad = postJson('/api/v1/design/formula/test', ['expr' => 'sum('], $this->tokenHeaders($this->admin))->assertOk();
    expect($bad->json('error'))->toBeString();

    Auth::forgetGuards();
    postJson('/api/v1/design/formula/test', ['expr' => '1+1'], $this->tokenHeaders($this->pastor))->assertForbidden();
});

// ---------- seeder non-clobber ----------

it('does not let the seeder clobber a builder-published version', function () {
    $officer = $this->tokenHeaders($this->admin);
    $form = Form::withoutGlobalScope('conference')->where('key', 'sabbath_school_q')->firstOrFail();
    $definition = getJson('/api/v1/design/forms/sabbath_school_q', $officer)->json('published.definition');
    $definition['sections'][1]['rows'][0]['label']['en'] = 'Builder label survives reseed';
    putJson('/api/v1/design/forms/sabbath_school_q/draft', ['definition' => $definition], $officer)->assertOk();
    Auth::forgetGuards();
    designApproved('sabbath_school_q', $officer);
    postJson('/api/v1/design/forms/sabbath_school_q/publish', [], $officer)->assertOk();
    $builderVersion = $form->fresh()->current_version_id;

    $this->seed(FormSeeder::class);

    expect($form->fresh()->current_version_id)->toBe($builderVersion)
        ->and($form->fresh()->currentVersion->definition['sections'][1]['rows'][0]['label']['en'])->toBe('Builder label survives reseed');
});

// ---------- per-form due rule ----------

it('lets a form override the cycle due rule with a form-scope policy', function () {
    $form = Form::withoutGlobalScope('conference')->where('key', 'sabbath_school_q')->firstOrFail();
    $period = Period::withoutGlobalScope('conference')->where('cycle', $form->cycle)->firstOrFail();
    $dueOn = fn () => app(CurrentConference::class)->within($form->conference_id, fn () => $form->fresh()->dueOn($period)->toDateString());
    expect($dueOn())->toBe($period->due_on->toDateString());
    // F2: forms.due_rule is no longer read; the form-scope reporting policy is the one source.
    $form->update(['due_rule' => ['offset_days' => 30]]);
    app()->forgetInstance(ReportingRules::class);
    expect($dueOn())->toBe($period->due_on->toDateString());
    DB::table('reporting_policies')->insert([
        'conference_id' => $form->conference_id, 'scope' => 'form', 'cycle' => null, 'form_id' => $form->id,
        'key' => 'due_rule', 'value' => json_encode(['type' => 'days_after_end', 'days' => 10]),
        'effective_from' => '2000-01-01', 'created_at' => now(), 'updated_at' => now(),
    ]);
    app()->forgetInstance(ReportingRules::class);
    expect($dueOn())->toBe($period->ends_on->copy()->addDays(10)->toDateString());
});
