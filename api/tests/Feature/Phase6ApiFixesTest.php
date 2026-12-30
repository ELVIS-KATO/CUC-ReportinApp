<?php

use App\Forms\Calculator;
use App\Forms\Checks;
use App\Forms\Completeness;
use App\Forms\Definition;
use App\Models\AuditLog;
use App\Models\Church;
use App\Models\Delegation;
use App\Models\District;
use App\Models\DraftFieldEdit;
use App\Models\EditRequest;
use App\Models\Form;
use App\Models\FormVersion;
use App\Models\Metric;
use App\Models\Period;
use App\Models\Posting;
use App\Models\Setting;
use App\Models\Submission;
use App\Models\SubmissionRevision;
use App\Models\SubmissionRow;
use App\Models\User;
use App\Models\Zone;
use App\Services\Forms\VersionMove;
use App\Services\ReportingRules;
use App\Services\SubmissionService;
use App\Support\CurrentConference;
use App\Support\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/*
 * Phase 6 API fixes (L192, L193, L194): the paper prints the warnings of the version shown; the
 * list export takes `district=`; N/A marks change by path and a marked field has no value; an
 * edit from an old version answers 409 edit_conflict; warning notes are checked; giving shown in
 * an action's response is audited; the dry run keeps to the sections the editor sees; one 403
 * envelope; past due by the conference's today; My Forms over 12 months; and the smaller fixes.
 * Then the review fixes (L196): marks inside blocks name the block, a mark against a typed value is
 * a conflict, giving in a conflict follows D2, hidden sections and the edit, edit conflict versions
 * from the revision rows, and the smaller fixes.
 */

function p6xH(User $user): array
{
    Auth::forgetGuards();
    Settings::instance()->forget();

    return test()->tokenHeaders($user);
}

function p6xIn(callable $fn): mixed
{
    return app(CurrentConference::class)->within(test()->cuc()->id, $fn);
}

function p6xQuarter(int $year, int $number): Period
{
    return Period::withoutGlobalScope('conference')->where('cycle', 'quarterly')->where('year', $year)->where('number', $number)->firstOrFail();
}

/** Date the published versions back, as if every form had been live all year. */
function p6xLiveAllYear(): void
{
    p6xIn(fn () => FormVersion::query()->whereNotNull('published_at')->update(['published_at' => '2025-12-01 08:00:00']));
}

/**
 * A test definition on sabbath_school_q: a fields section with a calculated total and a field that
 * may be marked N/A; with $giving, a members' giving section (D2) with a required field and a
 * minimum, and a warning that reads it; with $ratio too, a warning that reads both sections.
 */
function p6xDefinition(bool $giving = false, bool $hallsNa = true, bool $ratio = false): array
{
    $halls = ['key' => 'halls', 'type' => 'integer', 'label' => ['en' => 'Halls'], 'required' => true];
    $sections = [
        ['key' => 'main', 'letter' => 'A', 'title' => ['en' => 'GENERAL'], 'layout' => 'fields', 'fields' => [
            ['key' => 'members', 'type' => 'integer', 'label' => ['en' => 'Members'], 'required' => true],
            ['key' => 'visitors', 'type' => 'integer', 'label' => ['en' => 'Visitors']],
            ['key' => 'attendance', 'type' => 'integer', 'label' => ['en' => 'Attendance'], 'calc' => '$members + $visitors'],
            $hallsNa ? $halls + ['na' => true] : $halls,
        ]],
    ];
    $checks = [['id' => 'na-few', 'severity' => 'warning', 'expr' => '$members < 5', 'message' => ['en' => 'Very few members.']]];
    if ($giving) {
        $sections[] = ['key' => 'gv', 'letter' => 'B', 'title' => ['en' => 'GIVING'], 'layout' => 'fields', 'personal_data' => 'giving', 'fields' => [
            ['key' => 'gv3', 'type' => 'integer', 'label' => ['en' => 'Givers'], 'required' => true],
            ['key' => 'gv4', 'type' => 'integer', 'label' => ['en' => 'Gifts'], 'min' => 10],
        ]];
        $checks[] = ['id' => 'gv-low', 'severity' => 'warning', 'expr' => '$gv4 < 50', 'message' => ['en' => 'Few gifts.']];
        if ($ratio) {
            // A warning about both sections: hidden from anyone who cannot see the giving.
            $checks[] = ['id' => 'gv-ratio', 'severity' => 'warning', 'expr' => '$gv3 > $members', 'message' => ['en' => 'More givers than members.']];
        }
    }

    return [
        'schema_version' => 2, 'key' => 'sabbath_school_q', 'title' => ['en' => 'P6X TEST'], 'cycle' => 'quarterly',
        'subject_level' => 'district', 'entry_mode' => 'district', 'sections' => $sections, 'checks' => $checks,
    ];
}

/** A new, unpublished version of sabbath_school_q with the definition. */
function p6xVersion(array $definition): FormVersion
{
    return p6xIn(function () use ($definition) {
        $form = Form::query()->where('key', 'sabbath_school_q')->firstOrFail();

        return FormVersion::query()->create([
            'form_id' => $form->id,
            'version' => (int) FormVersion::query()->where('form_id', $form->id)->max('version') + 1,
            'definition' => $definition, 'checksum' => hash('sha256', (string) json_encode($definition)),
            'cycle' => 'quarterly', 'subject_level' => 'district',
        ]);
    });
}

/** The pastor's draft of Q4 2026 on a version with the definition. */
function p6xDraft(User $pastor, array $definition): Submission
{
    $version = p6xVersion($definition);

    return p6xIn(function () use ($pastor, $version) {
        $form = Form::query()->where('key', 'sabbath_school_q')->firstOrFail();
        $draft = SubmissionService::draft($pastor, $form, p6xQuarter(2026, 4));
        $draft->forceFill(['form_version_id' => $version->id, 'answers' => []])->save();

        return $draft->fresh();
    });
}

/** A district's sent report of Q4 2026 on a version with the definition, its edit window open unless $windowOpen is false. */
function p6xSent(District $district, array $definition, array $answers, bool $windowOpen = true): Submission
{
    $version = p6xVersion($definition);

    return p6xIn(fn () => Submission::query()->create([
        'form_id' => $version->form_id, 'form_version_id' => $version->id, 'period_id' => p6xQuarter(2026, 4)->id,
        'subject_type' => 'district', 'district_id' => $district->id, 'zone_id' => $district->zone_id,
        'status' => 'submitted', 'submitted_at' => now(), 'first_submitted_at' => now(),
        'reference_no' => 'P6X-'.$district->id, 'answers_version' => 1,
        'answers' => Calculator::recalculate(new Definition($definition), $answers),
        'edit_window_ends_at' => $windowOpen ? now()->addDays(3) : now()->subHour(),
    ]));
}

function p6xPaper(Submission $submission, User $viewer, string $query = ''): array
{
    return test()->getJson("/api/v1/submissions/{$submission->id}/paper{$query}", p6xH($viewer))->assertOk()->json('paper');
}

/** The giving.view audit rows of a user on a report, by context. */
function p6xGivingReads(User $user, Submission $submission, ?string $context = null): Collection
{
    return AuditLog::withoutGlobalScopes()->where('action', 'giving.view')->where('user_id', $user->id)
        ->where('subject_type', 'submission')->where('subject_id', (string) $submission->id)->get()
        ->filter(fn (AuditLog $a) => $context === null || ($a->meta['context'] ?? null) === $context)->values();
}

/** A pastor of another district acting for this one through a delegation: fills it, never sees its giving (D2). */
function p6xDelegate(District $for): User
{
    $delegate = test()->makeUser('district_pastor', test()->district('Masaka'));
    p6xIn(fn () => Delegation::query()->create([
        'user_id' => $delegate->id, 'form_id' => null, 'scope_type' => 'district', 'scope_id' => $for->id, 'granted_by' => $delegate->id,
        'confirmation' => 'confirmed',
    ]));

    return $delegate;
}

/** A sent report whose send kept these warnings and notes: what its latest version had (L196). */
function p6xSentWithWarnings(District $district, array $definition, array $answers, User $by, array $warnings, array $notes = []): Submission
{
    $sent = p6xSent($district, $definition, $answers);
    p6xIn(fn () => SubmissionRevision::query()->create([
        'conference_id' => $sent->conference_id, 'submission_id' => $sent->id, 'version' => 1,
        'snapshot' => [
            'answers' => $sent->answers, 'na_flags' => [], 'status' => 'submitted',
            'warnings' => array_map(fn (string $id) => ['id' => $id, 'message' => 'Kept.', 'severity' => 'warning'], $warnings),
            'warning_notes' => $notes,
        ],
        'action' => 'submit', 'actor_id' => $by->id,
    ]));

    return $sent;
}

// ------------------------------------------------------------------ L192

