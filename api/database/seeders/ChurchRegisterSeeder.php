<?php

namespace Database\Seeders;

use App\Models\Church;
use App\Models\Conference;
use App\Models\District;
use App\Models\Zone;
use App\Services\AuditLogger;
use App\Support\CurrentConference;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Imports the authored church register (database/data/church_register.csv:
 * zone_code,district,church_name) into the single CUC conference. Additive and
 * idempotent: creates only missing churches, refreshes `sort` to the file order,
 * and never touches type/active of existing rows or churches absent from the file.
 * Aborts writing nothing when any row cannot be resolved.
 * Run: php artisan db:seed --class=ChurchRegisterSeeder
 */
class ChurchRegisterSeeder extends Seeder
{
    public const DEFAULT_PATH = __DIR__.'/../data/church_register.csv';

    public function __construct(private ?string $path = null) {}

    public function run(): void
    {
        $path = $this->path ?? self::DEFAULT_PATH;
        if (! is_file($path)) {
            throw new RuntimeException("Church register file not found: {$path}");
        }

        $conference = Conference::query()->where('slug', 'cuc')->first()
            ?? Conference::query()->firstOrFail();

        app(CurrentConference::class)->within($conference->id, function () use ($conference, $path) {
            // Resolve every row first — nothing is written until the whole file maps.
            $zones = Zone::query()->get()->keyBy('code');
            $unresolved = [];
            $rows = [];
            $handle = fopen($path, 'r');
            $header = fgetcsv($handle);
            $line = 1;
            while (($cols = fgetcsv($handle)) !== false) {
                $line++;
                if (count($cols) < 3 || ($cols[0] === null && $cols[1] === null)) {
                    continue;
                }
                [$zoneCode, $districtName, $churchName] = array_map('trim', array_slice($cols, 0, 3));
                if ($churchName === '') {
                    continue;
                }
                $zone = $zones->get($zoneCode);
                if (! $zone) {
                    $unresolved[] = "line {$line}: unknown zone_code '{$zoneCode}'";

                    continue;
                }
                $district = District::query()
                    ->where('zone_id', $zone->id)->where('name', $districtName)->first();
                if (! $district) {
                    $unresolved[] = "line {$line}: no district '{$districtName}' in {$zoneCode}";

                    continue;
                }
                $rows[] = [$district->id, $churchName];
            }
            fclose($handle);

            if ($unresolved !== []) {
                throw new RuntimeException(
                    'Church register has '.count($unresolved)." unresolvable row(s):\n  ".implode("\n  ", $unresolved)
                );
            }

            $created = 0;
            $existing = 0;
            DB::transaction(function () use ($rows, &$created, &$existing) {
                $sort = []; // district_id => running position
                foreach ($rows as [$districtId, $name]) {
                    $sort[$districtId] = ($sort[$districtId] ?? 0) + 1;
                    $church = Church::query()
                        ->where('district_id', $districtId)->where('name', $name)->first();
                    if ($church) {
                        $existing++;
                        if ((int) $church->sort !== $sort[$districtId]) {
                            $church->update(['sort' => $sort[$districtId]]);
                        }
                    } else {
                        Church::query()->create([
                            'district_id' => $districtId,
                            'name' => $name,
                            'type' => 'organised',
                            'active' => true,
                            'sort' => $sort[$districtId],
                        ]);
                        $created++;
                    }
                }
            });

            AuditLogger::record('churches.import', $conference->id, null, null, null, [
                'rows' => count($rows), 'created' => $created, 'existing' => $existing,
            ]);

            $this->command?->info("Church register: {$created} created, {$existing} existing (".count($rows).' rows).');
        });
    }
}
