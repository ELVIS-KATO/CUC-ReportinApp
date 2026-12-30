<?php

use App\Forms\Definition;
use App\Forms\DefinitionUpgrader;
use App\Forms\DefinitionValidator;

/*
 * Stage B2 (L108, L114, L118): the 14 definitions were rewritten as schema v2. tests/Fixtures/forms-v1
 * holds each file exactly as it was before (the published v1). Every answer a report can hold must
 * still map 1:1: the same answer paths, with the same type, formula and rules, so no stored answer
 * is lost, renamed or read differently (D45).
 */

const B2_FIXTURES = __DIR__.'/../Fixtures/forms-v1';

/** L114: the entry mode of every form. */
const B2_ENTRY_MODES = [
    'church_monthly' => 'both', 'church_tithe_q' => 'both', 'monthly_financial' => 'both', 'stewardship_q' => 'both',
    'secretary_stats_q' => 'both', 'district_monthly' => 'district', 'sabbath_school_q' => 'district',
    'personal_ministries_q' => 'district', 'digital_media_q' => 'district', 'land_q' => 'district',
    'development_h' => 'district', 'youth_m' => 'district', 'youth_q' => 'district', 'womens_ministries_q' => 'district',
];

/** D44 (docs/paper-forms/INVENTORY.md "Page layout choice"): wide tables print landscape. */
const B2_LANDSCAPE = [
    'church_monthly', 'digital_media_q', 'secretary_stats_q', 'womens_ministries_q', 'church_tithe_q', 'land_q', 'monthly_financial',
];

/**
 * The only meaning changes B2 makes, path by path: L113 starting values (figures the three District
 * Leader monthlies collect) and the Women's entity, which names the district once it is per district.
 */
const B2_CHANGES = [
    'sabbath_school_q' => ['g.g2' => ['default_expr' => "monthly_sum('c.c5')"], 'g.g4' => ['default_expr' => "monthly_sum('c.c9')"]],
    'womens_ministries_q' => ['report.entity' => ['source' => 'district.name']],
    // Phase 4 review (paper-F7): the District Leader's A items print what the server knows.
    'district_monthly' => [
        'a.a_leader_name' => ['source' => 'pastor.name'], 'a.a_district' => ['source' => 'district.name'],
        'a.a_zone' => ['source' => 'zone.name'], 'a.a_submission_date' => ['source' => 'submission.date'],
    ],
];

/**
 * Phase 4 review (paper-F5, paper-F6; D3, L107): typed names and signatures printed beside the
 * digital sign-off are gone from the new versions; the sign-off is the only name. The stewardship
 * leader's signature is removed by D3, and the typed treasurer name by L124 (the treasurer's
 * confirmation prints in its place). Reports already filled keep them on their own version (D45).
 */
const B2_REMOVED = [
    'district_monthly' => ['n.n_leader_name'],
    'sabbath_school_q' => ['l.l_leader_name'],
    'land_q' => ['g.signature'],
    'development_h' => ['sign.district_leader'],
    'stewardship_q' => ['church.*.sign.coordinator_name', 'church.*.sign.district_leader_name', 'church.*.sign.treasurer_name'],
];

/**
 * Owner decisions after B2 that change a form's answers on purpose. Each is a new published version
 * (D45: reports already filled stay on theirs), and the v1 fixture is left as it was. D87 (27 Dec
 * 2026): youth_q item 4 replaces its two rows with the services held and the persons by club, with
 * warning checks only.
 */
const B2_LATER = [
    'youth_q' => [
        'removed' => ['a.a4_held', 'a.a4_persons'],
        'added' => [
            'a_services.a4a', 'a_services.a4b',
            'a_persons.adventurers.invested', 'a_persons.adventurers.inducted', 'a_persons.pathfinders.invested', 'a_persons.pathfinders.inducted',
            'a_persons.ambassadors.invested', 'a_persons.ambassadors.inducted', 'a_persons.mg_syl.invested', 'a_persons.mg_syl.inducted',
        ],
        'checks' => [
            'form:yq-4-invested-no-service', 'form:yq-4-inducted-no-service', 'form:yq-4-adventurer-members',
            'form:yq-4-pathfinder-members', 'form:yq-4-ambassador-members', 'form:yq-4-mg-syl-leaders',
        ],
    ],
];

/** Element keys that decide what an answer is and how it is read; labels, notes and layout are free. */
const B2_MEANING = [
    'type', 'calc', 'prefill', 'source', 'read_only', 'required', 'zero', 'na', 'min', 'max', 'step', 'options',
    'blank_as_zero', 'carry_forward', 'carry_from', 'running_total', 'total', 'column',
];

function b2Load(string $path): array
{
    return json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
}

/** @return array<string, array<string, mixed>> answer path => what the answer means */
function b2AnswerPaths(array $definition): array
{
    $out = [];
    foreach ($definition['sections'] ?? [] as $section) {
        b2SectionPaths($section, (string) $section['key'], $out);
    }
    ksort($out);

    return $out;
}