test('the paper prints the warnings and notes of the version shown: the latest edit, or the send (L192 A)', function () {
    $pastor = $this->makeUser('district_pastor', $this->district('Makerere'));
    $draft = p6xDraft($pastor, p6xDefinition());
    $url = "/api/v1/submissions/{$draft->id}";
    $this->putJson($url, ['answers' => ['main' => ['members' => 3, 'visitors' => 1, 'halls' => 2]]], p6xH($pastor))->assertOk();
    $this->postJson("{$url}/submit", ['acknowledged_warnings' => ['na-few'], 'warning_notes' => ['na-few' => 'Send note']], p6xH($pastor))->assertOk();
    expect(p6xPaper($draft, $pastor)['warnings'])->toBe([['id' => 'na-few', 'message' => 'Very few members.', 'note' => 'Send note']]);

    // An edit that still raises the warning prints the editor's note.
    $this->postJson("{$url}/edits", ['answers' => ['main' => ['members' => 4]], 'changed_paths' => ['main.members'],
        'acknowledged_warnings' => ['na-few'], 'warning_notes' => ['na-few' => 'Edit note']], p6xH($pastor))->assertOk();
    expect(p6xPaper($draft, $pastor)['warnings'])->toBe([['id' => 'na-few', 'message' => 'Very few members.', 'note' => 'Edit note']]);

    // An edit that raises none prints none.
    $this->postJson("{$url}/edits", ['answers' => ['main' => ['members' => 12]], 'changed_paths' => ['main.members']], p6xH($pastor))->assertOk();
    expect(p6xPaper($draft, $pastor)['warnings'])->toBe([]);

    // An earlier version prints its own: the send's, and the first edit's.
    $revisions = collect($this->getJson("{$url}/revisions", p6xH($pastor))->assertOk()->json('data'));
    $send = $revisions->firstWhere('action', 'submit')['version'];
    $firstEdit = $revisions->where('action', 'edit')->first()['version'];
    expect(p6xPaper($draft, $pastor, "?revision={$send}")['warnings'][0]['note'])->toBe('Send note')
        ->and(p6xPaper($draft, $pastor, "?revision={$firstEdit}")['warnings'][0]['note'])->toBe('Edit note');
});

test('the list export takes district= as the list does and refuses a district outside the caller\'s view (L192 B, L193)', function () {
    $makerere = $this->district('Makerere');
    $pastor = $this->makeUser('district_pastor', $makerere);
    $masaka = $this->district('Masaka');

    $this->get("/api/v1/submissions/export.xlsx?district={$masaka->id}", p6xH($pastor))->assertForbidden()
        ->assertJsonPath('error.code', 'forbidden')->assertJsonPath('error.message', 'This district is outside your scope.');
    $this->get("/api/v1/submissions/export.xlsx?district={$makerere->id},{$masaka->id}", p6xH($pastor))->assertForbidden();
    $this->get("/api/v1/submissions/export.xlsx?district={$makerere->id}", p6xH($pastor))->assertOk();
    $this->get('/api/v1/submissions/export.xlsx?district=12;13', p6xH($pastor))->assertStatus(422);
    // An officer sees every district.
    $this->get("/api/v1/submissions/export.xlsx?district={$makerere->id},{$masaka->id}", p6xH($this->makeUser('president')))->assertOk();
});

test('N/A marks move with a draft to a new version only where it still allows them (L192 C)', function () {
    $pastor = $this->makeUser('district_pastor', $this->district('Makerere'));
    $draft = p6xDraft($pastor, p6xDefinition());
    $this->putJson("/api/v1/submissions/{$draft->id}", ['answers' => ['main' => ['members' => 12, 'halls' => 3]],
        'changed_paths' => ['main.members', 'main.halls', 'na_flags.halls'], 'na_flags' => ['halls' => true]], p6xH($pastor))
        ->assertOk()->assertJsonPath('submission.na_flags', ['halls' => true]);
    $form = p6xIn(fn () => Form::query()->where('key', 'sabbath_school_q')->firstOrFail());

    // A version that still allows the mark keeps it, and the report stays complete.
    $keeps = p6xVersion(p6xDefinition());
    expect(p6xIn(fn () => VersionMove::moveDrafts($form, $keeps, $pastor)))->toBe(1);
    $moved = p6xIn(fn () => Submission::query()->findOrFail($draft->id));
    expect($moved->form_version_id)->toBe($keeps->id)
        ->and($moved->na_flags)->toBe(['halls' => true])
        ->and((float) $moved->completeness_pct)->toBe(100.0);

    // One that no longer allows it drops it: the field is to fill again.
    $drops = p6xVersion(p6xDefinition(hallsNa: false));
    expect(p6xIn(fn () => VersionMove::moveDrafts($form, $drops, $pastor)))->toBe(1);
    $moved = p6xIn(fn () => Submission::query()->findOrFail($draft->id));
    expect($moved->na_flags)->toBeNull()
        ->and((float) $moved->completeness_pct)->toBeLessThan(100.0);
    $this->postJson("/api/v1/submissions/{$draft->id}/submit", [], p6xH($pastor))->assertStatus(422)->assertJsonPath('error.code', 'incomplete_submission');
});

test('the paper prints N/A only in the block that is marked (L192 C)', function () {
    $district = $this->district('Makerere');
    $pastor = $this->makeUser('district_pastor', $district);
    [$alpha, $beta] = p6xIn(fn () => [
        Church::query()->create(['district_id' => $district->id, 'name' => 'P6X Alpha', 'type' => 'organised']),
        Church::query()->create(['district_id' => $district->id, 'name' => 'P6X Beta', 'type' => 'organised']),
    ]);
    $draft = p6xDraft($pastor, [
        'schema_version' => 2, 'key' => 'sabbath_school_q', 'title' => ['en' => 'P6X BLOCKS'], 'cycle' => 'quarterly',
        'subject_level' => 'district', 'entry_mode' => 'district',
        'sections' => [['key' => 'church', 'layout' => 'blocks', 'title' => ['en' => 'CHURCHES'], 'block_sections' => [
            ['key' => 'head', 'layout' => 'fields', 'title' => ['en' => 'HEAD'], 'fields' => [
                ['key' => 'school', 'type' => 'text', 'label' => ['en' => 'School'], 'required' => true, 'na' => true],
            ]],
        ]]],
    ]);
    p6xIn(fn () => $draft->forceFill([
        'answers' => ['church' => [
            'church_'.$alpha->id => ['_church_id' => $alpha->id, '_church_name' => 'P6X Alpha', 'head' => ['school' => null]],
            'church_'.$beta->id => ['_church_id' => $beta->id, '_church_name' => 'P6X Beta', 'head' => ['school' => 'Beta Primary']],
        ]],
        'na_flags' => ['church.church_'.$alpha->id.'.school' => true],
    ])->save());

    $text = (string) json_encode(p6xPaper($draft, $pastor), JSON_UNESCAPED_SLASHES);
    expect(substr_count($text, '"N/A"'))->toBe(1)
        ->and($text)->toContain('Beta Primary');
    // The N/A sits in Alpha's block: before Beta's caption.
    expect(strpos($text, '"N/A"'))->toBeGreaterThan((int) strpos($text, 'P6X Alpha'))
        ->and(strpos($text, '"N/A"'))->toBeLessThan((int) strpos($text, 'P6X Beta'));
});

// ------------------------------------------------------------------ L193

test('two fillers: a mark changes only by its path, a stale or pathless save keeps it, and a mark clashes like an answer (L193 1)', function () {
    $district = $this->district('Makerere');
    $pastor = $this->makeUser('district_pastor', $district);
    $associate = $this->makeUser('district_pastor', $district, Posting::ASSOCIATE_PASTOR);
    $draft = p6xDraft($pastor, p6xDefinition());
    $url = "/api/v1/submissions/{$draft->id}";
    $base = (int) $draft->answers_version;

    $this->putJson($url, ['answers' => [], 'changed_paths' => ['na_flags.halls'], 'na_flags' => ['halls' => true], 'base_version' => $base], p6xH($pastor))
        ->assertOk()->assertJsonPath('submission.na_flags', ['halls' => true]);
    // The associate's tab still has no marks: its save of another field keeps the pastor's mark.
    $this->putJson($url, ['answers' => ['main' => ['members' => 9]], 'changed_paths' => ['main.members'], 'na_flags' => (object) [], 'base_version' => $base], p6xH($associate))
        ->assertOk()->assertJsonPath('submission.na_flags', ['halls' => true])->assertJsonPath('submission.answers.main.members', 9);
    // An older client's whole document, with no paths, keeps it too.
    $this->putJson($url, ['answers' => ['main' => ['members' => 10]], 'na_flags' => (object) []], p6xH($associate))
        ->assertOk()->assertJsonPath('submission.na_flags', ['halls' => true]);

    // Lifting the mark from the version before the pastor set it is a conflict on that path.
    $conflict = $this->putJson($url, ['answers' => [], 'changed_paths' => ['na_flags.halls'], 'na_flags' => ['halls' => false], 'base_version' => $base], p6xH($associate))
        ->assertStatus(409)->assertJsonPath('error.code', 'draft_conflict')->json('error.details');
    expect($conflict['paths'])->toHaveCount(1)
        ->and($conflict['paths'][0])->toMatchArray(['path' => 'na_flags.halls', 'theirs' => true, 'mine' => false])
        ->and($conflict['paths'][0]['by']['id'])->toBe($pastor->id);
    expect(p6xIn(fn () => Submission::query()->findOrFail($draft->id)->na_flags))->toBe(['halls' => true]);
});

