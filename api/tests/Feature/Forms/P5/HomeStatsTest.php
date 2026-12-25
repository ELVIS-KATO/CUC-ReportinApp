<?php

use App\Models\AuditLog;
use App\Models\District;
use App\Models\Form;
use App\Models\FormHomeStat;
use App\Models\Metric;
use App\Models\Period;
use App\Models\Submission;
use App\Models\User;
use App\Services\Forms\HomeCards;
use App\Services\ReportingRules;
use App\Services\Structure\StructureTimeline;
use App\Support\CurrentConference;
use App\Support\FiscalCalendar;
use App\Support\Settings\Settings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Phase 5, B11 (D41, L149): a form's Home statistics are checked against its metric fields (never a
 * giving field, D2; a table column only with a totals row), saved with before and after in the
 * audit, aggregated from the metrics table of submitted reports, and shown the same way in the
 * builder's preview, the owner's review and the department's dashboard.
 */
beforeEach(function () {
    $this->admin = $this->makeUser('it_admin');
});

function p5hsAs(User $user): array
{
    Auth::forgetGuards();

    return test()->tokenHeaders($user);
}

function p5hsIn(callable $fn): mixed
{
    return app(CurrentConference::class)->within(test()->cuc()->id, $fn);
}

function p5hsStat(string $field, string $kind, string $total, string $label, array $extra = []): array
{
    return array_replace(['field_key' => $field, 'kind' => $kind, 'label' => ['en' => $label], 'total' => $total], $extra);
}

/** A report of a district for the period, with its figures (`field` or `field@row` => value). */
function p5hsReport(string $formKey, Period $period, string $district, array $figures, string $status = 'submitted'): void
{
    p5hsIn(function () use ($formKey, $period, $district, $figures, $status) {
        $form = Form::query()->where('key', $formKey)->firstOrFail();
        $place = District::query()->where('name', $district)->firstOrFail();
        $submission = Submission::query()->create([
            'form_id' => $form->id, 'form_version_id' => $form->current_version_id, 'period_id' => $period->id,
            'subject_type' => 'district', 'district_id' => $place->id, 'zone_id' => $place->zone_id,
            'status' => $status, 'is_late' => false, 'submitted_at' => $status === 'submitted' ? now() : null,
            'reference_no' => "P5HS-{$form->id}-{$period->id}-{$place->id}",
        ]);
        foreach ($figures as $key => $value) {
            [$field, $row] = explode('@', $key) + [1 => null];
            Metric::query()->create([
                'submission_id' => $submission->id, 'form_id' => $form->id, 'period_id' => $period->id,
                'district_id' => $place->id, 'zone_id' => $place->zone_id,
                'field_key' => $field, 'row_key' => $row, 'value_num' => $value,
            ]);
        }
    });
}

/** The quarters started by today, oldest first, and the 2025 fourth quarter (before the fiscal year). */
function p5hsQuarters(): array
{
    return p5hsIn(function () {
        $started = Period::query()->where('cycle', 'quarterly')->where('starts_on', '<=', now()->toDateString())
            ->orderBy('starts_on')->get();
        $old = Period::query()->firstOrCreate(['cycle' => 'quarterly', 'year' => 2025, 'number' => 4], [
            'starts_on' => '2025-10-01', 'ends_on' => '2025-12-31', 'due_on' => '2026-01-10', 'label' => 'Q4 2025',
        ]);

        return [$started->last(), $started[$started->count() - 2], $old];
    });
}

/** A card's `by` as name => value. */
function p5hsBy(array $card): array
{
    return collect($card['by'])->mapWithKeys(fn ($b) => [$b['name'] => (float) $b['value']])->all();
}

/** A card's `by` without the zero entries. */
function p5hsByNonZero(array $card): array
{
    return array_filter(p5hsBy($card), fn ($v) => $v !== 0.0);
}

