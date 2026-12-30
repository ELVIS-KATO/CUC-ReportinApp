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
 *
 * The size and the header's height are capped too (R1, D44 "choose the smallest readable font"):
 * when the figures do not fit across the page at the form's size, or the header is taller than a
 * third of the page, the table prints smaller (`font_pt`, never under MIN_PT, the least size a form
 * may print in), so a page keeps room for rows.
 * When even then the header and the first LEAD_ROWS rows do not fit on one page, the header prints
 * once (`repeat_header` false) and the rows flow, so no page holds a header alone and no header runs
 * into the footer.
 */
final class ColumnFit
{
    /** Cell padding (3 px each side), the border and a little air, in points. */
    private const PAD_PT = 7.0;

    /** The width a cell's text wraps in is its column less the padding (3 px each side) and the border. */
    private const WRAP_PAD_PT = 5.1;

    /** A cell's height besides its lines: the padding (2 px above and below) and the border, in points. */
    private const CELL_V_PT = 3.6;

    /** The PDF's line height (the Blade's `line-height`). */
    private const LINE = 1.25;

    /** The least size a table prints in (docs/form-definition-v2.md 8.1: `font_pt` at least 8). */
    public const MIN_PT = 8;

    /**
     * D105: the room a name column (a giver's) is given before the other columns share the page,
     * as far as the page has it after every figure and word of the other columns (a column's
     * `least_mm`). A longer name takes more where the others have room to spare (`grow`).
     */
    public const NAME_MM = 30.0;

    /** A header taller than this share of the page's content height prints smaller. */
    private const HEADER_SHARE = 1 / 3;

    private const FONT = 'DejaVu Sans';

    /**
     * Where dompdf 3.1 may break a line (`Dompdf\FrameReflower\Text::$_wordbreak_pattern`, copied
     * so the rule is written down here and in the app; a test checks it against the vendor's):
     * white space but the no-break spaces, a line break, a run of hyphens, a run of soft hyphens.
     */
    public const BREAKS = '/([^\S\xA0\x{202F}\x{2007}\n]+|\R|\-+|\xAD+)/u';

    /** The white space dompdf collapses to one space (`Text::$_whitespace_pattern`): not the no-break spaces. */
    public const SPACES = '/([^\S\xA0\x{202F}\x{2007}]+)/u';

    private const SOFT_HYPHEN = "\u{AD}";

    /** @var array<string, float> measured word widths, by font, size and word */
    private static array $widths = [];

    /** One dompdf instance for its font metrics (the PDF's own font). */
    private static ?Dompdf $dompdf = null;

