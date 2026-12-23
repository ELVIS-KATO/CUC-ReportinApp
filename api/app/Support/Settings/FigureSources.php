<?php

namespace App\Support\Settings;

/**
 * Where each figure the code computes comes from (D81, L9): setting `dashboard.figures`, validated
 * against published form versions when it is saved. The code names figures, never forms or fields;
 * a figure with no source reads as "no data".
 */
final class FigureSources
{
    public const TOTALS_ROW = '_totals';

    /** @return array{form_key: string, field_key?: string, row_key?: string}|null */
    public static function source(string $figure, ?int $conferenceId = null): ?array
    {
        $all = Settings::instance()->get('dashboard.figures', $conferenceId);
        $source = is_array($all) ? ($all[$figure] ?? null) : null;

        return is_array($source) && is_string($source['form_key'] ?? null) ? $source : null;
    }

    public static function form(string $figure, ?int $conferenceId = null): ?string
    {
        return self::source($figure, $conferenceId)['form_key'] ?? null;
    }

    public static function field(string $figure, ?int $conferenceId = null): ?string
    {
        $field = self::source($figure, $conferenceId)['field_key'] ?? null;

        return is_string($field) ? $field : null;
    }

    /** The row the figure's total is read from (default the totals row). */
    public static function row(string $figure, ?int $conferenceId = null): string
    {
        $row = self::source($figure, $conferenceId)['row_key'] ?? null;

        return is_string($row) && $row !== '' ? $row : self::TOTALS_ROW;
    }
}
