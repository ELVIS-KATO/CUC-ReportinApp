<?php

namespace App\Services\Forms;

use App\Forms\Calculator;
use App\Forms\Completeness;
use App\Forms\Definition;
use App\Models\DraftFieldEdit;
use App\Models\Form;
use App\Models\FormVersion;
use App\Models\Period;
use App\Models\Submission;
use App\Models\SubmissionRevision;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\NotificationService;
use App\Services\SubmissionService;
use Illuminate\Support\Collection;

/**
 * D45 "applies to the current period" (B7, L146): when the owner chose it, publishing moves every
 * open draft of the current period to the new version. Answers are copied by key; the answers the
 * new version no longer asks for are kept in a `version_move` revision (the whole report as it
 * was) and stay in the stored answers under `_meta.removed`, which no read returns. The new fields
 * are listed for the fill screen's highlight and the fillers are told. Returned and sent reports
 * never move. A save made offline against the old version is merged by key, never refused.
 *
 * D2: an answer of a giving section is never copied into a section that is not one, and the
 * removed answers of a giving section are kept in the revision copy only.
 */
final class VersionMove
{
    /** Layouts whose answers are rows by key, then columns (`sec.row.col`). */
    private const KEYED_TABLES = ['matrix', 'church_table'];

    /** Layouts that are not a plain list of scalar fields. */
    private const NOT_SCALAR = ['matrix', 'church_table', 'repeating_table', 'blocks', 'sign_off'];

    /**
     * The open drafts of the current period of the version's cycle that publishing it with the
     * current-period choice moves: on another version, of the same subject level, and only when
     * the version would govern that period.
     *
     * @return Collection<int, Submission>
     */
    public static function movable(Form $form, FormVersion $to): Collection
    {
        $cycle = FormImpact::cycleOf($to, $form);
        $current = FormImpact::currentPeriod($cycle, $form->conference_id);
        if ($current === null || FormImpact::isFirstVersion($form, $to)
            || FormImpact::appliesFrom($form, $to, true) > $current->starts_on->toDateString()) {
            return collect();
        }
        $level = $to->subject_level ?? ($to->definition['subject_level'] ?? null) ?? $form->subject_level;

        return Submission::query()->with('formVersion:id,version,subject_level,cycle')
            ->where('form_id', $form->id)->where('period_id', $current->id)->where('status', 'draft')
            ->where('form_version_id', '!=', $to->id)->orderBy('id')->get()
            ->filter(fn (Submission $s) => ($s->formVersion?->subject_level ?? $form->subject_level) === $level)
            ->values();
    }

    /** Move the movable drafts to the published version; returns how many moved. */
    public static function moveDrafts(Form $form, FormVersion $to, User $by): int
    {
        $moved = 0;
        foreach (self::movable($form, $to) as $draft) {
            $moved += self::moveOne($form, $draft, $to, $by) ? 1 : 0;
        }

        return $moved;
    }