    /**
     * @param  array<string, mixed>  $table  a table block of the paper model
     * @param  array<string, mixed>  $page  the model's `page`
     * @return array<string, mixed> the table with its column weights fitted, and its header size and repeat
     */
    public static function fit(array $table, array $page): array
    {
        // D105: a part of a split table holds this figure on one line in every money column.
        $figure = is_string($table['figure'] ?? null) && $table['figure'] !== '' ? $table['figure'] : null;
        unset($table['figure']);
        $columns = $table['columns'] ?? [];
        $n = count($columns);
        $font = (float) ($page['font_pt'] ?? 10);
        $content = self::contentWidth($page);
        $mm = 72 / 25.4;
        $margins = $page['margins_mm'] ?? [];
        $height = ((float) ($page['height_mm'] ?? 297) - (float) ($margins['top'] ?? 18) - (float) ($margins['bottom'] ?? 18)) * $mm;
        if ($n < 1 || $content <= 0 || $height <= 0) {
            return $table;
        }

        $placed = PaperPrint::placeTable($table);
        $needs = fn (array $rows, float $size, bool $bold): array => self::cellNeeds($rows, $n, $size, $bold);
        $dataAt = fn (float $size, array $header) => self::dataNeeds($columns, $placed, $size, $figure, $content, $header);
        $least = (float) min($font, self::MIN_PT);

        // D44 "choose the smallest readable font": the form's size, or smaller (never under the
        // least) while the figures do not fit across the page or the header is taller than a third
        // of the page. The header and the cells print at the same size.
        $weights = array_map(fn ($c) => max(0.01, (float) ($c['width'] ?? 1)), $columns);
        $total = array_sum($weights);
        $size = $font;
        do {
            $header = $needs($placed['header'], $size, true);
            $data = $dataAt($size, $header);
            $widths = $n < 2 ? null : self::share($weights, $header, $data, $content);
            $points = $widths ?? array_map(fn ($w) => $w / $total * $content, $weights);
            $headerHeight = self::headerHeight($placed['header'], $points, $size);
            // When the header must wrap, the room left after the figures may also go evenly to the
            // wrapping columns (R1): the shorter of the two headers is kept.
            $level = $widths === null ? null : self::level($header, $data, $content);
            if ($level !== null && ($levelHeight = self::headerHeight($placed['header'], $level, $size)) < $headerHeight - 0.01) {
                [$widths, $points, $headerHeight] = [$level, $level, $levelHeight];
            }
            $figuresFit = array_sum(array_map(fn ($d) => max(self::PAD_PT, $d), $data)) <= $content;
            if (($figuresFit && $headerHeight <= $height * self::HEADER_SHARE) || $size <= $least) {
                break;
            }
            $size = max($least, $size - 1);
        } while (true);

        // A row label the system sized (no width in the definition) takes the room the other
        // columns' text does not use, so it prints on one line when the table has the room.
        if (($grown = self::growLabels($columns, $placed, $points, $size)) !== null) {
            [$widths, $points] = [$grown, $grown];
            $headerHeight = self::headerHeight($placed['header'], $points, $size);
        }
        // D105: a name still too long for its line takes what the header's height leaves spare.
        if (($named = self::nameRoom($columns, $placed, $points, $size, $data, $header)) !== null) {
            [$widths, $points] = [$named, $named];
            $headerHeight = self::headerHeight($placed['header'], $points, $size);
        }
        foreach ($columns as $i => $column) {
            unset($columns[$i]['grow'], $columns[$i]['least_mm']);
        }
        $table['columns'] = $columns;
        if ($widths !== null) {
            foreach ($columns as $i => $column) {
                $columns[$i]['width'] = round($widths[$i] / $content * $total, 3);
            }
            $table['columns'] = $columns;
        }
        if ($size < $font) {
            $table['font_pt'] = $size;
        }
        // A header that cannot share a page with its first rows is printed once (R1).
        $lead = array_slice($placed['rows'], 0, PaperPrint::LEAD_ROWS);
        $leadHeight = array_sum(array_map(fn (array $row) => self::rowHeight($row['cells'], $points, $size, false), $lead));
        if ($placed['header'] !== [] && $headerHeight + $leadHeight > $height) {
            $table['repeat_header'] = false;
        }

        return $table;
    }

    /**
     * D105: whether a table's columns fit across the page at the least size a table prints in
     * (MIN_PT, or the form's size when smaller): every cell's figure whole and its longest word
     * whole (8.4), the header's words whole, every name column its `least_mm` (NAME_MM), and, with
     * $figure, every money column holding that figure on one line. A table that does not is printed
     * in the parts its section's `print_parts` names. Give it the table before ColumnFit::fit()
     * (which drops `least_mm`).
     *
     * @param  array<string, mixed>  $table  a table block of the paper model
     * @param  array<string, mixed>  $page  the model's `page`
     */
    public static function fitsAcross(array $table, array $page, ?string $figure = null): bool
    {
        $columns = $table['columns'] ?? [];
        $content = self::contentWidth($page);
        if ($columns === [] || $content <= 0) {
            return true;
        }
        $size = (float) min((float) ($page['font_pt'] ?? 10), self::MIN_PT);
        $placed = PaperPrint::placeTable($table);
        $header = self::cellNeeds($placed['header'], count($columns), $size, true);
        $data = self::dataNeeds($columns, $placed, $size, $figure, null);

        return array_sum(array_map(fn ($d, $h) => max(self::PAD_PT, $d, $h), $data, $header)) <= $content;
    }

    /** The page's content width in points (the page less its side margins). */
    private static function contentWidth(array $page): float
    {
        $margins = $page['margins_mm'] ?? [];

        return ((float) ($page['width_mm'] ?? 210) - (float) ($margins['left'] ?? 14) - (float) ($margins['right'] ?? 14)) * 72 / 25.4;
    }

