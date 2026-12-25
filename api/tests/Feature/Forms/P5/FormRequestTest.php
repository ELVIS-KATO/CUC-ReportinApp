<?php

use App\Models\AppNotification;
use App\Models\AuditLog;
use App\Models\Form;
use App\Models\FormRequest;
use App\Models\FormRequestFile;
use App\Models\User;
use App\Support\CurrentConference;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

/**
 * Phase 5, B5 (D4, L142, L155; design section 8 item 10): a unit's requests to the IT admin, the
 * paper scans on them (JPEG, PNG or PDF, 5 MB, 10 a request), who sees the scans, and the status
 * flow open → building → in review → approved → published with its side exits.
 */
beforeEach(function () {
    Storage::fake();
    $this->admin = $this->makeUser('it_admin');
    $this->director = $this->makeUser('departmental_director');
    $this->postToUnit($this->director, 'youth_chaplaincy_music'); // owns youth_q and youth_m
});

function p5rqAs(User $user): array
{
    Auth::forgetGuards();

    return test()->tokenHeaders($user);
}

function p5rqIn(callable $fn): mixed
{
    return app(CurrentConference::class)->within(test()->cuc()->id, $fn);
}

/** A request made through the API by the user (default: the youth director). */
function p5rqMake(array $body = [], ?User $by = null): array
{
    return test()->postJson('/api/v1/form-requests', $body + [
        'kind' => 'new', 'unit_key' => 'youth_chaplaincy_music', 'title' => 'Youth camp report', 'details' => 'The paper copy is attached.',
    ], p5rqAs($by ?? test()->director))->assertCreated()->json('request');
}

function p5rqUpload(int $id, UploadedFile $file, ?User $by = null): TestResponse
{
    return test()->post("/api/v1/form-requests/{$id}/files", ['file' => $file], p5rqAs($by ?? test()->director));
}

test('a unit member makes a request; the IT admins are told; only the unit and the IT admin list it', function () {
    $request = p5rqMake();
    expect($request['status'])->toBe('open')
        ->and($request['kind'])->toBe('new')
        ->and($request['unit']['key'])->toBe('youth_chaplaincy_music')
        ->and($request['form'])->toBeNull()
        ->and($request['requested_by']['id'])->toBe($this->director->id)
        ->and($request['files'])->toBe([])
        ->and(AppNotification::withoutGlobalScope('conference')->where('user_id', $this->admin->id)->where('type', 'form_request_made')
            ->where('data->request_id', $request['id'])->exists())->toBeTrue();
    $audit = AuditLog::withoutGlobalScope('conference')->where('action', 'form_request.create')->sole();
    expect($audit->meta['before'])->toBe(['status' => null])->and($audit->meta['after'])->toBe(['status' => 'open'])
        ->and($audit->subject_type)->toBe('form_request');

    expect(collect($this->getJson('/api/v1/form-requests', p5rqAs($this->director))->assertOk()->json('data'))->pluck('id')->all())->toBe([$request['id']]);
    $other = $this->makeUser('departmental_director');
    $this->postToUnit($other, 'women_children');
    $this->getJson('/api/v1/form-requests', p5rqAs($other))->assertOk()->assertJsonPath('data', []);
    expect(collect($this->getJson('/api/v1/design/requests', p5rqAs($this->admin))->assertOk()->json('data'))->pluck('id')->all())->toContain($request['id']);
    $this->getJson('/api/v1/design/requests?status=declined', p5rqAs($this->admin))->assertOk()->assertJsonPath('data', []);
    $this->getJson('/api/v1/design/requests?kind=new&status=open', p5rqAs($this->admin))->assertOk()->assertJsonPath('data.0.id', $request['id']);
    $this->getJson('/api/v1/design/requests?status=nonsense', p5rqAs($this->admin))->assertStatus(422);
});