    private static function moveOne(Form $form, Submission $draft, FormVersion $to, User $by): bool
    {
        $submission = Submission::query()->whereKey($draft->id)->lockForUpdate()->first();
        if ($submission === null || $submission->status !== 'draft' || (int) $submission->form_version_id === (int) $to->id) {
            return false;
        }
        $from = $submission->formVersion;
        $old = new Definition($from->definition ?? []);
        $new = new Definition($to->definition ?? []);
        $stored = $submission->answers ?? [];
        $carried = self::carry($old, $new, $stored);

        $answers = $carried['answers'];
        $meta = is_array($stored['_meta'] ?? null) ? $stored['_meta'] : [];
        if ($carried['removed'] !== []) {
            $meta['removed'][(string) $from->version] = $carried['removed'];
        }
        $meta['new_fields'] = $carried['new_fields'];
        $meta['version_moved'] = [
            'from_version' => (int) $from->version, 'to_version' => (int) $to->version, 'at' => now()->toIso8601String(),
        ];
        $answers['_meta'] = $meta;

        $revision = SubmissionRevision::query()->create([
            'conference_id' => $submission->conference_id,
            'submission_id' => $submission->id,
            'version' => ((int) $submission->revisions()->max('version')) + 1,
            'snapshot' => [
                'answers' => $stored,
                'status' => 'draft',
                'form_version_id' => $from->id,
                'form_version' => (int) $from->version,
                'to_version' => (int) $to->version,
                'removed' => array_keys($carried['removed']),
                'removed_giving' => $carried['dropped'],
            ],
            'action' => 'version_move',
            'actor_id' => $by->id,
        ]);

        $submission->forceFill(['form_version_id' => $to->id])->setRelation('formVersion', $to);
        [$prev, $counts, $stats, $monthly, $extras] = SubmissionService::contextData($submission);
        $answers = Calculator::recalculate($new, $answers, $prev, $counts, $stats, $monthly, $extras);
        $submission->forceFill([
            'answers' => $answers,
            'answers_version' => (int) $submission->answers_version + 1,
            'completeness_pct' => Completeness::measure($new, $answers, [])['pct'],
        ])->save();

        AuditLogger::record('submission.version_move', $submission->conference_id, $by->id, 'submission', $submission->id, [
            'from_version' => (int) $from->version, 'to_version' => (int) $to->version,
            'kept_copy_revision_id' => $revision->id, 'new_fields' => $carried['new_fields'],
        ]);
        $fillers = SubmissionService::subjectReporters($submission)
            ->merge(User::query()->whereIn('id', DraftFieldEdit::query()->where('submission_id', $submission->id)->select('user_id'))->get())
            ->unique('id')->reject(fn (User $u) => $u->id === $by->id);
        NotificationService::notify($fillers, $submission->conference_id, 'form_version_moved', [
            'form' => $form->name, 'subject' => SubmissionService::subjectName($submission),
            'period' => $submission->period?->label ?? '', 'to_version' => (string) $to->version,
        ], ['submission_id' => $submission->id, 'from_version' => (int) $from->version, 'to_version' => (int) $to->version]);

        return true;
    }

