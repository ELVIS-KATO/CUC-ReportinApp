<?php

namespace App\Services\Forms;

use App\Http\Controllers\Api\V1\Admin\FormAudienceController;
use App\Models\Department;
use App\Models\Form;
use App\Models\FormHomeStat;
use App\Models\FormRequest;
use App\Models\FormRequestFile;
use App\Models\FormVersion;
use App\Models\FormVersionApproval;
use App\Models\User;

/**
 * The phase 5 builder and review shapes of API_CONTRACT.md "Phase 5, Shared shapes": Summary,
 * Version row, Approval, Request, RequestFile, HomeStat, Unit and User. One place, so the builder,
 * the reviews and the requests answer with the same keys.
 */
final class FormPresenter
{
    /** Request statuses that count as "open" for `open_request_id`. */
    private const LIVE_REQUEST = [FormRequest::OPEN, FormRequest::BUILDING, FormRequest::IN_REVIEW, FormRequest::APPROVED];

    /** @return array{id: int, name: string}|null */
    public static function user(?User $user): ?array
    {
        return $user ? ['id' => $user->id, 'name' => $user->name] : null;
    }

    /** @return array{key: string, name: string, kind: string}|null */
    public static function unit(?Department $unit): ?array
    {
        return $unit ? ['key' => $unit->key, 'name' => $unit->name, 'kind' => $unit->kind ?? Department::KIND_DEPARTMENT] : null;
    }

    /** The builder's badge (Summary `state`). */
    public static function state(Form $form, ?FormVersion $draft): string
    {
        if ($form->status === 'retired') {
            return 'retired';
        }
        if ($draft !== null) {
            return $draft->state === FormVersion::STATE_IN_REVIEW ? FormVersion::STATE_IN_REVIEW : FormVersion::STATE_DRAFT;
        }

        return $form->current_version_id === null ? FormVersion::STATE_DRAFT : FormVersion::STATE_PUBLISHED;
    }

    /** @return array<string, mixed> Summary */
    public static function summary(Form $form): array
    {
        $draft = $form->draftVersion();
        $latest = $draft?->latestApproval();
        $openRequest = FormRequest::query()->where('form_id', $form->id)->whereIn('status', self::LIVE_REQUEST)
            ->orderByDesc('created_at')->orderByDesc('id')->value('id');

        return [
            'key' => $form->key,
            'name' => $form->name,
            'cycle' => $form->cycle,
            'subject_level' => $form->subject_level,
            'department' => $form->department?->name,
            'department_key' => $form->department?->key,
            'status' => $form->status,
            'published_version' => $form->currentVersion?->version,
            'published_at' => $form->currentVersion?->published_at?->toIso8601String(),
            'draft_version' => $draft?->version,
            'can_publish' => $draft !== null && $draft->state === FormVersion::STATE_IN_REVIEW
                && $latest?->decision === FormVersionApproval::APPROVED && $latest->checksum === $draft->checksum,
            'state' => self::state($form, $draft),
            'draft_state' => $draft?->state === FormVersion::STATE_IN_REVIEW ? FormVersion::STATE_IN_REVIEW : ($draft ? FormVersion::STATE_DRAFT : null),
            'retired_from' => $form->retired_from?->toDateString(),
            'open_request_id' => $openRequest,
            'approval' => $latest ? [
                'decision' => $latest->decision,
                'at' => $latest->decided_at?->toIso8601String(),
                'by_unit' => self::unit($latest->unit),
                'current' => $latest->checksum === $draft->checksum,
            ] : null,
        ];
    }

    /** @return array<string, mixed> Version row */
    public static function version(FormVersion $version): array
    {
        return [
            'version' => $version->version,
            'state' => $version->state,
            'checksum' => $version->checksum,
            'published_at' => $version->published_at?->toIso8601String(),
            'applies_from' => $version->applies_from?->toDateString(),
            'cycle' => $version->cycle ?? ($version->definition['cycle'] ?? null),
            'subject_level' => $version->subject_level ?? ($version->definition['subject_level'] ?? null),
            'created_by' => self::user($version->creator),
            'submitted_at' => $version->submitted_at?->toIso8601String(),
            'submitted_by' => self::user($version->submitter),
            'request_id' => $version->request_id,
        ];
    }

    /** @return array<string, mixed> Approval */
    public static function approval(FormVersionApproval $approval, ?FormVersion $version = null): array
    {
        $version ??= $approval->formVersion;

        return [
            'id' => $approval->id,
            'version' => $version?->version,
            'checksum' => $approval->checksum,
            'decision' => $approval->decision,
            'applies_to_current_period' => $approval->applies_to_current_period,
            'note' => $approval->note,
            'decided_by' => self::user($approval->decider),
            'unit' => self::unit($approval->unit),
            'decided_at' => $approval->decided_at?->toIso8601String(),
            'current' => $version !== null && $approval->checksum === $version->checksum,
        ];
    }

    /** @return list<array<string, mixed>> every approval of the form's versions, newest first */
    public static function approvals(Form $form): array
    {
        $versions = $form->versions()->withTrashed()->get()->keyBy('id');

        return FormVersionApproval::query()->with(['decider', 'unit'])->whereIn('form_version_id', $versions->keys())
            ->orderByDesc('decided_at')->orderByDesc('id')->get()
            ->map(fn (FormVersionApproval $a) => self::approval($a, $versions[$a->form_version_id]))->values()->all();
    }

    /** @return array<string, mixed> Request */
    public static function request(FormRequest $request): array
    {
        $version = FormVersion::query()->where('request_id', $request->id)->orderByDesc('version')->first();

        return [
            'id' => $request->id,
            'kind' => $request->kind,
            'status' => $request->status,
            'unit' => self::unit($request->unit),
            'form' => $request->form ? ['key' => $request->form->key, 'name' => $request->form->name] : null,
            'title' => $request->title,
            'details' => $request->details,
            'requested_by' => self::user($request->requester),
            'created_at' => $request->created_at?->toIso8601String(),
            'decided_by' => self::user($request->decider),
            'decided_at' => $request->decided_at?->toIso8601String(),
            'decision_note' => $request->decision_note,
            'files' => $request->files()->with('uploader')->orderBy('id')->get()->map(fn (FormRequestFile $f) => self::file($f))->values()->all(),
            'version' => $version ? ['version' => $version->version, 'state' => $version->state] : null,
        ];
    }

    /** @return array<string, mixed> RequestFile */
    public static function file(FormRequestFile $file): array
    {
        return [
            'id' => $file->id, 'name' => $file->name, 'mime' => $file->mime, 'size' => (int) $file->size,
            'uploaded_by' => self::user($file->uploader), 'uploaded_at' => $file->created_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> HomeStat */
    public static function homeStat(FormHomeStat $stat): array
    {
        return [
            'id' => $stat->id, 'field_key' => $stat->field_key, 'kind' => $stat->kind, 'label' => $stat->label,
            'total' => $stat->total, 'sort' => $stat->sort, 'active' => $stat->active,
        ];
    }

    /** @return list<array<string, mixed>> */
    public static function homeStats(Form $form): array
    {
        return FormHomeStat::query()->where('form_id', $form->id)->orderBy('sort')->orderBy('id')->get()
            ->map(fn (FormHomeStat $s) => self::homeStat($s))->values()->all();
    }

    /** @return array<string, mixed> the ticks (`GET /admin/forms/{key}/audiences`) */
    public static function audiences(Form $form): array
    {
        return FormAudienceController::payloadFor($form);
    }
}
