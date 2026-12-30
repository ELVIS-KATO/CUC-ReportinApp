<?php

use App\Forms\Calculator;
use App\Forms\Definition;
use App\Models\Church;
use App\Models\DraftFieldEdit;
use App\Models\Form;
use App\Models\FormVersion;
use App\Models\Giver;
use App\Models\Period;
use App\Models\Posting;
use App\Models\Submission;
use App\Models\User;
use App\Services\Export\PaperData;
use App\Services\Forms\FormImpact;
use App\Services\Forms\VersionMove;
use App\Services\Structure\StructureTimeline;
use App\Services\SubmissionService;
use App\Support\Access;
use App\Support\CurrentConference;
use App\Support\Settings\Settings;
use Database\Seeders\ProposedFormsSeeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\IOFactory;

/*
 * Phase 11, the Lead's decisions L322: "Total No. of Participants" counts the named givers once
 * each, and a treasury report of an audited period says so on its list row and its payload.
 */

function p322H(User $user): array
{
    Auth::forgetGuards();
    Settings::instance()->forget();

    return test()->tokenHeaders($user);
}

function p322In(callable $fn): mixed
{
    return app(CurrentConference::class)->within(test()->cuc()->id, $fn);
}

/** A church in Makerere with its treasurer and the published proposal. */
function p322Setup(string $name): array
{
    $district = test()->district('Makerere');
    $church = p322In(fn () => Church::query()->create(['district_id' => $district->id, 'name' => $name, 'type' => 'organised']));
    StructureTimeline::forget();
    $treasurer = test()->makeUser(Access::CHURCH_TREASURER);
    p322In(fn () => Posting::query()->create([
        'user_id' => $treasurer->id, 'post_type' => Posting::TYPE_CHURCH, 'position' => Posting::CHURCH_TREASURER,
        'district_id' => $district->id, 'church_id' => $church->id, 'status' => 'active', 'starts_on' => '2026-01-01',
    ]));
    p322In(fn () => (new ProposedFormsSeeder)->run());
    $form = p322In(fn () => Form::query()->where('key', 'church_weekly')->firstOrFail());

    return [$church, $treasurer, $form];
}

function p322Sabbath(string $date): Period
{
    return Period::withoutGlobalScope('conference')->where('cycle', 'weekly')->where('starts_on', '<=', $date)->where('ends_on', '>=', $date)->firstOrFail();
}

function p322Giver(Church $church, User $treasurer, string $name, string $gender): Giver
{
    return p322In(fn () => Giver::query()->create([
        'conference_id' => $church->conference_id, 'church_id' => $church->id, 'name' => $name, 'name_normalised' => Giver::normalise($name),
        'gender' => $gender, 'notice_version' => 1, 'informed_at' => now(), 'added_by' => $treasurer->id,
    ]));
}

test('participants counts the named givers once each: 5 givers, one of them twice, and 2 loose rows are 5, saved and saved again (L322.1)', function () {
    [$church, $treasurer, $form] = p322Setup('Participants Church');
    $givers = collect([['Nakato Sarah', 'F'], ['Okello John', 'M'], ['Achan Grace', 'F'], ['Mukasa Paul', 'M'], ['Namubiru Ruth', 'F']])
        ->map(fn ($g) => p322Giver($church, $treasurer, $g[0], $g[1]));
    $rows = $givers->map(fn (Giver $g, int $i) => ['giver' => ['giver_id' => $g->id], 'receipt_no' => $i + 1, 'fund_tithe' => 1000])->all();
    $rows[] = ['giver' => ['giver_id' => $givers[0]->id], 'receipt_no' => 6, 'fund_tithe' => 500];
    $rows[] = ['giver' => ['loose' => true], 'receipt_no' => 7, 'fund_tithe' => 300];
    $rows[] = ['giver' => ['loose' => true], 'receipt_no' => 8, 'fund_tithe' => 200];

    $draft = p322In(function () use ($treasurer, $form, $rows) {
        $draft = SubmissionService::draft($treasurer, $form, p322Sabbath('2026-11-14'));
        SubmissionService::saveDraft($draft, ['cash_book' => $rows, 'statement' => ['brought_forward' => 0, 'less_payment' => 0]], [], $treasurer);

        return $draft->refresh();
    });
    expect($draft->answers['participants']['participants'])->toBe(5);

    // The app sends the stored answers back, with the cash book's _totals row: the stored table is keyed.
    expect($draft->answers['cash_book'])->toHaveKey('_totals');
    p322In(fn () => SubmissionService::saveDraft($draft, $draft->answers, [], $treasurer));
    expect($draft->refresh()->answers['participants']['participants'])->toBe(5)
        ->and($this->getJson("/api/v1/submissions/{$draft->id}", p322H($treasurer))->assertOk()->json('submission.answers.participants.participants'))->toBe(5);
});

test('a report of an audited period says closed on its payload and its list row; another week says null (L322.2)', function () {
    [$church, $treasurer, $form] = p322Setup('Closed Rows Church');
    $et = $this->makeUser('executive_treasurer');
    $auditor = $this->makeUser(Access::CHURCH_AUDITOR);
    $this->postJson('/api/v1/auditor-assignments', ['user_id' => $auditor->id, 'church_id' => $church->id, 'starts_on' => '2026-10-01'], p322H($et))->assertCreated();
    [$october, $november] = p322In(fn () => [
        SubmissionService::draft($treasurer, $form, p322Sabbath('2026-10-31')),
        SubmissionService::draft($treasurer, $form, p322Sabbath('2026-11-07')),
    ]);
    $closed = fn (Submission $s) => $this->getJson("/api/v1/submissions/{$s->id}", p322H($treasurer))->assertOk()->json('submission.closed');
    expect($closed($october))->toBeNull();

    $month = Period::withoutGlobalScope('conference')->where('cycle', 'monthly')->where('starts_on', '2026-10-01')->firstOrFail();
    $this->postJson('/api/v1/audit/periods', ['church_id' => $church->id, 'period_id' => $month->id], p322H($auditor))->assertCreated();

    expect($closed($october))->toBe('period_audited')->and($closed($november))->toBeNull();
    $rows = collect($this->getJson('/api/v1/submissions?form=church_weekly', p322H($treasurer))->assertOk()->json('data'))->keyBy('id');
    expect($rows)->toHaveKeys([$october->id, $november->id])
        ->and($rows[$october->id]['closed'])->toBe('period_audited')
        ->and($rows[$november->id]['closed'])->toBeNull();
});

