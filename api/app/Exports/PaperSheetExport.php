<?php

namespace App\Exports;

use App\Services\Export\PaperPrint;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * One report as a sheet laid out like the paper (L111), from the same paper model as the PDF and
 * the app's paper view (L109): letterhead and title, the paper's own columns, group headers as
 * merged cells, totals rows, column widths from the definition, number formats (money `#,##0`
 * with the currency code in its header), the main table's header frozen and repeated on every
 * printed page, A4 in the form's orientation. Values only: no cell is a formula (L75; every value
 * goes through TextSafeValueBinder).
 */
class PaperSheetExport implements FromArray, WithEvents, WithStrictNullComparison, WithTitle
{
    /** Sheet width in Excel character units, shared by the columns in proportion to their weights. */
    private const CHARS = ['portrait' => 100, 'landscape' => 150];

    private const MONEY_FORMAT = '#,##0';

    /** @var list<list<mixed>> */
    private array $rows = [];

    /** @var list<array{0: string, 1: array<string, mixed>}> */
    private array $styles = [];

    /** @var list<string> */
    private array $merges = [];

    /** @var array<string, string> */
    private array $formats = [];

    /** @var array<int, float> row heights in points */
    private array $heights = [];

    /** @var list<int> rows after which a page break is set */
    private array $breaks = [];

    /** @var array{0: int, 1: int}|null the main table's header rows */
    private ?array $header = null;

    private int $width;

    /** @var list<float> */
    private array $columnWidths = [];

    private ?int $conferenceId;

    public function __construct(private array $paper, private ?string $currency = null, ?int $conferenceId = null)
    {
        $this->conferenceId = $conferenceId;
        $this->layout();
    }

    public function array(): array
    {
        return $this->rows;
    }

    public function title(): string
    {
        return substr(preg_replace('/[^A-Za-z0-9_ -]/', '', (string) ($this->paper['form']['key'] ?? 'Report')) ?: 'Report', 0, 31);
    }

    public function registerEvents(): array
    {
        return [AfterSheet::class => fn (AfterSheet $event) => $this->decorate($event->sheet->getDelegate())];
    }

    // ----------------------------------------------------------------- layout

    private function layout(): void
    {
        $paper = $this->paper;
        $extras = PaperPrint::extras($paper, $this->conferenceId);
        $tables = array_values(array_filter($paper['blocks'] ?? [], fn ($b) => ($b['kind'] ?? null) === 'table'));
        $main = null;
        foreach ($tables as $t) {
            if ($main === null || count($t['columns']) > count($main['columns'])) {
                $main = $t;
            }
        }
        $this->width = max(4, $main === null ? 4 : count($main['columns']));
        $weights = $main === null ? array_fill(0, $this->width, 1.0) : array_map(fn ($c) => max(0.01, (float) ($c['width'] ?? 1)), $main['columns']);
        $total = array_sum($weights);
        $chars = self::CHARS[$paper['page']['orientation'] ?? 'portrait'] ?? 100;
        for ($i = 0; $i < $this->width; $i++) {
            $this->columnWidths[$i] = round(max(4, ($weights[$i] ?? 1) / $total * $chars), 2);
        }

        // Letterhead and title (D80).
        $this->line((string) ($paper['letterhead']['conference'] ?? ''), ['font' => ['bold' => true, 'size' => 12]], 'center');
        foreach ($paper['letterhead']['lines'] ?? [] as $line) {
            $this->line((string) $line, ['font' => ['size' => 9]], 'center');
        }
        $this->line((string) ($paper['title'] ?? ''), ['font' => ['bold' => true, 'size' => 13]], 'center');
        if (! empty($paper['subtitle'])) {
            $this->line((string) $paper['subtitle'], ['font' => ['bold' => true]], 'center');
        }
        foreach ($paper['title_block'] ?? [] as $item) {
            $this->line($item['label'].': '.($item['value'] ?? '……………………'), ['font' => ['bold' => true]]);
        }
        foreach ($extras['meta_lines'] as $line) {
            $this->line(implode('  ·  ', array_map(fn ($p) => ($p['label'] !== '' ? $p['label'].': ' : '').$p['value'], $line)), ['font' => ['size' => 9]]);
        }
        $this->blank();

        $firstTable = true;
        foreach ($paper['blocks'] ?? [] as $block) {
            match ($block['kind'] ?? null) {
                'page_break' => $this->breaks[] = count($this->rows),
                'section_title' => $this->sectionTitle($block),
                'table' => $this->table($block, $block === $main && $firstTable),
                'lines' => $this->lines($block),
                'narrative' => $this->narrative($block),
                'note' => $this->line((string) $block['text'], ['font' => ['italic' => true]], 'left', true),
                'sign_off' => $this->signOff($block),
                default => null,
            };
            if (($block['kind'] ?? null) === 'table') {
                $firstTable = false;
            }
        }

        $this->blank();
        if (! empty($paper['warnings'])) {
            $this->line(__('cuc.print.warnings', [], $paper['locale'] ?? 'en'), ['font' => ['bold' => true]]);
            foreach ($paper['warnings'] as $w) {
                $this->line('• '.$w['message'].($w['note'] ? ' — '.$w['note'] : ''), [], 'left', true);
            }
        }
        $this->line($extras['footer_line'], ['font' => ['size' => 8]], 'left', true);
        // The sheet has no QR image; the note names the address the printed QR code encodes (L132).
        if (is_string($paper['qr']['url'] ?? null)) {
            $this->line(__('cuc.print.qr_url', ['url' => $paper['qr']['url']], $paper['locale'] ?? 'en'), ['font' => ['size' => 8]], 'left', true);
        }
    }