test('who may ask: the unit\'s own members, and only the owner about an existing form (L155)', function () {
    $body = ['kind' => 'change', 'unit_key' => 'youth_chaplaincy_music', 'form_key' => 'youth_q', 'title' => 'Fix a label', 'details' => 'Row 1 wording'];
    $this->postJson('/api/v1/form-requests', $body, p5rqAs($this->director))->assertCreated()->assertJsonPath('request.form.key', 'youth_q');

    // Not the caller's unit, the IT admin, a pastor: 403.
    $this->postJson('/api/v1/form-requests', ['unit_key' => 'women_children'] + $body, p5rqAs($this->director))->assertForbidden();
    $this->postJson('/api/v1/form-requests', $body, p5rqAs($this->admin))->assertForbidden();
    $this->postJson('/api/v1/form-requests', $body, p5rqAs($this->makeUser('district_pastor', $this->district('Makerere'))))->assertForbidden();
    $this->getJson('/api/v1/form-requests', p5rqAs($this->admin))->assertForbidden();

    // Another unit asking about youth_q: not_owner.
    $other = $this->makeUser('departmental_director');
    $this->postToUnit($other, 'women_children');
    foreach (['change', 'retire', 'settings'] as $kind) {
        $this->postJson('/api/v1/form-requests', ['kind' => $kind, 'unit_key' => 'women_children'] + $body, p5rqAs($other))
            ->assertForbidden()->assertJsonPath('error.code', 'not_owner');
    }
    // An officer asks for their office's form.
    $president = $this->makeUser('president');
    $this->postJson('/api/v1/form-requests', ['unit_key' => 'president', 'form_key' => 'church_monthly'] + $body, p5rqAs($president))->assertCreated();

    // Shape errors.
    $this->postJson('/api/v1/form-requests', ['kind' => 'change', 'form_key' => null] + $body, p5rqAs($this->director))
        ->assertStatus(422)->assertJsonPath('error.code', 'validation_failed');
    $this->postJson('/api/v1/form-requests', ['kind' => 'new'] + $body, p5rqAs($this->director))
        ->assertStatus(422)->assertJsonPath('error.code', 'validation_failed');
    $this->postJson('/api/v1/form-requests', ['form_key' => 'no_such_form'] + $body, p5rqAs($this->director))
        ->assertStatus(422)->assertJsonPath('error.code', 'unknown_form');
    $this->postJson('/api/v1/form-requests', ['kind' => 'rename'] + $body, p5rqAs($this->director))->assertStatus(422);
    $this->postJson('/api/v1/form-requests', ['title' => str_repeat('x', 201)] + $body, p5rqAs($this->director))->assertStatus(422);
    $this->postJson('/api/v1/form-requests', ['details' => ''] + $body, p5rqAs($this->director))->assertStatus(422);
});

test('scans: JPEG, PNG or PDF of at most 5 MB, ten a request, stored privately with their checksum', function () {
    $request = p5rqMake();
    $pdf = UploadedFile::fake()->create('Youth camp paper.pdf', 120, 'application/pdf');
    $file = p5rqUpload($request['id'], $pdf)->assertCreated()->json('file');
    expect($file['name'])->toBe('Youth camp paper.pdf')
        ->and($file['mime'])->toBe('application/pdf')
        ->and($file['size'])->toBe(120 * 1024)
        ->and($file['uploaded_by']['id'])->toBe($this->director->id);
    $row = p5rqIn(fn () => FormRequestFile::query()->findOrFail($file['id']));
    expect($row->checksum)->toBe(hash_file('sha256', $pdf->getRealPath()))
        ->and(str_starts_with($row->path, "form-requests/{$request['id']}/"))->toBeTrue();
    Storage::assertExists($row->path);
    expect(AuditLog::withoutGlobalScope('conference')->where('action', 'form_request.file_add')->sole()->meta['file'])
        ->toBe(['name' => 'Youth camp paper.pdf', 'checksum' => $row->checksum]);

    p5rqUpload($request['id'], UploadedFile::fake()->create('page.jpg', 50, 'image/jpeg'))->assertCreated();
    p5rqUpload($request['id'], UploadedFile::fake()->create('page.png', 50, 'image/png'))->assertCreated();
    p5rqUpload($request['id'], UploadedFile::fake()->create('notes.txt', 5, 'text/plain'))
        ->assertStatus(422)->assertJsonPath('error.code', 'validation_failed');
    p5rqUpload($request['id'], UploadedFile::fake()->create('huge.pdf', 5121, 'application/pdf'))
        ->assertStatus(422)->assertJsonPath('error.code', 'validation_failed');
    $this->post("/api/v1/form-requests/{$request['id']}/files", [], p5rqAs($this->director))->assertStatus(422);

    for ($n = 4; $n <= 10; $n++) {
        p5rqUpload($request['id'], UploadedFile::fake()->create("page{$n}.pdf", 10, 'application/pdf'))->assertCreated();
    }
    p5rqUpload($request['id'], UploadedFile::fake()->create('page11.pdf', 10, 'application/pdf'))
        ->assertStatus(422)->assertJsonPath('error.code', 'too_many_files');
    expect($this->getJson('/api/v1/form-requests', p5rqAs($this->director))->json('data.0.files'))->toHaveCount(10);

    // Another unit's director cannot add to it.
    $other = $this->makeUser('departmental_director');
    $this->postToUnit($other, 'women_children');
    p5rqUpload($request['id'], UploadedFile::fake()->create('x.pdf', 10, 'application/pdf'), $other)->assertForbidden();
    p5rqUpload(999999, UploadedFile::fake()->create('x.pdf', 10, 'application/pdf'))->assertNotFound();
});