/** Save a church_weekly draft of one Sabbath, with these cash-book rows, and return it fresh. */
function p325Draft(User $treasurer, Form $form, string $sabbath, array $rows): Submission
{
    return p322In(function () use ($treasurer, $form, $sabbath, $rows) {
        $draft = SubmissionService::draft($treasurer, $form, p322Sabbath($sabbath));
        SubmissionService::saveDraft($draft, ['cash_book' => $rows, 'statement' => ['brought_forward' => 0, 'less_payment' => 0]], [], $treasurer);

        return $draft->refresh();
    });
}

/** The cash book's rows in order, without `_totals`. */
function p325Rows(Submission $s): array
{
    return array_values(array_filter($s->answers['cash_book'], fn ($k) => $k !== '_totals', ARRAY_FILTER_USE_KEY));
}

test('a row reads only its own row: a saved cash book with two rows added after _totals stores 1,001, 20,000 and 20,000, and 41,001 in all (L325)', function () {
    [, $treasurer, $form] = p322Setup('Own Row Church');
    $draft = p325Draft($treasurer, $form, '2026-11-14', [['giver' => ['loose' => true], 'receipt_no' => 1, 'fund_sabbath_school' => 1001]]);
    expect($draft->answers['cash_book'])->toHaveKey('_totals');

    // The app adds two rows to the stored object (after its _totals) and sends their cells as paths.
    $answers = $draft->answers;
    $paths = [];
    foreach ([1, 2] as $i) {
        $answers['cash_book'][$i] = ['giver' => ['loose' => true], 'receipt_no' => $i + 1, 'fund_tithe' => 20000];
        array_push($paths, "cash_book.{$i}.giver", "cash_book.{$i}.receipt_no", "cash_book.{$i}.fund_tithe");
    }
    $check = function (Submission $s) {
        $rows = p325Rows($s);
        $totals = $s->answers['cash_book']['_totals'];
        expect(array_map(fn ($r) => $r['receipt_total'] + 0, $rows))->toBe([1001, 20000, 20000])
            ->and($totals['receipt_total'] + 0)->toBe(41001)
            ->and($totals['fund_tithe'] + 0)->toBe(40000)
            ->and($totals['fund_sabbath_school'] + 0)->toBe(1001)
            ->and($totals['combined_lcb'] + 0)->toEqual($rows[0]['combined_lcb'] + 0)
            ->and([$rows[1]['combined_lcb'] ?? 0, $rows[2]['combined_lcb'] ?? 0])->toEqual([0, 0]);
    };
    p322In(fn () => SubmissionService::saveDraft($draft, $answers, [], $treasurer, $paths, $draft->answers_version));
    $check($draft->refresh());

    // Saved again as a whole, with the stale stored values: the same figures.
    p322In(fn () => SubmissionService::saveDraft($draft, $draft->answers, [], $treasurer));
    $check($draft->refresh());
});

test('a cleared middle row of a repeating table is removed, not overwritten by the next row, without and with _totals stored (L327.2)', function () {
    [, $treasurer, $form] = p322Setup('Cleared Row Church');
    $rows = [
        ['giver' => ['loose' => true], 'receipt_no' => 1, 'fund_tithe' => 1000],
        ['giver' => ['loose' => true], 'receipt_no' => 2, 'fund_tithe' => 2000],
        ['giver' => ['loose' => true], 'receipt_no' => 3, 'fund_tithe' => 3000],
    ];
    $clearB = fn () => array_map(fn ($c) => "cash_book.1.{$c}", ['giver', 'receipt_no', 'fund_tithe']);

    foreach (['2026-11-07' => false, '2026-11-14' => true] as $sabbath => $withTotals) {
        $draft = p325Draft($treasurer, $form, $sabbath, $rows);
        $answers = $draft->answers;
        if (! $withTotals) {
            // As first sent: a list of rows, no _totals stored.
            $answers['cash_book'] = p325Rows($draft);
            p322In(fn () => Submission::withoutGlobalScopes()->whereKey($draft->id)->update(['answers' => json_encode($answers)]));
            $draft->refresh();
            expect($draft->answers['cash_book'])->not->toHaveKey('_totals');
        } else {
            expect($draft->answers['cash_book'])->toHaveKey('_totals');
        }
        // The screen clears every cell of the middle row and sends their paths.
        $cleared = p325Rows($draft);
        $cleared[1] = ['giver' => null, 'receipt_no' => null, 'fund_tithe' => null];
        $answers['cash_book'] = $cleared;
        p322In(fn () => SubmissionService::saveDraft($draft, $answers, [], $treasurer, $clearB(), $draft->answers_version));

        $after = p325Rows($draft->refresh());
        expect(array_column($after, 'receipt_no'))->toBe([1, 3])
            ->and(array_map(fn ($r) => $r['fund_tithe'] + 0, $after))->toBe([1000, 3000])
            ->and($draft->answers['cash_book']['_totals']['fund_tithe'] + 0)->toBe(4000);
    }
});

test('removing a middle row of a stored table renumbers its rows and keeps _totals, leaving no gap (L327.2)', function () {
    [, $treasurer, $form] = p322Setup('Removed Row Church');
    $draft = p325Draft($treasurer, $form, '2026-11-14', [
        ['giver' => ['loose' => true], 'receipt_no' => 1, 'fund_tithe' => 1000],
        ['giver' => ['loose' => true], 'receipt_no' => 2, 'fund_tithe' => 2000],
        ['giver' => ['loose' => true], 'receipt_no' => 3, 'fund_tithe' => 3000],
    ]);
    expect($draft->answers['cash_book'])->toHaveKey('_totals');
    // The path names the whole middle row, which the client no longer holds.
    $answers = $draft->answers;
    unset($answers['cash_book'][1]);
    p322In(fn () => SubmissionService::saveDraft($draft, $answers, [], $treasurer, ['cash_book.1'], $draft->answers_version));

    $book = $draft->refresh()->answers['cash_book'];
    expect(array_keys($book))->toBe([0, 1, '_totals'])
        ->and(array_column(p325Rows($draft), 'receipt_no'))->toBe([1, 3])
        ->and($book['_totals']['fund_tithe'] + 0)->toBe(4000);
});

/** The church's assistant treasurer, who fills the same weekly reports (D63). */
function p330Assistant(Church $church): User
{
    $assistant = test()->makeUser(Access::CHURCH_TREASURER);
    p322In(fn () => Posting::query()->create([
        'user_id' => $assistant->id, 'post_type' => Posting::TYPE_CHURCH, 'position' => Posting::ASSISTANT_TREASURER,
        'district_id' => $church->district_id, 'church_id' => $church->id, 'status' => 'active', 'starts_on' => '2026-01-01',
    ]));
    StructureTimeline::forget();

    return $assistant;
}

