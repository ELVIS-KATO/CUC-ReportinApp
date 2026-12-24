<?php

use App\Exports\PaperSheetExport;
use App\Exports\SubmissionXlsxExport;
use App\Http\Controllers\Api\V1\ExportController;
use App\Models\AuditLog;
use App\Models\Form;
use App\Models\FormVersion;
use App\Models\Period;
use App\Models\Submission;
use App\Models\SubmissionRevision;
use App\Models\User;
use App\Services\Export\PaperData;
use App\Services\SubmissionService;
use App\Support\CurrentConference;
use Dompdf\Canvas;
use Dompdf\Frame;
use Illuminate\Support\Facades\Auth;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/*
 * Stage B3 (L109, L111, D3, D9, D30, D53): one paper model for every output. Each layout prints in
 * the paper's own columns; the PDF repeats table headers on every page and has no generic signature
 * block; the Excel sheet is laid out like the paper with values only.
 */

const PM_LATE = '/\b(late|on[ _-]?time)\b/i';

/** Runs $fn inside the CUC tenant with the permission team set, as a request does. */
function pmIn(callable $fn): mixed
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

function pmHeaders(User $user): array
{
    Auth::forgetGuards();

    return test()->tokenHeaders($user);
}

function pmPeriod(string $cycle, int $year, int $number): Period
{
    return pmIn(fn () => Period::query()->where('cycle', $cycle)->where('year', $year)->where('number', $number)->firstOrFail());
}

/** Every typed input of the definition filled: numbers 7, money 125000, text and ticks (like a real fill). */
function pmAnswers(Submission $submission): array
{
    $answers = $submission->answers ?? [];
    foreach ($submission->formVersion->definition['sections'] as $section) {
        foreach ([...($section['fields'] ?? []), ...($section['rows'] ?? [])] as $field) {
            if (! isset($field['key']) || ! empty($field['calc']) || ! empty($field['read_only'])) {
                continue;
            }
            $value = match ($field['type'] ?? 'integer') {
                'integer' => 7,
                'currency' => 125000,
                'yes_no', 'declaration' => true,
                'text' => 'PM-'.strtoupper($field['key']),
                'long_text' => 'PM remark for '.$field['key'],
                default => null,
            };
            if ($value !== null) {
                $answers[$section['key']][$field['key']] = $value;
            }
        }
    }

    return $answers;
}

/** A district_monthly report for October 2026, filled and sent through the service. */
function pmSentMonthly(User $pastor): Submission
{
    return pmIn(function () use ($pastor) {
        $form = Form::query()->where('key', 'district_monthly')->firstOrFail();
        $draft = SubmissionService::draft($pastor, $form, pmPeriod('monthly', 2026, 10));
        $answers = pmAnswers($draft);
        $answers['e']['e_submitted'] = 0;
        $answers['k'] = [['challenge' => 'Roads', 'action_taken' => 'Wrote to the council', 'support_required' => 'A vehicle']];
        SubmissionService::saveDraft($draft, $answers, [], $pastor);
        $warnings = collect(SubmissionService::preview($draft->fresh())['violations'])->where('severity', 'warning')->pluck('id')->all();

        return SubmissionService::submit($draft->fresh(), $pastor, $warnings);
    });
}

/** A report stored directly with the given answers (no checks), for layouts that need many rows. */
function pmStored(string $formKey, Period $period, int $districtId, array $answers, string $status = 'submitted'): Submission
{
    return pmIn(function () use ($formKey, $period, $districtId, $answers, $status) {
        $form = Form::query()->where('key', $formKey)->firstOrFail();
        $version = $form->versionForPeriod($period) ?? $form->currentVersion;

        return Submission::query()->create([
            'form_id' => $form->id, 'form_version_id' => $version->id, 'period_id' => $period->id,
            'subject_type' => 'district', 'district_id' => $districtId,
            'zone_id' => test()->district('Makerere')->zone_id, 'status' => $status, 'answers' => $answers,
            'reference_no' => $status === 'draft' ? null : 'PM-'.$formKey.'-'.$period->id, 'submitted_at' => $status === 'draft' ? null : now(),
        ]);
    });
}