test('the checks: unknown and non-number fields, giving fields, columns without a totals row, repeats and the limit', function () {
    // A draft with a giving section and a text field: neither can be shown on a Home.
    $definition = $this->getJson('/api/v1/design/forms/youth_q', p5hsAs($this->admin))->json('published.definition');
    $definition['sections'][] = ['key' => 'gv', 'title' => ['en' => 'MEMBERS GIVING'], 'layout' => 'fields', 'personal_data' => 'giving',
        'fields' => [['key' => 'gv_member', 'type' => 'text', 'label' => ['en' => 'Member'], 'member_name' => true], ['key' => 'gv_amount', 'type' => 'integer', 'label' => ['en' => 'Amount']]]];
    $definition['sections'][] = ['key' => 'p5_txt', 'title' => ['en' => 'NOTES'], 'layout' => 'fields',
        'fields' => [['key' => 'p5_note', 'type' => 'text', 'label' => ['en' => 'A note']]]];
    $this->putJson('/api/v1/design/forms/youth_q/draft', ['definition' => $definition], p5hsAs($this->admin))->assertOk();

    $ok = p5hsStat('a.a1', 'kpi', 'sum', 'Clubs');
    $refused = [
        'unknown_field' => [p5hsStat('a.nope', 'kpi', 'sum', 'Nothing')],
        'giving_not_allowed' => [p5hsStat('gv.gv_amount', 'kpi', 'sum', 'Giving')],
    ];
    foreach ($refused as $code => [$stat]) {
        foreach (['put' => 'home-stats', 'post' => 'home-preview'] as $method => $path) {
            $this->json(strtoupper($method), "/api/v1/design/forms/youth_q/{$path}", ['stats' => [$ok, $stat]], p5hsAs($this->admin))
                ->assertStatus(422)->assertJsonPath('error.code', $code)
                ->assertJsonPath('error.details', ['index' => 1, 'field_key' => $stat['field_key']]);
        }
    }
    // A text field is not a number.
    $this->putJson('/api/v1/design/forms/youth_q/home-stats', ['stats' => [p5hsStat('p5_txt.p5_note', 'kpi', 'sum', 'Note')]], p5hsAs($this->admin))
        ->assertStatus(422)->assertJsonPath('error.code', 'unknown_field');
    // A table column without "total": "sum" has no figure to show.
    $this->putJson('/api/v1/design/forms/church_tithe_q/home-stats', ['stats' => [p5hsStat('tithe.pct_of_target', 'kpi', 'average', 'Target')]], p5hsAs($this->admin))
        ->assertStatus(422)->assertJsonPath('error.code', 'no_total_row')
        ->assertJsonPath('error.details', ['index' => 0, 'field_key' => 'tithe.pct_of_target']);
    // The same field twice with the same kind, a kind or total not in the list, more than 20 rows.
    $this->putJson('/api/v1/design/forms/youth_q/home-stats', ['stats' => [$ok, p5hsStat('a.a1', 'kpi', 'latest', 'Again')]], p5hsAs($this->admin))
        ->assertStatus(422)->assertJsonPath('error.code', 'validation_failed')->assertJsonPath('error.details.index', 1);
    foreach ([['kind' => 'pie'], ['total' => 'max'], ['label' => ['en' => '']], ['label' => ['en' => str_repeat('x', 121)]]] as $bad) {
        $this->putJson('/api/v1/design/forms/youth_q/home-stats', ['stats' => [array_merge($ok, $bad)]], p5hsAs($this->admin))
            ->assertStatus(422)->assertJsonPath('error.code', 'validation_failed');
    }
    $this->putJson('/api/v1/design/forms/youth_q/home-stats', ['stats' => array_fill(0, 21, $ok)], p5hsAs($this->admin))
        ->assertStatus(422)->assertJsonPath('error.code', 'validation_failed');
    $this->putJson('/api/v1/design/forms/youth_q/home-stats', [], p5hsAs($this->admin))
        ->assertStatus(422)->assertJsonPath('error.code', 'validation_failed');

    expect(p5hsIn(fn () => FormHomeStat::query()->withTrashed()->count()))->toBe(0)
        ->and(AuditLog::withoutGlobalScope('conference')->where('action', 'form.home_stats.update')->count())->toBe(0);
});

