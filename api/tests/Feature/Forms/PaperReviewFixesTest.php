<?php

use App\Exports\PaperSheetExport;
use App\Forms\DefinitionValidator;
use App\Forms\FundExpansion;
use App\Http\Controllers\Api\V1\ExportController;
use App\Models\AuditLog;
use App\Models\Church;
use App\Models\ChurchLocalFund;
use App\Models\Form;
use App\Models\FormVersion;
use App\Models\Giver;
use App\Models\Period;
use App\Models\Posting;
use App\Models\Submission;
use App\Models\SubmissionRevision;
use App\Models\Translation;
use App\Models\User;
use App\Services\Export\ColumnFit;
use App\Services\Export\PaperData;
use App\Services\Export\PaperPrint;
use App\Services\FillSuggestions;
use App\Services\SubmissionService;
use App\Support\Access;
use App\Support\CurrentConference;
use Dompdf\Canvas;
use Dompdf\Frame;
use Illuminate\Support\Facades\Auth;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/*
 * Phase 4 review fixes (api-F1 to api-F6, paper-F1 to paper-F16): every published form can be
 * filled, saved, previewed, sent and printed with every column on the page; the paper model prints
 * server values of `auto` fields, percents, tick boxes, the form's own instructions and footnote,
 * and never a stored total as a row; stored versions published under the older rules still run;
 * "Fill from other reports" and verify only show what the viewer may read (D2, D27, D45, D30, D44).
 */

function rfIn(callable $fn): mixed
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

function rfHeaders(User $user): array
{
    Auth::forgetGuards();

    return test()->tokenHeaders($user);
}

/** The latest started period of a cycle. */
function rfPeriod(string $cycle): Period
{
    return rfIn(fn () => Period::query()->where('cycle', $cycle)->where('starts_on', '<=', now()->toDateString())->orderByDesc('starts_on')->firstOrFail());
}

function rfStored(string $formKey, Period $period, int $districtId, array $answers, ?int $versionId = null, string $status = 'submitted'): Submission
{
    return rfIn(function () use ($formKey, $period, $districtId, $answers, $versionId, $status) {
        $form = Form::query()->where('key', $formKey)->firstOrFail();

        return Submission::query()->create([
            'form_id' => $form->id, 'form_version_id' => $versionId ?? ($form->versionForPeriod($period) ?? $form->currentVersion)->id,
            'period_id' => $period->id, 'subject_type' => 'district', 'district_id' => $districtId,
            'zone_id' => test()->district('Makerere')->zone_id, 'status' => $status, 'answers' => $answers,
            'reference_no' => $status === 'draft' ? null : 'RF-'.$formKey.'-'.$period->id, 'submitted_at' => $status === 'draft' ? null : now(),
        ]);
    });
}

function rfModel(Submission $submission, ?User $viewer = null, string $locale = 'en'): array
{
    return rfIn(fn () => PaperData::build($submission->fresh(), $viewer, $locale));
}

/** @return list<array<string, mixed>> */
function rfBlocks(array $model, string $kind, ?string $section = null): array
{
    return array_values(array_filter($model['blocks'], fn ($b) => $b['kind'] === $kind && ($section === null || ($b['section'] ?? null) === $section)));
}

function rfTexts(array $row): array
{
    return array_map(fn ($c) => $c['text'], $row['cells']);
}