    /**
     * Each column's least width in points for its rows (regular) and totals (bold), with $figure
     * on one line in every money column and a column's `least_mm` (D105). With $content, the
     * `least_mm` room is kept only as far as the page has it after the figures, the words and the
     * $header words, so a name never takes the room a header word needs to stay whole.
     *
     * @param  list<array<string, mixed>>  $columns
     * @param  array<string, mixed>  $placed  PaperPrint::placeTable()
     * @param  list<float>  $header  the header's needs (cellNeeds of the placed header, bold)
     * @return list<float>
     */
    private static function dataNeeds(array $columns, array $placed, float $size, ?string $figure, ?float $content, array $header = []): array
    {
        $n = count($columns);
        $data = array_map('max',
            self::cellNeeds(array_column($placed['rows'], 'cells'), $n, $size, false),
            self::cellNeeds($placed['totals'] === null ? [] : [$placed['totals']], $n, $size, true));
        if ($figure !== null) {
            $floor = self::width(self::oneLine($figure), $size, false) + self::PAD_PT;
            foreach (array_values($columns) as $i => $column) {
                if (! empty($column['money'])) {
                    $data[$i] = max($data[$i], $floor);
                }
            }
        }
        $room = [];
        foreach (array_values($columns) as $i => $column) {
            if (is_numeric($column['least_mm'] ?? null)) {
                $room[$i] = max(0.0, (float) $column['least_mm'] * 72 / 25.4 - max(self::PAD_PT, $data[$i]));
            }
        }
        $want = array_sum($room);
        if ($want > 0) {
            $used = 0.0;
            foreach ($data as $i => $d) {
                $used += max(self::PAD_PT, $d, isset($room[$i]) ? 0.0 : (float) ($header[$i] ?? 0.0));
            }
            $left = $content === null ? $want : max(0.0, $content - $used);
            foreach ($room as $i => $extra) {
                $data[$i] = max(self::PAD_PT, $data[$i]) + $extra * min(1.0, $left / $want);
            }
        }

        return $data;
    }

    /**
     * The least width in points of each column for these placed rows: a figure is one piece (8.4:
     * figures stay whole; dompdf could break '-12.5%' after its minus sign, so its floor is the
     * whole figure); words break as dompdf breaks them.
     *
     * @param  list<list<array<string, mixed>>>  $rows
     * @return list<float>
     */
    private static function cellNeeds(array $rows, int $n, float $size, bool $bold): array
    {
        $need = array_fill(0, $n, 0.0);
        foreach ($rows as $cells) {
            foreach ($cells as $cell) {
                $text = trim((string) ($cell['text'] ?? ''));
                $start = (int) ($cell['start'] ?? 0);
                if ($text === '' || (int) ($cell['colspan'] ?? 1) !== 1 || ($cell['kind'] ?? null) === 'heading' || $start >= $n) {
                    continue;
                }
                $word = isset($cell['num']) ? self::width(self::oneLine($text), $size, $bold) : self::longestWord($text, $size, $bold);
                $need[$start] = max($need[$start], $word + self::PAD_PT);
            }
        }

        return $need;
    }