/** Three loose-cash rows of tithe: 1,000, 2,000 and 3,000, receipts 1 to 3. */
function p330Rows(): array
{
    return array_map(fn ($i) => ['giver' => ['loose' => true], 'receipt_no' => $i, 'fund_tithe' => $i * 1000], [1, 2, 3]);
}

test('a concurrent edit of a row after a cleared middle row is a conflict, not a new part-row (L330.1, D66)', function () {
    [$church, $treasurer, $form] = p322Setup('Concurrent Rows Church');
    $assistant = p330Assistant($church);
    $draft = p325Draft($treasurer, $form, '2026-11-14', p330Rows());
    $base = $draft->answers_version;
    $seen = p325Rows($draft);

    // The treasurer clears the middle row: [A, C] is stored, and rows 1 and 2 count as changed.
    $cleared = $seen;
    $cleared[1] = ['giver' => null, 'receipt_no' => null, 'fund_tithe' => null];
    $this->putJson("/api/v1/submissions/{$draft->id}", [
        'answers' => ['cash_book' => $cleared], 'changed_paths' => ['cash_book.1.giver', 'cash_book.1.receipt_no', 'cash_book.1.fund_tithe'], 'base_version' => $base,
    ], p322H($treasurer))->assertOk();
    $recorded = p322In(fn () => DraftFieldEdit::query()->where('submission_id', $draft->id)->where('user_id', $treasurer->id)->pluck('field_path')->all());
    expect($recorded)->toContain('cash_book.1', 'cash_book.2');

    // The assistant, still on the old [A, B, C], changes C (row 2): a conflict, nothing written there.
    $mine = $seen;
    $mine[2]['fund_tithe'] = 3500;
    $this->putJson("/api/v1/submissions/{$draft->id}", [
        'answers' => ['cash_book' => $mine], 'changed_paths' => ['cash_book.2.fund_tithe'], 'base_version' => $base,
    ], p322H($assistant))->assertStatus(409)->assertJsonPath('error.code', 'draft_conflict')
        ->assertJsonPath('error.details.paths.0.path', 'cash_book.2.fund_tithe')
        ->assertJsonPath('error.details.dropped_rows', []);

    $rows = p325Rows($draft->refresh());
    expect(array_column($rows, 'receipt_no'))->toBe([1, 3])
        ->and(array_map(fn ($r) => $r['fund_tithe'] + 0, $rows))->toBe([1000, 3000]);
});

test('an offline save across a version move that clears a middle row stores [A, C] (L330.2, D45)', function () {
    [, $treasurer, $form] = p322Setup('Moved Version Church');
    $draft = p325Draft($treasurer, $form, '2026-11-14', p330Rows());
    $seen = p325Rows($draft);
    // A later version (the same content) that the draft has since moved to, as a publish moves it (D45).
    $old = p322In(fn () => FormVersion::query()->findOrFail($draft->form_version_id));
    $new = p322In(function () use ($old) {
        $copy = $old->replicate(['alive_key']);
        $copy->version = $old->version + 1;
        $copy->published_at = now();
        $copy->save();

        return $copy;
    });
    p322In(fn () => Submission::query()->whereKey($draft->id)->update(['form_version_id' => $new->id]));

    // The phone was offline on the old version: it clears the middle row and sends its paths.
    $cleared = $seen;
    $cleared[1] = ['giver' => null, 'receipt_no' => null, 'fund_tithe' => null];
    $this->putJson("/api/v1/submissions/{$draft->id}", [
        'answers' => ['cash_book' => $cleared], 'changed_paths' => ['cash_book.1.giver', 'cash_book.1.receipt_no', 'cash_book.1.fund_tithe'],
        'base_version' => $draft->answers_version, 'form_version' => $old->version,
    ], p322H($treasurer))->assertOk();

    $rows = p325Rows($draft->refresh());
    expect($draft->form_version_id)->toBe($new->id)
        ->and(array_column($rows, 'receipt_no'))->toBe([1, 3])
        ->and(array_map(fn ($r) => $r['fund_tithe'] + 0, $rows))->toBe([1000, 3000]);
});

test('the _district block is cleaned like any block, and the rows a dropped row moved are named (L330.4, L330.1)', function () {
    $definition = new Definition([
        'schema_version' => 2, 'key' => 'block_rows', 'title' => ['en' => 'BLOCK ROWS'],
        'cycle' => 'quarterly', 'subject_level' => 'district', 'entry_mode' => 'district',
        'sections' => [['key' => 'church', 'layout' => 'blocks', 'block_sections' => [
            ['key' => 'items', 'layout' => 'repeating_table', 'columns' => [['key' => 'name', 'type' => 'text']]],
        ]]],
    ]);
    $moved = [];
    $args = [$definition, ['church' => [
        '_district' => ['items' => [['name' => 'a'], ['name' => null], ['name' => 'c']]],
        'church_1' => ['items' => [['name' => 'x']]],
    ]], &$moved];
    $out = (new ReflectionMethod(SubmissionService::class, 'dropBlankRows'))->invokeArgs(null, $args);

    expect(p335Bare($out['church']['_district']['items']))->toBe([['name' => 'a'], ['name' => 'c']])
        ->and(p335Bare($out['church']['church_1']['items']))->toBe([['name' => 'x']])
        ->and($moved)->toBe(['church._district.items.1', 'church._district.items.2']);
});

test('a version move renumbers a stored table with a gap: {0, 2, _totals} comes out {0, 1, _totals} with the same rows (L332 N2, D45)', function () {
    [, $treasurer, $form] = p322Setup('Gap Rows Church');
    $current = p322In(fn () => FormImpact::currentPeriod('weekly', (int) $form->conference_id));
    $draft = p322In(function () use ($treasurer, $form, $current) {
        $draft = SubmissionService::draft($treasurer, $form, $current);
        SubmissionService::saveDraft($draft, ['cash_book' => array_slice(p330Rows(), 0, 2), 'statement' => ['brought_forward' => 0, 'less_payment' => 0]], [], $treasurer);

        return $draft->refresh();
    });
    // Older data: the second row stored under key 2.
    $answers = $draft->answers;
    $answers['cash_book'] = [0 => $answers['cash_book'][0], 2 => $answers['cash_book'][1], '_totals' => $answers['cash_book']['_totals']];
    p322In(fn () => Submission::query()->whereKey($draft->id)->update(['answers' => json_encode($answers)]));
    expect(array_keys($draft->refresh()->answers['cash_book']))->toBe([0, 2, '_totals']);

    $old = p322In(fn () => FormVersion::query()->findOrFail($draft->form_version_id));
    $moved = p322In(function () use ($old, $form, $treasurer) {
        $new = $old->replicate(['alive_key']);
        $new->forceFill(['version' => $old->version + 1, 'published_at' => now(), 'applies_from' => null, 'applies_to_current_period' => true])->save();

        return VersionMove::moveDrafts($form, $new, $treasurer);
    });

    $book = $draft->refresh()->answers['cash_book'];
    expect($moved)->toBe(1)
        ->and(array_keys($book))->toBe([0, 1, '_totals'])
        ->and(array_column(p325Rows($draft), 'receipt_no'))->toBe([1, 2])
        ->and(array_map(fn ($r) => $r['fund_tithe'] + 0, p325Rows($draft)))->toBe([1000, 2000])
        ->and($book['_totals']['fund_tithe'] + 0)->toBe(3000);
});

