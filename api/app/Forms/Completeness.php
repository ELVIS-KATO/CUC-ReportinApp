<?php

namespace App\Forms;

/**
 * Percentage of required inputs that carry a typed value (or an na flag).
 * Blank is never zero; a typed zero counts as filled. na counts as complete.
 * Items hidden by `visible_if` (L107) are not required, so they do not count.
 */
final class Completeness
{
    /**
     * @return array{pct: float, filled: int, total: int, missing: list<string>}
     */
    public static function measure(Definition $definition, array $answers, array $naFlags = []): array
    {
        $filled = 0;
        $total = 0;
        $missing = [];

        $hidden = Visibility::hidden($definition->sections(), $answers);

        // Sections the reporter never fills (review panels) do not count.
        $reviewPanels = [];
        foreach ($definition->sections() as $section) {
            if (! empty($section['review_panel'])) {
                $reviewPanels[$section['key']] = true;
            }
        }

        foreach ($definition->fields() as $field) {
            if (isset($reviewPanels[$field['section_key']])) {
                continue;
            }
            if (! ($field['required'] ?? false) || ! empty($field['calc']) || $field['type'] === 'static_text'
                || Visibility::isHidden($hidden, $field['section_key'], $field['key'])) {
                continue;
            }
            $total++;
            $value = $answers[$field['section_key']][$field['key']] ?? null;
            $isNa = ($naFlags[$field['key']] ?? false) === true;
            if ($isNa || ($value !== null && $value !== '')) {
                $filled++;
            } else {
                $missing[] = $field['key'];
            }
        }

        // Blocks sections measure every active block against its inner definition.
        foreach ($definition->sections() as $section) {
            if ($section['layout'] !== 'blocks' || Visibility::isHidden($hidden, $section['key'])) {
                continue;
            }
            $inner = $definition->blockDefinition($section);
            foreach (Blocks::activeKeys($section, $answers) as $blockKey) {
                $blockMissing = self::measure($inner, $answers[$section['key']][$blockKey] ?? [], $naFlags);
                $filled += $blockMissing['filled'];
                $total += $blockMissing['total'];
                foreach ($blockMissing['missing'] as $key) {
                    $missing[] = $section['key'].'.'.$blockKey.'.'.$key;
                }
            }
        }

        // Required matrix columns count once per present row (a church row exists to be filled).
        foreach ($definition->sections() as $section) {
            if (! in_array($section['layout'], ['matrix', 'church_table'], true)) {
                continue;
            }
            if (isset($reviewPanels[$section['key']]) || Visibility::isHidden($hidden, $section['key'])) {
                continue;
            }
            $requiredColumns = array_filter($definition->columnsOf($section), fn ($c) => ($c['required'] ?? false) && empty($c['calc'])
                && ! Visibility::isHidden($hidden, $section['key'], $c['key'], 'columns'));
            if (! $requiredColumns) {
                continue;
            }
            // Church rows exist to be filled; fixed matrix rows are required by declaration.
            $rowKeys = $section['layout'] === 'matrix'
                ? array_map(fn ($r) => $r['key'] ?? null, $section['rows'] ?? [])
                : array_keys($answers[$section['key']] ?? []);
            foreach ($rowKeys as $rowKey) {
                if ($rowKey === null || $rowKey === '_totals' || Visibility::isHidden($hidden, $section['key'], (string) $rowKey, 'rows')) {
                    continue;
                }
                $row = $answers[$section['key']][$rowKey] ?? [];
                if (! is_array($row)) {
                    $row = [];
                }
                foreach ($requiredColumns as $column) {
                    $total++;
                    $value = $row[$column['key']] ?? null;
                    if ($value !== null && $value !== '') {
                        $filled++;
                    } else {
                        $missing[] = $section['key'].'.'.$rowKey.'.'.$column['key'];
                    }
                }
            }
        }

        return [
            'pct' => $total === 0 ? 100.0 : round($filled / $total * 100, 2),
            'filled' => $filled,
            'total' => $total,
            'missing' => $missing,
        ];
    }
}