    /**
     * D105: the widths in points after a name column (`least_mm`) whose longest name does not fit
     * its line takes room from the other columns, each down to the width where its rows keep their
     * lines, its figures (and the table's `figure`) and header words stay whole, and the header
     * grows no taller (a header cell may wrap to as many lines as the header's tallest cell already
     * takes). Null when there is nothing to take.
     *
     * @param  list<array<string, mixed>>  $columns
     * @param  array<string, mixed>  $placed  PaperPrint::placeTable()
     * @param  list<float>  $points
     * @param  list<float>  $data  dataNeeds() at $size
     * @param  list<float>  $header  the header's word needs at $size
     * @return list<float>|null
     */
    private static function nameRoom(array $columns, array $placed, array $points, float $size, array $data, array $header): ?array
    {
        $n = count($columns);
        $names = array_keys(array_filter($columns, fn ($c) => is_numeric($c['least_mm'] ?? null)));
        if ($names === [] || $n < 2) {
            return null;
        }
        // Each column's widest cell on one line, and how many lines its cells take now.
        $full = array_fill(0, $n, 0.0);
        $lines = array_fill(0, $n, 1);
        $rows = array_column($placed['rows'], 'cells');
        $last = $placed['totals'] === null ? -1 : count($rows);
        if ($placed['totals'] !== null) {
            $rows[] = $placed['totals'];
        }
        foreach ($rows as $r => $cells) {
            foreach ($cells as $cell) {
                $text = trim((string) ($cell['text'] ?? ''));
                $start = (int) ($cell['start'] ?? 0);
                if ($text === '' || (int) ($cell['colspan'] ?? 1) !== 1 || $start >= $n) {
                    continue;
                }
                $bold = $r === $last || ($cell['kind'] ?? null) === 'heading';
                $full[$start] = max($full[$start], self::width(self::oneLine($text), $size, $bold) + self::PAD_PT);
                $lines[$start] = max($lines[$start], self::lines($text, $points[$start] - self::WRAP_PAD_PT, $size, $bold));
            }
        }
        $want = 0.0;
        foreach ($names as $i) {
            $want += max(0.0, $full[$i] - $points[$i]);
        }
        if ($want < 0.5) {
            return null;
        }
        $height = self::headerHeight($placed['header'], $points, $size);
        $floor = [];
        $spare = 0.0;
        foreach ($points as $i => $w) {
            if (in_array($i, $names, true)) {
                continue;
            }
            // A column whose cells print on one line keeps them on one line; one that wraps keeps its width.
            $low = $lines[$i] > 1 ? $w : min($w, max(self::PAD_PT, $full[$i], $data[$i] ?? 0.0, $header[$i] ?? 0.0));
            $high = $w;
            for ($step = 0; $step < 18 && $high - $low > 0.25; $step++) {
                $mid = ($low + $high) / 2;
                $try = $points;
                $try[$i] = $mid;
                if (self::headerHeight($placed['header'], $try, $size) <= $height + 0.01) {
                    $high = $mid;
                } else {
                    $low = $mid;
                }
            }
            $floor[$i] = $high;
            $spare += $w - $high;
        }
        $take = min($want, $spare);
        if ($take < 0.5) {
            return null;
        }
        $out = $points;
        foreach ($points as $i => $w) {
            $out[$i] = in_array($i, $names, true)
                ? $w + max(0.0, $full[$i] - $w) / $want * $take
                : $w - ($w - $floor[$i]) / $spare * $take;
        }

        // Taken together the cells must still keep the header's height (a header cell over several columns).
        return self::headerHeight($placed['header'], $out, $size) <= $height + 0.01 ? $out : null;
    }

    /**
     * The widths in points after the `grow` columns (a grid's row label with no width in the
     * definition) take the room no other cell needs: each other column keeps the width its widest
     * cell text and its header need on as many lines as now; null when nothing changes.
     *
     * @param  list<array<string, mixed>>  $columns
     * @param  list<float>  $points
     * @return list<float>|null
     */
    private static function growLabels(array $columns, array $placed, array $points, float $size): ?array
    {
        $n = count($columns);
        $grow = array_keys(array_filter($columns, fn ($c) => ! empty($c['grow'])));
        if ($grow === [] || $n < 2) {
            return null;
        }
        $full = array_fill(0, $n, 0.0);
        $rows = array_column($placed['rows'], 'cells');
        if ($placed['totals'] !== null) {
            $rows[] = $placed['totals'];
        }
        $last = count($rows) - 1;
        foreach ($rows as $r => $cells) {
            foreach ($cells as $cell) {
                $text = trim((string) ($cell['text'] ?? ''));
                $start = (int) ($cell['start'] ?? 0);
                if ($text === '' || (int) ($cell['colspan'] ?? 1) !== 1 || ($cell['kind'] ?? null) === 'heading' || $start >= $n) {
                    continue;
                }
                $bold = $placed['totals'] !== null && $r === $last;
                $full[$start] = max($full[$start], self::width(self::oneLine($text), $size, $bold) + self::PAD_PT);
            }
        }
        // Each other column's floor: no cell or header of it may take more lines than it does now.
        $floor = [];
        foreach ($points as $i => $w) {
            $floor[$i] = $full[$i] > $w ? $w : max(self::PAD_PT, $full[$i]);
        }
        foreach ($placed['header'] as $cells) {
            foreach ($cells as $cell) {
                $start = (int) ($cell['start'] ?? 0);
                $span = (int) ($cell['colspan'] ?? 1);
                $phrase = self::width(self::oneLine(trim((string) ($cell['text'] ?? ''))), $size, true) + self::PAD_PT;
                for ($i = $start; $i < min($n, $start + $span); $i++) {
                    $floor[$i] = $span > 1 || $phrase > $points[$i] ? $points[$i] : max($floor[$i], $phrase);
                }
            }
        }
        $want = 0.0;
        $spare = 0.0;
        foreach ($points as $i => $w) {
            if (in_array($i, $grow, true)) {
                $want += max(0.0, $full[$i] - $w);
            } else {
                $spare += max(0.0, $w - $floor[$i]);
            }
        }
        $take = min($want, $spare);
        if ($take < 0.5) {
            return null;
        }
        $out = $points;
        foreach ($points as $i => $w) {
            $out[$i] = in_array($i, $grow, true)
                ? $w + max(0.0, $full[$i] - $w) / $want * $take
                : $w - max(0.0, $w - $floor[$i]) / $spare * $take;
        }

        return $out;
    }

