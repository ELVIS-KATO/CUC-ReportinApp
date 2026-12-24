<?php

/*
 * D80, D81, D82 (docs/p2/DESIGN.md section 9): no CUC name, wording, timezone, currency, sample
 * data or form key is written in the code, the translation files or the config. Seeders,
 * migrations, database/forms and tests are data and are not scanned. A literal that truly must stay
 * goes in P2_ALLOWED with its reason.
 */

const P2_SCANNED = ['app', 'resources/views', 'routes', 'lang', 'config'];

/** Plain strings that must not appear anywhere in the scanned code (comments included). */
const P2_STRINGS = [
    'Africa/Kampala', "'UGX'", '"UGX"', 'CUC office', 'CUC reporting system', 'cuc-backup', 'KMZ',
    'Central Uganda', 'CUC Reporting', "'CUC'", '"CUC"', 'Kampala Central', 'Kampala time',
];

/** Form keys used as literals: quoted, or a URL segment. Prose in comments may still name them. */
const P2_FORM_KEYS = ['church_monthly', 'womens_ministries_q', 'secretary_stats_q', 'church_tithe_q', 'district_monthly'];

/** path => [needle => reason]. Empty: nothing needs to stay. */
const P2_ALLOWED = [];

/**
 * "Today" as a calendar date must come from ConferenceClock (D82, review S4): the server runs in
 * UTC, so `now()->toDateString()` is the wrong day between midnight and 03:00 in Kampala. Times
 * kept for storage stay UTC (`now()`, `now()->addHours()`), so only calendar reads are flagged.
 */
const P2_CLOCK_PATTERNS = [
    '~(?<![\w:>$])now\(\)->(toDateString|year|month|day|startOfDay|endOfDay|isToday)\b~' => 'now() read as a calendar day',
    // StructureTimeline::today() is ConferenceClock::today() for the current conference (phase 2B).
    '~(?<!ConferenceClock::)(?<!StructureTimeline::)(?<![\w>$])today\(\)~' => 'today()',
    '~\bCarbon(Immutable)?::(today|now)\(\)->(toDateString|year|month|day|startOfDay)\b~' => 'Carbon::now() read as a calendar day',
    '~\bCarbon(Immutable)?::today\(~' => 'Carbon::today()',
];

/** path => [pattern label => reason]. */
const P2_CLOCK_ALLOWED = [];

/** @return iterable<string, string> relative path => file text */
function p2ScannedFiles(array $dirs): iterable
{
    $base = dirname(__DIR__, 2);
    foreach ($dirs as $dir) {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base.'/'.$dir, FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }
            yield str_replace('\\', '/', substr($file->getPathname(), strlen($base) + 1)) => file_get_contents($file->getPathname());
        }
    }
}

test('no D80 string or form-key literal remains in app, views, routes, lang or config', function () {
    $found = [];
    foreach (p2ScannedFiles(P2_SCANNED) as $relative => $text) {
        foreach (P2_STRINGS as $needle) {
            if (str_contains($text, $needle) && ! isset(P2_ALLOWED[$relative][$needle])) {
                $found[] = "{$relative}: {$needle}";
            }
        }
        foreach (P2_FORM_KEYS as $key) {
            if (preg_match('~[\'"/]'.preg_quote($key, '~').'(?![a-z0-9_])~', $text) && ! isset(P2_ALLOWED[$relative][$key])) {
                $found[] = "{$relative}: {$key}";
            }
        }
    }

    expect($found)->toBe([]);
});

test('every calendar "today" in app comes from the conference clock (D82)', function () {
    $found = [];
    foreach (p2ScannedFiles(['app']) as $relative => $text) {
        foreach (P2_CLOCK_PATTERNS as $pattern => $label) {
            if (preg_match_all($pattern, $text, $m) && ! isset(P2_CLOCK_ALLOWED[$relative][$label])) {
                $found[] = "{$relative}: {$label}";
            }
        }
    }

    expect($found)->toBe([]);
});

test('the clock guard catches what it is meant to', function () {
    $hits = fn (string $code) => collect(P2_CLOCK_PATTERNS)->keys()->contains(fn ($p) => preg_match($p, $code) === 1) ? 1 : 0;
    expect($hits('$d = now()->toDateString();'))->toBe(1)
        ->and($hits('$y = now()->year;'))->toBe(1)
        ->and($hits('$t = today();'))->toBe(1)
        ->and($hits('$t = Carbon::today();'))->toBe(1)
        ->and($hits('$t = ConferenceClock::today($id);'))->toBe(0)
        ->and($hits('$t = StructureTimeline::today();'))->toBe(0)
        ->and($hits('$t = StructureTimeline::today($id);'))->toBe(0)
        ->and($hits('$t = Other::today();'))->toBe(1)
        ->and($hits('$t = ConferenceClock::now($id)->toDateString();'))->toBe(0)
        ->and($hits("'submitted_at' => now(),"))->toBe(0)
        ->and($hits('$e = now()->addHours(3);'))->toBe(0);
});