test('an empty declaration table never stands in for the funds remitted cash: grand_total adds funds_remitted.cash (L333)', function () {
    [, $treasurer, $form] = p322Setup('Empty Cash Church');
    $draft = p322In(function () use ($treasurer, $form) {
        $draft = SubmissionService::draft($treasurer, $form, p322Sabbath('2026-11-14'));
        SubmissionService::saveDraft($draft, [
            'cash_book' => [['giver' => ['loose' => true], 'receipt_no' => 1, 'fund_tithe' => 900]],
            'funds_remitted' => ['cash' => 500, 'bankslips_cash' => 300, 'bankslips_cheques' => 100],
            'statement' => ['brought_forward' => 0, 'less_payment' => 0],
        ], [], $treasurer);

        return $draft->refresh();
    });
    // Saved, as stored; and recalculated from answers whose declaration `cash` holds no rows at all.
    $definition = new Definition($draft->formVersion->definition);
    $answers = $draft->answers;
    $answers['cash'] = [];
    $again = Calculator::recalculate($definition, $answers);

    expect($draft->answers['funds_remitted']['grand_total'] + 0)->toBe(900)
        ->and($again['cash'])->toBe([])
        ->and($again['funds_remitted']['grand_total'] + 0)->toBe(900);
});

/** PUT the draft save; returns the response. */
function p334Put(User $user, Submission $draft, array $answers, ?array $paths, ?int $formVersion = null): TestResponse
{
    return test()->putJson("/api/v1/submissions/{$draft->id}", array_filter([
        'answers' => $answers, 'changed_paths' => $paths, 'base_version' => $draft->refresh()->answers_version, 'form_version' => $formVersion,
    ], fn ($v) => $v !== null), p322H($user))->assertOk();
}

/** The save's `dropped_rows`, checked to be a JSON object, as an array. */
function p334Dropped(TestResponse $response): array
{
    $dropped = json_decode($response->getContent())->submission->dropped_rows ?? null;
    expect($dropped)->toBeInstanceOf(stdClass::class);

    return json_decode(json_encode($dropped), true);
}

test('the save names the rows it dropped by id: a cleared middle row is {"cash_book": [<its id>]}; nothing dropped is {} (L334, L335)', function () {
    [, $treasurer, $form] = p322Setup('Dropped Middle Church');
    $draft = p325Draft($treasurer, $form, '2026-11-14', p330Rows());
    $rows = p325Rows($draft);

    // Nothing dropped: an object with no keys, with and without paths.
    $rows[0]['fund_tithe'] = 1100;
    expect(p334Dropped(p334Put($treasurer, $draft, ['cash_book' => $rows], ['cash_book.0.fund_tithe'])))->toBe([]);
    expect(p334Dropped(p334Put($treasurer, $draft, ['cash_book' => $rows, 'statement' => ['brought_forward' => 0, 'less_payment' => 0]], null)))->toBe([]);

    $rows[1] = ['giver' => null, 'receipt_no' => null, 'fund_tithe' => null];
    $response = p334Put($treasurer, $draft, ['cash_book' => $rows], ['cash_book.1.giver', 'cash_book.1.receipt_no', 'cash_book.1.fund_tithe']);
    expect(p334Dropped($response))->toBe(['cash_book' => [p325Rows($draft)[1]['_row']]])
        ->and(array_column(p325Rows($draft->refresh()), 'receipt_no'))->toBe([1, 3]);
});

test('the save names a trailing blank row by its id: [A, B, C, {_row}] is {"cash_book": [<its id>]}, with and without paths (L334, L335)', function () {
    [, $treasurer, $form] = p322Setup('Dropped Trailing Church');
    $draft = p325Draft($treasurer, $form, '2026-11-14', p330Rows());
    $rows = [...p325Rows($draft), ['_row' => 'trailrow01']];

    expect(p334Dropped(p334Put($treasurer, $draft, ['cash_book' => $rows], ['cash_book.3'])))->toBe(['cash_book' => ['trailrow01']]);
    expect(p334Dropped(p334Put($treasurer, $draft, ['cash_book' => $rows, 'statement' => ['brought_forward' => 0, 'less_payment' => 0]], null)))->toBe(['cash_book' => ['trailrow01']])
        ->and(array_column(p325Rows($draft->refresh()), 'receipt_no'))->toBe([1, 2, 3]);
});

test('a block\'s table is named <section>.<block>.<table>, with and without paths (L334)', function () {
    $submission = new Submission;
    $submission->answers = ['church' => ['church_1' => ['items' => [['_row' => 'blockrowa1', 'name' => 'a'], ['_row' => 'blockrowb1', 'name' => 'b']]]]];
    $submission->setRelation('formVersion', new FormVersion(['definition' => [
        'schema_version' => 2, 'key' => 'block_rows', 'title' => ['en' => 'BLOCK ROWS'],
        'cycle' => 'quarterly', 'subject_level' => 'district', 'entry_mode' => 'district',
        'sections' => [['key' => 'church', 'layout' => 'blocks', 'block_sections' => [
            ['key' => 'items', 'layout' => 'repeating_table', 'columns' => [['key' => 'name', 'type' => 'text']]],
        ]]],
    ]]));
    $sent = ['church' => ['church_1' => ['items' => [
        ['_row' => 'blockrowa1', 'name' => 'a'], ['_row' => 'blockrowb1', 'name' => null], ['_row' => 'blockrowc1', 'name' => 'c'],
    ]]]];

    foreach ([['church.church_1.items.1.name', 'church.church_1.items.2'], null] as $paths) {
        $moved = [];
        $dropped = [];
        $out = SubmissionService::applyPaths($submission, $sent, $paths, $moved, $dropped);
        expect($dropped)->toBe(['church.church_1.items' => ['blockrowb1']])
            ->and($out['church']['church_1']['items'])->toBe([['_row' => 'blockrowa1', 'name' => 'a'], ['_row' => 'blockrowc1', 'name' => 'c']]);
    }
});

