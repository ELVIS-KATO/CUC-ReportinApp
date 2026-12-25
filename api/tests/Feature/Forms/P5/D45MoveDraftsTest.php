<?php

use App\Forms\Definition;
use App\Models\AppNotification;
use App\Models\AuditLog;
use App\Models\Form;
use App\Models\Period;
use App\Models\Submission;
use App\Models\SubmissionRevision;
use App\Models\User;
use App\Services\Forms\VersionMove;
use App\Support\CurrentConference;
use Illuminate\Support\Facades\Auth;

/**
 * Phase 5, B7 (D45, L146; design section 8 item 8): when the owner lets a version apply to the
 * current period, publishing moves the period's open drafts to it. Answers are copied by key, the
 * answers to removed fields are kept in a revision copy and in the stored answers (never read
 * back), the new fields are listed and the fillers told; returned and sent reports stay; the
 * impact counts are the real moves; an offline save against the old version is merged by key.
 */
beforeEach(function () {
    $this->admin = $this->makeUser('it_admin');
    $this->owner = $this->makeUser('departmental_director');
    $this->postToUnit($this->owner, 'youth_chaplaincy_music'); // owns youth_m (monthly)
    $this->pastor = $this->makeUser('district_pastor', $this->district('Makerere'));
    $this->second = $this->makeUser('district_pastor', $this->district('Kawempe'));
    $this->month = app(CurrentConference::class)->within($this->cuc()->id, fn () => Period::query()->where('cycle', 'monthly')
        ->where('starts_on', '<=', now()->toDateString())->orderByDesc('starts_on')->firstOrFail());
});

function p5mvAs(User $user): array
{
    Auth::forgetGuards();

    return test()->tokenHeaders($user);
}

function p5mvIn(callable $fn): mixed
{
    return app(CurrentConference::class)->within(test()->cuc()->id, $fn);
}

function p5mvAnswers(): array
{
    return ['a' => ['a1' => 3, 'a2' => 2, 'a3' => 1], 'b' => ['b1' => 4, 'b2' => 5], 'c' => ['c1' => 1, 'c2' => 1, 'c3' => 1, 'c4' => 1, 'c5' => 1, 'c6' => 1]];
}

/** A youth_m draft of the current month for the pastor, with answers saved. */
function p5mvDraft(User $pastor): int
{
    $id = test()->postJson('/api/v1/forms/youth_m/periods/'.test()->month->id.'/draft', [], p5mvAs($pastor))->assertOk()->json('submission.id');
    test()->putJson("/api/v1/submissions/{$id}", ['answers' => p5mvAnswers()], p5mvAs($pastor))->assertOk();

    return $id;
}

/** youth_m with row a3 removed, a new row a4 and row b1 moved into section c, in review. */
function p5mvReview(bool $laterAppliesFrom = false): array
{
    $definition = test()->getJson('/api/v1/design/forms/youth_m', p5mvAs(test()->admin))->assertOk()->json('published.definition');
    $a3 = $definition['sections'][0]['rows'][2];
    expect($a3['key'])->toBe('a3');
    $definition['sections'][0]['rows'][2] = ['no' => '3', 'key' => 'a4', 'label' => ['en' => 'Number of youth camps held'], 'type' => 'integer', 'required' => false, 'zero' => 'allowed', 'min' => 0];
    $b1 = array_shift($definition['sections'][1]['rows']);
    expect($b1['key'])->toBe('b1');
    $definition['sections'][2]['rows'][] = $b1;
    if ($laterAppliesFrom) {
        $definition['applies_from'] = test()->month->ends_on->copy()->addDay()->toDateString();
    }
    test()->putJson('/api/v1/design/forms/youth_m/draft', ['definition' => $definition], p5mvAs(test()->admin))->assertOk();
    test()->postJson('/api/v1/design/forms/youth_m/submit-review', [], p5mvAs(test()->admin))->assertOk();

    return $definition;
}

function p5mvApprove(bool $currentPeriod): void
{
    $version = p5mvIn(fn () => Form::query()->where('key', 'youth_m')->firstOrFail()->draftVersion());
    test()->postJson("/api/v1/form-reviews/{$version->id}/approve", [
        'checksum' => $version->checksum, 'applies_to_current_period' => $currentPeriod,
    ], p5mvAs(test()->owner))->assertCreated();
}

function p5mvStored(int $id): Submission
{
    return p5mvIn(fn () => Submission::query()->with('formVersion')->findOrFail($id));
}

