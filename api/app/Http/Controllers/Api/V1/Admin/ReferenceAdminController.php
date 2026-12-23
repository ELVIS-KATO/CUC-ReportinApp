<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Currency;
use App\Models\Form;
use App\Models\Target;
use App\Services\AuditLogger;
use App\Services\ReportingRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Reference data: currencies (one default, deactivated not deleted), conference settings
 * (name, logo, language, currency, due-date offset for not-yet-generated periods) and targets.
 */
class ReferenceAdminController extends Controller
{
    // ---- Currencies ----

    public function currencies(): JsonResponse
    {
        return response()->json(['data' => Currency::query()->orderByDesc('is_default')->orderBy('code')->get()
            ->map(fn (Currency $c) => $c->only('id', 'code', 'name', 'symbol', 'decimals', 'is_default', 'active'))]);
    }

    public function storeCurrency(Request $request): JsonResponse
    {
        $input = $request->validate([
            'code' => ['required', 'string', 'max:8', 'alpha'],
            'name' => ['required', 'string', 'max:100'],
            'symbol' => ['required', 'string', 'max:16'],
            'decimals' => ['nullable', 'integer', 'min:0', 'max:4'],
            'is_default' => ['nullable', 'boolean'],
        ]);
        $currency = DB::transaction(function () use ($input, $request) {
            if ($input['is_default'] ?? false) {
                Currency::query()->update(['is_default' => false]);
            }

            return Currency::create($input + ['conference_id' => $request->user()->conference_id]);
        });
        AuditLogger::record('currency.create', $currency->conference_id, $request->user()->id, 'currency', $currency->id, ['code' => $currency->code]);

        return response()->json(['currency' => $currency->only('id', 'code', 'name', 'symbol', 'decimals', 'is_default', 'active')], 201);
    }

    public function updateCurrency(Request $request, Currency $currency): JsonResponse
    {
        $input = $request->validate([
            'name' => ['sometimes', 'string', 'max:100'],
            'symbol' => ['sometimes', 'string', 'max:16'],
            'decimals' => ['nullable', 'integer', 'min:0', 'max:4'],
            'is_default' => ['nullable', 'boolean'],
            'active' => ['nullable', 'boolean'],
        ]);
        DB::transaction(function () use ($input, $currency) {
            if (($input['is_default'] ?? false) && ! $currency->is_default) {
                Currency::query()->whereKeyNot($currency->id)->update(['is_default' => false]);
                $input['active'] = true;
            } elseif (($input['is_default'] ?? true) === false && $currency->is_default && array_key_exists('is_default', $input)) {
                // keep exactly one default: refuse unsetting the default without naming a new one
                unset($input['is_default']);
            }
            $currency->update($input);
        });
        AuditLogger::record('currency.update', $currency->conference_id, $request->user()->id, 'currency', $currency->id, array_keys($input));

        return response()->json(['currency' => $currency->fresh()->only('id', 'code', 'name', 'symbol', 'decimals', 'is_default', 'active')]);
    }

    // ---- Settings ----

