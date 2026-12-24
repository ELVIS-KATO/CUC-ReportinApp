<?php

use App\Forms\Visibility;

/**
 * The shared visibility vectors (tests/visibility-vectors.json at the repository root, L121) run
 * through the server's resolver exactly as Vitest runs them through the app's: each rule is the
 * `visible_if` of a section evaluated against the whole answers (docs/formula-spec.md 7.2).
 */
function visibilityVectors(): array
{
    $data = json_decode(file_get_contents(dirname(__DIR__, 3).'/tests/visibility-vectors.json'), true);
    expect($data)->not->toBeNull('tests/visibility-vectors.json must be valid JSON');

    return $data['cases'];
}

foreach (visibilityVectors() as $case) {
    test('visibility vector: '.$case['name'], function () use ($case) {
        $sections = [['key' => '_vector', 'layout' => 'fields', 'visible_if' => $case['rule'], 'fields' => []]];
        $hidden = Visibility::hidden($sections, $case['answers']);

        expect(! Visibility::isHidden($hidden, '_vector'))->toBe($case['visible']);
    });
}
