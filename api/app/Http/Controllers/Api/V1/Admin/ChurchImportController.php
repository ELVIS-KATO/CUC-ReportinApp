<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Church;
use App\Models\District;
use App\Models\StructureType;
use App\Models\Zone;
use App\Services\AuditLogger;
use App\Services\Structure\StructureService;
use App\Services\Structure\StructureTimeline;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Church register CSV import (settings.manage — the register-correction gate, see DECISIONS.md).
 * Columns: zone_code,district,church_name,type[,active]. Dry-run validates and reports per-row
 * problems; commit upserts by (district, church name) so re-imports never duplicate. Phase 2B: types
 * come from the church types list (D42); `active` 0/1 retires or restores an existing church from the
 * earliest allowed date (L63); every changed church is audited with before and after (L21).
 */
class ChurchImportController extends Controller
{
    /** A sample row from the conference's own first zone and district, else neutral placeholders (D80). */
    public function template()
    {
        $zone = Zone::query()->orderBy('sort')->orderBy('id')->first();
        $district = $zone ? District::query()->where('zone_id', $zone->id)->orderBy('name')->first() : null;
        $sample = $zone && $district
            ? [$zone->code, $district->name, $district->name.' Church', 'organised', '1']
            : ['ZONE', 'District name', 'Church name', 'organised', '1'];
        $line = implode(',', array_map(fn ($cell) => preg_match('/[",\r\n]/', $cell) ? '"'.str_replace('"', '""', $cell).'"' : $cell, $sample));

        return response("zone_code,district,church_name,type,active\n{$line}\n", 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="churches-template.csv"',
        ]);
    }

    public function import(Request $request): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:2048'],
            'dry_run' => ['nullable', 'boolean'],
        ]);
        $dryRun = $request->boolean('dry_run', true);
        $rows = $this->parse($request->file('file')->getRealPath());
        $results = $this->validateRows($rows);

        if ($dryRun) {
            return response()->json(['dry_run' => true, 'rows' => $results]);
        }

        $stats = ['created' => 0, 'updated' => 0, 'skipped' => 0];
        $user = $request->user();
        DB::transaction(function () use ($results, $user, &$stats) {
            foreach ($results as $row) {
                if (! $row['ok']) {
                    $stats['skipped']++;

                    continue;
                }
                $existing = Church::query()->where('district_id', $row['district_id'])->where('name', $row['church_name'])->first();
                if ($existing) {
                    if ($existing->type !== $row['type']) {
                        $existing = StructureService::updateChurch($existing, ['type' => $row['type']], $user, 'import');
                    }
                    if (! $row['active'] && $existing->retired_on === null) {
                        $retireFrom = StructureService::planRetire($existing, StructureTimeline::today())['preview']['suggested_date'];
                        StructureService::retire($existing, $retireFrom, $user, 'import');
                    } elseif ($row['active'] && $existing->retired_on !== null) {
                        StructureService::restore($existing, null, $user, 'import');
                    }
                    $stats['updated']++;
                } else {
                    StructureService::createChurch([
                        'district_id' => $row['district_id'], 'name' => $row['church_name'], 'type' => $row['type'],
                    ], $user, 'import', retired: ! $row['active']);
                    $stats['created']++;
                }
            }
        });
        AuditLogger::record('churches.import', $request->user()->conference_id, $request->user()->id, null, null, $stats);

        return response()->json(['dry_run' => false, 'stats' => $stats, 'rows' => $results]);
    }

    /** @return list<array{line:int, cells:list<string>}> */
    private function parse(string $path): array
    {
        $handle = fopen($path, 'rb');
        $rows = [];
        $line = 0;
        while (($cells = fgetcsv($handle)) !== false) {
            $line++;
            if ($line === 1 && isset($cells[0]) && str_contains(strtolower($cells[0]), 'zone')) {
                continue; // header row
            }
            if (count(array_filter($cells)) === 0) {
                continue; // blank line
            }
            $rows[] = ['line' => $line, 'cells' => array_map(fn ($c) => trim((string) $c), $cells)];
        }
        fclose($handle);

        return $rows;
    }

    /** @return list<array<string, mixed>> */
    private function validateRows(array $rows): array
    {
        $zones = Zone::query()->pluck('id', 'code');
        $districts = District::query()->with('zone:id,code')->get();
        $churches = Church::query()->select('district_id', 'name', 'type')->get()
            ->mapWithKeys(fn ($c) => [$c->district_id.':'.$c->name => $c->type]);
        $today = StructureTimeline::today();
        $types = StructureType::query()->where('level', 'church')->get()->keyBy('key');
        $choosable = $types->reject(fn (StructureType $t) => $t->isRetiredOn($today))->keys()->all();
        $out = [];

        foreach ($rows as $row) {
            [$zoneCode, $districtName, $churchName, $type, $active] = array_pad($row['cells'], 5, '');
            $errors = [];
            $district = null;

            if (! $zones->has($zoneCode)) {
                $errors[] = "unknown zone code '{$zoneCode}'";
            }
            if ($churchName === '') {
                $errors[] = 'church_name is empty';
            }
            if ($zones->has($zoneCode)) {
                $district = $districts->first(fn (District $d) => $d->zone_id === $zones[$zoneCode]
                    && mb_strtolower($d->name) === mb_strtolower($districtName));
                if (! $district) {
                    $errors[] = "no district '{$districtName}' in zone {$zoneCode}";
                }
            }
            // A retired type may stay on a church that already has it (D42), never be chosen anew.
            $currentType = $district ? ($churches[$district->id.':'.$churchName] ?? null) : null;
            if (! in_array($type, $choosable, true) && ! ($type !== '' && $type === $currentType)) {
                $errors[] = $types->has($type)
                    ? "type '{$type}' is retired"
                    : "bad type '{$type}' (".implode('|', $choosable).')';
            }

            $out[] = [
                'line' => $row['line'],
                'ok' => $errors === [],
                'errors' => $errors,
                'district_id' => $district?->id,
                'district' => $district?->name,
                'church_name' => $churchName,
                'type' => $type,
                'active' => ! in_array(strtolower($active), ['0', 'no', 'false'], true),
                'action' => $district && isset($churches[$district->id.':'.$churchName]) ? 'update' : 'create',
            ];
        }

        return $out;
    }
}