    /**
     * Answers stored against `$old` re-keyed for `$new` (copy by key):
     * - a scalar field by its key, wherever its section now is (field keys are form-wide);
     * - a matrix or church table row by row key, a repeating table row by position, each cell by
     *   column key; a blocks section block by block, inside by the same rules.
     *
     * The result: `answers` for the new version; `removed`, the answers it no longer asks for by
     * their old path; `dropped`, the paths of removed giving answers (kept in the revision copy
     * only, D2); `new_fields`, the paths it adds (`section`, `section.field`, `section.column`,
     * `section.row`).
     *
     * @return array{answers: array<string, mixed>, removed: array<string, mixed>, dropped: list<string>, new_fields: list<string>}
     */
    public static function carry(Definition $old, Definition $new, array $answers): array
    {
        $out = [];
        $removed = [];
        $dropped = [];
        $newFields = [];
        $oldSections = self::byKey($old->sections());
        $newSections = self::byKey($new->sections());
        $giving = fn (?array $section) => ($section['personal_data'] ?? null) === 'giving';
        $keep = function (string $path, mixed $value, bool $fromGiving) use (&$removed, &$dropped) {
            if (self::blank($value)) {
                return;
            }
            if ($fromGiving) {
                $dropped[] = $path;
            } else {
                $removed[$path] = $value;
            }
        };

        // Scalar fields, by key across the form.
        $oldFields = self::scalarFields($old);
        $newScalar = self::scalarFields($new);
        foreach ($newScalar as $key => $sectionKey) {
            if (! array_key_exists($key, $oldFields)) {
                $newFields[] = "{$sectionKey}.{$key}";

                continue;
            }
            $oldSection = $oldFields[$key];
            if (! is_array($answers[$oldSection] ?? null) || ! array_key_exists($key, $answers[$oldSection])) {
                continue;
            }
            $value = $answers[$oldSection][$key];
            if ($giving($oldSections[$oldSection] ?? null) && ! $giving($newSections[$sectionKey] ?? null)) {
                $keep("{$oldSection}.{$key}", $value, true);

                continue;
            }
            $out[$sectionKey][$key] = $value;
        }
        foreach ($oldFields as $key => $oldSection) {
            if (! array_key_exists($key, $newScalar) && is_array($answers[$oldSection] ?? null) && array_key_exists($key, $answers[$oldSection])) {
                $keep("{$oldSection}.{$key}", $answers[$oldSection][$key], $giving($oldSections[$oldSection] ?? null));
            }
        }

        // Tables and blocks, by section key.
        foreach ($newSections as $key => $section) {
            $layout = $section['layout'] ?? null;
            if (! in_array($layout, ['matrix', 'church_table', 'repeating_table', 'blocks'], true)) {
                continue;
            }
            $before = $oldSections[$key] ?? null;
            if ($before === null || self::family($before['layout'] ?? null) !== self::family($layout)) {
                $newFields[] = $key;

                continue;
            }
            $fromGiving = $giving($before);
            $rows = is_array($answers[$key] ?? null) ? $answers[$key] : [];
            if ($fromGiving && ! $giving($section)) {
                $keep($key, $rows, true);

                continue;
            }
            if ($layout === 'blocks') {
                $innerOld = $old->blockDefinition($before);
                $innerNew = $new->blockDefinition($section);
                foreach (self::carry($innerOld, $innerNew, [])['new_fields'] as $path) {
                    $newFields[] = "{$key}.{$path}";
                }
                foreach ($rows as $blockKey => $block) {
                    if (! is_array($block) || $blockKey === '_totals') {
                        continue;
                    }
                    $inner = self::carry($innerOld, $innerNew, $block);
                    $out[$key][$blockKey] = $inner['answers'] + array_filter($block, fn ($k) => str_starts_with((string) $k, '_') && $k !== '_meta', ARRAY_FILTER_USE_KEY);
                    foreach ($inner['removed'] as $path => $value) {
                        $keep("{$key}.{$blockKey}.{$path}", $value, $fromGiving);
                    }
                    foreach ($inner['dropped'] as $path) {
                        $dropped[] = "{$key}.{$blockKey}.{$path}";
                    }
                }

                continue;
            }
            $newColumns = self::keysOf($section['columns'] ?? []);
            foreach (array_diff($newColumns, self::keysOf($before['columns'] ?? [])) as $column) {
                $newFields[] = "{$key}.{$column}";
            }
            $matrixRows = $layout === 'matrix' ? self::keysOf($section['rows'] ?? []) : null;
            if ($matrixRows !== null) {
                foreach (array_diff($matrixRows, self::keysOf($before['rows'] ?? [])) as $row) {
                    $newFields[] = "{$key}.{$row}";
                }
            }
            $list = $layout === 'repeating_table';
            foreach ($rows as $rowKey => $row) {
                if (! is_array($row) || $rowKey === '_totals') {
                    continue;
                }
                if ($matrixRows !== null && ! in_array((string) $rowKey, $matrixRows, true)) {
                    $keep("{$key}.{$rowKey}", $row, $fromGiving);

                    continue;
                }
                $kept = [];
                foreach ($row as $column => $value) {
                    if (! $list && str_starts_with((string) $column, '_')) {
                        $kept[$column] = $value; // structure metadata (_church_id, _church_name)
                    } elseif (in_array((string) $column, $newColumns, true)) {
                        $kept[$column] = $value;
                    } else {
                        $keep("{$key}.{$rowKey}.{$column}", $value, $fromGiving);
                    }
                }
                if ($list) {
                    $out[$key][] = $kept;
                } else {
                    $out[$key][$rowKey] = $kept;
                }
            }
        }
        // Sections of tables or blocks the new version no longer has (or now lays out otherwise).
        foreach ($oldSections as $key => $section) {
            $layout = $section['layout'] ?? null;
            if (! in_array($layout, ['matrix', 'church_table', 'repeating_table', 'blocks'], true)) {
                continue;
            }
            $now = $newSections[$key] ?? null;
            if ($now !== null && self::family($now['layout'] ?? null) === self::family($layout)) {
                continue;
            }
            if (array_key_exists($key, $answers)) {
                $keep($key, $answers[$key], $giving($section));
            }
        }
        if (is_array($answers['_meta'] ?? null)) {
            $out['_meta'] = $answers['_meta'];
        }

        return ['answers' => $out, 'removed' => $removed, 'dropped' => array_values(array_unique($dropped)), 'new_fields' => array_values(array_unique($newFields))];
    }

