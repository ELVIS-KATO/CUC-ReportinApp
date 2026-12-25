<?php

use App\Models\Attachment;
use App\Models\AuditLog;
use App\Models\Form;
use App\Models\FormAudience;
use App\Models\FormRequest;
use App\Models\FormVersion;
use App\Models\Period;
use App\Models\Submission;
use App\Models\User;
use App\Services\Export\PaperData;
use App\Support\CurrentConference;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Phase 5, B8 (D2, D27, D74, L147; design section 8 item 5): "Sent to" and "Seen by" through the
 * real PUT. A ticks change needs a request of the owner unit, or is staged on the unpublished
 * version and applied when the owner approves it; the owner and the recipients are always viewers;
 * a newly ticked unit opens past reports, an unticked one gets 403; section ticks cut show, paper,
 * PDF and Excel; a ticked unit outside D2 never receives giving sections or giving attachments.
 */
beforeEach(function () {
    $this->admin = $this->makeUser('it_admin');
    $this->owner = $this->makeUser('departmental_director');
    $this->postToUnit($this->owner, 'youth_chaplaincy_music'); // owns youth_m (sections a, b, c)
    $this->women = $this->makeUser('departmental_director');
    $this->postToUnit($this->women, 'women_children');
    $this->health = $this->makeUser('departmental_director');
    $this->postToUnit($this->health, 'health_ministries');
    $this->pastor = $this->makeUser('district_pastor', $this->district('Makerere'));
    $month = app(CurrentConference::class)->within($this->cuc()->id, fn () => Period::query()->where('cycle', 'monthly')
        ->where('starts_on', '<=', now()->toDateString())->orderByDesc('starts_on')->firstOrFail());
    // A sent report from before any tick changes.
    $this->sent = $this->postJson("/api/v1/forms/youth_m/periods/{$month->id}/draft", [], p5sbAs($this->pastor))->assertOk()->json('submission.id');
    $this->putJson("/api/v1/submissions/{$this->sent}", ['answers' => [
        'a' => ['a1' => 3, 'a2' => 2, 'a3' => 1], 'b' => ['b1' => 4, 'b2' => 5], 'c' => ['c1' => 1, 'c2' => 1, 'c3' => 1, 'c4' => 1, 'c5' => 1, 'c6' => 1],
    ]], p5sbAs($this->pastor))->assertOk();
    $this->postJson("/api/v1/submissions/{$this->sent}/submit", [], p5sbAs($this->pastor))->assertOk();
});

function p5sbAs(User $user): array
{
    Auth::forgetGuards();

    return test()->tokenHeaders($user);
}

function p5sbIn(callable $fn): mixed
{
    return app(CurrentConference::class)->within(test()->cuc()->id, $fn);
}

/** A request of the owner unit (youth) about youth_m, through the API. */
function p5sbRequest(string $kind = 'settings', string $form = 'youth_m'): int
{
    return test()->postJson('/api/v1/form-requests', [
        'kind' => $kind, 'unit_key' => 'youth_chaplaincy_music', 'form_key' => $form, 'title' => 'Ticks', 'details' => 'Please share it',
    ], p5sbAs(test()->owner))->assertCreated()->json('request.id');
}

function p5sbPut(array $body, string $form = 'youth_m'): TestResponse
{
    return test()->putJson("/api/v1/admin/forms/{$form}/audiences", $body + ['recipients' => [], 'viewers' => []], p5sbAs(test()->admin));
}

/** The text of the Excel export of a report, through the API, as the user gets it. */
function p5sbXlsx(int $id, User $user): string
{
    $response = test()->get("/api/v1/submissions/{$id}/xlsx", p5sbAs($user))->assertOk();
    $text = '';
    foreach (IOFactory::load($response->getFile()->getPathname())->getActiveSheet()->toArray() as $row) {
        $text .= implode('|', array_map('strval', array_filter($row, fn ($c) => $c !== null)))."\n";
    }

    return $text;
}

