<?php

use App\Exceptions\AppException;
use App\Forms\CanonicalJson;
use App\Services\Forms\FormFile;

/**
 * The shared export vectors (tests/form-export-vectors.json at the repository root) hold the PHP and
 * TypeScript canonical JSON, checksum and first import checks to the same results (design section 6;
 * the TypeScript runner is app/tests for features/builder/exportFile.ts).
 */
function formExportVectors(): array
{
    $data = json_decode(file_get_contents(dirname(__DIR__, 3).'/tests/form-export-vectors.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($data['version'])->toBe(1);

    return $data;
}

test('canonical JSON and its SHA-256 match every vector', function () {
    $cases = formExportVectors()['canonical'];
    expect($cases)->not->toBeEmpty();
    foreach ($cases as $case) {
        $value = json_decode($case['input_json'], true, flags: JSON_THROW_ON_ERROR);
        expect(CanonicalJson::encode($value))->toBe($case['canonical'], $case['name'])
            ->and(CanonicalJson::checksum($value))->toBe($case['sha256'], $case['name'])
            ->and(hash('sha256', $case['canonical']))->toBe($case['sha256'], $case['name'].' (the vector itself)');
    }
});

test('the first import checks give the result of every file vector', function () {
    $cases = formExportVectors()['files'];
    expect($cases)->not->toBeEmpty();
    foreach ($cases as $case) {
        try {
            $read = FormFile::read($case['file_json']);
            $result = ['ok' => true, 'checksum' => $read['checksum']];
        } catch (AppException $e) {
            $result = ['ok' => false, 'error' => $e->errorCode];
        }
        expect($result)->toBe($case['expect'], $case['name']);
    }
});

test('a file over 1 MB is file_too_large, a byte order mark is allowed, and a list is never an object', function () {
    $valid = collect(formExportVectors()['files'])->firstWhere('name', 'a valid export file')['file_json'];
    $code = function (string $text): ?string {
        try {
            FormFile::read($text);

            return null;
        } catch (AppException $e) {
            return $e->errorCode;
        }
    };

    expect($code(str_pad($valid, FormFile::MAX_BYTES + 1, ' ')))->toBe('file_too_large')
        ->and($code("\xEF\xBB\xBF".$valid))->toBeNull()
        ->and($code('[]'))->toBe('invalid_file')
        ->and($code('{}'))->toBe('unsupported_format')
        // 64 nested objects and lists are read; 65 are not (the TypeScript depth rule).
        ->and($code('{"a":'.str_repeat('[', 63).'1'.str_repeat(']', 63).'}'))->toBe('unsupported_format')
        ->and($code('{"a":'.str_repeat('[', 64).'1'.str_repeat(']', 64).'}'))->toBe('invalid_file');
});

test('canonical JSON writes an object with list-like keys in key order, and refuses what JSON has not', function () {
    expect(CanonicalJson::encode(['b' => [], 'a' => [1.0, -0.0, 0.5]]))->toBe('{"a":[1,0,0.5],"b":[]}')
        ->and(CanonicalJson::encode([2 => 'x', 1 => 'y']))->toBe('{"1":"y","2":"x"}')
        ->and(fn () => CanonicalJson::encode(INF))->toThrow(InvalidArgumentException::class)
        ->and(fn () => CanonicalJson::encode(new stdClass))->toThrow(InvalidArgumentException::class);
});