test('with the owner\'s choice the open drafts move, copied by key, with the removed answers kept and the fillers told', function () {
    $moving = p5mvDraft($this->pastor);
    $alsoMoving = p5mvDraft($this->second);
    // A sent and a returned report of the period stay on their version (L146).
    $masaka = $this->makeUser('district_pastor', $this->district('Masaka'));
    $sent = p5mvDraft($masaka);
    $this->postJson("/api/v1/submissions/{$sent}/submit", [], p5mvAs($masaka))->assertOk();
    $old = p5mvStored($moving)->formVersion;
    $returned = p5mvIn(fn () => Submission::query()->create([
        'form_id' => $old->form_id, 'form_version_id' => $old->id, 'period_id' => $this->month->id,
        'subject_type' => 'district', 'district_id' => $this->district('Bunga Central')->id, 'status' => 'returned', 'answers' => [],
    ]));

    p5mvReview();
    $impact = $this->getJson('/api/v1/design/forms/youth_m/impact', p5mvAs($this->admin))->assertOk()->json('choices');
    expect($impact['current_period'])->toBe(['drafts_moved' => 2, 'returned_stay' => 1, 'reports_unchanged' => 1])
        ->and($impact['next_period'])->toBe(['drafts_moved' => 0, 'drafts_stay' => 2, 'reports_unchanged' => 1]);
    p5mvApprove(true);
    $published = $this->postJson('/api/v1/design/forms/youth_m/publish', [], p5mvAs($this->admin))->assertOk()->json();
    expect($published['moved_drafts'])->toBe(2)->and($published['moved_drafts'])->toBe($impact['current_period']['drafts_moved'])
        ->and(AuditLog::withoutGlobalScope('conference')->where('action', 'form.publish')->sole()->meta['moved_drafts'])->toBe(2);
    $new = $published['version'];

    // The filler's view: the new version, answers by key, the new field listed, nothing removed shown.
    $payload = $this->getJson("/api/v1/submissions/{$moving}", p5mvAs($this->pastor))->assertOk()->json('submission');
    expect($payload['form_version'])->toBe($new)
        ->and($payload['answers']['a'])->toBe(['a1' => 3, 'a2' => 2])
        ->and($payload['answers']['b'])->toBe(['b2' => 5])
        ->and($payload['answers']['c']['b1'])->toBe(4)
        ->and($payload['answers']['_meta']['new_fields'])->toBe(['a.a4'])
        ->and($payload['answers']['_meta'])->not->toHaveKey('removed')
        ->and($payload['version_moved'])->toMatchArray(['from_version' => $old->version, 'to_version' => $new, 'new_fields' => ['a.a4']])
        ->and(collect($payload['definition']['sections'][0]['rows'])->pluck('key')->all())->toBe(['a1', 'a2', 'a4']);
    $this->postJson("/api/v1/submissions/{$moving}/preview", [], p5mvAs($this->pastor))->assertOk()
        ->assertJsonMissingPath('answers._meta.removed');

    // Stored: the removed answer stays (unread); the revision copy keeps the whole report as it was.
    $stored = p5mvStored($moving);
    expect($stored->formVersion->version)->toBe($new)
        ->and($stored->answers['_meta']['removed'][(string) $old->version])->toBe(['a.a3' => 1]);
    $revision = p5mvIn(fn () => SubmissionRevision::query()->where('submission_id', $moving)->where('action', 'version_move')->sole());
    expect($revision->snapshot['answers']['a'])->toBe(['a1' => 3, 'a2' => 2, 'a3' => 1])
        ->and($revision->snapshot['form_version'])->toBe($old->version)
        ->and($revision->snapshot['removed'])->toBe(['a.a3']);
    expect(collect($this->getJson("/api/v1/submissions/{$moving}/revisions", p5mvAs($this->pastor))->assertOk()->json('data'))->pluck('action')->all())
        ->toContain('version_move');
    $audit = AuditLog::withoutGlobalScope('conference')->where('action', 'submission.version_move')->where('subject_id', (string) $moving)->sole()->meta;
    expect($audit)->toBe(['from_version' => $old->version, 'to_version' => $new, 'kept_copy_revision_id' => $revision->id, 'new_fields' => ['a.a4']])
        ->and(AuditLog::withoutGlobalScope('conference')->where('action', 'submission.version_move')->count())->toBe(2);
    $told = AppNotification::withoutGlobalScope('conference')->where('user_id', $this->pastor->id)->where('type', 'form_version_moved')->sole();
    expect($told->data)->toBe(['submission_id' => $moving, 'from_version' => $old->version, 'to_version' => $new])
        ->and(AppNotification::withoutGlobalScope('conference')->where('user_id', $this->second->id)->where('type', 'form_version_moved')->count())->toBe(1);

    // Returned and sent reports stay where they were.
    expect(p5mvStored($sent)->form_version_id)->toBe($old->id)
        ->and(p5mvStored($returned->id)->form_version_id)->toBe($old->id)
        ->and(p5mvStored($alsoMoving)->formVersion->version)->toBe($new);
});

