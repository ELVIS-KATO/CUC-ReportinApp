<?php

namespace Database\Seeders;

use App\Models\Conference;
use App\Models\Currency;
use App\Models\Department;
use App\Models\District;
use App\Models\Setting;
use App\Models\User;
use App\Models\Zone;
use App\Services\PeriodService;
use App\Support\Access;
use App\Support\CurrentConference;
use Illuminate\Database\Seeder;
use RuntimeException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Additive and idempotent: inserts only what is missing and never deletes, resets or overwrites, so it
 * is safe against a database that already holds data. Throwaway accounts are refused in production
 * unless ALLOW_SEED_IN_PRODUCTION=yes.
 */
class DatabaseSeeder extends Seeder
{
    /** The 41 districts of the Central Uganda Conference (build prompt section 3), in the Conference's order. */
    public const ZONES = [
        ['code' => 'KMZ', 'name' => 'Kampala Metropolitan Zone', 'type' => 'zone', 'districts' => ['Bunga Central', 'Kampala A', 'Kira Central']],
        ['code' => 'CKZ', 'name' => 'Central Kampala Zone', 'type' => 'zone', 'districts' => ['Makerere', 'Wakiso', 'Nansana', 'Masuliita', 'Maganjo', 'Matugga', 'Kawempe', 'Kampala B']],
        ['code' => 'SKZ', 'name' => 'South Kampala Zone', 'type' => 'zone', 'districts' => ['Najjanankumbi', 'Kajjansi', 'Entebbe', 'Kikajjo', 'Busega', 'Bulaga', 'Mpigi', 'Makindye', 'Bunga', 'Bussi', 'Wankulukuku']],
        ['code' => 'EKZ', 'name' => 'East Kampala Zone', 'type' => 'zone', 'districts' => ['Kireka', 'Kireka Town', 'Luzira', 'Bweyogere', 'Kyanja', 'Kanyanya', 'Gayaza']],
        ['code' => 'SBS', 'name' => 'South Buganda Station', 'type' => 'station', 'districts' => ['Masaka', 'Nyendo', 'Kiweesa', 'Kitoma', 'Sembabule', 'Lwemiyaga', 'Kalangala', 'Kyazanga', 'Kyotera', 'Nabinene', 'Rakai', 'Bijaaba']],
    ];

    public const DEPARTMENTS = [
        'youth_chaplaincy_music' => 'Youth/Chaplaincy/Music',
        'education_parl' => 'Education/PARL',
        'stewardship_development_pgd' => 'Stewardship/Development/PGD',
        'personal_ministry_amr_men' => 'Personal Ministry/AMR/Men Ministry',
        'ministerial_family' => 'Ministerial & Family Ministry',
        'health_ministries' => 'Health Ministries',
        'women_children' => 'Women and Children',
        'communication_asi' => 'Communication/ASI',
    ];

    public const SETTINGS = [
        'reporting.late_submissions_allowed' => true,
        'reporting.retention_years' => 5,
        'session.idle_timeout_minutes' => 120,
        'notifications.channels' => ['in_app', 'push'],
        'backups.reminder_days' => 30,
        'branding.display_name' => 'Central Uganda Conference',
    ];

    public function run(): void
    {
        if (app()->isProduction() && env('ALLOW_SEED_IN_PRODUCTION') !== 'yes') {
            throw new RuntimeException('Refusing to seed throwaway accounts in production (set ALLOW_SEED_IN_PRODUCTION=yes to override).');
        }

        $this->seedPermissions();

        $conference = Conference::query()->firstOrCreate(['slug' => 'cuc'], [
            'name' => 'Central Uganda Conference',
            'default_language' => 'en',
            'default_currency' => 'UGX',
            'structure_labels' => ['zone' => 'Zone', 'station' => 'Station', 'district' => 'District', 'church' => 'Church'],
            'settings' => ['short_name' => 'CUC'],
        ]);

        app(CurrentConference::class)->within($conference->id, function () use ($conference) {
            $this->seedConferenceStructure($conference);
            $this->seedAccounts($conference);
        });
        ConferenceSettingsSeeder::forConference($conference->id, 'CUC');
        StructureTypesSeeder::forConference($conference->id);

        $this->call(FormSeeder::class);
        $this->call(ReportingPolicySeeder::class);

        // Reporting periods one year ahead — idempotent, safe in every environment.
        PeriodService::generate($conference->id);
    }