test('saving replaces the list: kept rows keep their id, the others are soft-deleted, each save audited with before and after', function () {
    $first = $this->putJson('/api/v1/design/forms/youth_q/home-stats', ['stats' => [
        p5hsStat('a.a1', 'kpi', 'sum', 'Clubs'),
        p5hsStat('a_membership.total', 'bars_zone', 'latest', 'Members by zone', ['sort' => 5, 'active' => false]),
    ]], p5hsAs($this->admin))->assertOk()->json('stats');
    expect($first)->toHaveCount(2)
        ->and($first[0])->toMatchArray(['field_key' => 'a.a1', 'kind' => 'kpi', 'label' => ['en' => 'Clubs'], 'total' => 'sum', 'sort' => 1, 'active' => true])
        ->and($first[1])->toMatchArray(['field_key' => 'a_membership.total', 'sort' => 5, 'active' => false]);
    $audit = AuditLog::withoutGlobalScope('conference')->where('action', 'form.home_stats.update')->latest('id')->firstOrFail();
    expect($audit->meta)->toBe(['before' => [], 'after' => $first])
        ->and($audit->user_id)->toBe($this->admin->id);

    $second = $this->putJson('/api/v1/design/forms/youth_q/home-stats', ['stats' => [
        p5hsStat('a_membership.total', 'bars_zone', 'sum', 'Members', ['label' => ['en' => 'Members', 'lg' => 'Bammemba'], 'sort' => 1]),
        p5hsStat('b.b3', 'line', 'sum', 'PCM baptisms', ['sort' => 2]),
    ]], p5hsAs($this->admin))->assertOk()->json('stats');
    $kept = collect($second)->firstWhere('field_key', 'a_membership.total');
    expect($kept['id'])->toBe($first[1]['id'])
        ->and($kept)->toMatchArray(['label' => ['en' => 'Members', 'lg' => 'Bammemba'], 'total' => 'sum', 'sort' => 1, 'active' => true])
        ->and(collect($second)->pluck('id'))->not->toContain($first[0]['id']);
    p5hsIn(function () use ($first) {
        expect(FormHomeStat::query()->find($first[0]['id']))->toBeNull()
            ->and(FormHomeStat::query()->withTrashed()->find($first[0]['id'])->trashed())->toBeTrue();
    });
    $audit = AuditLog::withoutGlobalScope('conference')->where('action', 'form.home_stats.update')->latest('id')->firstOrFail();
    expect($audit->meta)->toBe(['before' => $first, 'after' => $second]);
    $this->getJson('/api/v1/design/forms/youth_q', p5hsAs($this->admin))->assertOk()->assertJsonPath('home_stats', $second);

    $this->putJson('/api/v1/design/forms/youth_q/home-stats', ['stats' => []], p5hsAs($this->admin))->assertOk()->assertJsonPath('stats', []);
    expect(p5hsIn(fn () => FormHomeStat::query()->count()))->toBe(0);
});

