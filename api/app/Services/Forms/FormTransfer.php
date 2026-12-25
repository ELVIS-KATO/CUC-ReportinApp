<?php

namespace App\Services\Forms;

use App\Exceptions\AppException;
use App\Forms\DefinitionUpgrader;
use App\Models\Department;
use App\Models\Form;
use App\Models\FormAudience;
use App\Models\FormVersion;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\ReportingRules;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Copies of a form (B9; L150, design section 6): duplicate one version into a new form, and import
 * an export file as a new form or as the next version of a form. Both only ever create a draft:
 * nothing is published without the owner's approval (L142). Audited as `form.duplicate` and
 * `form.import`.
 */
final class FormTransfer
{
    /** Subject levels a form row may take (a definition's own value stays in the definition). */
    private const LEVELS = ['district', 'zone', 'church'];

    /** Types an import file may be sent as (detected from its content). */
    private const FILE_TYPES = ['application/json', 'text/plain'];

    /**
     * Duplicate (L150): the definition of one version (by default the one that governs today, else
     * the newest) becomes version 1 of a new form, in draft, with its key, title and owner rewritten.
     * The owner defaults to the source's. Ticks and Home statistics are not copied.
     *
     * @param  array{key: string, title: string, title_lg?: ?string, from_version?: ?int, owner_unit_key?: ?string}  $input
     */
    public static function duplicate(Form $source, User $user, array $input): Form
    {
        self::assertKeyFree($input['key']);
        $version = isset($input['from_version'])
            ? $source->versions()->where('version', (int) $input['from_version'])->first() ?? throw AppException::notFound()
            : ($source->governingVersion() ?? $source->versions()->orderByDesc('version')->first() ?? throw AppException::notFound());
        $definition = $version->definition ?? [];
        if (isset($input['owner_unit_key'])) {
            $owner = Department::query()->where('key', $input['owner_unit_key'])->first()
                ?? throw AppException::invalid('validation_failed', 'owner_unit_key');
        } else {
            $source->loadMissing('department');
            $owner = $source->department ?? (is_string($definition['owner_department'] ?? null)
                ? Department::query()->where('key', $definition['owner_department'])->first()
                : null);
        }

        $definition['key'] = $input['key'];
        $definition['title'] = ['en' => $input['title'], 'lg' => $input['title_lg'] ?? null];
        $definition['owner_department'] = $owner?->key ?? ($definition['owner_department'] ?? null);

        return DB::transaction(function () use ($source, $version, $definition, $owner, $user, $input) {
            $form = self::createForm($definition, $input['title'], $owner, $version->cycle ?? $source->cycle, $version->subject_level ?? $source->subject_level);
            $created = self::createVersion($form, 1, $definition, $user);
            AuditLogger::record('form.duplicate', $form->conference_id, $user->id, 'form', $form->id, [
                'after' => ['key' => $form->key, 'owner' => $owner?->key, 'version' => 1, 'checksum' => $created->checksum],
                'from' => ['form' => $source->key, 'version' => (int) $version->version],
            ]);

            return $form;
        });
    }