    private function sectionTitle(array $block): void
    {
        $text = PaperPrint::sectionHeading($block);
        if (! empty($block['review_panel']) && ($label = (string) ($this->paper['letterhead']['office_use_label'] ?? '')) !== '') {
            $text .= ' '.$label;
        }
        if ($text !== '') {
            $this->blankUnlessTop();
            $this->line($text, ['font' => ['bold' => true, 'size' => ! empty($block['caption']) ? 12 : 11]]);
        }
        if (! empty($block['instructions'])) {
            $this->line((string) $block['instructions'], ['font' => ['italic' => true]], 'left', true);
        }
    }

    /** A table block: header rows with merged groups, the rows, the totals row; borders and formats. */
    private function table(array $block, bool $isMain): void
    {
        $placed = PaperPrint::placeTable($block);
        $k = count($block['columns']);
        $first = count($this->rows) + 1;

        // Header rows: one sheet row per header row; colspans and rowspans become merges.
        foreach ($placed['header'] as $r => $cells) {
            $this->rows[] = array_fill(0, $this->width, null);
        }
        foreach ($placed['header'] as $r => $cells) {
            foreach ($cells as $cell) {
                [$from, $to] = $this->span($cell['start'], $cell['colspan'], $k);
                $row = $first + $r;
                $text = (string) $cell['text'];
                if ($cell['money_column'] && $cell['colspan'] === 1 && $this->currency && ! str_contains(strtoupper($text), strtoupper($this->currency))) {
                    $text .= ' ('.$this->currency.')';
                }
                $this->rows[$row - 1][$from] = $text;
                $this->mergeRange($row, $from, $row + $cell['rowspan'] - 1, $to);
            }
        }
        $headerEnd = count($this->rows);
        if ($headerEnd >= $first) {
            $this->styles[] = [$this->range($first, 0, $headerEnd, $this->lastColumn($k)), [
                'font' => ['bold' => true],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F0F0F0']],
            ]];
            if ($isMain) {
                $this->header = [$first, $headerEnd];
            }
        }

        foreach ($placed['rows'] as $row) {
            $this->cells($row['cells'], $k, $row['kind'] === 'heading' ? ['font' => ['bold' => true]] : null);
        }
        if ($placed['totals'] !== null) {
            $this->cells($placed['totals'], $k, ['font' => ['bold' => true]]);
        }
        $last = count($this->rows);
        if ($last >= $first) {
            $this->styles[] = [$this->range($first, 0, $last, $this->lastColumn($k)), [
                'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
                'alignment' => ['vertical' => Alignment::VERTICAL_TOP, 'wrapText' => true],
            ]];
        }
    }