test('figures: sum, average and latest from the metrics of submitted reports, by period, zone and district', function () {
    [$current, $previous, $old] = p5hsQuarters();
    p5hsReport('youth_q', $previous, 'Makerere', ['a.a1' => '10.0000']);
    p5hsReport('youth_q', $current, 'Makerere', ['a.a1' => '20.0000', 'a_membership.total@_totals' => '40.0000', 'a_membership.total@adventurer' => '999.0000']);
    p5hsReport('youth_q', $previous, 'Wakiso', ['a.a1' => '5.0000', 'a.a2' => '3.0000']);
    p5hsReport('youth_q', $current, 'Masaka', ['a.a1' => '7.0000']);
    // Before the fiscal year: only `latest` carries it in.
    p5hsReport('youth_q', $old, 'Nyendo', ['a.a1' => '100.0000']);
    // A draft never counts.
    p5hsReport('youth_q', $current, 'Entebbe', ['a.a1' => '1000.0000'], 'draft');

    $stats = [
        p5hsStat('a.a1', 'kpi', 'sum', 'Clubs'),
        p5hsStat('a.a1', 'line', 'sum', 'Clubs per quarter'),
        p5hsStat('a.a1', 'bars_zone', 'latest', 'Clubs by zone'),
        p5hsStat('a.a1', 'bars_district', 'sum', 'Clubs by district'),
        p5hsStat('a.a1', 'donut', 'average', 'Average by zone'),
        p5hsStat('a_membership.total', 'kpi', 'sum', 'Members'),
        p5hsStat('a.a2', 'bars_zone', 'sum', 'Leaders by zone'),
        p5hsStat('b.b1', 'kpi', 'latest', 'PCM associations'),
    ];
    $cards = collect($this->postJson('/api/v1/design/forms/youth_q/home-preview', ['stats' => $stats], p5hsAs($this->admin))->assertOk()->json('cards'));
    expect($cards)->toHaveCount(8)
        ->and($cards->every(fn ($c) => $c['sample'] === false && $c['id'] === null && $c['form_key'] === 'youth_q' && $c['unit'] === null))->toBeTrue();
    [$kpi, $line, $zones, $districts, $donut, $members, $leaders, $empty] = $cards->all();

    expect($kpi)->toMatchArray(['label' => 'Clubs', 'period' => ['id' => $current->id, 'label' => $current->label], 'series' => [], 'by' => []])
        ->and($kpi['value'])->toEqual(27)->and($kpi['previous'])->toEqual(15);

    // Each quarter of the fiscal year so far, 0 where no report has the figure.
    $yearStart = p5hsIn(fn () => FiscalCalendar::yearStart(now()->toDateString(), $this->cuc()->id)->toDateString());
    $year = p5hsIn(fn () => Period::query()->where('cycle', 'quarterly')->where('starts_on', '>=', $yearStart)
        ->where('starts_on', '<=', now()->toDateString())->orderBy('starts_on')->pluck('label')->all());
    expect(collect($line['series'])->pluck('label')->all())->toBe($year)
        ->and(collect($line['series'])->mapWithKeys(fn ($p) => [$p['label'] => (float) $p['value']])->filter()->all())
        ->toBe([$previous->label => 15.0, $current->label => 27.0]);

    // latest: Wakiso's earlier report and Nyendo's from before the year still count.
    $zoneOf = fn (string $district) => p5hsIn(fn () => District::query()->with('zone')->where('name', $district)->firstOrFail()->zone->name);
    expect($zones['period'])->toBe(['id' => $current->id, 'label' => $current->label])
        ->and(p5hsByNonZero($zones))->toEqual([$zoneOf('Makerere') => 25.0, $zoneOf('Masaka') => 107.0])
        ->and($zones['value'])->toEqual(132)->and($zones['previous'])->toEqual(115);
    $zoneCount = p5hsIn(fn () => count(HomeCards::conferenceScope($this->cuc()->id, now()->toDateString())[1]));
    expect($zones['by'])->toHaveCount($zoneCount);

    expect(p5hsByNonZero($districts))->toEqual(['Makerere' => 20.0, 'Masaka' => 7.0])
        ->and(p5hsBy($districts))->toHaveKeys(['Wakiso', 'Nyendo', 'Entebbe']);
    expect(p5hsByNonZero($donut))->toEqual([$zoneOf('Makerere') => 20.0, $zoneOf('Masaka') => 7.0])
        ->and($donut['value'])->toEqual(13.5)->and($donut['previous'])->toEqual(7.5);

    // A table column is read from its totals row only.
    expect($members['value'])->toEqual(40)->and($members['previous'])->toBeNull();
    // Bars are drawn for the latest quarter with reports.
    expect($leaders['period'])->toBe(['id' => $previous->id, 'label' => $previous->label])
        ->and(p5hsByNonZero($leaders))->toEqual([$zoneOf('Wakiso') => 3.0]);
    // No report has the figure: no value, the period still named.
    expect($empty)->toMatchArray(['value' => null, 'previous' => null, 'period' => ['id' => $current->id, 'label' => $current->label]]);

    // Nothing was stored by the preview.
    expect(p5hsIn(fn () => FormHomeStat::query()->withTrashed()->count()))->toBe(0);
});

