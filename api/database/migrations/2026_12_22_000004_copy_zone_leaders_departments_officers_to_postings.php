<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * D31, D40: zone leaderships, department memberships and the officers' offices become postings.
 * Rows are COPIED (legacy_source/legacy_id mark them); zone_leaders and department_users stay
 * untouched and frozen, to be dropped only after the owner checks the data in a later phase.
 */
return new class extends Migration
{
    public function up(): void
    {
        $today = now()->toDateString();

        foreach (DB::table('zone_leaders')->get() as $row) {
            if ($this->copied('zone_leaders', $row->id)) {
                continue;
            }
            $ended = $row->ends_on !== null && $row->ends_on < $today;
            DB::table('postings')->insert([
                'conference_id' => $row->conference_id, 'user_id' => $row->user_id, 'post_type' => 'zone',
                'zone_id' => $row->zone_id, 'position' => 'zone_leader', 'status' => $ended ? 'ended' : 'active',
                'starts_on' => $row->starts_on, 'ends_on' => $row->ends_on,
                'legacy_source' => 'zone_leaders', 'legacy_id' => $row->id,
                'created_at' => $row->created_at ?? now(), 'updated_at' => now(), 'deleted_at' => $row->deleted_at,
            ]);
        }

        foreach (DB::table('department_users')->get() as $row) {
            if ($this->copied('department_users', $row->id)) {
                continue;
            }
            DB::table('postings')->insert([
                'conference_id' => $row->conference_id, 'user_id' => $row->user_id, 'post_type' => 'unit',
                'department_id' => $row->department_id, 'position' => $row->role === 'director' ? 'director' : 'member',
                'status' => 'active', 'starts_on' => $row->created_at ? substr((string) $row->created_at, 0, 10) : null,
                'legacy_source' => 'department_users', 'legacy_id' => $row->id,
                'created_at' => $row->created_at ?? now(), 'updated_at' => now(), 'deleted_at' => $row->deleted_at,
            ]);
        }

        $officers = DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->join('users', 'users.id', '=', 'model_has_roles.model_id')
            ->where('model_has_roles.model_type', 'App\\Models\\User')
            ->whereIn('roles.name', ['president', 'executive_secretary', 'executive_treasurer'])
            ->whereNull('users.deleted_at')
            ->get(['users.id as user_id', 'users.conference_id', 'users.decided_at', 'users.created_at', 'roles.name as office']);
        foreach ($officers as $row) {
            $officeId = DB::table('departments')->where('conference_id', $row->conference_id)
                ->where('key', $row->office)->where('kind', 'office')->whereNull('deleted_at')->value('id');
            if (! $officeId) {
                continue;
            }
            $exists = DB::table('postings')->where('user_id', $row->user_id)->where('post_type', 'unit')
                ->where('department_id', $officeId)->whereNull('deleted_at')->exists();
            if ($exists) {
                continue;
            }
            $from = $row->decided_at ?? $row->created_at;
            DB::table('postings')->insert([
                'conference_id' => $row->conference_id, 'user_id' => $row->user_id, 'post_type' => 'unit',
                'department_id' => $officeId, 'position' => 'holder', 'status' => 'active',
                'starts_on' => $from ? substr((string) $from, 0, 10) : null,
                'legacy_source' => 'officer_role', 'legacy_id' => $row->user_id,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('postings')->whereIn('legacy_source', ['zone_leaders', 'department_users', 'officer_role'])->delete();
    }

    private function copied(string $source, int $id): bool
    {
        return DB::table('postings')->where('legacy_source', $source)->where('legacy_id', $id)->exists();
    }
};