    public function settings(Request $request): JsonResponse
    {
        $conference = $request->user()->conference;

        // The due offset and reminder days are reporting policies (D33, D34): shown as they apply
        // from the next monthly period, which is what a save here changes.
        return response()->json(['settings' => [
            'name' => $conference->name,
            'logo_url' => $conference->logo_path ? url(Storage::url($conference->logo_path)) : null,
            'default_language' => $conference->default_language,
            'default_currency' => $conference->default_currency,
            ...ReportingRules::legacySettings($conference->id, ReportingRules::nextEffectiveFrom('monthly')),
        ]]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $input = $request->validate([
            'name' => ['sometimes', 'string', 'max:200'],
            'default_language' => ['sometimes', 'string', 'max:8'],
            'default_currency' => ['sometimes', 'string', 'max:8', 'exists:currencies,code'],
            'due_offset_days' => ['sometimes', 'integer', 'min:0', 'max:30'],
            'reminder_days_before' => ['sometimes', 'array', 'max:5'],
            'reminder_days_before.*' => ['integer', 'min:0', 'max:30'],
            'reminder_days_after' => ['sometimes', 'array', 'max:5'],
            'reminder_days_after.*' => ['integer', 'min:0', 'max:30'],
        ]);
        $user = $request->user();
        $conference = $user->conference;
        DB::transaction(function () use ($input, $conference, $user) {
            $conference->update(array_intersect_key($input, array_flip(['name', 'default_language', 'default_currency'])));
            // Shortcuts for the reporting policies of the monthly, quarterly and biannual cycles:
            // effective from each cycle's next period, audited (D33). The old settings rows are no
            // longer written or read.
            foreach (ReportingRules::LEGACY_CYCLES as $cycle) {
                if (array_key_exists('due_offset_days', $input)) {
                    ReportingRules::put($user, 'cycle', $cycle, null, 'due_rule',
                        ['type' => 'days_after_end', 'days' => (int) $input['due_offset_days']], 'Set on the settings screen');
                }
                if (array_key_exists('reminder_days_before', $input) || array_key_exists('reminder_days_after', $input)) {
                    $from = ReportingRules::nextEffectiveFrom($cycle);
                    $current = ReportingRules::cycleValue($conference->id, $cycle, $from, 'reminders');
                    $shown = ReportingRules::legacySettings($conference->id, $from, $cycle);
                    ReportingRules::put($user, 'cycle', $cycle, null, 'reminders', ReportingRules::remindersFromLegacy(
                        $input['reminder_days_before'] ?? $shown['reminder_days_before'],
                        $input['reminder_days_after'] ?? $shown['reminder_days_after'],
                        $current,
                    ), 'Set on the settings screen');
                }
            }
        });
        AuditLogger::record('settings.update', $conference->id, $user->id, 'conference', $conference->id, array_keys($input));

        return $this->settings($request);
    }

    /** Conference logo (png/svg ≤1MB) — replaces the placeholder in the app and PDFs. */
    public function uploadLogo(Request $request): JsonResponse
    {
        $request->validate(['logo' => ['required', 'file', 'mimes:png,svg', 'max:1024']]);
        $conference = $request->user()->conference;
        $path = $request->file('logo')->store("brand/{$conference->id}", 'public');
        if ($conference->logo_path) {
            Storage::disk('public')->delete($conference->logo_path);
        }
        $conference->update(['logo_path' => $path]);
        AuditLogger::record('settings.logo', $conference->id, $request->user()->id, 'conference', $conference->id, ['path' => $path]);

        return response()->json(['logo_url' => url(Storage::url($path))]);
    }

    // ---- Targets ----

    public function targets(Request $request): JsonResponse
    {
        $request->validate(['form' => ['nullable', 'string'], 'year' => ['nullable', 'integer']]);
        $rows = Target::query()->with('form:id,key,name')
            ->when($request->filled('form'), fn ($q) => $q->whereHas('form', fn ($f) => $f->where('key', $request->input('form'))))
            ->when($request->filled('year'), fn ($q) => $q->where('year', (int) $request->input('year')))
            ->orderBy('year')->orderBy('field_key')
            ->paginate(50);

        return response()->json($rows);
    }

    public function storeTarget(Request $request): JsonResponse
    {
        $input = $request->validate([
            'form_key' => ['required', 'string', 'exists:forms,key'],
            'field_key' => ['required', 'string', 'max:128'],
            'scope_type' => ['required', 'string', 'in:district,zone,conference'],
            'scope_id' => ['nullable', 'integer'],
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'quarter' => ['nullable', 'integer', 'min:1', 'max:4'],
            'value' => ['required', 'numeric'],
        ]);
        $form = Form::query()->where('key', $input['form_key'])->firstOrFail();
        $target = Target::create([
            'conference_id' => $request->user()->conference_id,
            'form_id' => $form->id,
            'field_key' => $input['field_key'],
            'scope_type' => $input['scope_type'],
            'scope_id' => $input['scope_id'] ?? null,
            'year' => $input['year'],
            'quarter' => $input['quarter'] ?? null,
            'value' => $input['value'],
        ]);
        AuditLogger::record('target.create', $target->conference_id, $request->user()->id, 'target', $target->id, $input);

        return response()->json(['target' => $target->only('id', 'field_key', 'scope_type', 'scope_id', 'year', 'quarter', 'value')], 201);
    }

    public function updateTarget(Request $request, Target $target): JsonResponse
    {
        $input = $request->validate([
            'value' => ['sometimes', 'numeric'],
            'quarter' => ['nullable', 'integer', 'min:1', 'max:4'],
            'year' => ['sometimes', 'integer', 'min:2000', 'max:2100'],
        ]);
        $target->update($input);
        AuditLogger::record('target.update', $target->conference_id, $request->user()->id, 'target', $target->id, $input);

        return response()->json(['target' => $target->only('id', 'field_key', 'scope_type', 'scope_id', 'year', 'quarter', 'value')]);
    }

    public function destroyTarget(Request $request, Target $target): JsonResponse
    {
        $target->delete();
        AuditLogger::record('target.delete', $target->conference_id, $request->user()->id, 'target', $target->id);

        return response()->json(['ok' => true]);
    }
}
