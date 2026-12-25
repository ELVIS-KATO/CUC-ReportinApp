<?php

use App\Exceptions\ImmutableVersionException;
use App\Models\Form;
use App\Models\FormVersion;
use App\Support\CurrentConference;
use Database\Seeders\FormSeeder;
use Illuminate\Support\Facades\DB;

/**
 * Phase 5, B1 (D45, L106; design section 1.3): a published version is never changed or deleted.
 * The model refuses it with 409 version_immutable, so no path in the code can rewrite what reports
 * were filled against; seeded versions are stored with state `published`.
 */
function p5imIn(callable $fn): mixed
{
    return app(CurrentConference::class)->within(test()->cuc()->id, $fn);
}

function p5imPublished(string $key = 'youth_q'): FormVersion
{
    return p5imIn(fn () => Form::query()->where('key', $key)->firstOrFail()->currentVersion);
}

test('every seeded version is published, with state published', function () {
    $states = DB::table('form_versions')->whereNotNull('published_at')->distinct()->pluck('state')->all();
    expect($states)->toBe([FormVersion::STATE_PUBLISHED])
        ->and(DB::table('form_versions')->whereNull('published_at')->count())->toBe(0);
});

test('changing what a published version holds throws version_immutable', function (string $column, mixed $value) {
    $version = p5imPublished();
    $raw = DB::table('form_versions')->where('id', $version->id)->first();

    expect(fn () => p5imIn(fn () => $version->fresh()->update([$column => $value])))
        ->toThrow(ImmutableVersionException::class);
    expect(DB::table('form_versions')->where('id', $version->id)->first())->toEqual($raw);
})->with([
    'definition' => ['definition', ['schema_version' => 2, 'key' => 'youth_q']],
    'checksum' => ['checksum', str_repeat('0', 64)],
    'applies_from' => ['applies_from', '2030-01-01'],
    'version' => ['version', 99],
    'cycle' => ['cycle', 'annual'],
    'subject_level' => ['subject_level', 'zone'],
    'published_at' => ['published_at', null],
    'state' => ['state', 'draft'],
]);

test('a published version cannot be deleted, soft or hard', function () {
    $version = p5imPublished();

    expect(fn () => p5imIn(fn () => $version->fresh()->delete()))->toThrow(ImmutableVersionException::class)
        ->and(fn () => p5imIn(fn () => $version->fresh()->forceDelete()))->toThrow(ImmutableVersionException::class);
    expect(DB::table('form_versions')->where('id', $version->id)->value('deleted_at'))->toBeNull();
});

test('the guard answers 409 version_immutable through the error envelope', function () {
    $response = (new ImmutableVersionException)->render();

    expect($response->getStatusCode())->toBe(409)
        ->and($response->getData(true)['error']['code'])->toBe('version_immutable');
});

test('a draft stays editable and deletable, and a published row keeps its other columns writable', function () {
    $published = p5imPublished();
    $draft = p5imIn(fn () => FormVersion::query()->create([
        'form_id' => $published->form_id, 'version' => $published->version + 1, 'definition' => $published->definition,
        'checksum' => $published->checksum, 'published_at' => null,
    ]));
    expect($draft->state)->toBe(FormVersion::STATE_DRAFT);

    p5imIn(fn () => $draft->update(['checksum' => str_repeat('a', 64)]));
    p5imIn(fn () => $draft->delete());
    expect(DB::table('form_versions')->where('id', $draft->id)->value('deleted_at'))->not->toBeNull();

    // Not part of what reports were filled against (the D45 flag, written at publish time).
    p5imIn(fn () => $published->fresh()->update(['applies_to_current_period' => true]));
    expect((bool) DB::table('form_versions')->where('id', $published->id)->value('applies_to_current_period'))->toBeTrue();
});

test('no code in app/ updates form versions in bulk, bypassing the model guard', function () {
    $offenders = [];
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path()));
    foreach ($files as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }
        $code = (string) file_get_contents($file->getPathname());
        $patterns = [
            '/FormVersion::(?:query\(\)|where|whereKey|whereIn|withoutGlobalScope|withTrashed)[^;]*->(?:update|delete|forceDelete)\(/s',
            '/DB::table\(\s*[\'"]form_versions[\'"]\s*\)[^;]*->(?:update|delete|increment|decrement)\(/s',
            '/\b(?:update|delete\s+from)\s+`?form_versions`?/i',
        ];
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $code)) {
                $offenders[] = str_replace(app_path(), 'app', $file->getPathname());
            }
        }
    }

    expect(array_values(array_unique($offenders)))->toBe([]);
});

test('the seeder never publishes past an unpublished builder version', function () {
    $published = p5imPublished('youth_m');
    p5imIn(fn () => FormVersion::query()->create([
        'form_id' => $published->form_id, 'version' => $published->version + 1, 'definition' => $published->definition,
        'checksum' => $published->checksum, 'published_at' => null, 'state' => FormVersion::STATE_IN_REVIEW,
    ]));
    $count = DB::table('form_versions')->where('form_id', $published->form_id)->count();

    $changed = json_decode(file_get_contents(database_path('forms/youth_m.json')), true);
    $changed['print']['font_pt'] = 11;
    p5imIn(fn () => (new ReflectionMethod(FormSeeder::class, 'publish'))->invoke(new FormSeeder, $changed));

    expect(DB::table('form_versions')->where('form_id', $published->form_id)->count())->toBe($count)
        ->and(p5imPublished('youth_m')->id)->toBe($published->id);
});