function pmModel(Submission $submission, ?User $viewer = null): array
{
    return pmIn(fn () => PaperData::build($submission->fresh(), $viewer));
}

/** @return list<array<string, mixed>> */
function pmBlocks(array $model, string $kind, ?string $section = null): array
{
    return array_values(array_filter($model['blocks'], fn ($b) => $b['kind'] === $kind && ($section === null || ($b['section'] ?? null) === $section)));
}

function pmTexts(array $row): array
{
    return array_map(fn ($c) => $c['text'], $row['cells']);
}

/** Church rows of a church table, as the register would start them. */
function pmChurchRows(int $count, callable $values): array
{
    $rows = [];
    for ($i = 1; $i <= $count; $i++) {
        $rows["c{$i}"] = ['_church_id' => 900000 + $i, '_church_name' => "Paper Church {$i}", ...$values($i)];
    }

    return $rows;
}

// ---------------------------------------------------------------- the model, layout by layout

test('a sent monthly report prints in the paper\'s own columns, with the sign-off and the footer', function () {
    $pastor = $this->makeUser('district_pastor', $this->district('Makerere'));
    $sent = pmSentMonthly($pastor);
    $model = pmModel($sent, $this->makeUser('president'));

    // Page, title block and meta (D44, L107).
    expect($model['model'])->toBe(1)
        ->and($model['form']['key'])->toBe('district_monthly')
        ->and($model['page'])->toMatchArray(['size' => 'A4', 'orientation' => 'portrait', 'font_pt' => 10, 'width_mm' => 210, 'height_mm' => 297])
        ->and($model['page']['margins_mm'])->toBe(['top' => 18, 'right' => 14, 'bottom' => 18, 'left' => 14])
        ->and($model['title_block'][0]['label'])->toBe('REPORTING MONTH / YEAR')
        ->and($model['title_block'][0]['value'])->toBe($sent->period->label)
        ->and($model['title_block'][1]['value'])->toBe(now()->setTimezone('Africa/Kampala')->format('d/m/Y'))
        ->and($model['meta']['submitted_by'])->toBe($pastor->name);

    // Section B: "No. | Activity | Number/Details" exactly as the definition names its columns.
    $b = pmBlocks($model, 'table', 'b')[0];
    expect(array_column($b['columns'], 'key'))->toBe(['_no', '_label', 'value'])
        ->and(array_column($b['header_rows'][0], 'text'))->toBe(['No.', 'Activity', 'Number/Details'])
        ->and(pmTexts($b['rows'][0]))->toBe(['1', 'Churches visited during the month', '7'])
        ->and($b['repeat_header'])->toBeTrue()
        ->and($b['columns'][0]['align'])->toBe('center');
    $titleB = collect(pmBlocks($model, 'section_title'))->firstWhere('section', 'b');
    expect($titleB['letter'])->toBe('B')->and($titleB['title'])->toBe('PASTORAL MINISTRY AND CHURCH VISITATION');

    // Money prints #,##0 and carries the number for Excel.
    $money = collect(pmBlocks($model, 'table', 'e')[0]['rows'])->first(fn ($r) => ($r['cells'][2]['money'] ?? false));
    expect($money['cells'][2])->toMatchArray(['kind' => 'value', 'text' => '125,000', 'num' => 125000, 'money' => true]);

    // A: unnumbered fields are label and value lines; an empty answer is a dotted line (null).
    $a = pmBlocks($model, 'lines', 'a')[0];
    expect(collect($a['items'])->pluck('label'))->toContain('Number of Organized Churches');

    // J: a narrative with the paper's ruled lines; K: the typed row then dotted rows up to printed_rows.
    $j = pmBlocks($model, 'narrative', 'j')[0];
    expect($j['label'])->toBe('Key achievements during the month')->and($j['text'])->toBe('PM remark for j_achievements')->and($j['lines'])->toBe(6);
    $k = pmBlocks($model, 'table', 'k')[0];
    expect(array_column($k['columns'], 'key'))->toBe(['_no', 'challenge', 'action_taken', 'support_required'])
        ->and(pmTexts($k['rows'][0]))->toBe(['1', 'Roads', 'Wrote to the council', 'A vehicle'])
        ->and($k['rows'])->toHaveCount(4)
        ->and($k['rows'][1]['kind'])->toBe('dotted')
        ->and(pmTexts($k['rows'][3]))->toBe(['4', null, null, null]);

    // N: the certification is a note; the sign-off prints who confirmed in the app and when (D3).
    expect(pmBlocks($model, 'note', 'n')[0]['text'])->toStartWith('I certify that the information provided');
    $signOff = pmBlocks($model, 'sign_off', 'n_sign_off')[0];
    expect($signOff['entries'])->toHaveCount(1)
        ->and($signOff['entries'][0])->toMatchArray(['role' => 'submitter', 'label' => 'DISTRICT LEADER (PASTOR)', 'name' => $pastor->name])
        ->and($signOff['entries'][0]['at'])->toStartWith(now()->setTimezone('Africa/Kampala')->format('Y-m-d'));

    // Footer: reference, version, verify code; never late or on time (D53).
    $revision = pmIn(fn () => SubmissionRevision::query()->where('submission_id', $sent->id)->where('action', 'submit')->firstOrFail());
    expect($model['footer']['reference_no'])->toBe($sent->reference_no)
        ->and($model['footer']['version'])->toBe($revision->version)
        ->and($model['footer']['verify'])->toBe(['code' => $revision->verify_token, 'path' => '/v/'.$revision->verify_token])
        ->and($revision->verify_token)->toMatch('/^[A-Za-z0-9]{32}$/')
        ->and($model['footer']['edited'])->toBeNull()
        ->and($model['submission'])->toMatchArray(['status' => 'submitted', 'revision' => $revision->version, 'latest_revision' => $revision->version])
        ->and(json_encode($model))->not->toMatch(PM_LATE);
});

