<?php

use App\Forms\CanonicalJson;
use App\Models\AuditLog;
use App\Models\Form;
use App\Models\FormAudience;
use App\Models\FormHomeStat;
use App\Models\FormVersion;
use App\Models\User;
use App\Support\CurrentConference;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;

/**
 * Phase 5, B9 (L150, design section 6): duplicate copies one version's definition into a new draft
 * form; export writes the `.cucform.json` file with a canonical checksum; import checks the file in
 * the contract's order and only ever creates a draft. Each is audited.
 */
beforeEach(function () {
    $this->admin = $this->makeUser('it_admin');
});

function p5ieAs(User $user): array
{
    Auth::forgetGuards();

    return test()->tokenHeaders($user);
}

function p5ieIn(callable $fn): mixed
{
    return app(CurrentConference::class)->within(test()->cuc()->id, $fn);
}

function p5ieExport(string $key, ?int $version = null): array
{
    $response = test()->get("/api/v1/design/forms/{$key}/export".($version ? "?version={$version}" : ''), p5ieAs(test()->admin))->assertOk();

    return json_decode($response->getContent(), true, flags: JSON_THROW_ON_ERROR);
}

function p5ieImport(array|string $file, array $body, string $name = 'form.cucform.json'): TestResponse
{
    $text = is_string($file) ? $file : json_encode($file, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    return test()->post('/api/v1/design/forms/import', $body + [
        'file' => UploadedFile::fake()->createWithContent($name, $text),
    ], p5ieAs(test()->admin));
}

/** The file with its definition changed and the checksum written again. */
function p5ieResign(array $file, callable $change): array
{
    $file['definition'] = $change($file['definition']);
    $file['checksum'] = CanonicalJson::checksum($file['definition']);

    return $file;
}

test('export writes the file of the newest version with its settings, no person in it, and audits it', function () {
    p5ieIn(fn () => FormHomeStat::query()->create([
        'form_id' => Form::query()->where('key', 'youth_q')->value('id'), 'field_key' => 'a.a1', 'kind' => 'kpi',
        'label' => ['en' => 'Societies'], 'total' => 'sum', 'sort' => 1, 'active' => true,
    ]));
    $form = p5ieIn(fn () => Form::query()->with('currentVersion')->where('key', 'youth_q')->firstOrFail());
    $published = $form->currentVersion;

    $response = $this->get('/api/v1/design/forms/youth_q/export', p5ieAs($this->admin))->assertOk();
    expect($response->headers->get('Content-Disposition'))->toBe('attachment; filename="youth_q.v'.$published->version.'.cucform.json"')
        ->and($response->headers->get('Content-Type'))->toContain('application/json');
    $file = json_decode($response->getContent(), true, flags: JSON_THROW_ON_ERROR);

    expect($file['format'])->toBe('cuc-form')
        ->and($file['format_version'])->toBe(1)
        ->and($file['app_version'])->toBe(config('cuc.app_version'))
        ->and($file['form'])->toBe(['key' => 'youth_q', 'display_name' => $form->display_name])
        ->and($file['version'])->toBe(['version' => $published->version, 'state' => 'published', 'applies_from' => $published->applies_from?->toDateString()])
        ->and($file['definition'])->toBe($published->definition)
        ->and($file['checksum'])->toBe(CanonicalJson::checksum($published->definition))
        ->and($file['settings']['owner_unit_key'])->toBe('youth_chaplaincy_music')
        ->and($file['settings']['home_stats'])->toBe([['field_key' => 'a.a1', 'kind' => 'kpi', 'label' => ['en' => 'Societies'], 'total' => 'sum', 'sort' => 1, 'active' => true]])
        ->and(collect($file['settings']['audiences'])->every(fn ($a) => array_keys($a) === ['relation', 'audience', 'unit_key', 'section_key']))->toBeTrue()
        ->and($response->getContent())->not->toContain($this->admin->name)
        ->and($response->getContent())->not->toContain('"created_by"')
        ->and($response->getContent())->not->toContain('conference_id');

    $audit = AuditLog::withoutGlobalScope('conference')->where('action', 'form.export')->sole();
    expect($audit->meta)->toBe(['version' => $published->version, 'checksum' => $file['checksum']])
        ->and($audit->user_id)->toBe($this->admin->id);

    $this->get('/api/v1/design/forms/youth_q/export?version=999', p5ieAs($this->admin))->assertNotFound();
});

test('export, import and export again give the same checksum, and the import is a draft of the form', function () {
    $file = p5ieExport('youth_q');
    $before = p5ieIn(fn () => Form::query()->where('key', 'youth_q')->firstOrFail());

    $result = p5ieImport($file, ['mode' => 'draft_of', 'key' => 'youth_q'])->assertCreated()->json();
    expect($result['form']['key'])->toBe('youth_q')
        ->and($result['form']['draft_version'])->toBe($file['version']['version'] + 1)
        ->and($result['form']['state'])->toBe('draft')
        ->and($result['form']['published_version'])->toBe($file['version']['version'])
        ->and($result['issues'])->toBeArray()
        ->and($result['warnings'])->toBe([]);

    $again = p5ieExport('youth_q');
    expect($again['version']['version'])->toBe($file['version']['version'] + 1)
        ->and($again['version']['state'])->toBe('draft')
        ->and($again['checksum'])->toBe($file['checksum'])
        ->and($again['definition'])->toBe($file['definition']);

    // Never published: the form's current version and status are as they were.
    $after = p5ieIn(fn () => Form::query()->where('key', 'youth_q')->firstOrFail());
    expect($after->current_version_id)->toBe($before->current_version_id)
        ->and($after->status)->toBe($before->status)
        ->and($after->draftVersion()->published_at)->toBeNull();

    $meta = AuditLog::withoutGlobalScope('conference')->where('action', 'form.import')->sole()->meta;
    expect($meta['after'])->toMatchArray(['key' => 'youth_q', 'owner' => 'youth_chaplaincy_music', 'version' => $file['version']['version'] + 1])
        ->and($meta['from'])->toBe(['form' => 'youth_q', 'version' => $file['version']['version']])
        ->and($meta['file_checksum'])->toBe($file['checksum']);

    // A second import while the draft is open: 409 draft_exists.
    p5ieImport($file, ['mode' => 'draft_of', 'key' => 'youth_q'])->assertStatus(409)->assertJsonPath('error.code', 'draft_exists');
    p5ieImport($file, ['mode' => 'draft_of', 'key' => 'no_such_form'])->assertNotFound();
    p5ieImport($file, ['mode' => 'draft_of'])->assertStatus(422)->assertJsonPath('error.code', 'validation_failed');
});

test('an import as a new form takes a free key, rewrites the definition key and never publishes', function () {
    $file = p5ieExport('youth_q');
    p5ieImport($file, ['mode' => 'new'])->assertStatus(422)->assertJsonPath('error.code', 'key_taken');
    // A soft-deleted form keeps its key too (M8).
    p5ieIn(fn () => Form::query()->create(['key' => 'p5_gone', 'name' => 'Gone', 'cycle' => 'quarterly', 'subject_level' => 'district', 'status' => 'draft'])->delete());
    p5ieImport($file, ['mode' => 'new', 'key' => 'p5_gone'])->assertStatus(422)->assertJsonPath('error.code', 'key_taken');

    $result = p5ieImport($file, ['mode' => 'new', 'key' => 'youth_q_copy'])->assertCreated()->json();
    expect($result['form']['key'])->toBe('youth_q_copy')
        ->and($result['form']['status'])->toBe('draft')
        ->and($result['form']['state'])->toBe('draft')
        ->and($result['form']['department_key'])->toBe('youth_chaplaincy_music')
        ->and($result['form']['published_version'])->toBeNull()
        ->and($result['form']['draft_version'])->toBe(1);
    $version = p5ieIn(fn () => Form::query()->where('key', 'youth_q_copy')->firstOrFail()->draftVersion());
    expect($version->definition['key'])->toBe('youth_q_copy')
        ->and($version->published_at)->toBeNull()
        ->and($version->state)->toBe(FormVersion::STATE_DRAFT)
        ->and($version->created_by)->toBe($this->admin->id)
        ->and(p5ieIn(fn () => FormVersion::query()->where('form_id', $version->form_id)->whereNotNull('published_at')->count()))->toBe(0);
    // Publishing it still needs the owner's approval.
    $this->postJson('/api/v1/design/forms/youth_q_copy/publish', [], p5ieAs($this->admin))->assertStatus(409)->assertJsonPath('error.code', 'not_approved');
});

test('the import checks run in order: size, type, parse, format, checksum, structure', function () {
    $file = p5ieExport('youth_q');
    $code = fn (TestResponse $r) => $r->assertStatus(422)->json('error.code');

    expect($code(p5ieImport(str_repeat(' ', 1048577), ['mode' => 'new', 'key' => 'p5_big'])))->toBe('file_too_large')
        ->and($code(p5ieImport($file, ['mode' => 'new', 'key' => 'p5_png'], 'form.png')))->toBe('invalid_file')
        ->and($code(p5ieImport('{"format": "cuc-form", ', ['mode' => 'new', 'key' => 'p5_bad'])))->toBe('invalid_file')
        ->and($code(p5ieImport(['format' => 'cuc-form', 'format_version' => 2] + $file, ['mode' => 'new', 'key' => 'p5_v2'])))->toBe('unsupported_format');

    // A label changed after the export: checksum_mismatch.
    $tampered = $file;
    $tampered['definition']['sections'][0]['rows'][0]['label']['en'] = 'Changed by hand';
    expect($code(p5ieImport($tampered, ['mode' => 'new', 'key' => 'p5_tampered'])))->toBe('checksum_mismatch');

    // A structural fault blocks with the issues; a strict one comes back in `issues`.
    $broken = p5ieResign($file, function (array $d) {
        $d['sections'][1]['key'] = $d['sections'][0]['key'];

        return $d;
    });
    $response = p5ieImport($broken, ['mode' => 'new', 'key' => 'p5_broken'])->assertStatus(422)->assertJsonPath('error.code', 'definition_invalid');
    expect(collect($response->json('error.details'))->pluck('code'))->toContain('duplicate_section_key');

    $unlabelled = p5ieResign($file, function (array $d) {
        $d['sections'][0]['rows'][0]['label']['en'] = '';

        return $d;
    });
    $result = p5ieImport($unlabelled, ['mode' => 'new', 'key' => 'p5_unlabelled'])->assertCreated()->json();
    expect(collect($result['issues'])->where('code', 'missing_label')->pluck('path')->all())->toContain('sections[0].rows[0].label');
    expect(p5ieIn(fn () => Form::query()->whereIn('key', ['p5_big', 'p5_png', 'p5_bad', 'p5_v2', 'p5_tampered', 'p5_broken'])->count()))->toBe(0);
});

test('a v1 file is accepted and upgraded; unknown units and refused Home statistics are dropped with warnings', function () {
    $v1 = json_decode(file_get_contents(database_path('forms/history/womens_ministries_q.v1.json')), true, flags: JSON_THROW_ON_ERROR);
    expect($v1['schema_version'] ?? 1)->toBe(1);
    $v1['key'] = 'p5_womens_v1';
    $file = [
        'format' => 'cuc-form', 'format_version' => 1, 'exported_at' => '2026-12-25T10:00:00+03:00', 'app_version' => '1.0.0',
        'form' => ['key' => 'womens_ministries_q', 'display_name' => null],
        'version' => ['version' => 1, 'state' => 'published', 'applies_from' => null],
        'definition' => $v1, 'checksum' => CanonicalJson::checksum($v1),
        'settings' => [
            'owner_unit_key' => 'no_such_unit',
            'audiences' => [
                ['relation' => 'recipient', 'audience' => 'unit', 'unit_key' => 'women_children', 'section_key' => null],
                ['relation' => 'viewer', 'audience' => 'unit', 'unit_key' => 'atlantis', 'section_key' => null],
                ['relation' => 'viewer', 'audience' => 'unit', 'unit_key' => 'president', 'section_key' => null],
            ],
            'home_stats' => [
                ['field_key' => 'no.such_field', 'kind' => 'kpi', 'label' => ['en' => 'Nothing'], 'total' => 'sum', 'sort' => 1, 'active' => true],
            ],
            'translations' => ['lg' => ['title' => 'Ekiwandiiko']],
        ],
    ];

    $result = p5ieImport($file, ['mode' => 'new'])->assertCreated()->json();
    expect($result['form']['key'])->toBe('p5_womens_v1')
        ->and($result['warnings'])->toContain(['code' => 'unknown_unit', 'key' => 'no_such_unit'])
        ->and($result['warnings'])->toContain(['code' => 'unknown_unit', 'key' => 'atlantis'])
        ->and($result['warnings'])->toContain(['code' => 'unknown_field', 'field_key' => 'no.such_field']);
    $form = p5ieIn(fn () => Form::query()->with('department')->where('key', 'p5_womens_v1')->firstOrFail());
    $draft = $form->draftVersion();
    expect($draft->definition['schema_version'])->toBe(2)
        // The owner: the file's unit is unknown, so the definition's.
        ->and($form->department?->key)->toBe($v1['owner_department'] ?? null)
        // Ticks are staged for the owner's approval, never applied on import (L147).
        ->and(p5ieIn(fn () => FormAudience::query()->where('form_id', $form->id)->count()))->toBe(0)
        ->and(collect($draft->staged_settings['audiences']['viewers'])->pluck('unit_key')->all())->toContain('president')
        ->and(collect($draft->staged_settings['audiences']['viewers'])->pluck('unit_key')->all())->not->toContain('atlantis')
        ->and($draft->staged_settings)->not->toHaveKey('home_stats');
});

test('Home statistics in a file are staged on the draft, checked as in the PUT', function () {
    $file = p5ieExport('youth_q');
    $file['settings']['home_stats'] = [
        ['field_key' => 'a.a1', 'kind' => 'kpi', 'label' => ['en' => 'Societies', 'lg' => 'Ebibiina'], 'total' => 'sum', 'sort' => 1, 'active' => true],
        ['field_key' => 'a_membership.total', 'kind' => 'bars_zone', 'label' => ['en' => 'Members'], 'total' => 'latest', 'sort' => 2, 'active' => true],
        ['field_key' => 'a.a1', 'kind' => 'line', 'label' => ['en' => ''], 'total' => 'sum'],
    ];
    $result = p5ieImport($file, ['mode' => 'draft_of', 'key' => 'youth_q'])->assertCreated()->json();
    expect($result['warnings'])->toBe([['code' => 'validation_failed', 'field_key' => 'a.a1']]);
    $draft = p5ieIn(fn () => Form::query()->where('key', 'youth_q')->firstOrFail()->draftVersion());
    expect($draft->staged_settings['home_stats'])->toBe([
        ['field_key' => 'a.a1', 'kind' => 'kpi', 'label' => ['en' => 'Societies', 'lg' => 'Ebibiina'], 'total' => 'sum', 'sort' => 1, 'active' => true],
        ['field_key' => 'a_membership.total', 'kind' => 'bars_zone', 'label' => ['en' => 'Members'], 'total' => 'latest', 'sort' => 2, 'active' => true],
    ])
        // Nothing live changes on import.
        ->and(p5ieIn(fn () => FormHomeStat::query()->where('form_id', $draft->form_id)->count()))->toBe(0);
});

test('duplicate copies the definition only, as version 1 of a new draft form, and audits it (L150)', function () {
    $source = p5ieIn(fn () => Form::query()->with('department')->where('key', 'youth_q')->firstOrFail());
    $governing = p5ieIn(fn () => $source->governingVersion());
    p5ieIn(fn () => FormHomeStat::query()->create([
        'form_id' => $source->id, 'field_key' => 'a.a1', 'kind' => 'kpi', 'label' => ['en' => 'Societies'], 'total' => 'sum', 'sort' => 1, 'active' => true,
    ]));

    $copy = $this->postJson('/api/v1/design/forms/youth_q/duplicate', ['key' => 'youth_q_camp', 'title' => 'YOUTH CAMP REPORT'], p5ieAs($this->admin))
        ->assertCreated()->json('form');
    expect($copy['key'])->toBe('youth_q_camp')
        ->and($copy['name'])->toBe('YOUTH CAMP REPORT')
        ->and($copy['status'])->toBe('draft')
        ->and($copy['department_key'])->toBe('youth_chaplaincy_music')
        ->and($copy['draft_version'])->toBe(1)
        ->and($copy['published_version'])->toBeNull();

    $form = p5ieIn(fn () => Form::query()->where('key', 'youth_q_camp')->firstOrFail());
    $draft = $form->draftVersion();
    $expected = $governing->definition;
    $expected['key'] = 'youth_q_camp';
    $expected['title'] = ['en' => 'YOUTH CAMP REPORT', 'lg' => null];
    $expected['owner_department'] = 'youth_chaplaincy_music';
    expect($draft->definition)->toBe($expected)
        ->and($draft->version)->toBe(1)
        ->and($draft->state)->toBe('draft')
        ->and($draft->staged_settings)->toBeNull()
        // Ticks and Home statistics stay with the source.
        ->and(p5ieIn(fn () => FormAudience::query()->where('form_id', $form->id)->count()))->toBe(0)
        ->and(p5ieIn(fn () => FormHomeStat::query()->where('form_id', $form->id)->count()))->toBe(0);
    $meta = AuditLog::withoutGlobalScope('conference')->where('action', 'form.duplicate')->sole()->meta;
    expect($meta)->toBe([
        'after' => ['key' => 'youth_q_camp', 'owner' => 'youth_chaplaincy_music', 'version' => 1, 'checksum' => $draft->checksum],
        'from' => ['form' => 'youth_q', 'version' => $governing->version],
    ]);

    // Another owner, an older version, and the refusals.
    $other = $this->postJson('/api/v1/design/forms/youth_q/duplicate', [
        'key' => 'youth_q_women', 'title' => 'COPY', 'title_lg' => 'KOPI', 'owner_unit_key' => 'women_children', 'from_version' => 1,
    ], p5ieAs($this->admin))->assertCreated()->json('form');
    expect($other['department_key'])->toBe('women_children');
    $otherDraft = p5ieIn(fn () => Form::query()->where('key', 'youth_q_women')->firstOrFail()->draftVersion());
    expect($otherDraft->definition['owner_department'])->toBe('women_children')
        ->and($otherDraft->definition['title'])->toBe(['en' => 'COPY', 'lg' => 'KOPI']);
    $this->postJson('/api/v1/design/forms/youth_q/duplicate', ['key' => 'youth_m', 'title' => 'Taken'], p5ieAs($this->admin))
        ->assertStatus(422)->assertJsonPath('error.code', 'key_taken');
    $this->postJson('/api/v1/design/forms/youth_q/duplicate', ['key' => 'p5_dup_x', 'title' => 'X', 'from_version' => 99], p5ieAs($this->admin))
        ->assertNotFound();
    $this->postJson('/api/v1/design/forms/youth_q/duplicate', ['key' => 'p5_dup_y', 'title' => 'Y', 'owner_unit_key' => 'atlantis'], p5ieAs($this->admin))
        ->assertStatus(422)->assertJsonPath('error.code', 'validation_failed');
});

test('duplicate, export and import are the IT admin\'s only', function () {
    $director = $this->makeUser('departmental_director');
    $this->postToUnit($director, 'youth_chaplaincy_music');
    $file = p5ieExport('youth_q');
    foreach ([$director, $this->makeUser('president')] as $user) {
        $this->postJson('/api/v1/design/forms/youth_q/duplicate', ['key' => 'p5_no', 'title' => 'No'], p5ieAs($user))->assertForbidden();
        $this->get('/api/v1/design/forms/youth_q/export', p5ieAs($user))->assertForbidden();
        $this->post('/api/v1/design/forms/import', ['mode' => 'new', 'key' => 'p5_no',
            'file' => UploadedFile::fake()->createWithContent('f.cucform.json', json_encode($file))], p5ieAs($user))->assertForbidden();
    }
});
