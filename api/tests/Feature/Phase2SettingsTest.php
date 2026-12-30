<?php

use App\Exports\TextSafeValueBinder;
use App\Forms\Calculator;
use App\Forms\Definition;
use App\Models\AuditLog;
use App\Models\Conference;
use App\Models\Department;
use App\Models\Form;
use App\Models\Metric;
use App\Models\Period;
use App\Models\Submission;
use App\Models\User;
use App\Notifications\TemporaryPasswordNotification;
use App\Services\Export\PaperData;
use App\Services\Export\PaperPrint;
use App\Services\PeriodService;
use App\Services\ReportingRules;
use App\Services\SubmissionService;
use App\Services\Translations\Terms;
use App\Support\ConferenceClock;
use App\Support\CurrentConference;
use App\Support\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\TestCase;

/*
 * Phase 2A (docs/p2/DESIGN.md, API_CONTRACT.md "Phase 2A"): settings registry, GET /config,
 * GET /i18n/{locale}, translations, figure sources, the D80 moves, calendar keys.
 */

function p2(TestCase $t, string $method, mixed ...$args): mixed
{
    return (fn () => $this->{$method}(...$args))->call($t);
}

/** A request as a fresh one would see it: no guard or settings memo carried over. */
function p2Fresh(): void
{
    Auth::forgetGuards();
    Settings::instance()->forget();
    app()->forgetInstance(ReportingRules::class);
    app()->forgetInstance(Terms::class);
}

function p2Put(TestCase $t, User $admin, array $values)
{
    p2Fresh();

    return $t->putJson('/api/v1/admin/settings', ['values' => $values], p2($t, 'tokenHeaders', $admin));
}

/** A submitted district report with one _totals metric in the latest started quarter. */
function p2Report(TestCase $t, string $formKey, string $district, string $field, float $value, ?string $row = '_totals', ?int $churchId = null): Submission
{
    $conferenceId = p2($t, 'cuc')->id;

    return app(CurrentConference::class)->within($conferenceId, function () use ($t, $formKey, $district, $field, $value, $row, $churchId) {
        $form = Form::query()->where('key', $formKey)->firstOrFail();
        $quarter = Period::query()->where('cycle', 'quarterly')->where('starts_on', '<=', now()->toDateString())
            ->orderByDesc('year')->orderByDesc('number')->firstOrFail();
        $d = p2($t, 'district', $district);
        $submission = Submission::query()->firstOrCreate(
            ['form_id' => $form->id, 'period_id' => $quarter->id, 'subject_type' => 'district', 'district_id' => $d->id],
            ['form_version_id' => $form->current_version_id, 'zone_id' => $d->zone_id, 'status' => 'submitted',
                'submitted_at' => now(), 'reference_no' => 'P2-'.$form->id.'-'.$d->id],
        );
        Metric::query()->create([
            'submission_id' => $submission->id, 'form_id' => $form->id, 'period_id' => $quarter->id,
            'district_id' => $d->id, 'zone_id' => $d->zone_id, 'church_id' => $churchId,
            'field_key' => $field, 'row_key' => $row, 'value_num' => $value,
        ]);

        return $submission;
    });
}

/** A submitted district report in the latest started quarter, its metrics written by a real recalculation and flattening. */
function p2Submit(TestCase $t, string $formKey, string $district, array $answers): Submission
{
    $conferenceId = p2($t, 'cuc')->id;

    return app(CurrentConference::class)->within($conferenceId, function () use ($t, $formKey, $district, $answers) {
        $form = Form::query()->where('key', $formKey)->firstOrFail();
        $quarter = Period::query()->where('cycle', 'quarterly')->where('starts_on', '<=', ConferenceClock::today())
            ->orderByDesc('year')->orderByDesc('number')->firstOrFail();
        $d = p2($t, 'district', $district);
        $definition = new Definition($form->currentVersion->definition);
        $answers = Calculator::recalculate($definition, $answers);
        $submission = Submission::query()->create([
            'form_id' => $form->id, 'period_id' => $quarter->id, 'subject_type' => 'district', 'district_id' => $d->id,
            'form_version_id' => $form->current_version_id, 'zone_id' => $d->zone_id, 'status' => 'submitted',
            'submitted_at' => now(), 'reference_no' => 'P2S-'.$form->id.'-'.$d->id, 'answers' => $answers,
        ]);
        SubmissionService::writeMetrics($submission, $definition, $answers);

        return $submission;
    });
}

/** One church row of the statistical report whose end-of-quarter membership (stats.6) is $members. */
function p2StatsRow(int $members): array
{
    return ['3c' => $members, '4a' => 0, '4b' => 0, '4c' => 0, '4d' => 0, '5a' => 0, '5b' => 0, '5c' => 0, '5d' => 0, '5e' => 0];
}

function p2Kpi(array $dashboard, string $key): array
{
    return collect($dashboard['kpis'])->firstWhere('key', $key);
}

beforeEach(function () {
    $this->admin = $this->makeUser('it_admin');
    $this->president = $this->makeUser('president');
});

// ---------------------------------------------------------------- GET /config

test('GET /config answers without sign-in, adds signed_in with a valid token and ignores a bad one', function () {
    p2Fresh();
    $public = $this->getJson('/api/v1/config')->assertOk();
    $public->assertJsonPath('organisation.name', 'Central Uganda Conference')
        ->assertJsonPath('organisation.short_name', 'CUC')
        ->assertJsonPath('organisation.app_name', 'CUC Reporting')
        ->assertJsonPath('organisation.logo_url', null)
        ->assertJsonPath('languages.enabled', ['en', 'lg'])
        ->assertJsonPath('languages.default', 'en')
        ->assertJsonMissingPath('signed_in');
    expect($public->json('translations_version'))->toBeString()->not->toBe('');

    p2Fresh();
    $this->getJson('/api/v1/config', ['Authorization' => 'Bearer 999|not-a-token'])->assertOk()->assertJsonMissingPath('signed_in');

    p2Fresh();
    $this->getJson('/api/v1/config', $this->tokenHeaders($this->president))->assertOk()
        ->assertJsonPath('signed_in.currency', ['code' => 'UGX', 'symbol' => 'USh', 'decimals' => 0])
        ->assertJsonPath('signed_in.calendar.timezone', 'Africa/Kampala')
        ->assertJsonPath('signed_in.calendar.week_start', 'sunday')
        ->assertJsonPath('signed_in.calendar.fiscal_year_start_month', 1)
        ->assertJsonPath('signed_in.denominations.UGX', [50000, 20000, 10000, 5000, 2000, 1000, 500, 200, 100, 50])
        // Phase 11 (L304.1): CUC's funds are seeded; fourteen since Hope Channel and Hope TV are one (D100).
        ->assertJsonPath('signed_in.fund_columns.0.key', 'tithe')
        ->assertJsonCount(14, 'signed_in.fund_columns');

    // D76: a temporary-password account still gets the signed-in part (no report data in it).
    $temporary = $this->makeUser('district_pastor', null, 'district_pastor', ['must_change_password' => true, 'password_temporary_until' => now()->addDay()]);
    p2Fresh();
    $this->getJson('/api/v1/config', $this->tokenHeaders($temporary))->assertOk()->assertJsonPath('signed_in.currency.code', 'UGX');
});

