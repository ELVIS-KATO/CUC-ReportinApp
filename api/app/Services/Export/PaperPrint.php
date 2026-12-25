<?php

namespace App\Services\Export;

use App\Services\Translations\Terms;
use App\Support\ConferenceClock;
use App\Support\CurrentConference;
use App\Support\Settings\Settings;
use Carbon\CarbonImmutable;

/**
 * What the PDF and the Excel sheet need besides the paper model itself (L109, L111): the logo file,
 * the level names, the verify link and its QR image, the cell placement and widths of each table,
 * and the wording of the meta line and footer. Everything here is derived from the model, so the
 * two files and the app's paper view stay the same report.
 */
final class PaperPrint
{
    /** A section with more rows than this is let to break across pages even when it asks to keep together. */
    private const KEEP_TOGETHER_ROWS = 25;

    /** The side of the QR code in the PDF footer, in mm (L132): about 0.35 mm a module for a verify link. */
    public const QR_MM = 14;

    /** A table's header (or a section title) stays on the page with at least this many first rows (D44). */
    public const LEAD_ROWS = 3;

    /** @return array<string, mixed> */
    public static function extras(array $paper, ?int $conferenceId = null): array
    {
        $conferenceId ??= app(CurrentConference::class)->id() ?? Settings::instance()->homeConferenceId();
        $locale = (string) ($paper['locale'] ?? 'en');
        $term = fn (string $key) => $conferenceId ? Terms::get($conferenceId, $key, $locale) : ucfirst(explode('.', $key)[1] ?? $key);
        $levels = [
            'zone' => $term('level.zone.one'),
            'station' => $term('level.station.one'),
            'district' => $term('level.district.one'),
            'church' => $term('level.church.one'),
        ];
        $code = $paper['footer']['verify']['code'] ?? null;
        $verifyUrl = $paper['qr']['url'] ?? (is_string($code) && $code !== '' ? PaperData::verifyUrl($code) : null);
        $svg = $paper['qr']['svg'] ?? null;

        return [
            'logo_path' => $conferenceId ? Letterhead::logo($conferenceId) : null,
            'level_names' => $levels,
            'subject_label' => match ($paper['meta']['subject_level'] ?? null) {
                'zone' => $levels['zone'].'/'.$levels['station'],
                'church' => $levels['church'],
                'district' => $levels['district'],
                default => null,
            },
            'verify_url' => $verifyUrl,
            // The model's SVG as an image dompdf draws (its SVG support renders the paths, L132).
            'qr' => is_string($svg) && $svg !== '' ? 'data:image/svg+xml;base64,'.base64_encode($svg) : null,
            'meta_lines' => self::metaLines($paper, $levels, $locale, $conferenceId),
            'footer_line' => self::footerLine($paper, $verifyUrl, $locale, $conferenceId),
            'groups' => self::groups($paper['blocks'] ?? []),
        ];
    }

    /**
     * Cells of a table block placed on its column grid: each header, data and totals cell gets its
     * first column, its span and its width in percent of the table (the column weights, L107).
     *
     * @return array{header: list<list<array<string, mixed>>>, rows: list<array<string, mixed>>, totals: ?list<array<string, mixed>>, widths: list<float>}
     */
    public static function placeTable(array $table): array
    {
        $columns = $table['columns'] ?? [];
        $weights = array_map(fn ($c) => max(0.01, (float) ($c['width'] ?? 1)), $columns);
        $total = array_sum($weights) ?: 1;
        $widths = array_map(fn ($w) => round($w / $total * 100, 3), $weights);
        $n = count($columns);

        $place = function (array $cells, array &$occupied, int $r) use ($n, $widths, $columns): array {
            $out = [];
            $col = 0;
            foreach ($cells as $cell) {
                while (isset($occupied[$r][$col])) {
                    $col++;
                }
                $span = max(1, min((int) ($cell['colspan'] ?? 1), max(1, $n - $col)));
                $rowspan = max(1, (int) ($cell['rowspan'] ?? 1));
                for ($rr = $r; $rr < $r + $rowspan; $rr++) {
                    for ($cc = $col; $cc < $col + $span; $cc++) {
                        $occupied[$rr][$cc] = true;
                    }
                }
                $out[] = [...$cell, 'start' => $col, 'colspan' => $span, 'rowspan' => $rowspan,
                    'width' => round(array_sum(array_slice($widths, $col, $span)), 3),
                    'align' => $columns[$col]['align'] ?? 'left',
                    'money_column' => (bool) ($columns[$col]['money'] ?? false)];
                $col += $span;
            }

            return $out;
        };

        $occupied = [];
        $header = [];
        foreach ($table['header_rows'] ?? [] as $r => $cells) {
            $header[] = $place($cells, $occupied, $r);
        }
        $rows = [];
        foreach ($table['rows'] ?? [] as $row) {
            $none = [];
            $rows[] = ['kind' => $row['kind'], 'cells' => $place($row['cells'] ?? [], $none, 0)];
        }
        $totals = null;
        if (is_array($table['totals'] ?? null)) {
            $none = [];
            $totals = $place($table['totals']['cells'] ?? [], $none, 0);
        }

        return ['header' => $header, 'rows' => $rows, 'totals' => $totals, 'widths' => $widths];
    }