test('a marked field has no value: not in the answers, the metrics or the paper, and it counts as filled (L193 2)', function () {
    $pastor = $this->makeUser('district_pastor', $this->district('Makerere'));
    $draft = p6xDraft($pastor, p6xDefinition());
    $url = "/api/v1/submissions/{$draft->id}";
    $this->putJson($url, ['answers' => ['main' => ['members' => 12, 'halls' => 4321]], 'changed_paths' => ['main.members', 'main.halls']], p6xH($pastor))
        ->assertOk()->assertJsonPath('submission.answers.main.halls', 4321);

    $marked = $this->putJson($url, ['answers' => [], 'changed_paths' => ['na_flags.halls'], 'na_flags' => ['halls' => true]], p6xH($pastor))->assertOk();
    expect($marked->json('submission.answers.main'))->not->toHaveKey('halls')
        ->and((float) $marked->json('submission.completeness_pct'))->toBe(100.0);
    // A value sent with the mark set is not kept either.
    $this->putJson($url, ['answers' => ['main' => ['halls' => 4321]], 'changed_paths' => ['main.halls']], p6xH($pastor))->assertOk();
    expect(p6xIn(fn () => Submission::query()->findOrFail($draft->id)->answers['main']))->not->toHaveKey('halls');

    $this->postJson("{$url}/submit", [], p6xH($pastor))->assertOk();
    $metrics = p6xIn(fn () => Metric::query()->where('submission_id', $draft->id)->pluck('value_num')->map(fn ($v) => $v === null ? null : (float) $v)->all());
    expect($metrics)->not->toContain(4321.0);
    $text = (string) json_encode(p6xPaper($draft, $pastor), JSON_UNESCAPED_SLASHES);
    expect($text)->toContain('"N/A"')->not->toContain('4321')->not->toContain('4,321');
});

test('an edit or a dry run from an answers_version that is no longer the report\'s answers 409 edit_conflict (L193 3)', function () {
    $district = $this->district('Makerere');
    $pastor = $this->makeUser('district_pastor', $district);
    $associate = $this->makeUser('district_pastor', $district, Posting::ASSOCIATE_PASTOR);
    $sent = p6xSent($district, p6xDefinition(), ['main' => ['members' => 12, 'visitors' => 2, 'halls' => 1]]);
    $edits = "/api/v1/submissions/{$sent->id}/edits";

    $this->postJson($edits, ['answers' => ['main' => ['members' => 13]], 'changed_paths' => ['main.members'], 'base_version' => 1], p6xH($pastor))
        ->assertOk()->assertJsonPath('submission.answers_version', 2);

    $body = ['answers' => ['main' => ['visitors' => 3]], 'changed_paths' => ['main.visitors'], 'base_version' => 1];
    $error = $this->postJson($edits, $body, p6xH($associate))->assertStatus(409)->json('error');
    expect($error['code'])->toBe('edit_conflict')
        ->and($error['message'])->toBe(__('cuc.errors.edit_conflict'))
        ->and(array_keys($error['details']))->toBe(['paths', 'answers_version', 'base_version'])
        ->and($error['details']['answers_version'])->toBe(2)
        ->and($error['details']['base_version'])->toBe(1)
        // The changed paths, the derived total included, with who and when; never the values.
        ->and(collect($error['details']['paths'])->pluck('path')->all())->toBe(['main.attendance', 'main.members'])
        ->and(array_keys($error['details']['paths'][0]))->toBe(['path', 'by', 'at'])
        ->and($error['details']['paths'][0]['by'])->toBe(['id' => $pastor->id, 'name' => $pastor->name]);
    $this->postJson($edits, $body + ['dry_run' => true], p6xH($associate))->assertStatus(409)->assertJsonPath('error.code', 'edit_conflict');
    expect($sent->fresh()->answers_version)->toBe(2);

    // From the version now, it goes through; without base_version it is not checked.
    $this->postJson($edits, ['base_version' => 2] + $body, p6xH($associate))->assertOk()->assertJsonPath('submission.answers_version', 3);
    $this->postJson($edits, ['answers' => ['main' => ['visitors' => 4]], 'changed_paths' => ['main.visitors']], p6xH($pastor))->assertOk();
});

test('warning notes are an object of text notes by warning id, checked at every send and edit (L193 4)', function () {
    $district = $this->district('Makerere');
    $pastor = $this->makeUser('district_pastor', $district);
    $draft = p6xDraft($pastor, p6xDefinition());
    $url = "/api/v1/submissions/{$draft->id}";
    $this->putJson($url, ['answers' => ['main' => ['members' => 3, 'halls' => 1]]], p6xH($pastor))->assertOk();
    $send = ['acknowledged_warnings' => ['na-few']];

    $this->postJson("{$url}/submit", $send + ['warning_notes' => ['na-few' => ['not', 'text']]], p6xH($pastor))->assertStatus(422)
        ->assertJsonPath('error.code', 'validation_failed')->assertJsonPath('error.details.0.field', 'warning_notes.na-few');
    // A warning id may hold dots; the field names it whole.
    $this->postJson("{$url}/submit", $send + ['warning_notes' => ['zero_not_allowed.main.members' => 5]], p6xH($pastor))->assertStatus(422)
        ->assertJsonPath('error.details.0.field', 'warning_notes.zero_not_allowed.main.members');
    $this->postJson("{$url}/submit", $send + ['warning_notes' => 'A note'], p6xH($pastor))->assertStatus(422)
        ->assertJsonPath('error.details.0.field', 'warning_notes');
    $this->postJson("{$url}/submit", $send + ['warning_notes' => ['na-few' => str_repeat('x', 2001)]], p6xH($pastor))->assertStatus(422);

    // The send keeps only the notes of warnings it raised, trimmed; empty ones are dropped.
    $this->postJson("{$url}/submit", $send + ['warning_notes' => ['na-few' => '  Two families moved.  ', 'other' => 'Dropped', 'zero_not_allowed.main.x' => null]], p6xH($pastor))->assertOk();
    $snapshot = p6xIn(fn () => SubmissionRevision::query()->where('submission_id', $draft->id)->where('action', 'submit')->firstOrFail()->snapshot);
    expect($snapshot['warning_notes'])->toBe(['na-few' => 'Two families moved.']);

    // The same check at an edit and at the district grid's send.
    $this->postJson("{$url}/edits", ['answers' => ['main' => ['members' => 2]], 'changed_paths' => ['main.members'], 'warning_notes' => ['na-few' => ['x']]], p6xH($pastor))
        ->assertStatus(422)->assertJsonPath('error.details.0.field', 'warning_notes.na-few');
    $this->postJson("/api/v1/districts/{$district->id}/church-grid/submit", ['month' => '2026-11', 'declaration' => true, 'warning_notes' => ['a' => ['x']]], p6xH($pastor))
        ->assertStatus(422)->assertJsonPath('error.details.0.field', 'warning_notes.a');

    // An old snapshot whose note is not text still prints, without the note.
    p6xIn(function () use ($draft) {
        $revision = SubmissionRevision::query()->where('submission_id', $draft->id)->where('action', 'submit')->firstOrFail();
        $revision->forceFill(['snapshot' => ['warning_notes' => ['na-few' => ['old', 'shape']]] + $revision->snapshot])->save();
    });
    expect(p6xPaper($draft, $pastor)['warnings'])->toBe([['id' => 'na-few', 'message' => 'Very few members.', 'note' => null]]);
});

test('giving in an action\'s response is a read of giving: audited, a save once per half hour (L193 5)', function () {
    $district = $this->district('Makerere');
    $pastor = $this->makeUser('district_pastor', $district);
    $delegate = p6xDelegate($district);
    $draft = p6xDraft($pastor, p6xDefinition(giving: true));
    $url = "/api/v1/submissions/{$draft->id}";
    $save = fn (User $user, int $members) => $this->putJson($url, ['answers' => ['main' => ['members' => $members]], 'changed_paths' => ['main.members']], p6xH($user))->assertOk();

    $save($pastor, 10);
    expect(p6xGivingReads($pastor, $draft, 'save'))->toHaveCount(1);
    $save($pastor, 11);
    expect(p6xGivingReads($pastor, $draft, 'save'))->toHaveCount(1);
    $this->travel(31)->minutes();
    $save($pastor, 12);
    expect(p6xGivingReads($pastor, $draft, 'save'))->toHaveCount(2)
        ->and(p6xGivingReads($pastor, $draft, 'save')->last()->meta)->not->toHaveKey('answers');

    // Opening the report is audited every time.
    $this->getJson($url, p6xH($pastor))->assertOk();
    $this->getJson($url, p6xH($pastor))->assertOk();
    expect(p6xGivingReads($pastor, $draft, 'submission.show'))->toHaveCount(2);

    // Someone outside D2 gets no giving back and leaves no read.
    $saved = $save($delegate, 13);
    expect($saved->json('submission.answers'))->not->toHaveKey('gv')
        ->and(p6xGivingReads($delegate, $draft))->toHaveCount(0);
});