test('an offline save against the old version is merged by key, never refused (D45)', function () {
    $id = p5mvDraft($this->pastor);
    $oldVersion = p5mvStored($id)->formVersion->version;
    $base = p5mvStored($id)->answers_version;
    p5mvReview();
    p5mvApprove(true);
    $this->postJson('/api/v1/design/forms/youth_m/publish', [], p5mvAs($this->admin))->assertOk()->assertJsonPath('moved_drafts', 1);

    // Online, on the new version, the new field gets a value.
    $online = $this->putJson("/api/v1/submissions/{$id}", [
        'answers' => ['a' => ['a4' => 6]], 'changed_paths' => ['a.a4'], 'base_version' => p5mvStored($id)->answers_version,
    ], p5mvAs($this->pastor))->assertOk()->json('submission');
    expect($online['answers']['a']['a4'])->toBe(6);

    // The phone was offline before the move: its batch is in the old shape, with the old paths.
    $old = p5mvAnswers();
    $old['a']['a2'] = 7;
    $old['a']['a3'] = 9;
    $old['b']['b1'] = 8;
    $merged = $this->putJson("/api/v1/submissions/{$id}", [
        'answers' => $old, 'changed_paths' => ['a.a2', 'a.a3', 'b.b1'], 'base_version' => $base, 'form_version' => $oldVersion,
    ], p5mvAs($this->pastor))->assertOk()->json('submission');
    expect($merged['answers']['a'])->toBe(['a1' => 3, 'a2' => 7, 'a4' => 6])
        ->and($merged['answers']['c']['b1'])->toBe(8)
        ->and($merged['answers']['_meta'])->not->toHaveKey('removed')
        ->and(p5mvStored($id)->answers['_meta']['removed'][(string) $oldVersion])->toBe(['a.a3' => 9]);

    // A whole old-shape document (no paths): the fields the new version added keep their values.
    $old['a']['a1'] = 5;
    $full = $this->putJson("/api/v1/submissions/{$id}", ['answers' => $old, 'form_version' => $oldVersion], p5mvAs($this->pastor))->assertOk()->json('submission');
    expect($full['answers']['a'])->toBe(['a1' => 5, 'a2' => 7, 'a4' => 6])
        ->and($full['answers']['c']['b1'])->toBe(8);

    // Saves from the current screen and from an unknown version work as before.
    $this->putJson("/api/v1/submissions/{$id}", ['answers' => $full['answers'], 'form_version' => $full['form_version']], p5mvAs($this->pastor))->assertOk();
    $this->putJson("/api/v1/submissions/{$id}", ['answers' => $full['answers'], 'form_version' => 999], p5mvAs($this->pastor))->assertOk();
    $this->postJson("/api/v1/submissions/{$id}/submit", [], p5mvAs($this->pastor))->assertOk()->assertJsonPath('submission.status', 'submitted');
});

test('without the owner\'s choice, or when the version applies later, nothing moves and the impact says so', function () {
    $id = p5mvDraft($this->pastor);
    $old = p5mvStored($id)->form_version_id;
    p5mvReview(laterAppliesFrom: true);
    expect($this->getJson('/api/v1/design/forms/youth_m/impact', p5mvAs($this->admin))->json('choices.current_period.drafts_moved'))->toBe(0);
    p5mvApprove(true);
    $this->postJson('/api/v1/design/forms/youth_m/publish', [], p5mvAs($this->admin))->assertOk()->assertJsonPath('moved_drafts', 0);
    expect(p5mvStored($id)->form_version_id)->toBe($old)
        ->and(AppNotification::withoutGlobalScope('conference')->where('type', 'form_version_moved')->exists())->toBeFalse();

    $definition = $this->getJson('/api/v1/design/forms/youth_m', p5mvAs($this->admin))->json('published.definition');
    $definition['sections'][0]['rows'][0]['label']['en'] = 'Next period only';
    unset($definition['applies_from']);
    $this->putJson('/api/v1/design/forms/youth_m/draft', ['definition' => $definition], p5mvAs($this->admin))->assertOk();
    $this->postJson('/api/v1/design/forms/youth_m/submit-review', [], p5mvAs($this->admin))->assertOk();
    p5mvApprove(false);
    $this->postJson('/api/v1/design/forms/youth_m/publish', [], p5mvAs($this->admin))->assertOk()->assertJsonPath('moved_drafts', 0);
    expect(p5mvStored($id)->form_version_id)->toBe($old)
        ->and($this->getJson("/api/v1/submissions/{$id}", p5mvAs($this->pastor))->json('submission.version_moved'))->toBeNull();
});

