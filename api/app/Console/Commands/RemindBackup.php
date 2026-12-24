<?php

namespace App\Console\Commands;

use App\Models\AppNotification;
use App\Models\User;
use App\Services\BackupService;
use App\Services\NotificationService;
use App\Support\Access;
use App\Support\ConferenceClock;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Daily reminder when the newest backup is older than 7 days (or none exists).
 * Once per day max — data.key 'backup-reminder:{date}' dedupes.
 */
class RemindBackup extends Command
{
    protected $signature = 'backup:remind';

    protected $description = 'Remind backups.manage holders when the latest backup is stale';

    public function handle(): int
    {
        $age = BackupService::lastBackupAgeDays();
        if ($age !== null && $age < 7) {
            return self::SUCCESS;
        }

        $key = 'backup-reminder:'.ConferenceClock::today();
        $already = AppNotification::withoutGlobalScope('conference')->where('data->key', $key)->exists();
        if ($already) {
            return self::SUCCESS;
        }

        // Users holding backups.manage — it_admin per Access::grants (spatie role,
        // team-scoped; the join sidesteps the per-request team context).
        $admins = User::query()
            ->where('users.status', 'approved')
            ->whereIn('users.id', DB::table('model_has_roles')
                ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
                ->where('model_has_roles.model_type', User::class)
                ->where('roles.name', Access::IT_ADMIN)
                ->select('model_has_roles.model_id'))
            ->get();
        if ($admins->isEmpty()) {
            return self::SUCCESS;
        }

        NotificationService::notify($admins, $admins->first()->conference_id, 'backup_reminder', [
            'days' => $age === null ? 'no' : (string) ((int) $age),
        ], ['key' => $key]);

        return self::SUCCESS;
    }
}