test('a save across a version move names the rows it dropped, with and without paths (L334, D45)', function () {
    [, $treasurer, $form] = p322Setup('Dropped Moved Church');
    $draft = p325Draft($treasurer, $form, '2026-11-14', p330Rows());
    $seen = p325Rows($draft);
    $old = p322In(fn () => FormVersion::query()->findOrFail($draft->form_version_id));
    $new = p322In(function () use ($old) {
        $copy = $old->replicate(['alive_key']);
        $copy->forceFill(['version' => $old->version + 1, 'published_at' => now()])->save();

        return $copy;
    });
    p322In(fn () => Submission::query()->whereKey($draft->id)->update(['form_version_id' => $new->id]));

    $cleared = $seen;
    $cleared[1] = ['giver' => null, 'receipt_no' => null, 'fund_tithe' => null];
    $response = p334Put($treasurer, $draft, ['cash_book' => $cleared], ['cash_book.1.giver', 'cash_book.1.receipt_no', 'cash_book.1.fund_tithe'], $old->version);
    expect(p334Dropped($response))->toBe(['cash_book' => [$seen[1]['_row']]])
        ->and(array_column(p325Rows($draft->refresh()), 'receipt_no'))->toBe([1, 3]);

    // A whole document from the old screen with an empty last row.
    $whole = [...p325Rows($draft), ['_row' => 'emptyrow01', 'giver' => null, 'receipt_no' => null]];
    $response = p334Put($treasurer, $draft, ['cash_book' => $whole, 'statement' => ['brought_forward' => 0, 'less_payment' => 0]], null, $old->version);
    expect(p334Dropped($response))->toBe(['cash_book' => ['emptyrow01']])
        ->and(array_column(p325Rows($draft->refresh()), 'receipt_no'))->toBe([1, 3]);
});

test('a roll-up form\'s save keeps dropped_rows an object beside rollup_ignored (L334)', function () {
    p322Setup('Rollup Save Church');
    $pastor = $this->makeUser('district_pastor', $this->district('Makerere'));
    $q4 = Period::withoutGlobalScope('conference')->where('cycle', 'quarterly')->where('year', 2026)->where('number', 4)->firstOrFail();
    $id = $this->postJson("/api/v1/forms/stewardship_q/periods/{$q4->id}/draft", [], p322H($pastor))->assertSuccessful()->json('submission.id');
    $answers = $this->getJson("/api/v1/submissions/{$id}", p322H($pastor))->assertOk()->json('submission.answers');

    $saved = $this->putJson("/api/v1/submissions/{$id}", ['answers' => $answers], p322H($pastor))->assertOk();
    $body = json_decode($saved->getContent());
    expect($body->submission->dropped_rows)->toBeInstanceOf(stdClass::class)
        ->and((array) $body->submission->dropped_rows)->toBe([])
        ->and($saved->json())->toHaveKey('rollup_ignored');
});

/** Rows without their `_row` ids (L335), to compare their cells. */
function p335Bare(array $rows): array
{
    return array_map(fn ($r) => is_array($r) ? array_diff_key($r, [SubmissionService::ROW_ID => true]) : $r, $rows);
}

/** The cash book's row ids in order, read fresh. */
function p335Ids(Submission $s): array
{
    return array_column(p325Rows($s->refresh()), SubmissionService::ROW_ID);
}

/** PUT a draft save of the cash book with these paths from this base; the response, not asserted. */
function p335Put(User $user, Submission $draft, array $rows, array $paths, int $base): TestResponse
{
    return test()->putJson("/api/v1/submissions/{$draft->id}", [
        'answers' => ['cash_book' => $rows], 'changed_paths' => $paths, 'base_version' => $base,
    ], p322H($user));
}

/** Draft, save and send one week with these cash-book rows, the warnings acknowledged. */
function p335Send(User $treasurer, Form $form, string $sabbath, array $answers): Submission
{
    return p322In(function () use ($treasurer, $form, $sabbath, $answers) {
        $draft = SubmissionService::draft($treasurer, $form, p322Sabbath($sabbath));
        SubmissionService::saveDraft($draft, [...$answers, 'statement' => ['brought_forward' => 0, 'less_payment' => 0]], [], $treasurer);
        $warnings = array_column(array_filter(SubmissionService::preview($draft->refresh())['violations'], fn ($v) => $v['severity'] === 'warning'), 'id');

        return SubmissionService::submit($draft->refresh(), $treasurer, $warnings);
    });
}

test('every row of a repeating table holds a _row id: a save keeps a valid one and gives one to a row without it, or with a repeated or malformed one; seeded rows have one from the start; GET answers carry it (L335)', function () {
    [, $treasurer, $form] = p322Setup('Row Ids Church');
    $line = fn (int $i, array $id = []) => [...$id, 'giver' => ['loose' => true], 'receipt_no' => $i, 'fund_tithe' => $i * 1000];
    $draft = p325Draft($treasurer, $form, '2026-11-14', [
        $line(1, ['_row' => 'keepmeplz1']), $line(2), $line(3, ['_row' => 'keepmeplz1']), $line(4, ['_row' => 'NOT-AN-ID']),
    ]);
    $ids = p335Ids($draft);
    expect($ids)->toHaveCount(4)->and($ids[0])->toBe('keepmeplz1')
        ->and(array_values(array_unique($ids)))->toBe($ids)
        ->and($ids)->each->toMatch('/^[a-z0-9]{10}$/')
        ->and($draft->answers['cash_book']['_totals'])->not->toHaveKey('_row')
        ->and(array_column(p325Rows($draft), 'receipt_no'))->toBe([1, 2, 3, 4]);

    // Saved again as a whole with the ids it now holds: they stay.
    p322In(fn () => SubmissionService::saveDraft($draft, $draft->answers, [], $treasurer));
    expect(p335Ids($draft))->toBe($ids);
    $this->getJson("/api/v1/submissions/{$draft->id}", p322H($treasurer))->assertOk()
        ->assertJsonPath('submission.answers.cash_book.0._row', 'keepmeplz1')
        ->assertJsonPath('submission.answers.cash_book.3._row', $ids[3]);

    // A new draft's seeded rows (the declaration's notes and coins) hold ids before any save.
    $fresh = p322In(fn () => SubmissionService::draft($treasurer, $form, p322Sabbath('2026-11-07')));
    $seeded = array_filter($fresh->answers['cash'], fn ($k) => $k !== '_totals', ARRAY_FILTER_USE_KEY);
    expect($seeded)->not->toBeEmpty()
        ->and(array_column($seeded, '_row'))->toHaveCount(count($seeded))->each->toMatch('/^[a-z0-9]{10}$/');
});

