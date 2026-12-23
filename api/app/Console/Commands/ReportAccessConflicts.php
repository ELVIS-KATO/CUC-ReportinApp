<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\Access;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * D19: the IT admin account is not combined with a church or leadership role. Lists accounts that
 * hold it_admin together with such a role, for the owner to resolve; nothing is changed.
 */
class ReportAccessConflicts extends Command
{
    protected $signature = 'access:report-conflicts';

    protected $description = 'List IT admin accounts that also hold an officer, director, pastor, zone leader or treasurer role';

    public function handle(): int
    {
        $roles = fn (array $names) => DB::table('model_has_roles')->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('model_has_roles.model_type', User::class)->whereIn('roles.name', $names);

        $itAdmins = $roles([Access::IT_ADMIN])->pluck('model_has_roles.model_id')->unique();
        $rows = $roles(Access::NOT_WITH_IT_ADMIN)->whereIn('model_has_roles.model_id', $itAdmins)
            ->get(['model_has_roles.model_id as user_id', 'roles.name as role'])->groupBy('user_id');

        if ($rows->isEmpty()) {
            $this->info('No IT admin account holds another role.');

            return self::SUCCESS;
        }
        $names = User::withoutGlobalScopes()->whereIn('id', $rows->keys())->pluck('name', 'id');
        $this->table(['User', 'Also holds'], $rows->map(fn ($r, $id) => [$names[$id] ?? "#{$id}", $r->pluck('role')->implode(', ')])->values()->all());

        return self::SUCCESS;
    }
}
