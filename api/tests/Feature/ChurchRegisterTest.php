<?php

use App\Models\AuditLog;
use App\Models\Church;
use App\Models\User;
use App\Support\CurrentConference;
use Database\Seeders\ChurchRegisterSeeder;
use Illuminate\Support\Facades\Auth;

function regBe(User $user): array
{
    Auth::forgetGuards();

    return test()->tokenHeaders($user);
}

function registerCsv(array $rows): string
{
    $path = tempnam(sys_get_temp_dir(), 'churches').'.csv';
    $fh = fopen($path, 'w');
    fputcsv($fh, ['zone_code', 'district', 'church_name']);
    foreach ($rows as $r) {
        fputcsv($fh, $r);
    }
    fclose($fh);

    return $path;
}

test('church register seeder: creates rows with file order, reruns idempotent', function () {
    $district = $this->district('Masuliita', 'CKZ');
    $path = registerCsv([
        ['CKZ', 'Masuliita', 'First Church'],
        ['CKZ', 'Masuliita', 'Second Church'],
        ['CKZ', 'Masuliita', 'Third Church'],
    ]);

    (new ChurchRegisterSeeder($path))->run();

    $churches = Church::withoutGlobalScope('conference')
        ->where('district_id', $district->id)->orderBy('sort')->get();
    expect($churches)->toHaveCount(3)
        ->and($churches->pluck('name')->all())->toBe(['First Church', 'Second Church', 'Third Church'])
        ->and($churches->pluck('sort')->all())->toBe([1, 2, 3])
        ->and($churches->every(fn ($c) => $c->type === 'organised' && $c->active))->toBeTrue();

    // Second run creates nothing (existing rows may get sort refreshed only).
    (new ChurchRegisterSeeder($path))->run();
    expect(Church::withoutGlobalScope('conference')->where('district_id', $district->id)->count())->toBe(3);

    // Deactivating/editing a church survives a re-import; only sort is refreshed.
    $first = $churches->first();
    app(CurrentConference::class)->within($district->conference_id, fn () => $first->update(['retired_on' => now()->toDateString(), 'type' => 'company']));
    (new ChurchRegisterSeeder(registerCsv([
        ['CKZ', 'Masuliita', 'Second Church'],
        ['CKZ', 'Masuliita', 'First Church'],
        ['CKZ', 'Masuliita', 'Third Church'],
    ])))->run();
    $first->refresh();
    expect($first->active)->toBeFalse()->and($first->type)->toBe('company')->and($first->sort)->toBe(2);
});

test('church register seeder: unresolved rows abort with nothing written', function () {
    $district = $this->district('Masuliita', 'CKZ');
    $before = Church::withoutGlobalScope('conference')->count();
    $path = registerCsv([
        ['CKZ', 'Masuliita', 'Good Church'],
        ['CKZ', 'No Such District', 'Bad Church'],
    ]);

    expect(fn () => (new ChurchRegisterSeeder($path))->run())
        ->toThrow(RuntimeException::class, 'No Such District');
    expect(Church::withoutGlobalScope('conference')->count())->toBe($before);
});

test('church move: the IT admin moves a church between districts; officers and pastors may not', function () {
    $from = $this->district('Makerere');
    $to = $this->district('Masaka');
    $officer = $this->makeUser('it_admin'); // structure.manage (phase 1 grant table)
    $secretary = $this->makeUser('executive_secretary'); // structure.rename only
    $pastor = $this->makeUser('district_pastor', $from);

    $church = app(CurrentConference::class)->within($from->conference_id, fn () => Church::query()->create([
        'district_id' => $from->id, 'name' => 'Moving Church', 'type' => 'organised',
    ]));

    // A pastor sending district_id is refused outright.
    $this->putJson("/api/v1/churches/{$church->id}", ['district_id' => $to->id], regBe($pastor))->assertForbidden();
    Auth::forgetGuards();
    $this->putJson("/api/v1/churches/{$church->id}", ['district_id' => $to->id], regBe($secretary))->assertForbidden();
    expect($church->refresh()->district_id)->toBe($from->id);
    Auth::forgetGuards();

    // The IT admin moves it; name uniqueness is checked in the target district.
    $res = $this->putJson("/api/v1/churches/{$church->id}", ['district_id' => $to->id], regBe($officer))->assertOk();
    expect($res->json('church.district_id'))->toBe($to->id)
        ->and($res->json('church.district'))->toBe('Masaka');

    $move = AuditLog::query()->where('action', 'church.update')->latest('id')->first();
    expect($move->meta['from_district_id'] ?? null)->toBe($from->id)
        ->and($move->meta['to_district_id'] ?? null)->toBe($to->id);
});

test('church move: a name already used in the target district is rejected', function () {
    $from = $this->district('Makerere');
    $to = $this->district('Masaka');
    $officer = $this->makeUser('it_admin');

    app(CurrentConference::class)->within($from->conference_id, function () use ($to) {
        Church::query()->create(['district_id' => $to->id, 'name' => 'Shared Name', 'type' => 'organised']);
    });
    $church = app(CurrentConference::class)->within($from->conference_id, fn () => Church::query()->create([
        'district_id' => $from->id, 'name' => 'Shared Name', 'type' => 'organised',
    ]));

    $this->putJson("/api/v1/churches/{$church->id}", ['district_id' => $to->id], regBe($officer))
        ->assertStatus(422)->assertJsonPath('error.code', 'church_name_taken');
    expect($church->refresh()->district_id)->toBe($from->id);
});