    private function seedPermissions(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (Access::PERMISSIONS as $name) {
            Permission::findOrCreate($name, 'web');
        }
    }

    /**
     * Roles are per conference (spatie "teams" keyed on conference_id); system_owner is global. The
     * grant table is the truth: a permission removed from Access::grants() is revoked here (sync,
     * not give), so a re-seed never leaves a stale grant behind.
     */
    public static function seedRoles(?int $conferenceId): void
    {
        foreach (Access::grants() as $key => $permissions) {
            $global = in_array($key, Access::GLOBAL_ROLES, true);
            if ($global !== ($conferenceId === null)) {
                continue;
            }
            $role = Role::query()->firstOrCreate(['name' => $key, 'guard_name' => 'web', 'conference_id' => $conferenceId]);
            $role->syncPermissions($permissions);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** The officers' offices: units like departments, so recipients and postings work the same way (D40). */
    public const OFFICES = [
        'president' => "President's Office",
        'executive_secretary' => "Executive Secretary's Office",
        'executive_treasurer' => "Executive Treasurer's Office",
    ];

    private function seedConferenceStructure(Conference $conference): void
    {
        Currency::query()->firstOrCreate(['code' => 'UGX'], ['name' => 'Ugandan Shilling', 'symbol' => 'USh', 'decimals' => 0, 'is_default' => true]);

        foreach (self::ZONES as $i => $z) {
            $zone = Zone::query()->firstOrCreate(['code' => $z['code']], ['name' => $z['name'], 'type' => $z['type'], 'sort' => $i + 1]);
            foreach ($z['districts'] as $name) {
                District::query()->firstOrCreate(['zone_id' => $zone->id, 'name' => $name]);
            }
        }

        $sort = 0;
        foreach (self::DEPARTMENTS as $key => $name) {
            Department::query()->firstOrCreate(['key' => $key], ['name' => $name, 'sort' => ++$sort]);
        }
        $sort = 100;
        foreach (self::OFFICES as $key => $name) {
            Department::query()->firstOrCreate(['key' => $key], ['name' => $name, 'kind' => Department::KIND_OFFICE, 'sort' => ++$sort]);
        }

        foreach (self::SETTINGS as $key => $value) {
            Setting::query()->firstOrCreate(['key' => $key], ['value' => $value]);
        }

        self::seedRoles(null);
        self::seedRoles($conference->id);
    }

    private function seedAccounts(Conference $conference): void
    {
        $password = env('SEED_PASSWORD') ?: 'Phase1-Throwaway1';
        $registrar = app(PermissionRegistrar::class);
        $accounts = [
            ['name' => 'System Owner (seed)', 'email' => 'platform.owner@example.test', 'phone' => null, 'conference_id' => null, 'role' => Access::SYSTEM_OWNER],
            ['name' => 'IT Admin (seed)', 'email' => 'conference.admin@example.test', 'phone' => '+256700000001', 'conference_id' => $conference->id, 'role' => Access::IT_ADMIN],
        ];

        foreach ($accounts as $a) {
            $user = User::query()->firstOrCreate(
                ['email' => $a['email'], 'conference_id' => $a['conference_id']],
                ['name' => $a['name'], 'phone' => $a['phone'], 'password' => $password, 'status' => 'approved', 'policy_accepted_at' => now()],
            );
            // Global users get team id 0: spatie's pivot needs a non-null team.
            $registrar->setPermissionsTeamId($a['conference_id'] ?? 0);
            if (! $user->hasRole($a['role'])) {
                $user->assignRole($a['role']);
            }
        }
        $registrar->setPermissionsTeamId(null);

        $this->command?->info('Throwaway development accounts (change or remove before any real use):');
        $this->command?->line('  System Owner       platform.owner@example.test');
        $this->command?->line('  IT Admin           conference.admin@example.test  (phone +256700000001)');
        $this->command?->line("  Password           {$password}  (existing accounts keep their password)");
    }
}