    /** One sheet row of placed cells: text or numbers, alignment, money format. */
    private function cells(array $cells, int $k, ?array $style): void
    {
        $values = array_fill(0, $this->width, null);
        $row = count($this->rows) + 1;
        foreach ($cells as $cell) {
            [$from, $to] = $this->span($cell['start'], $cell['colspan'], $k);
            $values[$from] = isset($cell['num']) && ($cell['kind'] ?? null) !== 'heading' ? $cell['num'] : ($cell['text'] ?? null);
            $this->mergeRange($row, $from, $row, $to);
            $align = ($cell['kind'] ?? null) === 'heading' ? 'left' : ($cell['align'] ?? 'left');
            $this->styles[] = [$this->range($row, $from, $row, $to), ['alignment' => ['horizontal' => $align]]];
            if (isset($cell['num']) && ($format = self::numberFormat($cell)) !== null) {
                $this->formats[$this->cellRef($row, $from)] = $format;
            }
        }
        $this->rows[] = $values;
        if ($style !== null) {
            $this->styles[] = [$this->range($row, 0, $row, $this->width - 1), $style];
        }
    }

    /** Label and value lines: the label over the first half of the sheet, the value over the rest. */
    private function lines(array $block): void
    {
        $split = max(1, intdiv($this->width, 2));
        foreach ($block['items'] as $item) {
            $label = ($item['no'] ? $item['no'].'. ' : '').$item['label'];
            if (! empty($item['heading'])) {
                $this->line($label, ['font' => ['bold' => true]]);

                continue;
            }
            $row = count($this->rows) + 1;
            $values = array_fill(0, $this->width, null);
            $values[0] = $label;
            $values[$split] = isset($item['num']) ? $item['num'] : ($item['value'] ?? null);
            $this->rows[] = $values;
            $this->mergeRange($row, 0, $row, $split - 1);
            $this->mergeRange($row, $split, $row, $this->width - 1);
            $this->styles[] = [$this->range($row, 0, $row, $split - 1), ['alignment' => ['wrapText' => true, 'vertical' => Alignment::VERTICAL_TOP]]];
            $this->styles[] = [$this->range($row, $split, $row, $this->width - 1), [
                'borders' => ['bottom' => ['borderStyle' => Border::BORDER_DOTTED]],
                'alignment' => ['horizontal' => isset($item['num']) ? 'right' : 'left', 'wrapText' => true, 'vertical' => Alignment::VERTICAL_TOP],
            ]];
            if (isset($item['num']) && ($format = self::numberFormat($item)) !== null) {
                $this->formats[$this->cellRef($row, $split)] = $format;
            }
        }
    }

    private function narrative(array $block): void
    {
        $this->line((string) $block['label'], ['font' => ['bold' => true]]);
        $text = (string) ($block['text'] ?? '');
        $row = count($this->rows) + 1;
        $this->line($text, ['borders' => ['bottom' => ['borderStyle' => Border::BORDER_DOTTED]]], 'left', true);
        $perLine = max(20, (int) array_sum($this->columnWidths));
        $lines = max((int) $block['lines'], (int) ceil(mb_strlen($text) / $perLine) + substr_count($text, "\n"));
        $this->heights[$row] = min(409, 15 * max(1, $lines));
    }

    private function signOff(array $block): void
    {
        $locale = $this->paper['locale'] ?? 'en';
        $third = max(1, intdiv($this->width, 3));
        foreach ($block['entries'] as $e) {
            $row = count($this->rows) + 1;
            $values = array_fill(0, $this->width, null);
            $values[0] = $e['label'];
            $values[$third] = __('cuc.print.name', [], $locale).': '.($e['name'] ? $e['name'].' ('.__('cuc.print.confirmed', [], $locale).')' : '……………………');
            $values[min($this->width - 1, 2 * $third)] = __('cuc.print.date', [], $locale).': '.(PaperPrint::dateTime($e['at']) ?? '……………');
            $this->rows[] = $values;
            $this->mergeRange($row, 0, $row, $third - 1);
            $this->mergeRange($row, $third, $row, min($this->width - 1, 2 * $third) - 1);
            $this->mergeRange($row, min($this->width - 1, 2 * $third), $row, $this->width - 1);
            $this->styles[] = [$this->range($row, 0, $row, $third - 1), ['font' => ['bold' => true]]];
        }
    }

    // ----------------------------------------------------------------- helpers

    /**
     * The number format of a numeric cell: money `#,##0`; a percent holds the percentage itself
     * (85.5 for 85.5%), so its format prints the number with its places and a literal "%".
     */
    private static function numberFormat(array $cell): ?string
    {
        if (! empty($cell['money'])) {
            return self::MONEY_FORMAT;
        }
        if (! empty($cell['percent'])) {
            $decimals = max(0, min(6, (int) ($cell['decimals'] ?? 1)));

            return '0'.($decimals > 0 ? '.'.str_repeat('0', $decimals) : '').'"%"';
        }

        return null;
    }

