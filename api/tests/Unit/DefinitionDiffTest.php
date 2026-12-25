<?php

use App\Forms\DefinitionDiff;

/** Phase 5, B3: the diff a review and the audit show, by key where lists have keys. */
test('keyed lists are addressed by key: an insert is one added entry, not a cascade', function () {
    $before = ['sections' => [['key' => 'a', 'fields' => [['key' => 'x', 'label' => ['en' => 'X']], ['key' => 'y', 'label' => ['en' => 'Y']]]]]];
    $after = $before;
    array_splice($after['sections'][0]['fields'], 0, 0, [['key' => 'n', 'label' => ['en' => 'N']]]);
    $after['sections'][0]['fields'][2]['label']['en'] = 'Y2';

    expect(DefinitionDiff::paths($before, $after))->toBe([
        ['path' => 'sections[a].fields[n]', 'kind' => 'added', 'before' => null, 'after' => ['key' => 'n', 'label' => ['en' => 'N']]],
        ['path' => 'sections[a].fields[y].label.en', 'kind' => 'changed', 'before' => 'Y', 'after' => 'Y2'],
    ]);
});

test('moves, removals, checks by id, options by value and lists without keys by index', function () {
    $before = [
        'checks' => [['id' => 'k1', 'expr' => '$a > 1']],
        'pages' => [['no' => 1, 'sections' => ['a']]],
        'sections' => [
            ['key' => 'a', 'fields' => [['key' => 'c', 'options' => [['value' => 'yes', 'label' => 'Yes'], ['value' => 'no', 'label' => 'No']]]]],
            ['key' => 'b'],
            ['key' => 'z'],
        ],
    ];
    $after = $before;
    $after['checks'][0]['expr'] = '$a > 2';
    $after['pages'][0]['sections'][] = 'b';
    $after['sections'][0]['fields'][0]['options'][0]['label'] = 'Yes!';
    $after['sections'] = [$after['sections'][1], $after['sections'][0]]; // b before a, z removed

    expect(DefinitionDiff::paths($before, $after))->toBe([
        ['path' => 'checks[k1].expr', 'kind' => 'changed', 'before' => '$a > 1', 'after' => '$a > 2'],
        ['path' => 'pages[0].sections[1]', 'kind' => 'added', 'before' => null, 'after' => 'b'],
        ['path' => 'sections[z]', 'kind' => 'removed', 'before' => ['key' => 'z'], 'after' => null],
        ['path' => 'sections[a]', 'kind' => 'moved', 'before' => 0, 'after' => 1],
        ['path' => 'sections[a].fields[c].options[yes].label', 'kind' => 'changed', 'before' => 'Yes', 'after' => 'Yes!'],
    ]);
});

test('identical definitions have no changes, and the audit copy is capped', function () {
    $def = ['key' => 't', 'sections' => [['key' => 'a', 'fields' => []]]];
    expect(DefinitionDiff::paths($def, $def))->toBe([]);

    $many = array_map(fn ($i) => ['path' => "p{$i}", 'kind' => 'changed', 'before' => 1, 'after' => 2], range(1, 250));
    $capped = DefinitionDiff::capped($many);
    expect($capped['truncated'])->toBeTrue()->and($capped['changes'])->toHaveCount(DefinitionDiff::MAX_ENTRIES);

    $big = [['path' => 'x', 'kind' => 'changed', 'before' => str_repeat('a', 40000), 'after' => 'b']];
    expect(DefinitionDiff::capped($big))->toBe(['changes' => [], 'truncated' => true])
        ->and(DefinitionDiff::capped(array_slice($many, 0, 3))['truncated'])->toBeFalse();
});
