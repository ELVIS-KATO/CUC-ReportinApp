<?php

use App\Http\Controllers\Api\V1\ExportController;
use App\Models\Form;
use App\Models\Period;
use App\Models\Submission;
use App\Models\SubmissionRevision;
use App\Models\User;
use App\Services\Export\ColumnFit;
use App\Services\Export\PaperData;
use App\Services\Export\PaperPrint;
use App\Services\Export\SheetFit;
use App\Support\CurrentConference;
use Barryvdh\DomPDF\Facade\Pdf;
use Dompdf\Canvas;
use Dompdf\Frame;
use Dompdf\FrameReflower\Text;
use Spatie\Permission\PermissionRegistrar;

/*
 * A table's header never takes a page for itself (R1, D44, L129): the President's monthly grid on
 * its v1 definition (16 columns, every 2026 church monthly report) prints its header with the first
 * churches on page 1 or 2, never alone, and never over the footer. A table whose figures do not fit
 * across the page, or whose header is taller than a third of it, prints smaller, down to the least
 * size (D44); a header that still cannot share a page with its first rows prints once and the rows
 * flow.
 *
 * One sheet per church, as on the paper (D9, D44): each church of the stewardship report prints on
 * one page, smaller when that keeps it there (SheetFit), and a sign-off never starts a page alone.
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
 * The PDF's text frames: text, page, left edge and vertical extent, with the page height.
 *
 * @return array{height: float, pages: int, frames: list<array{text: string, page: int, left: float, top: float, bottom: float}>}
 */