test('the department dashboard shows its forms\' active statistics as the preview draws them; other views have none', function () {
    [$current, $previous] = p5hsQuarters();
    p5hsReport('youth_q', $previous, 'Makerere', ['a.a1' => '4.0000']);
    p5hsReport('youth_q', $current, 'Makerere', ['a.a1' => '6.0000', 'b.b1' => '2.0000']);
    $stats = [
        p5hsStat('b.b1', 'bars_district', 'latest', 'Associations', ['sort' => 2]),
        p5hsStat('a.a1', 'kpi', 'sum', 'Clubs', ['sort' => 1]),
        p5hsStat('a.a1', 'line', 'average', 'Hidden', ['sort' => 3, 'active' => false]),
    ];
    $saved = $this->putJson('/api/v1/design/forms/youth_q/home-stats', ['stats' => $stats], p5hsAs($this->admin))->assertOk()->json('stats');
    $preview = $this->postJson('/api/v1/design/forms/youth_q/home-preview', ['stats' => [$stats[1], $stats[0]]], p5hsAs($this->admin))->assertOk()->json('cards');

    $director = $this->makeUser('departmental_director');
    $this->postToUnit($director, 'youth_chaplaincy_music');
    $dashboard = $this->getJson('/api/v1/dashboard', p5hsAs($director))->assertOk();
    expect($dashboard->json('role_view'))->toBe('department');
    $cards = $dashboard->json('home_stats');
    $savedIds = collect($saved)->keyBy(fn ($s) => $s['field_key'].'|'.$s['kind'])->map(fn ($s) => $s['id']);
    expect(collect($cards)->pluck('label')->all())->toBe(['Clubs', 'Associations'])
        ->and(collect($cards)->pluck('id')->all())->toBe([$savedIds['a.a1|kpi'], $savedIds['b.b1|bars_district']])
        ->and(collect($cards)->map(fn ($c) => array_diff_key($c, ['id' => 1]))->all())
        ->toBe(collect($preview)->map(fn ($c) => array_diff_key($c, ['id' => 1]))->all())
        ->and($cards[0]['value'])->toEqual(6)->and($cards[0]['previous'])->toEqual(4);

    // Another department's director has no statistics of youth_q; officers and pastors have no key.
    $other = $this->makeUser('departmental_director');
    $this->postToUnit($other, 'women_children');
    $this->getJson('/api/v1/dashboard', p5hsAs($other))->assertOk()->assertJsonPath('home_stats', []);
    foreach ([$this->makeUser('president'), $this->makeUser('district_pastor', $this->district('Makerere'))] as $user) {
        expect($this->getJson('/api/v1/dashboard', p5hsAs($user))->assertOk()->json())->not->toHaveKey('home_stats');
    }
    $this->getJson('/api/v1/dashboard?locale=xx', p5hsAs($director))->assertStatus(422);

    // The cards' queries do not grow with the number of statistics or forms.
    $count = function () use ($director) {
        Auth::forgetGuards();
        // Per-request memos start empty, as in production (QueryBudgetTest).
        app()->forgetInstance(ReportingRules::class);
        app()->forgetInstance(StructureTimeline::class);
        $headers = $this->tokenHeaders($director);
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson('/api/v1/dashboard', $headers)->assertOk();
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $n;
    };
    $this->putJson('/api/v1/design/forms/youth_q/home-stats', ['stats' => [
        p5hsStat('a.a1', 'kpi', 'sum', 'Clubs'), p5hsStat('b.b1', 'bars_district', 'latest', 'Associations'),
    ]], p5hsAs($this->admin))->assertOk();
    $count();
    $before = $count();
    $this->putJson('/api/v1/design/forms/youth_q/home-stats', ['stats' => [
        p5hsStat('a.a1', 'kpi', 'sum', 'Clubs'), p5hsStat('b.b1', 'bars_district', 'latest', 'Associations'),
        p5hsStat('a.a2', 'kpi', 'latest', 'Leaders'), p5hsStat('a_membership.total', 'bars_zone', 'sum', 'Members'),
        p5hsStat('c.c1', 'donut', 'latest', 'Chaplains'), p5hsStat('d.d1', 'bars_district', 'average', 'Choirs'),
    ]], p5hsAs($this->admin))->assertOk();
    $this->putJson('/api/v1/design/forms/youth_m/home-stats', ['stats' => [
        p5hsStat('a.a3', 'kpi', 'sum', 'Youth baptisms'), p5hsStat('a.a2', 'bars_zone', 'latest', 'Taking part'),
    ]], p5hsAs($this->admin))->assertOk();
    expect($count())->toBe($before);
});

test('with no submitted report the preview draws a sample of the same shape; money cards carry the currency', function () {
    $stats = [
        p5hsStat('tithe.total_received', 'kpi', 'sum', 'Tithe received'),
        p5hsStat('tithe.total_remitted', 'line', 'sum', 'Remitted'),
        p5hsStat('tithe.outstanding', 'bars_zone', 'sum', 'Outstanding'),
        p5hsStat('tithe.outstanding', 'bars_district', 'latest', 'Outstanding by district'),
    ];
    $cards = $this->postJson('/api/v1/design/forms/church_tithe_q/home-preview', ['stats' => $stats], p5hsAs($this->admin))->assertOk()->json('cards');
    $again = $this->postJson('/api/v1/design/forms/church_tithe_q/home-preview', ['stats' => $stats], p5hsAs($this->admin))->assertOk()->json('cards');
    $currency = p5hsIn(fn () => Settings::instance()->get('money.default_currency', $this->cuc()->id));
    [$districts, $zones] = p5hsIn(fn () => array_map('count', HomeCards::conferenceScope($this->cuc()->id, now()->toDateString())));

    expect($cards)->toBe($again)
        ->and(array_keys($cards[0]))->toBe(['id', 'form_key', 'field_key', 'kind', 'label', 'total', 'value', 'previous', 'period', 'unit', 'series', 'by', 'sample'])
        ->and(collect($cards)->every(fn ($c) => $c['sample'] === true && $c['unit'] === $currency && $c['value'] !== null))->toBeTrue()
        ->and(count($cards[1]['series']))->toBeGreaterThan(1)
        ->and($cards[2]['by'])->toHaveCount($zones)
        ->and($cards[3]['by'])->toHaveCount($districts);

    // The same shape as the real cards.
    [$current] = p5hsQuarters();
    p5hsReport('church_tithe_q', $current, 'Makerere', ['tithe.total_received@_totals' => '1500000.5000']);
    $real = $this->postJson('/api/v1/design/forms/church_tithe_q/home-preview', ['stats' => $stats], p5hsAs($this->admin))->assertOk()->json('cards');
    expect(array_keys($real[0]))->toBe(array_keys($cards[0]))
        ->and($real[0]['sample'])->toBeFalse()
        ->and($real[0]['value'])->toEqual(1500000.5)
        ->and($real[0]['unit'])->toBe($currency);
});

