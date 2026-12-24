<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Currency;
use App\Models\Form;
use App\Models\Target;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Reference data: currencies (one default, deactivated not deleted) and targets. Conference
 * settings are SettingsAdminController.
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