function ppPdf(array $model, ?Closure $html = null): array
{
    $frames = [];
    // $html may change the rendered page first (a test that shows a rule is needed).
    $pdf = ppIn(fn () => $html === null ? ExportController::pdfOf($model)
        : Pdf::loadHTML($html(view('reports.submission', $model)->render()))->setPaper('a4', $model['page']['orientation']));
    $dompdf = $pdf->getDomPDF();
    $dompdf->setCallbacks([['event' => 'end_frame', 'f' => function (Frame $frame, Canvas $canvas) use (&$frames) {
        if ($frame->get_node()->nodeName !== '#text' || trim((string) $frame->get_node()->nodeValue) === '') {
            return;
        }
        $y = (float) $frame->get_position('y');
        $frames[] = ['text' => trim((string) $frame->get_node()->nodeValue), 'page' => $canvas->get_page_number(),
            'left' => (float) $frame->get_position('x'), 'top' => $y, 'bottom' => $y + (float) $frame->get_margin_height()];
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

/**
 * A sent stewardship report of Q3 2026 for Makerere with one filled block per church, as the demo
 * data fills it (DemoDataSeeder's long answers), sent by $sender.
 */
function ppStewardship(array $churches, User $sender, ?string $challenges = null): Submission
{
    return ppIn(function () use ($churches, $sender, $challenges) {
        $district = test()->district('Makerere');
        $period = Period::query()->where('cycle', 'quarterly')->where('year', 2026)->where('number', 3)->firstOrFail();
        $form = Form::query()->where('key', 'stewardship_q')->firstOrFail();
        $long = 'The department carried out its planned activities for the period. Visits were made to the churches, members were encouraged, and the work is progressing well despite limited resources.';
        $months = fn (int $a, int $b, int $c) => ['m1' => $a, 'm2' => $b, 'm3' => $c];
        $answers = ['church' => []];
        foreach (array_values($churches) as $i => $name) {
            $answers['church']['c'.($i + 1)] = [
                '_church_id' => 940001 + $i, '_church_name' => $name,
                'head' => ['total_membership' => 240 + $i, 'tithe_participants' => 120, 'tithe_pct' => 50, 'offering_participants' => 180, 'offering_pct' => 75],
                'tithes' => ['tithe_returned' => $months(12_500_000, 13_200_000, 11_900_000), 'offering_given' => $months(2_500_000, 2_600_000, 2_400_000),
                    '_totals' => $months(15_000_000, 15_800_000, 14_300_000)],
                'activities' => collect(['wop', 'wop_attendance', 'seminars', 'seminars_attendance', 'visits', 'commitments', 'standing_orders', 'app_letters', 'sabbath'])
                    ->mapWithKeys(fn ($k) => [$k => $months(3, 14, 125)])->all(),
                'questions' => ['strategic_plan' => true, 'challenges' => $i === 0 && $challenges !== null ? $challenges : $long, 'remedies' => $long],
                'sign' => ['declaration' => true],
            ];
        }
        $submission = Submission::query()->create([
            'form_id' => $form->id, 'form_version_id' => ($form->versionForPeriod($period) ?? $form->currentVersion)->id,
            'period_id' => $period->id, 'subject_type' => 'district', 'district_id' => $district->id, 'zone_id' => $district->zone_id,
            'status' => 'submitted', 'answers' => $answers, 'reference_no' => 'PP-ST-'.count($churches),
            'submitted_at' => now(), 'submitted_by' => $sender->id,
        ]);
        SubmissionRevision::create([
            'conference_id' => $submission->conference_id, 'submission_id' => $submission->id, 'version' => 1,
            'snapshot' => ['answers' => $answers, 'status' => 'submitted', 'warnings' => [], 'warning_notes' => []],
            'action' => 'submit', 'actor_id' => $sender->id,
        ]);

        return $submission->fresh();
    });
}

test('the stewardship report prints one sheet per church, each with its declaration and sign-off (D9, D44)', function () {
    $pastor = $this->makeUser('district_pastor', $this->district('Makerere'));
    $churches = ['Kasubi', 'Nateete', 'Mengo Hill Central Seventh-day Adventist Church', 'Kawempe'];
    $model = ppIn(fn () => PaperData::build(ppStewardship($churches, $pastor), $this->makeUser('president')));

    // Every block of a church sheet prints at a readable size (D44).
    $sheets = collect($model['blocks'])->filter(fn ($b) => ($b['block'] ?? null) !== null)->groupBy('block');
    expect($sheets)->toHaveCount(4);
    foreach ($sheets as $blocks) {
        foreach ($blocks as $block) {
            expect((float) ($block['font_pt'] ?? $model['page']['font_pt']))->toBeGreaterThanOrEqual((float) ColumnFit::MIN_PT);
        }
    }

    $pdf = ppPdf($model);
    $frames = collect($pdf['frames']);
    $footerTop = $pdf['height'] - $model['page']['margins_mm']['bottom'] * 72 / 25.4;
    $pages = fn (string $text) => $frames->filter(fn ($f) => mb_strtolower($f['text']) === mb_strtolower($text))->pluck('page')->values()->all();

    // Before: each church took two pages, its sign-off alone on the second (L119 images, defect 4).
    expect($pdf['pages'])->toBe(count($churches))
        ->and($pages('Kasubi'))->toBe([1])
        ->and($pages('Nateete'))->toBe([2])
        ->and($pages('Kawempe'))->toBe([4])
        ->and($pages('Total Membership:'))->toBe([1, 2, 3, 4])
        ->and($pages('I certify this report is accurate:'))->toBe([1, 2, 3, 4])
        ->and($pages('District Leader'))->toBe([1, 2, 3, 4])
        ->and($pages('Local church Treasurer'))->toBe([1, 2, 3, 4])
        // The pastor who sent it signs every sheet (L133).
        ->and($frames->filter(fn ($f) => $f['text'] === $pastor->name)->pluck('page')->values()->all())->toBe([1, 2, 3, 4])
        ->and($frames->filter(fn ($f) => ! str_starts_with($f['text'], 'Generated') && ! str_starts_with($f['text'], 'http') && $f['bottom'] > $footerTop + 0.5)->pluck('text')->all())->toBe([]);
});

test('a church sheet that cannot fit one page prints at the form\'s size; the others still fit theirs (D44)', function () {
    $pastor = $this->makeUser('district_pastor', $this->district('Makerere'));
    $essay = trim(str_repeat('The members are scattered over a wide area and many of them walk long distances to church. ', 60));
    $model = ppIn(fn () => PaperData::build(ppStewardship(['Kasubi', 'Nateete'], $pastor, $essay), $this->makeUser('president')));
    $sheets = collect($model['blocks'])->filter(fn ($b) => ($b['block'] ?? null) !== null)->groupBy('block');

    expect($sheets['c1']->filter(fn ($b) => $b['kind'] !== 'table')->pluck('font_pt')->filter()->all())->toBe([])
        ->and($sheets['c2']->pluck('font_pt')->unique()->count())->toBe(1)
        ->and($sheets['c2']->first()['font_pt'])->toBeLessThan((float) $model['page']['font_pt'])
        ->and($sheets['c2']->first()['line_pt'])->toBe(round(SheetFit::pitch($sheets['c2']->first()['font_pt'], false), 2));
});

test('a sign-off never starts a page alone: it moves with the line before it (D9)', function () {
    $model = ppIn(fn () => PaperData::build(ppMonthlyV1(1)->fresh(), $this->makeUser('president')));
    $signOff = ['kind' => 'sign_off', 'section' => 'sign', 'block' => null, 'entries' => [
        ['role' => 'pastor', 'label' => 'District Leader', 'name' => null, 'at' => null],
        ['role' => 'treasurer', 'label' => 'Local church Treasurer', 'name' => null, 'at' => null],
    ]];
    $title = ['kind' => 'section_title', 'section' => 'items', 'block' => null, 'caption' => false, 'letter' => null, 'title' => 'Items',
        'instructions' => null, 'page_break_before' => false, 'keep_together' => false, 'review_panel' => false];
    // The sign-off's first line is on another page than the last item before it.
    $orphans = fn (array $pdf, int $last) => collect($pdf['frames'])->firstWhere('text', 'District Leader')['page']
        !== collect($pdf['frames'])->firstWhere('text', "Item line {$last}:")['page'];

    $withoutRule = 0;
    // A landscape page: a range of counts puts the end of page 1 before, inside and after the sign-off.
    foreach (range(10, 26) as $count) {
        $items = array_map(fn ($i) => ['no' => null, 'label' => "Item line {$i}", 'value' => (string) $i, 'heading' => false], range(1, $count));
        $model['blocks'] = [$title, ['kind' => 'lines', 'section' => 'items', 'block' => null, 'items' => $items], $signOff];
        $with = ppPdf($model);
        expect($orphans($with, $count))->toBeFalse("{$count} items: the sign-off starts a page alone");
        $without = ppPdf($model, fn (string $html) => str_replace('table.sign { page-break-before: avoid; page-break-inside: avoid; }', '', $html));
        $withoutRule += $orphans($without, $count) ? 1 : 0;
    }
    // Without the rule some count leaves the sign-off alone at the top of a page.
    expect($withoutRule)->toBeGreaterThan(0);
});

test('a grid row label the definition gives no width takes the room the figures leave, so it prints on one line', function () {
    $page = PaperData::page(['print' => ['orientation' => 'portrait']]);
    $columns = [['key' => '_label', 'label' => '', 'width' => 16.4, 'grow' => true]];
    foreach (['1st Month', '2nd Month', '3rd Month'] as $i => $label) {
        $columns[] = ['key' => 'm'.($i + 1), 'label' => $label, 'width' => [21.5, 22.7, 21.3][$i]];
    }
    $row = fn (string $label) => ['kind' => 'data', 'cells' => [['text' => $label, 'colspan' => 1, 'kind' => 'label'],
        ['text' => '12,500,000', 'colspan' => 1, 'kind' => 'value'], ['text' => '3', 'colspan' => 1, 'kind' => 'value'], ['text' => '125', 'colspan' => 1, 'kind' => 'value']]];
    $table = ['kind' => 'table', 'repeat_header' => true, 'columns' => $columns,
        'header_rows' => [array_map(fn ($c) => ['text' => $c['label'], 'colspan' => 1, 'rowspan' => 1], $columns)],
        'rows' => [$row('Stewardship Sabbath conducted'), $row('App. Letters Issued (KAH)')], 'totals' => null];

    $points = function (array $fitted) use ($page) {
        $w = array_map(fn ($c) => (float) $c['width'], $fitted['columns']);

        return array_map(fn ($x) => $x / array_sum($w) * ($page['width_mm'] - 28) * 72 / 25.4, $w);
    };
    $grown = ColumnFit::fit($table, $page);
    $kept = ColumnFit::fit([...$table, 'columns' => array_map(fn ($c) => array_diff_key($c, ['grow' => 1]), $columns)], $page);

    expect(collect($grown['columns'])->contains(fn ($c) => array_key_exists('grow', $c)))->toBeFalse()
        ->and(ColumnFit::lines('Stewardship Sabbath conducted', $points($grown)[0] - 5.1, 10, false))->toBe(1)
        ->and(ColumnFit::lines('Stewardship Sabbath conducted', $points($kept)[0] - 5.1, 10, false))->toBe(2)
        // The month columns keep room for their figures and headers.
        ->and(min(array_slice($points($grown), 1)))->toBeGreaterThan(60.0);
});

/** A one-row table block with these column weights and cell texts, no header. */
function ppTable(array $weights, array $texts): array
{
    $columns = array_map(fn ($w, $i) => ['key' => "c{$i}", 'label' => '', 'width' => $w], $weights, array_keys($weights));

    return ['kind' => 'table', 'section' => 'wrap', 'block' => null, 'repeat_header' => true, 'columns' => $columns, 'header_rows' => [],
        'rows' => [['kind' => 'data', 'cells' => array_map(fn ($t) => ['text' => $t, 'colspan' => 1, 'kind' => 'label'], $texts)]], 'totals' => null];
}

/**
 * The lines of each column's cell in the PDF, from the text frames: a frame belongs to the column
 * its left edge falls in.
 *
 * @param  list<float>  $points  the column widths in points
 * @return list<list<array{text: string, page: int, left: float, top: float, bottom: float}>>
 */
function ppColumnLines(array $frames, array $points, float $left): array
{
    $edges = [];
    foreach ($points as $w) {
        $edges[] = [$left, $left += $w];
    }

    return array_map(fn (array $edge) => collect($frames)->filter(fn ($f) => $f['left'] >= $edge[0] - 0.5 && $f['left'] < $edge[1] - 0.5)
        ->sortBy('top')->values()->all(), $edges);
}

test('a hyphenated label wraps after its hyphen, as the PDF wraps it; the estimate and the column floor agree (8.3a rule 10, 8.4)', function () {
    $model = ppIn(fn () => PaperData::build(ppMonthlyV1(1)->fresh(), $this->makeUser('president'), 'en'));
    $page = $model['page'];
    $size = (float) $page['font_pt'];
    $content = ($page['width_mm'] - $page['margins_mm']['left'] - $page['margins_mm']['right']) * 72 / 25.4;
    $label = 'Number of church-based/government aided Primary schools';
    // The cells' text widths: where the old whitespace-only split counted a line too many or too few.
    $inner = [90.0, 100.0, 120.0, 160.0];
    $points = [...array_map(fn ($w) => $w + 5.1, $inner)];
    $points[] = $content - array_sum($points);
    $texts = [...array_fill(0, count($inner), $label), '1'];
    $model['blocks'] = [ppTable($points, $texts)];

    // The label's frames (the letterhead, meta line and footer print too).
    $frames = array_filter(ppPdf($model)['frames'], fn ($f) => str_contains($label, $f['text']));
    $columns = ppColumnLines($frames, $points, $page['margins_mm']['left'] * 72 / 25.4);
    foreach ($inner as $i => $w) {
        $printed = array_map(fn ($t) => str_replace(' ', '', $t), array_column($columns[$i], 'text'));
        // The frames found are the whole label, line by line.
        expect(implode('', $printed))->toBe(str_replace(' ', '', $label))
            ->and(ColumnFit::lines($label, $w, $size, false))->toBe(count($printed), "{$w} pt: the PDF prints ".json_encode(array_column($columns[$i], 'text')));
    }
    // Where "Number of church-" fits and "church-based/government" does not, the PDF breaks after the hyphen.
    expect($columns[2][0]['text'])->toBe('Number of church-');
    // The sheet estimate of the row is the PDF's: its tallest cell's lines.
    $tallest = max(array_map('count', array_slice($columns, 0, count($inner))));
    [, $estimated] = SheetFit::block($model['blocks'][0], $page, $content, $size, SheetFit::LINE, SheetFit::words('en'));
    expect($estimated)->toEqualWithDelta($tallest * SheetFit::pitch($size, false) + 3.6, 0.01);

    // The column floor is the widest piece the PDF cannot break ("based/government"), not the
    // compound word: the column fits it whole and the PDF prints it on one line.
    $metrics = app(Dompdf\Dompdf::class)->getFontMetrics();
    $font = $metrics->getFont('DejaVu Sans', 'normal');
    $piece = (float) $metrics->getTextWidth('based/government', $font, $size);
    $whole = (float) $metrics->getTextWidth('church-based/government', $font, $size);
    $table = ppTable([1, 99], ['church-based/government', '1']);
    $fitted = ColumnFit::fit($table, $page);
    $weights = array_column($fitted['columns'], 'width');
    $floor = $weights[0] / array_sum($weights) * $content;
    expect($floor)->toEqualWithDelta($piece + 7.0, 0.05)->toBeLessThan($whole);
    $model['blocks'] = [$fitted];
    $frames = array_filter(ppPdf($model)['frames'], fn ($f) => str_contains('church-based/government', $f['text']));
    $cell = ppColumnLines($frames, [$floor, $content - $floor], $page['margins_mm']['left'] * 72 / 25.4)[0];
    expect(array_column($cell, 'text'))->toBe(['church-', 'based/government']);
    [, $estimated] = SheetFit::block($fitted, $page, $content, $size, SheetFit::LINE, SheetFit::words('en'));
    expect($estimated)->toEqualWithDelta(2 * SheetFit::pitch($size, false) + 3.6, 0.01);
});

test('the PDF\'s break rule is dompdf\'s, and a no-break space or soft hyphen counts as dompdf counts it (8.3a rule 10)', function () {
    expect(ColumnFit::BREAKS)->toBe(Text::$_wordbreak_pattern)
        ->and(ColumnFit::SPACES)->toBe(Text::$_whitespace_pattern);
    $metrics = app(Dompdf\Dompdf::class)->getFontMetrics();
    $font = $metrics->getFont('DejaVu Sans', 'normal');
    $w = fn (string $t) => (float) $metrics->getTextWidth($t, $font, 10);
    // A no-break space never splits: "Shs 500,000" is one word, so the column's floor holds it whole.
    $table = ppTable([1, 99], ["Shs\u{A0}500,000", '1']);
    $page = PaperData::page(['print' => ['orientation' => 'portrait']]);
    $content = ($page['width_mm'] - $page['margins_mm']['left'] - $page['margins_mm']['right']) * 72 / 25.4;
    $weights = array_column(ColumnFit::fit($table, $page)['columns'], 'width');
    expect($weights[0] / array_sum($weights) * $content)->toEqualWithDelta($w("Shs\u{A0}500,000") + 7.0, 0.05);
    // A soft hyphen is a break point that takes no room when the line does not break there.
    expect(ColumnFit::lines("Steward\u{AD}ship", $w("Steward\u{AD}") + 1, 10, false))->toBe(2)
        ->and(ColumnFit::lines("Steward\u{AD}ship", $w('Stewardship') + 0.5, 10, false))->toBe(1);
});

test('a soft hyphen breaks in the PDF as ColumnFit counts it: the hyphen is drawn where the line breaks, and takes no room where it does not (8.3a rule 10, R5-7)', function () {
    $model = ppIn(fn () => PaperData::build(ppMonthlyV1(1)->fresh(), $this->makeUser('president'), 'en'));
    $page = $model['page'];
    $size = (float) $page['font_pt'];
    $content = ($page['width_mm'] - $page['margins_mm']['left'] - $page['margins_mm']['right']) * 72 / 25.4;
    $metrics = app(Dompdf\Dompdf::class)->getFontMetrics();
    $font = $metrics->getFont('DejaVu Sans', 'normal');
    $w = fn (string $t) => (float) $metrics->getTextWidth($t, $font, $size);
    $shy = "\u{AD}";
    // Each cell's text, its text width and the lines the PDF prints. 1: the whole word fits, its
    // soft hyphen takes no room. 2: "Steward" fits but not with its hyphen drawn, so the word
    // breaks between letters and no hyphen prints. 3: "a Steward" fits but not "a Steward-", so
    // the line breaks after "a" and "Steward-" prints whole on the next (were the hyphen not
    // counted, "a Steward-" would share a line: 2 lines, not 3).
    $cases = [
        ["Steward{$shy}ship", $w('Stewardship') + 0.5, ['Stewardship']],
        ["Steward{$shy}ship", $w("Steward{$shy}") - 0.3, ['Steward', 'ship']],
        ["a Steward{$shy}ship", $w('a Steward') + 0.3, ['a', "Steward{$shy}", 'ship']],
    ];
    expect($cases[1][1])->toBeGreaterThan($w('Steward'))
        ->and($cases[2][1])->toBeLessThan($w("a Steward{$shy}"))->toBeLessThan($w('Stewardship'));
    $points = array_map(fn (array $case) => $case[1] + 5.1, $cases);
    $points[] = $content - array_sum($points);
    $model['blocks'] = [ppTable($points, [...array_column($cases, 0), '0'])];

    $frames = array_filter(ppPdf($model)['frames'], fn ($f) => str_contains('a Stewardship', str_replace($shy, '', $f['text'])));
    $columns = ppColumnLines($frames, $points, $page['margins_mm']['left'] * 72 / 25.4);
    foreach ($cases as $i => [$text, $width, $lines]) {
        $printed = array_column($columns[$i], 'text');
        expect($printed)->toBe($lines)
            ->and(ColumnFit::lines($text, $width, $size, false))->toBe(count($printed), "{$width} pt: the PDF prints ".json_encode($printed));
    }
});

test('a negative figure keeps its minus sign on its line: the column floor is the whole figure, not the piece after the hyphen (8.4, R5-1)', function (bool $totals, string $text, float $num) {
    $model = ppIn(fn () => PaperData::build(ppMonthlyV1(1)->fresh(), $this->makeUser('president'), 'en'));
    $page = $model['page'];
    $size = (float) $page['font_pt'];
    $content = ($page['width_mm'] - $page['margins_mm']['left'] - $page['margins_mm']['right']) * 72 / 25.4;
    $figure = ['text' => $text, 'colspan' => 1, 'kind' => $totals ? 'calc' : 'value', 'num' => $num, 'money' => false];
    $table = ppTable([1, 99], ['TOTAL', 'x']);
    if ($totals) {
        $table['totals'] = ['cells' => [$figure, ['text' => '0', 'colspan' => 1, 'kind' => 'calc', 'num' => 0, 'money' => false]]];
    } else {
        $table['rows'][0]['cells'][0] = $figure;
    }
    $fitted = ColumnFit::fit($table, $page);
    $weights = array_column($fitted['columns'], 'width');
    $floor = $weights[0] / array_sum($weights) * $content;
    $metrics = app(Dompdf\Dompdf::class)->getFontMetrics();
    $font = $metrics->getFont('DejaVu Sans', $totals ? 'bold' : 'normal');
    expect($floor)->toEqualWithDelta((float) $metrics->getTextWidth($text, $font, $size) + 7.0, 0.05)
        ->and(ColumnFit::lines($text, $floor - 5.1, $size, $totals))->toBe(1);

    $model['blocks'] = [$fitted];
    $frames = array_filter(ppPdf($model)['frames'], fn ($f) => str_contains($text, $f['text']));
    $cell = ppColumnLines($frames, [$floor, $content - $floor], $page['margins_mm']['left'] * 72 / 25.4)[0];
    expect(array_column($cell, 'text'))->toBe([$text]);
})->with([
    'a negative growth' => [false, '-12.5%', -12.5],
    'a negative balance' => [false, '-1,500,000', -1500000],
    'a negative total' => [true, '-1,500,000', -1500000],
]);

test('a sign-off row is estimated with the words the print shows, in the print\'s language (R3-4)', function (string $locale, ?string $confirmed) {
    if ($confirmed !== null) {
        app('translator')->addLines(['print.confirmed' => $confirmed], $locale, 'cuc');
    }
    $model = ppIn(fn () => PaperData::build(ppMonthlyV1(1)->fresh(), $this->makeUser('president'), $locale));
    $page = $model['page'];
    $size = (float) $page['font_pt'];
    $width = ($page['width_mm'] - $page['margins_mm']['left'] - $page['margins_mm']['right']) * 72 / 25.4;
    $words = SheetFit::words($locale);
    $cell = 0.38 * $width - 6 * 0.75;

    // A name whose line fits the cell alone but wraps with the label the print really shows,
    // printed smaller (before: the estimate was one line short, images defect 6).
    $long = 'Christopher Mukasa Ssemwogerere Kiwanuka Nakimera Lubega Kawalya Ssekandi Namutebi Kizza Mulindwa';
    $name = null;
    foreach (range(4, mb_strlen($long)) as $n) {
        $try = rtrim(mb_substr($long, 0, $n));
        if (ColumnFit::lines("{$words['name']}: {$try}", $cell, $size, false) === 1
            && ColumnFit::linesOfRuns([["{$words['name']}: {$try}", $size], [" ({$words['confirmed']})", max(6, $size - 2)]], $cell, false) >= 2) {
            $name = $try;
            break;
        }
    }
    expect($name)->not->toBeNull();

    $entries = [
        ['role' => 'treasurer', 'label' => 'Local church Treasurer', 'name' => null, 'at' => null],
        ['role' => 'pastor', 'label' => 'District Leader', 'name' => $name, 'at' => '2026-10-31T09:15:00+03:00'],
    ];
    $model['blocks'] = [['kind' => 'sign_off', 'section' => 'sign', 'block' => null, 'entries' => $entries]];
    $frames = collect(ppPdf($model)['frames']);
    // The labels print at the foot of their rows: the distance between them is the second row.
    $printed = $frames->firstWhere('text', 'District Leader')['bottom'] - $frames->firstWhere('text', 'Local church Treasurer')['bottom'];
    [, $estimated] = SheetFit::block(['kind' => 'sign_off', 'entries' => [$entries[1]]], $page, $width, $size, SheetFit::LINE, $words);
    $pitch = SheetFit::pitch($size, false);

    expect($estimated)->toBeGreaterThan(2 * $pitch)
        ->and(abs($printed - $estimated))->toBeLessThan($pitch / 2, "printed {$printed} pt, estimated {$estimated} pt");
})->with([
    'English, the label the print shows' => ['en', null],
    'a translated label that wraps further' => ['lg', 'Kyakakasibwa mu nkola ya CUC ku lunaku lwe lipoota eno yaweerezebwako'],
]);
