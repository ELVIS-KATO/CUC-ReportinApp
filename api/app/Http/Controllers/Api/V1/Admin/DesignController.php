<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Exceptions\AppException;
use App\Forms\DefinitionUpgrader;
use App\Forms\DefinitionValidator;
use App\Forms\Formula\ArrayContext;
use App\Forms\Formula\Evaluator;
use App\Forms\Formula\FormulaException;
use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Form;
use App\Models\FormVersion;
use App\Models\Period;
use App\Models\ReportingPolicy;
use App\Models\Submission;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\ReportingRules;
use App\Support\ConferenceClock;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Form builder (forms.design: the IT admin, D19; N12, recommended: directors no longer design their
 * own forms, they request changes). A form has at most one unpublished draft version.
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
        $input = $request->validate([
            'key' => ['required', 'string', 'max:64', 'regex:/^[a-z0-9_]+$/', 'unique:forms,key'],
            'title' => ['required', 'string', 'max:200'],
            'title_lg' => ['nullable', 'string', 'max:200'],
            'cycle' => ['required', 'in:'.implode(',', ReportingRules::CYCLES)],
            'subject_level' => ['required', 'in:district,zone'],
            'owner_department' => ['nullable', 'string', 'exists:departments,key'],
            'due_offset_days' => ['nullable', 'integer', 'min:0', 'max:60'],
            'template' => ['nullable', 'string'],
        ]);
        $user = $request->user();
        $department = isset($input['owner_department'])
            ? Department::query()->where('key', $input['owner_department'])->first()
            : null;

        if (! $user->hasPermissionTo('forms.design')) {
            throw AppException::forbidden();
        }

        $definition = DefinitionUpgrader::toV2($this->baseDefinition($input, $department?->key, $input['template'] ?? null));

        $form = DB::transaction(function () use ($input, $department, $definition, $user) {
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
            FormVersion::query()->create([
                'form_id' => $form->id,
                'version' => 1,
                'definition' => $definition,
                'checksum' => self::checksum($definition),
                'published_at' => null,
                'created_by' => $user->id,
            ]);
            AuditLogger::record('form.create', $form->conference_id, $user->id, 'form', $form->id, [
                'key' => $form->key, 'template' => $input['template'] ?? null,
            ]);

            return $form;
        });

        return response()->json($this->detail($form->fresh()), 201);
    }

    public function show(Request $request, Form $form): JsonResponse
    {
        $this->mustDesign($request->user(), $form);

        return response()->json($this->detail($form));
    }

    public function saveDraft(Request $request, Form $form): JsonResponse
    {
        $this->mustDesign($request->user(), $form);
        $input = $request->validate(['definition' => ['required', 'array']]);
        // New versions are stored as schema v2 (L106); a v1 document from an older builder is upgraded.
        $definition = DefinitionUpgrader::toV2($input['definition']);

        if (($definition['key'] ?? null) !== $form->key) {
            $definition['key'] = $form->key;
        }

        $issues = $this->definitionIssues($definition);
        if ($issues !== []) {
            return response()->json(['error' => ['code' => 'definition_invalid', 'message' => 'Definition has problems', 'details' => $issues]], 422);
        }

        $user = $request->user();
        $draft = DB::transaction(function () use ($form, $definition, $user) {
            $draft = $form->draftVersion();
            $diff = $draft
                ? self::diffSummary($draft->definition ?? [], $definition)
                : self::diffSummary($form->currentVersion?->definition ?? [], $definition);
            if ($draft) {
                $draft->update(['definition' => $definition, 'checksum' => self::checksum($definition)]);
            } else {
                $draft = FormVersion::query()->create([
                    'form_id' => $form->id,
                    'version' => ($form->versions()->max('version') ?? 0) + 1,
                    'definition' => $definition,
                    'checksum' => self::checksum($definition),
                    'published_at' => null,
                    'created_by' => $user->id,
                ]);
            }
            AuditLogger::record('form.draft.save', $form->conference_id, $user->id, 'form', $form->id, $diff);

            return $draft;
        });

        return response()->json(['version' => $draft->version, 'saved_at' => $draft->updated_at?->toIso8601String()]);
    }

    public function publish(Request $request, Form $form): JsonResponse
    {
        $this->mustDesign($request->user(), $form);
        $draft = $form->draftVersion()
            ?? throw AppException::invalid('no_draft', 'form', [], 'No draft version to publish');

        $issues = $this->definitionIssues($draft->definition ?? []);
        if ($issues !== []) {
            return response()->json(['error' => ['code' => 'definition_invalid', 'message' => 'Definition has problems', 'details' => $issues]], 422);
        }

        $appliesFrom = $draft->definition['applies_from'] ?? null;
        $currentStart = Period::query()->where('cycle', $draft->definition['cycle'] ?? $form->cycle)
            ->where('starts_on', '<=', ConferenceClock::today())->orderByDesc('starts_on')->value('starts_on');
        if (is_string($appliesFrom) && $currentStart !== null && $appliesFrom < Carbon::parse($currentStart)->toDateString()) {
            // D45: a version never reaches back into a period that is already over.
            throw AppException::invalid('invalid_applies_from', 'applies_from');
        }

        $user = $request->user();
        DB::transaction(function () use ($form, $draft, $user) {
            $diff = self::diffSummary($form->currentVersion?->definition ?? [], $draft->definition);
            $def = $draft->definition;
            $department = isset($def['owner_department'])
                ? Department::query()->where('key', $def['owner_department'])->first()
                : null;
            // D65, D70: the version carries its cycle and subject level and the date it applies
            // from; the form row follows the version that governs today.
            $draft->update([
                'published_at' => now(),
                'cycle' => $def['cycle'] ?? $form->cycle,
                'subject_level' => $def['subject_level'] ?? $form->subject_level,
                'applies_from' => $def['applies_from'] ?? null,
            ]);
            $form->update([
                'current_version_id' => $draft->id,
                'name' => $def['title']['en'] ?? $form->name,
                'department_id' => $department?->id ?? $form->department_id,
                ...$form->attributesFromDefinition($def),
                'status' => 'published',
            ]);
            $form->syncGoverningShape();
            $this->syncDueRule($form->fresh(), $def, $user);
            AuditLogger::record('form.publish', $form->conference_id, $user->id, 'form', $form->id,
                ['version' => $draft->version] + $diff);
        });

        return response()->json([
            'version' => $draft->version,
            'applies_to' => $this->appliesTo($form->fresh()),
        ]);
    }

    public function discardDraft(Request $request, Form $form): JsonResponse
    {
        $this->mustDesign($request->user(), $form);
        $draft = $form->draftVersion()
            ?? throw AppException::invalid('no_draft', 'form', [], 'No draft version to discard');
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
        $draft = $form->draftVersion();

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
            'can_publish' => $draft !== null,
        ];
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
            ] : null,
            'applies_to' => $this->appliesTo($form),
        ];
    }

    /** First period of the form's cycle that has not opened yet — what a publish applies to. */
    private function appliesTo(Form $form): ?array
    {
        $period = Period::query()
            ->where('cycle', $form->cycle)
            ->where('starts_on', '>', ConferenceClock::today($form->conference_id))
            ->orderBy('starts_on')
            ->first();

        return $period ? ['id' => $period->id, 'label' => $period->label, 'starts_on' => $period->starts_on->toDateString()] : null;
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

    /**
     * Structured issues with JSON paths for the editor: the one definition validator (shared with
     * the engine, L106), run on the v2 shape of the document.
     *
     * @return list<array{path: string|null, code: string, message: string}>
     */
    private function definitionIssues(array $def): array
    {
        return DefinitionValidator::issues(DefinitionUpgrader::toV2($def));
    }

    /**
     * Section/field keys added, removed or changed between two definitions.
     *
     * @return array<string, array<int, string>>
     */
    public static function diffSummary(array $old, array $new): array
    {
        $flat = function (array $def): array {
            $out = [];
            $walk = function (array $section, string $prefix) use (&$walk, &$out): void {
                $out[$prefix] = $section['layout'] ?? '';
                foreach (['fields', 'rows', 'items', 'entries', 'columns'] as $c) {
                    foreach ((array) ($section[$c] ?? []) as $el) {
                        if (is_array($el) && isset($el['key'])) {
                            $out["{$prefix}.{$el['key']}"] = json_encode($el);
                        }
                    }
                }
                foreach ((array) ($section['blocks'] ?? []) as $j => $block) {
                    if (is_array($block)) {
                        $walk($block, "{$prefix}.blocks[{$j}]");
                    }
                }
            };
            foreach ((array) ($def['sections'] ?? []) as $s) {
                if (is_array($s) && isset($s['key'])) {
                    $walk($s, 'section:'.$s['key']);
                }
            }

            return $out;
        };

        $a = $flat($old);
        $b = $flat($new);

        return [
            'added' => array_values(array_diff(array_keys($b), array_keys($a))),
            'removed' => array_values(array_diff(array_keys($a), array_keys($b))),
            'changed' => array_values(array_filter(array_keys($b), fn ($k) => isset($a[$k]) && $a[$k] !== $b[$k])),
        ];
    }

    private static function checksum(array $definition): string
    {
        return hash('sha256', json_encode($definition, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}
