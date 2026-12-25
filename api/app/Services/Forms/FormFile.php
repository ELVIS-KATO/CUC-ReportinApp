<?php

namespace App\Services\Forms;

use App\Exceptions\AppException;
use App\Forms\CanonicalJson;
use App\Models\Form;
use App\Models\FormAudience;
use App\Models\FormHomeStat;
use App\Models\FormVersion;
use App\Services\Translations\FormLabels;
use App\Support\ConferenceClock;
use JsonException;

/**
 * The form export file `<key>.v<n>.cucform.json` (design section 6, API_CONTRACT.md "Export and
 * import"): one version's definition with the form's settings, so a form can move to another
 * installation. No user, conference id or answer is in it (D40); units are named by key.
 * The checksum is the SHA-256 of the canonical JSON of the definition only, so an export, an import
 * and an export again give the same checksum. Shared cases: `tests/form-export-vectors.json`.
 */
final class FormFile
{
    public const FORMAT = 'cuc-form';

    public const FORMAT_VERSION = 1;

    /** At most 1 MB. */
    public const MAX_BYTES = 1048576;

    /** At most 64 nested objects and lists (json_decode counts one more level than there are). */
    public const MAX_DEPTH = 64;

    /** The file name of a version's export. */
    public static function name(Form $form, FormVersion $version): string
    {
        return $form->key.'.v'.$version->version.'.cucform.json';
    }

    /**
     * The export file of one version. Settings are the ones that go with that version: for the
     * unpublished version, what is staged on it (when anything is), else the form's live ticks and
     * Home statistics; `translations` are the saved label overlays (L11) of the version's label paths.
     *
     * @return array<string, mixed>
     */
    public static function build(Form $form, FormVersion $version): array
    {
        $definition = $version->definition ?? [];
        $staged = $version->published_at === null && is_array($version->staged_settings) ? $version->staged_settings : [];
        $form->loadMissing('department');

        return [
            'format' => self::FORMAT,
            'format_version' => self::FORMAT_VERSION,
            'exported_at' => ConferenceClock::now($form->conference_id)->toIso8601String(),
            'app_version' => (string) config('cuc.app_version'),
            'form' => ['key' => $form->key, 'display_name' => $form->display_name],
            'version' => [
                'version' => (int) $version->version,
                'state' => $version->state,
                'applies_from' => $version->applies_from?->toDateString(),
            ],
            'definition' => $definition,
            'checksum' => CanonicalJson::checksum($definition),
            'settings' => [
                'owner_unit_key' => $form->department?->key,
                'audiences' => is_array($staged['audiences'] ?? null)
                    ? self::stagedAudiences($staged['audiences'])
                    : self::liveAudiences($form),
                'home_stats' => is_array($staged['home_stats'] ?? null)
                    ? array_values($staged['home_stats'])
                    : FormHomeStat::query()->where('form_id', $form->id)->orderBy('sort')->orderBy('id')->get()
                        ->map(fn (FormHomeStat $s) => [
                            'field_key' => $s->field_key, 'kind' => $s->kind, 'label' => $s->label,
                            'total' => $s->total, 'sort' => $s->sort, 'active' => $s->active,
                        ])->values()->all(),
                'translations' => self::translations($form, $definition),
            ],
        ];
    }

    /** The file as it is written: UTF-8 JSON, readable by a person. */
    public static function encode(array $file): string
    {
        return json_encode($file, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
    }

    /**
     * The first import checks, in order (contract steps 2 to 4): parse (a JSON object, at most 64
     * levels deep, a UTF-8 byte order mark allowed), format and format version, checksum.
     *
     * @return array{file: array<string, mixed>, checksum: string}
     */
    public static function read(string $text): array
    {
        if (strlen($text) > self::MAX_BYTES) {
            throw AppException::invalid('file_too_large', 'file');
        }
        if (str_starts_with($text, "\xEF\xBB\xBF")) {
            $text = substr($text, 3);
        }
        // `{}` and `[]` decode alike: the text itself must be an object.
        if (! str_starts_with(ltrim($text, " \t\n\r"), '{')) {
            throw AppException::invalid('invalid_file', 'file');
        }
        try {
            $file = json_decode($text, true, self::MAX_DEPTH + 1, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw AppException::invalid('invalid_file', 'file');
        }
        if (! is_array($file)) {
            throw AppException::invalid('invalid_file', 'file');
        }
        $formatVersion = $file['format_version'] ?? null;
        if (($file['format'] ?? null) !== self::FORMAT
            || ! (is_int($formatVersion) || is_float($formatVersion)) || $formatVersion != self::FORMAT_VERSION) {
            throw AppException::invalid('unsupported_format', 'file');
        }
        $checksum = CanonicalJson::checksum($file['definition'] ?? null);
        if (! is_string($file['checksum'] ?? null) || ! hash_equals($checksum, $file['checksum'])) {
            throw AppException::invalid('checksum_mismatch', 'file');
        }

        return ['file' => $file, 'checksum' => $checksum];
    }

    /** @return list<array{relation: string, audience: string, unit_key: ?string, section_key: ?string}> */
    private static function liveAudiences(Form $form): array
    {
        return FormAudience::query()->with('unit:id,key')->where('form_id', $form->id)->orderBy('id')->get()
            ->map(fn (FormAudience $a) => [
                'relation' => $a->relation, 'audience' => $a->audience,
                'unit_key' => $a->unit?->key, 'section_key' => $a->section_key,
            ])->values()->all();
    }

    /** @return list<array{relation: string, audience: string, unit_key: ?string, section_key: ?string}> */
    private static function stagedAudiences(array $staged): array
    {
        $out = [];
        foreach (['recipients' => FormAudience::RECIPIENT, 'viewers' => FormAudience::VIEWER] as $list => $relation) {
            foreach ((array) ($staged[$list] ?? []) as $row) {
                if (is_array($row)) {
                    $out[] = [
                        'relation' => $relation, 'audience' => $row['audience'] ?? FormAudience::AUDIENCE_UNIT,
                        'unit_key' => $row['unit_key'] ?? null, 'section_key' => $row['section_key'] ?? null,
                    ];
                }
            }
        }

        return $out;
    }

    /** @return array<string, array<string, string>>|\stdClass locale => label path => text, for the version's label paths ({} when none) */
    private static function translations(Form $form, array $definition): array|\stdClass
    {
        $paths = FormLabels::paths($definition);
        $out = [];
        foreach (FormLabels::overrides($form->key, (int) $form->conference_id) as $path => $byLocale) {
            if (! isset($paths[$path])) {
                continue;
            }
            foreach ($byLocale as $locale => $text) {
                $out[$locale][$path] = $text;
            }
        }
        ksort($out);

        return $out === [] ? new \stdClass : $out;
    }
}
