<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Exceptions\AppException;
use App\Forms\Calculator;
use App\Forms\Definition;
use App\Forms\DefinitionDiff;
use App\Forms\DefinitionUpgrader;
use App\Forms\Formula\ArrayContext;
use App\Forms\Formula\Evaluator;
use App\Forms\Formula\FormulaException;
use App\Http\Controllers\Api\V1\ConfigController;
use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Form;
use App\Models\FormDraftSave;
use App\Models\FormRequest;
use App\Models\FormVersion;
use App\Models\Period;
use App\Models\ReportingPolicy;
use App\Models\Submission;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Export\PaperData;
use App\Services\Forms\FormChecks;
use App\Services\Forms\FormFile;
use App\Services\Forms\FormImpact;
use App\Services\Forms\FormPresenter;
use App\Services\Forms\FormRetirement;
use App\Services\Forms\FormReviewFlow;
use App\Services\Forms\FormTransfer;
use App\Services\Forms\HomeCards;
use App\Services\Forms\HomeStats;
use App\Services\Forms\VersionMove;
use App\Services\ReportingRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use TypeError;

/**
 * Form builder (forms.design: the IT admin, D19; N12, recommended: directors no longer design their
 * own forms, they request changes). A form has at most one unpublished version, a `draft` or a
 * version `in_review`. Phase 5 (L141-L159): drafts save on the structural checks and get every
 * other issue back (L143); a version is published only after its owner approved it unchanged
 * (L142, L148); published versions are never changed (the FormVersion guard).
 */
class DesignController extends Controller
{
    public function forms(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json(['data' => Form::query()->with(['department', 'currentVersion'])
            ->orderBy('key')->get()
            ->filter(fn (Form $f) => $this->canDesign($user, $f))
            ->map(fn (Form $f) => $this->summary($f))->values()]);
    }

    public function storeForm(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user->hasPermissionTo('forms.design')) {
            throw AppException::forbidden();
        }
        $input = $request->validate([
            'key' => ['required', 'string', 'max:64', 'regex:/^[a-z0-9_]+$/'],
            'title' => ['required', 'string', 'max:200'],
            'title_lg' => ['nullable', 'string', 'max:200'],
            'cycle' => ['required', 'in:'.implode(',', ReportingRules::CYCLES)],
            'subject_level' => ['required', 'in:district,zone'],
            'owner_department' => ['nullable', 'string', Rule::exists('departments', 'key')->where('conference_id', $user->conference_id)->whereNull('deleted_at')],
            'due_offset_days' => ['nullable', 'integer', 'min:0', 'max:60'],
            'template' => ['nullable', 'string'],
            'request_id' => ['nullable', 'integer'],
        ]);
        // M8: keys are never reused in a conference, soft-deleted forms included.
        if (Form::withTrashed()->where('key', $input['key'])->exists()) {
            throw AppException::invalid('key_taken', 'key');
        }
        $formRequest = null;
        if (isset($input['request_id'])) {
            $formRequest = FormRequest::query()->whereKey($input['request_id'])->where('kind', 'new')
                ->whereIn('status', [FormRequest::OPEN, FormRequest::BUILDING])->whereNull('form_id')->first()
                ?? throw AppException::invalid('owner_request_required', 'request_id');
        }
        // The owner of a requested form is the requesting unit (D4, L142).
        $department = $formRequest?->unit ?? (isset($input['owner_department'])
            ? Department::query()->where('key', $input['owner_department'])->first()
            : null);

        $definition = DefinitionUpgrader::toV2($this->baseDefinition($input, $department?->key, $input['template'] ?? null));

