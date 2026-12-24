<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\ConfigController;
use App\Http\Controllers\Controller;
use App\Models\Form;
use App\Models\Translation;
use App\Services\AuditLogger;
use App\Services\SettingsService;
use App\Services\Translations\FormLabels;
use App\Services\Translations\Terms;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The translation screen (D43, L10–L13): English and the other languages side by side for app
 * labels, terms and each form's labels; saved as overrides, audited per batch. The agent never
 * machine-translates: a missing value stays missing until a person types it.
 */
class TranslationAdminController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $input = $request->validate([
            'namespace' => ['required', Rule::in(Translation::NAMESPACES)],
            'form_key' => ['nullable', 'string', 'max:64', 'required_if:namespace,form'],
            'search' => ['nullable', 'string', 'max:100'],
            'missing' => ['nullable', 'boolean'],
        ]);
        $conferenceId = (int) $request->user()->conference_id;
        $namespace = $input['namespace'];
        $formKey = $namespace === 'form' ? $input['form_key'] : null;

        $saved = Translation::query()->with('updater:id,name')->where('namespace', $namespace)
            ->when($formKey !== null, fn ($q) => $q->where('form_key', $formKey))
            ->get()->groupBy('key');

        $defaults = match ($namespace) {
            'app' => $saved->keys()->mapWithKeys(fn ($k) => [$k => ['en' => null, 'lg' => null]])->all(),
            'term' => collect(Terms::defaults($conferenceId))->map(fn ($en) => ['en' => $en, 'lg' => null])->all(),
            'form' => $this->formDefaults($conferenceId, $formKey),
        };

        $rows = [];
        foreach ($defaults as $key => $default) {
            $overrides = $saved->get($key, collect())->keyBy('locale');
            $override = ['en' => $overrides->get('en')?->value, 'lg' => $overrides->get('lg')?->value];
            $latest = $overrides->sortByDesc('updated_at')->first();
            $rows[] = [
                'key' => (string) $key,
                'default' => $default,
                'override' => $override,
                'missing' => $this->missing($namespace, $default, $override),
                'updated_at' => $latest?->updated_at?->toIso8601String(),
                'updated_by' => $latest?->updater ? ['id' => $latest->updater->id, 'name' => $latest->updater->name] : null,
            ];
        }

        if (! empty($input['search'])) {
            $needle = mb_strtolower($input['search']);
            $rows = array_filter($rows, fn ($r) => str_contains(mb_strtolower(implode("\n", array_filter([
                $r['key'], ...array_values($r['default']), ...array_values($r['override']),
            ], fn ($v) => is_string($v)))), $needle));
        }
        if ($request->boolean('missing')) {
            $rows = array_filter($rows, fn ($r) => $r['missing'] === true);
        }

        return response()->json([
            'data' => array_values($rows),
            'meta' => ['namespace' => $namespace, 'form_key' => $formKey, 'locales' => ConfigController::languages($conferenceId)['enabled']],
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $conferenceId = (int) $request->user()->conference_id;
        $input = $request->validate([
            'namespace' => ['required', Rule::in(Translation::NAMESPACES)],
            'form_key' => ['nullable', 'string', 'max:64', 'required_if:namespace,form'],
            'locale' => ['required', 'string', Rule::in(ConfigController::languages($conferenceId)['enabled'])],
            'entries' => ['required', 'array', 'min:1', 'max:500'],
            'entries.*.key' => ['required', 'string', 'max:191'],
            'entries.*.value' => ['nullable', 'string', 'max:2000'],
        ]);
        $namespace = $input['namespace'];
        $formKey = $namespace === 'form' ? $input['form_key'] : null;
        $locale = $input['locale'];
        $allowed = $this->allowedKeys($conferenceId, $namespace, $formKey, $locale);

        $errors = [];
        foreach ($input['entries'] as $i => $entry) {
            $key = $entry['key'];
            if ($allowed === null ? ! preg_match('/^[A-Za-z0-9_.-]{1,191}$/', $key) : ! isset($allowed[$key])) {
                $errors["entries.{$i}.key"] = match (true) {
                    $namespace === 'term' && $locale === 'en' && str_starts_with($key, 'department.') => 'English department names are changed on the departments screen.',
                    $namespace === 'term' && $locale === 'en' && self::isTypeTerm($key) => 'English type names are changed on the structure screen.',
                    default => 'This label does not exist.',
                };
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $user = $request->user();
        $changes = [];
        $saved = 0;
        $removed = 0;
        DB::transaction(function () use ($input, $namespace, $formKey, $locale, $user, &$changes, &$saved, &$removed) {
            foreach ($input['entries'] as $entry) {
                $value = isset($entry['value']) ? trim($entry['value']) : '';
                $row = Translation::query()->where('namespace', $namespace)->where('locale', $locale)
                    ->where('key', $entry['key'])
                    ->when($formKey === null, fn ($q) => $q->whereNull('form_key'), fn ($q) => $q->where('form_key', $formKey))
                    ->first();
                $old = $row?->value;
                if ($value === '') {
                    if ($row) {
                        $row->update(['updated_by' => $user->id]);
                        $row->delete();
                        $removed++;
                        $changes[] = ['key' => $entry['key'], 'old' => $old, 'new' => null];
                    }

                    continue;
                }
                if ($old === $value) {
                    continue;
                }
                if ($row) {
                    $row->update(['value' => $value, 'updated_by' => $user->id]);
                } else {
                    Translation::query()->create([
                        'conference_id' => $user->conference_id, 'locale' => $locale, 'namespace' => $namespace,
                        'form_key' => $formKey, 'key' => $entry['key'], 'value' => $value, 'updated_by' => $user->id,
                    ]);
                }
                $saved++;
                $changes[] = ['key' => $entry['key'], 'old' => $old, 'new' => $value];
            }
            if ($changes !== []) {
                AuditLogger::record('translations.update', $user->conference_id, $user->id, 'conference', $user->conference_id,
                    ['namespace' => $namespace, 'form_key' => $formKey, 'locale' => $locale, 'changes' => $changes]);
            }
        });
        Terms::forget();

        return response()->json(['saved' => $saved, 'removed' => $removed]);
    }

    /** @return array<string, array{en: ?string, lg: ?string}> label path => the definition's own text */
    private function formDefaults(int $conferenceId, string $formKey): array
    {
        abort_unless(Form::query()->where('key', $formKey)->exists(), 404);
        $definition = SettingsService::publishedDefinition($conferenceId, $formKey) ?? [];

        return array_map(fn ($label) => ['en' => $label['en'] ?? null, 'lg' => $label['lg'] ?? null], FormLabels::paths($definition));
    }

    /** Church and district type names (L20): English comes from `structure_types.name`. */
    private static function isTypeTerm(string $key): bool
    {
        return str_starts_with($key, 'church_type.') || str_starts_with($key, 'district_type.');
    }

    /** @return array<string, true>|null the keys that may be saved (null: any key of the pattern) */
    private function allowedKeys(int $conferenceId, string $namespace, ?string $formKey, string $locale): ?array
    {
        if ($namespace === 'app') {
            return null;
        }
        if ($namespace === 'term') {
            $keys = array_keys(Terms::defaults($conferenceId));
            if ($locale === 'en') {
                $keys = array_filter($keys, fn ($k) => ! str_starts_with($k, 'department.') && ! self::isTypeTerm($k));
            }

            return array_fill_keys($keys, true);
        }
        $form = Form::query()->where('key', $formKey)->first();
        abort_unless($form, 404);
        $keys = [];
        foreach ($form->versions()->whereNotNull('published_at')->get() as $version) {
            foreach (array_keys(FormLabels::paths(is_array($version->definition) ? $version->definition : [])) as $path) {
                $keys[$path] = true;
            }
        }

        return $keys;
    }

    private function missing(string $namespace, array $default, array $override): ?bool
    {
        if ($namespace === 'app') {
            return null;
        }
        if (is_string($override['lg']) && $override['lg'] !== '') {
            return false;
        }
        if ($namespace === 'term') {
            return true;
        }
        $en = $override['en'] ?? $default['en'];

        return ! is_string($default['lg']) || trim($default['lg']) === '' || trim($default['lg']) === trim((string) $en);
    }
}