    /**
     * The inline style of a block that prints at its own size (`font_pt`, and `line_pt` the line
     * pitch, from ColumnFit or SheetFit), `$plus` points larger for a heading; '' at the form's size.
     */
    public static function blockStyle(array $block, float $plus = 0): string
    {
        if (! isset($block['font_pt'])) {
            return '';
        }
        $size = (float) $block['font_pt'];
        $css = 'font-size: '.($size + $plus).'pt';
        if (isset($block['line_pt'])) {
            // The CSS line-height that spaces lines line_pt apart: dompdf multiplies it by the
            // font's own height (ColumnFit::lineHeight is that height times SheetFit::LINE).
            $css .= '; line-height: '.round((float) $block['line_pt'] / (ColumnFit::lineHeight($size, false) / SheetFit::LINE), 3);
        }

        return $css;
    }

    /** A line item's label with its colon, unless the paper's wording already ends in ':' or '.'. */
    public static function lineLabel(string $label): string
    {
        $trimmed = rtrim($label);
        if ($trimmed === '' || str_ends_with($trimmed, ':') || str_ends_with($trimmed, '.')) {
            return $trimmed;
        }

        return $trimmed.':';
    }

    /** "A. TITLE" as the paper prints it. */
    public static function sectionHeading(array $block): string
    {
        $letter = $block['letter'] ?? null;
        $title = (string) ($block['title'] ?? '');
        if (! is_string($letter) || $letter === '') {
            return $title;
        }

        return $title === '' ? $letter.'.' : $letter.'. '.$title;
    }

    /** A time of the model (ISO 8601) as printed: d/m/Y H:i, conference time. */
    public static function dateTime(?string $iso, ?int $conferenceId = null): ?string
    {
        if ($iso === null || $iso === '') {
            return null;
        }
        $at = CarbonImmutable::parse($iso);

        return ($conferenceId ? $at->setTimezone(ConferenceClock::timezone($conferenceId)) : $at)->format('d/m/Y H:i');
    }

    /** A date of the model (ISO 8601) as printed: d/m/Y. */
    public static function date(?string $iso, ?int $conferenceId = null): ?string
    {
        $text = self::dateTime($iso, $conferenceId);

        return $text === null ? null : substr($text, 0, 10);
    }