// ---------------------------------------------------------------- GET /i18n

test('GET /i18n/en has every term, other languages only saved values, with an ETag and 304', function () {
    p2Fresh();
    $en = $this->getJson('/api/v1/i18n/en')->assertOk();
    expect($en->json('term'))->toMatchArray([
        'level.zone.one' => 'Zone', 'level.zone.other' => 'Zones', 'level.station.one' => 'Station',
        'level.district.one' => 'District', 'level.church.other' => 'Churches',
        'role.district_pastor' => 'District Pastor', 'department.health_ministries' => 'Health Ministries',
    ])->and($en->json('app'))->toBe([]);
    $etag = $en->headers->get('ETag');
    expect($etag)->toBe('"'.$en->json('version').'"');

    p2Fresh();
    $this->getJson('/api/v1/i18n/en', ['If-None-Match' => $etag])->assertStatus(304);
    p2Fresh();
    $this->getJson('/api/v1/i18n/lg')->assertOk()->assertJsonPath('term', [])->assertJsonPath('app', []);
    p2Fresh();
    $this->getJson('/api/v1/i18n/fr')->assertNotFound();
});

// ---------------------------------------------------------------- settings registry

test('the settings screen lists the registry and saves values all or nothing, auditing old and new', function () {
    p2Fresh();
    $groups = collect($this->getJson('/api/v1/admin/settings', $this->tokenHeaders($this->admin))->assertOk()->json('groups'));
    // L254.1: the privacy notice's group comes last; phase 11's treasury group and phase 10's `app`
    // (L278, the store links) come before it (L339.1).
    expect($groups->pluck('key')->all())->toBe(['organisation', 'calendar', 'money', 'languages', 'dashboard', 'session', 'security', 'backups', 'treasury', 'app', 'privacy']);
    $items = $groups->pluck('items')->flatten(1)->keyBy('key');
    expect($items['org.short_name']['value'])->toBe('CUC')
        ->and($items['org.short_name']['default'])->toBe('')
        ->and($items['calendar.week_start']['applies'])->toBe('next_period')
        ->and($items['dashboard.figures']['value']['membership'])->toBe(['form_key' => 'secretary_stats_q', 'field_key' => 'stats.6']);

    // One bad value: nothing is saved.
    p2Put($this, $this->admin, ['org.short_name' => 'KCC', 'session.web_idle_minutes_other' => 2])
        ->assertStatus(422)->assertJsonPath('error.details.0.field', 'values.session.web_idle_minutes_other');
    // Phase 9: the old idle setting is gone from the registry.
    p2Put($this, $this->admin, ['session.idle_timeout_minutes' => 30])->assertStatus(422);
    p2Put($this, $this->admin, ['org.nope' => 'x'])->assertStatus(422);
    p2Put($this, $this->admin, ['org.logo' => 'x'])->assertStatus(422);
    p2Fresh();
    expect(Settings::instance()->get('org.short_name', $this->cuc()->id))->toBe('CUC');

    p2Put($this, $this->admin, ['org.short_name' => 'KCC', 'org.app_name' => 'KCC Reports'])->assertOk();
    $audit = AuditLog::query()->where('action', 'settings.update')->where('meta->key', 'org.short_name')->latest('id')->firstOrFail();
    expect($audit->meta)->toMatchArray(['key' => 'org.short_name', 'old' => 'CUC', 'new' => 'KCC'])
        ->and($audit->user_id)->toBe($this->admin->id);

    p2Fresh();
    $this->getJson('/api/v1/config')->assertJsonPath('organisation.short_name', 'KCC')->assertJsonPath('organisation.app_name', 'KCC Reports');

    // The default language must stay enabled.
    p2Put($this, $this->admin, ['languages.enabled' => ['lg']])->assertStatus(422);

    // Officers do not manage settings.
    p2Fresh();
    $this->putJson('/api/v1/admin/settings', ['values' => ['org.short_name' => 'X']], $this->tokenHeaders($this->president))->assertForbidden();
});

test('the letterhead and wording settings change GET /config, the PDF and the Excel export', function () {
    p2Put($this, $this->admin, [
        'org.letterhead.address' => 'P.O. Box 123, Kampala',
        'org.letterhead.email' => 'office@example.test',
        'pdf.footer_text' => 'Printed by {short_name} ({name})',
        'pdf.office_use_label' => '— {short_name} use only',
    ])->assertOk();
    p2Put($this, $this->admin, ['org.letterhead.email' => 'not an email'])->assertStatus(422);

    p2Fresh();
    $this->getJson('/api/v1/config')->assertJsonPath('organisation.letterhead.address', 'P.O. Box 123, Kampala')
        ->assertJsonPath('organisation.letterhead.email', 'office@example.test');

    $submission = p2Report($this, 'secretary_stats_q', 'Makerere', 'stats.6', 10);
    p2Fresh();
    $data = app(CurrentConference::class)->within($this->cuc()->id, fn () => PaperData::build($submission->fresh(), null));
    $pdf = app(CurrentConference::class)->within($this->cuc()->id, fn () => view('reports.submission', $data)->render());
    $xlsx = app(CurrentConference::class)->within($this->cuc()->id, fn () => paperSheetText($data));
    expect($pdf)->toContain('P.O. Box 123, Kampala')->toContain('office@example.test')
        ->toContain('Printed by CUC (Central Uganda Conference) — reference')
        ->not->toContain('CUC reporting system')
        ->and($xlsx)->toContain('P.O. Box 123, Kampala');

    p2Fresh();
    $this->get("/api/v1/submissions/{$submission->id}/pdf", $this->tokenHeaders($this->president))->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');
    p2Fresh();
    $this->get("/api/v1/submissions/{$submission->id}/pdf?locale=fr", $this->tokenHeaders($this->president))->assertStatus(422);
});

test('the default CUC prints read exactly as before phase 2', function () {
    $submission = p2Report($this, 'secretary_stats_q', 'Wakiso', 'stats.6', 10);
    p2Fresh();
    $data = app(CurrentConference::class)->within($this->cuc()->id, fn () => PaperData::build($submission->fresh(), null));
    $pdf = app(CurrentConference::class)->within($this->cuc()->id, fn () => view('reports.submission', $data)->render());
    expect($data['letterhead']['conference'])->toBe('Central Uganda Conference')
        ->and($data['letterhead']['lines'])->toBe([])
        ->and($pdf)->toContain('Generated from the CUC reporting system — reference P2-')
        ->toContain('<b>District:</b>');
});

// ---------------------------------------------------------------- terms and translations