test('copy by key: matrix rows and columns, repeating rows, church rows, and giving never copied out of a giving section (D2)', function () {
    $label = fn (string $t) => ['en' => $t];
    $old = new Definition(['schema_version' => 2, 'key' => 'mv', 'title' => $label('MV'), 'cycle' => 'monthly', 'sections' => [
        ['key' => 'm', 'title' => $label('M'), 'layout' => 'matrix',
            'rows' => [['key' => 'r1', 'label' => $label('R1')], ['key' => 'r2', 'label' => $label('R2')]],
            'columns' => [['key' => 'x', 'label' => $label('X'), 'type' => 'integer'], ['key' => 'y', 'label' => $label('Y'), 'type' => 'integer']]],
        ['key' => 'rt', 'title' => $label('RT'), 'layout' => 'repeating_table',
            'columns' => [['key' => 'name', 'label' => $label('Name'), 'type' => 'text'], ['key' => 'amt', 'label' => $label('Amount'), 'type' => 'integer']]],
        ['key' => 'ct', 'title' => $label('CT'), 'layout' => 'church_table', 'columns' => [['key' => 'm1', 'label' => $label('M1'), 'type' => 'integer']]],
        ['key' => 'gv', 'title' => $label('Giving'), 'layout' => 'fields', 'personal_data' => 'giving', 'fields' => [
            ['key' => 'g1', 'type' => 'integer', 'label' => $label('G1')], ['key' => 'g2', 'type' => 'integer', 'label' => $label('G2')]]],
        ['key' => 'f', 'title' => $label('F'), 'layout' => 'fields', 'fields' => [['key' => 'f1', 'type' => 'integer', 'label' => $label('F1')]]],
    ]]);
    $new = new Definition(['schema_version' => 2, 'key' => 'mv', 'title' => $label('MV'), 'cycle' => 'monthly', 'sections' => [
        ['key' => 'm', 'title' => $label('M'), 'layout' => 'matrix',
            'rows' => [['key' => 'r1', 'label' => $label('R1')], ['key' => 'r3', 'label' => $label('R3')]],
            'columns' => [['key' => 'x', 'label' => $label('X'), 'type' => 'integer'], ['key' => 'z', 'label' => $label('Z'), 'type' => 'integer']]],
        ['key' => 'rt', 'title' => $label('RT'), 'layout' => 'repeating_table',
            'columns' => [['key' => 'name', 'label' => $label('Name'), 'type' => 'text'], ['key' => 'note', 'label' => $label('Note'), 'type' => 'text']]],
        ['key' => 'ct', 'title' => $label('CT'), 'layout' => 'church_table', 'columns' => [['key' => 'm1', 'label' => $label('M1'), 'type' => 'integer']]],
        // g1 moves out of the giving section; g2 is dropped; the giving section is gone.
        ['key' => 'f', 'title' => $label('F'), 'layout' => 'fields', 'fields' => [
            ['key' => 'f1', 'type' => 'integer', 'label' => $label('F1')], ['key' => 'g1', 'type' => 'integer', 'label' => $label('G1')]]],
    ]]);
    $answers = [
        'm' => ['r1' => ['x' => 1, 'y' => 2], 'r2' => ['x' => 3, 'y' => 4], '_totals' => ['x' => 4]],
        'rt' => [['name' => 'Ann', 'amt' => 5], ['name' => 'Bob', 'amt' => null]],
        'ct' => ['church_7' => ['_church_id' => 7, '_church_name' => 'Kisugu', 'm1' => 12]],
        'gv' => ['g1' => 100, 'g2' => 200],
        'f' => ['f1' => 9],
        '_meta' => ['scope' => 'district'],
    ];

    $carried = VersionMove::carry($old, $new, $answers);
    expect($carried['answers'])->toBe([
        'f' => ['f1' => 9],
        'm' => ['r1' => ['x' => 1]],
        'rt' => [['name' => 'Ann'], ['name' => 'Bob']],
        'ct' => ['church_7' => ['_church_id' => 7, '_church_name' => 'Kisugu', 'm1' => 12]],
        '_meta' => ['scope' => 'district'],
    ])
        ->and($carried['removed'])->toBe(['m.r1.y' => 2, 'm.r2' => ['x' => 3, 'y' => 4], 'rt.0.amt' => 5])
        // Giving answers are kept in the revision copy only, never copied into a section anyone may see.
        ->and($carried['dropped'])->toBe(['gv.g1', 'gv.g2'])
        ->and($carried['new_fields'])->toBe(['m.z', 'm.r3', 'rt.note'])
        ->and(json_encode($carried['answers']).json_encode($carried['removed']))->not->toContain('100')->not->toContain('200');

    // Stripped on every read.
    expect(VersionMove::unread(['a' => [], '_meta' => ['removed' => ['1' => ['a.x' => 1]], 'new_fields' => ['a.y']]]))
        ->toBe(['a' => [], '_meta' => ['new_fields' => ['a.y']]]);
});