/** The text the PDF prints for the user (the PDF is drawn from this page; its streams are compressed). */
function p5sbPrint(int $id, User $user): string
{
    test()->get("/api/v1/submissions/{$id}/pdf", p5sbAs($user))->assertOk()->assertHeader('content-type', 'application/pdf');

    return p5sbIn(function () use ($id, $user) {
        $submission = Submission::query()->with(['form', 'formVersion', 'period', 'district', 'zone', 'submitter', 'conference'])->findOrFail($id);

        return html_entity_decode(strip_tags(view('reports.submission', PaperData::build($submission, $user))->render()));
    });
}

function p5sbPaperSections(int $id, User $user): array
{
    $blocks = test()->getJson("/api/v1/submissions/{$id}/paper", p5sbAs($user))->assertOk()->json('paper.blocks');

    return collect($blocks)->pluck('section')->filter()->unique()->sort()->values()->all();
}

test('a ticks change needs exactly one of an owner request or staging (L147)', function () {
    $tick = ['viewers' => [['unit_key' => 'women_children']]];
    p5sbPut($tick)->assertStatus(422)->assertJsonPath('error.code', 'owner_request_required');
    p5sbPut($tick + ['request_id' => p5sbRequest(), 'stage' => true])->assertStatus(422)->assertJsonPath('error.code', 'owner_request_required');
    p5sbPut($tick + ['request_id' => p5sbRequest('retire')])->assertStatus(422)->assertJsonPath('error.code', 'owner_request_required');
    p5sbPut($tick + ['request_id' => p5sbRequest('settings', 'youth_q')])->assertStatus(422)->assertJsonPath('error.code', 'owner_request_required');
    $declined = p5sbRequest();
    $this->postJson("/api/v1/design/requests/{$declined}/decline", ['note' => 'No'], p5sbAs($this->admin))->assertOk();
    p5sbPut($tick + ['request_id' => $declined])->assertStatus(422)->assertJsonPath('error.code', 'owner_request_required');
    p5sbPut($tick + ['request_id' => 999999])->assertStatus(422)->assertJsonPath('error.code', 'owner_request_required');
    p5sbPut($tick + ['stage' => true])->assertStatus(422)->assertJsonPath('error.code', 'no_draft');
    // Only the IT admin manages ticks.
    $this->putJson('/api/v1/admin/forms/youth_m/audiences', $tick + ['recipients' => [], 'request_id' => p5sbRequest()], p5sbAs($this->owner))->assertForbidden();
    expect(p5sbIn(fn () => FormAudience::query()->where('form_id', Form::query()->where('key', 'youth_m')->value('id'))
        ->where('department_id', DB::table('departments')->where('key', 'women_children')->value('id'))->exists()))->toBeFalse();
});

