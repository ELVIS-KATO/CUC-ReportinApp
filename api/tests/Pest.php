<?php

use App\Exports\PaperSheetExport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature');
pest()->extend(TestCase::class)->in('Unit');

/*
 * Reading the paper model (L109) in tests: the table blocks as plain rows of cell texts (a totals row
 * starts with "*totals*" and its label), the column labels, and the text of the Excel sheet.
 */

/** @return list<array<string, mixed>> the table blocks of a paper model */
function paperTables(array $model): array
{
    return array_values(array_filter($model['blocks'] ?? [], fn ($b) => ($b['kind'] ?? null) === 'table'));
}

/** @return list<list<string>> the rows of a table block as cell texts ('' for a dotted cell) */
function paperTableRows(array $model, int $index = 0): array
{
    $table = paperTables($model)[$index];
    $rows = array_map(fn ($row) => array_map(fn ($c) => (string) ($c['text'] ?? ''), $row['cells']), $table['rows']);
    if ($table['totals'] !== null) {
        $cells = array_map(fn ($c) => (string) ($c['text'] ?? ''), $table['totals']['cells']);
        $cells[0] = '*totals*'.$cells[0];
        $rows[] = $cells;
    }

    return $rows;
}

/** @return list<string> the column labels of a table block */
function paperTableColumns(array $model, int $index = 0): array
{
    return array_column(paperTables($model)[$index]['columns'], 'label');
}

/** The text of every cell of the sheet a paper model makes (L111), one line per row. */
function paperSheetText(array $model, ?string $currency = null, ?int $conferenceId = null): string
{
    $path = tempnam(sys_get_temp_dir(), 'paper').'.xlsx';
    file_put_contents($path, Excel::raw(new PaperSheetExport($model, $currency, $conferenceId), ExcelFormat::XLSX));
    $text = '';
    foreach (IOFactory::load($path)->getActiveSheet()->toArray() as $row) {
        $text .= implode('|', array_map('strval', array_filter($row, fn ($c) => $c !== null)))."\n";
    }
    @unlink($path);

    return $text;
}
