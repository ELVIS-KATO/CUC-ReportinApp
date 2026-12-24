<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Services\ReportingRules;
use App\Services\SettingsService;
use App\Support\Settings\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Conference settings (L2): the registry grouped for the settings screen, saved key by key and
 * audited with before and after. The phase 1 shortcut fields (name, language, currency, due offset
 * and reminder days over the reporting policies) keep working.
 */
class SettingsAdminController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $conference = $request->user()->conference;
        Settings::instance()->forget($conference->id);
        $conference->refresh();

        // The due offset and reminder days are reporting policies (D33, D34): shown as they apply
        // from the next monthly period, which is what a save here changes.
        return response()->json([
            'settings' => [
                'name' => $conference->name,
                'logo_url' => SettingsService::logoUrl($conference->logo_path),
                'default_language' => $conference->default_language,
                'default_currency' => $conference->default_currency,
                ...ReportingRules::legacySettings($conference->id, ReportingRules::nextEffectiveFrom('monthly')),
            ],
            'groups' => SettingsService::groups($conference->id),
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $input = $request->validate([
            'values' => ['sometimes', 'array'],
            'name' => ['sometimes', 'string', 'max:200'],
            'default_language' => ['sometimes', 'string', 'max:8'],
            'default_currency' => ['sometimes', 'string', 'max:8'],
            'due_offset_days' => ['sometimes', 'integer', 'min:0', 'max:30'],
            'reminder_days_before' => ['sometimes', 'array', 'max:5'],
            'reminder_days_before.*' => ['integer', 'min:0', 'max:30'],
            'reminder_days_after' => ['sometimes', 'array', 'max:5'],
            'reminder_days_after.*' => ['integer', 'min:0', 'max:30'],
        ]);
        $user = $request->user();
        $conference = $user->conference;

        // The legacy fields go through the registry too (validated and audited the same way).
        $values = $input['values'] ?? [];
        foreach (['name' => 'org.name', 'default_language' => 'languages.default', 'default_currency' => 'money.default_currency'] as $field => $key) {
            if (array_key_exists($field, $input)) {
                $values[$key] = $input[$field];
            }
        }

        DB::transaction(function () use ($values, $input, $conference, $user) {
            if ($values !== []) {
                SettingsService::update($user, $values);
            }
            // Shortcuts for the reporting policies of the monthly, quarterly and biannual cycles:
            // effective from each cycle's next period, audited (D33).
            $policyFields = array_intersect_key($input, array_flip(['due_offset_days', 'reminder_days_before', 'reminder_days_after']));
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
            if ($policyFields !== []) {
                AuditLogger::record('settings.update', $conference->id, $user->id, 'conference', $conference->id, ['fields' => array_keys($policyFields)]);
            }
        });

        return $this->show($request);
    }

    /**
     * Conference logo: PNG, JPEG or WebP, at most 1 MB and 2000 × 2000 pixels (the PDF renderer
     * decodes it whole). SVG is refused (stored-XSS risk on the public disk). The old file is
     * deleted only once the conference row points at the new one (review S9).
     */
    public function uploadLogo(Request $request): JsonResponse
    {
        $request->validate(['logo' => ['required', 'file', 'mimes:png,jpg,jpeg,webp', 'mimetypes:image/png,image/jpeg,image/webp', 'max:1024',
            'dimensions:max_width=2000,max_height=2000']]);
        $conference = $request->user()->conference;
        $old = $conference->logo_path;
        $path = $request->file('logo')->store("brand/{$conference->id}", 'public');
        try {
            DB::transaction(function () use ($conference, $request, $old, $path) {
                $conference->update(['logo_path' => $path]);
                AuditLogger::record('settings.update', $conference->id, $request->user()->id, 'conference', $conference->id,
                    ['key' => 'org.logo', 'old' => $old, 'new' => $path]);
            });
        } catch (Throwable $e) {
            Storage::disk('public')->delete($path);

            throw $e;
        }
        Settings::instance()->forget($conference->id);
        if ($old && $old !== $path) {
            Storage::disk('public')->delete($old);
        }

        return response()->json(['logo_url' => SettingsService::logoUrl($path)]);
    }

    public function deleteLogo(Request $request): JsonResponse
    {
        $conference = $request->user()->conference;
        $old = $conference->logo_path;
        if ($old) {
            DB::transaction(function () use ($conference, $request, $old) {
                $conference->update(['logo_path' => null]);
                AuditLogger::record('settings.update', $conference->id, $request->user()->id, 'conference', $conference->id,
                    ['key' => 'org.logo', 'old' => $old, 'new' => null]);
            });
            Settings::instance()->forget($conference->id);
            Storage::disk('public')->delete($old);
        }

        return response()->json(['logo_url' => null]);
    }
}