    /** A text line merged across the sheet. */
    private function line(string $text, array $style = [], string $align = 'left', bool $wrap = false): void
    {
        $row = count($this->rows) + 1;
        $values = array_fill(0, $this->width, null);
        $values[0] = $text;
        $this->rows[] = $values;
        $this->mergeRange($row, 0, $row, $this->width - 1);
        $this->styles[] = [$this->range($row, 0, $row, $this->width - 1), array_replace_recursive($style, [
            'alignment' => ['horizontal' => $align, 'wrapText' => $wrap, 'vertical' => Alignment::VERTICAL_TOP],
        ])];
        if ($wrap && $text !== '') {
            $perLine = max(20, (int) array_sum($this->columnWidths));
            $lines = (int) ceil(mb_strlen($text) / $perLine) + substr_count($text, "\n");
            if ($lines > 1) {
                $this->heights[$row] = min(409, 15 * $lines);
            }
        }
    }

    private function blank(): void
    {
        $this->rows[] = array_fill(0, $this->width, null);
    }

    private function blankUnlessTop(): void
    {
        $last = end($this->rows);
        if ($last !== false && array_filter($last, fn ($v) => $v !== null) !== []) {
            $this->blank();
        }
    }

    /**
     * A table with fewer columns than the sheet: its last column stretches to the sheet's edge.
     *
     * @return array{0: int, 1: int}
     */
    private function span(int $start, int $colspan, int $k): array
    {
        $end = $start + $colspan - 1;

        return [$start, $end >= $k - 1 ? $this->width - 1 : $end];
    }

    private function lastColumn(int $k): int
    {
        return $k >= 1 ? $this->width - 1 : 0;
    }

    private function mergeRange(int $row1, int $col1, int $row2, int $col2): void
    {
        if ($row1 !== $row2 || $col1 !== $col2) {
            $this->merges[] = $this->range($row1, $col1, $row2, $col2);
        }
    }

    private function range(int $row1, int $col1, int $row2, int $col2): string
    {
        return $this->cellRef($row1, $col1).':'.$this->cellRef($row2, $col2);
    }

    private function cellRef(int $row, int $col): string
    {
        return Coordinate::stringFromColumnIndex($col + 1).$row;
    }

    // ----------------------------------------------------------------- the sheet

    private function decorate(Worksheet $sheet): void
    {
        foreach ($this->columnWidths as $i => $width) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($i + 1))->setWidth($width);
        }
        foreach ($this->merges as $range) {
            $sheet->mergeCells($range);
        }
        foreach ($this->styles as [$range, $style]) {
            $sheet->getStyle($range)->applyFromArray($style);
        }
        foreach ($this->formats as $cell => $format) {
            $sheet->getStyle($cell)->getNumberFormat()->setFormatCode($format);
        }
        foreach ($this->heights as $row => $points) {
            $sheet->getRowDimension($row)->setRowHeight($points);
        }
        foreach ($this->breaks as $row) {
            if ($row > 0) {
                $sheet->setBreak('A'.$row, Worksheet::BREAK_ROW);
            }
        }

        $page = $this->paper['page'] ?? [];
        $setup = $sheet->getPageSetup();
        $setup->setPaperSize(PageSetup::PAPERSIZE_A4);
        $setup->setOrientation(($page['orientation'] ?? 'portrait') === 'landscape' ? PageSetup::ORIENTATION_LANDSCAPE : PageSetup::ORIENTATION_PORTRAIT);
        $setup->setFitToWidth(1);
        $setup->setFitToHeight(0);
        $margins = $page['margins_mm'] ?? [];
        $sheet->getPageMargins()
            ->setTop(($margins['top'] ?? 18) / 25.4)
            ->setRight(($margins['right'] ?? 14) / 25.4)
            ->setBottom(($margins['bottom'] ?? 18) / 25.4)
            ->setLeft(($margins['left'] ?? 14) / 25.4);
        if ($this->header !== null) {
            $setup->setRowsToRepeatAtTopByStartAndEnd($this->header[0], $this->header[1]);
            $sheet->freezePane('A'.($this->header[1] + 1));
        }
    }
}