/** A copy of the submission's version with extra sections (test-only), the submission moved onto it. */
function rfWithSections(Submission $submission, array $sections, ?array $definition = null): Submission
{
    return rfIn(function () use ($submission, $sections, $definition) {
        $definition ??= $submission->formVersion->definition;
        array_push($definition['sections'], ...$sections);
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

/** A value a person would type for an element, valid for its type and range. */
function rfValue(array $element, Period $period): mixed
{
    $options = array_values(array_filter(array_map(fn ($o) => is_array($o) ? ($o['value'] ?? null) : $o, (array) ($element['options'] ?? []))));
    $min = is_numeric($element['min'] ?? null) ? $element['min'] + 0 : null;
    $max = is_numeric($element['max'] ?? null) ? $element['max'] + 0 : null;
    $number = fn (int|float $n) => min($max ?? $n, max($min ?? $n, $n));

    return match ($element['type'] ?? 'integer') {
        'integer' => $number(1),
        'decimal' => $number(2.5),
        'percent' => $number(40),
        'currency' => $number(125000),
        'text' => 'RF '.$element['key'],
        'long_text' => 'RF remark for '.$element['key'],
        'date' => $period->starts_on->toDateString(),
        'month' => $period->starts_on->format('Y-m'),
        'yes_no', 'declaration' => true,
        'single_choice' => $options[0] ?? null,
        'multi_choice', 'checkbox_group' => $options === [] ? null : [$options[0]],
        'rating' => $element['min'] ?? 1,
        default => null, // attachment, auto, calculated, static_text: nothing typed
    };
}

function rfTyped(array $element): bool
{
    return isset($element['key']) && empty($element['calc']) && empty($element['read_only'])
        && ! in_array($element['type'] ?? 'integer', ['heading', 'blank', 'static_text', 'auto', 'calculated', 'attachment'], true);
}

/** Every typed answer of the sections filled, keeping the draft's church rows and blocks. */
function rfFill(array $sections, array $existing, Period $period): array
{
    $out = $existing;
    foreach ($sections as $section) {
        $key = $section['key'];
        $layout = $section['layout'] ?? 'fields';
        $current = is_array($existing[$key] ?? null) ? $existing[$key] : [];
        switch ($layout) {
            case 'fields':
            case 'narrative':
            case 'two_column_items':
            case 'table':
                foreach ([...($section['fields'] ?? []), ...($section['items'] ?? []), ...($layout === 'table' ? ($section['rows'] ?? []) : [])] as $element) {
                    if (is_array($element) && rfTyped($element) && ($value = rfValue($element, $period)) !== null) {
                        $out[$key][$element['key']] = $value;
                    }
                }
                break;
            case 'matrix':
                foreach ($section['rows'] ?? [] as $row) {
                    if (! isset($row['key']) || in_array($row['type'] ?? null, ['heading', 'blank'], true)) {
                        continue;
                    }
                    foreach ($section['columns'] ?? [] as $column) {
                        if (rfTyped($column) && ($value = rfValue($column, $period)) !== null) {
                            $out[$key][$row['key']][$column['key']] = $value;
                        }
                    }
                }
                break;
            case 'church_table':
                foreach ($current as $rowKey => $row) {
                    if (str_starts_with((string) $rowKey, '_') || ! is_array($row)) {
                        continue;
                    }
                    foreach ($section['columns'] ?? [] as $column) {
                        if (rfTyped($column) && ($value = rfValue($column, $period)) !== null) {
                            $out[$key][$rowKey][$column['key']] = $value;
                        }
                    }
                }
                break;
            case 'repeating_table':
                $rows = [];
                for ($i = 0; $i < max(2, (int) ($section['min_rows'] ?? 0)); $i++) {
                    foreach ($section['columns'] ?? [] as $column) {
                        if (rfTyped($column) && ($value = rfValue($column, $period)) !== null) {
                            $rows[$i][$column['key']] = $value;
                        }
                    }
                }
                $out[$key] = $rows;
                break;
            case 'blocks':
                foreach ($current as $blockKey => $block) {
                    if (str_starts_with((string) $blockKey, '_') || ! is_array($block)) {
                        continue;
                    }
                    $out[$key][$blockKey] = rfFill($section['block_sections'] ?? [], $block, $period);
                }
                break;
        }
    }

    return $out;
}

/**
 * The PDF's text frames with their page and horizontal extent, and the page width.
 *
 * @return array{width: float, frames: list<array{text: string, left: float, right: float, page: int}>}
 */
function rfPdfFrames(array $model): array
{
    $frames = [];
    $pdf = rfIn(fn () => ExportController::pdfOf($model));
    $dompdf = $pdf->getDomPDF();
    $dompdf->setCallbacks([['event' => 'end_frame', 'f' => function (Frame $frame, Canvas $canvas) use (&$frames) {
        if ($frame->get_node()->nodeName !== '#text' || trim((string) $frame->get_node()->nodeValue) === '') {
            return;
        }
        $x = (float) $frame->get_position('x');
        $frames[] = ['text' => trim((string) $frame->get_node()->nodeValue), 'left' => $x, 'right' => $x + (float) $frame->get_margin_width(), 'page' => $canvas->get_page_number()];
    }]]);
    $pdf->output();

    return ['width' => (float) $dompdf->getCanvas()->get_width(), 'frames' => $frames];
}

/** Every text frame of the PDF lies on the page: nothing is cut off at the right margin (D44). */
function rfAssertFits(array $model, string $what): array
{
    $pdf = rfPdfFrames($model);
    $over = array_values(array_filter($pdf['frames'], fn ($f) => $f['right'] > $pdf['width'] + 0.5));
    expect($over)->toBe([], "{$what}: text past the right edge of the page");

    return $pdf;
}

/**
 * The published forms a district pastor fills, from the files (D85: one case per form). The
 * church's weekly report (D97, a church treasurer's) is filled, sent and printed end to end in
 * Phase11WeeklyTest and Phase11L315Test.
 */
function rfPublishedForms(): array
{
    // Read before the application boots (the dataset is built when the file loads).
    $files = array_filter(glob(dirname(__DIR__, 3).'/database/forms/*.json'),
        fn ($f) => (json_decode((string) file_get_contents($f), true)['subject_level'] ?? null) !== 'church');
    $keys = array_values(array_map(fn ($f) => basename($f, '.json'), $files));
    sort($keys);

    return $keys;
}

/** A district_monthly report for October 2026, filled and sent through the service. */
function rfSentMonthly(User $pastor): Submission
{
    return rfIn(function () use ($pastor) {
        $period = Period::query()->where('cycle', 'monthly')->where('year', 2026)->where('number', 10)->firstOrFail();
        $draft = SubmissionService::draft($pastor, Form::query()->where('key', 'district_monthly')->firstOrFail(), $period);
        $answers = rfFill($draft->formVersion->definition['sections'], $draft->answers ?? [], $period);
        // Makerere has no organised churches here: none of them can have sent a financial report.
        $answers['e']['e_submitted'] = 0;
        SubmissionService::saveDraft($draft, $answers, [], $pastor);
        $warnings = collect(SubmissionService::preview($draft->fresh())['violations'])->where('severity', 'warning')->pluck('id')->all();

        return SubmissionService::submit($draft->fresh(), $pastor, $warnings);
    });
}

// ---------------------------------------------------------------- paper-F1, paper-F15: every form end to end

test('every published form can be filled, saved, previewed, sent and printed with every column on the page', function (string $key) {
    if (in_array($key, ['womens_ministries_q', 'church_monthly'], true)) {
        // Their current versions govern from Q1 2027: the Women's per district (L118), the
        // President's report quarterly (D70). Q1 2027 has ended on this day.
        $this->onDate('2027-04-15 10:00:00');
    }
    $district = $this->district('Makerere');
    rfIn(function () use ($district) {
        foreach (['RF Church One', 'RF Church Two'] as $name) {
            Church::query()->create(['district_id' => $district->id, 'name' => $name, 'type' => 'organised']);
        }
    });
    $pastor = $this->makeUser('district_pastor', $district);
    $form = rfIn(fn () => Form::query()->where('key', $key)->firstOrFail());
    // The latest period that has ended (a quarterly sends after its end), on a district version.
    $period = rfIn(fn () => Period::query()->where('cycle', $form->currentVersion->cycle)->where('ends_on', '<', now()->toDateString())
        ->orderByDesc('starts_on')->get()->first(fn (Period $p) => $form->versionForPeriod($p)?->subject_level === 'district'));
    expect($period)->not->toBeNull("{$key}: no ended district period");

    $draft = rfIn(fn () => SubmissionService::draft($pastor, $form, $period));
    $answers = rfFill($draft->formVersion->definition['sections'], $draft->answers ?? [], $period);
    $headers = rfHeaders($pastor);
    $this->putJson("/api/v1/submissions/{$draft->id}", ['answers' => $answers], $headers)->assertOk();
    if (! empty($draft->formVersion->definition['row_statuses'])) {
        // A row-tracked form sends once every church row is marked filled (the church grid's job).
        rfIn(function () use ($draft, $district, $pastor) {
            foreach (Church::query()->where('district_id', $district->id)->get() as $church) {
                SubmissionService::syncRowStatus($draft->fresh(), $church, $pastor)?->forceFill(['status' => 'filled'])->save();
            }
        });
    }
    $violations = collect($this->postJson("/api/v1/submissions/{$draft->id}/preview", [], $headers)->assertOk()->json('violations'));
    $errors = $violations->where('severity', 'error')->pluck('id')->all();
    expect($errors)->toBe([], "{$key}: ".implode(', ', $errors));
    $this->postJson("/api/v1/submissions/{$draft->id}/submit", ['acknowledged_warnings' => $violations->where('severity', 'warning')->pluck('id')->values()->all()], $headers)
        ->assertOk();

    $sent = $draft->fresh();
    expect($sent->status)->toBe('submitted');
    $this->getJson("/api/v1/submissions/{$sent->id}/paper", $headers)->assertOk();
    $this->get("/api/v1/submissions/{$sent->id}/pdf", $headers)->assertOk();
    $this->get("/api/v1/submissions/{$sent->id}/xlsx", $headers)->assertOk();

    $model = rfModel($sent, $this->makeUser('president'));
    // paper-F3: a stored `_totals` is never a row; a repeating table prints its filled rows.
    foreach ($sent->formVersion->definition['sections'] as $section) {
        if (($section['layout'] ?? null) === 'repeating_table') {
            $stored = collect($sent->answers[$section['key']] ?? [])->filter(fn ($r, $k) => ! str_starts_with((string) $k, '_') && is_array($r));
            $printed = collect(rfBlocks($model, 'table', $section['key'])[0]['rows'])->where('kind', 'data');
            expect($printed)->toHaveCount($stored->count(), "{$key}.{$section['key']}: rows printed");
        }
    }
    // paper-F2: every column of every table reaches the page, header and cells alike.
    $pdf = rfAssertFits($model, $key);
    $texts = collect($pdf['frames'])->pluck('text')->implode(' ');
    foreach (rfBlocks($model, 'table') as $table) {
        $last = end($table['columns'])['label'];
        if ($last !== '' && ($table['header_rows'] ?? []) !== []) {
            expect(str_contains($texts, (string) strtok($last, ' ')))->toBeTrue("{$key}: last column header '{$last}'");
        }
    }
})->with(rfPublishedForms())->group('slow');

test('a wide church table prints every column on the page, its last header and last values included (paper-F2)', function () {
    $this->onDate(TestCase::BEFORE_2027);
    $district = $this->district('Makerere');
    $q1 = rfIn(fn () => Period::query()->where('cycle', 'quarterly')->where('year', 2027)->where('number', 1)->firstOrFail());
    $rows = [];
    for ($i = 1; $i <= 40; $i++) {
        $rows["c{$i}"] = ['_church_id' => 900000 + $i, '_church_name' => "Paper Church {$i}", 'memberships' => 100 + $i,
            'tithe_ytd' => 12345678 * $i, 'congregations_locator' => 7000 + $i];
    }
    $model = rfModel(rfStored('church_monthly', $q1, $district->id, ['stats' => $rows]), $this->makeUser('president'));
    $table = rfBlocks($model, 'table', 'stats')[0];
    expect(end($table['columns'])['key'])->toBe('congregations_locator');

    $pdf = rfAssertFits($model, 'church_monthly with 40 churches');
    $texts = collect($pdf['frames'])->pluck('text');
    expect($texts->implode(' '))->toContain('locator')
        ->and($texts->contains(fn ($t) => str_contains($t, '7040')))->toBeTrue()
        ->and($texts->contains(fn ($t) => str_contains($t, '493,827,120')))->toBeTrue();

    // The table's header never stays alone at the foot of a page (paper-F12): every page that holds
    // a header line of the table also holds church rows.
    $headerPages = collect($pdf['frames'])->filter(fn ($f) => str_starts_with($f['text'], 'locator'))->pluck('page')->unique();
    $rowPages = collect($pdf['frames'])->filter(fn ($f) => str_starts_with($f['text'], 'Paper'))->pluck('page')->unique();
    expect($headerPages->diff($rowPages)->all())->toBe([]);
});

test('the published weekly report fits its pages: the cash book with five local columns on A4 landscape, the declaration on A4 portrait (P45, D44, L347 F9)', function () {
    /** @var TestCase $this */
    $district = $this->district('Makerere');
    $church = rfIn(fn () => Church::query()->create(['district_id' => $district->id, 'name' => 'Kampala Central Seventh-day Adventist Church', 'type' => 'organised']));
    $treasurer = $this->makeUser(Access::CHURCH_TREASURER);
    rfIn(fn () => Posting::query()->create([
        'user_id' => $treasurer->id, 'post_type' => Posting::TYPE_CHURCH, 'position' => Posting::CHURCH_TREASURER,
        'district_id' => $church->district_id, 'church_id' => $church->id, 'status' => 'active', 'starts_on' => '2026-10-01',
    ]));
    // As many local funds as treasury.local_columns_max allows (5, D97), each with a long name.
    $labels = ['Church Building Fund Phase Two', 'Pastor Welfare and Transport', 'Choir Uniforms and Instruments', 'Evangelism Campaign Kampala', 'Children Ministry Materials'];
    rfIn(function () use ($church, $treasurer, $labels) {
        foreach ($labels as $i => $label) {
            ChurchLocalFund::query()->create(['church_id' => $church->id, 'slot' => $i + 1, 'label' => $label, 'status' => ChurchLocalFund::APPROVED,
                'proposed_by' => $treasurer->id, 'approved_by' => $treasurer->id, 'approved_at' => now(), 'from_date' => '2026-10-01']);
        }
    });
    $form = rfIn(fn () => Form::query()->where('key', 'church_weekly')->firstOrFail());
    $period = rfIn(fn () => Period::query()->where('cycle', 'weekly')->where('starts_on', '<=', '2026-11-07')->where('ends_on', '>=', '2026-11-07')->firstOrFail());
    $draft = rfIn(fn () => SubmissionService::draft($treasurer, $form, $period));
    $columns = collect(collect($draft->formVersion->definition['sections'])->firstWhere('key', 'cash_book')['columns']);
    $money = $columns->filter(fn ($c) => ($c['type'] ?? null) === 'currency' && (isset($c['fund']) || isset($c['local_slot'])))->pluck('key');
    expect($money->filter(fn ($k) => str_starts_with($k, 'local_'))->values()->all())->toBe(['local_1', 'local_2', 'local_3', 'local_4', 'local_5'])
        ->and($money->count())->toBeGreaterThan(15);

    // Ten givers with long names, a large amount in every fund and local column.
    $rows = [];
    foreach (range(1, 10) as $i) {
        $giver = rfIn(fn () => Giver::query()->create(['conference_id' => $church->conference_id, 'church_id' => $church->id,
            'name' => "Nakamya Ruth Margaret Kizza {$i}", 'name_normalised' => Giver::normalise("Nakamya Ruth Margaret Kizza {$i}"),
            'gender' => 'F', 'notice_version' => 1, 'informed_at' => now(), 'added_by' => $treasurer->id]));
        $rows[] = ['giver' => ['giver_id' => $giver->id], 'receipt_no' => 100000 + $i, ...$money->mapWithKeys(fn ($k) => [$k => 9876543])->all()];
    }
    $sent = rfIn(function () use ($draft, $rows, $treasurer) {
        SubmissionService::saveDraft($draft, ['cash_book' => $rows, 'statement' => ['brought_forward' => 123456789, 'less_payment' => 2345678],
            // The denominations seeded from money.denominations, each counted.
            'cash' => collect($draft->answers['cash'] ?? [])->filter(fn ($r, $k) => is_array($r) && ! str_starts_with((string) $k, '_'))
                ->map(fn (array $r) => [...$r, 'qty' => 9999])->values()->all() ?: [['denomination' => 50000, 'qty' => 9999]],
            'cheques' => [['kind' => 'cheque', 'reference' => 'CHQ-000123456789', 'amount' => 98765432]],
            'decl_totals' => ['total_bankings' => 987654321]], [], $treasurer);
        $violations = collect(SubmissionService::preview($draft->fresh())['violations']);
        expect($violations->where('severity', 'error')->pluck('id')->all())->toBe([]);

        return SubmissionService::submit($draft->fresh(), $treasurer, $violations->where('severity', 'warning')->pluck('id')->values()->all());
    });
    expect($sent->status)->toBe('submitted');

    // The cash book: A4 landscape, every column of every table on the page, its last local column included.
    $model = rfModel($sent, $this->makeUser('executive_treasurer'));
    expect($model['page'])->toMatchArray(['orientation' => 'landscape', 'width_mm' => 297]);
    $pdf = rfAssertFits($model, 'church_weekly');
    expect($pdf['width'])->toBeGreaterThan(800.0);
    // A narrow cell wraps its text over lines (dompdf breaks it into frames), so read the frames run together.
    $texts = preg_replace('/\s+/', '', collect($pdf['frames'])->pluck('text')->implode(''));
    expect($texts)->toContain('ChildrenMinistryMaterials')->toContain('NakamyaRuthMargaretKizza')->toContain('9,876,543')
        ->toContain('CombinedOffering(LCB)50%');

    // D105: too wide for one table, the cash book prints in its two parts, each under its own
    // heading and on a page of its own; every column once, the receipt total in part 1 only.
    $parts = rfBlocks($model, 'table', 'cash_book');
    $captions = array_values(array_filter(rfBlocks($model, 'section_title', 'cash_book'), fn ($b) => $b['caption']));
    expect($parts)->toHaveCount(2)->and(array_column($parts, 'part'))->toBe([1, 2])->and(array_column($parts, 'parts'))->toBe([2, 2])
        ->and(array_column($captions, 'title'))->toBe(['Cash book (1 of 2): Trust funds', 'Cash book (2 of 2): Offerings and local funds'])
        ->and($model['blocks'][array_search($captions[1], $model['blocks'], true) - 1]['kind'])->toBe('page_break');
    $keys = array_map(fn ($t) => array_column($t['columns'], 'key'), $parts);
    $kind = $columns->mapWithKeys(fn ($c) => [$c['key'] => $c['fund']['kind'] ?? null]);
    $repeat = ['giver', 'giver__gender', 'receipt_no'];
    expect(array_slice($keys[0], 0, 4))->toBe([...$repeat, 'receipt_total'])
        ->and(array_slice($keys[0], 4))->toBe($kind->filter(fn ($k) => $k === 'trust')->keys()->all())
        ->and(array_slice($keys[1], 0, 3))->toBe($repeat)
        ->and(array_slice($keys[1], 3, -1))->toBe($kind->filter(fn ($k) => in_array($k, ['combined', 'local'], true))->keys()->all())
        ->and(end($keys[1]))->toBe('combined_lcb')->and($keys[1])->not->toContain('receipt_total');
    // Line n is the same giver in both parts, in the order entered; each part has its TOTAL row.
    $lead = fn (array $t) => array_map(fn ($r) => array_column(array_slice($r['cells'], 0, 3), 'text'), $t['rows']);
    expect($lead($parts[1]))->toBe($lead($parts[0]))
        ->and(array_slice($lead($parts[0]), 0, 10))->toBe(array_map(fn ($i) => ["Nakamya Ruth Margaret Kizza {$i}", 'F', (string) (100000 + $i)], range(1, 10)));
    foreach ([[0, 'fund_tithe'], [1, 'local_5']] as [$p, $key]) {
        $totals = $parts[$p]['totals']['cells'];
        expect($totals[0])->toMatchArray(['text' => 'TOTAL', 'colspan' => 3])->and(count($totals) + 2)->toBe(count($parts[$p]['columns']))
            ->and($totals[array_search($key, $keys[$p], true) - 2]['text'])->toBe('98,765,430');
    }
    // In the PDF every amount prints on one line and every name whole: it wraps at its spaces, never inside a word.
    $frames = collect($pdf['frames']);
    $joined = $frames->pluck('text')->implode(' ');
    expect($frames->where('text', '9,876,543')->count())->toBe(10 * $money->count());
    foreach (range(1, 10) as $i) {
        expect(preg_match_all('/Nakamya Ruth Margaret Kizza '.$i.'(?!\d)/', $joined))->toBe(2, "giver {$i} prints whole in both parts");
    }

    // The Excel sheet stacks the same two parts, each under its heading with its TOTAL row, the
    // second after a page break, its givers in the same order (D30: one model).
    $path = tempnam(sys_get_temp_dir(), 'rf').'.xlsx';
    file_put_contents($path, rfIn(fn () => Excel::raw(new PaperSheetExport($model, 'UGX', $this->cuc()->id), ExcelFormat::XLSX)));
    $sheet = IOFactory::load($path)->getActiveSheet();
    @unlink($path);
    $first = collect($sheet->toArray(null, false, false, false))->map(fn ($r) => $r[0]);
    $h1 = $first->search('Cash book (1 of 2): Trust funds');
    $h2 = $first->search('Cash book (2 of 2): Offerings and local funds');
    $totalRows = $first->filter(fn ($v) => $v === 'TOTAL')->keys();
    $names = fn (int $from) => $first->slice($from)->filter(fn ($v) => is_string($v) && str_starts_with($v, 'Nakamya'))->take(10)->values()->all();
    $breaks = array_map(fn ($ref) => (int) preg_replace('/\D/', '', $ref), array_keys($sheet->getRowBreaks()));
    expect($h1)->toBeInt()->and($h2)->toBeGreaterThan($h1)
        ->and($totalRows->filter(fn ($r) => $r > $h1 && $r < $h2)->count())->toBe(1)
        ->and($totalRows->filter(fn ($r) => $r > $h2)->count())->toBeGreaterThanOrEqual(1)
        ->and($names($h1))->toHaveCount(10)->and($names($h2))->toBe($names($h1))
        ->and(collect($breaks)->contains(fn ($row) => $row > $h1 + 1 && $row <= $h2 + 1))->toBeTrue();

    // The cash declaration alone: A4 portrait, on the page too.
    $declaration = (new ReflectionMethod(ExportController::class, 'declarationOnly'))->invoke(null, $model);
    expect($declaration['page']['orientation'])->toBe('portrait');
    $portrait = rfAssertFits($declaration, 'church_weekly declaration');
    expect($portrait['width'])->toBeLessThan(600.0)
        ->and(collect($portrait['frames'])->pluck('text')->implode(' '))->toContain('CASH DECLARATION');
});

test('a cash book prints as one table when its funds fit across the page and in its parts when they do not, the name keeping its room (D105)', function () {
    /** @var TestCase $this */
    $raw = json_decode((string) file_get_contents(dirname(__DIR__, 3).'/database/forms/church_weekly.json'), true);
    $sample = function (array $definition, string $name, int $amount, int $givers) {
        $columns = collect(collect($definition['sections'])->firstWhere('key', 'cash_book')['columns']);
        $rows = array_map(fn ($i) => ['giver' => ['name' => "{$name} {$i}", 'gender' => 'M'], 'receipt_no' => 500 + $i,
            ...$columns->filter(fn ($c) => isset($c['fund']))->mapWithKeys(fn ($c) => [$c['key'] => $amount])->all()], range(1, $givers));

        return rfIn(fn () => PaperData::fromDefinition($definition, ['cash_book' => $rows],
            ['form_key' => 'church_weekly', 'conference_id' => test()->cuc()->id, 'version' => 1]));
    };
    $breaks = fn (array $model) => collect($model['blocks'])->where('kind', 'page_break')->count();

    // Three funds, one of each kind, and no local columns: one table as before, no part heading, no extra page.
    $few = FundExpansion::expandWith($raw, [
        ['key' => 'tithe', 'kind' => 'trust', 'label' => ['en' => 'Tithe'], 'order' => 1],
        ['key' => 'sabbath_school', 'kind' => 'combined', 'group' => 'combined', 'label' => ['en' => 'Sabbath School'], 'order' => 2],
        ['key' => 'local_offering', 'kind' => 'local', 'label' => ['en' => 'Local Offering'], 'order' => 3],
    ], 50, 0);
    $one = $sample($few, 'Nakamya Ruth Margaret', 9876543, 3);
    $tables = rfBlocks($one, 'table', 'cash_book');
    expect($tables)->toHaveCount(1)->and($tables[0])->not->toHaveKey('part')
        ->and(array_column($tables[0]['columns'], 'key'))->toBe(['giver', 'giver__gender', 'receipt_no', 'receipt_total', 'fund_tithe', 'fund_sabbath_school', 'fund_local_offering', 'combined_lcb'])
        ->and(array_filter(rfBlocks($one, 'section_title', 'cash_book'), fn ($b) => $b['caption']))->toBe([]);
    $pdf = rfAssertFits($one, 'church_weekly with three funds');
    expect(collect($pdf['frames'])->where('text', 'Nakamya Ruth Margaret 3')->count())->toBe(1);

    // The conference's funds and five local columns do not fit: two parts on a page each, the name
    // column at least NAME_MM wide in both, a long name on one line where the part has the room.
    $all = rfIn(fn () => FundExpansion::expand($raw, test()->cuc()->id));
    $two = $sample($all, 'Nakamya Ruth Margaret', 950000, 10);
    $parts = rfBlocks($two, 'table', 'cash_book');
    $content = $two['page']['width_mm'] - $two['page']['margins_mm']['left'] - $two['page']['margins_mm']['right'];
    expect($parts)->toHaveCount(2)->and($breaks($two))->toBe($breaks($one) + 1);
    foreach ($parts as $part) {
        $weights = array_column($part['columns'], 'width');
        expect($weights[0] / array_sum($weights) * $content)->toBeGreaterThanOrEqual(ColumnFit::NAME_MM - 0.1);
    }
    $pdf = rfAssertFits($two, 'church_weekly in two parts');
    expect(collect($pdf['frames'])->where('text', 'Nakamya Ruth Margaret 10')->count())->toBeGreaterThanOrEqual(1)
        ->and(collect($pdf['frames'])->where('text', '950,000')->count())->toBe(10 * collect($all['sections'][0]['columns'])->filter(fn ($c) => isset($c['fund']))->count());

    // A compiled report and a print with no page keep the one table (the parts are a print's).
    expect(rfBlocks(rfIn(fn () => PaperData::compiled($all, ['cash_book' => ['_totals' => ['fund_tithe' => 5]]], [
        'form_key' => 'church_weekly', 'conference_id' => test()->cuc()->id, 'version' => 1, 'period' => rfPeriod('weekly'), 'zone' => null, 'notes' => [],
        'compiled' => ['scope' => ['type' => 'conference', 'name' => 'CUC']],
    ])), 'table', 'cash_book'))->toHaveCount(1);
});

test('print_parts is checked where a definition is published: a repeating table, every column in one place, every fund kind in one part (D105)', function () {
    $raw = json_decode((string) file_get_contents(dirname(__DIR__, 3).'/database/forms/church_weekly.json'), true);
    expect(DefinitionValidator::issues($raw))->toBe([])
        ->and(DefinitionValidator::issues(rfIn(fn () => FundExpansion::expand($raw, test()->cuc()->id))))->toBe([]);
    $cashBook = $raw['sections'][0];
    $spec = $cashBook['print_parts'];
    [$trust, $rest] = $spec['parts'];
    $paths = function (array $spec, array $section = []) use ($raw, $cashBook) {
        $definition = $raw;
        $definition['sections'][0] = ['print_parts' => $spec] + $section + $cashBook;

        return collect(DefinitionValidator::issues($definition))->where('code', 'invalid_print_parts')->pluck('path')->all();
    };
    $at = 'sections[0].print_parts';
    expect($paths($spec, ['layout' => 'table']))->toBe([$at])
        ->and($paths(['parts' => [$trust]] + $spec))->toBe(["{$at}.parts"])
        ->and($paths(['colour' => 'red'] + $spec))->toBe(["{$at}.colour"])
        ->and($paths(['figure' => 0] + $spec))->toBe(["{$at}.figure"])
        // receipt_no is then in no part.
        ->and($paths(['repeat' => ['giver', 'nope']] + $spec))->toBe(["{$at}.repeat[1]", $at])
        ->and($paths(['repeat' => ['giver', 'receipt_no', 'receipt_total']] + $spec))->toBe([$at])
        ->and($paths(['parts' => [['label_key' => 'not_a_word'] + $trust, $rest]] + $spec))->toBe(["{$at}.parts[0].label_key"])
        ->and($paths(['parts' => [['label_key' => 'heading'] + $trust, $rest]] + $spec))->toBe(["{$at}.parts[0].label_key"])
        ->and($paths(['parts' => [['label' => ['en' => 'Trust'], 'columns' => $trust['columns']], $rest]] + $spec))->toBe([])
        ->and($paths(['parts' => [['label' => ['en' => 'Trust']] + $trust, $rest]] + $spec))->toBe(["{$at}.parts[0]"])
        ->and($paths(['parts' => [$trust, ['columns' => [['fund_kind' => ['combined', 'trust']], 'combined_lcb']] + $rest]] + $spec))->toBe(["{$at}.parts[1].columns[0]", "{$at}.parts"])
        ->and($paths(['parts' => [$trust, ['columns' => [['fund_kind' => 'combined'], 'combined_lcb']] + $rest]] + $spec))->toBe(["{$at}.parts"])
        ->and($paths(['parts' => [['columns' => [['fund_kind' => 'tithe'], 'receipt_total']] + $trust, $rest]] + $spec))->toBe(["{$at}.parts[0].columns[0]", "{$at}.parts"])
        // A fund column is chosen by its kind, never by name; a column in no part is reported.
        ->and($paths(['parts' => [['columns' => ['fund_tithe', ['fund_kind' => 'trust']]] + $trust, $rest]] + $spec))->toBe(["{$at}.parts[0].columns[0]", $at]);
    // On the published (expanded) version too: a fund column printed twice is reported.
    $expanded = rfIn(fn () => FundExpansion::expand($raw, test()->cuc()->id));
    $expanded['sections'][0]['print_parts']['parts'][1]['columns'][0]['fund_kind'] = ['combined', 'local', 'trust'];
    expect(collect(DefinitionValidator::issues($expanded))->where('code', 'invalid_print_parts')->pluck('message')->implode(' '))
        ->toContain("the fund kind 'trust' is in more than one part")->toContain("the column 'fund_tithe' is in more than one of repeat and the parts");
});

// ---------------------------------------------------------------- api-F1: versions published before v2

test('a version published under the older builder rules still saves, previews, sends and prints (api-F1, D45)', function () {
    $district = $this->district('Makerere');
    $pastor = $this->makeUser('district_pastor', $district);
    $period = rfPeriod('monthly');
    $old = [
        'key' => 'youth_m', 'title' => ['en' => 'OLD YOUTH MONTHLY'], 'cycle' => 'monthly', 'subject_level' => 'district',
        'sections' => [['key' => 'a', 'title' => ['en' => 'A. OLD ITEMS'], 'layout' => 'fields', 'fields' => [
            ['key' => 'kind', 'label' => ['en' => 'Kind of activity'], 'type' => 'single_choice'],
            ['key' => 'count', 'label' => ['en' => 'Activities'], 'type' => 'integer', 'min' => '0'],
            ['key' => 'start', 'label' => ['en' => 'Starting value'], 'type' => 'integer', 'default_expr' => 'sum('],
        ]]],
    ];
    expect(collect(DefinitionValidator::issues($old))->pluck('code')->all())->toContain('missing_options'); // publishing refuses it today

    $draft = rfStored('youth_m', $period, $district->id, [], status: 'draft');
    $draft = rfWithSections($draft, [], $old);
    $headers = rfHeaders($pastor);
    $this->putJson("/api/v1/submissions/{$draft->id}", ['answers' => ['a' => ['kind' => 'rally', 'count' => 4]]], $headers)->assertOk();
    $preview = $this->postJson("/api/v1/submissions/{$draft->id}/preview", [], $headers)->assertOk()->json('violations');
    expect(collect($preview)->where('severity', 'error')->all())->toBe([]);
    $this->postJson("/api/v1/submissions/{$draft->id}/submit", ['acknowledged_warnings' => collect($preview)->pluck('id')->all()], $headers)->assertOk();
    $paper = $this->getJson("/api/v1/submissions/{$draft->id}/paper", $headers)->assertOk()->json('paper');
    $items = collect(rfBlocks($paper, 'lines', 'a')[0]['items'])->keyBy('label');
    expect($items['Kind of activity']['value'])->toBe('rally')
        ->and($items['Activities']['value'])->toBe('4')
        ->and($draft->fresh()->status)->toBe('submitted');
    $this->get("/api/v1/submissions/{$draft->id}/pdf", $headers)->assertOk();
    $this->getJson("/api/v1/submissions/{$draft->id}", $headers)->assertOk();
});

// ---------------------------------------------------------------- the paper model

test('a stored total of a repeating table is never printed as a row (paper-F3)', function () {
    $model = rfModel(rfStored('digital_media_q', rfPeriod('quarterly'), $this->district('Makerere')->id, ['media' => [
        '0' => ['organisation' => 'District channel', 'yt_followers' => 106],
        '3' => ['organisation' => 'Kasubi church', 'yt_followers' => 48],
        '_totals' => ['yt_followers' => 154],
    ]]), $this->makeUser('president'));
    $table = rfBlocks($model, 'table', 'media')[0];
    $data = collect($table['rows'])->where('kind', 'data')->values();
    $column = array_search('yt_followers', array_column($table['columns'], 'key'), true);
    expect($data)->toHaveCount(2)
        ->and($data->map(fn ($r) => $r['cells'][0]['text'])->all())->toBe(['District channel', 'Kasubi church'])
        ->and($table['totals']['cells'][$column]['text'])->toBe('154');
});

test('auto fields print their server value: the entity of the Women\'s report and the District Leader\'s A items (api-F2, paper-F7)', function () {
    $district = $this->district('Makerere');
    $president = $this->makeUser('president');
    $form = rfIn(fn () => Form::query()->where('key', 'womens_ministries_q')->firstOrFail());
    $quarter = rfPeriod('quarterly');

    // The district version prints the paper's one-row grid (paper-F10), the district as the entity.
    $districtVersion = rfIn(fn () => FormVersion::query()->where('form_id', $form->id)->where('subject_level', 'district')->orderByDesc('version')->firstOrFail());
    $report = rfStored('womens_ministries_q', $quarter, $district->id, ['report' => ['retreats' => 2, 'baptisms' => 5]], $districtVersion->id);
    $grid = rfBlocks(rfModel($report, $president), 'table', 'report')[0];
    expect($grid['columns'][0]['label'])->toBe('NAME OF THE ENTITY')
        ->and($grid['header_rows'])->toHaveCount(1)
        ->and($grid['rows'])->toHaveCount(1)
        ->and(rfTexts($grid['rows'][0])[0])->toBe($district->name)
        ->and(rfTexts($grid['rows'][0])[1])->toBe('2')
        ->and(end($grid['rows'][0]['cells'])['text'])->toBe('5');

    // A zone report on the history version prints the zone's name.
    $zoneVersion = rfIn(fn () => FormVersion::query()->where('form_id', $form->id)->where('subject_level', 'zone')->firstOrFail());
    $zone = rfIn(fn () => $district->zone()->firstOrFail());
    $zoneReport = rfIn(fn () => Submission::query()->create([
        'form_id' => $form->id, 'form_version_id' => $zoneVersion->id, 'period_id' => $quarter->id, 'subject_type' => 'zone',
        'zone_id' => $zone->id, 'status' => 'submitted', 'answers' => ['report' => ['retreats' => 1]], 'reference_no' => 'RF-WM-ZONE', 'submitted_at' => now(),
    ]));
    $lines = collect(rfBlocks(rfModel($zoneReport, $president), 'lines', 'report')[0]['items'])->keyBy('label');
    expect($lines['NAME OF THE ENTITY']['value'])->toBe($zone->name);

    // District Leader A: the leader, district, zone and date of submission (no answer is stored for them).
    $pastor = $this->makeUser('district_pastor', $district);
    $sent = rfSentMonthly($pastor);
    $a = collect(rfBlocks(rfModel($sent, $president), 'lines', 'a')[0]['items'])->keyBy('label');
    expect($a['Name of District Leader']['value'])->toBe($pastor->name)
        ->and($a['Church District']['value'])->toBe($district->name)
        ->and($a['Station/Zone']['value'])->toBe($zone->name)
        ->and($a['Date of Submission']['value'])->toBe(now()->setTimezone('Africa/Kampala')->format('d/m/Y'))
        ->and($sent->answers['a'] ?? [])->not->toHaveKey('a_leader_name');
});

test('percents print rounded with their sign, other figures rounded; Excel keeps the number (paper-F4)', function () {
    $district = $this->district('Makerere');
    $quarter = rfPeriod('quarterly');
    $model = rfModel(rfStored('church_tithe_q', $quarter, $district->id, ['tithe' => ['r1' => [
        '_church_id' => 900001, '_church_name' => 'Kasubi', 'pct_of_target' => 3985.7142857143, 'change_pct' => -12.349,
    ]]]), $this->makeUser('president'));
    $table = rfBlocks($model, 'table', 'tithe')[0];
    $at = fn (string $key) => $table['rows'][0]['cells'][array_search($key, array_column($table['columns'], 'key'), true)];
    expect($at('pct_of_target'))->toMatchArray(['text' => '3985.7%', 'num' => 3985.7142857143, 'percent' => true, 'decimals' => 1])
        ->and($at('change_pct')['text'])->toBe('-12.3%')
        ->and(collect($table['rows'][0]['cells'])->pluck('text')->implode(' '))->not->toContain('3985.71428');

    $path = tempnam(sys_get_temp_dir(), 'rf').'.xlsx';
    file_put_contents($path, rfIn(fn () => Excel::raw(new PaperSheetExport($model, 'UGX', $this->cuc()->id), ExcelFormat::XLSX)));
    $sheet = IOFactory::load($path)->getActiveSheet();
    @unlink($path);
    // By coordinate: a Cell object fetched before another one is detached from the sheet.
    $coord = collect($sheet->getCellCollection()->getCoordinates())
        ->first(fn ($c) => is_numeric($v = $sheet->getCell($c)->getValue()) && abs((float) $v - 3985.7142857143) < 1e-6);
    expect($coord)->not->toBeNull()->and($sheet->getStyle($coord)->getNumberFormat()->getFormatCode())->toBe('0.0"%"');

    // Stewardship's percentage prints its sign too.
    $steward = rfModel(rfStored('stewardship_q', $quarter, $district->id, ['church' => [
        'c1' => ['_church_id' => 1, '_church_name' => 'Kasubi', 'head' => ['tithe_pct' => 2.4]],
    ]]), $this->makeUser('president'));
    expect(json_encode($steward, JSON_UNESCAPED_UNICODE))->toContain('"value":"2.4%"');
});

test('the form\'s own instructions print under the title block and its footnote after the last section (paper-F11)', function () {
    $district = $this->district('Makerere');
    $president = $this->makeUser('president');
    $half = rfPeriod('biannual');
    $development = rfModel(rfStored('development_h', $half, $district->id, []), $president);
    expect($development['blocks'][0])->toMatchArray(['kind' => 'note', 'section' => null, 'role' => 'instructions'])
        ->and($development['blocks'][0]['text'])->toStartWith('This report/record entails church property');

    $media = rfModel(rfStored('digital_media_q', rfPeriod('quarterly'), $district->id, []), $president);
    expect(end($media['blocks']))->toMatchArray(['kind' => 'note', 'section' => null, 'role' => 'footnote'])
        ->and(end($media['blocks'])['text'])->toStartWith('Note 1: If AWR publishes');
    $html = rfIn(fn () => view('reports.submission', $media)->render());
    expect($html)->toContain('Note 1: If AWR publishes');
});

test('a checkbox group prints every option with its box, ticked or not (paper-F14)', function () {
    $district = $this->district('Makerere');
    $report = rfStored('youth_m', rfPeriod('monthly'), $district->id, ['tk' => ['facilities' => ['tree']]]);
    $report = rfWithSections($report, [[
        'key' => 'tk', 'title' => ['en' => 'Facilities'], 'layout' => 'fields', 'fields' => [
            ['key' => 'facilities', 'type' => 'checkbox_group', 'label' => ['en' => 'Tick all that are available'],
                'options' => [['value' => 'toilet', 'label' => ['en' => 'Clean toilet/latrine']], ['value' => 'tree', 'label' => ['en' => 'Tree(s)']], ['value' => 'water', 'label' => ['en' => 'Safe water']]]],
            ['key' => 'empty', 'type' => 'checkbox_group', 'label' => ['en' => 'Equipment'],
                'options' => [['value' => 'scale', 'label' => ['en' => 'Scale']], ['value' => 'tent', 'label' => ['en' => 'Health tent']]]],
        ],
    ]]);
    $items = collect(rfBlocks(rfModel($report, $this->makeUser('president')), 'lines', 'tk')[0]['items'])->keyBy('label');
    expect($items['Tick all that are available']['value'])->toBe('☐ Clean toilet/latrine   ☑ Tree(s)   ☐ Safe water')
        ->and($items['Tick all that are available']['ticks'])->toBe([
            ['label' => 'Clean toilet/latrine', 'ticked' => false], ['label' => 'Tree(s)', 'ticked' => true], ['label' => 'Safe water', 'ticked' => false],
        ])
        ->and($items['Equipment']['value'])->toBe('☐ Scale   ☐ Health tent');
});

test('labels print one colon, the page reads its size, an unnumbered row has an empty No. cell (paper-F16)', function () {
    expect(PaperPrint::lineLabel('Final Evaluation:'))->toBe('Final Evaluation:')
        ->and(PaperPrint::lineLabel('1.'))->toBe('1.')
        ->and(PaperPrint::lineLabel('Name'))->toBe('Name:')
        ->and(PaperPrint::lineLabel(''))->toBe('');

    $district = $this->district('Makerere');
    $model = rfModel(rfStored('sabbath_school_q', rfPeriod('quarterly'), $district->id, []), $this->makeUser('president'));
    $html = rfIn(fn () => view('reports.submission', $model)->render());
    $pos = strpos($html, '::');
    expect($html)->toContain('size: A4 portrait')
        ->and($pos)->toBeFalse($pos === false ? '' : substr($html, max(0, $pos - 120), 240));
    $unnumbered = collect(rfBlocks($model, 'table'))->flatMap(fn ($t) => $t['rows'])
        ->first(fn ($r) => $r['kind'] === 'data' && str_contains((string) ($r['cells'][1]['text'] ?? ''), 'TOTAL SABBATH SCHOOL MEMBERSHIP'));
    expect($unnumbered)->not->toBeNull()
        ->and($unnumbered['cells'][0])->toBe(['kind' => 'value', 'text' => '']);
});

test('a saved title that still starts with the section letter prints the letter once (api-F6, L11)', function () {
    $district = $this->district('Makerere');
    rfIn(fn () => Translation::query()->create([
        'conference_id' => $this->cuc()->id, 'locale' => 'lg', 'namespace' => 'form', 'form_key' => 'district_monthly',
        'key' => 'sections.b.title', 'value' => 'B. EBIKWATA KU BULABIRIZI',
    ]));
    $model = rfModel(rfStored('district_monthly', rfPeriod('monthly'), $district->id, []), $this->makeUser('president'), 'lg');
    $title = collect(rfBlocks($model, 'section_title'))->firstWhere('section', 'b');
    expect($title['letter'])->toBe('B')->and($title['title'])->toBe('EBIKWATA KU BULABIRIZI');

    // The definition the app gets says the same.
    $definition = $this->getJson('/api/v1/forms/district_monthly', rfHeaders($this->makeUser('district_pastor', $district)))->assertOk()->json('definition');
    expect(collect($definition['sections'])->firstWhere('key', 'b')['title']['lg'])->toBe('EBIKWATA KU BULABIRIZI');
});

// ---------------------------------------------------------------- api-F4: verify access paths

test('verify cuts the paper to the sections a department is routed to, and refuses a department of no section', function () {
    $pastor = $this->makeUser('district_pastor', $this->district('Makerere'));
    $sent = rfSentMonthly($pastor);
    $token = rfIn(fn () => SubmissionRevision::query()->where('submission_id', $sent->id)->where('action', 'submit')->firstOrFail()->verify_token);

    $dept = $this->makeUser('departmental_director');
    $this->postToUnit($dept, 'education_parl'); // routed to A and G of district_monthly
    $paper = $this->getJson("/api/v1/verify/{$token}", rfHeaders($dept))->assertOk()->json('paper');
    $sections = collect($paper['blocks'])->pluck('section')->filter()->unique()->values()->all();
    expect($sections)->toBe(['a', 'g', 'n_sign_off']);

    $none = $this->makeUser('departmental_director');
    $this->postToUnit($none, 'health_ministries'); // not a recipient of the form
    $unknown = $this->getJson('/api/v1/verify/'.str_repeat('x', 32), rfHeaders($none))->assertNotFound()->json();
    $this->getJson("/api/v1/verify/{$token}", rfHeaders($none))->assertNotFound()->assertExactJson($unknown);
});

test('verifying a report with members\' giving is audited for D2 viewers and cut for the others', function () {
    $pastor = $this->makeUser('district_pastor', $this->district('Makerere'));
    $sent = rfSentMonthly($pastor);
    $token = rfIn(fn () => SubmissionRevision::query()->where('submission_id', $sent->id)->where('action', 'submit')->firstOrFail()->verify_token);
    rfWithSections($sent, [[
        'key' => 'gv', 'title' => ['en' => 'Members giving'], 'layout' => 'fields', 'personal_data' => 'giving',
        'fields' => [['key' => 'gv1', 'type' => 'integer', 'label' => ['en' => 'Amount']]],
    ]]);
    $count = fn (User $user) => AuditLog::withoutGlobalScope('conference')->where('action', 'giving.view')->where('subject_id', (string) $sent->id)
        ->where('user_id', $user->id)->where('meta->context', 'verify')->count();

    $officer = $this->makeUser('president');
    $paper = $this->getJson("/api/v1/verify/{$token}", rfHeaders($officer))->assertOk()->json('paper');
    expect(collect($paper['blocks'])->pluck('section'))->toContain('gv')->and($count($officer))->toBe(1);

    $assistant = $this->makeUser(Access::OFFICER_ASSISTANT); // sees every report, never giving (D2)
    $cut = $this->getJson("/api/v1/verify/{$token}", rfHeaders($assistant))->assertOk()->json('paper');
    expect(collect($cut['blocks'])->pluck('section'))->not->toContain('gv')->and($count($assistant))->toBe(0);
});

// ---------------------------------------------------------------- api-F3: fill from other reports

test('fill from other reports reads only what the viewer may see of the source, and audits a giving read', function () {
    $this->onDate(TestCase::BEFORE_2027);
    $district = $this->district('Makerere');
    $pastor = $this->makeUser('district_pastor', $district);
    $q1 = rfIn(fn () => Period::query()->where('cycle', 'quarterly')->where('year', 2027)->where('number', 1)->firstOrFail());
    rfIn(fn () => Church::query()->create(['district_id' => $district->id, 'name' => 'RF Source Church', 'type' => 'organised']));
    $draft = rfIn(fn () => SubmissionService::draft($pastor, Form::query()->where('key', 'church_monthly')->firstOrFail(), $q1));
    [$rowKey, $row] = collect($draft->answers['stats'])->filter(fn ($r, $k) => ! str_starts_with((string) $k, '_') && is_array($r) && isset($r['_church_id']))
        ->map(fn ($r, $k) => [$k, $r])->first();
    $stats = rfStored('secretary_stats_q', $q1, $district->id, ['stats' => ['r1' => ['_church_id' => $row['_church_id'], '3c' => 55, '4a' => 2]]]);
    $path = "stats.{$rowKey}.memberships";
    $suggested = fn (User $viewer) => collect(rfIn(fn () => FillSuggestions::for($draft->fresh(), $viewer)))->keyBy('path');

    // A source the viewer may not see is never read.
    expect($suggested($this->makeUser('district_pastor', $this->district('Wakiso'))))->toBeEmpty()
        ->and($suggested($pastor)[$path]['value'])->toBe(55);

    // The source's section marked as members' giving: cut for a viewer outside D2, read and audited for D2.
    $statsDefinition = rfIn(fn () => $stats->fresh()->formVersion->definition);
    rfWithSections($stats, [], array_replace($statsDefinition, ['sections' => array_map(
        fn ($s) => $s['key'] === 'stats' ? [...$s, 'personal_data' => 'giving'] : $s, $statsDefinition['sections'],
    )]));
    $assistant = $this->makeUser(Access::OFFICER_ASSISTANT);
    expect($suggested($assistant))->toBeEmpty();
    $officer = $this->makeUser('president');
    $before = AuditLog::withoutGlobalScope('conference')->where('action', 'giving.view')->where('subject_id', (string) $stats->id)->where('meta->context', 'suggestions')->count();
    expect($suggested($officer)[$path]['value'])->toBe(55)
        ->and(AuditLog::withoutGlobalScope('conference')->where('action', 'giving.view')->where('subject_id', (string) $stats->id)->where('meta->context', 'suggestions')->count())->toBe($before + 1);

    // A value the source hides (visible_if) reads as blank: nothing is suggested from it.
    $hidden = rfIn(fn () => $stats->fresh()->formVersion->definition);
    $hidden['sections'] = array_map(fn ($s) => $s['key'] === 'stats' ? [...$s, 'visible_if' => '0'] : $s, $hidden['sections']);
    rfWithSections($stats->fresh(), [], $hidden);
    expect($suggested($pastor))->not->toHaveKey($path);
});
