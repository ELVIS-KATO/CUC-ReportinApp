<?php

use App\Models\Church;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;

use function Pest\Laravel\postJson;

beforeEach(function () {
    $this->admin = $this->makeUser('it_admin');
    $this->pastor = $this->makeUser('district_pastor', $this->district('Bunga Central'));
    Auth::forgetGuards();
});

function csvUpload(array $rows): UploadedFile
{
    $tmp = tempnam(sys_get_temp_dir(), 'csv');
    file_put_contents($tmp, "zone_code,district,church_name,type,active\n".implode("\n", array_map(fn ($r) => implode(',', $r), $rows)));

    return new UploadedFile($tmp, 'churches.csv', 'text/csv', null, true);
}

it('dry-runs a CSV and reports per-row problems', function () {
    $res = postJson('/api/v1/admin/churches/import', [
        'file' => csvUpload([
            ['KMZ', 'Bunga Central', 'New Church A', 'organised', '1'],
            ['KMZ', 'No Such District', 'Bad Row', 'organised', '1'],
            ['XXZ', 'Bunga Central', 'Bad Zone', 'branch', '1'],
            ['KMZ', 'Bunga Central', 'Bad Type', 'cathedral', '1'],
        ]),
        'dry_run' => true,
    ], $this->tokenHeaders($this->admin))->assertOk();

    $rows = collect($res->json('rows'));
    expect($rows->where('ok', true))->toHaveCount(1)
        ->and($rows[1]['errors'][0])->toContain('no district')
        ->and($rows[2]['errors'][0])->toContain('unknown zone')
        ->and($rows[3]['errors'][0])->toContain('bad type')
        ->and($rows[0]['action'])->toBe('create');
});

it('commits valid rows and is idempotent (update not duplicate)', function () {
    $file = fn () => csvUpload([
        ['KMZ', 'Bunga Central', 'Import Church', 'company', '1'],
        ['KMZ', 'Bunga Central', 'Bunga Central Church', 'organised', '1'], // pre-existing in tests? created below
    ]);

    Church::query()->create([
        'conference_id' => $this->cuc()->id,
        'district_id' => $this->district('Bunga Central')->id, 'name' => 'Bunga Central Church', 'type' => 'company',
    ]);

    $res = postJson('/api/v1/admin/churches/import', ['file' => $file(), 'dry_run' => false], $this->tokenHeaders($this->admin))->assertOk();
    expect($res->json('stats.created'))->toBe(1)->and($res->json('stats.updated'))->toBe(1);

    // Second identical import: both rows now update — no duplicates.
    $res2 = postJson('/api/v1/admin/churches/import', ['file' => $file(), 'dry_run' => false], $this->tokenHeaders($this->admin))->assertOk();
    expect($res2->json('stats.created'))->toBe(0)->and($res2->json('stats.updated'))->toBe(2)
        ->and(Church::where('district_id', $this->district('Bunga Central')->id)->where('name', 'Import Church')->count())->toBe(1);
});

it('is gated by settings.manage and serves a template', function () {
    postJson('/api/v1/admin/churches/import', ['file' => csvUpload([['KMZ', 'Bunga Central', 'X', 'company', '1']])], $this->tokenHeaders($this->pastor))->assertForbidden();
    Auth::forgetGuards();
    $this->get('/api/v1/admin/churches/import/template', $this->tokenHeaders($this->admin))
        ->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
});