test('statistics staged by an import show in the owner\'s review and apply when the owner approves', function () {
    $file = json_decode($this->get('/api/v1/design/forms/youth_q/export', p5hsAs($this->admin))->assertOk()->getContent(), true);
    $file['settings']['audiences'] = [];
    $file['settings']['home_stats'] = [
        p5hsStat('a.a1', 'kpi', 'sum', 'Clubs', ['sort' => 1, 'active' => true]),
        p5hsStat('a.a2', 'line', 'sum', 'Off', ['sort' => 2, 'active' => false]),
    ];
    $this->post('/api/v1/design/forms/import', ['mode' => 'draft_of', 'key' => 'youth_q',
        'file' => UploadedFile::fake()->createWithContent('youth_q.cucform.json', json_encode($file, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))],
        p5hsAs($this->admin))->assertCreated();
    $this->postJson('/api/v1/design/forms/youth_q/submit-review', [], p5hsAs($this->admin))->assertOk();
    $version = p5hsIn(fn () => Form::query()->where('key', 'youth_q')->firstOrFail()->draftVersion());

    $owner = $this->makeUser('departmental_director');
    $this->postToUnit($owner, 'youth_chaplaincy_music');
    $review = $this->getJson("/api/v1/form-reviews/{$version->id}", p5hsAs($owner))->assertOk();
    expect($review->json('home_stats'))->toBe([])
        ->and(collect($review->json('home_cards'))->pluck('label')->all())->toBe(['Clubs'])
        ->and($review->json('home_cards.0.sample'))->toBeTrue();

    $this->postJson("/api/v1/form-reviews/{$version->id}/approve", ['checksum' => $version->checksum, 'applies_to_current_period' => false], p5hsAs($owner))
        ->assertCreated();
    $live = p5hsIn(fn () => FormHomeStat::query()->orderBy('sort')->get(['field_key', 'kind', 'active'])->toArray());
    expect($live)->toBe([
        ['field_key' => 'a.a1', 'kind' => 'kpi', 'active' => true],
        ['field_key' => 'a.a2', 'kind' => 'line', 'active' => false],
    ]);
    $audit = AuditLog::withoutGlobalScope('conference')->where('action', 'form.home_stats.update')->latest('id')->firstOrFail();
    $approval = AuditLog::withoutGlobalScope('conference')->where('action', 'form.review.approve')->latest('id')->firstOrFail();
    expect($audit->user_id)->toBe($owner->id)
        ->and($audit->meta['before'])->toBe([])
        ->and(collect($audit->meta['after'])->pluck('field_key')->all())->toBe(['a.a1', 'a.a2'])
        ->and($audit->meta['approval_id'])->toBe($approval->meta['approval_id']);
});

test('the Home statistics endpoints are the IT admin\'s only', function () {
    $director = $this->makeUser('departmental_director');
    $this->postToUnit($director, 'youth_chaplaincy_music');
    $body = ['stats' => [p5hsStat('a.a1', 'kpi', 'sum', 'Clubs')]];
    foreach ([$director, $this->makeUser('president'), $this->makeUser('district_pastor', $this->district('Makerere'))] as $user) {
        $this->putJson('/api/v1/design/forms/youth_q/home-stats', $body, p5hsAs($user))->assertForbidden();
        $this->postJson('/api/v1/design/forms/youth_q/home-preview', $body, p5hsAs($user))->assertForbidden();
    }
    expect(p5hsIn(fn () => FormHomeStat::query()->withTrashed()->count()))->toBe(0);
});
