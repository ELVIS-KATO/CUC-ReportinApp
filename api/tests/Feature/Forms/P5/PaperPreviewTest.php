<?php

use App\Models\AuditLog;
use App\Models\Form;
use App\Models\Metric;
use App\Models\Submission;
use App\Models\SubmissionRevision;
use App\Models\User;
use App\Services\Forms\FormImpact;
use App\Support\CurrentConference;
use Illuminate\Support\Facades\Auth;

/**
 * Phase 5, B10 (L151): the builder's paper preview is the L109 paper model of a definition filled
 * with sample answers, marked "Sample", with no reference, verify code or QR code. Nothing is
 * stored and nothing is audited.
 */
beforeEach(function () {
    $this->admin = $this->makeUser('it_admin');
});

function p5ppAs(User $user): array
{
    Auth::forgetGuards();

    return test()->tokenHeaders($user);
}

function p5ppIn(callable $fn): mixed
{
    return app(CurrentConference::class)->within(test()->cuc()->id, $fn);
}

/** Rows of every table written so far, as counts, to prove a preview stores nothing. */
function p5ppCounts(): array
{
    return p5ppIn(fn () => [
        'submissions' => Submission::query()->withTrashed()->count(),
        'revisions' => SubmissionRevision::query()->count(),
        'metrics' => Metric::query()->withTrashed()->count(),
        'audit' => AuditLog::withoutGlobalScope('conference')->count(),
    ]);
}

test('the preview is the paper model of the sample answers, marked sample, with no reference, verify code or QR code', function () {
    $before = p5ppCounts();
    $paper = $this->postJson('/api/v1/design/forms/youth_q/paper-preview', [
        'answers' => [
            'a' => ['a1' => 12],
            'a_membership' => ['adventurer' => ['male' => 3, 'female' => 4, 'total' => 999]],
        ],
    ], p5ppAs($this->admin))->assertOk()->json('paper');

    $form = p5ppIn(fn () => Form::query()->with('currentVersion')->where('key', 'youth_q')->firstOrFail());
    $quarter = p5ppIn(fn () => FormImpact::currentPeriod('quarterly', $form->conference_id));
    expect(array_keys($paper))->toEqualCanonicalizing([
        'model', 'sample', 'locale', 'form', 'submission', 'page', 'letterhead', 'title', 'subtitle', 'title_block',
        'meta', 'blocks', 'footer', 'qr', 'warnings',
    ])
        ->and($paper['sample'])->toBeTrue()
        ->and($paper['model'])->toBe(1)
        ->and($paper['form'])->toBe(['key' => 'youth_q', 'version' => $form->currentVersion->version, 'entry_mode' => 'district'])
        ->and($paper['submission'])->toBe(['id' => null, 'status' => 'sample', 'revision' => null, 'latest_revision' => null])
        ->and($paper['footer']['reference_no'])->toBeNull()
        ->and($paper['footer']['version'])->toBeNull()
        ->and($paper['footer']['verify'])->toBeNull()
        ->and($paper['footer']['edited'])->toBeNull()
        ->and($paper['qr'])->toBeNull()
        ->and($paper['warnings'])->toBe([])
        ->and($paper['page']['size'])->toBe('A4')
        // The header's period source prints the current period; every other source is dotted.
        ->and($paper['title_block'])->toBe([
            ['label' => 'QUARTER / YEAR', 'value' => $quarter->label],
            ['label' => 'DISTRICT', 'value' => null],
            ['label' => 'SUBMITTED BY', 'value' => null],
        ])
        ->and($paper['meta']['period'])->toBe($quarter->label)
        ->and($paper['meta']['subject'])->toBe('')
        ->and($paper['meta']['submitted_by'])->toBeNull();

    // The typed figures print, and the calculated total is worked out as a save would (3 + 4).
    $rows = collect(paperTables($paper))->firstWhere('section', 'a_membership');
    $adventurer = collect($rows['rows'])->first(fn ($row) => collect($row['cells'])->pluck('text')->contains('Adventurer'));
    expect(collect($adventurer['cells'])->pluck('text')->all())->toContain('3', '4', '7')
        ->and(collect($adventurer['cells'])->pluck('text')->all())->not->toContain('999');
    expect(json_encode($paper))->toContain('"12"');

    expect(p5ppCounts())->toBe($before);
});

