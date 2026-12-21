<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;

it('normalises legacy associate postings, soft-deleted ones included, and leaves other positions alone', function () {
    $district = $this->district('Makerere');
    $insert = fn (string $position, ?string $deletedAt = null) => DB::table('postings')->insertGetId([
        'conference_id' => $district->conference_id,
        'user_id' => User::factory()->create(['conference_id' => $district->conference_id])->id,
        'district_id' => $district->id, 'position' => $position, 'status' => 'active',
        'starts_on' => now()->toDateString(), 'created_at' => now(), 'updated_at' => now(), 'deleted_at' => $deletedAt,
    ]);
    $legacy = $insert('associate');
    $legacyDeleted = $insert('associate', now()->toDateTimeString());
    $other = $insert('zone_leader');

    $migration = require database_path('migrations/2026_12_21_000001_normalise_associate_posting_position.php');
    $migration->up();

    $positions = DB::table('postings')->whereIn('id', [$legacy, $legacyDeleted, $other])->pluck('position', 'id');
    expect($positions[$legacy])->toBe('associate_pastor')
        ->and($positions[$legacyDeleted])->toBe('associate_pastor')
        ->and($positions[$other])->toBe('zone_leader')
        ->and(DB::table('postings')->where('position', 'associate')->exists())->toBeFalse();
});