test('grids print group headers, the row label, numbered church rows and the totals row', function () {
    $this->onDate(TestCase::BEFORE_2027);
    $district = $this->district('Makerere');
    $q1 = pmPeriod('quarterly', 2027, 1);
    $president = $this->makeUser('president');

    // church_monthly (the President's report): No. | Church Name | grouped columns, totals.
    $report = pmStored('church_monthly', $q1, $district->id, ['stats' => [
        ...pmChurchRows(2, fn ($i) => ['memberships' => 10 * $i, 'tithe_ytd' => 1500000 * $i]),
        '_totals' => ['memberships' => 30, 'tithe_ytd' => 4500000],
    ]]);
    $table = pmBlocks(pmModel($report, $president), 'table', 'stats')[0];
    [$top, $bottom] = $table['header_rows'];
    expect(array_slice(array_column($table['columns'], 'key'), 0, 3))->toBe(['_no', '_label', 'memberships'])
        ->and($top[0])->toBe(['text' => 'No.', 'colspan' => 1, 'rowspan' => 2])
        ->and($top[1])->toBe(['text' => 'Church Name', 'colspan' => 1, 'rowspan' => 2])
        ->and($top[2])->toBe(['text' => 'Membership', 'colspan' => 2, 'rowspan' => 1])
        ->and($bottom[0]['text'])->toBe('Membership at the beginning of the quarter')
        ->and(array_slice(pmTexts($table['rows'][1]), 0, 3))->toBe(['2', 'Paper Church 2', '20'])
        ->and($table['totals']['cells'][0])->toMatchArray(['kind' => 'heading', 'colspan' => 2])
        ->and($table['totals']['cells'][1])->toMatchArray(['kind' => 'calc', 'text' => '30'])
        ->and($table['totals']['cells'][3])->toMatchArray(['text' => '4,500,000', 'money' => true])
        ->and(collect($table['columns'])->firstWhere('key', 'tithe_ytd')['money'])->toBeTrue()
        ->and(json_encode($table))->not->toContain('{qs}');

    // A matrix (Youth quarterly A): its row labels and the totals row.
    $youth = pmStored('youth_q', $q1, $district->id, ['a_membership' => ['adventurer' => ['male' => 3, 'female' => 4, 'total' => 7], '_totals' => ['male' => 3, 'female' => 4, 'total' => 7]]]);
    $matrix = pmBlocks(pmModel($youth, $president), 'table', 'a_membership')[0];
    expect(array_column($matrix['columns'], 'key'))->toBe(['_label', 'male', 'female', 'total'])
        ->and(pmTexts($matrix['rows'][0]))->toBe(['Adventurer', '3', '4', '7'])
        ->and($matrix['rows'][0]['cells'][3]['kind'])->toBe('calc')
        ->and(pmTexts($matrix['rows'][1]))->toBe(['Pathfinder', null, null, null])
        ->and($matrix['totals']['cells'][0]['text'])->toBe('Total');
});