test('the dry run keeps to the sections the editor sees, its findings in the preview shape, giving audited for D2 only (L193 6, 9; L194 14)', function () {
    $district = $this->district('Makerere');
    $pastor = $this->makeUser('district_pastor', $district);
    $delegate = p6xDelegate($district);
    // The stored giving has a blank required field and a value under its minimum.
    $sent = p6xSent($district, p6xDefinition(giving: true), ['main' => ['members' => 12, 'visitors' => 2, 'halls' => 1], 'gv' => ['gv3' => null, 'gv4' => 5]]);
    $edits = "/api/v1/submissions/{$sent->id}/edits";
    $body = ['answers' => ['main' => ['members' => 3]], 'changed_paths' => ['main.members'], 'dry_run' => true];

    $d2 = $this->postJson($edits, $body, p6xH($pastor))->assertOk();
    expect($d2->json('missing'))->toBe(['gv3'])
        ->and($d2->json('errors'))->toBe([['id' => 'range-min', 'severity' => 'error', 'message' => 'Gifts cannot be less than 10.', 'code' => null, 'path' => 'gv.gv4', 'row' => null]])
        ->and(collect($d2->json('warnings'))->pluck('id')->sort()->values()->all())->toBe(['gv-low', 'na-few'])
        ->and(array_keys($d2->json('warnings.0')))->toBe(['id', 'severity', 'message', 'code', 'path', 'row'])
        // The named change, then the total the server derives from it, marked.
        ->and(collect($d2->json('changes'))->map(fn ($c) => array_keys($c))->all())->toBe([['path', 'old', 'new'], ['path', 'old', 'new', 'derived']])
        ->and($d2->json('changes'))->toEqual([
            ['path' => 'main.members', 'old' => 12, 'new' => 3],
            ['path' => 'main.attendance', 'old' => 14, 'new' => 5, 'derived' => true],
        ]);
    expect(p6xGivingReads($pastor, $sent, 'edit_preview'))->toHaveCount(0); // no giving change shown

    $outside = $this->postJson($edits, $body, p6xH($delegate))->assertOk();
    expect($outside->json('missing'))->toBe([])
        ->and($outside->json('errors'))->toBe([])
        ->and(collect($outside->json('warnings'))->pluck('id')->all())->toBe(['na-few'])
        ->and(collect($outside->json('changes'))->pluck('path')->all())->toBe(['main.members', 'main.attendance'])
        // L196: what blocks the edit where the delegate cannot see, as counts only.
        ->and($outside->json('hidden'))->toBe(['missing' => 1, 'errors' => 1, 'warnings' => 1]);
    expect($d2->json('hidden'))->toBe(['missing' => 0, 'errors' => 0, 'warnings' => 0]);

    // A giving change: listed and audited for D2; absent and unaudited for anyone else.
    $giving = ['answers' => ['gv' => ['gv4' => 80]], 'changed_paths' => ['gv.gv4'], 'dry_run' => true];
    expect($this->postJson($edits, $giving, p6xH($pastor))->assertOk()->json('changes'))->toEqual([['path' => 'gv.gv4', 'old' => 5, 'new' => 80]]);
    expect(p6xGivingReads($pastor, $sent, 'edit_preview'))->toHaveCount(1)
        ->and(p6xGivingReads($pastor, $sent, 'edit_preview')->first()->meta['rows'])->toBe(1);
    expect($this->postJson($edits, $giving, p6xH($delegate))->assertOk()->json('changes'))->toBe([])
        ->and(p6xGivingReads($delegate, $sent))->toHaveCount(0);
});

test('the fiscal year starts in the first month of a quarter, and the year so far never adds months before it (L193 7)', function () {
    $admin = $this->makeUser('it_admin');
    $this->putJson('/api/v1/admin/settings', ['values' => ['calendar.fiscal_year_start_month' => 2]], p6xH($admin))->assertStatus(422);
    $this->putJson('/api/v1/admin/settings', ['values' => ['calendar.fiscal_year_start_month' => 7]], p6xH($admin))->assertOk();
    $items = collect($this->getJson('/api/v1/admin/settings', p6xH($admin))->assertOk()->json('groups'))
        ->pluck('items')->flatten(1)->keyBy('key');
    expect($items['calendar.fiscal_year_start_month']['options'])->toBe([1, 4, 7, 10]);
});

test('a stored fiscal start in the middle of a quarter: the year so far takes that quarter\'s months from it (L193 7)', function () {
    p6xLiveAllYear();
    $district = $this->district('Makerere');
    $church = p6xIn(fn () => Church::query()->create(['district_id' => $district->id, 'name' => 'P6X Tithe Church', 'type' => 'organised']));
    p6xIn(function () use ($district, $church) {
        $form = Form::query()->where('key', 'church_tithe_q')->firstOrFail();
        $definition = new Definition($form->currentVersion->definition);
        $answers = Calculator::recalculate($definition, ['tithe' => ['church_'.$church->id => ['_church_id' => $church->id,
            'm1_received' => 200000, 'm1_remitted' => 0, 'm2_received' => 300000, 'm2_remitted' => 0, 'm3_received' => 0, 'm3_remitted' => 0,
            'quarterly_target' => 0, 'remarks' => 'p6x']], 'decl' => ['declaration' => true]]);
        $submission = Submission::query()->create([
            'form_id' => $form->id, 'form_version_id' => $form->current_version_id, 'period_id' => p6xQuarter(2026, 4)->id,
            'subject_type' => 'district', 'district_id' => $district->id, 'zone_id' => $district->zone_id,
            'status' => 'submitted', 'submitted_at' => now(), 'reference_no' => 'P6X-TITHE', 'answers' => $answers,
        ]);
        SubmissionService::writeMetrics($submission, $definition, $answers);
        // A value stored before the rule: the fiscal year starts in November.
        Setting::query()->updateOrCreate(['key' => 'calendar.fiscal_year_start_month'], ['value' => ['history' => [['value' => 11, 'from' => null]]]]);
    });
    $pastor = $this->makeUser('district_pastor', $district);

    $tithe = collect($this->getJson('/api/v1/dashboard', p6xH($pastor))->assertOk()->json('kpis'))->firstWhere('key', 'tithe');
    // November only: October is before the fiscal start.
    expect($tithe['from'])->toBe('2026-11-01')
        ->and($tithe['value'])->toEqual(300000);
});

test('every 403 answers the one envelope, with its own message when it has one (L193 8)', function () {
    $makerere = $this->district('Makerere');
    $pastor = $this->makeUser('district_pastor', $makerere);
    $masaka = $this->district('Masaka');
    $other = p6xSent($masaka, p6xDefinition(), ['main' => ['members' => 12, 'halls' => 1]]);

    $this->getJson("/api/v1/submissions/{$other->id}/paper", p6xH($pastor))->assertForbidden()
        ->assertExactJson(['error' => ['code' => 'forbidden', 'message' => 'This report is outside your scope.', 'details' => null]]);
    $this->getJson("/api/v1/submissions?district={$masaka->id}", p6xH($pastor))->assertForbidden()
        ->assertJsonPath('error.code', 'forbidden')->assertJsonPath('error.message', 'This district is outside your scope.');
    $this->getJson("/api/v1/churches?district={$masaka->id}", p6xH($pastor))->assertForbidden()
        ->assertJsonPath('error.code', 'forbidden')->assertJsonPath('error.message', 'This district is outside your scope.');
    // A 403 with no message of its own gets the envelope's.
    $this->postJson("/api/v1/submissions/{$other->id}/attachments", [], p6xH($pastor))->assertStatus(403)
        ->assertJsonPath('error.code', 'forbidden')->assertJsonPath('error.message', __('cuc.errors.forbidden'));
});

test('ask to edit is offered only after the window, with no grant and no request waiting (L193 10b)', function () {
    $district = $this->district('Makerere');
    $pastor = $this->makeUser('district_pastor', $district);
    $sent = p6xSent($district, p6xDefinition(), ['main' => ['members' => 12, 'halls' => 1]], windowOpen: false);
    $row = fn () => collect($this->getJson('/api/v1/submissions', p6xH($pastor))->assertOk()->json('data'))->firstWhere('id', $sent->id);
    $full = fn () => $this->getJson("/api/v1/submissions/{$sent->id}", p6xH($pastor))->assertOk()->json('submission.can');

    expect($row()['can'])->toBe(['edit' => false, 'request_edit' => true, 'fill' => false])
        ->and($full())->toMatchArray(['edit' => false, 'request_edit' => true]);
    p6xIn(fn () => EditRequest::query()->create(['submission_id' => $sent->id, 'requested_by' => $pastor->id, 'reason' => 'A figure is wrong', 'status' => 'pending']));
    expect($row()['can'])->toBe(['edit' => false, 'request_edit' => false, 'fill' => false])
        ->and($full())->toMatchArray(['edit' => false, 'request_edit' => false])
        ->and($row()['edit_request']['status'])->toBe('pending');
});

test('the zone card names a report only to a caller who may open it (L193 10c)', function () {
    p6xLiveAllYear();
    $makerere = $this->district('Makerere');
    $sent = p6xIn(function () use ($makerere) {
        $form = Form::query()->where('key', 'secretary_stats_q')->firstOrFail();

        return Submission::query()->create([
            'form_id' => $form->id, 'form_version_id' => $form->current_version_id, 'period_id' => p6xQuarter(2026, 3)->id,
            'subject_type' => 'district', 'district_id' => $makerere->id, 'zone_id' => $makerere->zone_id,
            'status' => 'submitted', 'submitted_at' => now(), 'reference_no' => 'P6X-STATS', 'answers' => [],
        ]);
    });
    $stats = function (User $user) {
        $status = collect($this->getJson('/api/v1/dashboard', p6xH($user))->assertOk()->json('district_status'))->firstWhere('district.name', 'Makerere');

        return collect($status['forms'])->firstWhere('key', 'secretary_stats_q');
    };

    $leader = $this->makeUser('zone_leader');
    $this->postToZone($leader, $makerere->zone_id);
    expect($stats($leader)['submission_id'])->toBe($sent->id);

    // A director posted to the zone sees the card but not this officers' report.
    $director = $this->makeUser('departmental_director');
    $this->postToUnit($director, 'health_ministries');
    $this->postToZone($director, $makerere->zone_id);
    $this->getJson("/api/v1/submissions/{$sent->id}", p6xH($director))->assertForbidden();
    expect($stats($director))->toMatchArray(['status' => 'on_time', 'submission_id' => null]);
});

