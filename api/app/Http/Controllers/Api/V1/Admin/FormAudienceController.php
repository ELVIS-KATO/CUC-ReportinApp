<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Exceptions\AppException;
use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Form;
use App\Models\FormAudience;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** D27, D74: who a form is sent to and who may see it, optionally per section (form_audiences.manage). */
class FormAudienceController extends Controller
{
    public function show(Form $form): JsonResponse
    {
        return response()->json(self::payloadFor($form));
    }

    public function update(Request $request, Form $form): JsonResponse
    {
        $rowRules = fn (string $p) => [
            $p => ['present', 'array', 'max:100'],
            "$p.*.unit_key" => ['nullable', 'string', 'max:60'],
            "$p.*.audience" => ['nullable', Rule::in([FormAudience::AUDIENCE_UNIT, FormAudience::AUDIENCE_ZONE_LEADERS])],
            "$p.*.section_key" => ['nullable', 'string', 'max:60'],
        ];
        $input = $request->validate([...$rowRules('recipients'), ...$rowRules('viewers')]);
        $sections = array_column($form->currentVersion?->definition['sections'] ?? [], 'key');
        $units = Department::query()->pluck('id', 'key');
        $before = self::payloadFor($form);

        $rows = [];
        foreach (['recipient' => $input['recipients'], 'viewer' => $input['viewers']] as $relation => $list) {
            foreach ($list as $row) {
                $audience = $row['audience'] ?? FormAudience::AUDIENCE_UNIT;
                $unitId = null;
                if ($audience === FormAudience::AUDIENCE_UNIT) {
                    $unitId = $units[$row['unit_key'] ?? ''] ?? throw AppException::invalid('validation_failed', 'unit_key');
                } elseif ($relation === 'recipient') {
                    throw AppException::invalid('validation_failed', 'audience');
                }
                $section = $row['section_key'] ?? null;
                if ($section !== null && ! in_array($section, $sections, true)) {
                    throw AppException::invalid('validation_failed', 'section_key');
                }
                $rows[$relation.':'.$audience.':'.$unitId.':'.$section] = compact('relation', 'audience', 'unitId', 'section');
            }
        }

        DB::transaction(function () use ($form, $rows) {
            FormAudience::query()->where('form_id', $form->id)->delete();
            foreach ($rows as $r) {
                FormAudience::query()->create([
                    'form_id' => $form->id, 'department_id' => $r['unitId'], 'audience' => $r['audience'],
                    'relation' => $r['relation'], 'section_key' => $r['section'],
                ]);
            }
        });
        $form->unsetRelation('audiences');
        $after = self::payloadFor($form);
        AuditLogger::record('form_audiences.update', $form->conference_id, $request->user()->id, 'form', $form->id, [
            'before' => $before, 'after' => $after,
        ]);

        return response()->json($after);
    }

    /** @return array<string, mixed> the ticks of a form: owner, Sent to and Seen by */
    public static function payloadFor(Form $form): array
    {
        $rows = FormAudience::query()->with('unit:id,key,name')->where('form_id', $form->id)->orderBy('id')->get();
        $present = fn (FormAudience $a) => [
            'unit_key' => $a->unit?->key, 'unit' => $a->unit?->name, 'audience' => $a->audience, 'section_key' => $a->section_key,
        ];

        return [
            'owner' => $form->department ? ['key' => $form->department->key, 'name' => $form->department->name] : null,
            'recipients' => $rows->where('relation', FormAudience::RECIPIENT)->map($present)->values(),
            'viewers' => $rows->where('relation', FormAudience::VIEWER)->map($present)->values(),
        ];
    }
}
