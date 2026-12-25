<?php

namespace App\Services\Forms;

use App\Exceptions\AppException;
use App\Forms\MetricFields;
use App\Models\Form;
use App\Models\FormHomeStat;
use App\Models\FormVersion;
use App\Models\FormVersionApproval;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\GivingAccess;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * A form's Home statistics (D41, L149; API_CONTRACT.md "PUT /design/forms/{key}/home-stats"), kept
 * outside the version like the ticks and edited by the IT admin. A statistic names a numeric metric
 * field of the unpublished version or of a published version, never a field of a giving section
 * (D2), and a table column only when it has a totals row. Every change is audited with before and
 * after; statistics staged on a version (an import) apply when its owner approves it.
 */
final class HomeStats
{
    /** At most this many statistics a form. */
    public const MAX = 20;

    /** Longest label text, in any language. */
    private const LABEL_MAX = 120;

    /**
     * The metric fields a statistic may name: those of the form's unpublished version, then of its
     * published versions, newest first. The first version that has a field describes it; `giving`
     * is true when any version has it in a giving section.
     *
     * @param  Collection<int, FormVersion>|null  $versions  the form's versions (read when null)
     * @return array<string, array{type: string, read: ?string, label: ?array, section_label: ?array, giving: bool}>
     */
    public static function fields(Form $form, ?Collection $versions = null): array
    {
        $versions ??= $form->versions()->get(['id', 'form_id', 'version', 'definition', 'published_at']);
        $ordered = $versions->sortBy([
            fn ($a, $b) => ($a->published_at === null ? 0 : 1) <=> ($b->published_at === null ? 0 : 1),
            fn ($a, $b) => $b->version <=> $a->version,
        ]);

        return self::fieldsFrom($ordered->map(fn ($v) => $v->definition)->all());
    }

    /**
     * @param  iterable<mixed>  $definitions  newest first
     * @return array<string, array{type: string, read: ?string, label: ?array, section_label: ?array, giving: bool}>
     */
    public static function fieldsFrom(iterable $definitions): array
    {
        $out = [];
        foreach ($definitions as $definition) {
            if (! is_array($definition)) {
                continue;
            }
            $giving = array_flip(GivingAccess::givingSections($definition));
            foreach (MetricFields::of($definition) as $key => $field) {
                $inGiving = isset($giving[strstr($key, '.', true)]);
                if (isset($out[$key])) {
                    $out[$key]['giving'] = $out[$key]['giving'] || $inGiving;

                    continue;
                }
                $out[$key] = $field + ['giving' => $inGiving];
            }
        }

        return $out;
    }

    /**
     * The code that refuses a statistic of the field, or null when it may be shown:
     * `unknown_field` (no version has it, or it is not a number), `giving_not_allowed` (D2),
     * `no_total_row` (a table column without `"total": "sum"`).
     */
    public static function refusal(array $fields, string $fieldKey): ?string
    {
        $field = $fields[$fieldKey] ?? null;
        if ($field === null) {
            return 'unknown_field';
        }
        if ($field['giving']) {
            return 'giving_not_allowed';
        }
        if (! MetricFields::isNumeric($field['type'])) {
            return 'unknown_field';
        }

        return $field['read'] === null ? 'no_total_row' : null;
    }

    /** @return array<string, mixed> the request rules of `{stats: [...]}` (shape only) */
    public static function rules(): array
    {
        return [
            'stats' => ['present', 'array', 'max:'.self::MAX],
            'stats.*' => ['array'],
            'stats.*.field_key' => ['required', 'string', 'max:191'],
            'stats.*.kind' => ['required', 'string', Rule::in(FormHomeStat::KINDS)],
            'stats.*.label' => ['required', 'array'],
            'stats.*.label.en' => ['required', 'string', 'max:'.self::LABEL_MAX],
            'stats.*.label.lg' => ['nullable', 'string', 'max:'.self::LABEL_MAX],
            'stats.*.total' => ['required', 'string', Rule::in(FormHomeStat::TOTALS)],
            'stats.*.sort' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'stats.*.active' => ['nullable', 'boolean'],
        ];
    }

    /**
     * The list checked, in order, and tidied. A second row with the same field and kind is
     * `validation_failed`; a refused field is its code. `details: {index, field_key}` names the row.
     *
     * @param  list<mixed>  $stats  rows that passed rules()
     * @return list<array{field_key: string, kind: string, label: array, total: string, sort: int, active: bool}>
     */
    public static function validated(Form $form, array $stats, ?array $fields = null): array
    {
        $fields ??= self::fields($form);
        $seen = [];
        $out = [];
        foreach (array_values($stats) as $i => $stat) {
            $row = self::normalize($stat, $i);
            if ($row === null || isset($seen[$row['field_key'].'|'.$row['kind']])) {
                throw new AppException(422, 'validation_failed', details: ['index' => $i, 'field_key' => is_array($stat) ? ($stat['field_key'] ?? null) : null]);
            }
            $seen[$row['field_key'].'|'.$row['kind']] = true;
            if (($code = self::refusal($fields, $row['field_key'])) !== null) {
                throw new AppException(422, $code, details: ['index' => $i, 'field_key' => $row['field_key']]);
            }
            $out[] = $row;
        }

        return $out;
    }