test('field sections number their items in a table, repeating tables keep the paper rows, blocks print per church', function () {
    $district = $this->district('Makerere');
    $president = $this->makeUser('president');
    $half = pmIn(fn () => Period::query()->where('cycle', 'biannual')->where('starts_on', '<=', now())->orderByDesc('starts_on')->firstOrFail());
    $quarter = pmIn(fn () => Period::query()->where('cycle', 'quarterly')->where('starts_on', '<=', now())->orderByDesc('starts_on')->firstOrFail());

    // Development: lettered items as No. | Item | Value; the seminars table numbered with 10 paper rows.
    $development = pmModel(pmStored('development_h', $half, $district->id, ['org' => ['organised' => 4]]), $president);
    $org = pmBlocks($development, 'table', 'org')[0];
    expect(array_column($org['columns'], 'key'))->toBe(['_no', '_label', 'value'])
        ->and(array_column($org['header_rows'][0], 'text'))->toBe(['No.', 'Item', 'Value']);
    $seminars = pmBlocks($development, 'table', 'seminars')[0];
    expect($seminars['rows'])->toHaveCount(10)
        ->and(collect($seminars['rows'])->pluck('kind')->unique()->all())->toBe(['dotted'])
        ->and(pmTexts($seminars['rows'][9])[0])->toBe('10');

    // Digital media: no No. column (row_numbers false), group headers over their columns, 20 rows, a totals row.
    $media = pmModel(pmStored('digital_media_q', $quarter, $district->id, ['media' => [['organisation' => 'District channel', 'yt_followers' => 120]]]), $president);
    $table = pmBlocks($media, 'table', 'media')[0];
    expect($table['columns'][0]['key'])->toBe('organisation')
        ->and($table['rows'])->toHaveCount(20)
        ->and(pmTexts($table['rows'][0])[0])->toBe('District channel')
        ->and($table['header_rows'])->toHaveCount(2)
        ->and(collect($table['header_rows'][0])->firstWhere('colspan', 2)['text'])->toStartWith('YOUTUBE')
        ->and($table['totals']['cells'][1]['text'])->toBe('120');

    // Personal ministries: the two columns of items side by side.
    $pm = pmModel(pmStored('personal_ministries_q', $quarter, $district->id, ['items' => ['i1' => 2, 'i16' => 5]]), $president);
    $items = pmBlocks($pm, 'table', 'items')[0];
    expect($items['columns'])->toHaveCount(6)
        ->and($items['header_rows'])->toBe([])
        ->and(pmTexts($items['rows'][0]))->toBe(['1', 'Public Evangelism (Efforts) Conducted', '2', '16', 'Churches that participated this quarter', '5']);

    // Stewardship: one block per church, each on its own sheet as the paper is per church.
    $steward = pmModel(pmStored('stewardship_q', $quarter, $district->id, ['church' => [
        'c1' => ['_church_id' => 1, '_church_name' => 'Kasubi', 'head' => ['total_membership' => 50]],
        'c2' => ['_church_id' => 2, '_church_name' => 'Nateete', 'head' => ['total_membership' => 40]],
    ]]), $president);
    $captions = collect(pmBlocks($steward, 'section_title'))->where('caption', true);
    expect($captions->pluck('title')->all())->toBe(['Kasubi', 'Nateete'])
        ->and(collect($steward['blocks'])->where('kind', 'page_break'))->toHaveCount(1)
        ->and(collect(pmBlocks($steward, 'table'))->where('block', 'c2')->where('section', 'tithes'))->toHaveCount(1);

    // Church land: the office-use sections carry review_panel; an empty receiver prints dotted.
    $land = pmModel(pmStored('land_q', $quarter, $district->id, []), $president);
    $receiver = pmBlocks($land, 'sign_off', 'g_sign_off')[0]['entries'][0];
    expect($receiver)->toMatchArray(['role' => 'receiver', 'name' => null, 'at' => null])
        ->and(collect(pmBlocks($land, 'section_title'))->firstWhere('section', 'g')['review_panel'])->toBeTrue();
});