        $form = DB::transaction(function () use ($input, $department, $definition, $user, $formRequest) {
            $form = Form::query()->create([
                'key' => $input['key'],
                'name' => $input['title'],
                'department_id' => $department?->id,
                'cycle' => $input['cycle'],
                'subject_level' => $input['subject_level'],
                'status' => 'draft',
            ]);
            // D33: a form's due date is a reporting-policy row; a brand-new form's applies at once.
            if (isset($input['due_offset_days'])) {
                ReportingRules::put($user, 'form', null, $form, 'due_rule',
                    ['type' => 'days_after_end', 'days' => (int) $input['due_offset_days']], 'Set in the form builder', self::FROM_START);
            }
            $checksum = self::checksum($definition);
            FormVersion::query()->create([
                'form_id' => $form->id,
                'version' => 1,
                'definition' => $definition,
                'checksum' => $checksum,
                'published_at' => null,
                'state' => FormVersion::STATE_DRAFT,
                'created_by' => $user->id,
                'request_id' => $formRequest?->id,
            ]);
            $formRequest?->update(['form_id' => $form->id, 'status' => FormRequest::BUILDING]);
            AuditLogger::record('form.create', $form->conference_id, $user->id, 'form', $form->id, array_filter([
                'after' => ['key' => $form->key, 'owner' => $department?->key, 'version' => 1, 'checksum' => $checksum],
                'template' => $input['template'] ?? null,
                'request_id' => $formRequest?->id,
            ], fn ($v) => $v !== null));

            return $form;
        });

