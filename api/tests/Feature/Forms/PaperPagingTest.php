<?php

use App\Http\Controllers\Api\V1\ExportController;
use App\Models\Form;
use App\Models\Period;
use App\Models\Submission;
use App\Services\Export\ColumnFit;
use App\Services\Export\PaperData;
use App\Services\Export\PaperPrint;
use App\Support\CurrentConference;
use Dompdf\Canvas;
use Dompdf\Frame;
use Spatie\Permission\PermissionRegistrar;

/*
 * A table's header never takes a page for itself (R1, D44, L129): the President's monthly grid on
 * its v1 definition (16 columns, every 2026 church monthly report) prints its header with the first
 * churches on page 1 or 2, never alone, and never over the footer. A table whose figures do not fit
 * across the page, or whose header is taller than a third of it, prints smaller, down to the least
 * size (D44); a header that still cannot share a page with its first rows prints once and the rows
 * flow.
 */

function ppIn(callable $fn): mixed
{
    $registrar = app(PermissionRegistrar::class);
    $previous = $registrar->getPermissionsTeamId();
    $id = test()->cuc()->id;
    $registrar->setPermissionsTeamId($id);
    try {
        return app(CurrentConference::class)->within($id, $fn);
    } finally {
        $registrar->setPermissionsTeamId($previous);
    }
}

/**
 * The PDF's text frames: text, page and vertical extent, with the page height.
 *
 * @return array{height: float, pages: int, frames: list<array{text: string, page: int, top: float, bottom: float}>}
 */
function ppPdf(array $model): array
{
    $frames = [];
    $pdf = ppIn(fn () => ExportController::pdfOf($model));
    $dompdf = $pdf->getDomPDF();
    $dompdf->setCallbacks([['event' => 'end_frame', 'f' => function (Frame $frame, Canvas $canvas) use (&$frames) {
        if ($frame->get_node()->nodeName !== '#text' || trim((string) $frame->get_node()->nodeValue) === '') {
            return;
        }
        $y = (float) $frame->get_position('y');
        $frames[] = ['text' => trim((string) $frame->get_node()->nodeValue), 'page' => $canvas->get_page_number(),
            'top' => $y, 'bottom' => $y + (float) $frame->get_margin_height()];
    }]]);
    $pdf->output();

    return ['height' => (float) $dompdf->getCanvas()->get_height(), 'pages' => $dompdf->getCanvas()->get_page_count(), 'frames' => $frames];
}

/** A sent church_monthly report of October 2026 (v1) for Makerere with $count churches, every column filled. */
function ppMonthlyV1(int $count): Submission
{
    return ppIn(function () use ($count) {
        $district = test()->district('Makerere');
        $period = Period::query()->where('cycle', 'monthly')->where('year', 2026)->where('number', 10)->firstOrFail();
        $form = Form::query()->where('key', 'church_monthly')->firstOrFail();
        $version = $form->versionForPeriod($period);
        expect((int) $version->version)->toBe(1);
        $rows = [];
        foreach ($version->definition['sections'] as $section) {
            if (($section['layout'] ?? null) !== 'church_table') {
                continue;
            }
            $totals = [];
            for ($i = 1; $i <= $count; $i++) {
                $row = ['_church_id' => 910000 + $i, '_church_name' => "Namulonge {$i}"];
                foreach ($section['columns'] as $c => $column) {
                    // Like the sent 2026 reports (#5): money in millions, counts, and the two report
                    // counts the calculator left at 0.
                    $row[$column['key']] = match (true) {
                        ($column['type'] ?? null) === 'currency' => 8_000_000 + $i * 130_000,
                        in_array($column['key'], ['stats_reports', 'dept_reports'], true) => 0,
                        default => 120 + $c + $i,
                    };
                    $totals[$column['key']] = ($totals[$column['key']] ?? 0) + $row[$column['key']];
                }
                $rows["c{$i}"] = $row;
            }
            $rows['_totals'] = $totals;
            $answers[$section['key']] = $rows;
        }

        return Submission::query()->create([
            'form_id' => $form->id, 'form_version_id' => $version->id, 'period_id' => $period->id, 'subject_type' => 'district',
            'district_id' => $district->id, 'zone_id' => $district->zone_id, 'status' => 'submitted', 'answers' => $answers ?? [],
            'reference_no' => 'PP-CM-V1', 'submitted_at' => now(),
        ]);
    });
}

