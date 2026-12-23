<?php

namespace Tests;

use App\Models\Conference;
use App\Models\Department;
use App\Models\District;
use App\Models\OfficerAssistant;
use App\Models\Posting;
use App\Models\User;
use App\Support\Access;
use App\Support\CurrentConference;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Spatie\Permission\PermissionRegistrar;

abstract class TestCase extends BaseTestCase
{
    /** With RefreshDatabase the seed runs once, after the migrations; each test then rolls back its own changes. */
    protected $seed = true;

    protected function cuc(): Conference
    {
        return Conference::query()->where('slug', 'cuc')->firstOrFail();
    }

    protected function district(string $name, ?string $zoneCode = null): District
    {
        return District::withoutGlobalScope('conference')
            ->where('name', $name)
            ->when($zoneCode, fn ($q) => $q->whereHas('zone', fn ($z) => $z->withoutGlobalScope('conference')->where('code', $zoneCode)))
            ->firstOrFail();
    }

    /** An approved CUC user with one role, optionally posted (active) to a district. */
    protected function makeUser(string $role, ?District $district = null, string $position = 'district_pastor', array $attributes = []): User
    {
        $conference = $this->cuc();
        $user = User::factory()->create(['conference_id' => $conference->id, ...$attributes]);

        $registrar = app(PermissionRegistrar::class);
        $registrar->setPermissionsTeamId($conference->id);
        $user->assignRole($role);
        $registrar->setPermissionsTeamId(null);

        if ($district) {
            app(CurrentConference::class)->within($conference->id, fn () => Posting::query()->create([
                'user_id' => $user->id, 'post_type' => Posting::TYPE_DISTRICT, 'district_id' => $district->id, 'position' => $position,
                'status' => 'active', 'starts_on' => now()->subDay()->toDateString(),
            ]));
        }
        // Officers receive reports through their office (D27, D40): post them there, like production.
        if (in_array($role, Access::OFFICERS, true)) {
            $this->postToUnit($user, $role, 'holder');
        }
        // An assistant role grants nothing without a seat (fail closed): seat them, like
        // /admin/assistants does, under a stand-in officer with the default role grant.
        if ($role === Access::OFFICER_ASSISTANT) {
            OfficerAssistant::withoutGlobalScope('conference')->create([
                'conference_id' => $conference->id, 'assistant_user_id' => $user->id,
                'officer_user_id' => User::factory()->create(['conference_id' => $conference->id])->id, 'permissions' => null,
            ]);
        }

        return $user;
    }

    /** A current unit posting (department or office) for the user. */
    public function postToUnit(User $user, string $unitKey, string $position = 'director'): Posting
    {
        $conference = $this->cuc();

        return app(CurrentConference::class)->within($conference->id, fn () => Posting::query()->create([
            'user_id' => $user->id, 'post_type' => Posting::TYPE_UNIT, 'position' => $position,
            'department_id' => Department::query()->where('key', $unitKey)->value('id'),
            'status' => 'active', 'starts_on' => now()->subDay()->toDateString(),
        ]));
    }

    /** A current zone posting for the user. */
    public function postToZone(User $user, int $zoneId): Posting
    {
        return app(CurrentConference::class)->within($this->cuc()->id, fn () => Posting::query()->create([
            'user_id' => $user->id, 'post_type' => Posting::TYPE_ZONE, 'position' => Posting::ZONE_LEADER,
            'zone_id' => $zoneId, 'status' => 'active', 'starts_on' => now()->subDay()->toDateString(),
        ]));
    }

    /** @return array<string, string> */
    protected function tokenHeaders(User $user): array
    {
        return ['Authorization' => 'Bearer '.$user->createToken('test')->plainTextToken, 'Accept' => 'application/json'];
    }
}
