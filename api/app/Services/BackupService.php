<?php

namespace App\Services;

use App\Models\Backup;
use App\Models\Setting;
use App\Models\User;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Database backups (build prompt: PHP dumper chunked + streamed, mysqldump only if
 * on PATH — iFastNet shared hosting has no shell tools). Output is a gzip file in
 * storage/app/backups/ (never public). Restore is manual — see docs/backup-restore.md.
 */
final class BackupService
{
    private const CHUNK = 500;

    private const RETENTION_DEFAULT = 10;

    public static function run(?User $actor = null): Backup
    {
        $dir = storage_path('app/backups');
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        // File name prefix: setting backups.file_prefix (D80).
        $name = Settings::instance()->get('backups.file_prefix').now()->format('Ymd-His').'.sql.gz';
        $path = $dir.DIRECTORY_SEPARATOR.$name;

        $mysqldump = self::mysqldumpPath();
        if ($mysqldump !== null && self::dumpWithMysqldump($mysqldump, $path)) {
            // mysqldump succeeded
        } else {
            if ($mysqldump !== null) {
                Log::warning('mysqldump failed — falling back to the PHP dumper');
            }
            self::dumpWithPhp($path);
        }

        $backup = Backup::create([
            'conference_id' => $actor?->conference_id,
            'path' => 'backups/'.$name,
            'size' => filesize($path) ?: 0,
            'created_by' => $actor?->id,
        ]);

        self::enforceRetention();

        return $backup;
    }

    /** Absolute filesystem path for streaming (path column is storage-relative). */
    public static function absolutePath(Backup $backup): string
    {
        return storage_path('app'.DIRECTORY_SEPARATOR.$backup->path);
    }

    private static function mysqldumpPath(): ?string
    {
        $override = config('backup.mysqldump');
        if (is_string($override) && $override !== '') {
            return is_file($override) ? $override : null;
        }
        $cmd = PHP_OS_FAMILY === 'Windows' ? 'where mysqldump 2>NUL' : 'command -v mysqldump 2>/dev/null';
        $out = @shell_exec($cmd);
        $path = $out ? trim(explode("\n", $out)[0]) : '';

        return $path !== '' && is_file($path) ? $path : null;
    }

    /**
     * Password goes through a 0600 --defaults-extra-file, never the command line
     * (it would be visible in the process list on shared hosting). Returns false
     * on any failure so the caller falls back to the PHP dumper.
     */
    private static function dumpWithMysqldump(string $bin, string $path): bool
    {
        $db = config('database.connections.'.config('database.default'));
        $tmp = $path.'.tmp.sql';
        $cnf = $path.'.cred.cnf';
        try {
            file_put_contents($cnf, "[client]\nuser=".($db['username'] ?? 'root')."\npassword=".($db['password'] ?? '')."\n");
            chmod($cnf, 0600);
            $cmd = sprintf(
                '"%s" --defaults-extra-file="%s" --host=%s --port=%s %s > "%s"',
                $bin,
                $cnf,
                escapeshellarg($db['host'] ?? '127.0.0.1'),
                (int) ($db['port'] ?? 3306),
                escapeshellarg($db['database']),
                $tmp,
            );
            exec($cmd, $out, $code);
            if ($code !== 0 || ! is_file($tmp) || filesize($tmp) === 0) {
                @unlink($tmp);

                return false;
            }
            $in = fopen($tmp, 'rb');
            $out2 = gzopen($path, 'wb9');
            stream_copy_to_stream($in, $out2);
            fclose($in);
            gzclose($out2);
            unlink($tmp);

            return true;
        } catch (\Throwable) {
            return false;
        } finally {
            @unlink($cnf);
        }
    }

    /**
     * A real generated column (MySQL "STORED GENERATED"/"VIRTUAL GENERATED", MariaDB "PERSISTENT
     * GENERATED"), not a column whose default is an expression ("DEFAULT_GENERATED"), which holds
     * ordinary data and must be dumped.
     */
    public static function isGeneratedColumn(string $extra): bool
    {
        return preg_match('/\b(STORED|VIRTUAL|PERSISTENT) GENERATED\b/i', $extra) === 1;
    }

    /**
     * Pure-PHP dumper: SHOW CREATE TABLE + chunked SELECTs → INSERT statements,
     * streamed straight into the gzip handle so memory stays flat on big tables.
     */
    private static function dumpWithPhp(string $path): void
    {
        $pdo = DB::connection()->getPdo();
        $gz = gzopen($path, 'wb9');
        // One comment line: the app name is the IT admin's text, so no control character may end it.
        $appName = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string) Settings::instance()->get('org.app_name'));
        gzwrite($gz, '-- '.$appName.' backup — '.now()->toIso8601String()." (php dumper)\n");
        gzwrite($gz, "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n");

        $tablesColumn = 'Tables_in_'.DB::getDatabaseName();
        foreach (DB::select('SHOW TABLES') as $row) {
            $table = $row->$tablesColumn;
            $create = DB::select("SHOW CREATE TABLE `{$table}`")[0]->{'Create Table'};
            gzwrite($gz, "DROP TABLE IF EXISTS `{$table}`;\n{$create};\n\n");

            // Generated columns are computed by the server and refuse explicit values on restore
            // (alive_key, subject_key, ...): name the stored columns and leave those out.
            $columns = collect(DB::select(
                'SELECT COLUMN_NAME AS name, EXTRA AS extra FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION',
                [DB::getDatabaseName(), $table],
            ))->reject(fn ($c) => self::isGeneratedColumn((string) $c->extra))->pluck('name')->all();
            if ($columns === []) {
                gzwrite($gz, "\n");

                continue;
            }
            $columnList = implode(',', array_map(fn ($c) => "`{$c}`", $columns));
            // A stable order (the primary key, else every column) so offset paging never skips or repeats rows.
            $order = collect(DB::select("SHOW KEYS FROM `{$table}` WHERE Key_name = 'PRIMARY'"))->sortBy('Seq_in_index')->pluck('Column_name')->all() ?: $columns;

            $count = (int) DB::table($table)->count();
            for ($offset = 0; $offset < $count; $offset += self::CHUNK) {
                $query = DB::table($table)->select($columns);
                foreach ($order as $column) {
                    $query->orderBy($column);
                }
                foreach ($query->offset($offset)->limit(self::CHUNK)->get() as $r) {
                    $values = implode(',', array_map(
                        fn ($v) => $v === null ? 'NULL' : (is_int($v) || is_float($v) ? (string) $v : $pdo->quote((string) $v)),
                        array_values((array) $r),
                    ));
                    gzwrite($gz, "INSERT INTO `{$table}` ({$columnList}) VALUES ({$values});\n");
                }
            }
            gzwrite($gz, "\n");
        }

        gzwrite($gz, "SET FOREIGN_KEY_CHECKS=1;\n");
        gzclose($gz);
    }

    /** Keep only the newest N backups (setting backups.retention, default 10). */
    private static function enforceRetention(): void
    {
        $value = Settings::instance()->get('backups.retention');
        $keep = is_numeric($value) ? (int) $value : self::RETENTION_DEFAULT;
        $stale = Backup::query()->latest('id')->offset(max($keep, 1))->limit(PHP_INT_MAX)->get();
        foreach ($stale as $old) {
            @unlink(self::absolutePath($old));
            $old->forceDelete();
        }
    }

    /** Latest backup age in days, or null when none exists — used by backup:remind. */
    public static function lastBackupAgeDays(): ?float
    {
        $latest = Backup::query()->latest('id')->first();
        if (! $latest) {
            return null;
        }

        return $latest->created_at->diffInDays(now());
    }
}