test('an id path writes the row it names after a co-editor removed another row; a row is removed and added by its id (L335, D66)', function () {
    [$church, $treasurer, $form] = p322Setup('Id Paths Church');
    $assistant = p330Assistant($church);
    $draft = p325Draft($treasurer, $form, '2026-11-14', p330Rows());
    $base = $draft->answers_version;
    $seen = p325Rows($draft);
    [$a, $b, $c] = array_column($seen, '_row');

    // The treasurer removes B by its id: the row is absent from what is sent. A removal is not a blank drop.
    $response = p335Put($treasurer, $draft, [$seen[0], $seen[2]], ["cash_book.~{$b}"], $base)->assertOk();
    expect(p334Dropped($response))->toBe([])->and(p335Ids($draft))->toBe([$a, $c]);

    // The assistant, still on [A, B, C], changes C by its id: C is written, B stays removed.
    $mine = $seen;
    $mine[2]['fund_tithe'] = 3500;
    p335Put($assistant, $draft, $mine, ["cash_book.~{$c}.fund_tithe"], $base)->assertOk();
    $rows = p325Rows($draft->refresh());
    expect(array_column($rows, '_row'))->toBe([$a, $c])
        ->and(array_map(fn ($r) => $r['fund_tithe'] + 0, $rows))->toBe([1000, 3500]);

    // A row named by an id the table does not hold, as a whole row, is added at the end.
    $new = ['_row' => 'newrow0001', 'giver' => ['loose' => true], 'receipt_no' => 4, 'fund_tithe' => 4000];
    p335Put($treasurer, $draft, [...$rows, $new], ['cash_book.~newrow0001'], $draft->answers_version)->assertOk();
    $rows = p325Rows($draft->refresh());
    expect(array_column($rows, '_row'))->toBe([$a, $c, 'newrow0001'])
        ->and(array_column($rows, 'receipt_no'))->toBe([1, 3, 4])
        ->and($draft->answers['cash_book']['_totals']['fund_tithe'] + 0)->toBe(8500);
});

test('a cell path to a row the table no longer holds answers 409 row_removed with removed_rows, whoever removed it; the rest is kept and the row comes back by its whole-row path (L335)', function () {
    [$church, $treasurer, $form] = p322Setup('Removed Id Church');
    $assistant = p330Assistant($church);
    $draft = p325Draft($treasurer, $form, '2026-11-14', p330Rows());
    $base = $draft->answers_version;
    $seen = p325Rows($draft);
    [$a, $b, $c] = array_column($seen, '_row');
    p335Put($treasurer, $draft, [$seen[0], $seen[2]], ["cash_book.~{$b}"], $base)->assertOk();

    // The assistant, on [A, B, C], changes A and B: A is written, B is a conflict and is not written.
    $mine = $seen;
    $mine[0]['fund_tithe'] = 1100;
    $mine[1]['fund_tithe'] = 2500;
    $conflict = p335Put($assistant, $draft, $mine, ["cash_book.~{$a}.fund_tithe", "cash_book.~{$b}.fund_tithe"], $base)
        ->assertStatus(409)->assertJsonPath('error.code', 'draft_conflict')
        ->assertJsonPath('error.details.paths.0.path', "cash_book.~{$b}.fund_tithe")
        ->assertJsonPath('error.details.paths.0.reason', 'row_removed')
        ->assertJsonPath('error.details.paths.0.theirs', null)
        ->assertJsonPath('error.details.paths.0.mine', 2500)
        ->assertJsonPath('error.details.paths.0.by.id', $treasurer->id)
        ->assertJsonPath('error.details.removed_rows', ['cash_book' => [$b]])
        ->assertJsonPath('error.details.dropped_rows', []);
    expect($conflict->json('error.details.paths'))->toHaveCount(1)
        ->and($conflict->json('error.details.paths.0.at'))->toBeString();
    $rows = p325Rows($draft->refresh());
    expect(array_column($rows, '_row'))->toBe([$a, $c])
        ->and(array_map(fn ($r) => $r['fund_tithe'] + 0, $rows))->toBe([1100, 3000]);

    // The one who removed it, from another device whose copy still holds B: the same conflict.
    p335Put($treasurer, $draft, $mine, ["cash_book.~{$b}.receipt_no"], $draft->answers_version)
        ->assertStatus(409)->assertJsonPath('error.details.paths.0.reason', 'row_removed')
        ->assertJsonPath('error.details.paths.0.by.id', $treasurer->id)
        ->assertJsonPath('error.details.removed_rows', ['cash_book' => [$b]]);

    // "Restore my row": the whole row by its id comes back, at the end.
    p335Put($assistant, $draft, $mine, ["cash_book.~{$b}"], (int) $conflict->json('error.details.answers_version'))->assertOk();
    $rows = p325Rows($draft->refresh());
    expect(array_column($rows, '_row'))->toBe([$a, $c, $b])
        ->and(array_map(fn ($r) => $r['fund_tithe'] + 0, $rows))->toBe([1100, 3000, 2500]);
});

test('two people editing different rows of one table at once, each from the same base, both succeed and both rows are right (L335, D66)', function () {
    [$church, $treasurer, $form] = p322Setup('Two Editors Church');
    $assistant = p330Assistant($church);
    $draft = p325Draft($treasurer, $form, '2026-11-14', p330Rows());
    $base = $draft->answers_version;
    $seen = p325Rows($draft);
    [$a, $b, $c] = array_column($seen, '_row');

    $treasurers = $seen;
    $treasurers[0]['fund_tithe'] = 1500;
    $treasurers[] = ['_row' => 'treasrow01', 'giver' => ['loose' => true], 'receipt_no' => 4, 'fund_tithe' => 4000];
    $assistants = $seen;
    $assistants[2]['fund_tithe'] = 3500;
    $assistants[] = ['_row' => 'assisrow01', 'giver' => ['loose' => true], 'receipt_no' => 5, 'fund_tithe' => 5000];

    p335Put($treasurer, $draft, $treasurers, ["cash_book.~{$a}.fund_tithe", 'cash_book.~treasrow01'], $base)->assertOk();
    p335Put($assistant, $draft, $assistants, ["cash_book.~{$c}.fund_tithe", 'cash_book.~assisrow01'], $base)->assertOk();

    $rows = p325Rows($draft->refresh());
    expect(array_column($rows, '_row'))->toBe([$a, $b, $c, 'treasrow01', 'assisrow01'])
        ->and(array_map(fn ($r) => $r['fund_tithe'] + 0, $rows))->toBe([1500, 2000, 3500, 4000, 5000])
        ->and($draft->answers['cash_book']['_totals']['fund_tithe'] + 0)->toBe(16000);
});