test('a level name saved as a term changes /i18n and the printed forms; missing Luganda falls back to English', function () {
    p2Fresh();
    $this->putJson('/api/v1/admin/translations', ['namespace' => 'term', 'locale' => 'en', 'entries' => [
        ['key' => 'level.district.one', 'value' => 'Parish'],
    ]], $this->tokenHeaders($this->admin))->assertOk()->assertJson(['saved' => 1, 'removed' => 0]);
    p2Fresh();
    $this->putJson('/api/v1/admin/translations', ['namespace' => 'term', 'locale' => 'lg', 'entries' => [
        ['key' => 'level.zone.one', 'value' => 'Zooni'],
    ]], $this->tokenHeaders($this->admin))->assertOk();
    p2Fresh();
    $this->putJson('/api/v1/admin/translations', ['namespace' => 'term', 'locale' => 'en', 'entries' => [
        ['key' => 'department.health_ministries', 'value' => 'Health'],
    ]], $this->tokenHeaders($this->admin))->assertStatus(422);
    p2Fresh();
    $this->putJson('/api/v1/admin/translations', ['namespace' => 'term', 'locale' => 'en', 'entries' => [
        ['key' => 'level.parish.one', 'value' => 'X'],
    ]], $this->tokenHeaders($this->admin))->assertStatus(422)->assertJsonPath('error.details.0.field', 'entries.0.key');

    p2Fresh();
    expect($this->getJson('/api/v1/i18n/en')->assertOk()->json('term')['level.district.one'])->toBe('Parish');
    p2Fresh();
    $this->getJson('/api/v1/i18n/lg')->assertJsonPath('term', ['level.zone.one' => 'Zooni']);

    $submission = p2Report($this, 'secretary_stats_q', 'Makerere', 'stats.6', 10);
    p2Fresh();
    $en = app(CurrentConference::class)->within($this->cuc()->id, fn () => PaperData::build($submission->fresh(), null, 'en'));
    expect(app(CurrentConference::class)->within($this->cuc()->id, fn () => view('reports.submission', $en)->render()))->toContain('<b>Parish:</b>')
        ->and(app(CurrentConference::class)->within($this->cuc()->id, fn () => paperSheetText($en)))->toContain('Parish:');
    // Luganda print: no Luganda for "district" saved, so the English term is used.
    $lg = app(CurrentConference::class)->within($this->cuc()->id, fn () => PaperData::build($submission->fresh(), null, 'lg'));
    $levels = app(CurrentConference::class)->within($this->cuc()->id, fn () => PaperPrint::extras($lg)['level_names']);
    expect($levels['district'])->toBe('Parish')->and($levels['zone'])->toBe('Zooni');

    $audit = AuditLog::query()->where('action', 'translations.update')->latest('id')->firstOrFail();
    expect($audit->meta['namespace'])->toBe('term')->and($audit->meta['changes'][0]['key'])->toBe('level.zone.one');

    // The list shows English and Luganda side by side, with the missing filter.
    p2Fresh();
    $list = collect($this->getJson('/api/v1/admin/translations?namespace=term&missing=1', $this->tokenHeaders($this->admin))->assertOk()->json('data'));
    expect($list->pluck('key'))->not->toContain('level.zone.one')->toContain('level.district.one');
});

test('a form label translation is an overlay on the form, the report and its print; the version never changes', function () {
    $form = Form::withoutGlobalScope('conference')->where('conference_id', $this->cuc()->id)->where('key', 'secretary_stats_q')->firstOrFail();
    $versions = DB::table('form_versions')->where('form_id', $form->id)->count();
    $definitionBefore = DB::table('form_versions')->where('id', $form->current_version_id)->value('definition');

    p2Fresh();
    $rows = collect($this->getJson('/api/v1/admin/translations?namespace=form&form_key=secretary_stats_q', $this->tokenHeaders($this->admin))->assertOk()->json('data'));
    $row = $rows->firstWhere('key', 'sections.stats.columns.6.label');
    expect($row['default']['en'])->toBeString()->and($row['missing'])->toBeTrue();

    p2Fresh();
    $this->putJson('/api/v1/admin/translations', ['namespace' => 'form', 'form_key' => 'secretary_stats_q', 'locale' => 'lg', 'entries' => [
        ['key' => 'sections.stats.columns.6.label', 'value' => 'Bammemba bonna'],
    ]], $this->tokenHeaders($this->admin))->assertOk();
    p2Fresh();
    $this->putJson('/api/v1/admin/translations', ['namespace' => 'form', 'form_key' => 'secretary_stats_q', 'locale' => 'lg', 'entries' => [
        ['key' => 'sections.nope.label', 'value' => 'x'],
    ]], $this->tokenHeaders($this->admin))->assertStatus(422);

    p2Fresh();
    $definition = $this->getJson('/api/v1/forms/secretary_stats_q', $this->tokenHeaders($this->president))->assertOk()->json('definition');
    $column = collect(collect($definition['sections'])->firstWhere('key', 'stats')['columns'])->firstWhere('key', '6');
    expect($column['label']['lg'])->toBe('Bammemba bonna')->and($column['label']['en'])->toBe($row['default']['en']);

    $submission = p2Report($this, 'secretary_stats_q', 'Makerere', 'stats.6', 10);
    p2Fresh();
    $shown = $this->getJson("/api/v1/submissions/{$submission->id}", $this->tokenHeaders($this->president))->assertOk();
    $shownColumn = collect(collect($shown->json('submission.definition.sections'))->firstWhere('key', 'stats')['columns'])->firstWhere('key', '6');
    expect($shownColumn['label']['lg'])->toBe('Bammemba bonna');

    p2Fresh();
    $lg = app(CurrentConference::class)->within($this->cuc()->id, fn () => PaperData::build($submission->fresh(), null, 'lg'));
    expect(json_encode($lg['blocks']))->toContain('Bammemba bonna');
    $en = app(CurrentConference::class)->within($this->cuc()->id, fn () => PaperData::build($submission->fresh(), null, 'en'));
    expect(json_encode($en['blocks']))->not->toContain('Bammemba bonna');

    expect(DB::table('form_versions')->where('form_id', $form->id)->count())->toBe($versions)
        ->and(DB::table('form_versions')->where('id', $form->current_version_id)->value('definition'))->toBe($definitionBefore);
});

// ---------------------------------------------------------------- figure sources (D81)