function b2SectionPaths(array $section, string $prefix, array &$out): void
{
    $isAnswer = fn (array $e) => isset($e['key']) && ! in_array($e['type'] ?? null, ['heading', 'blank', 'static_text'], true);
    $meaning = fn (array $e) => array_intersect_key($e, array_flip(B2_MEANING)) + ['type' => 'integer', 'default_expr' => $e['default_expr'] ?? null];

    switch ($section['layout'] ?? 'fields') {
        case 'fields':
        case 'narrative':
        case 'two_column_items':
            foreach ([...($section['fields'] ?? []), ...($section['items'] ?? [])] as $e) {
                if ($isAnswer($e)) {
                    $out["{$prefix}.{$e['key']}"] = $meaning($e);
                }
            }
            break;
        case 'table':
            foreach ($section['rows'] ?? [] as $e) {
                if ($isAnswer($e)) {
                    $out["{$prefix}.{$e['key']}"] = $meaning($e);
                }
            }
            break;
        case 'matrix':
            foreach ($section['rows'] ?? [] as $row) {
                foreach ($section['columns'] ?? [] as $c) {
                    if ($isAnswer($c)) {
                        $out["{$prefix}.{$row['key']}.{$c['key']}"] = $meaning($c);
                    }
                }
            }
            break;
        case 'church_table':
            foreach ($section['columns'] ?? [] as $c) {
                if ($isAnswer($c)) {
                    $out["{$prefix}.*.{$c['key']}"] = $meaning($c);
                }
            }
            break;
        case 'repeating_table':
            foreach ($section['columns'] ?? [] as $c) {
                if ($isAnswer($c)) {
                    $out["{$prefix}.[].{$c['key']}"] = $meaning($c);
                }
            }
            $out["{$prefix}.[]"] = ['derive_rows' => $section['derive_rows'] ?? null, 'min_rows' => $section['min_rows'] ?? null];
            break;
        case 'blocks':
            foreach ($section['block_sections'] ?? [] as $inner) {
                b2SectionPaths($inner, "{$prefix}.*.{$inner['key']}", $out);
            }
            break;
        case 'sign_off':
            break; // no answers (D3)
        default:
            throw new RuntimeException("unknown layout in {$prefix}");
    }
}

/** @return array<string, array{severity: string, expr: string}> every check by section and id */
function b2Checks(array $definition): array
{
    $out = [];
    $add = function (string $where, array $checks) use (&$out) {
        foreach ($checks as $c) {
            $out["{$where}:{$c['id']}"] = ['severity' => $c['severity'], 'expr' => $c['expr']];
        }
    };
    $add('form', $definition['checks'] ?? []);
    $walk = function (array $sections, string $prefix) use (&$walk, $add) {
        foreach ($sections as $s) {
            $add("{$prefix}{$s['key']}.row", $s['row_checks'] ?? []);
            $add("{$prefix}{$s['key']}.block", $s['block_checks'] ?? []);
            $walk($s['block_sections'] ?? [], "{$prefix}{$s['key']}.");
        }
    };
    $walk($definition['sections'] ?? [], '');
    ksort($out);

    return $out;
}

function b2Forms(): array
{
    $keys = array_map(fn ($f) => basename($f, '.json'), glob(B2_FIXTURES.'/*.json'));
    sort($keys);

    return $keys;
}

test('the v1 fixtures are the 14 definitions, and every one has its v2 file', function () {
    // D97 (L342.4): the weekly report was born v2 in phase 11 and has no v1 fixture.
    expect(b2Forms())->toHaveCount(14)
        ->and(b2Forms())->toBe(collect(glob(database_path('forms/*.json')))->map(fn ($f) => basename($f, '.json'))
        ->reject(fn ($key) => $key === 'church_weekly')->sort()->values()->all());
});