    /**
     * A save made against an older version (offline, D45): the client's answers and changed paths
     * re-keyed for the version the draft is on now, and the answers to removed fields it sent.
     * Null when the version is unknown or is the draft's own.
     *
     * @param  list<string>|null  $changedPaths
     * @return array{answers: array<string, mixed>, paths: list<string>, removed: array<string, mixed>, from: int}|null
     */
    public static function mapSave(Submission $submission, int $clientVersion, array $clientAnswers, ?array $changedPaths): ?array
    {
        $current = $submission->formVersion;
        if ($current === null || (int) $current->version === $clientVersion) {
            return null;
        }
        $from = FormVersion::query()->where('form_id', $submission->form_id)->where('version', $clientVersion)
            ->whereNotNull('published_at')->first();
        if ($from === null) {
            return null;
        }
        $old = new Definition($from->definition ?? []);
        $new = new Definition($current->definition ?? []);
        $carried = self::carry($old, $new, SubmissionService::sanitiseAnswers($old, $clientAnswers, $submission));
        $map = self::pathMap($old, $new);

        $paths = null;
        if ($changedPaths !== null) {
            $paths = [];
            foreach ($changedPaths as $path) {
                $mapped = self::mapPath((string) $path, $map);
                if ($mapped !== null) {
                    $paths[] = $mapped;
                }
            }
        } else {
            // A full save from the old screen only knew the old fields: merged leaf by leaf, so
            // the fields the new version added keep what is stored.
            $paths = self::leafPaths($carried['answers']);
        }
        // The removed answers the client changed (all of them for a full save).
        $removed = $changedPaths === null ? $carried['removed'] : array_filter($carried['removed'],
            fn ($path) => collect($changedPaths)->contains(fn ($c) => $c === $path || str_starts_with($path, $c.'.') || str_starts_with((string) $c, $path.'.')),
            ARRAY_FILTER_USE_KEY);

        return ['answers' => $carried['answers'], 'paths' => array_values(array_unique($paths)), 'removed' => $removed, 'from' => (int) $from->version];
    }

    /**
     * Strip what the reads never return: `_meta.removed` holds answers the version no longer asks
     * for (L146, "unread").
     *
     * @param  array<string, mixed>  $answers
     * @return array<string, mixed>
     */
    public static function unread(array $answers): array
    {
        if (is_array($answers['_meta'] ?? null) && array_key_exists('removed', $answers['_meta'])) {
            unset($answers['_meta']['removed']);
        }

        return $answers;
    }

    /** @return array{from_version: int, to_version: int, new_fields: list<string>, at: string|null}|null the payload's `version_moved` */
    public static function summary(array $answers): ?array
    {
        $moved = $answers['_meta']['version_moved'] ?? null;
        if (! is_array($moved)) {
            return null;
        }

        return [
            'from_version' => (int) ($moved['from_version'] ?? 0),
            'to_version' => (int) ($moved['to_version'] ?? 0),
            'new_fields' => array_values(array_filter((array) ($answers['_meta']['new_fields'] ?? []), 'is_string')),
            'at' => $moved['at'] ?? null,
        ];
    }

