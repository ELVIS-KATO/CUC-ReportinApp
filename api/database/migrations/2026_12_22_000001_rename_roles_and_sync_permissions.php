<?php

use App\Support\Access;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * D19, D37 (docs/p1/DESIGN.md 1.3). Renames two roles and four permissions in place (user ↔ role
 * rows and direct grants survive), adds the new permissions and the church_treasurer role, deletes
 * the obsolete permissions and SYNCS every role to the grant table: the old additive seeder never
 * removed a grant, so removals finally reach the database. Officer-assistant JSON is cut to the new
 * ceiling. Reversible: down() restores the old names and the frozen pre-p1 grant table.
 */
return new class extends Migration
{
    private const ROLE_RENAMES = ['platform_owner' => 'system_owner', 'conference_admin' => 'it_admin'];

    /** The grant table as it was before p1 (frozen copy of the old Access::grants()). */
    private const OLD_GRANTS = [
        'platform_owner' => ['conferences.manage', 'demo.manage'],
        'conference_admin' => [
            'users.approve', 'users.update', 'users.reset_password', 'departments.create', 'forms.design.any', 'forms.design.own',
            'reports.fill.district', 'reports.fill.zone', 'reports.view.all', 'reports.view.owned_forms', 'reports.view.zone',
            'reports.view.district', 'reports.return', 'reports.mark_received', 'reports.reopen', 'reports.export',
            'announcements.send', 'reminders.send', 'delegations.manage', 'targets.manage', 'backups.manage',
            'currencies.manage', 'settings.manage', 'data.purge', 'audit.view',
        ],
        'president' => self::OLD_OFFICER,
        'executive_secretary' => [...self::OLD_OFFICER, 'users.reset_password', 'reports.mark_received'],
        'executive_treasurer' => self::OLD_OFFICER,
        'officer_assistant' => ['reports.view.all', 'reports.export'],
        'departmental_director' => ['forms.design.own', 'reports.view.owned_forms', 'reports.return', 'reports.export', 'announcements.send'],
        'zone_leader' => ['reports.view.zone', 'reports.fill.zone', 'reports.fill.district', 'reports.view.district', 'reports.export'],
        'district_pastor' => ['reports.fill.district', 'reports.view.district', 'reports.export'],
        'associate_pastor' => ['reports.fill.district', 'reports.view.district', 'reports.export'],
        'delegated_user' => [],
    ];

    private const OLD_OFFICER = [
        'users.approve', 'users.update', 'departments.create', 'forms.design.any', 'reports.view.all',
        'reports.return', 'reports.export', 'announcements.send', 'reminders.send', 'delegations.manage',
        'targets.manage', 'audit.view',
    ];

    public function up(): void
    {
        DB::transaction(function () {
            foreach (self::ROLE_RENAMES as $old => $new) {
                DB::table('roles')->where('name', $old)->update(['name' => $new, 'updated_at' => now()]);
            }
            foreach (Access::RENAMED_PERMISSIONS as $old => $new) {
                if (! DB::table('permissions')->where('name', $new)->exists()) {
                    DB::table('permissions')->where('name', $old)->update(['name' => $new, 'updated_at' => now()]);
                }
            }
            $this->ensurePermissions(Access::PERMISSIONS);
            DB::table('permissions')->whereIn('name', Access::REMOVED_PERMISSIONS)->delete();
            $this->ensureRole(Access::CHURCH_TREASURER);
            $this->syncAll(Access::grants());
            $this->filterAssistants(Access::RENAMED_PERMISSIONS, Access::grants()[Access::OFFICER_ASSISTANT]);
        });
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        DB::transaction(function () {
            foreach (Access::RENAMED_PERMISSIONS as $old => $new) {
                DB::table('permissions')->where('name', $new)->update(['name' => $old, 'updated_at' => now()]);
            }
            foreach (self::ROLE_RENAMES as $old => $new) {
                DB::table('roles')->where('name', $new)->update(['name' => $old, 'updated_at' => now()]);
            }
            $oldNames = array_values(array_unique(array_merge(...array_values(self::OLD_GRANTS))));
            $this->ensurePermissions($oldNames);
            $this->syncAll(self::OLD_GRANTS);
            DB::table('permissions')->whereNotIn('name', $oldNames)->delete();
            $this->filterAssistants(array_flip(Access::RENAMED_PERMISSIONS), self::OLD_GRANTS['officer_assistant']);
            // The church_treasurer role is left in place when someone holds it; empty ones go.
            $empty = DB::table('roles')->where('name', Access::CHURCH_TREASURER)
                ->whereNotIn('id', DB::table('model_has_roles')->select('role_id'))->pluck('id');
            DB::table('roles')->whereIn('id', $empty)->delete();
        });
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function ensurePermissions(array $names): void
    {
        foreach ($names as $name) {
            if (! DB::table('permissions')->where('name', $name)->where('guard_name', 'web')->exists()) {
                DB::table('permissions')->insert(['name' => $name, 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    /** One church_treasurer role per conference that already has roles. */
    private function ensureRole(string $name): void
    {
        $conferenceIds = DB::table('roles')->whereNotNull('conference_id')->distinct()->pluck('conference_id');
        foreach ($conferenceIds as $conferenceId) {
            $exists = DB::table('roles')->where('conference_id', $conferenceId)->where('name', $name)->exists();
            if (! $exists) {
                DB::table('roles')->insert(['conference_id' => $conferenceId, 'name' => $name, 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    /** @param array<string, list<string>> $grants */
    private function syncAll(array $grants): void
    {
        $ids = DB::table('permissions')->pluck('id', 'name');
        foreach (DB::table('roles')->get(['id', 'name']) as $role) {
            if (! array_key_exists($role->name, $grants)) {
                continue;
            }
            DB::table('role_has_permissions')->where('role_id', $role->id)->delete();
            $rows = collect($grants[$role->name])->filter(fn ($p) => isset($ids[$p]))
                ->map(fn ($p) => ['permission_id' => $ids[$p], 'role_id' => $role->id])->values()->all();
            DB::table('role_has_permissions')->insert($rows);
        }
    }

    /** @param array<string, string> $map old => new */
    private function filterAssistants(array $map, array $ceiling): void
    {
        foreach (DB::table('officer_assistants')->whereNotNull('permissions')->get(['id', 'permissions']) as $row) {
            $list = json_decode((string) $row->permissions, true);
            if (! is_array($list)) {
                continue;
            }
            $mapped = array_values(array_unique(array_intersect(
                array_map(fn ($p) => $map[$p] ?? $p, $list),
                $ceiling,
            )));
            DB::table('officer_assistants')->where('id', $row->id)->update(['permissions' => json_encode($mapped)]);
        }
    }
};