test('a row cleared through its id paths is dropped and named by its id, and the drop is recorded by that id (L335, L334)', function () {
    [, $treasurer, $form] = p322Setup('Cleared Id Church');
    $draft = p325Draft($treasurer, $form, '2026-11-14', p330Rows());
    $rows = p325Rows($draft);
    [$a, $b, $c] = array_column($rows, '_row');
    $rows[1] = ['_row' => $b, 'giver' => null, 'receipt_no' => null, 'fund_tithe' => null];

    $response = p334Put($treasurer, $draft, ['cash_book' => $rows], array_map(fn ($col) => "cash_book.~{$b}.{$col}", ['giver', 'receipt_no', 'fund_tithe']));
    expect(p334Dropped($response))->toBe(['cash_book' => [$b]])
        ->and(p335Ids($draft))->toBe([$a, $c])
        ->and(p322In(fn () => DraftFieldEdit::query()->where('submission_id', $draft->id)->where('field_path', "cash_book.~{$b}")->exists()))->toBeTrue();
});

test('a draft keeps text as typed, spaces included; the sent report is trimmed, and a row that held only spaces is dropped (L335)', function () {
    [, $treasurer, $form] = p322Setup('Typed Text Church');
    $draft = p322In(function () use ($treasurer, $form) {
        $draft = SubmissionService::draft($treasurer, $form, p322Sabbath('2026-11-14'));
        SubmissionService::saveDraft($draft, [
            // D97 (P48): "B No." is gone; a cheque's reference is the free text here.
            'cheques' => [['reference' => ' B12  ']],
            'cash_book' => [['giver' => ['loose' => true], 'receipt_no' => 1, 'fund_tithe' => 900]],
            'other_currencies' => [['currency' => '   ']],
            'statement' => ['brought_forward' => 0, 'less_payment' => 0],
        ], [], $treasurer);

        return $draft->refresh();
    });
    $typed = array_values(array_filter($draft->answers['other_currencies'], fn ($k) => $k !== '_totals', ARRAY_FILTER_USE_KEY));
    expect($draft->answers['cheques'][0]['reference'])->toBe(' B12  ')
        ->and(p335Bare($typed))->toBe([['currency' => '   ']]);

    $warnings = array_column(array_filter(p322In(fn () => SubmissionService::preview($draft))['violations'], fn ($v) => $v['severity'] === 'warning'), 'id');
    $sent = p322In(fn () => SubmissionService::submit($draft->refresh(), $treasurer, $warnings));
    expect($sent->status)->toBe('submitted')
        ->and($sent->answers['cheques'][0]['reference'])->toBe('B12')
        ->and(array_filter($sent->answers['other_currencies'] ?? [], fn ($k) => $k !== '_totals', ARRAY_FILTER_USE_KEY))->toBe([]);
});

test('the paper, its PDF and its Excel file print no row id (L335)', function () {
    [, $treasurer, $form] = p322Setup('Print Ids Church');
    $sent = p335Send($treasurer, $form, '2026-11-14', ['cash_book' => p330Rows()]);
    $ids = [...array_column(p325Rows($sent), '_row'), ...array_column(array_filter($sent->answers['cash'] ?? [], fn ($k) => $k !== '_totals', ARRAY_FILTER_USE_KEY), '_row')];
    expect(count($ids))->toBeGreaterThanOrEqual(3);
    $et = $this->makeUser('executive_treasurer');

    $paper = $this->getJson("/api/v1/submissions/{$sent->id}/paper", p322H($et))->assertOk()->json('paper');
    $html = p322In(fn () => view('reports.submission', PaperData::build(
        $sent->loadMissing(['form', 'formVersion', 'period', 'district', 'zone', 'submitter', 'conference']), $et, 'en'))->render());
    $this->get("/api/v1/submissions/{$sent->id}/pdf", p322H($et))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $xlsx = $this->get("/api/v1/submissions/{$sent->id}/xlsx", p322H($et))->assertOk();
    $cells = json_encode(array_map(fn ($sheet) => $sheet->toArray(), IOFactory::load($xlsx->getFile()->getPathname())->getAllSheets()));

    $tables = collect($paper['blocks'])->where('kind', 'table')->keyBy('section');
    // D97 (L342.4): no row number is printed; the third row shows its own receipt number.
    expect(array_column($tables['cash_book']['columns'], 'key'))->not->toContain('_no')
        ->and(array_column($tables['cash_book']['rows'][2]['cells'], 'text')[2])->toBe('3');
    // The key never prints ("header_rows" is the paper's own word), nor any id.
    expect(json_encode($paper))->not->toContain('"_row"')->and($cells)->not->toContain('"_row"');
    foreach (['paper' => json_encode($paper), 'pdf' => $html, 'xlsx' => $cells] as $printed) {
        foreach ($ids as $id) {
            expect($printed)->not->toContain($id);
        }
    }
});

/** PUT a draft save of a cheque's reference and one other-currencies row with spaces around their text (L335.4). */
function p3354Typed(User $treasurer, Submission $draft): TestResponse
{
    return test()->putJson("/api/v1/submissions/{$draft->id}", [
        'answers' => ['cheques' => [['_row' => 'chequeref1', 'reference' => '  B12 ']],
            'other_currencies' => [['_row' => 'usdnotes01', 'currency' => ' USD ', 'denomination' => '100  ']]],
        'changed_paths' => ['cheques.~chequeref1', 'other_currencies.~usdnotes01'],
        'base_version' => $draft->refresh()->answers_version,
    ], p322H($treasurer));
}

test('a draft save through PUT keeps text exactly as typed, leading and trailing spaces included, and GET returns it so (L335.4)', function () {
    [, $treasurer, $form] = p322Setup('Typed Route Church');
    $draft = p325Draft($treasurer, $form, '2026-11-14', p330Rows());

    p3354Typed($treasurer, $draft)->assertOk()->assertJsonPath('submission.answers.cheques.0.reference', '  B12 ');
    $this->getJson("/api/v1/submissions/{$draft->id}", p322H($treasurer))->assertOk()
        ->assertJsonPath('submission.answers.cheques.0.reference', '  B12 ')
        ->assertJsonPath('submission.answers.other_currencies.0._row', 'usdnotes01')
        ->assertJsonPath('submission.answers.other_currencies.0.currency', ' USD ')
        ->assertJsonPath('submission.answers.other_currencies.0.denomination', '100  ');
});