test('a figure reads a scalar field where the metric has no row and a table column from its totals row', function () {
    // Real submissions: answers recalculated and flattened exactly as a submit does (no hand-made rows).
    p2Submit($this, 'secretary_stats_q', 'Makerere', ['stats' => [
        'r1' => p2StatsRow(100), 'r2' => p2StatsRow(20),
    ]]);
    p2Submit($this, 'sabbath_school_q', 'Makerere', ['a' => ['a1' => 7]]);
    $metric = fn (string $field) => Metric::withoutGlobalScope('conference')->where('field_key', $field)->get(['row_key', 'value_num'])
        ->map(fn ($m) => [$m->row_key, (float) $m->value_num])->all();
    expect($metric('a.a1'))->toBe([[null, 7.0]])
        ->and(collect($metric('stats.6'))->firstWhere(0, '_totals'))->toBe(['_totals', 120.0]);

    // CUC's source: the stats.6 column, read from its totals row.
    p2Fresh();
    $before = p2Kpi($this->getJson('/api/v1/dashboard', $this->tokenHeaders($this->president))->assertOk()->json(), 'membership');
    expect((float) $before['value'])->toBe(120.0);

    // A scalar field: read where the metric has no row (it has no totals row).
    $figures = Settings::instance()->get('dashboard.figures', $this->cuc()->id);
    p2Put($this, $this->admin, ['dashboard.figures' => [...$figures, 'membership' => ['form_key' => 'sabbath_school_q', 'field_key' => 'a.a1']]])->assertOk();
    p2Fresh();
    $after = p2Kpi($this->getJson('/api/v1/dashboard', $this->tokenHeaders($this->president))->assertOk()->json(), 'membership');
    expect((float) $after['value'])->toBe(7.0);
});

test('bad figure sources are refused: a column without a totals row, a row on a scalar field, wrong kinds', function () {
    $put = fn (array $figures) => p2Put($this, $this->admin, ['dashboard.figures' => $figures]);
    $put(['tithe_received' => ['form_key' => 'church_tithe_q', 'field_key' => 'tithe.prev_total']])->assertStatus(422)
        ->assertJsonPath('error.details.0.field', 'values.dashboard.figures');
    $put(['membership' => ['form_key' => 'sabbath_school_q', 'field_key' => 'a.a1', 'row_key' => '_totals']])->assertStatus(422);
    $put(['tithe_received' => ['form_key' => 'secretary_stats_q', 'field_key' => 'stats.6']])->assertStatus(422);
    $put(['membership' => ['form_key' => 'no_such_form', 'field_key' => 'x.y']])->assertStatus(422);
    $put(['membership' => ['form_key' => 'secretary_stats_q', 'field_key' => 'stats.nope']])->assertStatus(422);
    $put(['made_up' => ['form_key' => 'secretary_stats_q']])->assertStatus(422);
    $put(['church_grid' => ['form_key' => 'womens_ministries_q']])->assertStatus(422);
});

test('the settings screen offers exactly the figure sources and assembled forms PUT accepts', function () {
    p2Fresh();
    $items = collect($this->getJson('/api/v1/admin/settings', $this->tokenHeaders($this->admin))->assertOk()->json('groups'))
        ->pluck('items')->flatten(1)->keyBy('key');
    // L193: one shared list of fields; each number or money figure offers those whose `fits` holds its kind.
    $shared = collect($items['dashboard.figures']['options']['fields']);
    $options = collect($items['dashboard.figures']['options']['figures'])->keyBy('figure');
    expect($options->keys()->all())->toBe(['membership', 'baptisms', 'seventh_sabbath', 'tithe_received', 'tithe_remitted',
        'statistics_report', 'church_grid', 'presidents_report', 'district_monthly_report',
        // Phase 6 (L168, L169)
        'membership_opening', 'gain_profession', 'gain_letters', 'gain_adjustments', 'loss_letters', 'loss_deaths',
        'loss_apostasy', 'loss_missing', 'loss_adjustments', 'tithe_received_m1', 'tithe_received_m2', 'tithe_received_m3',
        'tithe_remitted_m1', 'tithe_remitted_m2', 'tithe_remitted_m3', 'tithe_target']);

    $offered = fn (string $figure) => $shared->filter(fn ($f) => in_array($options[$figure]['kind'], $f['fits'], true))->values();
    expect($options['membership'])->toBe(['figure' => 'membership', 'kind' => 'number'])
        ->and($shared->pluck('fits')->flatten()->unique()->sort()->values()->all())->toBe(['money', 'number'])
        ->and($shared->count())->toBe($shared->unique(fn ($f) => $f['form_key'].'|'.$f['field_key'])->count());
    $membership = $offered('membership');
    expect($membership->first(fn ($f) => $f['field_key'] === 'stats.6'))->toMatchArray([
        'form_key' => 'secretary_stats_q', 'field_key' => 'stats.6', 'kind' => 'total', 'label' => ['en' => 'At End Of Quarter'],
    ])->and($membership->first(fn ($f) => $f['form_key'] === 'sabbath_school_q' && $f['field_key'] === 'a.a1')['kind'])->toBe('scalar')
        ->and($membership->first(fn ($f) => $f['field_key'] === 'stats.dept_reports'))->toBeNull()   // no totals row
        ->and($membership->first(fn ($f) => $f['field_key'] === 'head.coordinator_name'))->toBeNull(); // text
    $money = $offered('tithe_received');
    expect($money->pluck('field_key'))->toContain('tithe.total_received')->not->toContain('tithe.prev_total')->not->toContain('stats.6')
        ->and($options['membership'])->not->toHaveKey('forms')
        ->and($options['statistics_report'])->not->toHaveKey('fields')
        ->and($options['statistics_report'])->not->toHaveKey('fits');
    expect(collect($options['church_grid']['forms'])->pluck('form_key')->all())->toContain('church_monthly')->toContain('secretary_stats_q')
        ->not->toContain('womens_ministries_q');

    // Every offered field is accepted by PUT.
    foreach ($membership->take(5)->merge($money->take(3)) as $field) {
        $figure = $money->contains($field) ? 'tithe_received' : 'membership';
        p2Put($this, $this->admin, ['dashboard.figures' => [$figure => ['form_key' => $field['form_key'], 'field_key' => $field['field_key']]]])->assertOk();
    }

    // L197: every form compiles, so the assembled forms setting left the registry.
    expect($items)->not->toHaveKey('exports.assembled_forms');
});

test('the dashboard money unit is the conference currency', function () {
    p2Fresh();
    $kpi = p2Kpi($this->getJson('/api/v1/dashboard', $this->tokenHeaders($this->president))->assertOk()->json(), 'tithe');
    expect($kpi['unit'])->toBe('UGX');
});

test('the assembled export is the compiled one for every form; its setting is gone (L197)', function () {
    $period = Period::withoutGlobalScope('conference')->where('conference_id', $this->cuc()->id)->where('cycle', 'quarterly')->firstOrFail();
    p2Fresh();
    $this->get("/api/v1/forms/womens_ministries_q/periods/{$period->id}/assembled.xlsx", $this->tokenHeaders($this->president))->assertOk();
    p2Fresh();
    $this->get("/api/v1/forms/youth_q/periods/{$period->id}/assembled.xlsx", $this->tokenHeaders($this->president))->assertOk();

    p2Put($this, $this->admin, ['exports.assembled_forms' => ['youth_q']])->assertStatus(422); // no such setting any more
});

// ---------------------------------------------------------------- money