test('a scan is read by the requesting unit and the IT admin only', function () {
    $request = p5rqMake();
    $file = p5rqUpload($request['id'], UploadedFile::fake()->createWithContent('paper.pdf', '%PDF-1.4 sample'))->assertCreated()->json('file');
    $url = "/api/v1/form-requests/{$request['id']}/files/{$file['id']}";

    $own = $this->get($url, p5rqAs($this->director))->assertOk();
    expect($own->streamedContent())->toBe('%PDF-1.4 sample');
    $this->get($url, p5rqAs($this->admin))->assertOk();

    $other = $this->makeUser('departmental_director');
    $this->postToUnit($other, 'women_children');
    $this->getJson($url, p5rqAs($other))->assertForbidden();
    $this->getJson($url, p5rqAs($this->makeUser('district_pastor', $this->district('Makerere'))))->assertForbidden();
    $this->getJson($url, p5rqAs($this->makeUser('president')))->assertForbidden();
    $this->getJson("/api/v1/form-requests/{$request['id']}/files/999999", p5rqAs($this->director))->assertNotFound();

    // A file of another request is not reachable through this one.
    $second = p5rqMake(['title' => 'Second']);
    $this->getJson("/api/v1/form-requests/{$second['id']}/files/{$file['id']}", p5rqAs($this->director))->assertNotFound();
});

test('a scan is removed only while the request is open, as a soft delete that keeps the stored copy', function () {
    $request = p5rqMake();
    $file = p5rqUpload($request['id'], UploadedFile::fake()->create('one.pdf', 10, 'application/pdf'))->json('file');
    $kept = p5rqUpload($request['id'], UploadedFile::fake()->create('two.pdf', 10, 'application/pdf'))->json('file');
    $other = $this->makeUser('departmental_director');
    $this->postToUnit($other, 'women_children');
    $this->deleteJson("/api/v1/form-requests/{$request['id']}/files/{$file['id']}", [], p5rqAs($other))->assertForbidden();

    $this->deleteJson("/api/v1/form-requests/{$request['id']}/files/{$file['id']}", [], p5rqAs($this->director))->assertOk()->assertJsonPath('ok', true);
    $row = p5rqIn(fn () => FormRequestFile::withTrashed()->findOrFail($file['id']));
    expect($row->trashed())->toBeTrue();
    Storage::assertExists($row->path);
    expect(collect($this->getJson('/api/v1/form-requests', p5rqAs($this->director))->json('data.0.files'))->pluck('id')->all())->toBe([$kept['id']])
        ->and(AuditLog::withoutGlobalScope('conference')->where('action', 'form_request.file_remove')->sole()->meta['file']['name'])->toBe('one.pdf');
    $this->getJson("/api/v1/form-requests/{$request['id']}/files/{$file['id']}", p5rqAs($this->director))->assertNotFound();

    // Accepted: the IT admin is building from it; files may still be added, no longer removed.
    $this->postJson("/api/v1/design/requests/{$request['id']}/accept", [], p5rqAs($this->admin))->assertOk();
    $this->deleteJson("/api/v1/form-requests/{$request['id']}/files/{$kept['id']}", [], p5rqAs($this->director))
        ->assertStatus(409)->assertJsonPath('error.code', 'request_closed');
    p5rqUpload($request['id'], UploadedFile::fake()->create('three.pdf', 10, 'application/pdf'))->assertCreated();
});