test('the month strip counts a report under the year and month its period ends, month= overrides year=, and year= alone lists by the year it ends (L193 10d, L196 10)', function () {
    $district = $this->district('Makerere');
    $officer = $this->makeUser('president');
    $months = fn (int $year) => $this->getJson("/api/v1/submissions?year={$year}", p6xH($officer))->assertOk()->json('meta.months');
    $before2026 = $months(2026);
    $before2027 = $months(2027);
    $sent = p6xIn(function () use ($district) {
        $period = Period::query()->create(['cycle' => 'quarterly', 'year' => 2026, 'number' => 9, 'label' => 'P6X 2026/27',
            'starts_on' => '2026-11-01', 'ends_on' => '2027-01-31', 'due_on' => '2027-02-05']);
        $form = Form::query()->where('key', 'sabbath_school_q')->firstOrFail();

        return Submission::query()->create([
            'form_id' => $form->id, 'form_version_id' => $form->current_version_id, 'period_id' => $period->id,
            'subject_type' => 'district', 'district_id' => $district->id, 'zone_id' => $district->zone_id,
            'status' => 'submitted', 'submitted_at' => now(), 'reference_no' => 'P6X-ODD', 'answers' => [],
        ]);
    });

    expect($months(2027)[1])->toBe($before2027[1] + 1)
        ->and($months(2026))->toBe($before2026);
    $ids = collect($this->getJson('/api/v1/submissions?year=2026&month=2027-01', p6xH($officer))->assertOk()->json('data'))->pluck('id');
    expect($ids)->toContain($sent->id);
    // L196: `year` alone lists it under the year its period ends, as the strip counts it.
    $rows = fn (int $year) => collect($this->getJson("/api/v1/submissions?year={$year}&form=sabbath_school_q&district={$district->id}", p6xH($officer))
        ->assertOk()->json('data'))->pluck('id');
    expect($rows(2027))->toContain($sent->id)
        ->and($rows(2026))->not->toContain($sent->id);
});

test('church rows: only the district\'s churches on the period start, a row sent back keeps needs_correction (L193 10e, 10f)', function () {
    $district = $this->district('Makerere');
    [$alpha, $beta, $elsewhere] = p6xIn(fn () => [
        Church::query()->create(['district_id' => $district->id, 'name' => 'P6X Row Alpha', 'type' => 'organised']),
        Church::query()->create(['district_id' => $district->id, 'name' => 'P6X Row Beta', 'type' => 'organised']),
        Church::query()->create(['district_id' => $this->district('Masaka')->id, 'name' => 'P6X Elsewhere', 'type' => 'organised']),
    ]);
    $pastor = $this->makeUser('district_pastor', $district);
    $november = Period::withoutGlobalScope('conference')->where('cycle', 'monthly')->where('year', 2026)->where('number', 11)->firstOrFail();
    $id = $this->postJson("/api/v1/forms/church_monthly/periods/{$november->id}/draft", [], p6xH($pastor))->assertSuccessful()->json('submission.id');
    $url = "/api/v1/submissions/{$id}";
    $this->putJson($url, ['answers' => ['stats' => ['church_'.$alpha->id => ['memberships' => 40]]], 'changed_paths' => ['stats.church_'.$alpha->id.'.memberships']], p6xH($pastor))->assertOk();

    // A row of a church outside the district on the period's start is not one of its rows.
    p6xIn(function () use ($id, $elsewhere) {
        $s = Submission::query()->findOrFail($id);
        $answers = $s->answers;
        $answers['stats']['church_'.$elsewhere->id] = ['_church_id' => $elsewhere->id, '_church_name' => 'P6X Elsewhere', 'memberships' => 5];
        $s->forceFill(['answers' => $answers])->save();
    });
    $rows = collect($this->getJson($url, p6xH($pastor))->assertOk()->json('submission.church_rows'))->keyBy('church_id');
    expect($rows->has($elsewhere->id))->toBeFalse()
        ->and($rows->has($alpha->id))->toBeTrue()
        ->and($rows[$alpha->id]['status'])->toBe('in_progress');

    // A row sent back for correction keeps that status through later saves.
    p6xIn(fn () => SubmissionRow::query()->where('submission_id', $id)->where('church_id', $alpha->id)->update(['status' => SubmissionService::ROW_NEEDS_CORRECTION]));
    $saved = $this->putJson($url, ['answers' => ['stats' => ['church_'.$beta->id => ['memberships' => 10]]], 'changed_paths' => ['stats.church_'.$beta->id.'.memberships']], p6xH($pastor))
        ->assertOk()->json('submission.church_rows');
    $rows = collect($saved)->keyBy('church_id');
    expect($rows[$alpha->id]['status'])->toBe('needs_correction')
        ->and($rows[$beta->id]['status'])->toBe('in_progress')
        ->and(p6xIn(fn () => SubmissionRow::query()->where('submission_id', $id)->where('church_id', $alpha->id)->value('status')))->toBe('needs_correction');
});

test('one rule for a church row and completeness: a required read-only column counts (L193 11)', function () {
    $columns = [
        ['key' => 'typed', 'type' => 'integer', 'required' => true],
        ['key' => 'carried', 'type' => 'integer', 'required' => true, 'read_only' => true],
        ['key' => 'total', 'type' => 'integer', 'required' => true, 'calc' => '$typed + $carried'],
        ['key' => 'note', 'type' => 'text'],
    ];
    expect(array_column(Completeness::requiredColumns($columns, 'stats'), 'key'))->toBe(['typed', 'carried'])
        ->and(SubmissionService::churchRowStatus($columns, ['typed' => 4])['status'])->toBe('in_progress')
        ->and(SubmissionService::churchRowStatus($columns, ['typed' => 4, 'carried' => 0])['status'])->toBe('filled')
        ->and(Completeness::isFilled(0))->toBeTrue()
        ->and(Completeness::isFilled(''))->toBeFalse();

    $definition = new Definition(['schema_version' => 2, 'key' => 'p6x_rows', 'cycle' => 'quarterly', 'subject_level' => 'district', 'entry_mode' => 'district',
        'sections' => [['key' => 'stats', 'layout' => 'church_table', 'columns' => $columns]]]);
    $measured = Completeness::measure($definition, ['stats' => ['church_7' => ['_church_id' => 7, 'typed' => 4]]]);
    expect($measured['missing'])->toBe(['stats.church_7.carried']);
});

// ------------------------------------------------------------------ L194

test('a district posting gives a zone leader the pastor role, and My Forms then lists the district reports (L194 13)', function () {
    $admin = $this->makeUser('it_admin');
    $leader = $this->makeUser('zone_leader');
    $wakiso = $this->district('Wakiso');
    $this->postToZone($leader, $wakiso->zone_id);
    $forms = fn () => collect($this->getJson('/api/v1/my/forms', p6xH($leader))->assertOk()->json('data'))->where('form.key', 'sabbath_school_q');
    expect($forms())->toBeEmpty();

    $this->postJson('/api/v1/admin/postings', ['user_id' => $leader->id, 'post_type' => 'district', 'position' => 'district_pastor',
        'district_id' => $wakiso->id, 'acknowledge_warnings' => true], p6xH($admin))->assertCreated();
    $registrar = app(PermissionRegistrar::class);
    $registrar->setPermissionsTeamId($this->cuc()->id);
    $fresh = User::query()->findOrFail($leader->id);
    expect($fresh->hasRole('district_pastor'))->toBeTrue()
        ->and($fresh->hasRole('zone_leader'))->toBeTrue();
    $registrar->setPermissionsTeamId(null);
    // Posted today: the current quarter is owed, not the ones that ended before the posting.
    expect($forms()->pluck('period.id')->all())->toBe([p6xQuarter(2026, 4)->id]);
});

test('a district with no report is missing only once its due day has passed in the conference\'s timezone (L194 15)', function () {
    $officer = $this->makeUser('president');
    $period = p6xQuarter(2026, 4);
    $form = p6xIn(fn () => Form::query()->where('key', 'sabbath_school_q')->firstOrFail());
    $url = "/api/v1/submissions?grouped=1&form=sabbath_school_q&period={$period->id}";
    $count = function () use ($url, $officer) {
        $groups = collect($this->getJson($url, p6xH($officer))->assertOk()->json('groups'));

        return ['missing' => $groups->sum('missing'), 'not_due' => $groups->sum('not_due')];
    };
    expect($form->dueOn($period)->toDateString())->toBe('2027-01-05');

    // 23:30 on the due day in Kampala (20:30 UTC): not due yet.
    $this->travelTo(CarbonImmutable::parse('2027-01-05 23:30', TestCase::SUITE_TIMEZONE)->utc());
    app()->forgetInstance(ReportingRules::class);
    expect($form->pastDue($period))->toBeFalse();
    $before = $count();
    expect($before['missing'])->toBe(0)->and($before['not_due'])->toBeGreaterThan(0);

    // 00:30 the next day in Kampala is still the due day in UTC: missing.
    $this->travelTo(CarbonImmutable::parse('2027-01-06 00:30', TestCase::SUITE_TIMEZONE)->utc());
    app()->forgetInstance(ReportingRules::class);
    expect($form->pastDue($period))->toBeTrue();
    expect($count())->toBe(['missing' => $before['not_due'], 'not_due' => 0]);
});