test('fund columns are validated and shown in GET /config; denominations need a currency of the conference', function () {
    p2Put($this, $this->admin, ['money.fund_columns' => [
        ['key' => 'building', 'label' => ['en' => 'Building fund'], 'kind' => 'local', 'order' => 2, 'active' => true],
        ['key' => 'tithe', 'label' => ['en' => 'Tithe', 'lg' => 'Ekimu eky\'ekkumi'], 'kind' => 'trust', 'order' => 1, 'active' => true],
    ]])->assertOk();
    p2Fresh();
    $this->getJson('/api/v1/config', $this->tokenHeaders($this->president))
        ->assertJsonPath('signed_in.fund_columns.0.key', 'tithe')
        ->assertJsonPath('signed_in.fund_columns.1.label.en', 'Building fund');

    p2Put($this, $this->admin, ['money.fund_columns' => [['key' => 'x', 'label' => ['en' => 'X'], 'kind' => 'other', 'order' => 1, 'active' => true]]])->assertStatus(422);
    p2Put($this, $this->admin, ['money.fund_columns' => [
        ['key' => 'x', 'label' => ['en' => 'X'], 'kind' => 'local', 'order' => 1, 'active' => true],
        ['key' => 'x', 'label' => ['en' => 'Y'], 'kind' => 'local', 'order' => 2, 'active' => true],
    ]])->assertStatus(422);
    p2Put($this, $this->admin, ['money.denominations' => ['KES' => [100]]])->assertStatus(422);
    p2Put($this, $this->admin, ['money.denominations' => ['UGX' => [100, 50000, 100]]])->assertStatus(422);
    p2Put($this, $this->admin, ['money.denominations' => ['UGX' => [100, 50000]]])->assertOk();
    p2Fresh();
    expect(Settings::instance()->get('money.denominations', $this->cuc()->id))->toBe(['UGX' => [50000, 100]]);
});

// ---------------------------------------------------------------- logo (FINDINGS §5)

test('the logo upload refuses SVG and gives an absolute URL for PNG', function () {
    Storage::fake('public');
    p2Fresh();
    $svg = UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
    $this->post('/api/v1/admin/settings/logo', ['logo' => $svg], $this->tokenHeaders($this->admin))->assertStatus(422);

    p2Fresh();
    $url = $this->post('/api/v1/admin/settings/logo', ['logo' => UploadedFile::fake()->image('logo.png', 64, 64)], $this->tokenHeaders($this->admin))
        ->assertOk()->json('logo_url');
    expect($url)->toStartWith('http');
    p2Fresh();
    $this->getJson('/api/v1/config')->assertJsonPath('organisation.logo_url', $url);
    expect(AuditLog::query()->where('action', 'settings.update')->where('meta->key', 'org.logo')->exists())->toBeTrue();

    p2Fresh();
    $this->deleteJson('/api/v1/admin/settings/logo', [], $this->tokenHeaders($this->admin))->assertOk()->assertJsonPath('logo_url', null);
});

// ---------------------------------------------------------------- session, timezone, references, template

test('the idle timeout of an officer web session comes from session.web_idle_minutes_privileged', function () {
    p2Put($this, $this->admin, ['session.web_idle_minutes_privileged' => 10])->assertOk();
    $token = $this->president->createToken('idle');
    DB::table('personal_access_tokens')->where('id', $token->accessToken->id)->update(['last_used_at' => now()->subMinutes(20)]);
    p2Fresh();
    $this->getJson('/api/v1/me', ['Authorization' => 'Bearer '.$token->plainTextToken])->assertStatus(401)
        ->assertJsonPath('error.code', 'session_expired');

    $fresh = $this->president->createToken('idle2');
    DB::table('personal_access_tokens')->where('id', $fresh->accessToken->id)->update(['last_used_at' => now()->subMinutes(5)]);
    p2Fresh();
    $this->getJson('/api/v1/me', ['Authorization' => 'Bearer '.$fresh->plainTextToken])->assertOk();
});

test('the conference clock reads calendar.timezone', function () {
    $id = $this->cuc()->id;
    p2Fresh();
    expect(ConferenceClock::timezone($id))->toBe('Africa/Kampala');
    p2Put($this, $this->admin, ['calendar.timezone' => 'Asia/Tokyo'])->assertOk();
    p2Fresh();
    expect(ConferenceClock::timezone($id))->toBe('Asia/Tokyo')
        ->and(ConferenceClock::now($id)->getTimezone()->getName())->toBe('Asia/Tokyo');
    p2Put($this, $this->admin, ['calendar.timezone' => 'Mars/Olympus'])->assertStatus(422);
});

test('new reference numbers use org.reference_prefix; issued ones never change', function () {
    $issued = p2Report($this, 'secretary_stats_q', 'Makerere', 'stats.6', 1);
    $next = p2Report($this, 'secretary_stats_q', 'Wakiso', 'stats.6', 1);
    $reference = fn () => app(CurrentConference::class)->within($this->cuc()->id, fn () => SubmissionService::referenceNo($next->fresh(['conference', 'period', 'district'])));
    p2Fresh();
    expect($reference())->toStartWith('CUC-');

    p2Put($this, $this->admin, ['org.reference_prefix' => 'sda-{short_name}'])->assertOk();
    p2Fresh();
    expect($reference())->toStartWith('SDA-CUC-')
        ->and($issued->fresh()->reference_no)->toBe('P2-'.$issued->form_id.'-'.$issued->district_id);
});

test('the church import template uses the conference own first zone and district', function () {
    p2Fresh();
    $csv = $this->get('/api/v1/admin/churches/import/template', $this->tokenHeaders($this->admin))->assertOk()->getContent();
    $zone = DB::table('zones')->where('conference_id', $this->cuc()->id)->whereNull('deleted_at')->orderBy('sort')->orderBy('id')->first();
    $district = DB::table('districts')->where('zone_id', $zone->id)->whereNull('deleted_at')->orderBy('name')->first();
    expect($csv)->toBe("zone_code,district,church_name,type,active\n{$zone->code},{$district->name},{$district->name} Church,organised,1\n");
});

test('the submission payload names the department key', function () {
    $submission = p2Report($this, 'youth_q', 'Makerere', 'p2.x', 1);
    p2Fresh();
    $this->getJson("/api/v1/submissions/{$submission->id}", $this->tokenHeaders($this->president))->assertOk()
        ->assertJsonPath('submission.department.key', 'youth_chaplaincy_music');
});

// ---------------------------------------------------------------- calendar: from the next period (L7)