test('the send through POST /submit trims the text the draft kept as typed (L335.4)', function () {
    [, $treasurer, $form] = p322Setup('Trimmed Send Church');
    $draft = p325Draft($treasurer, $form, '2026-11-14', p330Rows());
    p3354Typed($treasurer, $draft)->assertOk();
    $warnings = array_column(array_filter(p322In(fn () => SubmissionService::preview($draft->refresh()))['violations'], fn ($v) => $v['severity'] === 'warning'), 'id');

    $this->postJson("/api/v1/submissions/{$draft->id}/submit", ['acknowledged_warnings' => $warnings], p322H($treasurer))->assertOk()
        ->assertJsonPath('submission.status', 'submitted');
    $this->getJson("/api/v1/submissions/{$draft->id}", p322H($treasurer))->assertOk()
        ->assertJsonPath('submission.answers.cheques.0.reference', 'B12')
        ->assertJsonPath('submission.answers.other_currencies.0.currency', 'USD')
        ->assertJsonPath('submission.answers.other_currencies.0.denomination', '100');
});

/** A value without any `_row`, at any depth: rows as they were stored before L335. */
function p336Strip(mixed $value): mixed
{
    if (! is_array($value)) {
        return $value;
    }
    unset($value['_row']);

    return array_map('p336Strip', $value);
}

/** The stored row of a submission as the database holds it (no model, no casts but the answers'). */
function p336Row(int $id): array
{
    $row = DB::table('submissions')->where('id', $id)->first(['answers', 'answers_version', 'updated_at', 'status']);

    return ['answers' => json_decode((string) $row->answers, true), 'answers_version' => $row->answers_version, 'updated_at' => $row->updated_at, 'status' => $row->status];
}

test('the migration names every stored repeating row, in a draft, a sent report and a block table; run again it changes nothing; versions, timestamps and figures stay (L336.2)', function () {
    [, $treasurer, $form] = p322Setup('Migrated Rows Church');
    $draft = p325Draft($treasurer, $form, '2026-11-07', p330Rows());
    $sent = p335Send($treasurer, $form, '2026-11-14', ['cash_book' => p330Rows()]);
    $blocks = p325Draft($treasurer, $form, '2026-10-31', p330Rows());

    // A version of the form whose blocks section holds a table, for the third report.
    $copy = p322In(function () use ($blocks) {
        $version = FormVersion::query()->findOrFail($blocks->form_version_id);
        $copy = $version->replicate(['alive_key']);
        $copy->forceFill(['version' => $version->version + 10, 'published_at' => null])->save();

        return $copy;
    });
    $definition = $copy->definition;
    $definition['sections'][] = ['key' => 'church', 'layout' => 'blocks', 'block_sections' => [
        ['key' => 'items', 'layout' => 'repeating_table', 'columns' => [['key' => 'name', 'type' => 'text']]],
    ]];
    DB::table('form_versions')->where('id', $copy->id)->update(['definition' => json_encode($definition)]);

    // Rows as stored before L335: no ids. The draft keeps one valid id, and repeats it on its last row.
    $answers = fn (Submission $s) => p336Strip(p336Row($s->id)['answers']);
    $old = $answers($draft);
    $old['cash_book'][0]['_row'] = 'keepmeplz1';
    $old['cash_book'][2]['_row'] = 'keepmeplz1';
    $withBlocks = [...$answers($blocks), 'church' => [
        '_meta' => ['scope' => 'per_church'],
        '_district' => ['_church_name' => 'All churches in the district', 'items' => [['name' => 'a'], ['name' => 'b']]],
        'church_1' => ['_church_id' => 1, 'items' => [['name' => 'x'], '_totals' => ['name' => null]]],
    ]];
    DB::table('submissions')->where('id', $draft->id)->update(['answers' => json_encode($old)]);
    DB::table('submissions')->where('id', $sent->id)->update(['answers' => json_encode($answers($sent))]);
    DB::table('submissions')->where('id', $blocks->id)->update(['answers' => json_encode($withBlocks), 'form_version_id' => $copy->id]);
    $before = array_map(fn (Submission $s) => p336Row($s->id), ['draft' => $draft, 'sent' => $sent, 'blocks' => $blocks]);
    expect(json_encode($before['sent']['answers']))->not->toContain('"_row"');
    $revisions = DB::table('submission_revisions')->count();
    $audits = DB::table('audit_logs')->count();

    $migration = require database_path('migrations/2026_12_30_200008_name_repeating_rows.php');
    $migration->up();
    $after = array_map(fn (Submission $s) => p336Row($s->id), ['draft' => $draft, 'sent' => $sent, 'blocks' => $blocks]);

    $ids = fn (array $rows) => array_column(array_filter($rows, fn ($k) => ! str_starts_with((string) $k, '_'), ARRAY_FILTER_USE_KEY), '_row');
    $named = fn (array $rows) => expect($ids($rows))->toHaveCount(count(array_filter(array_keys($rows), fn ($k) => ! str_starts_with((string) $k, '_'))))
        ->each->toMatch('/^[a-z0-9]{10}$/')
        ->and(array_values(array_unique($ids($rows))))->toBe($ids($rows));
    $named($after['draft']['answers']['cash_book']);
    $named($after['sent']['answers']['cash_book']);
    $named($after['sent']['answers']['cash'] ?? []);
    $named($after['blocks']['answers']['church']['_district']['items']);
    $named($after['blocks']['answers']['church']['church_1']['items']);
    expect($after['draft']['answers']['cash_book'][0]['_row'])->toBe('keepmeplz1')
        ->and($after['draft']['answers']['cash_book'][2]['_row'])->not->toBe('keepmeplz1')
        ->and($after['blocks']['answers']['church']['church_1']['items']['_totals'])->toBe(['name' => null])
        ->and($after['blocks']['answers']['church']['_meta'])->toBe(['scope' => 'per_church'])
        ->and(count($ids($after['sent']['answers']['cash_book'])))->toBe(3);
    foreach (['draft', 'sent', 'blocks'] as $which) {
        // Only the ids were added: every figure, the version, the timestamp and the status are as they were.
        expect(p336Strip($after[$which]['answers']))->toBe(p336Strip($before[$which]['answers']))
            ->and($after[$which]['answers_version'])->toBe($before[$which]['answers_version'])
            ->and($after[$which]['updated_at'])->toBe($before[$which]['updated_at'])
            ->and($after[$which]['status'])->toBe($before[$which]['status']);
    }
    expect(DB::table('submission_revisions')->count())->toBe($revisions)
        ->and(DB::table('audit_logs')->count())->toBe($audits)
        ->and($sent->refresh()->status)->toBe('submitted');

    // Run again: nothing changes.
    (require database_path('migrations/2026_12_30_200008_name_repeating_rows.php'))->up();
    expect(array_map(fn (Submission $s) => p336Row($s->id), ['draft' => $draft, 'sent' => $sent, 'blocks' => $blocks]))->toBe($after);
});
