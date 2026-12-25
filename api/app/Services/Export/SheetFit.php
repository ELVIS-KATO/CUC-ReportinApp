<?php

namespace App\Services\Export;

/**
 * One sheet per church, as on the paper (D9, D44): the blocks of one church of a `blocks` section
 * (stewardship_q) print on one page whenever they can. The PDF lays the church out at the form's
 * size; when that does not fit the page the church starts on, the church prints one point smaller
 * at a time down to ColumnFit::MIN_PT (D44 "choose the smallest readable font", as ColumnFit does
 * for a table), and at the least size with tighter lines (COMPACT_LINE): dompdf spaces lines by
 * the Blade's line-height times the font's own height (1.6 em at 1.25), more than the 1.25 em the
 * rule means, so 1.0 (1.28 em) is still a full line. A church that does not fit one page even so
 * (long answers) prints at the form's size and breaks like any other content.
 *
 * The heights are estimates with the PDF's metrics (docs/form-definition-v2.md 8.3a, ColumnFit's
 * measured font). The chosen size is written into every block of the church as `font_pt` and
 * `line_pt` (the line pitch in points), which the Blade and the app's paper view print with.
 */
final class SheetFit
{
    /** The Blade's body line-height. */
    public const LINE = 1.25;

    /** The line-height of a sheet that fits its page only with tighter lines. */
    public const COMPACT_LINE = 1.0;

    private const PX = 0.75;

    /** The blocks the Blade draws as a <table> (their margins do not collapse in dompdf). */
    private const TABLES = ['table', 'lines', 'sign_off'];

    private const MM = 72 / 25.4;

    /**
     * @param  list<array<string, mixed>>  $blocks  the model's blocks
     * @param  array<string, mixed>  $page  the model's `page`
     * @param  array{logo: bool, lines: int, title: string, subtitle: ?string, title_block: int, meta_lines: int}  $head
     *                                                                                                                    what prints above the first block on page 1
     * @param  string  $locale  the print's language: the sign-off's words are measured as the Blade prints them
     * @return list<array<string, mixed>>
     */
    public static function fit(array $blocks, array $page, array $head, string $locale = 'en'): array
    {
        $words = self::words($locale);
        $font = (float) ($page['font_pt'] ?? 10);
        $margins = $page['margins_mm'] ?? [];
        $width = ((float) ($page['width_mm'] ?? 210) - (float) ($margins['left'] ?? 14) - (float) ($margins['right'] ?? 14)) * self::MM;
        $height = ((float) ($page['height_mm'] ?? 297) - (float) ($margins['top'] ?? 18) - (float) ($margins['bottom'] ?? 18)) * self::MM;
        if ($width <= 0 || $height <= 0 || ! collect($blocks)->contains(fn ($b) => ($b['block'] ?? null) !== null)) {
            return $blocks;
        }
        $least = (float) min($font, ColumnFit::MIN_PT);
        $candidates = [];
        for ($size = $font; $size >= $least; $size--) {
            $candidates[] = [$size, self::LINE];
        }
        $candidates[] = [$least, self::COMPACT_LINE];

        $position = self::headHeight($head, $page, $width);
        $bottom = 6 * self::PX; // the bottom margin of the last thing placed (the meta line); margins collapse
        $n = count($blocks);
        for ($i = 0; $i < $n;) {
            $block = $blocks[$i];
            if (($block['kind'] ?? null) === 'page_break') {
                [$position, $bottom] = [0.0, 0.0];
                $i++;

                continue;
            }
            $key = $block['block'] ?? null;
            $end = $i + 1;
            if ($key !== null) {
                while ($end < $n && ($blocks[$end]['block'] ?? null) === $key && ($blocks[$end]['kind'] ?? null) !== 'page_break') {
                    $end++;
                }
            }
            $run = array_slice($blocks, $i, $end - $i);
            $at = fn (float $size, float $line) => self::height($run, $page, $width, $size, $line, $position > 0 ? $bottom : 0.0, $words);
            $chosen = [$font, self::LINE];
            if ($key !== null) {
                $room = $height - $position;
                foreach ($candidates as [$size, $line]) {
                    if ($at($size, $line)[0] <= $room) {
                        $chosen = [$size, $line];
                        break;
                    }
                }
                if ($chosen !== [$font, self::LINE]) {
                    foreach ($run as $j => $b) {
                        $blocks[$i + $j] = self::sized($b, $chosen[0], $chosen[1]);
                    }
                }
            }
            [$used, $bottom] = $at($chosen[0], $chosen[1]);
            $position = fmod($position + $used, $height);
            $i = $end;
        }

        return $blocks;
    }