test('a week-start change applies from the next weekly period and re-dates only later periods', function () {
    $id = $this->cuc()->id;
    $today = ConferenceClock::today($id);
    $current = Period::withoutGlobalScope('conference')->where('conference_id', $id)->where('cycle', 'weekly')
        ->where('starts_on', '<=', $today)->orderByDesc('starts_on')->firstOrFail();
    $next = Period::withoutGlobalScope('conference')->where('conference_id', $id)->where('cycle', 'weekly')
        ->where('starts_on', '>', $today)->orderBy('starts_on')->firstOrFail();

    $res = p2Put($this, $this->admin, ['calendar.week_start' => 'monday'])->assertOk();
    $item = collect($res->json('groups'))->pluck('items')->flatten(1)->firstWhere('key', 'calendar.week_start');
    expect($item['value'])->toBe('sunday')->and($item['pending'])->toBe(['value' => 'monday', 'applies_from' => $next->starts_on->toDateString()]);

    $currentAfter = Period::withoutGlobalScope('conference')->whereKey($current->id)->firstOrFail();
    expect($currentAfter->starts_on->toDateString())->toBe($current->starts_on->toDateString());
    $redated = Period::withoutGlobalScope('conference')->where('conference_id', $id)->where('cycle', 'weekly')
        ->where('year', $next->year)->where('number', $next->number)->firstOrFail();
    // The transition week (S1): from the day after the last Sunday week, to the Sunday after its Sabbath.
    expect($redated->id)->not->toBe($next->id)
        ->and($redated->starts_on->toDateString())->toBe($next->starts_on->toDateString())
        ->and($redated->ends_on->dayOfWeek)->toBe(0)          // Sunday
        ->and($redated->label)->toBe($next->label);           // still named by its Sabbath
    $following = Period::withoutGlobalScope('conference')->where('conference_id', $id)->where('cycle', 'weekly')
        ->where('starts_on', '>', $redated->starts_on)->orderBy('starts_on')->firstOrFail();
    expect($following->starts_on->dayOfWeek)->toBe(1)->and($following->ends_on->dayOfWeek)->toBe(0); // Monday to Sunday
    $audit = AuditLog::query()->where('action', 'settings.update')->where('meta->key', 'calendar.week_start')->latest('id')->firstOrFail();
    expect($audit->meta['applies_from'])->toBe($next->starts_on->toDateString());
});

test('a week-start change is refused when a later period already has a report', function () {
    $id = $this->cuc()->id;
    $next = Period::withoutGlobalScope('conference')->where('conference_id', $id)->where('cycle', 'weekly')
        ->where('starts_on', '>', ConferenceClock::today($id))->orderBy('starts_on')->firstOrFail();
    $form = Form::withoutGlobalScope('conference')->where('conference_id', $id)->where('key', 'youth_q')->firstOrFail();
    $district = $this->district('Makerere');
    Submission::withoutGlobalScope('conference')->create([
        'conference_id' => $id, 'form_id' => $form->id, 'form_version_id' => $form->current_version_id, 'period_id' => $next->id,
        'subject_type' => 'district', 'district_id' => $district->id, 'zone_id' => $district->zone_id, 'status' => 'draft',
    ]);
    p2Put($this, $this->admin, ['calendar.week_start' => 'monday'])->assertStatus(422)->assertJsonPath('error.code', 'period_in_use');
    p2Fresh();
    expect(Settings::instance()->get('calendar.week_start', $id))->toBe('sunday')
        ->and(Settings::instance()->pending('calendar.week_start', $id))->toBeNull();
});

test('a fiscal-year change applies from the next fiscal year with a short transition year', function () {
    $id = $this->cuc()->id;
    $nextYear = (int) ConferenceClock::now($id)->year + 1;
    p2Put($this, $this->admin, ['calendar.fiscal_year_start_month' => 4])->assertOk();
    p2Fresh();
    expect(Settings::instance()->get('calendar.fiscal_year_start_month', $id))->toBe(1)
        ->and(Settings::instance()->pending('calendar.fiscal_year_start_month', $id))->toBe(['value' => 4, 'applies_from' => "{$nextYear}-01-01"]);

    $annual = Period::withoutGlobalScope('conference')->where('conference_id', $id)->where('cycle', 'annual')
        ->where('year', $nextYear)->orderBy('number')->get();
    expect($annual->map(fn ($p) => [$p->number, $p->starts_on->toDateString(), $p->ends_on->toDateString()])->all())->toBe([
        [1, "{$nextYear}-01-01", "{$nextYear}-03-31"],
        [2, "{$nextYear}-04-01", ($nextYear + 1).'-03-31'],
    ]);
    expect($annual[0]->label)->toBe("Jan – Mar {$nextYear}")
        ->and($annual[1]->label)->toBe("Year {$nextYear}/".substr((string) ($nextYear + 1), -2));
    // This year's annual period is untouched.
    $thisYear = Period::withoutGlobalScope('conference')->where('conference_id', $id)->where('cycle', 'annual')->where('year', $nextYear - 1)->firstOrFail();
    expect($thisYear->starts_on->toDateString())->toBe(($nextYear - 1).'-01-01');
});

// ---------------------------------------------------------------- review fixes (2A)

/** Every weekly period from $from on, oldest first, as [starts_on, ends_on]. */
function p2Weeks(int $conferenceId, string $from): array
{
    return Period::withoutGlobalScope('conference')->where('conference_id', $conferenceId)->where('cycle', 'weekly')
        ->where('ends_on', '>=', $from)->orderBy('starts_on')->get()
        ->map(fn (Period $p) => [$p->starts_on->toDateString(), $p->ends_on->toDateString()])->all();
}

/** No day is in two weeks and none is in no week. */
function p2AssertContinuous(array $weeks): void
{
    foreach (array_slice($weeks, 1, null, true) as $i => [$start]) {
        expect($start)->toBe(CarbonImmutable::parse($weeks[$i - 1][1])->addDay()->toDateString());
    }
}

test('Sunday to Monday: the transition week has 8 days, from applies_from, with no gap or overlap (S1)', function () {
    $id = $this->cuc()->id;
    $today = ConferenceClock::today($id);
    $res = p2Put($this, $this->admin, ['calendar.week_start' => 'monday'])->assertOk();
    $from = collect($res->json('groups'))->pluck('items')->flatten(1)->firstWhere('key', 'calendar.week_start')['pending']['applies_from'];

    $weeks = p2Weeks($id, $today);
    p2AssertContinuous($weeks);
    $transition = collect($weeks)->firstWhere(0, $from);
    expect($transition)->not->toBeNull()
        ->and(CarbonImmutable::parse($from)->dayOfWeek)->toBe(0)                                     // a Sunday
        ->and(CarbonImmutable::parse($transition[0])->diffInDays(CarbonImmutable::parse($transition[1])))->toEqual(7.0); // 8 days
    $after = collect($weeks)->filter(fn ($w) => $w[0] > $from)->values();
    expect($after->every(fn ($w) => CarbonImmutable::parse($w[0])->dayOfWeek === 1 && CarbonImmutable::parse($w[1])->dayOfWeek === 0))->toBeTrue();
});