    /**
     * The rows of a list that may be shown, with what was dropped (an import, staged rows applied
     * at approval): `[rows, [{code, field_key}]]`. Malformed and repeated rows are `validation_failed`.
     *
     * @return array{0: list<array<string, mixed>>, 1: list<array{code: string, field_key: ?string}>}
     */
    public static function lenient(array $fields, mixed $stats): array
    {
        $rows = [];
        $dropped = [];
        $seen = [];
        foreach (is_array($stats) ? array_values($stats) : [] as $i => $stat) {
            $row = self::normalize($stat, $i);
            $fieldKey = is_array($stat) && is_string($stat['field_key'] ?? null) ? $stat['field_key'] : null;
            if ($row === null || isset($seen[$row['field_key'].'|'.$row['kind']]) || count($rows) >= self::MAX) {
                $dropped[] = ['code' => 'validation_failed', 'field_key' => $fieldKey];

                continue;
            }
            if (($code = self::refusal($fields, $row['field_key'])) !== null) {
                $dropped[] = ['code' => $code, 'field_key' => $row['field_key']];

                continue;
            }
            $seen[$row['field_key'].'|'.$row['kind']] = true;
            $rows[] = $row;
        }

        return [$rows, $dropped];
    }

    /**
     * One statistic tidied (label `en` and `lg` only, `sort` defaulting to its place, `active`
     * to true), or null when it is malformed.
     *
     * @return array{field_key: string, kind: string, label: array, total: string, sort: int, active: bool}|null
     */
    public static function normalize(mixed $stat, int $index): ?array
    {
        if (! is_array($stat)) {
            return null;
        }
        $fieldKey = $stat['field_key'] ?? null;
        $kind = $stat['kind'] ?? null;
        $total = $stat['total'] ?? null;
        $label = $stat['label'] ?? null;
        $sort = $stat['sort'] ?? $index + 1;
        $sort = is_string($sort) && ctype_digit($sort) ? (int) $sort : $sort;
        $active = $stat['active'] ?? true;
        // The request's `boolean` rule also takes 0 and 1.
        $active = in_array($active, [0, 1, '0', '1'], true) ? (bool) (int) $active : $active;
        $en = is_array($label) ? ($label['en'] ?? null) : null;
        $lg = is_array($label) ? ($label['lg'] ?? null) : null;
        $ok = is_string($fieldKey) && $fieldKey !== '' && mb_strlen($fieldKey) <= 191
            && in_array($kind, FormHomeStat::KINDS, true) && in_array($total, FormHomeStat::TOTALS, true)
            && is_string($en) && trim($en) !== '' && mb_strlen($en) <= self::LABEL_MAX
            && ($lg === null || (is_string($lg) && mb_strlen($lg) <= self::LABEL_MAX))
            && is_int($sort) && $sort >= 0 && $sort <= 65535
            && is_bool($active);
        if (! $ok) {
            return null;
        }

        return [
            'field_key' => $fieldKey,
            'kind' => $kind,
            'label' => array_filter(['en' => $en, 'lg' => $lg !== null && trim($lg) !== '' ? $lg : null], fn ($v) => $v !== null),
            'total' => $total,
            'sort' => $sort,
            'active' => $active,
        ];
    }

    /**
     * Replace the form's statistics with the rows: a row with the field and kind of a kept one keeps
     * its id, the others are soft-deleted. Audited `form.home_stats.update` with before and after
     * (and the approval that applied them).
     *
     * @param  list<array<string, mixed>>  $rows  validated() or lenient() rows
     * @return list<array<string, mixed>> the statistics now
     */
    public static function replace(Form $form, array $rows, User $by, ?int $approvalId = null): array
    {
        $before = FormPresenter::homeStats($form);
        DB::transaction(function () use ($form, $rows) {
            $existing = FormHomeStat::query()->where('form_id', $form->id)->orderBy('id')->lockForUpdate()->get();
            $kept = [];
            foreach ($rows as $row) {
                $match = $existing->first(fn (FormHomeStat $s) => ! isset($kept[$s->id]) && $s->field_key === $row['field_key'] && $s->kind === $row['kind']);
                $values = ['label' => $row['label'], 'total' => $row['total'], 'sort' => $row['sort'], 'active' => $row['active']];
                if ($match !== null) {
                    $match->update($values);
                    $kept[$match->id] = true;
                } else {
                    $created = FormHomeStat::query()->create(['form_id' => $form->id, 'field_key' => $row['field_key'], 'kind' => $row['kind']] + $values);
                    $kept[$created->id] = true;
                }
            }
            foreach ($existing as $stat) {
                if (! isset($kept[$stat->id])) {
                    $stat->delete();
                }
            }
        });
        $after = FormPresenter::homeStats($form);
        AuditLogger::record('form.home_stats.update', $form->conference_id, $by->id, 'form', $form->id,
            ['before' => $before, 'after' => $after] + ($approvalId !== null ? ['approval_id' => $approvalId] : []));

        return $after;
    }

    /**
     * The owner approved the version: the statistics staged on it (an import) replace the form's,
     * checked again against the form as it is now (refused rows are dropped), audited with the approval.
     */
    public static function applyStaged(Form $form, FormVersion $version, FormVersionApproval $approval, User $by): void
    {
        $staged = $version->staged_settings['home_stats'] ?? null;
        if (! is_array($staged)) {
            return;
        }
        [$rows] = self::lenient(self::fields($form), $staged);
        self::replace($form, $rows, $by, $approval->id);
    }
}
