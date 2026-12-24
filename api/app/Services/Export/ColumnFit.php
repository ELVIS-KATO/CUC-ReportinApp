<?php

namespace App\Services\Export;

use Dompdf\Dompdf;
use Throwable;

/**
 * Column widths that keep every word whole (D44, paper-F2). A table prints at the page's width with
 * a fixed layout, its columns sharing it by their weights (L107). A column whose share is narrower
 * than its longest word (a header word such as "Outstanding", or a figure such as "493,827,120")
 * gets that word's width, taken from the columns that have room to spare, so a figure never splits
 * across lines. When the header words and the figures together are wider than the page, the
 * figures keep their width and the header words get what is left (they wrap at letters); when even
 * the figures do not fit, the columns share the page by what they need. Content is never cut off.
 *
 * The widths are measured with the PDF's own font (DejaVu Sans, dompdf's metrics) and written back
 * into the model's column weights, so the app's paper view and the Excel sheet use the same widths.
 */
final class ColumnFit
{
    /** Cell padding (3 px each side), the border and a little air, in points. */
    private const PAD_PT = 7.0;

    private const FONT = 'DejaVu Sans';

    /** @var array<string, float> measured word widths, by font, size and word */
    private static array $widths = [];

    /** One dompdf instance for its font metrics (the PDF's own font). */
    private static ?Dompdf $dompdf = null;

    /**
     * @param  array<string, mixed>  $table  a table block of the paper model
     * @param  array<string, mixed>  $page  the model's `page`
     * @return array<string, mixed> the table with its column weights fitted
     */
    public static function fit(array $table, array $page): array
    {
        $columns = $table['columns'] ?? [];
        $n = count($columns);
        if ($n < 2) {
            return $table;
        }
        $font = (float) ($page['font_pt'] ?? 10);
        $margins = $page['margins_mm'] ?? [];
        $content = ((float) ($page['width_mm'] ?? 210) - (float) ($margins['left'] ?? 14) - (float) ($margins['right'] ?? 14)) * 72 / 25.4;
        if ($content <= 0) {
            return $table;
        }

        $placed = PaperPrint::placeTable($table);
        $header = array_fill(0, $n, 0.0);
        $data = array_fill(0, $n, 0.0);
        $consider = function (array $cells, bool $bold, array &$need) use ($font, $n): void {
            foreach ($cells as $cell) {
                $text = trim((string) ($cell['text'] ?? ''));
                $start = (int) ($cell['start'] ?? 0);
                if ($text === '' || (int) ($cell['colspan'] ?? 1) !== 1 || ($cell['kind'] ?? null) === 'heading' || $start >= $n) {
                    continue;
                }
                $need[$start] = max($need[$start], self::longestWord($text, $font, $bold) + self::PAD_PT);
            }
        };
        foreach ($placed['header'] as $row) {
            $consider($row, true, $header);
        }
        foreach ($placed['rows'] as $row) {
            $consider($row['cells'], false, $data);
        }
        if ($placed['totals'] !== null) {
            $consider($placed['totals'], true, $data);
        }

        $weights = array_map(fn ($c) => max(0.01, (float) ($c['width'] ?? 1)), $columns);
        $total = array_sum($weights);
        $widths = self::share($weights, $header, $data, $content);
        if ($widths === null) {
            return $table; // every column already has room for its words: the weights stand
        }
        foreach ($columns as $i => $column) {
            $columns[$i]['width'] = round($widths[$i] / $content * $total, 3);
        }
        $table['columns'] = $columns;

        return $table;
    }

    /**
     * The widths in points: each column its weighted share of the page, but never less than its
     * words need; null when no column needed more than its share.
     *
     * @param  list<float>  $weights
     * @param  list<float>  $header  the widest header word of each column
     * @param  list<float>  $data  the widest figure or word of each column's cells
     * @return list<float>|null
     */
    private static function share(array $weights, array $header, array $data, float $content): ?array
    {
        $data = array_map(fn ($d) => max(self::PAD_PT, $d), $data); // an empty column keeps its padding
        $need = array_map(fn ($h, $d) => max($h, $d), $header, $data);
        $sum = array_sum($weights);
        $short = false;
        foreach ($weights as $i => $w) {
            if ($w / $sum * $content < $need[$i] - 0.01) {
                $short = true;
            }
        }
        if (! $short) {
            return null;
        }
        if (array_sum($need) >= $content) {
            $base = array_sum($data);
            if ($base >= $content) {
                // Even the figures are wider than the page: share it by need (long words wrap).
                return array_map(fn ($d) => max($d, 1.0) / max($base, 1.0) * $content, $data);
            }
            // The figures stay whole; what is left goes to the header words, each by its shortfall.
            $want = array_map(fn ($h, $d) => max(0.0, $h - $d), $header, $data);
            $extra = ($content - $base) / (array_sum($want) ?: 1.0);

            return array_map(fn ($d, $w) => $d + $w * min(1.0, $extra), $data, $want);
        }

        $fixed = [];
        do {
            $changed = false;
            $free = array_diff_key($weights, $fixed);
            $available = $content - array_sum(array_intersect_key($need, $fixed));
            $freeSum = array_sum($free);
            foreach ($free as $i => $w) {
                if ($w / $freeSum * $available < $need[$i]) {
                    $fixed[$i] = true;
                    $changed = true;
                }
            }
        } while ($changed && count($fixed) < count($weights));

        $free = array_diff_key($weights, $fixed);
        $available = $content - array_sum(array_intersect_key($need, $fixed));
        $freeSum = array_sum($free) ?: 1;
        $out = [];
        foreach ($weights as $i => $w) {
            $out[$i] = isset($fixed[$i]) ? $need[$i] : $w / $freeSum * $available;
        }

        return $out;
    }

    /** The width in points of the text's widest word (words break at spaces). */
    private static function longestWord(string $text, float $size, bool $bold): float
    {
        $widest = 0.0;
        foreach (preg_split('/\s+/u', $text) ?: [] as $word) {
            if ($word !== '') {
                $widest = max($widest, self::width($word, $size, $bold));
            }
        }

        return $widest;
    }

    private static function width(string $word, float $size, bool $bold): float
    {
        $key = ($bold ? 'b' : 'r').$size.'|'.$word;
        if (isset(self::$widths[$key])) {
            return self::$widths[$key];
        }
        try {
            $metrics = (self::$dompdf ??= app(Dompdf::class))->getFontMetrics();
            $font = $metrics->getFont(self::FONT, $bold ? 'bold' : 'normal');
            $width = $font === null ? null : $metrics->getTextWidth($word, $font, $size);
        } catch (Throwable) {
            $width = null;
        }
        // Without the metrics: DejaVu Sans averages about 0.62 em a character (0.68 bold).
        $width ??= mb_strlen($word) * $size * ($bold ? 0.68 : 0.62);

        return self::$widths[$key] = (float) $width;
    }
}