test('Monday to Sunday: the transition week has 6 days, from applies_from, with no gap or overlap (S1)', function () {
    $id = $this->cuc()->id;
    // Monday weeks in force from the start: every weekly period from this year on is dated by it.
    Settings::instance()->write($id, 'calendar.week_start', ['history' => [['value' => 'monday', 'from' => null]]]);
    Period::withoutGlobalScope('conference')->where('conference_id', $id)->where('cycle', 'weekly')
        ->where('year', '>=', (int) ConferenceClock::now($id)->year)->get()->each->delete();
    app(CurrentConference::class)->within($id, fn () => PeriodService::generate($id));
    $today = ConferenceClock::today($id);
    p2AssertContinuous(p2Weeks($id, $today));

    $res = p2Put($this, $this->admin, ['calendar.week_start' => 'sunday'])->assertOk();
    $item = collect($res->json('groups'))->pluck('items')->flatten(1)->firstWhere('key', 'calendar.week_start');
    expect($item['value'])->toBe('monday');
    $from = $item['pending']['applies_from'];

    $weeks = p2Weeks($id, $today);
    p2AssertContinuous($weeks);
    $transition = collect($weeks)->firstWhere(0, $from);
    expect($transition)->not->toBeNull()
        ->and(CarbonImmutable::parse($from)->dayOfWeek)->toBe(1)                                     // a Monday
        ->and(CarbonImmutable::parse($transition[0])->diffInDays(CarbonImmutable::parse($transition[1])))->toEqual(5.0); // 6 days
    $after = collect($weeks)->filter(fn ($w) => $w[0] > $from)->values();
    expect($after->every(fn ($w) => CarbonImmutable::parse($w[0])->dayOfWeek === 0 && CarbonImmutable::parse($w[1])->dayOfWeek === 6))->toBeTrue();
});

test('a fiscal-year change saved twice keeps the last one; going back to January cancels it without an old == new audit', function () {
    $id = $this->cuc()->id;
    $nextYear = (int) ConferenceClock::now($id)->year + 1;
    $annual = fn () => Period::withoutGlobalScope('conference')->where('conference_id', $id)->where('cycle', 'annual')
        ->where('year', $nextYear)->orderBy('number')->get()->map(fn ($p) => [$p->number, $p->starts_on->toDateString(), $p->ends_on->toDateString()])->all();

    p2Put($this, $this->admin, ['calendar.fiscal_year_start_month' => 4])->assertOk();
    p2Put($this, $this->admin, ['calendar.fiscal_year_start_month' => 7])->assertOk();
    p2Fresh();
    expect(Settings::instance()->pending('calendar.fiscal_year_start_month', $id))->toBe(['value' => 7, 'applies_from' => "{$nextYear}-01-01"])
        ->and($annual())->toBe([[1, "{$nextYear}-01-01", "{$nextYear}-06-30"], [2, "{$nextYear}-07-01", ($nextYear + 1).'-06-30']]);

    $audits = fn () => AuditLog::query()->where('action', 'settings.update')->where('meta->key', 'calendar.fiscal_year_start_month')->orderBy('id')->get();
    expect($audits()->last()->meta)->toMatchArray(['old' => 1, 'new' => 7, 'pending_replaced' => 4]);

    // The same pending value again changes nothing and writes nothing.
    p2Put($this, $this->admin, ['calendar.fiscal_year_start_month' => 7])->assertOk();
    expect($audits())->toHaveCount(2);

    p2Put($this, $this->admin, ['calendar.fiscal_year_start_month' => 1])->assertOk();
    p2Fresh();
    expect(Settings::instance()->pending('calendar.fiscal_year_start_month', $id))->toBeNull()
        ->and($annual())->toBe([[1, "{$nextYear}-01-01", "{$nextYear}-12-31"]]);
    $cancel = $audits()->last()->meta;
    expect($cancel)->toMatchArray(['old' => 7, 'new' => 1, 'pending_cancelled' => true, 'applies_from' => "{$nextYear}-01-01"])
        ->and($audits()->filter(fn ($a) => $a->meta['old'] == $a->meta['new']))->toBeEmpty();
});

test('GET /config omits signed_in for a pending or suspended account and serves a demo token the demo conference', function () {
    foreach (['pending', 'suspended'] as $status) {
        $user = $this->makeUser('district_pastor', null, 'district_pastor', ['status' => $status]);
        p2Fresh();
        $this->getJson('/api/v1/config', $this->tokenHeaders($user))->assertOk()->assertJsonMissingPath('signed_in')
            ->assertJsonPath('organisation.name', 'Central Uganda Conference');
    }

    Artisan::call('demo:reset');
    $demo = Conference::query()->where('is_demo', true)->firstOrFail();
    $demoUser = User::query()->where('conference_id', $demo->id)->where('status', 'approved')->firstOrFail();
    p2Fresh();
    $this->getJson('/api/v1/config', $this->tokenHeaders($demoUser))->assertOk()
        ->assertJsonPath('organisation.name', $demo->name)
        ->assertJsonPath('organisation.short_name', (string) Settings::instance()->get('org.short_name', $demo->id))
        ->assertJsonPath('signed_in.currency.code', (string) $demo->default_currency);
    expect($demo->name)->not->toBe('Central Uganda Conference');
});

test('GET /i18n/lg is 404 once Luganda is not enabled', function () {
    p2Put($this, $this->admin, ['languages.enabled' => ['en']])->assertOk();
    p2Fresh();
    $this->getJson('/api/v1/i18n/lg')->assertNotFound();
    p2Fresh();
    $this->getJson('/api/v1/i18n/en')->assertOk();
});

test('translations_version changes when a department is renamed', function () {
    p2Fresh();
    $before = $this->getJson('/api/v1/config')->assertOk()->json('translations_version');
    Department::withoutGlobalScope('conference')->where('conference_id', $this->cuc()->id)->orderBy('id')->firstOrFail()
        ->update(['name' => 'Renamed Ministries']);
    p2Fresh();
    expect($this->getJson('/api/v1/config')->assertOk()->json('translations_version'))->not->toBe($before);
});

test('the reference prefix is at most 32 characters once filled (S6)', function () {
    $long = 'Greater Lake Victoria And Islands Field Conference'; // 43 letters once spaces go
    p2Put($this, $this->admin, ['org.name' => $long, 'org.reference_prefix' => '{name}'])->assertStatus(422)
        ->assertJsonPath('error.details.0.field', 'values.org.reference_prefix');

    p2Put($this, $this->admin, ['org.reference_prefix' => '{name}'])->assertOk();
    p2Put($this, $this->admin, ['org.name' => $long])->assertOk(); // a later rename: the prefix is cut, never refused
    p2Fresh();
    $prefix = Settings::instance()->referencePrefix($this->cuc()->id);
    expect($prefix)->toBe(substr('GREATERLAKEVICTORIAANDISLANDSFIELDCONFERENCE', 0, 32))->and(strlen($prefix))->toBe(32);
});