test('accept, decline and withdraw follow the status flow; a closed request takes nothing more', function () {
    $request = p5rqMake();
    $accepted = $this->postJson("/api/v1/design/requests/{$request['id']}/accept", [], p5rqAs($this->admin))->assertOk()->json('request');
    expect($accepted['status'])->toBe('building')->and($accepted['decided_by']['id'])->toBe($this->admin->id);
    $this->postJson("/api/v1/design/requests/{$request['id']}/accept", [], p5rqAs($this->admin))
        ->assertStatus(409)->assertJsonPath('error.code', 'request_closed');
    expect(AuditLog::withoutGlobalScope('conference')->where('action', 'form_request.accept')->sole()->meta)
        ->toBe(['before' => ['status' => 'open'], 'after' => ['status' => 'building']]);

    $this->postJson("/api/v1/design/requests/{$request['id']}/decline", [], p5rqAs($this->admin))->assertStatus(422);
    $declined = $this->postJson("/api/v1/design/requests/{$request['id']}/decline", ['note' => 'Use the existing youth report.'], p5rqAs($this->admin))
        ->assertOk()->json('request');
    expect($declined['status'])->toBe('declined')->and($declined['decision_note'])->toBe('Use the existing youth report.')
        ->and(AppNotification::withoutGlobalScope('conference')->where('user_id', $this->director->id)->where('type', 'form_request_decided')->exists())->toBeTrue();
    $this->postJson("/api/v1/design/requests/{$request['id']}/decline", ['note' => 'Again'], p5rqAs($this->admin))
        ->assertStatus(409)->assertJsonPath('error.code', 'request_closed');
    $this->postJson("/api/v1/form-requests/{$request['id']}/withdraw", [], p5rqAs($this->director))
        ->assertStatus(409)->assertJsonPath('error.code', 'request_closed');
    p5rqUpload($request['id'], UploadedFile::fake()->create('late.pdf', 10, 'application/pdf'))
        ->assertStatus(409)->assertJsonPath('error.code', 'request_closed');

    // Withdrawn by the unit: closed too; only its own unit may withdraw.
    $second = p5rqMake(['title' => 'Second']);
    $other = $this->makeUser('departmental_director');
    $this->postToUnit($other, 'women_children');
    $this->postJson("/api/v1/form-requests/{$second['id']}/withdraw", [], p5rqAs($other))->assertForbidden();
    $this->postJson("/api/v1/form-requests/{$second['id']}/withdraw", [], p5rqAs($this->director))->assertOk()->assertJsonPath('request.status', 'withdrawn');
    $this->postJson("/api/v1/design/requests/{$second['id']}/accept", [], p5rqAs($this->admin))->assertStatus(409);
    $this->postJson('/api/v1/design/requests/999999/accept', [], p5rqAs($this->admin))->assertNotFound();
    // Only the IT admin decides.
    $this->postJson("/api/v1/design/requests/{$request['id']}/accept", [], p5rqAs($this->director))->assertForbidden();
});

test('a new-form request goes all the way: building, in review, approved, published', function () {
    $request = p5rqMake();
    $this->postJson('/api/v1/design/forms', [
        'key' => 'p5_rq_camp', 'title' => 'YOUTH CAMP REPORT', 'cycle' => 'quarterly', 'subject_level' => 'district',
        'template' => 'starter_departmental_q', 'request_id' => $request['id'],
    ], p5rqAs($this->admin))->assertCreated()->assertJsonPath('department_key', 'youth_chaplaincy_music');
    $status = fn () => collect($this->getJson('/api/v1/form-requests', p5rqAs($this->director))->json('data'))->firstWhere('id', $request['id']);
    expect($status()['status'])->toBe('building')->and($status()['form']['key'])->toBe('p5_rq_camp')
        ->and($status()['version'])->toBe(['version' => 1, 'state' => 'draft']);

    $this->postJson('/api/v1/design/forms/p5_rq_camp/submit-review', [], p5rqAs($this->admin))->assertOk();
    expect($status()['status'])->toBe('in_review')->and($status()['version']['state'])->toBe('in_review');
    $version = p5rqIn(fn () => Form::query()->where('key', 'p5_rq_camp')->firstOrFail()->draftVersion());
    $this->postJson("/api/v1/form-reviews/{$version->id}/approve", ['checksum' => $version->checksum, 'applies_to_current_period' => false], p5rqAs($this->director))
        ->assertCreated();
    expect($status()['status'])->toBe('approved');
    $this->postJson('/api/v1/design/forms/p5_rq_camp/publish', [], p5rqAs($this->admin))->assertOk();
    expect($status()['status'])->toBe('published')->and($status()['version']['state'])->toBe('published');
    $this->postJson("/api/v1/form-requests/{$request['id']}/withdraw", [], p5rqAs($this->director))->assertStatus(409);
});

test('withdrawing a request sends its version in review back to draft, and a first version then needs a new request', function () {
    $request = p5rqMake();
    $this->postJson('/api/v1/design/forms', [
        'key' => 'p5_rq_wd', 'title' => 'WITHDRAWN REPORT', 'cycle' => 'quarterly', 'subject_level' => 'district',
        'template' => 'starter_departmental_q', 'request_id' => $request['id'],
    ], p5rqAs($this->admin))->assertCreated();
    $this->postJson('/api/v1/design/forms/p5_rq_wd/submit-review', [], p5rqAs($this->admin))->assertOk();

    $this->postJson("/api/v1/form-requests/{$request['id']}/withdraw", [], p5rqAs($this->director))->assertOk()->assertJsonPath('request.status', 'withdrawn');
    $version = p5rqIn(fn () => Form::query()->where('key', 'p5_rq_wd')->firstOrFail()->draftVersion());
    expect($version->state)->toBe('draft')
        ->and(p5rqIn(fn () => FormRequest::query()->findOrFail($request['id']))->status)->toBe('withdrawn');
    $this->postJson('/api/v1/design/forms/p5_rq_wd/submit-review', [], p5rqAs($this->admin))
        ->assertStatus(422)->assertJsonPath('error.code', 'owner_request_required');
});
