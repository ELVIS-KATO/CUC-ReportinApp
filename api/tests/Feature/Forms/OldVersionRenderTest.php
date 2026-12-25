<?php

use App\Exports\SubmissionXlsxExport;
use App\Models\District;
use App\Models\Form;
use App\Models\FormVersion;
use App\Models\Period;
use App\Models\Submission;
use App\Models\User;
use App\Services\Export\PaperData;
use App\Services\SubmissionService;
use App\Support\CurrentConference;
use Barryvdh\DomPDF\Facade\Pdf;
use Database\Seeders\FormSeeder;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;

/*
 * L108, D45: a report filled on a v1 definition keeps rendering with that version after the v2
 * definition is published, the same in the paper model, the PDF and Excel; a new draft gets v2 and
 * an open v1 draft stays on v1 and can still be sent. The pair is the District Leader monthly as it
 * was (tests/Fixtures/forms-v1) and as it is now, published under a test key through FormSeeder.
 */

const B2P_KEY = 'b2proof_district_monthly';

function b2pIn(callable $fn): mixed
{
    return app(CurrentConference::class)->within(test()->cuc()->id, $fn);
}

/**
 * The definition published as FormSeeder publishes a file, under the test key. The frozen v1 file
 * is published the way the seeder publishes a history file (structural checks only, L144).
 */
function b2pPublish(string $path, bool $historical = false): FormVersion
{
    $definition = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
    $definition['key'] = B2P_KEY;

    return b2pIn(function () use ($definition, $historical) {
        (new ReflectionMethod(FormSeeder::class, 'publish'))->invoke(new FormSeeder, $definition, $historical);

        $form = Form::query()->where('key', B2P_KEY)->firstOrFail();

        return $form->currentVersion->setRelation('form', $form);
    });
}

function b2pMonth(int $month): Period
{
    return Period::withoutGlobalScope('conference')->where('conference_id', test()->cuc()->id)
        ->where('cycle', 'monthly')->where('year', 2026)->where('number', $month)->firstOrFail();
}

/** Every typed answer of the form, from its own (v1) definition: numbers 7, text "B2-…", ticks. */
function b2pAnswers(Submission $submission): array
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
                'text' => 'B2-'.strtoupper($field['key']),
                'long_text' => 'B2 remark for '.$field['key'],
                default => null,
            };
            if ($value !== null) {
                $answers[$section['key']][$field['key']] = $value;
            }
        }
    }
    $answers['e']['e_submitted'] = 0; // cannot exceed the organised churches (check dm-e-submitted)

    return $answers;
}

function b2pFill(Submission $submission, User $pastor): Submission
{
    return b2pIn(fn () => SubmissionService::saveDraft($submission, b2pAnswers($submission), [], $pastor));
}

function b2pSend(Submission $submission, User $pastor): Submission
{
    return b2pIn(function () use ($submission, $pastor) {
        $warnings = collect(SubmissionService::preview($submission->fresh())['violations'] ?? [])
            ->where('severity', 'warning')->pluck('id')->all();

        return SubmissionService::submit($submission->fresh(), $pastor, $warnings);
    });
}

/** What the three outputs print for a report: the paper model, the PDF's page text and bytes, the sheet. */
function b2pOutputs(Submission $submission, User $viewer): array
{
    return b2pIn(function () use ($submission, $viewer) {
        $submission = Submission::query()->with(['form', 'formVersion', 'period', 'district', 'zone', 'submitter', 'conference'])->findOrFail($submission->id);
        $model = PaperData::build($submission, $viewer);
        $html = view('reports.submission', $model)->render();
        $pdf = Pdf::loadView('reports.submission', $model)->setPaper('a4', $model['page']['orientation'])->output();
        $path = tempnam(sys_get_temp_dir(), 'b2p').'.xlsx';
        file_put_contents($path, Excel::raw(new SubmissionXlsxExport($submission, $viewer), Maatwebsite\Excel\Excel::XLSX));
        $sheet = '';
        foreach (IOFactory::load($path)->getActiveSheet()->toArray() as $row) {
            $sheet .= implode('|', array_map('strval', array_filter($row, fn ($c) => $c !== null)))."\n";
        }
        @unlink($path);

        return ['model' => $model, 'text' => html_entity_decode(strip_tags($html)), 'pdf' => $pdf, 'sheet' => $sheet];
    });
}