test('the logo: dimension limit, the old file removed after the update, DELETE audited and the file removed (S9)', function () {
    Storage::fake('public');
    $headers = fn () => [p2Fresh(), $this->tokenHeaders($this->admin)][1];
    $this->post('/api/v1/admin/settings/logo', ['logo' => UploadedFile::fake()->image('big.png', 2001, 10)], $headers())->assertStatus(422);

    $this->post('/api/v1/admin/settings/logo', ['logo' => UploadedFile::fake()->image('a.png', 40, 40)], $headers())->assertOk();
    $first = $this->cuc()->fresh()->logo_path;
    $this->post('/api/v1/admin/settings/logo', ['logo' => UploadedFile::fake()->image('b.png', 40, 40)], $headers())->assertOk();
    $second = $this->cuc()->fresh()->logo_path;
    Storage::disk('public')->assertMissing($first);
    Storage::disk('public')->assertExists($second);

    $this->deleteJson('/api/v1/admin/settings/logo', [], $headers())->assertOk()->assertJsonPath('logo_url', null);
    Storage::disk('public')->assertMissing($second);
    expect($this->cuc()->fresh()->logo_path)->toBeNull();
    $audit = AuditLog::query()->where('action', 'settings.update')->where('meta->key', 'org.logo')->latest('id')->firstOrFail();
    expect($audit->meta)->toMatchArray(['old' => $second, 'new' => null]);
});

test('the data step clears SVG logos and deletes their files, leaving other logos alone (S9)', function () {
    Storage::fake('public');
    $cuc = $this->cuc();
    Storage::disk('public')->put("brand/{$cuc->id}/old.SVG", '<svg/>');
    DB::table('conferences')->where('id', $cuc->id)->update(['logo_path' => "brand/{$cuc->id}/old.SVG"]);
    Artisan::call('demo:reset');
    $demo = Conference::query()->where('is_demo', true)->firstOrFail();
    Storage::disk('public')->put("brand/{$demo->id}/logo.png", 'png');
    DB::table('conferences')->where('id', $demo->id)->update(['logo_path' => "brand/{$demo->id}/logo.png"]);

    (require database_path('migrations/2026_12_24_300003_clear_svg_logos.php'))->up();

    expect(DB::table('conferences')->where('id', $cuc->id)->value('logo_path'))->toBeNull()
        ->and(DB::table('conferences')->where('id', $demo->id)->value('logo_path'))->toBe("brand/{$demo->id}/logo.png");
    Storage::disk('public')->assertMissing("brand/{$cuc->id}/old.SVG");
    Storage::disk('public')->assertExists("brand/{$demo->id}/logo.png");
});

test('Excel exports never turn a value into a formula; numbers stay numbers (S3)', function () {
    $submission = p2Submit($this, 'sabbath_school_q', 'Makerere', [
        'head' => ['coordinator_name' => '=1+1', 'coordinator_contact' => '+1'], 'a' => ['a1' => 7, 'a2' => '-1'],
    ]);
    p2Put($this, $this->admin, ['org.letterhead.address' => '-1'])->assertOk();
    p2Fresh();
    $this->putJson('/api/v1/admin/translations', ['namespace' => 'term', 'locale' => 'en', 'entries' => [['key' => 'level.district.one', 'value' => '@x']]],
        $this->tokenHeaders($this->admin))->assertOk();
    p2Fresh();
    $this->putJson('/api/v1/admin/translations', ['namespace' => 'form', 'form_key' => 'sabbath_school_q', 'locale' => 'en',
        'entries' => [['key' => 'title', 'value' => '=HYPERLINK("http://example.test","x")']]], $this->tokenHeaders($this->admin))->assertOk();

    p2Fresh();
    $response = $this->get("/api/v1/submissions/{$submission->id}/xlsx", $this->tokenHeaders($this->president))->assertOk();
    $sheet = IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet();
    $cells = [];
    foreach ($sheet->getRowIterator() as $row) {
        foreach ($row->getCellIterator() as $cell) {
            if ($cell->getValue() !== null && $cell->getValue() !== '') {
                $cells[] = [(string) $cell->getValue(), $cell->getDataType()];
            }
        }
    }
    $type = fn (string $value) => collect($cells)->first(fn ($c) => $c[0] === $value)[1] ?? null;
    expect(collect($cells)->where(1, 'f')->all())->toBe([])
        ->and($type('=1+1'))->toBe('s')
        ->and($type('+1'))->toBe('s')
        ->and($type('-1'))->toBe('s')
        ->and($type('=HYPERLINK("http://example.test","x")'))->toBe('s')
        // The level name prints inside the meta line ("Period: … · @x: Makerere …"), as text.
        ->and(collect($cells)->first(fn ($c) => str_contains($c[0], '@x: '))[1] ?? null)->toBe('s')
        ->and($type('7'))->toBe('n');

    // The binder itself, as every export uses it (config excel.value_binder.default).
    expect(config('excel.value_binder.default'))->toBe(TextSafeValueBinder::class);
    $book = new Spreadsheet;
    $book->setValueBinder(new TextSafeValueBinder);
    $s = $book->getActiveSheet();
    foreach (['A1' => '=1+1', 'A2' => '+1', 'A3' => '-1', 'A4' => '@x', 'A5' => '120', 'A6' => 45.5, 'A7' => 3, 'A8' => '0772000111', 'A9' => '1,250,000'] as $at => $v) {
        $s->setCellValue($at, $v);
    }
    expect(collect(range(1, 9))->map(fn ($r) => $s->getCell("A{$r}")->getDataType())->all())->toBe(['s', 's', 's', 's', 'n', 'n', 'n', 's', 's'])
        ->and($s->getCell('A1')->getStyle()->getQuotePrefix())->toBeTrue()
        ->and($s->getCell('A5')->getValue())->toBe(120)
        ->and($s->getCell('A8')->getValue())->toBe('0772000111');
});

test('the temporary-password email names the app and the timezone from settings', function () {
    p2Put($this, $this->admin, ['org.app_name' => 'Field Reports', 'calendar.timezone' => 'Asia/Tokyo'])->assertOk();
    p2Fresh();
    $user = $this->makeUser('district_pastor');
    $mail = (new TemporaryPasswordNotification(now()->addHours(72)))->toMail($user);
    $text = implode(' ', [$mail->subject, ...$mail->introLines]);
    expect($text)->toContain('Field Reports')->toContain('Asia/Tokyo')
        ->toContain(now()->addHours(72)->setTimezone('Asia/Tokyo')->format('j M Y, H:i'))
        ->not->toContain('CUC Reporting')->not->toContain('Kampala');
});

test('one-line settings refuse control characters, so the backup header stays one comment line', function () {
    p2Put($this, $this->admin, ['org.app_name' => "Reports\nDROP TABLE users"])->assertStatus(422)
        ->assertJsonPath('error.details.0.field', 'values.org.app_name');
    p2Put($this, $this->admin, ['org.letterhead.address' => "P.O. Box 1\nKampala"])->assertOk();
});