test('My Forms owes the unsent periods of the last 12 months, from the posting\'s start and the form\'s first version (L194 16)', function () {
    $this->onDate('2027-12-10 10:00:00');
    $district = $this->district('Makerere');
    $pastor = $this->makeUser('district_pastor', $district);
    $posting = p6xIn(fn () => Posting::query()->where('user_id', $pastor->id)->firstOrFail());
    p6xIn(fn () => $posting->forceFill(['starts_on' => '2025-06-01'])->save());
    $form = p6xIn(function () {
        $form = Form::query()->where('key', 'youth_m')->firstOrFail();
        FormVersion::query()->where('form_id', $form->id)->whereNotNull('published_at')->update(['published_at' => '2025-12-01 08:00:00']);

        return $form;
    });
    $labels = fn () => collect($this->getJson('/api/v1/my/forms', p6xH($pastor))->assertOk()->json('data'))
        ->where('form.key', 'youth_m')->pluck('period.label')->all();

    // December 2026 ended within the 12 months; November 2026 did not.
    expect($labels())->toContain('December 2026', 'December 2027')->not->toContain('November 2026');
    expect(count($labels()))->toBe(13);

    // A report started before the posting stays listed; unstarted periods before it are not owed.
    $march = Period::withoutGlobalScope('conference')->where('cycle', 'monthly')->where('year', 2027)->where('number', 3)->firstOrFail();
    p6xIn(fn () => Submission::query()->create([
        'form_id' => $form->id, 'form_version_id' => $form->current_version_id, 'period_id' => $march->id,
        'subject_type' => 'district', 'district_id' => $district->id, 'zone_id' => $district->zone_id, 'status' => 'draft', 'answers' => [],
    ]));
    p6xIn(fn () => $posting->forceFill(['starts_on' => '2027-06-15'])->save());
    expect($labels())->toContain('March 2027', 'June 2027')->not->toContain('May 2027', 'April 2027', 'December 2026');

    // A form whose first version applies from 21 August 2027 owes nothing that ended before. L201: the
    // bound is the version's applies_from; a version without one has always applied.
    p6xIn(fn () => $posting->forceFill(['starts_on' => '2025-06-01'])->save());
    p6xIn(fn () => FormVersion::query()->where('form_id', $form->id)->whereNotNull('published_at')->update(['published_at' => '2027-08-20 08:00:00', 'applies_from' => '2027-08-21']));
    expect($labels())->toContain('March 2027', 'August 2027')->not->toContain('July 2027', 'December 2026');
});

test('the history names each change\'s edit as on the revisions, with giving for D2 only, audited (L194 17, 18)', function () {
    $district = $this->district('Makerere');
    $pastor = $this->makeUser('district_pastor', $district);
    $leader = $this->makeUser('zone_leader');
    $this->postToZone($leader, $district->zone_id);
    $sent = p6xSent($district, p6xDefinition(giving: true), ['main' => ['members' => 12, 'visitors' => 2, 'halls' => 1], 'gv' => ['gv3' => 7, 'gv4' => 60]]);
    $url = "/api/v1/submissions/{$sent->id}";
    $this->postJson("{$url}/edits", ['answers' => ['main' => ['members' => 13]], 'changed_paths' => ['main.members']], p6xH($pastor))->assertOk();
    $this->postJson("{$url}/edits", ['answers' => ['gv' => ['gv4' => 70]], 'changed_paths' => ['gv.gv4']], p6xH($pastor))->assertOk();
    $edits = collect($this->getJson("{$url}/revisions", p6xH($pastor))->assertOk()->json('data'))->where('action', 'edit')->pluck('version')->values();
    expect($edits)->toHaveCount(2);

    $history = collect($this->getJson("{$url}/changes", p6xH($pastor))->assertOk()->json('data'));
    expect($history->map(fn ($c) => [$c['version'], $c['field_path']])->all())->toBe([
        [$edits[0], 'main.members'], [$edits[0], 'main.attendance'], [$edits[1], 'gv.gv4'],
    ])->and(array_key_first($history->first()))->toBe('version');
    expect(p6xGivingReads($pastor, $sent, 'history'))->toHaveCount(1)
        ->and(p6xGivingReads($pastor, $sent, 'history')->first()->meta['rows'])->toBe(1);

    // The zone leader sees the report, not its giving: no giving rows, no read.
    $theirs = collect($this->getJson("{$url}/changes", p6xH($leader))->assertOk()->json('data'));
    expect($theirs->pluck('field_path')->all())->toBe(['main.members', 'main.attendance'])
        ->and($theirs->pluck('version')->unique()->values()->all())->toBe([$edits[0]])
        ->and(p6xGivingReads($leader, $sent))->toHaveCount(0);
});

test('a finding\'s row is the answers\' row key and its path the cell\'s (L194 19)', function () {
    $definition = new Definition(['schema_version' => 2, 'key' => 'p6x_rows', 'cycle' => 'quarterly', 'subject_level' => 'district', 'entry_mode' => 'district',
        'sections' => [
            ['key' => 'stats', 'layout' => 'church_table', 'columns' => [['key' => 'n', 'type' => 'integer', 'label' => ['en' => 'N'], 'min' => 0]]],
            ['key' => 'r', 'layout' => 'repeating_table', 'columns' => [['key' => 'n', 'type' => 'integer', 'label' => ['en' => 'N'], 'max' => 9]]],
            ['key' => 'grid', 'layout' => 'matrix', 'rows' => [['key' => 'adults', 'label' => ['en' => 'Adults']]],
                'columns' => [['key' => 'n', 'type' => 'integer', 'label' => ['en' => 'N'], 'min' => 1]]],
        ]]);
    $found = Checks::rangeViolations($definition, [
        'stats' => ['church_12' => ['_church_id' => 12, 'n' => -1], '_totals' => ['n' => -1]],
        'r' => [['n' => 3], ['n' => 10]],
        'grid' => ['adults' => ['n' => 0]],
    ]);
    expect(collect($found)->map(fn ($v) => [$v['id'], $v['row'], $v['path']])->all())->toBe([
        ['range-min', 'church_12', 'stats.church_12.n'],
        ['range-max', '1', 'r.1.n'],
        ['range-min', 'adults', 'grid.adults.n'],
    ]);
});

// ------------------------------------------------------------------ L196

/** The blocks definition of the paper test, with two churches of the district. */
function p6xBlocksDraft(User $pastor, District $district): array
{
    [$alpha, $beta] = p6xIn(fn () => [
        Church::query()->create(['district_id' => $district->id, 'name' => 'P6X Alpha', 'type' => 'organised']),
        Church::query()->create(['district_id' => $district->id, 'name' => 'P6X Beta', 'type' => 'organised']),
    ]);
    $draft = p6xDraft($pastor, [
        'schema_version' => 2, 'key' => 'sabbath_school_q', 'title' => ['en' => 'P6X BLOCKS'], 'cycle' => 'quarterly',
        'subject_level' => 'district', 'entry_mode' => 'district',
        'sections' => [['key' => 'church', 'layout' => 'blocks', 'title' => ['en' => 'CHURCHES'], 'block_sections' => [
            ['key' => 'head', 'layout' => 'fields', 'title' => ['en' => 'HEAD'], 'fields' => [
                ['key' => 'school', 'type' => 'text', 'label' => ['en' => 'School'], 'required' => true, 'na' => true],
            ]],
        ]]],
    ]);
    p6xIn(fn () => $draft->forceFill(['answers' => ['church' => [
        'church_'.$alpha->id => ['_church_id' => $alpha->id, '_church_name' => 'P6X Alpha', 'head' => ['school' => 'Alpha Primary']],
        'church_'.$beta->id => ['_church_id' => $beta->id, '_church_name' => 'P6X Beta', 'head' => ['school' => 'Beta Primary']],
    ]]])->save());

    return [$draft, 'church_'.$alpha->id, 'church_'.$beta->id];
}

test('inside blocks a mark names the block: a bare key changes nothing, a block mark clears that block only (L196 3)', function () {
    $district = $this->district('Makerere');
    $pastor = $this->makeUser('district_pastor', $district);
    [$draft, $alpha, $beta] = p6xBlocksDraft($pastor, $district);
    $url = "/api/v1/submissions/{$draft->id}";
    $recorded = fn () => p6xIn(fn () => DraftFieldEdit::query()->where('submission_id', $draft->id)->pluck('field_path')->all());

    // A bare key for a field inside blocks: nothing marked, nothing cleared, no draft edit recorded.
    $bare = $this->putJson($url, ['answers' => [], 'changed_paths' => ['na_flags.school'], 'na_flags' => ['school' => true]], p6xH($pastor))->assertOk();
    expect($bare->json('submission.na_flags'))->toBe([])
        ->and($bare->json("submission.answers.church.{$alpha}.head.school"))->toBe('Alpha Primary')
        ->and($bare->json("submission.answers.church.{$beta}.head.school"))->toBe('Beta Primary')
        ->and($recorded())->toBe([]);

    // A block mark clears that block only, and is recorded.
    $mark = "church.{$beta}.school";
    $marked = $this->putJson($url, ['answers' => [], 'changed_paths' => ["na_flags.{$mark}"], 'na_flags' => [$mark => true]], p6xH($pastor))->assertOk();
    expect($marked->json('submission.na_flags'))->toBe([$mark => true])
        ->and($marked->json("submission.answers.church.{$alpha}.head.school"))->toBe('Alpha Primary')
        ->and($marked->json("submission.answers.church.{$beta}.head.school"))->toBeNull()
        ->and($recorded())->toBe(["na_flags.{$mark}"]);
});

