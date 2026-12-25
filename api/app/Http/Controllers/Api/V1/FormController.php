<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Form;
use App\Models\Period;
use App\Services\ReportingRules;
use App\Services\Translations\FormLabels;
use App\Support\ConferenceClock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FormController extends Controller
{
    /**
     * Forms open for new reports today (L145: published, or retired from a later date). With
     * `?include_retired=1` every readable form, retired ones included, for lists of old reports.
     */
    public function index(Request $request): JsonResponse
    {
        $request->validate(['include_retired' => ['nullable', 'boolean']]);
        $forms = Form::query()
            ->when($request->boolean('include_retired'), fn ($q) => $q->readable(), fn ($q) => $q->openNow())
            ->whereNotNull('current_version_id')
            ->orderBy('key')
            ->get();
        // Departments the caller belongs to: their forms are flagged `owned` (Reports defaults).
        $ownedDepartments = $request->user()->currentUnitIds();

        $data = $forms->map(fn (Form $f) => [
            'key' => $f->key,
            'name' => $f->name,
            'display_name' => $f->displayName(),
            'cycle' => $f->cycle,
            'subject_level' => $f->subject_level,
            'department' => $f->department?->name,
            'owned' => $f->department_id !== null && $ownedDepartments->contains($f->department_id),
            'status' => $f->status,
            'retired_from' => $f->retired_from?->toDateString(),
        ])->values();

        // ?grouped=1: selector grouped under Monthly / Quarterly / Bi-annual, always present; Weekly
        // and Annual groups (D59, D32/D39) appear only when a form uses them.
        if ($request->boolean('grouped')) {
            return response()->json(['groups' => collect(ReportingRules::CYCLES)
                ->map(fn ($cycle) => [
                    'cycle' => $cycle,
                    'forms' => $data->where('cycle', $cycle)->sortBy('display_name')->values(),
                ])
                ->filter(fn ($g) => in_array($g['cycle'], ReportingRules::LEGACY_CYCLES, true) || $g['forms']->isNotEmpty())
                ->values()]);
        }

        return response()->json(['data' => $data]);
    }

    /** The current published definition plus recent periods of its cycle. */
    public function show(Request $request, Form $form): JsonResponse
    {
        // The version governing today (a published version may apply only from a later period, D70).
        $version = $form->governingVersion() ?? $form->currentVersion;
        abort_if(! $version, 404);

        // ?started=1 (Reports filters): the last periods that have begun, so a monthly
        // cycle generated far ahead still offers the months people report on.
        $started = $request->boolean('started');
        $periods = Period::query()
            ->where('cycle', $form->cycle)
            ->when($started, fn ($q) => $q->where('starts_on', '<=', ConferenceClock::today($form->conference_id)))
            ->orderByDesc('year')->orderByDesc('number')
            ->limit($started ? 16 : 8)
            ->get();

        return response()->json([
            'form' => [
                'key' => $form->key,
                'name' => $form->name,
                'cycle' => $form->cycle,
                'subject_level' => $form->subject_level,
                'version' => $version->version,
                'status' => $form->status,
                'retired_from' => $form->retired_from?->toDateString(),
            ],
            // Saved form-label translations are an overlay on read (L11); the version never changes.
            'definition' => FormLabels::overlay(is_array($version->definition) ? $version->definition : [], $form->key, (int) $form->conference_id),
            'periods' => $periods->map(fn (Period $p) => [
                'id' => $p->id,
                'label' => $p->label,
                'year' => $p->year,
                'number' => $p->number,
                'starts_on' => $p->starts_on->toDateString(),
                'ends_on' => $p->ends_on->toDateString(),
                'due_on' => $form->dueOn($p)->toDateString(),
                'open' => $p->ends_on->isPast() || $p->starts_on->isPast(),
            ])->values(),
        ]);
    }
}