    /**
     * Import an export file (API_CONTRACT.md "Import checks, in order"). `new` makes version 1 of a
     * new form; `draft_of` makes the next version of an existing form with no unpublished version.
     * Ticks and Home statistics in the file are staged on the draft (applied at the owner's
     * approval); unknown units and refused statistics are dropped with a warning. The file's label
     * translations are not imported (they are the other installation's overlay, L11).
     *
     * @return array{form: Form, issues: list<array<string, mixed>>, warnings: list<array<string, mixed>>}
     */
    public static function import(UploadedFile $upload, string $mode, ?string $key, User $user): array
    {
        // 1. Size and type.
        if ((int) $upload->getSize() > FormFile::MAX_BYTES) {
            throw AppException::invalid('file_too_large', 'file');
        }
        if (! in_array($upload->getMimeType(), self::FILE_TYPES, true)) {
            throw AppException::invalid('invalid_file', 'file');
        }
        // 2-4. Parse, format, checksum.
        ['file' => $file, 'checksum' => $fileChecksum] = FormFile::read((string) $upload->get());
        // 5. Upgrade (a v1 definition is accepted).
        $definition = $file['definition'] ?? null;
        if (! is_array($definition) || ($definition !== [] && array_is_list($definition))) {
            throw AppException::invalid('invalid_file', 'file');
        }
        $definition = DefinitionUpgrader::toV2($definition);
        $target = $mode === 'draft_of' ? $key : ($key ?? (is_string($definition['key'] ?? null) ? $definition['key'] : null));
        if (! is_string($target) || preg_match('/^[a-z0-9_]{1,64}$/', $target) !== 1) {
            throw AppException::invalid('validation_failed', 'key');
        }
        $definition['key'] = $target;
        // 6. The structural checks block; every other issue is returned.
        $blocking = FormChecks::structural($definition);
        if ($blocking !== []) {
            throw new AppException(422, 'definition_invalid', details: array_values($blocking));
        }
        if (! in_array($definition['cycle'] ?? null, ReportingRules::CYCLES, true)) {
            throw new AppException(422, 'definition_invalid', details: [[
                'path' => 'cycle', 'code' => 'unknown_cycle', 'message' => 'unknown cycle', 'severity' => 'error',
            ]]);
        }
        // 7. The key.
        $form = null;
        if ($mode === 'new') {
            self::assertKeyFree($target);
        } else {
            $form = Form::query()->where('key', $target)->first() ?? throw AppException::notFound();
            if ($form->draftVersion() !== null) {
                throw AppException::conflict('draft_exists');
            }
        }

        $settings = is_array($file['settings'] ?? null) ? $file['settings'] : [];
        $warnings = [];
        $units = Department::query()->pluck('id', 'key');
        $warnUnit = function (mixed $unitKey) use ($units, &$warnings): bool {
            if (is_string($unitKey) && isset($units[$unitKey])) {
                return true;
            }
            $entry = ['code' => 'unknown_unit', 'key' => is_scalar($unitKey) ? (string) $unitKey : null];
            if (! in_array($entry, $warnings, true)) {
                $warnings[] = $entry;
            }

            return false;
        };

        return DB::transaction(function () use ($mode, $form, $definition, $file, $fileChecksum, $settings, $user, $units, $warnUnit, &$warnings) {
            // 8. The owner of a new form: the file's owner unit, else the definition's, when known.
            $owner = null;
            if ($mode === 'new') {
                $ownerKey = $settings['owner_unit_key'] ?? null;
                if ($ownerKey !== null && $warnUnit($ownerKey)) {
                    $owner = Department::query()->find($units[$ownerKey]);
                }
                $defined = $definition['owner_department'] ?? null;
                if ($owner === null && is_string($defined) && isset($units[$defined])) {
                    $owner = Department::query()->find($units[$defined]);
                }
                $form = self::createForm($definition, $definition['title']['en'] ?? $definition['key'], $owner, $definition['cycle'], $definition['subject_level'] ?? null);
                $number = 1;
            } else {
                $owner = $form->department;
                $number = (int) ($form->versions()->max('version') ?? 0) + 1;
            }
            $draft = self::createVersion($form, $number, $definition, $user);

            // Ticks and Home statistics are staged for the owner's approval (L147, L149).
            $staged = [];
            $audiences = self::fileAudiences($settings['audiences'] ?? null, $warnUnit, $warnings);
            if ($audiences['recipients'] !== [] || $audiences['viewers'] !== []) {
                $staged['audiences'] = FormAudiences::present(
                    FormAudiences::rows($form, $audiences['recipients'], $audiences['viewers'], $draft, false));
            }
            // 9. Home statistics, checked as in the PUT; refused rows are dropped with a warning.
            $fields = HomeStats::fields($form);
            [$homeStats, $dropped] = HomeStats::lenient($fields, $settings['home_stats'] ?? []);
            array_push($warnings, ...$dropped);
            if ($homeStats !== []) {
                $staged['home_stats'] = $homeStats;
            }
            if ($staged !== []) {
                $draft->update(['staged_settings' => $staged]);
            }

            AuditLogger::record('form.import', $form->conference_id, $user->id, 'form', $form->id, [
                'after' => ['key' => $form->key, 'owner' => $owner?->key, 'version' => $number, 'checksum' => $draft->checksum],
                'from' => [
                    'form' => is_string($file['form']['key'] ?? null) ? $file['form']['key'] : null,
                    'version' => is_int($file['version']['version'] ?? null) ? $file['version']['version'] : null,
                ],
                'file_checksum' => $fileChecksum,
            ]);

            return [
                'form' => $form->fresh(),
                'issues' => FormChecks::all($definition, (int) $form->conference_id),
                'warnings' => array_values($warnings),
            ];
        });
    }

