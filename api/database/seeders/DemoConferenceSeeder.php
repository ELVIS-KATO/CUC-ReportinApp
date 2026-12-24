<?php

namespace Database\Seeders;

use App\Models\Church;
use App\Models\Conference;
use App\Models\Currency;
use App\Models\Department;
use App\Models\District;
use App\Models\Form;
use App\Models\Period;
use App\Models\Posting;
use App\Models\Setting;
use App\Models\Submission;
use App\Models\User;
use App\Models\Zone;
use App\Services\PeriodService;
use App\Support\Access;
use App\Support\CurrentConference;
use Illuminate\Database\Seeder;
use Spatie\Permission\PermissionRegistrar;

/**
 * A self-contained demo conference (slug `demo`, is_demo) so visitors can try the app without
 * touching the real CUC data. Spec section 17 is absent from the source document — the shape
 * here (2 zones, 4 districts, 2 churches each, one account per role, a few submitted reports)
 * is a decision recorded in DECISIONS.md. All demo accounts share a printed throwaway password.
 */
class DemoConferenceSeeder extends Seeder
{
    public const PASSWORD = 'Demo-Throwaway1';

    public function run(): void
    {
        $conference = Conference::query()->withTrashed()->updateOrCreate(
            ['slug' => 'demo'],
            ['name' => 'Demo Conference', 'is_demo' => true, 'status' => 'active', 'deleted_at' => null],
        );
        $conference->restore();

        DatabaseSeeder::seedRoles($conference->id);
        app(CurrentConference::class)->within($conference->id, function () use ($conference) {
            Currency::query()->firstOrCreate(['code' => 'UGX'], ['name' => 'Ugandan Shilling', 'symbol' => 'USh', 'decimals' => 0, 'is_default' => true]);
            $sort = 0;
            foreach (DatabaseSeeder::DEPARTMENTS as $key => $name) {
                Department::query()->firstOrCreate(['key' => $key], ['name' => $name, 'sort' => ++$sort]);
            }
            $sort = 100;
            foreach (DatabaseSeeder::OFFICES as $key => $name) {
                Department::query()->firstOrCreate(['key' => $key], ['name' => $name, 'kind' => Department::KIND_OFFICE, 'sort' => ++$sort]);
            }
            Setting::query()->firstOrCreate(['key' => 'branding.display_name'], ['value' => 'Demo Conference']);
            ConferenceSettingsSeeder::forConference($conference->id, 'DEMO');
            StructureTypesSeeder::forConference($conference->id);

            $zoneSpecs = [
                ['code' => 'DZA', 'name' => 'Demo Zone A', 'type' => 'zone', 'districts' => ['Demo District A1', 'Demo District A2']],
                ['code' => 'DZB', 'name' => 'Demo Zone B', 'type' => 'zone', 'districts' => ['Demo District B1', 'Demo District B2']],
            ];
            $registrar = app(PermissionRegistrar::class);
            foreach ($zoneSpecs as $i => $spec) {
                $zone = Zone::query()->firstOrCreate(['code' => $spec['code']], ['name' => $spec['name'], 'type' => $spec['type'], 'sort' => $i + 1]);
                $leader = $this->account("Demo Zone {$spec['code']} Leader", "demo.zone.{$spec['code']}@example.test", Access::ZONE_LEADER, $conference->id);
                Posting::query()->firstOrCreate(['user_id' => $leader->id, 'post_type' => Posting::TYPE_ZONE, 'zone_id' => $zone->id],
                    ['conference_id' => $conference->id, 'position' => Posting::ZONE_LEADER, 'status' => 'active', 'starts_on' => now()->toDateString()]);
                foreach ($spec['districts'] as $j => $districtName) {
                    $district = District::query()->firstOrCreate(['zone_id' => $zone->id, 'name' => $districtName]);
                    foreach (["{$districtName} Church", "{$districtName} Company"] as $k => $churchName) {
                        Church::query()->firstOrCreate(['district_id' => $district->id, 'name' => $churchName],
                            ['type' => $k === 0 ? 'organised' : 'company', 'sort' => $k + 1]);
                    }
                    $pastor = $this->account("{$districtName} Pastor", 'demo.pastor.'.strtolower($spec['code']).($j + 1).'@example.test', Access::DISTRICT_PASTOR, $conference->id);
                    Posting::query()->firstOrCreate(['user_id' => $pastor->id, 'district_id' => $district->id],
                        ['conference_id' => $conference->id, 'position' => 'district_pastor', 'status' => 'active', 'starts_on' => now()->toDateString()]);
                }
            }
            $secretary = $this->account('Demo Officer (Secretary)', 'demo.secretary@example.test', Access::EXECUTIVE_SECRETARY, $conference->id);
            Posting::query()->firstOrCreate(['user_id' => $secretary->id, 'post_type' => Posting::TYPE_UNIT, 'department_id' => Department::query()->where('key', 'executive_secretary')->value('id')],
                ['conference_id' => $conference->id, 'position' => Access::EXECUTIVE_SECRETARY, 'status' => 'active', 'starts_on' => now()->toDateString()]);
            $this->account('Demo Admin', 'demo.admin@example.test', Access::IT_ADMIN, $conference->id);
            $this->account('Demo Departmental', 'demo.departmental@example.test', Access::DEPARTMENTAL_DIRECTOR, $conference->id);
        });

        $this->call(FormSeeder::class);
        $this->call(ReportingPolicySeeder::class);
        PeriodService::generate($conference->id);
        $this->seedReports($conference);
    }

    /** A few submitted reports so the demo dashboards and report list are not empty. */
    private function seedReports(Conference $conference): void
    {
        $form = Form::withoutGlobalScope('conference')->where('conference_id', $conference->id)
            ->where('key', 'district_monthly')->first();
        $period = Period::withoutGlobalScope('conference')->where('conference_id', $conference->id)
            ->where('cycle', 'monthly')->orderByDesc('year')->orderBy('number')->skip(1)->first();
        if (! $form || ! $period) {
            return;
        }
        $version = $form->versions()->latest('version')->first() ?? $form->currentVersion()->withoutGlobalScope('conference')->first();
        if (! $version) {
            return;
        }

        foreach (District::withoutGlobalScope('conference')->where('conference_id', $conference->id)->get() as $district) {
            Submission::query()->firstOrCreate(
                ['conference_id' => $conference->id, 'form_id' => $form->id, 'period_id' => $period->id,
                    'district_id' => $district->id, 'subject_type' => 'district'],
                ['form_version_id' => $version->id, 'status' => 'submitted', 'answers' => new \stdClass,
                    'submitted_at' => now(), 'reference_no' => 'DEMO-'.$district->id.'-'.$period->id],
            );
        }
    }

    private function account(string $name, string $email, string $role, int $conferenceId): User
    {
        $user = User::query()->firstOrCreate(['email' => $email, 'conference_id' => $conferenceId], [
            'name' => $name, 'password' => self::PASSWORD, 'status' => 'approved',
        ]);
        $registrar = app(PermissionRegistrar::class);
        $previous = $registrar->getPermissionsTeamId();
        $registrar->setPermissionsTeamId($conferenceId);
        if (! $user->hasRole($role)) {
            $user->assignRole($role);
        }
        $registrar->setPermissionsTeamId($previous);

        return $user;
    }
}