    /**
     * The estimated height in points of a placed header: each row as tall as its tallest cell, a
     * cell spanning rows spread over them.
     *
     * @param  list<list<array<string, mixed>>>  $header
     * @param  list<float>  $points  the column widths in points
     */
    public static function headerHeight(array $header, array $points, float $size, float $leading = 1.0): float
    {
        $rows = array_fill(0, count($header), 0.0);
        $spanning = [];
        foreach ($header as $r => $cells) {
            foreach ($cells as $cell) {
                $h = self::cellHeight($cell, $points, $size, true, $leading);
                if ((int) ($cell['rowspan'] ?? 1) > 1) {
                    $spanning[] = [$r, min(count($header), $r + (int) $cell['rowspan']) - 1, $h];
                } else {
                    $rows[$r] = max($rows[$r], $h);
                }
            }
        }
        foreach ($spanning as [$first, $last, $h]) {
            $have = array_sum(array_slice($rows, $first, $last - $first + 1));
            if ($have < $h) {
                $rows[$last] += $h - $have;
            }
        }

        return array_sum($rows);
    }

    /**
     * @param  list<array<string, mixed>>  $cells  placed cells of one row
     * @param  list<float>  $points
     */
    private static function rowHeight(array $cells, array $points, float $size, bool $bold, float $leading = 1.0): float
    {
        $tallest = 0.0;
        foreach ($cells as $cell) {
            $tallest = max($tallest, self::cellHeight($cell, $points, $size, $bold || ($cell['kind'] ?? null) === 'heading', $leading));
        }

        return $tallest;
    }

    /**
     * The estimated height in points of a whole table block as the PDF prints it (header, rows and
     * totals, without its margins), at its own size (`font_pt`, else the page's), each line pitch
     * times `$leading` (SheetFit's tighter lines). A dotted row is at least its fixed height.
     *
     * @param  array<string, mixed>  $table  a table block of the paper model
     * @param  array<string, mixed>  $page  the model's `page`
     */
    public static function tableHeight(array $table, array $page, float $leading = 1.0): float
    {
        $columns = $table['columns'] ?? [];
        if ($columns === []) {
            return 0.0;
        }
        $mm = 72 / 25.4;
        $margins = $page['margins_mm'] ?? [];
        $content = ((float) ($page['width_mm'] ?? 210) - (float) ($margins['left'] ?? 14) - (float) ($margins['right'] ?? 14)) * $mm;
        $size = (float) ($table['font_pt'] ?? $page['font_pt'] ?? 10);
        $weights = array_map(fn ($c) => max(0.01, (float) ($c['width'] ?? 1)), $columns);
        $total = array_sum($weights);
        $points = array_map(fn ($w) => $w / $total * $content, $weights);
        $placed = PaperPrint::placeTable($table);
        // The Blade sizes a dotted cell from the page's font (td.dotted).
        $dotted = round((float) ($page['font_pt'] ?? 10) * 0.55, 1) * $mm + self::CELL_V_PT;

        $height = self::headerHeight($placed['header'], $points, $size, $leading);
        foreach ($placed['rows'] as $row) {
            $h = self::rowHeight($row['cells'], $points, $size, false, $leading);
            $height += ($row['kind'] ?? null) === 'dotted' ? max($h, $dotted) : $h;
        }
        if ($placed['totals'] !== null) {
            $height += self::rowHeight($placed['totals'], $points, $size, true, $leading);
        }

        return $height;
    }

