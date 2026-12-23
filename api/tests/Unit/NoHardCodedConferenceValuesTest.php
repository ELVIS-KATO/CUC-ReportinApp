<?php

/*
 * D80, D81, D82 (docs/p2/DESIGN.md section 9): no CUC name, wording, timezone, currency, sample
 * data or form key is written in the code. Seeders, migrations, database/forms and tests are data
 * and are not scanned. A literal that truly must stay goes in ALLOWED with its reason.
 */

const P2_SCANNED = ['app', 'resources/views', 'routes'];

/** Plain strings that must not appear anywhere in the scanned code (comments included). */
const P2_STRINGS = ['Africa/Kampala', "'UGX'", '"UGX"', 'CUC office', 'CUC reporting system', 'cuc-backup', 'KMZ', 'Kampala Central'];

/** Form keys used as literals: quoted, or a URL segment. Prose in comments may still name them. */
const P2_FORM_KEYS = ['church_monthly', 'womens_ministries_q', 'secretary_stats_q', 'church_tithe_q', 'district_monthly'];

/** path => [needle => reason]. Empty: nothing needs to stay. */
const P2_ALLOWED = [];

test('no D80 string or form-key literal remains in app, views or routes', function () {
    $base = dirname(__DIR__, 2);
    $found = [];
    foreach (P2_SCANNED as $dir) {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base.'/'.$dir, FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if (! $file->isFile() || ! in_array($file->getExtension(), ['php'], true)) {
                continue;
            }
            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($base) + 1));
            $text = file_get_contents($file->getPathname());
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
    }

    expect($found)->toBe([]);
});