test('every v2 definition keeps the answers of its v1 one, path for path (D45, L108)', function (string $key) {
    $old = DefinitionUpgrader::toV2(b2Load(B2_FIXTURES."/{$key}.json"));
    $new = b2Load(database_path("forms/{$key}.json"));

    $later = B2_LATER[$key] ?? ['removed' => [], 'added' => [], 'checks' => []];
    $oldPaths = array_diff_key(b2AnswerPaths($old), array_flip([...(B2_REMOVED[$key] ?? []), ...$later['removed']]));
    $newPaths = b2AnswerPaths($new);
    foreach ([...(B2_REMOVED[$key] ?? []), ...$later['removed']] as $path) {
        expect(b2AnswerPaths($old))->toHaveKey($path); // a listed removal names a real v1 answer
    }
    foreach ($later['added'] as $path) {
        expect($newPaths)->toHaveKey($path)->and(b2AnswerPaths($old))->not->toHaveKey($path); // a listed addition is new
    }
    $newPaths = array_diff_key($newPaths, array_flip($later['added']));
    expect(array_keys($newPaths))->toBe(array_keys($oldPaths), "{$key}: an answer path was lost, renamed or added");

    foreach ($oldPaths as $path => $meaning) {
        $expected = array_replace($meaning, B2_CHANGES[$key][$path] ?? []);
        expect($newPaths[$path])->toEqual($expected, "{$key}.{$path} changed its meaning");
    }
    foreach (B2_CHANGES[$key] ?? [] as $path => $change) {
        // A listed change is a real change: a starting value where there was none, a new source.
        foreach ($change as $k => $value) {
            expect($oldPaths[$path][$k] ?? null)->not->toBe($value);
        }
    }

    // Checks, cycle and the other document keys that decide how a report is read stay the same;
    // a later decision's checks are warnings only.
    $newChecks = b2Checks($new);
    foreach ($later['checks'] as $check) {
        expect($newChecks)->toHaveKey($check)->and($newChecks[$check]['severity'])->toBe('warning');
    }
    expect(array_diff_key($newChecks, array_flip($later['checks'])))->toBe(b2Checks($old));
    // Phase 5 (L157): the three office forms name their owner office; nothing else of theirs changes.
    $owners = ['church_monthly' => 'president', 'district_monthly' => 'president', 'secretary_stats_q' => 'executive_secretary'];
    if (isset($owners[$key])) {
        expect($old['owner_department'] ?? null)->toBeNull()->and($new['owner_department'] ?? null)->toBe($owners[$key]);
        $old['owner_department'] = $owners[$key];
    }
    foreach (['key', 'cycle', 'applies_from', 'owner_department', 'row_statuses', 'requires_sign_off', 'filler', 'due_rule'] as $k) {
        expect($new[$k] ?? null)->toBe($old[$k] ?? null, "{$key}: {$k}");
    }
    // The title block keeps every header item it had (the paper view prints them, L109).
    $headerKeys = fn (array $d) => array_column($d['header'] ?? [], 'key');
    expect(array_diff($headerKeys($old), $headerKeys($new)))->toBe([]);
})->with(b2Forms());

test('every v2 file is schema v2 with its entry mode and A4 page (L106, L114, D44)', function (string $key) {
    $file = b2Load(database_path("forms/{$key}.json"));
    expect($file['schema_version'] ?? null)->toBe(2)
        ->and(DefinitionUpgrader::toV2($file))->toBe($file) // already v2: nothing for the upgrader to do
        ->and($file['entry_mode'])->toBe(B2_ENTRY_MODES[$key])
        ->and($file['print']['paper'])->toBe('A4')
        ->and($file['print']['orientation'])->toBe(in_array($key, B2_LANDSCAPE, true) ? 'landscape' : 'portrait')
        ->and($file['print']['font_pt'])->toBeGreaterThanOrEqual(8);
    // No v1 key is left (the validator refuses them in a v2 document, `removed_key`) and the engine
    // accepts the file.
    expect(DefinitionValidator::issues($file))->toBe([])
        ->and((new Definition($file))->key())->toBe($key);
})->with(b2Forms());

test('the sections with signature lines on paper end in a sign-off (D3)', function () {
    $signOffs = [];
    foreach (b2Forms() as $key) {
        foreach (b2Load(database_path("forms/{$key}.json"))['sections'] as $i => $section) {
            if ($section['layout'] === 'sign_off') {
                $signOffs[$key][] = [$section['key'], array_column($section['entries'], 'role')];
            }
        }
    }

    expect($signOffs)->toEqual([
        'district_monthly' => [['n_sign_off', ['submitter']]],
        'sabbath_school_q' => [['l_sign_off', ['submitter']]],
        'development_h' => [['sign_off', ['submitter']]],
        'land_q' => [['g_sign_off', ['receiver']]],
    ]);

    // Stewardship is one sheet per church: each church block ends in its own sign-off, right after
    // the paper's signature lines (paper-F5): the pastor's and the treasurer's confirmations (L124, D3).
    $inner = collect(b2Load(database_path('forms/stewardship_q.json'))['sections'])->firstWhere('key', 'church')['block_sections'];
    $keys = array_column($inner, 'key');
    expect(array_slice($keys, -2))->toBe(['sign', 'sign_off'])
        ->and(end($inner)['entries'])->toBe([
            ['role' => 'pastor', 'label' => ['en' => 'District Leader']],
            ['role' => 'treasurer', 'label' => ['en' => 'Local church Treasurer']],
        ]);
});

test('the Women\'s zone version is kept unchanged as history; the current file is per district (L118)', function () {
    $history = database_path('forms/history/womens_ministries_q.v1.json');
    expect(file_get_contents($history))->toBe(file_get_contents(B2_FIXTURES.'/womens_ministries_q.json'));

    $zone = b2Load($history);
    $district = b2Load(database_path('forms/womens_ministries_q.json'));
    expect($zone['subject_level'])->toBe('zone')
        ->and($district['subject_level'])->toBe('district')
        // The first quarter after publishing (the default rule, so it never switches an open quarter).
        ->and($district)->not->toHaveKey('applies_from')
        ->and(collect($district['sections'][0]['fields'])->firstWhere('key', 'entity')['source'])->toBe('district.name');
});