    /** A block printed at `$size` with `$line` (a table keeps a smaller size of its own). */
    private static function sized(array $block, float $size, float $line): array
    {
        $own = ($block['kind'] ?? null) === 'table' && isset($block['font_pt']) ? min((float) $block['font_pt'], $size) : $size;

        return [...$block, 'font_pt' => $own, 'line_pt' => round(self::pitch($own, false, $line), 2)];
    }

    /** The line pitch in points at a size and line-height (ColumnFit measured it at LINE). */
    public static function pitch(float $size, bool $bold, float $line = self::LINE): float
    {
        return ColumnFit::lineHeight($size, $bold) * $line / self::LINE;
    }

    /**
     * The height of a run of blocks, margins collapsed between neighbours, and its last bottom margin.
     *
     * @param  list<array<string, mixed>>  $run
     * @return array{0: float, 1: float}
     */
    private static function height(array $run, array $page, float $width, float $size, float $line, float $before, array $words): array
    {
        $total = 0.0;
        [$previous, $previousTable] = [$before, true];
        foreach ($run as $block) {
            [$top, $content, $bottom] = self::block($block, $page, $width, $size, $line, $words);
            if ($content <= 0 && $top <= 0 && $bottom <= 0) {
                continue;
            }
            // dompdf collapses the margins of neighbouring blocks, not those of a table.
            $table = in_array($block['kind'] ?? null, self::TABLES, true);
            $total += ($table || $previousTable ? $top : max($previous, $top) - $previous) + $content + $bottom;
            [$previous, $previousTable] = [$bottom, $table];
        }

        return [$total, $previous];
    }

    /**
     * The words the Blade prints around a sign-off's names and dates, in the print's language.
     *
     * @return array{name: string, confirmed: string, date: string}
     */
    public static function words(string $locale): array
    {
        return [
            'name' => (string) __('cuc.print.name', [], $locale),
            'confirmed' => (string) __('cuc.print.confirmed', [], $locale),
            'date' => (string) __('cuc.print.date', [], $locale),
        ];
    }