test('every published form gives a paper model, a PDF without the generic signature block and a sheet without formulas', function () {
    $officer = $this->makeUser('executive_secretary');
    $district = $this->district('Makerere');

    foreach (pmIn(fn () => Form::query()->whereNotNull('current_version_id')->get()) as $form) {
        $period = pmIn(fn () => Period::query()->where('cycle', $form->currentVersion->cycle)->where('starts_on', '<=', now())->orderByDesc('starts_on')->first()
            ?? Period::query()->where('cycle', $form->currentVersion->cycle)->orderBy('starts_on')->firstOrFail());
        $submission = pmStored($form->key, $period, $district->id, []);
        $submission->forceFill(['form_version_id' => $form->current_version_id])->save();
        $model = pmModel($submission, $officer);
        $html = pmIn(fn () => view('reports.submission', $model)->render());
        $pdf = pmIn(fn () => ExportController::pdfOf($model)->output());

        expect($model['blocks'])->not->toBeEmpty("{$form->key} has no blocks")
            ->and($html)->not->toContain('Signature of person reporting')->not->toContain('Official stamp')
            ->and(strip_tags($html))->not->toMatch(PM_LATE)
            ->and(str_starts_with($pdf, '%PDF'))->toBeTrue()
            ->and(strlen($pdf))->toBeGreaterThan(2000, "{$form->key} pdf too small");

        $path = tempnam(sys_get_temp_dir(), 'pm').'.xlsx';
        file_put_contents($path, pmIn(fn () => Excel::raw(new SubmissionXlsxExport($submission->fresh(), $officer), ExcelFormat::XLSX)));
        $sheet = IOFactory::load($path)->getActiveSheet();
        foreach ($sheet->getCellCollection()->getCoordinates() as $coordinate) {
            expect($sheet->getCell($coordinate)->isFormula())->toBeFalse("{$form->key} {$coordinate} is a formula");
        }
        expect($sheet->getPageSetup()->getPaperSize())->toBe(PageSetup::PAPERSIZE_A4)
            ->and($sheet->getPageSetup()->getOrientation())->toBe($model['page']['orientation']);
        @unlink($path);
    }
})->group('slow');

// ---------------------------------------------------------------- the PDF