test('a newly ticked unit opens past reports, an unticked one gets 403; the owner and recipients are always viewers', function () {
    $this->getJson("/api/v1/submissions/{$this->sent}", p5sbAs($this->women))->assertForbidden();
    $request = p5sbRequest();
    $after = p5sbPut(['recipients' => [['unit_key' => 'youth_chaplaincy_music']], 'viewers' => [['unit_key' => 'women_children']], 'request_id' => $request])
        ->assertOk()->json();
    expect(collect($after['viewers'])->pluck('unit_key')->sort()->values()->all())->toBe(['women_children', 'youth_chaplaincy_music'])
        ->and($after['owner']['key'])->toBe('youth_chaplaincy_music')
        ->and($after['staged'])->toBeNull()
        ->and(p5sbIn(fn () => FormRequest::query()->findOrFail($request))->status)->toBe('published');
    $audit = AuditLog::withoutGlobalScope('conference')->where('action', 'form_audiences.update')->sole()->meta;
    expect($audit['request_id'])->toBe($request)->and($audit['after']['viewers'])->toHaveCount(2)->and($audit['before'])->toHaveKey('viewers');

    $all = $this->getJson("/api/v1/submissions/{$this->sent}", p5sbAs($this->women))->assertOk()->json('submission');
    expect(array_column($all['definition']['sections'], 'key'))->toBe(['a', 'b', 'c']);
    $this->getJson("/api/v1/submissions/{$this->sent}", p5sbAs($this->health))->assertForbidden();

    // Leaving the owner out of the list does not untick it; a recipient is a viewer of what it receives.
    $after = p5sbPut(['recipients' => [['unit_key' => 'women_children', 'section_key' => 'b']], 'viewers' => [], 'request_id' => p5sbRequest('change')])->assertOk()->json();
    expect(collect($after['viewers'])->map(fn ($v) => $v['unit_key'].':'.($v['section_key'] ?? '*'))->sort()->values()->all())
        ->toBe(['women_children:b', 'youth_chaplaincy_music:*']);
    $this->getJson("/api/v1/submissions/{$this->sent}", p5sbAs($this->owner))->assertOk();
    // A ticks change of a change request leaves the request open for its version.
    expect(p5sbIn(fn () => FormRequest::query()->where('kind', 'change')->sole())->status)->toBe('open');
});

test('section ticks cut the report in show, paper, PDF and Excel', function () {
    p5sbPut(['viewers' => [['unit_key' => 'women_children', 'section_key' => 'b']], 'request_id' => p5sbRequest()])->assertOk();
    $payload = $this->getJson("/api/v1/submissions/{$this->sent}", p5sbAs($this->women))->assertOk()->json('submission');
    expect(array_column($payload['definition']['sections'], 'key'))->toBe(['b'])
        ->and(array_keys($payload['answers']))->toBe(['b']);
    expect(p5sbPaperSections($this->sent, $this->women))->toBe(['b'])
        ->and(p5sbPaperSections($this->sent, $this->owner))->toBe(['a', 'b', 'c']);

    $a1 = 'youth-led evangelistic';
    expect(p5sbPrint($this->sent, $this->owner))->toContain($a1)
        ->and(p5sbPrint($this->sent, $this->women))->not->toContain($a1)->toContain('PUBLIC CAMPUS MINISTRIES');
    expect(p5sbXlsx($this->sent, $this->owner))->toContain($a1)
        ->and(p5sbXlsx($this->sent, $this->women))->not->toContain($a1)->toContain('PUBLIC CAMPUS MINISTRIES');
    // The owner unit and the recipients see the whole report.
    expect(array_column($this->getJson("/api/v1/submissions/{$this->sent}", p5sbAs($this->owner))->json('submission.definition.sections'), 'key'))
        ->toBe(['a', 'b', 'c']);
});

