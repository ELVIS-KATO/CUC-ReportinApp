<?php

namespace App\Services\Forms;

use App\Exceptions\AppException;
use App\Models\Department;
use App\Models\Form;
use App\Models\FormAudience;
use App\Models\FormRequest;
use App\Models\FormVersion;
use App\Models\FormVersionApproval;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * The ticks of a form, "Sent to" and "Seen by" (B8; D27, D74, L147): changed only with a request
 * of the owner unit, or staged on the unpublished version and applied when the owner approves it.
 * The owner and the recipients are always viewers, whatever the list says. Ticks never open giving
 * by name: SectionVisibility cuts giving sections for everyone outside D2 (D2, D24, D51).
 */
final class FormAudiences
{
    /** Request kinds and statuses that may carry a ticks change. */
    public const KINDS = ['settings', 'change'];

    public const USABLE = [FormRequest::OPEN, FormRequest::BUILDING, FormRequest::APPROVED];

    /**
     * Validated rows from a ticks list, keyed `relation:audience:unit:section`, with the owner
     * (whole form) and every recipient row added as viewers. Section keys may be any section of
     * the current version or of the unpublished one. `strict` refuses an unknown unit or section
     * (the PUT); otherwise they are dropped (applying staged ticks after units changed).
     *
     * @param  list<array<string, mixed>>  $recipients
     * @param  list<array<string, mixed>>  $viewers
     * @return array<string, array{relation: string, audience: string, unitId: int|null, section: string|null}>
     */
    public static function rows(Form $form, array $recipients, array $viewers, ?FormVersion $draft, bool $strict = true): array
    {
        $sections = array_values(array_unique(array_merge(
            array_column($form->currentVersion?->definition['sections'] ?? [], 'key'),
            array_column($draft?->definition['sections'] ?? [], 'key'),
        )));
        $units = Department::query()->pluck('id', 'key');

        $rows = [];
        foreach (['recipient' => $recipients, 'viewer' => $viewers] as $relation => $list) {
            foreach ($list as $row) {
                $audience = $row['audience'] ?? FormAudience::AUDIENCE_UNIT;
                $unitId = null;
                if ($audience === FormAudience::AUDIENCE_UNIT) {
                    $unitId = $units[$row['unit_key'] ?? ''] ?? null;
                    if ($unitId === null) {
                        if ($strict) {
                            throw AppException::invalid('validation_failed', 'unit_key');
                        }

                        continue;
                    }
                } elseif ($relation === FormAudience::RECIPIENT) {
                    if ($strict) {
                        throw AppException::invalid('validation_failed', 'audience');
                    }

                    continue;
                }
                $section = $row['section_key'] ?? null;
                if ($section !== null && ! in_array($section, $sections, true)) {
                    if ($strict) {
                        throw AppException::invalid('validation_failed', 'section_key');
                    }

                    continue;
                }
                $rows[self::rowKey($relation, $audience, $unitId, $section)] = compact('relation', 'audience', 'unitId', 'section');
            }
        }
        // Always ticked (D27): the owner sees the whole form, every recipient what it receives.
        foreach ($rows as $row) {
            if ($row['relation'] === FormAudience::RECIPIENT) {
                $rows[self::rowKey(FormAudience::VIEWER, $row['audience'], $row['unitId'], $row['section'])] ??= ['relation' => FormAudience::VIEWER] + $row;
            }
        }
        if ($form->department_id !== null) {
            $rows[self::rowKey(FormAudience::VIEWER, FormAudience::AUDIENCE_UNIT, (int) $form->department_id, null)] ??= [
                'relation' => FormAudience::VIEWER, 'audience' => FormAudience::AUDIENCE_UNIT, 'unitId' => (int) $form->department_id, 'section' => null,
            ];
        }

        return $rows;
    }

    /** Replace the form's live ticks with the rows (the old rows are soft-deleted). */
    public static function replace(Form $form, array $rows): void
    {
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
    }

    /**
     * Rows as the API shows them (`GET /admin/forms/{key}/audiences`), for the staged copy.
     *
     * @return array{recipients: list<array<string, mixed>>, viewers: list<array<string, mixed>>}
     */
    public static function present(array $rows): array
    {
        $units = Department::query()->whereIn('id', array_filter(array_column($rows, 'unitId')))->get(['id', 'key', 'name'])->keyBy('id');
        $out = ['recipients' => [], 'viewers' => []];
        foreach ($rows as $row) {
            $unit = $row['unitId'] !== null ? $units->get($row['unitId']) : null;
            $out[$row['relation'] === FormAudience::RECIPIENT ? 'recipients' : 'viewers'][] = [
                'unit_key' => $unit?->key, 'unit' => $unit?->name, 'audience' => $row['audience'], 'section_key' => $row['section'],
            ];
        }

        return $out;
    }

    /** A request that may carry a ticks change of this form (L147), else owner_request_required. */
    public static function usableRequest(Form $form, int $requestId): FormRequest
    {
        $request = FormRequest::query()->whereKey($requestId)->first();
        $usable = $request !== null && in_array($request->kind, self::KINDS, true)
            && in_array($request->status, self::USABLE, true)
            && $form->department_id !== null && (int) $request->unit_id === (int) $form->department_id
            && (int) $request->form_id === (int) $form->id;
        if (! $usable) {
            throw AppException::invalid('owner_request_required', 'request_id');
        }

        return $request;
    }

    /**
     * The owner approved the version: its staged ticks become the live ones (L147), audited with
     * the approval. Units or sections that no longer exist are dropped.
     */
    public static function applyStaged(Form $form, FormVersion $version, FormVersionApproval $approval, User $by): void
    {
        $staged = $version->staged_settings['audiences'] ?? null;
        if (! is_array($staged)) {
            return;
        }
        $before = self::live($form);
        self::replace($form, self::rows($form, (array) ($staged['recipients'] ?? []), (array) ($staged['viewers'] ?? []), $version, false));
        AuditLogger::record('form_audiences.update', $form->conference_id, $by->id, 'form', $form->id, [
            'before' => $before, 'after' => self::live($form), 'approval_id' => $approval->id,
        ]);
    }

    /** @return array<string, mixed> the live ticks of the form */
    public static function live(Form $form): array
    {
        $rows = FormAudience::query()->with('unit:id,key,name')->where('form_id', $form->id)->orderBy('id')->get();
        $present = fn (FormAudience $a) => [
            'unit_key' => $a->unit?->key, 'unit' => $a->unit?->name, 'audience' => $a->audience, 'section_key' => $a->section_key,
        ];
        $form->loadMissing('department');

        return [
            'owner' => $form->department ? ['key' => $form->department->key, 'name' => $form->department->name] : null,
            'recipients' => $rows->where('relation', FormAudience::RECIPIENT)->map($present)->values()->all(),
            'viewers' => $rows->where('relation', FormAudience::VIEWER)->map($present)->values()->all(),
        ];
    }

    private static function rowKey(string $relation, string $audience, ?int $unitId, ?string $section): string
    {
        return $relation.':'.$audience.':'.$unitId.':'.$section;
    }
}
