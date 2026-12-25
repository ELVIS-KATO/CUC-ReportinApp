<?php

namespace App\Forms;

use App\Forms\Formula\Context;

/**
 * Resolves formula references against one submission's answers.
 *
 * Answers shape (nested by section key):
 *  - scalar fields:            answers[section][key] = scalar|null
 *  - single-value table rows:  answers[section][rowKey] = scalar|null
 *  - matrix/church tables:     answers[section][rowKey][colKey] = scalar|null
 *  - repeating tables:         answers[section] = list of row maps
 *  - blocks (scope switch):    answers[section][blockKey][key] = scalar|null
 *
 * Resolution rules for $x / $t.c / $t[r].c:
 *  - one segment: the current row scope first (when evaluating a row calc),
 *    then scalar fields anywhere in the form. Unknown is null, never an error.
 *  - two segments: column list across the rows of that table/section.
 *  - three segments: one cell.
 */
class SubmissionContext implements Context
{
    /**
     * @param  array<string, mixed>  $answers
     * @param  array<string, mixed>  $prevAnswers  decoded answers of the previous period's submission
     * @param  array<string, int>  $churchCounts  register counts by type for the subject
     */
    public function __construct(
        private readonly array $answers,
        private readonly array $prevAnswers = [],
        private readonly array $churchCounts = [],
        private readonly array $statsMetrics = [],
        private readonly array $monthlySums = [],
        private readonly ?string $rowSection = null,
        private readonly int|string|null $rowKey = null,
        private readonly array $prevYearAnswers = [],
        private readonly array $rowChurchIds = [],
        private readonly array $churchStatCounts = [],
        private readonly int $deptReportsCount = 0,
    ) {}

    /** Same answers with a row scope for evaluating one row's calculated cells. */
    public function inRow(string $section, int|string $rowKey): self
    {
        return new static(
            $this->answers, $this->prevAnswers, $this->churchCounts, $this->statsMetrics, $this->monthlySums,
            $section, $rowKey, $this->prevYearAnswers, $this->rowChurchIds, $this->churchStatCounts, $this->deptReportsCount,
        );
    }

    public function resolve(array $path): mixed
    {
        return match (count($path)) {
            1 => $this->resolveScalar($path[0]),
            2 => $this->resolveColumn($path[0], $path[1]),
            3 => $this->resolveCell($path[0], $path[1], $path[2]),
            default => null,
        };
    }

    public function prev(string $fieldKey): mixed
    {
        // In a row scope the previous value for *this row* wins; the flat search
        // stays as the fallback for scalar fields (key is unique per form).
        return $this->prevInRow($this->prevAnswers, $fieldKey)
            ?? $this->findScalar($this->prevAnswers, $fieldKey);
    }

    public function prevYear(string $fieldKey): mixed
    {
        return $this->prevInRow($this->prevYearAnswers, $fieldKey)
            ?? $this->findScalar($this->prevYearAnswers, $fieldKey);
    }

    public function churchStatCount(): int
    {
        $churchId = $this->rowChurchIds[$this->rowSection.'.'.$this->rowKey] ?? null;

        return $churchId === null ? 0 : (int) ($this->churchStatCounts[$churchId] ?? 0);
    }

    public function deptReportsCount(): int
    {
        return $this->deptReportsCount;
    }

    /** The row-scoped cell of a previous submission's answers, when in a table row. */
    private function prevInRow(array $answers, string $fieldKey): mixed
    {
        if ($this->rowSection === null || $this->rowKey === null) {
            return null;
        }
        $row = $answers[$this->rowSection][$this->rowKey] ?? null;

        return is_array($row) && array_key_exists($fieldKey, $row) ? $row[$fieldKey] : null;
    }

    public function churchCount(string $type): int
    {
        return (int) ($this->churchCounts[$type] ?? 0);
    }

    public function statsMetric(string $fieldKey): mixed
    {
        return $this->statsMetrics[$fieldKey] ?? null;
    }

    public function monthlySum(string $fieldKey): mixed
    {
        return $this->monthlySums[$fieldKey] ?? null;
    }

    private function resolveScalar(string $key): mixed
    {
        if ($this->rowSection !== null) {
            $row = $this->answers[$this->rowSection][$this->rowKey] ?? null;
            if (is_array($row) && array_key_exists($key, $row)) {
                return $row[$key];
            }
        }

        return $this->findScalar($this->answers, $key);
    }

    /**
     * Depth-first search for a field with this key anywhere in the answers: a scalar leaf, or the
     * list a list-valued field holds (checkbox_group, multi_choice: the ticked values, L121). A
     * list of row maps is a repeating table, not a field, and its cells are never searched.
     */
    private function findScalar(array $answers, string $key): mixed
    {
        foreach ($answers as $k => $value) {
            if ($k === $key && (! is_array($value) || self::isValueList($value))) {
                return $value;
            }
        }
        foreach ($answers as $value) {
            if (is_array($value)) {
                // Repeating-table row lists are numerically indexed; their cells are not scalar fields.
                if (array_is_list($value)) {
                    continue;
                }
                $found = $this->findScalar($value, $key);
                if ($found !== null) {
                    return $found;
                }
            }
        }

        return null;
    }

    /** A list of plain values (a list-valued answer), empty included; a list of row maps is not. */
    private static function isValueList(array $value): bool
    {
        if (! array_is_list($value)) {
            return false;
        }
        foreach ($value as $item) {
            if (is_array($item)) {
                return false;
            }
        }

        return true;
    }

    private function resolveColumn(string $table, string $column): ?array
    {
        $rows = $this->answers[$table] ?? null;
        if (! is_array($rows)) {
            return null;
        }

        $out = [];
        if (array_is_list($rows)) {
            // repeating table: list of row maps
            foreach ($rows as $row) {
                $out[] = is_array($row) ? ($row[$column] ?? null) : null;
            }

            return $out;
        }
        foreach ($rows as $rowKey => $row) {
            if (! is_array($row)) {
                continue;
            }
            if (array_is_list($row)) {
                continue; // blocks layer — not a table row
            }
            if ($rowKey === '_totals') {
                continue; // the computed totals row is never part of an aggregate
            }
            $out[] = $row[$column] ?? null;
        }

        return $out === [] ? null : $out;
    }

    private function resolveCell(string $table, int|string $row, string $column): mixed
    {
        $rows = $this->answers[$table] ?? null;
        if (! is_array($rows)) {
            return null;
        }
        if (array_is_list($rows) && is_numeric($row)) {
            $target = $rows[(int) $row] ?? null;
        } else {
            $target = $rows[$row] ?? null;
        }

        return is_array($target) ? ($target[$column] ?? null) : null;
    }
}