test('a ticked unit outside D2 never receives giving sections or giving attachments (D2)', function () {
    Storage::fake();
    // A copy of the report's version with a giving section (test only; youth_m has none). It is
    // published with a far applies_from, so no period and no draft ever picks it.
    $attachment = p5sbIn(function () {
        $submission = Submission::query()->with('formVersion')->findOrFail($this->sent);
        $definition = $submission->formVersion->definition;
        $definition['sections'][] = ['key' => 'gv', 'title' => ['en' => 'MEMBERS GIVING'], 'layout' => 'fields', 'personal_data' => 'giving',
            'fields' => [['key' => 'gv_member', 'type' => 'text', 'label' => ['en' => 'Member'], 'member_name' => true], ['key' => 'gv_amount', 'type' => 'integer', 'label' => ['en' => 'Amount']]]];
        $version = FormVersion::query()->create([
            'form_id' => $submission->form_id, 'version' => (int) FormVersion::query()->where('form_id', $submission->form_id)->max('version') + 1,
            'definition' => $definition, 'checksum' => hash('sha256', json_encode($definition)), 'state' => 'published', 'published_at' => now(),
            'applies_from' => '2099-01-01', 'cycle' => $submission->formVersion->cycle, 'subject_level' => $submission->formVersion->subject_level,
        ]);
        $answers = $submission->answers;
        $answers['gv'] = ['gv_member' => 'Nakato Sarah', 'gv_amount' => 98765];
        $submission->forceFill(['form_version_id' => $version->id, 'answers' => $answers])->save();
        Storage::put('attachments/gv.pdf', '%PDF giving');

        return Attachment::query()->create([
            'submission_id' => $submission->id, 'field_key' => 'gv_amount', 'path' => 'attachments/gv.pdf', 'mime' => 'application/pdf',
            'size' => 11, 'checksum' => hash('sha256', '%PDF giving'), 'uploaded_by' => $this->pastor->id,
        ]);
    });
    p5sbPut(['viewers' => [['unit_key' => 'women_children']], 'request_id' => p5sbRequest()])->assertOk();

    $payload = $this->getJson("/api/v1/submissions/{$this->sent}", p5sbAs($this->women))->assertOk()->json('submission');
    expect(array_column($payload['definition']['sections'], 'key'))->toBe(['a', 'b', 'c'])
        ->and($payload['answers'])->not->toHaveKey('gv')
        ->and($payload['attachments'])->toBe([])
        ->and(json_encode($payload))->not->toContain('Nakato')->not->toContain('MEMBERS GIVING')
        ->and(json_encode($payload['answers']))->not->toContain('98765');
    $this->get("/api/v1/attachments/{$attachment->id}", p5sbAs($this->women))->assertForbidden();
    $paper = json_encode($this->getJson("/api/v1/submissions/{$this->sent}/paper", p5sbAs($this->women))->assertOk()->json());
    expect(p5sbPaperSections($this->sent, $this->women))->toBe(['a', 'b', 'c'])
        ->and($paper)->not->toContain('Nakato')->not->toContain('98765')->not->toContain('MEMBERS GIVING');
    expect(p5sbXlsx($this->sent, $this->women))->not->toContain('Nakato')->not->toContain('98765')->not->toContain('MEMBERS GIVING');
    expect(p5sbPrint($this->sent, $this->women))->not->toContain('Nakato')->not->toContain('98765')->not->toContain('MEMBERS GIVING');
    $this->postJson("/api/v1/submissions/{$this->sent}/preview", [], p5sbAs($this->women))->assertOk()->assertJsonMissingPath('answers.gv');
    // The owner unit's director is outside D2 too: owning the form does not open giving.
    expect(json_encode($this->getJson("/api/v1/submissions/{$this->sent}", p5sbAs($this->owner))->assertOk()->json()))->not->toContain('Nakato');
    // No giving read was recorded for them, because none happened.
    expect(AuditLog::withoutGlobalScope('conference')->where('action', 'giving.view')->whereIn('user_id', [$this->women->id, $this->owner->id])->exists())->toBeFalse();

    // An officer (D2) sees it, file included, and every read is audited.
    $president = $this->makeUser('president');
    $theirs = $this->getJson("/api/v1/submissions/{$this->sent}", p5sbAs($president))->assertOk()->json('submission');
    expect($theirs['answers']['gv']['gv_amount'])->toEqual(98765)->and($theirs['attachments'])->toHaveCount(1);
    $this->get("/api/v1/attachments/{$attachment->id}", p5sbAs($president))->assertOk();
    expect(AuditLog::withoutGlobalScope('conference')->where('action', 'giving.view')->where('user_id', $president->id)->count())->toBe(2);
});