    /** M8: keys are never reused in a conference, soft-deleted forms included. */
    private static function assertKeyFree(string $key): void
    {
        if (Form::withTrashed()->where('key', $key)->exists()) {
            throw AppException::invalid('key_taken', 'key');
        }
    }

    private static function createForm(array $definition, string $name, ?Department $owner, ?string $cycle, ?string $level): Form
    {
        $cycle = in_array($definition['cycle'] ?? null, ReportingRules::CYCLES, true) ? $definition['cycle'] : $cycle;

        return Form::query()->create([
            'key' => $definition['key'],
            'name' => mb_substr($name, 0, 255),
            'department_id' => $owner?->id,
            'cycle' => $cycle,
            'subject_level' => in_array($definition['subject_level'] ?? null, self::LEVELS, true)
                ? $definition['subject_level']
                : (in_array($level, self::LEVELS, true) ? $level : 'district'),
            'status' => Form::STATUS_DRAFT,
        ]);
    }

    private static function createVersion(Form $form, int $number, array $definition, User $user): FormVersion
    {
        return FormVersion::query()->create([
            'form_id' => $form->id,
            'version' => $number,
            'definition' => $definition,
            'checksum' => FormVersion::checksumOf($definition),
            'published_at' => null,
            'state' => FormVersion::STATE_DRAFT,
            'created_by' => $user->id,
        ]);
    }

    /**
     * The file's ticks as the PUT's lists. A row naming an unknown unit is dropped with
     * `unknown_unit`; a row that is not a tick at all with `validation_failed`.
     *
     * @return array{recipients: list<array<string, mixed>>, viewers: list<array<string, mixed>>}
     */
    private static function fileAudiences(mixed $rows, callable $warnUnit, array &$warnings): array
    {
        $out = ['recipients' => [], 'viewers' => []];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $relation = is_array($row) ? ($row['relation'] ?? null) : null;
            $audience = is_array($row) ? ($row['audience'] ?? FormAudience::AUDIENCE_UNIT) : null;
            $section = is_array($row) ? ($row['section_key'] ?? null) : null;
            if (! in_array($relation, [FormAudience::RECIPIENT, FormAudience::VIEWER], true)
                || ! in_array($audience, [FormAudience::AUDIENCE_UNIT, FormAudience::AUDIENCE_ZONE_LEADERS], true)
                || ($section !== null && ! is_string($section))) {
                $warnings[] = ['code' => 'validation_failed'];

                continue;
            }
            if ($audience === FormAudience::AUDIENCE_UNIT && ! $warnUnit($row['unit_key'] ?? null)) {
                continue;
            }
            $out[$relation === FormAudience::RECIPIENT ? 'recipients' : 'viewers'][] = [
                'unit_key' => $audience === FormAudience::AUDIENCE_UNIT ? $row['unit_key'] : null,
                'audience' => $audience, 'section_key' => $section,
            ];
        }

        return $out;
    }
}