    /**
     * Where an old path now is: a scalar field key may have moved section; a table or blocks
     * section keeps its key while its family is the same. Nothing goes from a giving section into
     * one that is not (D2).
     *
     * @return array{fields: array<string, string>, old_fields: array<string, string>, sections: array<string, bool>, giving: array<string, bool>, old_giving: array<string, bool>}
     */
    private static function pathMap(Definition $old, Definition $new): array
    {
        $isGiving = fn (array $sections) => array_map(fn ($s) => ($s['personal_data'] ?? null) === 'giving', $sections);
        $oldSections = self::byKey($old->sections());
        $newSections = self::byKey($new->sections());
        $sections = [];
        foreach ($oldSections as $key => $section) {
            $now = $newSections[$key] ?? null;
            $sections[$key] = $now !== null && self::family($now['layout'] ?? null) === self::family($section['layout'] ?? null);
        }

        return [
            'fields' => self::scalarFields($new), 'old_fields' => self::scalarFields($old), 'sections' => $sections,
            'giving' => $isGiving($newSections), 'old_giving' => $isGiving($oldSections),
        ];
    }

    /** The new path of an old one, or null when it now addresses nothing (a removed field). */
    private static function mapPath(string $path, array $map): ?string
    {
        $segments = explode('.', $path);
        $section = $segments[0];
        $field = $segments[1] ?? null;
        $fromGiving = $map['old_giving'][$section] ?? false;
        if ($field !== null && ($map['old_fields'][$field] ?? null) === $section) {
            $now = $map['fields'][$field] ?? null;
            if ($now === null || ($fromGiving && ! ($map['giving'][$now] ?? false))) {
                return null;
            }
            $segments[0] = $now;

            return implode('.', $segments);
        }
        if (! ($map['sections'][$section] ?? true) || ($fromGiving && ! ($map['giving'][$section] ?? false))) {
            return null;
        }

        return $path;
    }

    /** @return list<string> dot paths of every leaf (a list counts as one leaf) */
    private static function leafPaths(array $answers, string $prefix = ''): array
    {
        $out = [];
        foreach ($answers as $key => $value) {
            if ($prefix === '' && $key === '_meta') {
                continue;
            }
            $path = $prefix === '' ? (string) $key : $prefix.'.'.$key;
            if (is_array($value) && $value !== [] && ! array_is_list($value)) {
                array_push($out, ...self::leafPaths($value, $path));
            } else {
                $out[] = $path;
            }
        }

        return $out;
    }

    /** @return array<string, string> scalar field key => its section key */
    private static function scalarFields(Definition $definition): array
    {
        $out = [];
        foreach ($definition->fields() as $field) {
            if (! in_array($field['layout'], self::NOT_SCALAR, true)) {
                $out[$field['key']] = $field['section_key'];
            }
        }

        return $out;
    }

    /** @return array<string, array<string, mixed>> */
    private static function byKey(array $items): array
    {
        $out = [];
        foreach ($items as $item) {
            if (is_array($item) && is_string($item['key'] ?? null)) {
                $out[$item['key']] = $item;
            }
        }

        return $out;
    }

    /** @return list<string> */
    private static function keysOf(array $items): array
    {
        return array_values(array_map('strval', array_keys(self::byKey($items))));
    }

    private static function family(?string $layout): string
    {
        return match (true) {
            in_array($layout, self::KEYED_TABLES, true) => 'keyed',
            $layout === 'repeating_table' => 'list',
            $layout === 'blocks' => 'blocks',
            default => 'scalar',
        };
    }

    private static function blank(mixed $value): bool
    {
        if ($value === null || $value === '') {
            return true;
        }
        if (is_array($value)) {
            foreach ($value as $inner) {
                if (! self::blank($inner)) {
                    return false;
                }
            }

            return true;
        }

        return false;
    }
}