test('a long church table splits across pages with its header repeated on every page', function () {
    $district = $this->district('Makerere');
    $quarter = pmIn(fn () => Period::query()->where('cycle', 'quarterly')->where('starts_on', '<=', now())->orderByDesc('starts_on')->firstOrFail());
    $report = pmStored('secretary_stats_q', $quarter, $district->id, ['stats' => pmChurchRows(90, fn ($i) => ['3c' => $i, '4a' => 1])]);
    $model = pmModel($report, $this->makeUser('president'));

    $headerPages = [];
    $rowPages = [];
    $pdf = pmIn(fn () => ExportController::pdfOf($model));
    $dompdf = $pdf->getDomPDF();
    $dompdf->setCallbacks([['event' => 'end_frame', 'f' => function (Frame $frame, Canvas $canvas) use (&$headerPages, &$rowPages) {
        $node = $frame->get_node();
        if ($node->nodeName !== '#text') {
            return;
        }
        $text = trim((string) $node->nodeValue);
        // dompdf splits a wrapped cell into one text frame per line: the paper's narrow name
        // column (weight 6.7 of 160) wraps "Paper Church 12" and the headers word by word.
        if (str_starts_with($text, 'Beginning')) {
            $headerPages[$canvas->get_page_number()] = true;
        }
        if (str_starts_with($text, 'Paper')) {
            $rowPages[$canvas->get_page_number()] = true;
        }
    }]]);
    $output = $pdf->output();
    $pages = $dompdf->getCanvas()->get_page_count();

    expect(str_starts_with($output, '%PDF'))->toBeTrue()
        ->and($pages)->toBeGreaterThan(1)
        ->and(count($rowPages))->toBeGreaterThan(1)
        ->and(array_keys($headerPages))->toEqualCanonicalizing(array_keys($rowPages));
});

test('the PDF reads its page from print: landscape, the form\'s font and margins, the verify link in the footer', function () {
    $pastor = $this->makeUser('district_pastor', $this->district('Makerere'));
    $sent = pmSentMonthly($pastor);
    $model = pmModel($sent, $this->makeUser('president'));
    $html = pmIn(fn () => view('reports.submission', $model)->render());
    $code = $model['footer']['verify']['code'];

    expect($html)->toContain('size: A4 portrait')
        ->toContain('margin: 18mm 14mm 18mm 14mm')
        ->toContain('font-size: 10pt')
        ->toContain('display: table-header-group')
        ->toContain('Verify at '.config('app.frontend_url').'/verify/'.$code)
        ->toContain('— reference '.$sent->reference_no.', version '.$model['footer']['version'])
        ->not->toContain('Signature of person reporting');

    $quarter = pmIn(fn () => Period::query()->where('cycle', 'quarterly')->where('starts_on', '<=', now())->orderByDesc('starts_on')->firstOrFail());
    $stats = pmModel(pmStored('secretary_stats_q', $quarter, $this->district('Makerere')->id, []), $this->makeUser('president'));
    expect(pmIn(fn () => view('reports.submission', $stats)->render()))->toContain('size: A4 landscape')->toContain('margin: 10mm 10mm 18mm 10mm')->toContain('font-size: 8pt');
});

// ---------------------------------------------------------------- Excel (L111)