test('a mark is true or false: anything else is 422 on a save and on an edit (L196 3)', function () {
    $district = $this->district('Makerere');
    $pastor = $this->makeUser('district_pastor', $district);
    $draft = p6xDraft($pastor, p6xDefinition());
    $url = "/api/v1/submissions/{$draft->id}";
    $this->putJson($url, ['answers' => [], 'changed_paths' => ['na_flags.halls'], 'na_flags' => ['halls' => true]], p6xH($pastor))->assertOk();

    foreach (['yes', 1, null, 'true'] as $bad) {
        $this->putJson($url, ['answers' => [], 'changed_paths' => ['na_flags.halls'], 'na_flags' => ['halls' => $bad]], p6xH($pastor))
            ->assertStatus(422)->assertJsonPath('error.code', 'validation_failed')->assertJsonPath('error.details.0.field', 'na_flags.halls');
    }
    expect(p6xIn(fn () => Submission::query()->findOrFail($draft->id)->na_flags))->toBe(['halls' => true]);

    $masaka = $this->district('Masaka');
    $other = $this->makeUser('district_pastor', $masaka);
    $sent = p6xSent($masaka, p6xDefinition(), ['main' => ['members' => 12, 'halls' => 1]]);
    $this->postJson("/api/v1/submissions/{$sent->id}/edits", ['answers' => [], 'changed_paths' => ['na_flags.halls'], 'na_flags' => ['halls' => 'yes'], 'dry_run' => true], p6xH($other))
        ->assertStatus(422)->assertJsonPath('error.details.0.field', 'na_flags.halls');
    $this->postJson("/api/v1/submissions/{$sent->id}/edits", ['answers' => [], 'changed_paths' => ['na_flags.halls'], 'na_flags' => ['halls' => 'yes']], p6xH($other))
        ->assertStatus(422)->assertJsonPath('error.details.0.field', 'na_flags.halls');
});

test('a mark and a typed value on one field are a conflict in both directions, resolved by keeping either (L196 5)', function () {
    $district = $this->district('Makerere');
    $pastor = $this->makeUser('district_pastor', $district);
    $associate = $this->makeUser('district_pastor', $district, Posting::ASSOCIATE_PASTOR);
    $draft = p6xDraft($pastor, p6xDefinition());
    $url = "/api/v1/submissions/{$draft->id}";
    $stored = fn () => p6xIn(fn () => Submission::query()->findOrFail($draft->id));

    // They mark, I type: my value is held back, the mark stands, the rest is written.
    $base = (int) $draft->answers_version;
    $this->putJson($url, ['answers' => [], 'changed_paths' => ['na_flags.halls'], 'na_flags' => ['halls' => true], 'base_version' => $base], p6xH($pastor))->assertOk();
    $details = $this->putJson($url, ['answers' => ['main' => ['halls' => 3, 'members' => 9]], 'changed_paths' => ['main.halls', 'main.members'], 'base_version' => $base], p6xH($associate))
        ->assertStatus(409)->assertJsonPath('error.code', 'draft_conflict')->json('error.details');
    expect($details['paths'])->toHaveCount(1)
        ->and(array_keys($details['paths'][0]))->toBe(['path', 'theirs', 'mine', 'value_path', 'value', 'by', 'at'])
        ->and($details['paths'][0])->toMatchArray(['path' => 'na_flags.halls', 'theirs' => true, 'mine' => false, 'value_path' => 'main.halls', 'value' => 3])
        ->and($details['paths'][0]['by'])->toBe(['id' => $pastor->id, 'name' => $pastor->name]);
    expect($stored()->na_flags)->toBe(['halls' => true])
        ->and($stored()->answers['main'])->not->toHaveKey('halls')
        ->and($stored()->answers['main']['members'])->toBe(9);

    // Keep the value: the mark lifted and the value path, from the version the conflict names.
    $kept = $this->putJson($url, ['answers' => ['main' => ['halls' => 3]], 'changed_paths' => ['na_flags.halls', 'main.halls'], 'na_flags' => ['halls' => false],
        'base_version' => $details['answers_version'], 'resolved_paths' => ['na_flags.halls', 'main.halls']], p6xH($associate))->assertOk();
    expect($kept->json('submission.na_flags'))->toBe([])
        ->and($kept->json('submission.answers.main.halls'))->toBe(3);

    // They type, I mark: my mark is held back, their value stays.
    $base = (int) $stored()->answers_version;
    $this->putJson($url, ['answers' => ['main' => ['halls' => 4]], 'changed_paths' => ['main.halls'], 'base_version' => $base], p6xH($associate))->assertOk();
    $details = $this->putJson($url, ['answers' => [], 'changed_paths' => ['na_flags.halls'], 'na_flags' => ['halls' => true], 'base_version' => $base], p6xH($pastor))
        ->assertStatus(409)->json('error.details');
    expect($details['paths'])->toHaveCount(1)
        ->and($details['paths'][0])->toMatchArray(['path' => 'na_flags.halls', 'theirs' => false, 'mine' => true, 'value_path' => 'main.halls', 'value' => 4])
        ->and($details['paths'][0]['by']['id'])->toBe($associate->id);
    expect($stored()->na_flags)->toBeNull()
        ->and($stored()->answers['main']['halls'])->toBe(4);

    // Keep the mark: the mark path alone; the value goes.
    $marked = $this->putJson($url, ['answers' => [], 'changed_paths' => ['na_flags.halls'], 'na_flags' => ['halls' => true],
        'base_version' => $details['answers_version'], 'resolved_paths' => ['na_flags.halls']], p6xH($pastor))->assertOk();
    expect($marked->json('submission.na_flags'))->toBe(['halls' => true])
        ->and($marked->json('submission.answers.main.halls'))->toBeNull();

    // A mark they lifted again holds back no value typed from before the lift.
    $base = (int) $stored()->answers_version;
    $this->putJson($url, ['answers' => [], 'changed_paths' => ['na_flags.halls'], 'na_flags' => ['halls' => false], 'base_version' => $base], p6xH($pastor))->assertOk();
    $this->putJson($url, ['answers' => ['main' => ['halls' => 5]], 'changed_paths' => ['main.halls'], 'base_version' => $base], p6xH($associate))
        ->assertOk()->assertJsonPath('submission.answers.main.halls', 5);
});

test('members\' giving in a draft conflict is shown and audited for D2, masked for anyone else (L196 6)', function () {
    $district = $this->district('Makerere');
    $pastor = $this->makeUser('district_pastor', $district);
    $delegate = p6xDelegate($district);
    $draft = p6xDraft($pastor, p6xDefinition(giving: true));
    $url = "/api/v1/submissions/{$draft->id}";
    $version = fn () => (int) p6xIn(fn () => Submission::query()->findOrFail($draft->id)->answers_version);
    $save = fn (User $user, int $gifts, int $base) => $this->putJson($url, ['answers' => ['gv' => ['gv4' => $gifts]], 'changed_paths' => ['gv.gv4'], 'base_version' => $base], p6xH($user));

    // The pastor gives first: the delegate's save from before it sees no value and leaves no read.
    $base = $version();
    $save($pastor, 80, $base)->assertOk();
    $masked = $save($delegate, 20, $base)->assertStatus(409)->json('error.details.paths');
    expect($masked)->toHaveCount(1)
        ->and($masked[0])->toMatchArray(['path' => 'gv.gv4', 'theirs' => '•••', 'mine' => '•••'])
        ->and(p6xGivingReads($delegate, $draft))->toHaveCount(0);

    // The delegate gives first: the pastor's save from before it shows both values, and that is a read.
    $base = $version();
    $save($delegate, 30, $base)->assertOk();
    $shown = $save($pastor, 90, $base)->assertStatus(409)->json('error.details.paths');
    expect($shown)->toHaveCount(1)
        ->and($shown[0])->toMatchArray(['path' => 'gv.gv4', 'theirs' => 30, 'mine' => 90])
        ->and(p6xGivingReads($pastor, $draft, 'draft_conflict'))->toHaveCount(1)
        ->and(p6xGivingReads($pastor, $draft, 'draft_conflict')->first()->meta['rows'])->toBe(1);
});

