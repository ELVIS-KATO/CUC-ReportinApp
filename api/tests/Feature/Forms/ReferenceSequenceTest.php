<?php

use App\Models\Form;
use App\Models\Period;
use App\Models\ReferenceCounter;
use App\Models\Submission;
use App\Services\ReferenceSequence;
use App\Services\SubmissionService;
use App\Support\CurrentConference;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;

/*
 * L112, D13: reference numbers come from a per conference, per year counter taken under a row lock.
 * Two sends at the same moment get different numbers; numbers already issued never change; the
 * format is the same as before (PREFIX-YEAR-CYCLE-SUBJECT-SEQ).
 */

function rsIn(callable $fn): mixed
{
    return app(CurrentConference::class)->within(test()->cuc()->id, $fn);
}

/** A database connection outside the test's transaction (what the racing processes see). */
function rsOutside(): Connection
{
    config(['database.connections.rs_outside' => config('database.connections.'.config('database.default'))]);
    DB::purge('rs_outside');

    return DB::connection('rs_outside');
}

test('two sends racing on separate connections get distinct, gap-free numbers', function () {
    $conferenceId = $this->cuc()->id;
    $year = 2099; // a year no report uses, so the counter starts at 0 and is removed afterwards
    $outside = rsOutside();
    $outside->table('reference_counters')->where('conference_id', $conferenceId)->where('year', $year)->delete();

    $connection = config('database.connections.'.config('database.default'));
    $env = array_merge(getenv(), [
        'APP_ENV' => 'testing',
        'DB_CONNECTION' => config('database.default'),
        'DB_HOST' => (string) ($connection['host'] ?? '127.0.0.1'),
        'DB_PORT' => (string) ($connection['port'] ?? '3306'),
        'DB_DATABASE' => (string) $connection['database'],
        'DB_USERNAME' => (string) ($connection['username'] ?? ''),
        'DB_PASSWORD' => (string) ($connection['password'] ?? ''),
        'DB_URL' => '',
    ]);
    $script = base_path('tests/Fixtures/reference-race.php');
    $count = 20;

    try {
        $runs = [];
        foreach ([1, 2] as $side) {
            $pipes = [];
            $process = proc_open([PHP_BINARY, $script, (string) $conferenceId, (string) $year, (string) $count],
                [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path(), $env);
            expect($process)->not->toBeFalse();
            $runs[] = [$process, $pipes];
        }
        $numbers = [];
        foreach ($runs as [$process, $pipes]) {
            $out = stream_get_contents($pipes[1]);
            $err = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            expect(proc_close($process))->toBe(0, $err);
            $numbers[] = json_decode((string) $out, true, flags: JSON_THROW_ON_ERROR);
        }

        $all = [...$numbers[0], ...$numbers[1]];
        sort($all);
        expect($numbers[0])->toHaveCount($count)->and($numbers[1])->toHaveCount($count)
            ->and(array_unique($all))->toHaveCount(2 * $count)
            ->and($all)->toBe(range(1, 2 * $count))
            ->and((int) $outside->table('reference_counters')->where('conference_id', $conferenceId)->where('year', $year)->value('last_value'))->toBe(2 * $count);
    } finally {
        $outside->table('reference_counters')->where('conference_id', $conferenceId)->where('year', $year)->delete();
        DB::disconnect('rs_outside');
    }
});

test('a new year continues after the highest number already issued; issued numbers never change', function () {
    $period = rsIn(fn () => Period::query()->where('cycle', 'monthly')->where('year', 2026)->where('number', 10)->firstOrFail());
    $form = rsIn(fn () => Form::query()->where('key', 'district_monthly')->firstOrFail());
    $district = $this->district('Makerere');
    rsIn(fn () => ReferenceCounter::query()->where('year', 2026)->forceDelete());
    $old = rsIn(fn () => Submission::query()->create([
        'form_id' => $form->id, 'form_version_id' => $form->current_version_id, 'period_id' => $period->id,
        'subject_type' => 'district', 'district_id' => $district->id, 'zone_id' => $district->zone_id, 'status' => 'submitted',
        'answers' => [], 'reference_no' => 'CUC-2026-M10-OLD-0041', 'submitted_at' => now(),
    ]));

    expect(rsIn(fn () => ReferenceSequence::next($this->cuc()->id, 2026)))->toBe(42)
        ->and(rsIn(fn () => ReferenceSequence::next($this->cuc()->id, 2026)))->toBe(43)
        ->and(rsIn(fn () => ReferenceSequence::next($this->cuc()->id, 2027)))->toBe(1)
        ->and($old->fresh()->reference_no)->toBe('CUC-2026-M10-OLD-0041');
});

test('a send takes its number from the counter, in the same format as before', function () {
    $pastor = $this->makeUser('district_pastor', $this->district('Makerere'));
    $sent = rsIn(function () use ($pastor) {
        $form = Form::query()->where('key', 'youth_m')->firstOrFail();
        $period = Period::query()->where('cycle', 'monthly')->where('year', 2026)->where('number', 10)->firstOrFail();
        $draft = SubmissionService::draft($pastor, $form, $period);
        $answers = [];
        foreach ($draft->formVersion->definition['sections'] as $section) {
            foreach ($section['rows'] ?? [] as $row) {
                if (isset($row['key'])) {
                    $answers[$section['key']][$row['key']] = 1;
                }
            }
        }
        SubmissionService::saveDraft($draft, $answers);
        $warnings = collect(SubmissionService::preview($draft->fresh())['violations'])->where('severity', 'warning')->pluck('id')->all();

        return SubmissionService::submit($draft->fresh(), $pastor, $warnings);
    });
    $counter = rsIn(fn () => ReferenceCounter::query()->where('year', 2026)->firstOrFail());

    expect($sent->reference_no)->toMatch('/^[A-Z0-9-]+-2026-M10-MAKERERE-\d{4}$/')
        ->and((int) substr($sent->reference_no, -4))->toBe($counter->last_value);
});