test('the sheet is laid out like the paper: merged group headers, totals, frozen and repeated header, values only', function () {
    $this->onDate(TestCase::BEFORE_2027);
    $district = $this->district('Makerere');
    $q1 = pmPeriod('quarterly', 2027, 1);
    $report = pmStored('church_monthly', $q1, $district->id, ['stats' => [
        ...pmChurchRows(3, fn ($i) => ['memberships' => 10 * $i, 'tithe_ytd' => 1500000 * $i, 'congregations_locator' => 1]),
        'c4' => ['_church_id' => 900004, '_church_name' => '=HYPERLINK("http://x")', 'memberships' => 1],
        '_totals' => ['memberships' => 61, 'tithe_ytd' => 9000000],
    ]]);
    $model = pmModel($report, $this->makeUser('president'));
    $path = tempnam(sys_get_temp_dir(), 'pm').'.xlsx';
    file_put_contents($path, pmIn(fn () => Excel::raw(new PaperSheetExport($model, 'UGX', $this->cuc()->id), ExcelFormat::XLSX)));
    $sheet = IOFactory::load($path)->getActiveSheet();
    @unlink($path);

    $find = function (string $text) use ($sheet): ?string {
        foreach ($sheet->getCellCollection()->getCoordinates() as $c) {
            if ((string) $sheet->getCell($c)->getValue() === $text) {
                return $c;
            }
        }

        return null;
    };
    $group = $find('Membership');
    $tithe = $find('Tithe performance of the quarter (UGX)');
    $church = $find('Paper Church 2');
    $evil = $find('=HYPERLINK("http://x")');
    expect($group)->not->toBeNull()->and($tithe)->not->toBeNull()->and($church)->not->toBeNull()->and($evil)->not->toBeNull();

    $groupRow = (int) preg_replace('/\D/', '', $group);
    expect(collect($sheet->getMergeCells())->keys()->contains(fn ($range) => str_starts_with($range, $group.':')))->toBeTrue()
        ->and($sheet->getFreezePane())->toBe('A'.($groupRow + 2))
        ->and($sheet->getPageSetup()->getRowsToRepeatAtTop())->toBe([$groupRow, $groupRow + 1])
        ->and($sheet->getPageSetup()->getOrientation())->toBe(PageSetup::ORIENTATION_LANDSCAPE)
        ->and($sheet->getPageSetup()->getPaperSize())->toBe(PageSetup::PAPERSIZE_A4)
        ->and($sheet->getPageSetup()->getFitToWidth())->toBe(1);

    // The money cell under the tithe column is a number with the money format; the "formula" stays text.
    $titheColumn = preg_replace('/\d/', '', $tithe);
    $churchRow = (int) preg_replace('/\D/', '', $church);
    $cell = $sheet->getCell($titheColumn.$churchRow);
    expect($cell->getValue())->toEqual(3000000)
        ->and($cell->getStyle()->getNumberFormat()->getFormatCode())->toBe('#,##0')
        ->and($sheet->getCell($evil)->isFormula())->toBeFalse()
        ->and($sheet->getCell($evil)->getDataType())->toBe('s');
    foreach ($sheet->getCellCollection()->getCoordinates() as $coordinate) {
        expect($sheet->getCell($coordinate)->isFormula())->toBeFalse();
    }
    // The totals row: its label and the summed money.
    $totals = $find('Total');
    expect($totals)->not->toBeNull()
        ->and($sheet->getCell($titheColumn.preg_replace('/\D/', '', $totals))->getValue())->toEqual(9000000);
});

// ---------------------------------------------------------------- GET /submissions/{id}/paper

/** Re-point a submission at a copy of its definition with a test-only giving section `gv`. */
function pmWithGiving(Submission $submission): Submission
{
    return pmIn(function () use ($submission) {
        $definition = $submission->formVersion->definition;
        $definition['sections'][] = [
            'key' => 'gv', 'title' => ['en' => 'Members giving'], 'layout' => 'fields', 'personal_data' => 'giving',
            'fields' => [['key' => 'gv1', 'type' => 'integer', 'label' => ['en' => 'Amount']]],
        ];
        $version = FormVersion::query()->create([
            'form_id' => $submission->form_id,
            'version' => (int) FormVersion::query()->where('form_id', $submission->form_id)->max('version') + 1,
            'definition' => $definition, 'checksum' => hash('sha256', json_encode($definition)),
            'cycle' => $submission->formVersion->cycle, 'subject_level' => $submission->formVersion->subject_level,
        ]);
        $submission->forceFill(['form_version_id' => $version->id])->save();

        return $submission->fresh();
    });
}