test('a report sent on v1 renders the same after v2 is published; new drafts get v2, open v1 drafts stay and send', function () {
    $v1 = b2pPublish(__DIR__.'/../../Fixtures/forms-v1/district_monthly.json', true);
    $form = $v1->form;
    $october = b2pMonth(10);
    expect($v1->version)->toBe(1)
        ->and(b2pIn(fn () => $form->versionForPeriod($october))?->id)->toBe($v1->id);

    $pastor = $this->makeUser('district_pastor', $this->district('Makerere'));
    $sent = b2pSend(b2pFill(b2pIn(fn () => SubmissionService::draft($pastor, $form, $october)), $pastor), $pastor);
    $otherPastor = $this->makeUser('district_pastor', $this->district('Wakiso'));
    $open = b2pFill(b2pIn(fn () => SubmissionService::draft($otherPastor, $form, $october)), $otherPastor);
    $officer = $this->makeUser('president');
    $before = b2pOutputs($sent, $officer);

    // The v1 print: its heading row and values, the answers typed on v1.
    expect($sent->status)->toBe('submitted')
        ->and($sent->form_version_id)->toBe($v1->id)
        ->and($before['text'])->toContain('B. PASTORAL MINISTRY AND CHURCH VISITATION')
        ->and($before['text'])->toContain('B2-N_LEADER_NAME')
        ->and($before['text'])->toContain('125,000')
        ->and($before['sheet'])->toContain('B2-N_LEADER_NAME')
        ->and($before['sheet'])->toContain('125,000');

    $v2 = b2pPublish(database_path('forms/district_monthly.json'));
    expect($v2->version)->toBe(2)
        ->and(json_decode($v2->getRawOriginal('definition'), true)['schema_version'])->toBe(2)
        ->and(json_decode($v1->fresh()->getRawOriginal('definition'), true))->not->toHaveKey('schema_version');

    // The sent report: still on v1, and the paper model, the PDF and the sheet are what they were.
    $after = b2pOutputs($sent, $officer);
    expect($sent->fresh()->form_version_id)->toBe($v1->id)
        ->and($after['model'])->toBe($before['model'])
        ->and($after['text'])->toBe($before['text'])
        ->and($after['sheet'])->toBe($before['sheet'])
        ->and(strlen($after['pdf']))->toBeGreaterThan(2000)
        ->and(str_starts_with($after['pdf'], '%PDF'))->toBeTrue();
    $sectionB = collect($after['model']['blocks'])->where('kind', 'table')->firstWhere('section', 'b');
    $printed = array_map(fn ($r) => array_map(fn ($c) => $c['text'], $r['cells']), $sectionB['rows']);
    foreach ($sent->fresh()->answers['b'] as $row => $value) {
        $def = collect($v1->definition['sections'][1]['rows'])->firstWhere('key', $row);
        expect($printed)->toContain([$def['no'], $def['label']['en'], (string) $value]);
    }

    // A new draft for a period after the publishing gets v2 (D45: a new version applies from the next period);
    // a new draft for the period already open stays on the version that governs it.
    $december = b2pMonth(12);
    $third = $this->makeUser('district_pastor', $this->district('Nansana'));
    expect(b2pIn(fn () => SubmissionService::draft($third, $form, $december))->form_version_id)->toBe($v2->id)
        ->and(b2pIn(fn () => SubmissionService::draft($third, $form, $october))->form_version_id)->toBe($v1->id);

    // The open v1 draft is still on v1 and is sent as it is.
    $resent = b2pSend($open, $otherPastor);
    expect($resent->status)->toBe('submitted')
        ->and($resent->form_version_id)->toBe($v1->id)
        ->and($resent->answers['n']['n_leader_name'])->toBe('B2-N_LEADER_NAME');
});

test('a v1 report reads as v2 through the version it was filled on (L106)', function () {
    $v1 = b2pPublish(__DIR__.'/../../Fixtures/forms-v1/district_monthly.json', true);
    $read = b2pIn(fn () => FormVersion::query()->findOrFail($v1->id))->definition;

    expect($read['schema_version'])->toBe(2)
        ->and($read['sections'][0]['letter'])->toBe('A')
        ->and($read['sections'][0]['title']['en'])->toBe('GENERAL INFORMATION')
        ->and(collect($read['sections'])->pluck('layout'))->not->toContain('sign_off');
});