test('a warning in a section the editor cannot see that the latest version had carries over, with its note (L196 8)', function () {
    $district = $this->district('Makerere');
    $pastor = $this->makeUser('district_pastor', $district);
    $delegate = p6xDelegate($district);
    $sent = p6xSentWithWarnings($district, p6xDefinition(giving: true, ratio: true),
        ['main' => ['members' => 12, 'visitors' => 2, 'halls' => 1], 'gv' => ['gv3' => 7, 'gv4' => 30]], $pastor, ['gv-low'], ['gv-low' => 'Treasurer confirmed']);
    $edits = "/api/v1/submissions/{$sent->id}/edits";
    $body = fn (int $members) => ['answers' => ['main' => ['members' => $members]], 'changed_paths' => ['main.members'], 'warning_notes' => ['gv-low' => 'Not mine to say']];
    $latestEdit = fn () => p6xIn(fn () => SubmissionRevision::query()->where('submission_id', $sent->id)->where('action', 'edit')->latest('version')->firstOrFail()->snapshot);

    $dry = $this->postJson($edits, $body(13) + ['dry_run' => true], p6xH($delegate))->assertOk();
    expect($dry->json('hidden'))->toBe(['missing' => 0, 'errors' => 0, 'warnings' => 0])
        ->and($dry->json('warnings'))->toBe([]);

    // The delegate's typo fix goes through: the confirmed giving warning and its note are kept.
    $this->postJson($edits, $body(13), p6xH($delegate))->assertOk()->assertJsonPath('submission.answers.main.members', 13);
    expect(collect($latestEdit()['warnings'])->pluck('id')->all())->toBe(['gv-low'])
        ->and($latestEdit()['warning_notes'])->toBe(['gv-low' => 'Treasurer confirmed']);
    // And again from that edit, which now is the latest version.
    $this->postJson($edits, $body(14), p6xH($delegate))->assertOk();
    expect($latestEdit()['warning_notes'])->toBe(['gv-low' => 'Treasurer confirmed']);
});

test('a new warning in a section the editor cannot see blocks the edit, with a count (L196 8)', function () {
    $district = $this->district('Makerere');
    $pastor = $this->makeUser('district_pastor', $district);
    $delegate = p6xDelegate($district);
    $sent = p6xSentWithWarnings($district, p6xDefinition(giving: true, ratio: true),
        ['main' => ['members' => 12, 'visitors' => 2, 'halls' => 1], 'gv' => ['gv3' => 7, 'gv4' => 60]], $pastor, []);
    $edits = "/api/v1/submissions/{$sent->id}/edits";
    // Five members and seven givers: the ratio warning reads the giving the delegate cannot see.
    $body = ['answers' => ['main' => ['members' => 5]], 'changed_paths' => ['main.members']];

    $dry = $this->postJson($edits, $body + ['dry_run' => true], p6xH($delegate))->assertOk();
    expect($dry->json('hidden'))->toBe(['missing' => 0, 'errors' => 0, 'warnings' => 1])
        ->and($dry->json('warnings'))->toBe([]);

    $error = $this->postJson($edits, $body + ['acknowledged_warnings' => ['gv-ratio']], p6xH($delegate))->assertStatus(422)->json('error');
    expect($error['code'])->toBe('hidden_problems')
        ->and($error['message'])->toBe(__('cuc.errors.hidden_problems'))
        ->and($error['details'])->toBe(['field' => 'answers', 'hidden' => ['missing' => 0, 'errors' => 0, 'warnings' => 1]]);
    expect($sent->fresh()->answers['main']['members'])->toBe(12);

    // Someone who sees the giving ticks it and makes the edit.
    $this->postJson($edits, $body, p6xH($pastor))->assertStatus(422)->assertJsonPath('error.code', 'warnings_unacknowledged');
    $this->postJson($edits, $body + ['acknowledged_warnings' => ['gv-ratio']], p6xH($pastor))->assertOk();
});

test('an error in a section the editor cannot see gives a count, and the edit refuses (L196 8)', function () {
    $district = $this->district('Makerere');
    $pastor = $this->makeUser('district_pastor', $district);
    $delegate = p6xDelegate($district);
    $sent = p6xSentWithWarnings($district, p6xDefinition(giving: true),
        ['main' => ['members' => 12, 'visitors' => 2, 'halls' => 1], 'gv' => ['gv3' => 7, 'gv4' => 5]], $pastor, ['gv-low']);
    $edits = "/api/v1/submissions/{$sent->id}/edits";
    $body = ['answers' => ['main' => ['members' => 13]], 'changed_paths' => ['main.members']];

    $dry = $this->postJson($edits, $body + ['dry_run' => true], p6xH($delegate))->assertOk();
    expect($dry->json('hidden'))->toBe(['missing' => 0, 'errors' => 1, 'warnings' => 0])
        ->and($dry->json('errors'))->toBe([]);
    $this->postJson($edits, $body, p6xH($delegate))->assertStatus(422)->assertJsonPath('error.code', 'check_failed');
    expect($sent->fresh()->answers['main']['members'])->toBe(12);
});

test('edit conflict paths read each edit\'s version from its revision row, edits that kept none included (L196 9)', function () {
    $district = $this->district('Makerere');
    $pastor = $this->makeUser('district_pastor', $district);
    $associate = $this->makeUser('district_pastor', $district, Posting::ASSOCIATE_PASTOR);
    $draft = p6xDraft($pastor, p6xDefinition());
    $url = "/api/v1/submissions/{$draft->id}";
    $this->putJson($url, ['answers' => ['main' => ['members' => 12, 'visitors' => 2, 'halls' => 1]]], p6xH($pastor))->assertOk();
    $this->postJson("{$url}/submit", [], p6xH($pastor))->assertOk();
    $this->postJson("{$url}/edits", ['answers' => ['main' => ['members' => 13]], 'changed_paths' => ['main.members']], p6xH($pastor))->assertOk();
    $this->postJson("{$url}/edits", ['answers' => ['main' => ['visitors' => 3]], 'changed_paths' => ['main.visitors']], p6xH($pastor))->assertOk();
    // Edits saved before 172d291 kept no version in their snapshot.
    p6xIn(fn () => SubmissionRevision::query()->where('submission_id', $draft->id)->where('action', 'edit')->get()
        ->each(function (SubmissionRevision $r) {
            $snapshot = $r->snapshot;
            unset($snapshot['answers_version']);
            $r->forceFill(['snapshot' => $snapshot])->save();
        }));
    $current = (int) p6xIn(fn () => Submission::query()->findOrFail($draft->id)->answers_version);
    $paths = fn (int $base) => collect($this->postJson("{$url}/edits", ['answers' => ['main' => ['halls' => 2]], 'changed_paths' => ['main.halls'], 'base_version' => $base], p6xH($associate))
        ->assertStatus(409)->json('error.details.paths'))->pluck('path')->all();

    expect($paths($current - 1))->toBe(['main.attendance', 'main.visitors'])
        ->and($paths($current - 2))->toBe(['main.attendance', 'main.members', 'main.visitors']);
});

test('the send drops a marked field\'s value and keeps only the marks the definition allows (L196 10)', function () {
    $pastor = $this->makeUser('district_pastor', $this->district('Makerere'));
    $draft = p6xDraft($pastor, p6xDefinition());
    // A value left under a mark (an older client, or stored by hand), and a mark no field allows.
    p6xIn(fn () => $draft->forceFill(['answers' => ['main' => ['members' => 12, 'halls' => 4321]], 'na_flags' => ['halls' => true, 'zzz' => true]])->save());

    $sent = $this->postJson("/api/v1/submissions/{$draft->id}/submit", [], p6xH($pastor))->assertOk();
    expect($sent->json('submission.answers.main.halls'))->toBeNull()
        ->and($sent->json('submission.na_flags'))->toBe(['halls' => true]);
    $stored = p6xIn(fn () => Submission::query()->findOrFail($draft->id));
    $snapshot = p6xIn(fn () => SubmissionRevision::query()->where('submission_id', $draft->id)->where('action', 'submit')->firstOrFail()->snapshot);
    $metrics = p6xIn(fn () => Metric::query()->where('submission_id', $draft->id)->pluck('value_num')->map(fn ($v) => $v === null ? null : (float) $v)->all());
    expect($stored->answers['main'])->not->toHaveKey('halls')
        ->and($stored->na_flags)->toBe(['halls' => true])
        ->and($snapshot['answers']['main'])->not->toHaveKey('halls')
        ->and($snapshot['na_flags'])->toBe(['halls' => true])
        ->and($metrics)->not->toContain(4321.0);
});

test('a form period is open from its first day in the conference\'s timezone (L196 10, L187)', function () {
    $pastor = $this->makeUser('district_pastor', $this->district('Makerere'));
    // Half past midnight on 1 January in Kampala: still 31 December by the server's UTC clock.
    $this->travelTo(CarbonImmutable::parse('2027-01-01 00:30:00', 'Africa/Kampala')->utc());
    $periods = collect($this->getJson('/api/v1/forms/sabbath_school_q', p6xH($pastor))->assertOk()->json('periods'))
        ->keyBy(fn (array $p) => $p['year'].'-'.$p['number']);

    expect($periods['2027-1']['open'])->toBeTrue()
        ->and($periods['2027-2']['open'])->toBeFalse()
        ->and($periods['2026-4']['open'])->toBeTrue();
});

test('the 403 envelope is for the API only, as the 404 one (L196 10)', function () {
    Route::get('/p6x-web-forbidden', fn () => abort(403, 'Web refusal'));
    Route::get('/api/v1/p6x-api-forbidden', fn () => abort(403, 'API refusal'));

    $web = $this->getJson('/p6x-web-forbidden')->assertForbidden();
    expect($web->json('error'))->toBeNull()
        ->and($web->json('message'))->toBe('Web refusal');
    $this->getJson('/api/v1/p6x-api-forbidden')->assertForbidden()
        ->assertExactJson(['error' => ['code' => 'forbidden', 'message' => 'API refusal', 'details' => null]]);
});