    /** @param list<float> $points */
    private static function cellHeight(array $cell, array $points, float $size, bool $bold, float $leading = 1.0): float
    {
        $start = (int) ($cell['start'] ?? 0);
        $width = array_sum(array_slice($points, $start, max(1, (int) ($cell['colspan'] ?? 1))));
        $lines = self::lines(trim((string) ($cell['text'] ?? '')), $width - self::WRAP_PAD_PT, $size, $bold);

        return max(1, $lines) * self::lineHeight($size, $bold) * $leading + self::CELL_V_PT;
    }

    /**
     * The PDF's line pitch: dompdf sets lines the Blade's `line-height` times the font's own height
     * apart (DejaVu Sans: 1.28 em, so 1.6 em a line).
     */
    public static function lineHeight(float $size, bool $bold): float
    {
        $key = 'h'.($bold ? 'b' : 'r').$size;
        if (! isset(self::$widths[$key])) {
            try {
                $metrics = (self::$dompdf ??= app(Dompdf::class))->getFontMetrics();
                $font = $metrics->getFont(self::FONT, $bold ? 'bold' : 'normal');
                $height = $font === null ? null : (float) $metrics->getFontHeight($font, $size);
            } catch (Throwable) {
                $height = null;
            }
            self::$widths[$key] = $height === null ? $size * 1.6 : $height * self::LINE;
        }

        return self::$widths[$key];
    }

    /**
     * The lines a text takes in a width, as the PDF wraps it (dompdf 3.1, see BREAKS): at spaces and
     * after a hyphen or soft hyphen, never at a no-break space, and a word wider than the width at
     * any letter (`overflow-wrap: anywhere`).
     */
    public static function lines(string $text, float $width, float $size, bool $bold): int
    {
        return self::linesOfRuns([[$text, $size]], $width, $bold);
    }

    /**
     * The lines of one cell whose text prints in runs of different sizes (a name, then a smaller
     * note after it), wrapped as `lines` wraps one size. A run that starts with no space continues
     * the word before it.
     *
     * @param  list<array{0: string, 1: float}>  $runs  the text and size of each run, in order
     */
    public static function linesOfRuns(array $runs, float $width, bool $bold): int
    {
        $width = max(1.0, $width);
        $lines = 0;
        foreach (self::units($runs) as $units) {
            $lines++;
            $used = 0.0;
            foreach ($units as $unit) {
                // dompdf fits a piece with its trailing soft hyphen drawn, but a soft hyphen the
                // line does not break at takes no room.
                $w = array_sum(array_map(fn (array $piece) => self::width($piece[0], $piece[1], $bold), $unit['pieces']));
                $advance = $w - ($unit['shy'] === null ? 0.0 : self::width(self::SOFT_HYPHEN, $unit['shy'], $bold));
                $gap = $unit['space'] === null ? 0.0 : self::width(' ', $unit['space'], $bold);
                if ($used > 0 && $used + $gap + $w <= $width) {
                    $used += $gap + $advance;

                    continue;
                }
                if ($used > 0) {
                    $lines++;
                    $used = 0.0;
                }
                if ($w <= $width) {
                    $used = $advance;

                    continue;
                }
                // A word wider than the cell breaks at letters.
                foreach ($unit['pieces'] as [$piece, $size]) {
                    foreach (mb_str_split($piece) as $letter) {
                        $lw = self::width($letter, $size, $bold);
                        if ($used > 0 && $used + $lw > $width) {
                            $lines++;
                            $used = 0.0;
                        }
                        $used += $lw;
                    }
                }
                $used = max(0.0, $used - ($w - $advance));
            }
        }

        return $lines;
    }