test('the v1 President\'s monthly grid prints its header with the first churches, never alone and never over the footer (R1)', function () {
    $model = ppIn(fn () => PaperData::build(ppMonthlyV1(40)->fresh(), $this->makeUser('president')));
    $table = collect($model['blocks'])->firstWhere('kind', 'table');
    // 16 columns and the church name: the figures do not fit at 10 pt, so the table prints at the
    // least readable size (D44), its header repeating on every page.
    expect($table['columns'])->toHaveCount(17)
        ->and($table['font_pt'])->toBe((float) ColumnFit::MIN_PT)
        ->and($table['repeat_header'])->toBeTrue();

    $pdf = ppPdf($model);
    $footerTop = $pdf['height'] - $model['page']['margins_mm']['bottom'] * 72 / 25.4;
    $frames = collect($pdf['frames']);
    $rows = $frames->filter(fn ($f) => str_starts_with($f['text'], 'Namulonge'));
    // The group header "Returners and small groups" is a line of every printed header.
    $header = $frames->filter(fn ($f) => str_starts_with($f['text'], 'Returners'));

    expect($rows->min('page'))->toBeLessThanOrEqual(2, 'the first church row')
        ->and($header->pluck('page')->unique()->diff($rows->pluck('page')->unique())->all())->toBe([], 'a page that holds only the header')
        // Nothing of the body runs into the footer band.
        ->and($frames->filter(fn ($f) => ! str_starts_with($f['text'], 'Generated') && $f['bottom'] > $footerTop + 0.5)->pluck('text')->all())->toBe([])
        // All 40 churches print, each once.
        ->and($rows->pluck('page')->unique()->count())->toBeGreaterThan(1)
        ->and($rows->count())->toBe(40)
        // Before the fix: 7 pages, page 1 the title only, page 2 blank, the rows from page 4.
        ->and($pdf['pages'])->toBeLessThanOrEqual(5);
});

test('a table whose header is taller than a third of the page prints smaller; a header that cannot share a page with its first rows prints once (R1)', function () {
    $page = PaperData::page(['print' => ['orientation' => 'landscape']]);
    $columns = [['key' => '_label', 'label' => 'Church', 'width' => 2]];
    $headerCells = [['text' => 'Church', 'colspan' => 1, 'rowspan' => 1]];
    for ($i = 1; $i <= 16; $i++) {
        $columns[] = ['key' => "c{$i}", 'label' => "Column {$i}", 'width' => 1];
        $headerCells[] = ['text' => str_repeat("Number of congregations uploaded on the Church locator by October {$i} ", 2), 'colspan' => 1, 'rowspan' => 1];
    }
    $row = ['kind' => 'data', 'cells' => array_map(fn ($c) => ['text' => $c['key'] === '_label' ? 'Kasubi' : '1,749', 'colspan' => 1, 'kind' => 'value'], $columns)];
    $table = ['kind' => 'table', 'repeat_header' => true, 'columns' => $columns, 'header_rows' => [$headerCells], 'rows' => array_fill(0, 5, $row), 'totals' => null];

    $fitted = ColumnFit::fit($table, $page);
    $mm = 72 / 25.4;
    $content = ($page['height_mm'] - $page['margins_mm']['top'] - $page['margins_mm']['bottom']) * $mm;
    $widths = array_map(fn ($c) => $c['width'], $fitted['columns']);
    $points = array_map(fn ($w) => $w / array_sum($widths) * ($page['width_mm'] - $page['margins_mm']['left'] - $page['margins_mm']['right']) * $mm, $widths);
    $placed = PaperPrint::placeTable($fitted);
    // At 10 pt the header is taller than a third of the page; at the least size it repeats with its rows.
    expect($fitted['font_pt'])->toBe((float) ColumnFit::MIN_PT)
        ->and(ColumnFit::headerHeight($placed['header'], $points, 10))->toBeGreaterThan($content / 3)
        ->and($fitted['repeat_header'])->toBeTrue();

    // Ten times the words: even at the least size the header and three rows overflow a page, so
    // the header prints once and the rows flow.
    $table['header_rows'][0] = array_map(fn ($c) => [...$c, 'text' => str_repeat($c['text'].' ', 10)], $headerCells);
    $huge = ColumnFit::fit($table, $page);
    expect($huge['repeat_header'])->toBeFalse()->and($huge['font_pt'])->toBe((float) ColumnFit::MIN_PT);
    $model = ppIn(fn () => PaperData::build(ppMonthlyV1(1)->fresh(), $this->makeUser('president')));
    $model['blocks'] = [$huge];
    $html = ppIn(fn () => view('reports.submission', $model)->render());
    expect($html)->toContain('<thead class="once">')->toContain('<table class="grid" style="font-size: 8pt">');

    // A short header keeps the form's size and repeats.
    $table['header_rows'][0] = array_map(fn ($c) => [...$c, 'text' => 'Tithe'], $headerCells);
    $short = ColumnFit::fit($table, $page);
    expect($short)->not->toHaveKey('font_pt')->and($short['repeat_header'])->toBeTrue();
});
