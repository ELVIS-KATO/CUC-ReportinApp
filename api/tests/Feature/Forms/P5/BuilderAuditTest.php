<?php

use App\Models\AuditLog;
use App\Models\Form;
use App\Models\FormDraftSave;
use App\Models\User;
use App\Support\CurrentConference;
use Illuminate\Support\Facades\Auth;

/**
 * Phase 5, B3 and B4 (design section 7): each builder and review action writes one audit row with
 * its before and after; a draft save keeps the definition it replaced in form_draft_saves.
 */
function p5auAs(User $user): array
{
    Auth::forgetGuards();

    return test()->tokenHeaders($user);
}

function p5auLast(string $action): array
{
    $rows = AuditLog::withoutGlobalScope('conference')->where('action', $action)->orderBy('id')->get();
    expect($rows)->toHaveCount(1);

    return $rows->first()->meta;
}

test('draft saves keep what they replaced and audit the changed paths', function () {
    $admin = $this->makeUser('it_admin');
    $definition = $this->getJson('/api/v1/design/forms/youth_q', p5auAs($admin))->json('published.definition');
    $first = $definition;
    $first['sections'][0]['rows'][0]['label']['en'] = 'First edit';
    $this->putJson('/api/v1/design/forms/youth_q/draft', ['definition' => $first], p5auAs($admin))->assertOk();
    $created = AuditLog::withoutGlobalScope('conference')->where('action', 'form.draft.save')->sole()->meta;
    expect($created['seq'])->toBe(0)
        ->and($created['changes'])->toBe([[
            'path' => 'sections[a].rows[a1].label.en', 'kind' => 'changed',
            'before' => $definition['sections'][0]['rows'][0]['label']['en'], 'after' => 'First edit',
        ]])
        ->and(FormDraftSave::withoutGlobalScope('conference')->count())->toBe(0);

    $second = $first;
    $second['sections'][0]['rows'][0]['label']['en'] = 'Second edit';
    array_splice($second['sections'][0]['rows'], 1, 0, [['key' => 'p5_new', 'type' => 'integer', 'label' => ['en' => 'New row']]]);
    $this->putJson('/api/v1/design/forms/youth_q/draft', ['definition' => $second], p5auAs($admin))->assertOk();

    $save = FormDraftSave::withoutGlobalScope('conference')->sole();
    expect($save->seq)->toBe(1)
        ->and($save->definition['sections'][0]['rows'][0]['label']['en'])->toBe('First edit')
        ->and($save->saved_by)->toBe($admin->id);
    $meta = AuditLog::withoutGlobalScope('conference')->where('action', 'form.draft.save')->orderByDesc('id')->first()->meta;
    expect($meta['seq'])->toBe(1)
        ->and(collect($meta['changes'])->map(fn ($c) => $c['kind'].' '.$c['path'])->all())
        ->toEqualCanonicalizing(['changed sections[a].rows[a1].label.en', 'added sections[a].rows[p5_new]'])
        ->and($meta)->not->toHaveKey('truncated');
});

test('submit, withdraw, approve, request changes and publish each write one audit row with before and after', function () {
    $admin = $this->makeUser('it_admin');
    $owner = $this->makeUser('departmental_director');
    $this->postToUnit($owner, 'youth_chaplaincy_music');
    $definition = $this->getJson('/api/v1/design/forms/youth_q', p5auAs($admin))->json('published.definition');
    $definition['sections'][0]['rows'][0]['label']['en'] = 'Audited';
    $this->putJson('/api/v1/design/forms/youth_q/draft', ['definition' => $definition], p5auAs($admin))->assertOk();
    $draft = fn () => app(CurrentConference::class)->within($this->cuc()->id, fn () => Form::query()->where('key', 'youth_q')->firstOrFail()->draftVersion());

    $this->postJson('/api/v1/design/forms/youth_q/submit-review', [], p5auAs($admin))->assertOk();
    $this->postJson('/api/v1/design/forms/youth_q/withdraw-review', [], p5auAs($admin))->assertOk();
    expect(p5auLast('form.review.withdraw'))->toMatchArray(['version' => $draft()->version, 'before' => ['state' => 'in_review'], 'after' => ['state' => 'draft']]);

    $this->postJson('/api/v1/design/forms/youth_q/submit-review', [], p5auAs($admin))->assertOk();
    $this->postJson("/api/v1/form-reviews/{$draft()->id}/request-changes", ['note' => 'Wording'], p5auAs($owner))->assertCreated();
    expect(p5auLast('form.review.request_changes'))->toMatchArray(['version' => $draft()->version, 'checksum' => $draft()->checksum, 'applies_to_current_period' => false, 'note' => 'Wording']);

    $this->postJson('/api/v1/design/forms/youth_q/submit-review', [], p5auAs($admin))->assertOk();
    $submits = AuditLog::withoutGlobalScope('conference')->where('action', 'form.review.submit')->get();
    expect($submits)->toHaveCount(3)
        ->and($submits->last()->meta)->toMatchArray(['checksum' => $draft()->checksum, 'before' => ['state' => 'draft'], 'after' => ['state' => 'in_review']]);

    $this->postJson("/api/v1/form-reviews/{$draft()->id}/approve", ['checksum' => $draft()->checksum, 'applies_to_current_period' => true, 'note' => 'Fine'], p5auAs($owner))->assertCreated();
    expect(p5auLast('form.review.approve'))->toMatchArray(['applies_to_current_period' => true, 'note' => 'Fine']);

    $old = app(CurrentConference::class)->within($this->cuc()->id, fn () => Form::query()->where('key', 'youth_q')->firstOrFail()->currentVersion->version);
    $version = $draft()->version;
    $this->postJson('/api/v1/design/forms/youth_q/publish', [], p5auAs($admin))->assertOk();
    $publish = p5auLast('form.publish');
    expect($publish['before'])->toBe(['current_version' => $old, 'status' => 'published'])
        ->and($publish['after'])->toBe(['current_version' => $version, 'status' => 'published'])
        ->and($publish['moved_drafts'])->toBe(0)
        ->and(collect($publish['changes'])->pluck('path')->all())->toBe(['sections[a].rows[a1].label.en']);

    // No answer and no figure ever reaches the audit: definitions hold none.
    $create = AuditLog::withoutGlobalScope('conference')->whereIn('action', ['form.review.approve', 'form.publish'])->get();
    expect($create->every(fn ($row) => ! array_key_exists('answers', $row->meta)))->toBeTrue();
});
