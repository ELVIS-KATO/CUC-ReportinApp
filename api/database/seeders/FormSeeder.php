<?php

namespace Database\Seeders;

use App\Forms\DefinitionUpgrader;
use App\Forms\DefinitionValidator;
use App\Forms\FundExpansion;
use App\Models\Conference;
use App\Models\Department;
use App\Models\Form;
use App\Models\FormVersion;
use App\Services\Forms\FormChecks;
use App\Support\CurrentConference;
use App\Support\Settings\Settings;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Publishes every definition in database/forms/*.json for each conference. Idempotent: a form whose
 * definition is unchanged (same checksum) is left alone; a changed file adds a new version and leaves
 * old versions (and the submissions filled in them) untouched.
 *
 * database/forms/history/*.json hold earlier versions that still govern older periods (D70: the
 * monthly President's report before the quarterly one). They are published first, and only into a
 * form that has no version yet, so a fresh database gets the same version chain as production.
 * A definition may carry `applies_from` (Y-m-d, the first period it governs); without it a version
 * applies from the day after publishing. database/forms/drafts/*.json are never read here (L117): a
 * draft is published only by moving it to database/forms/ once its paper questions are answered. Cycle and subject level are stored on the version, and the
 * form row follows the version that governs today (Form::syncGoverningShape).
 *
 * Phase 5: a current file must pass the review checks (strict plus an existing owner unit, L144),
 * so the departments and offices are seeded first, and keep the giving marker of the form's
 * published versions (L164); a history file only the structural checks. A seeded version is
 * stored with state `published`.
 */
class FormSeeder extends Seeder
{
    public function run(): void
    {
        $history = glob(database_path('forms/history/*.json')) ?: [];
        sort($history);
        $files = glob(database_path('forms/*.json')) ?: [];
        sort($files);

        foreach (Conference::query()->get() as $conference) {
            // The settings as stored now: a definition expanded from the fund setting (L302.5) must
            // not read values remembered before a migration or a seeder of this process wrote them.
            Settings::instance()->forget($conference->id);
            app(CurrentConference::class)->within($conference->id, function () use ($files, $history, $conference) {
                foreach ($history as $file) {
                    $this->publish(json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR), true);
                }
                foreach ($files as $file) {
                    $this->publish(json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR));
                }
                FormRoutingSeeder::apply($conference->id);
                Form::query()->get()->each(fn (Form $f) => $f->syncGoverningShape());
            });
        }
    }

    /** @param array<string, mixed> $definition */
    private function publish(array $definition, bool $historical = false): void
    {
        // L106: the file is stored as written; it must be valid once read as schema v2. A current
        // file passes the review checks a builder publish passes (strict plus owner, L144); a
        // history file is a frozen earlier version and is held to the structural checks only.
        // Phase 11 (L302.5): `columns_from` / `rows_from` are expanded from the fund setting at
        // publish; the expanded document is stored, checked and checksummed, so a changed fund list
        // publishes a new version of such a form on the next run (D45).
        if (FundExpansion::needed($definition)) {
            $definition = FundExpansion::expand($definition);
        }
        $v2 = DefinitionUpgrader::toV2($definition);
        $issues = $historical
            ? DefinitionValidator::structural($v2)
            : DefinitionValidator::review($v2, Department::query()->pluck('key')->all());
        if ($issues !== []) {
            $first = $issues[0];
            throw new InvalidArgumentException("Form '".($definition['key'] ?? '?')."' at ".($first['path'] ?? '(root)').": {$first['message']} ({$first['code']})");
        }
        $checksum = hash('sha256', json_encode($definition, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        DB::transaction(function () use ($definition, $checksum, $historical) {
            $department = isset($definition['owner_department'])
                ? Department::query()->where('key', $definition['owner_department'])->first()
                : null;

            $form = Form::query()->firstOrCreate(['key' => $definition['key']], [
                'name' => $definition['title']['en'],
                'display_name' => $definition['display_name'] ?? null,
                'department_id' => $department?->id,
                'cycle' => $definition['cycle'],
                'subject_level' => $definition['subject_level'],
                'due_rule' => $definition['due_rule'] ?? null,
                'status' => 'published',
            ]);

            $current = $form->currentVersion;
            if ($historical) {
                if ($form->versions()->exists()) {
                    return;
                }
            } elseif ($current?->checksum === $checksum) {
                return;
            }
            // Never clobber a version published through the form builder (created_by is
            // set by DesignController; seeder-created versions leave it null).
            if ($current?->created_by !== null) {
                $this->command?->line("  skipped {$definition['key']} (builder-managed version)");

                return;
            }
            // Nor publish past an unpublished builder version (draft or in review): it holds the
            // next version number, and the IT admin's work on it would be overtaken.
            if ($form->draftVersion() !== null) {
                $this->command?->line("  skipped {$definition['key']} (an unpublished version is open in the form builder)");

                return;
            }
            // L164 (D2): a file never takes the giving marker off what a published version marked.
            if (! $historical && ($giving = FormChecks::givingMarker($form, $definition)) !== []) {
                throw new InvalidArgumentException("Form '{$definition['key']}' at {$giving[0]['path']}: {$giving[0]['message']} ({$giving[0]['code']})");
            }

            $version = FormVersion::query()->create([
                'form_id' => $form->id,
                'version' => ($current?->version ?? 0) + 1,
                'definition' => $definition,
                'checksum' => $checksum,
                'cycle' => $definition['cycle'],
                'subject_level' => $definition['subject_level'],
                'published_at' => now(),
                'state' => FormVersion::STATE_PUBLISHED,
                'applies_from' => $definition['applies_from'] ?? null,
            ]);
            $form->update([
                'current_version_id' => $version->id,
                ...$form->attributesFromDefinition($definition),
                'name' => $definition['title']['en'],
                'display_name' => $definition['display_name'] ?? $form->display_name,
            ]);
            $this->command?->line("  published {$definition['key']} v{$version->version}");
        });
    }
}