test('ticks staged on the draft, draft sections included, apply when the owner approves (L147)', function () {
    $definition = $this->getJson('/api/v1/design/forms/youth_m', p5sbAs($this->admin))->json('published.definition');
    $extra = $definition['sections'][2];
    $extra['key'] = 'd';
    $extra['id'] = 'D';
    $extra['letter'] = 'D';
    $extra['title'] = ['en' => 'CAMPS'];
    $extra['rows'] = [['no' => '1', 'key' => 'd1', 'label' => ['en' => 'Number of camps'], 'type' => 'integer', 'required' => false, 'zero' => 'allowed', 'min' => 0]];
    $definition['sections'][] = $extra;
    $this->putJson('/api/v1/design/forms/youth_m/draft', ['definition' => $definition], p5sbAs($this->admin))->assertOk();

    p5sbPut(['viewers' => [['unit_key' => 'women_children', 'section_key' => 'nowhere']], 'stage' => true])->assertStatus(422)->assertJsonPath('error.code', 'validation_failed');
    $staged = p5sbPut(['viewers' => [['unit_key' => 'women_children', 'section_key' => 'd']], 'stage' => true])->assertOk()->json();
    expect($staged['viewers'])->toBe([])
        ->and(collect($staged['staged']['viewers'])->map(fn ($v) => $v['unit_key'].':'.($v['section_key'] ?? '*'))->sort()->values()->all())
        ->toBe(['women_children:d', 'youth_chaplaincy_music:*']);
    expect(AuditLog::withoutGlobalScope('conference')->where('action', 'form_audiences.update')->sole()->meta['staged'])->toBeTrue();
    // Nothing live changed yet.
    $this->getJson("/api/v1/submissions/{$this->sent}", p5sbAs($this->women))->assertForbidden();
    $this->getJson('/api/v1/design/forms/youth_m', p5sbAs($this->admin))->assertOk()
        ->assertJsonPath('draft.staged_settings.audiences.viewers.0.unit_key', 'women_children');

    $this->postJson('/api/v1/design/forms/youth_m/submit-review', [], p5sbAs($this->admin))->assertOk();
    p5sbPut(['viewers' => [], 'stage' => true])->assertStatus(409)->assertJsonPath('error.code', 'draft_in_review');
    $version = p5sbIn(fn () => Form::query()->where('key', 'youth_m')->firstOrFail()->draftVersion());
    $review = $this->getJson("/api/v1/form-reviews/{$version->id}", p5sbAs($this->owner))->assertOk()->json();
    expect($review['staged_settings']['audiences']['viewers'])->toHaveCount(2);

    $approval = $this->postJson("/api/v1/form-reviews/{$version->id}/approve", ['checksum' => $version->checksum, 'applies_to_current_period' => false], p5sbAs($this->owner))
        ->assertCreated()->json('approval');
    $live = $this->getJson('/api/v1/admin/forms/youth_m/audiences', p5sbAs($this->admin))->assertOk()->json();
    expect(collect($live['viewers'])->map(fn ($v) => $v['unit_key'].':'.($v['section_key'] ?? '*'))->sort()->values()->all())
        ->toBe(['women_children:d', 'youth_chaplaincy_music:*']);
    $applied = AuditLog::withoutGlobalScope('conference')->where('action', 'form_audiences.update')->orderByDesc('id')->first();
    expect($applied->meta['approval_id'])->toBe($approval['id'])->and($applied->user_id)->toBe($this->owner->id);
});

test('a new form takes section ticks for its draft sections', function () {
    $this->postJson('/api/v1/design/forms', [
        'key' => 'p5_sb_new', 'title' => 'NEW REPORT', 'cycle' => 'monthly', 'subject_level' => 'district', 'owner_department' => 'youth_chaplaincy_music',
    ], p5sbAs($this->admin))->assertCreated();
    $staged = p5sbPut(['recipients' => [['unit_key' => 'women_children', 'section_key' => 'main']], 'stage' => true], 'p5_sb_new')->assertOk()->json('staged');
    expect($staged['recipients'])->toBe([['unit_key' => 'women_children', 'unit' => $staged['recipients'][0]['unit'], 'audience' => 'unit', 'section_key' => 'main']])
        ->and(collect($staged['viewers'])->pluck('unit_key')->sort()->values()->all())->toBe(['women_children', 'youth_chaplaincy_music']);
});