    /**
     * The meta line under the title block: period, subject, reference; who sent it and when, and
     * the date received. Never a late or on-time mark (D53).
     *
     * @return list<list<array{label: string, value: string}>>
     */
    private static function metaLines(array $paper, array $levels, string $locale, ?int $conferenceId): array
    {
        $meta = $paper['meta'] ?? [];
        $subjectLabel = match ($meta['subject_level'] ?? null) {
            'zone' => $levels['zone'].'/'.$levels['station'],
            'church' => $levels['church'],
            'district' => $levels['district'],
            default => null,
        };
        $first = [['label' => __('cuc.print.period', [], $locale), 'value' => (string) ($meta['period'] ?? '')]];
        if ($subjectLabel !== null) {
            $first[] = ['label' => $subjectLabel, 'value' => (string) ($meta['subject'] ?? '')];
        } elseif (($meta['subject'] ?? '') !== '') {
            $first[] = ['label' => '', 'value' => (string) $meta['subject']];
        }
        $first[] = ['label' => __('cuc.print.reference', [], $locale), 'value' => $paper['footer']['reference_no'] ?? '—'];

        $submitted = self::dateTime($meta['submitted_at'] ?? null, $conferenceId);
        $second = [];
        if (($paper['submission']['status'] ?? null) !== 'assembled') {
            $second[] = ['label' => __('cuc.print.submitted', [], $locale),
                'value' => $submitted === null ? (($paper['submission']['status'] ?? null) === 'draft' ? __('cuc.print.draft', [], $locale) : '—')
                    : $submitted.(! empty($meta['submitted_by']) ? ' '.__('cuc.print.by', ['name' => $meta['submitted_by']], $locale) : '')];
            $second[] = ['label' => __('cuc.print.received', [], $locale), 'value' => self::dateTime($meta['received_at'] ?? null, $conferenceId) ?? '—'];
        }

        return array_values(array_filter([$first, $second]));
    }

    /** The footer: configured wording, reference, version, verify link and the Edited badge (D50). */
    private static function footerLine(array $paper, ?string $verifyUrl, string $locale, ?int $conferenceId): string
    {
        $footer = $paper['footer'] ?? [];
        $reference = $footer['reference_no'] ?? null;
        $text = trim((string) ($footer['text'] ?? ''));
        $line = ($text !== '' ? $text.' — '.mb_strtolower(__('cuc.print.reference', [], $locale)) : __('cuc.print.reference', [], $locale))
            .' '.($reference ?? '—');
        if (isset($footer['version'])) {
            $line .= ', '.__('cuc.print.version', ['n' => $footer['version']], $locale);
        }
        $line .= '.';
        if ($verifyUrl !== null) {
            $line .= ' '.__('cuc.print.verify_at', ['url' => $verifyUrl], $locale).'.';
        }
        if (! empty($footer['edited'])) {
            $edited = $footer['edited'];
            $line .= ' '.__('cuc.print.edited', ['count' => $edited['count'], 'at' => self::dateTime($edited['at'] ?? null, $conferenceId) ?? '—'], $locale)
                .(! empty($edited['by']) ? ' '.__('cuc.print.by', ['name' => $edited['by']], $locale) : '').'.';
        }

        return $line;
    }

    /**
     * The blocks in print groups: a group starts at each section title and holds that section's
     * blocks; `keep_together` asks the PDF not to split it when it is short enough to fit a page.
     * A group that is only a sign-off (with its title) stays with the group before it (`with_prev`):
     * a sign-off never starts a page alone.
     *
     * @return list<array{keep: bool, with_prev: bool, blocks: list<array<string, mixed>>}>
     */
    private static function groups(array $blocks): array
    {
        $groups = [];
        $current = null;
        foreach ($blocks as $block) {
            $kind = $block['kind'] ?? null;
            if ($kind === 'page_break') {
                if ($current !== null) {
                    $groups[] = $current;
                    $current = null;
                }
                $groups[] = ['keep' => false, 'with_prev' => false, 'blocks' => [$block]];

                continue;
            }
            if ($kind === 'section_title' || $current === null) {
                if ($current !== null) {
                    $groups[] = $current;
                }
                $current = ['keep' => $kind === 'section_title' && ! empty($block['keep_together']), 'with_prev' => false, 'blocks' => []];
            }
            $current['blocks'][] = $block;
        }
        if ($current !== null) {
            $groups[] = $current;
        }

        foreach ($groups as &$group) {
            $rows = 0;
            foreach ($group['blocks'] as $block) {
                $rows += count($block['rows'] ?? $block['items'] ?? []) + (int) ($block['lines'] ?? 0);
            }
            $group['keep'] = $group['keep'] && $rows <= self::KEEP_TOGETHER_ROWS;
            $kinds = array_values(array_diff(array_column($group['blocks'], 'kind'), ['section_title']));
            $group['with_prev'] = $kinds === ['sign_off'];
        }

        return $groups;
    }
}