        return response()->json($this->detail($form->fresh()), 201);
    }

    public function show(Request $request, Form $form): JsonResponse
    {
        $this->mustDesign($request->user(), $form);

        return response()->json($this->detail($form));
    }

    /**
     * L143: a draft saves on the structural checks alone, so a half-built form can be kept; the
     * strict, review and warning checks come back as `issues`. Each save first appends the
     * definition it replaces to form_draft_saves (M6) and audits the changed paths.
     */
    public function saveDraft(Request $request, Form $form): JsonResponse
    {
        $this->mustDesign($request->user(), $form);
        $input = $request->validate(['definition' => ['required', 'array']]);
        // New versions are stored as schema v2 (L106); a v1 document from an older builder is upgraded.
        $definition = DefinitionUpgrader::toV2($input['definition']);

        if (($definition['key'] ?? null) !== $form->key) {
            $definition['key'] = $form->key;
        }

        $blocking = FormChecks::structural($definition);
        if ($blocking !== []) {
            return FormChecks::invalid($blocking);
        }
        if ($form->draftVersion()?->state === FormVersion::STATE_IN_REVIEW) {
            throw AppException::conflict('draft_in_review');
        }

        $user = $request->user();
        [$draft, $seq] = DB::transaction(function () use ($form, $definition, $user) {
            Form::query()->whereKey($form->id)->lockForUpdate()->first();
            $draft = $form->draftVersion();
            if ($draft?->state === FormVersion::STATE_IN_REVIEW) {
                throw AppException::conflict('draft_in_review');
            }
            $checksum = self::checksum($definition);
            $seq = 0;
            if ($draft) {
                $before = $draft->definition ?? [];
                $seq = (int) FormDraftSave::query()->where('form_version_id', $draft->id)->max('seq') + 1;
                FormDraftSave::query()->create([
                    'form_version_id' => $draft->id, 'seq' => $seq, 'definition' => $before,
                    'checksum' => $draft->checksum, 'saved_by' => $user->id,
                ]);
                $draft->update(['definition' => $definition, 'checksum' => $checksum]);
            } else {
                $before = $form->currentVersion?->definition ?? [];
                $draft = FormVersion::query()->create([
                    'form_id' => $form->id,
                    'version' => ($form->versions()->max('version') ?? 0) + 1,
                    'definition' => $definition,
                    'checksum' => $checksum,
                    'published_at' => null,
                    'state' => FormVersion::STATE_DRAFT,
                    'created_by' => $user->id,
                ]);
            }
            $capped = DefinitionDiff::capped(DefinitionDiff::paths($before, $definition));
            AuditLogger::record('form.draft.save', $form->conference_id, $user->id, 'form', $form->id, [
                'version' => $draft->version, 'seq' => $seq, 'changes' => $capped['changes'],
            ] + ($capped['truncated'] ? ['truncated' => true] : []));

            return [$draft, $seq];
        });

        return response()->json([
            'version' => $draft->version,
            'state' => $draft->state,
            'checksum' => $draft->checksum,
            'saved_at' => $draft->updated_at?->toIso8601String(),
            'issues' => FormChecks::all($definition, $form->conference_id),
        ]);
    }

    /** draft → in_review (B4). The owner members are told. */
    public function submitReview(Request $request, Form $form): JsonResponse
    {
        $this->mustDesign($request->user(), $form);
        $input = $request->validate(['note' => ['nullable', 'string', 'max:2000'], 'request_id' => ['nullable', 'integer']]);
        $version = FormReviewFlow::submit($form, $request->user(), $input['request_id'] ?? null, $input['note'] ?? null);

        return response()->json([
            'version' => $version->version, 'state' => $version->state, 'checksum' => $version->checksum,
            'submitted_at' => $version->submitted_at?->toIso8601String(),
        ]);
    }

    /** in_review → draft (B4), by the IT admin. */
    public function withdrawReview(Request $request, Form $form): JsonResponse
    {
        $this->mustDesign($request->user(), $form);
        $version = FormReviewFlow::withdraw($form, $request->user());

        return response()->json(['version' => $version->version, 'state' => $version->state]);
    }

    /** The D45 counts for publishing a version now (B4). */
    public function impact(Request $request, Form $form): JsonResponse
    {
        $this->mustDesign($request->user(), $form);
        $request->validate(['version' => ['nullable', 'integer', 'min:1']]);
        if ($request->filled('version')) {
            $version = $form->versions()->where('version', (int) $request->input('version'))->first()
                ?? throw AppException::notFound();
        } else {
            $version = $form->draftVersion() ?? throw AppException::invalid('no_draft', 'version');
        }

        return response()->json(FormImpact::of($form, $version));
    }

    /**
     * in_review → published (B4). Only with the owner's current approval (L142, L148).
     * `applies_from` comes from the draft definition, never from the request (L152): the first
     * version applies from the start (L159), a later one from the next period or, when the owner
     * chose it, the current period (D45).
     */
    public function publish(Request $request, Form $form): JsonResponse
    {
        $this->mustDesign($request->user(), $form);
        $draft = $form->draftVersion()
            ?? throw AppException::invalid('no_draft', 'form', [], 'No draft version to publish');
        $approval = FormReviewFlow::assertApproved($draft);

        $issues = FormChecks::errors($draft->definition ?? []);
        if ($issues !== []) {
            return FormChecks::invalid($issues);
        }

        $cycle = FormImpact::cycleOf($draft, $form);
        $own = $draft->definition['applies_from'] ?? null;
        $currentStart = FormImpact::currentPeriod($cycle, $form->conference_id)?->starts_on?->toDateString();
        if (is_string($own) && $currentStart !== null && $own < $currentStart) {
            // D45: a version never reaches back into a period that is already over.
            throw AppException::invalid('invalid_applies_from', 'applies_from');
        }
        $first = FormImpact::isFirstVersion($form, $draft);
        $toCurrent = ! $first && $approval->applies_to_current_period;
        $appliesFrom = FormImpact::appliesFrom($form, $draft, $toCurrent);

        $user = $request->user();
        $moved = DB::transaction(function () use ($form, $draft, $user, $appliesFrom, $toCurrent) {
            $previous = $form->currentVersion;
            $before = ['current_version' => $previous?->version, 'status' => $form->status];
            $def = $draft->definition;
            $department = isset($def['owner_department'])
                ? Department::query()->where('key', $def['owner_department'])->first()
                : null;
            // D65, D70: the version carries its cycle and subject level and the date it applies
            // from; the form row follows the version that governs today.
            $draft->update([
                'published_at' => now(),
                'state' => FormVersion::STATE_PUBLISHED,
                'cycle' => $def['cycle'] ?? $form->cycle,
                'subject_level' => $def['subject_level'] ?? $form->subject_level,
                'applies_from' => $appliesFrom,
                'applies_to_current_period' => $toCurrent,
            ]);
            $form->update([
                'current_version_id' => $draft->id,
                'name' => $def['title']['en'] ?? $form->name,
                'department_id' => $department?->id ?? $form->department_id,
                ...$form->attributesFromDefinition($def),
                'status' => $form->status === 'retired' ? 'retired' : 'published',
            ]);
            $form->syncGoverningShape();
            $this->syncDueRule($form->fresh(), $def, $user);
            $linked = $draft->request;
            if ($linked && ! $linked->isClosed()) {
                $linked->update(['status' => FormRequest::PUBLISHED]);
            }
            // D45, L146: with the owner's current-period choice, the period's open drafts move.
            $moved = $toCurrent ? VersionMove::moveDrafts($form, $draft->fresh(), $user) : 0;
            $capped = DefinitionDiff::capped(DefinitionDiff::paths($previous?->definition ?? [], $def));
            AuditLogger::record('form.publish', $form->conference_id, $user->id, 'form', $form->id, [
                'version' => $draft->version,
                'before' => $before,
                'after' => ['current_version' => $draft->version, 'status' => $form->fresh()->status],
                'changes' => $capped['changes'],
                'moved_drafts' => $moved,
            ] + ($capped['truncated'] ? ['truncated' => true] : []));

            return $moved;
        });

        $appliesTo = FormImpact::firstPeriodFrom($cycle, $appliesFrom);
        if ($first || $toCurrent) {
            $appliesTo = FormImpact::currentPeriod($cycle, $form->conference_id) ?? $appliesTo;
            if ($appliesTo && $appliesTo->starts_on->toDateString() < $appliesFrom) {
                $appliesTo = FormImpact::firstPeriodFrom($cycle, $appliesFrom);
            }
        }

        return response()->json([
            'version' => $draft->version,
            'applies_from' => $appliesFrom,
            'applies_to' => FormImpact::period($appliesTo),
            'applies_to_current_period' => $toCurrent,
            'moved_drafts' => $moved,
        ]);
    }

    /** published → retired, on a `retire` request of the owner unit (B6, L145). */
    public function retire(Request $request, Form $form): JsonResponse
    {
        $this->mustDesign($request->user(), $form);
        $input = $request->validate([
            'request_id' => ['required', 'integer'],
            'from_period_id' => ['nullable', 'integer'],
        ]);
        $form = FormRetirement::retire($form, $request->user(), (int) $input['request_id'],
            isset($input['from_period_id']) ? (int) $input['from_period_id'] : null);

        return response()->json(['status' => $form->status, 'retired_from' => $form->retired_from?->toDateString()]);
    }

    /** retired → published, on a `retire` or `change` request of the owner unit (B6, L145). */
    public function unretire(Request $request, Form $form): JsonResponse
    {
        $this->mustDesign($request->user(), $form);
        $input = $request->validate(['request_id' => ['required', 'integer']]);
        $form = FormRetirement::unretire($form, $request->user(), (int) $input['request_id']);

        return response()->json(['status' => $form->status, 'retired_from' => null]);
    }

    /** Duplicate (B9, L150): one version's definition becomes version 1 of a new form, in draft. */
    public function duplicate(Request $request, Form $form): JsonResponse
    {
        $this->mustDesign($request->user(), $form);
        $input = $request->validate([
            'key' => ['required', 'string', 'max:64', 'regex:/^[a-z0-9_]+$/'],
            'title' => ['required', 'string', 'max:200'],
            'title_lg' => ['nullable', 'string', 'max:200'],
            'from_version' => ['nullable', 'integer', 'min:1'],
            'owner_unit_key' => ['nullable', 'string', 'max:60'],
        ]);
        $copy = FormTransfer::duplicate($form, $request->user(), $input);

        return response()->json(['form' => $this->summary($copy)], 201);
    }

    /**
     * The export file of a version (B9, design section 6): by default the newest version, the
     * unpublished one when there is one. Audited as `form.export` with the file's checksum.
     */
    public function export(Request $request, Form $form): Response
    {
        $this->mustDesign($request->user(), $form);
        $request->validate(['version' => ['nullable', 'integer', 'min:1']]);
        $version = $request->filled('version')
            ? $form->versions()->where('version', (int) $request->input('version'))->first()
            : $form->versions()->orderByDesc('version')->first();
        if ($version === null) {
            throw AppException::notFound();
        }
        $file = FormFile::build($form, $version);
        AuditLogger::record('form.export', $form->conference_id, $request->user()->id, 'form', $form->id, [
            'version' => (int) $version->version, 'checksum' => $file['checksum'],
        ]);

        return response(FormFile::encode($file), 200, [
            'Content-Type' => 'application/json; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.FormFile::name($form, $version).'"',
        ]);
    }

    /** Import a form file (B9, design section 6) as a new form or the next version of one; never published. */
    public function import(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user->hasPermissionTo('forms.design')) {
            throw AppException::forbidden();
        }
        $input = $request->validate([
            'file' => ['required', 'file'],
            'mode' => ['required', 'string', 'in:new,draft_of'],
            'key' => ['nullable', 'string', 'max:64', 'regex:/^[a-z0-9_]+$/'],
        ]);
        $result = FormTransfer::import($request->file('file'), $input['mode'], $input['key'] ?? null, $user);

        return response()->json([
            'form' => $this->summary($result['form']), 'issues' => $result['issues'], 'warnings' => $result['warnings'],
        ], 201);
    }

    /**
     * The paper preview (B10, L151): the paper model (L109) of a definition, by default the
     * unpublished version's, else the current one's, filled with sample answers and marked
     * "Sample": no reference, no verify code, no QR code. The calculated fields are worked out as a
     * save would. Nothing is stored and nothing is audited.
     */
    public function paperPreview(Request $request, Form $form): JsonResponse
    {
        $this->mustDesign($request->user(), $form);
        if (strlen((string) $request->getContent()) > FormFile::MAX_BYTES) {
            throw AppException::invalid('validation_failed', 'definition');
        }
        $conferenceId = (int) $form->conference_id;
        $input = $request->validate([
            'definition' => ['nullable', 'array'],
            'answers' => ['nullable', 'array'],
            'locale' => ['nullable', 'string', Rule::in(ConfigController::languages($conferenceId)['enabled'])],
        ]);
        $version = $form->draftVersion() ?? $form->currentVersion ?? throw AppException::invalid('no_draft', 'definition');
        $definition = DefinitionUpgrader::toV2($input['definition'] ?? $version->definition ?? []);
        $definition['key'] = $form->key;
        $blocking = FormChecks::structural($definition);
        if ($blocking !== []) {
            return FormChecks::invalid($blocking);
        }
        $cycle = in_array($definition['cycle'] ?? null, ReportingRules::CYCLES, true) ? $definition['cycle'] : $form->cycle;

        return response()->json(['paper' => PaperData::fromDefinition($definition, self::sampleAnswers($definition, $input['answers'] ?? []), [
            'form_key' => $form->key,
            'conference_id' => $conferenceId,
            'version' => (int) $version->version,
            'locale' => $input['locale'] ?? 'en',
            // Label tokens ({m}, {y}, {qs} …) print the current period of the definition's cycle.
            'period' => FormImpact::currentPeriod($cycle, $conferenceId),
        ])]);
    }

    /** B11 (D41, L149): the list replaces the form's Home statistics; audited with before and after. */
    public function homeStats(Request $request, Form $form): JsonResponse
    {
        $this->mustDesign($request->user(), $form);
        $input = $request->validate(HomeStats::rules());
        $rows = HomeStats::validated($form, $input['stats']);

        return response()->json(['stats' => HomeStats::replace($form, $rows, $request->user())]);
    }

    /** B11: the cards the statistics would draw, from real metrics or a sample. Nothing is stored. */
    public function homePreview(Request $request, Form $form): JsonResponse
    {
        $this->mustDesign($request->user(), $form);
        $input = $request->validate(HomeStats::rules() + [
            'locale' => ['nullable', 'string', Rule::in(ConfigController::languages((int) $form->conference_id)['enabled'])],
        ]);
        $rows = HomeStats::validated($form, $input['stats']);

        return response()->json(['cards' => HomeCards::forForm($form, $rows, $input['locale'] ?? 'en')]);
    }

    public function discardDraft(Request $request, Form $form): JsonResponse
    {
        $this->mustDesign($request->user(), $form);
        $draft = $form->draftVersion()
            ?? throw AppException::invalid('no_draft', 'form', [], 'No draft version to discard');
        if ($draft->state === FormVersion::STATE_IN_REVIEW) {
            throw AppException::conflict('draft_in_review');
        }
        $version = $draft->version;
        $draft->delete();
        AuditLogger::record('form.draft.discard', $form->conference_id, $request->user()->id, 'form', $form->id, ['version' => $version]);

        return response()->json(['discarded' => $version]);
    }

    public function templates(): JsonResponse
    {
        $dir = database_path('forms/templates');
        $templates = collect(is_dir($dir) ? glob($dir.'/*.json') : [])->map(function (string $path) {
            $data = json_decode((string) file_get_contents($path), true) ?: [];

            return [
                'key' => basename($path, '.json'),
                'name' => $data['title']['en'] ?? basename($path, '.json'),
                'description' => $data['description'] ?? null,
            ];
        })->values();

        return response()->json(['data' => $templates]);
    }

    public function testFormula(Request $request): JsonResponse
    {
        $input = $request->validate([
            'expr' => ['required', 'string', 'max:1000'],
            'answers' => ['nullable', 'array'],
            'prev' => ['nullable', 'array'],
            'church_counts' => ['nullable', 'array'],
        ]);

        try {
            $value = Evaluator::evaluateString(
                $input['expr'],
                new ArrayContext($input['answers'] ?? [], $input['prev'] ?? [], $input['church_counts'] ?? []),
            );
        } catch (FormulaException $e) {
            return response()->json(['value' => null, 'error' => $e->getMessage()], 200);
        }

        return response()->json(['value' => $value, 'error' => null]);
    }

    /**
     * Sample answers with the calculated fields worked out, as a save does (the client is never
     * trusted). Answers the engine cannot read are previewed as they were typed.
     */
    private static function sampleAnswers(array $definition, array $answers): array
    {
        try {
            return Calculator::recalculate(new Definition($definition), $answers);
        } catch (InvalidArgumentException|FormulaException|TypeError) {
            return $answers;
        }
    }

    private function mustDesign(User $user, Form $form): void
    {
        if (! $this->canDesign($user, $form)) {
            throw AppException::forbidden();
        }
    }

    private function canDesign(User $user, Form $form): bool
    {
        return $user->hasPermissionTo('forms.design');
    }

    /** @return array<string, mixed> */
    private function summary(Form $form): array
    {
        return FormPresenter::summary($form);
    }

    /** @return array<string, mixed> */
    private function detail(Form $form): array
    {
        $draft = $form->draftVersion();

        return $this->summary($form) + [
            'published' => $form->currentVersion ? [
                'version' => $form->currentVersion->version,
                'published_at' => $form->currentVersion->published_at?->toIso8601String(),
                'definition' => $form->currentVersion->definition,
            ] : null,
            'draft' => $draft ? [
                'version' => $draft->version,
                'definition' => $draft->definition,
                'updated_at' => $draft->updated_at?->toIso8601String(),
                'state' => $draft->state,
                'checksum' => $draft->checksum,
                'submitted_at' => $draft->submitted_at?->toIso8601String(),
                'submitted_by' => FormPresenter::user($draft->submitter),
                'request_id' => $draft->request_id,
                'staged_settings' => $draft->staged_settings,
            ] : null,
            'applies_to' => $this->appliesTo($form, $draft),
            'versions' => $form->versions()->with(['creator', 'submitter'])->orderByDesc('version')->get()
                ->map(fn (FormVersion $v) => FormPresenter::version($v))->values(),
            'approvals' => FormPresenter::approvals($form),
            'retired' => $form->retired_from ? [
                'from' => $form->retired_from->toDateString(),
                'at' => $form->retired_at?->toIso8601String(),
                'by' => FormPresenter::user($form->retired_by ? User::query()->find($form->retired_by) : null),
                'request_id' => $form->retire_request_id,
            ] : null,
            'home_stats' => FormPresenter::homeStats($form),
            'audiences' => FormPresenter::audiences($form),
            'requests' => FormRequest::query()->with(['unit', 'form', 'requester', 'decider'])->where('form_id', $form->id)
                ->orderByDesc('created_at')->orderByDesc('id')->get()
                ->map(fn (FormRequest $r) => FormPresenter::request($r))->values(),
        ];
    }

    /**
     * The first period the unpublished version would govern if published now with the default
     * choice: the current period for a form's first version (L159), else the first period of the
     * version's own cycle that has not opened yet (not the form row's cycle).
     */
    private function appliesTo(Form $form, ?FormVersion $draft): ?array
    {
        if ($draft === null) {
            return FormImpact::period(FormImpact::nextPeriod($form->cycle, $form->conference_id));
        }
        $cycle = FormImpact::cycleOf($draft, $form);
        $from = FormImpact::appliesFrom($form, $draft, false);

        return FormImpact::period(FormImpact::isFirstVersion($form, $draft)
            ? (FormImpact::currentPeriod($cycle, $form->conference_id) ?? FormImpact::firstPeriodFrom($cycle, $from))
            : FormImpact::firstPeriodFrom($cycle, $from));
    }

    /** Effective date for a form that has no reports yet: its own rules apply to every period. */
    private const FROM_START = '2000-01-01';

    /**
     * D33: the definition's due_rule becomes a form reporting-policy row, effective from the next
     * period (or at once for a form with no reports), only when it differs from the rule in force.
     */
    private function syncDueRule(Form $form, array $definition, User $user): void
    {
        $days = $definition['due_rule']['offset_days'] ?? null;
        if (! is_numeric($days)) {
            return;
        }
        $value = ['type' => 'days_after_end', 'days' => (int) $days];
        $hasReports = Submission::query()->where('form_id', $form->id)->exists();
        $from = $hasReports ? ReportingRules::nextEffectiveFrom($form->cycle) : self::FROM_START;
        $stored = ReportingPolicy::query()->where('scope', 'form')->where('form_id', $form->id)->where('key', 'due_rule')
            ->where('effective_from', '<=', $from)->orderByDesc('effective_from')->orderByDesc('id')->value('value');
        if ($stored != $value) {
            ReportingRules::put($user, 'form', null, $form, 'due_rule', $value, 'Published in the form builder', $hasReports ? null : self::FROM_START);
        }
    }

    /** @param array<string, mixed> $input */
    private function baseDefinition(array $input, ?string $departmentKey, ?string $templateKey): array
    {
        if ($templateKey) {
            $path = database_path("forms/templates/{$templateKey}.json");
            abort_unless(is_file($path), 422, 'Unknown template');
            $definition = json_decode((string) file_get_contents($path), true) ?: [];
            $definition['key'] = $input['key'];
            $definition['title'] = ['en' => $input['title'], 'lg' => $input['title_lg'] ?? null];
            $definition['cycle'] = $input['cycle'];
            $definition['subject_level'] = $input['subject_level'];
            $definition['owner_department'] = $departmentKey;

            return $definition;
        }

        return [
            'key' => $input['key'],
            'title' => ['en' => $input['title'], 'lg' => $input['title_lg'] ?? null],
            'cycle' => $input['cycle'],
            'subject_level' => $input['subject_level'],
            'owner_department' => $departmentKey,
            'due_rule' => isset($input['due_offset_days']) ? ['offset_days' => (int) $input['due_offset_days']] : null,
            'header' => [
                ['key' => 'district', 'type' => 'auto', 'source' => 'district.name', 'label' => ['en' => 'DISTRICT']],
                ['key' => 'submitted_at', 'type' => 'auto', 'source' => 'submission.date', 'label' => ['en' => 'DATE OF SUBMISSION']],
            ],
            'sections' => [
                ['key' => 'main', 'title' => ['en' => 'REPORT'], 'layout' => 'fields', 'fields' => [
                    ['key' => 'main_text', 'type' => 'long_text', 'label' => ['en' => 'Report'], 'required' => true],
                ]],
            ],
        ];
    }

    private static function checksum(array $definition): string
    {
        return FormVersion::checksumOf($definition);
    }
}