    /**
     * The text's paragraphs (split at line breaks) as the units dompdf 3.1 breaks a line between
     * (`Dompdf\FrameReflower\Text::$_wordbreak_pattern`): a unit ends at a space, or after a run of
     * hyphens or soft hyphens, which stay with it; a no-break space (U+00A0, U+202F, U+2007) never
     * ends one. A unit is a list of [text, size] pieces (a run that starts with no space continues
     * the unit before it), with the size of the space before it (null: none, as after a hyphen)
     * and the size of its trailing soft hyphen (null: none).
     *
     * @param  list<array{0: string, 1: float}>  $runs
     * @return list<list<array{pieces: list<array{0: string, 1: float}>, space: ?float, shy: ?float}>>
     */
    private static function units(array $runs): array
    {
        $paragraphs = [[]];
        $next = 'space'; // what joins the next piece: 'join' (same unit), 'space' or 'break'
        $spaceSize = null;
        foreach ($runs as [$text, $size]) {
            $size = (float) $size;
            foreach (preg_split('/\R/u', (string) $text) ?: [''] as $k => $part) {
                if ($k > 0) {
                    $paragraphs[] = [];
                    [$next, $spaceSize] = ['space', null];
                }
                $p = array_key_last($paragraphs);
                $chunks = preg_split(self::BREAKS, (string) preg_replace(self::SPACES, ' ', $part), -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
                for ($i = 0; $i < count($chunks); $i += 2) {
                    $sep = $chunks[$i + 1] ?? null;
                    $piece = $sep === null || $sep === ' ' ? $chunks[$i] : $chunks[$i].$sep;
                    if ($piece !== '') {
                        if ($next === 'join' && $paragraphs[$p] !== []) {
                            $paragraphs[$p][array_key_last($paragraphs[$p])]['pieces'][] = [$piece, $size];
                        } else {
                            $paragraphs[$p][] = ['pieces' => [[$piece, $size]], 'space' => $next === 'space' ? $spaceSize : null, 'shy' => null];
                        }
                        $last = array_key_last($paragraphs[$p]);
                        $paragraphs[$p][$last]['shy'] = $sep !== null && str_starts_with($sep, self::SOFT_HYPHEN) ? $size : null;
                        $spaceSize = null;
                    }
                    if ($sep === null) {
                        $next = $piece === '' ? $next : 'join';
                    } elseif ($sep === ' ') {
                        [$next, $spaceSize] = ['space', $size];
                    } else {
                        $next = 'break';
                    }
                }
            }
        }

        return $paragraphs;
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

    /**
     * The widths in points when the figures fit but their header words do not: every figure keeps
     * its width and each column whose header wraps gets the same width L (or its figures', if
     * wider), L chosen so the columns fill the page; null when the header words fit or the figures
     * do not.
     *
     * @param  list<float>  $header
     * @param  list<float>  $data
     * @return list<float>|null
     */
    private static function level(array $header, array $data, float $content): ?array
    {
        $data = array_map(fn ($d) => max(self::PAD_PT, $d), $data);
        $need = array_map(fn ($h, $d) => max($h, $d), $header, $data);
        if (array_sum($need) < $content || array_sum($data) >= $content) {
            return null;
        }
        $at = fn (float $level) => array_map(fn ($d, $n) => max($d, min($n, $level)), $data, $need);
        $low = 0.0;
        $high = max($need);
        for ($i = 0; $i < 50; $i++) {
            $mid = ($low + $high) / 2;
            if (array_sum($at($mid)) > $content) {
                $high = $mid;
            } else {
                $low = $mid;
            }
        }
        $out = $at($low);
        $short = array_keys(array_filter($out, fn ($w, $i) => $w < $need[$i] - 0.01, ARRAY_FILTER_USE_BOTH));
        foreach ($short as $i) {
            $out[$i] += ($content - array_sum($out)) / count($short);
        }

        return $out;
    }

    /**
     * The width in points of the text's widest unbreakable piece, as dompdf measures a cell's least
     * width: words break at spaces and after hyphens and soft hyphens (see units()).
     */
    private static function longestWord(string $text, float $size, bool $bold): float
    {
        $widest = 0.0;
        foreach (self::units([[$text, $size]]) as $units) {
            foreach ($units as $unit) {
                $widest = max($widest, array_sum(array_map(fn (array $piece) => self::width($piece[0], $piece[1], $bold), $unit['pieces'])));
            }
        }

        return $widest;
    }

    /** The text on one line as dompdf sets it: its spaces collapsed, its soft hyphens not drawn. */
    private static function oneLine(string $text): string
    {
        return str_replace(self::SOFT_HYPHEN, '', (string) preg_replace(self::SPACES, ' ', $text));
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