test('the paper endpoint follows the view rules, renders old revisions and audits giving reads', function () {
    $pastor = $this->makeUser('district_pastor', $this->district('Makerere'));
    $sent = pmSentMonthly($pastor);
    $officer = $this->makeUser('president');
    $outsider = $this->makeUser('district_pastor', $this->district('Wakiso'));

    $paper = $this->getJson("/api/v1/submissions/{$sent->id}/paper", pmHeaders($officer))->assertOk()->json('paper');
    expect($paper['model'])->toBe(1)
        ->and($paper['form']['key'])->toBe('district_monthly')
        ->and($paper['footer']['reference_no'])->toBe($sent->reference_no)
        ->and($paper)->toBe(pmModel($sent, $officer));
    $this->getJson("/api/v1/submissions/{$sent->id}/paper", pmHeaders($outsider))->assertForbidden();
    $this->getJson("/api/v1/submissions/{$sent->id}/paper?locale=fr", pmHeaders($officer))->assertStatus(422);
    $this->getJson("/api/v1/submissions/{$sent->id}/paper?revision=99", pmHeaders($officer))->assertNotFound()->assertJsonPath('error.code', 'not_found');

    // An edit after sending: the current paper shows it and the Edited badge; revision 1 shows what was sent.
    $this->postJson("/api/v1/submissions/{$sent->id}/edits", ['answers' => ['b' => ['b1' => 9]], 'changed_paths' => ['b.b1']], pmHeaders($pastor))->assertOk();
    $current = $this->getJson("/api/v1/submissions/{$sent->id}/paper", pmHeaders($officer))->assertOk()->json('paper');
    $first = $this->getJson("/api/v1/submissions/{$sent->id}/paper?revision={$paper['submission']['revision']}", pmHeaders($officer))->assertOk()->json('paper');
    $b1 = fn (array $p) => collect($p['blocks'])->where('kind', 'table')->firstWhere('section', 'b')['rows'][0]['cells'][2]['text'];
    expect($b1($current))->toBe('9')
        ->and($current['footer']['edited']['count'])->toBe(1)
        ->and($current['submission']['revision'])->toBe($current['submission']['latest_revision'])
        ->and($current['footer']['verify']['code'])->not->toBe($paper['footer']['verify']['code'])
        ->and($b1($first))->toBe('7')
        ->and($first['footer']['edited'])->toBeNull()
        ->and($first['submission']['latest_revision'])->toBe($current['submission']['revision'])
        ->and($first['footer']['verify'])->toBe($paper['footer']['verify']);

    // A draft: the filler previews it; no reference, no version, no verify code.
    $draft = pmIn(fn () => SubmissionService::draft($pastor, Form::query()->where('key', 'district_monthly')->firstOrFail(), pmPeriod('monthly', 2026, 9)));
    $preview = $this->getJson("/api/v1/submissions/{$draft->id}/paper", pmHeaders($pastor))->assertOk()->json('paper');
    expect($preview['submission'])->toMatchArray(['status' => 'draft', 'revision' => null, 'latest_revision' => null])
        ->and($preview['footer'])->toMatchArray(['reference_no' => null, 'version' => null, 'verify' => null])
        ->and($preview['meta']['submitted_at'])->toBeNull();

    // D2: a paper that carries giving is audited once, context "paper".
    $giving = pmWithGiving($sent->fresh());
    $before = AuditLog::withoutGlobalScope('conference')->where('action', 'giving.view')->where('subject_id', (string) $giving->id)->where('meta->context', 'paper')->count();
    $this->getJson("/api/v1/submissions/{$giving->id}/paper", pmHeaders($officer))->assertOk();
    expect(AuditLog::withoutGlobalScope('conference')->where('action', 'giving.view')->where('subject_id', (string) $giving->id)->where('meta->context', 'paper')->count())->toBe($before + 1);
});