    /**
     * One block's top margin, content height and bottom margin, in points (the Blade's CSS).
     *
     * @param  array{name: string, confirmed: string, date: string}  $words  see words()
     * @return array{0: float, 1: float, 2: float}
     */
    public static function block(array $block, array $page, float $width, float $size, float $line, array $words): array
    {
        $p = fn (float $s, bool $bold = false) => self::pitch($s, $bold, $line);
        $lines = fn (string $text, float $w, float $s, bool $bold = false) => max(1, ColumnFit::lines($text, $w, $s, $bold));

        switch ($block['kind'] ?? null) {
            case 'section_title':
                $heading = PaperPrint::sectionHeading($block);
                if (! empty($block['caption'])) {
                    [$top, $content, $bottom] = [9 * self::PX, $lines(mb_strtoupper($heading), $width, $size + 1, true) * $p($size + 1, true) + self::PX + 0.8, 3 * self::PX];
                } elseif (! empty($block['block'])) {
                    [$top, $content, $bottom] = [7 * self::PX, $heading === '' ? 0.0 : $lines($heading, $width, $size, true) * $p($size, true), 2 * self::PX];
                } elseif ($heading !== '') {
                    [$top, $content, $bottom] = [9 * self::PX, $lines(mb_strtoupper($heading), $width, $size + 1, true) * $p($size + 1, true), 3 * self::PX];
                } else {
                    [$top, $content, $bottom] = [0.0, 0.0, 0.0];
                }
                $instructions = (string) ($block['instructions'] ?? '');
                if ($instructions !== '') {
                    // The instructions follow the title (margin 0 above, 3 px below).
                    [$content, $bottom] = [$content + $bottom + $lines($instructions, $width, $size) * $p($size), 3 * self::PX];
                }

                return [$top, $content, $bottom];

            case 'table':
                $table = [...$block, 'font_pt' => min((float) ($block['font_pt'] ?? $size), $size)];

                return [2 * self::PX, ColumnFit::tableHeight($table, $page, $line / self::LINE), 6 * self::PX];

            case 'lines':
                $label = 0.55 * $width - 4 * self::PX;
                $value = 0.45 * $width - 4 * self::PX;
                $h = 0.0;
                foreach ($block['items'] ?? [] as $item) {
                    $no = ($item['no'] ?? null) ? $item['no'].'. ' : '';
                    if (! empty($item['heading'])) {
                        $h += $lines($no.($item['label'] ?? ''), $width, $size, true) * $p($size, true) + 7 * self::PX;

                        continue;
                    }
                    $rows = max($lines($no.PaperPrint::lineLabel((string) ($item['label'] ?? '')), $label, $size),
                        $lines((string) ($item['value'] ?? ''), $value, $size));
                    $h += $rows * $p($size) + 4 * self::PX + 0.7;
                }

                return [self::PX, $h, 5 * self::PX];

            case 'narrative':
                $chars = max(30, (int) ($width / self::MM / ($size * 0.19)));
                $text = $block['text'] ?? null;
                $used = $text === null ? 0 : max(1, (int) ceil(mb_strlen((string) $text) / $chars) + substr_count((string) $text, "\n"));
                $left = max(0, (int) ($block['lines'] ?? 0) - $used);
                $h = $lines((string) ($block['label'] ?? ''), $width, $size, true) * $p($size, true)
                    + ($text === null ? 0.0 : $used * $p($size) + 4 * self::PX + 0.4)
                    + $left * (round($size * 0.6, 1) * self::MM + 0.7);

                return [3 * self::PX, $h, 6 * self::PX];

            case 'note':
                return [3 * self::PX, $lines((string) ($block['text'] ?? ''), $width, $size) * $p($size), 5 * self::PX];

            case 'sign_off':
                $h = 0.0;
                // The Blade's three cells: the bold label; "Name: <name> (Confirmed in the app)", the
                // last part printed smaller; "Date: <date>". Dotted spaces stand for what is not known.
                $small = max(6, $size - 2);
                foreach ($block['entries'] ?? [] as $entry) {
                    $named = ($entry['name'] ?? null) !== null && $entry['name'] !== '';
                    $name = [[$words['name'].': '.($named ? $entry['name'] : str_repeat('.', 24)), $size]];
                    if ($named) {
                        $name[] = [' ('.$words['confirmed'].')', $small];
                    }
                    $at = PaperPrint::dateTime(isset($entry['at']) ? (string) $entry['at'] : null) ?? str_repeat('.', 14);
                    $h += max($lines((string) ($entry['label'] ?? ''), 0.34 * $width - 6 * self::PX, $size, true),
                        max(1, ColumnFit::linesOfRuns($name, 0.38 * $width - 6 * self::PX, false)),
                        $lines($words['date'].': '.$at, 0.28 * $width - 6 * self::PX, $size)) * $p($size) + 6 * self::PX;
                }

                return [6 * self::PX, $h, 8 * self::PX];
        }

        return [0.0, 0.0, 0.0];
    }

    /** The letterhead, title, title block and meta line above the first block of page 1. */
    private static function headHeight(array $head, array $page, float $width): float
    {
        $font = (float) ($page['font_pt'] ?? 10);
        $small = max(6, $font - 2);
        $titles = self::pitch($font, true) + (int) $head['lines'] * self::pitch($small, false);
        $h = max($head['logo'] ? 14 * self::MM : 0.0, $titles) + 4 * self::PX + 1.4 + 6 * self::PX;
        $h += 3 * self::PX + max(1, ColumnFit::lines(mb_strtoupper($head['title']), $width, $font + 3, true)) * self::pitch($font + 3, true) + self::PX;
        if (($head['subtitle'] ?? null) !== null && $head['subtitle'] !== '') {
            $h += self::pitch($font, true) + 3 * self::PX;
        }
        if ($head['title_block'] > 0) {
            $h += 3 * self::PX + (int) ceil($head['title_block'] / 3) * (self::pitch($font, false) + 2 * self::PX) + 4 * self::PX;
        }

        return $h + 2 * self::PX + (int) $head['meta_lines'] * self::pitch($small, false) + 6 * self::PX;
    }
}