test('a definition from the canvas is drawn; one that fails the structural checks is definition_invalid', function () {
    $definition = $this->getJson('/api/v1/design/forms/youth_q', p5ppAs($this->admin))->json('published.definition');
    $definition['sections'][] = ['key' => 'p5_new', 'title' => ['en' => 'NEW SECTION FROM THE CANVAS'], 'layout' => 'fields',
        'fields' => [['key' => 'p5_n', 'type' => 'integer', 'label' => ['en' => 'A new number']]]];
    $paper = $this->postJson('/api/v1/design/forms/youth_q/paper-preview', ['definition' => $definition, 'answers' => ['p5_new' => ['p5_n' => 41]]], p5ppAs($this->admin))
        ->assertOk()->json('paper');
    $titles = collect($paper['blocks'])->where('kind', 'section_title')->pluck('title')->all();
    expect($titles)->toContain('NEW SECTION FROM THE CANVAS')
        ->and(json_encode($paper))->toContain('"41"');

    $broken = $definition;
    $broken['sections'][1]['key'] = $broken['sections'][0]['key'];
    $response = $this->postJson('/api/v1/design/forms/youth_q/paper-preview', ['definition' => $broken], p5ppAs($this->admin))
        ->assertStatus(422)->assertJsonPath('error.code', 'definition_invalid');
    expect(collect($response->json('error.details'))->pluck('code'))->toContain('duplicate_section_key');

    // Answers the engine cannot read are drawn as they are, never a 500.
    $this->postJson('/api/v1/design/forms/youth_q/paper-preview', ['answers' => ['a' => 'not a section', 'a_membership' => ['adventurer' => 'x']]], p5ppAs($this->admin))
        ->assertOk()->assertJsonPath('paper.sample', true);
});

test('sign-off lines print dotted, the unpublished version is the default, and the locale is an enabled language', function () {
    $definition = $this->getJson('/api/v1/design/forms/land_q', p5ppAs($this->admin))->json('published.definition');
    $definition['title']['en'] = 'LAND REPORT FROM THE DRAFT';
    $this->putJson('/api/v1/design/forms/land_q/draft', ['definition' => $definition], p5ppAs($this->admin))->assertOk();

    $paper = $this->postJson('/api/v1/design/forms/land_q/paper-preview', [], p5ppAs($this->admin))->assertOk()->json('paper');
    $draft = p5ppIn(fn () => Form::query()->where('key', 'land_q')->firstOrFail()->draftVersion());
    expect($paper['title'])->toBe('LAND REPORT FROM THE DRAFT')
        ->and($paper['form']['version'])->toBe($draft->version);
    $signOff = collect($paper['blocks'])->firstWhere('kind', 'sign_off');
    expect($signOff)->not->toBeNull()
        ->and(collect($signOff['entries'])->pluck('name')->filter()->all())->toBe([])
        ->and(collect($signOff['entries'])->pluck('at')->filter()->all())->toBe([]);

    $this->postJson('/api/v1/design/forms/land_q/paper-preview', ['locale' => 'xx'], p5ppAs($this->admin))
        ->assertStatus(422)->assertJsonPath('error.code', 'validation_failed');
});

test('the paper preview is the IT admin\'s only', function () {
    $director = $this->makeUser('departmental_director');
    $this->postToUnit($director, 'youth_chaplaincy_music');
    foreach ([$director, $this->makeUser('president'), $this->makeUser('district_pastor', $this->district('Makerere'))] as $user) {
        $this->postJson('/api/v1/design/forms/youth_q/paper-preview', [], p5ppAs($user))->assertForbidden();
    }
});
