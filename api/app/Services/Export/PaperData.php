<?php

namespace App\Services\Export;

use App\Forms\Blocks;
use App\Forms\LabelTokens;
use App\Forms\Rating;
use App\Forms\Visibility;
use App\Models\Period;
use App\Models\Posting;
use App\Models\Submission;
use App\Models\SubmissionRevision;
use App\Models\User;
use App\Models\Zone;
use App\Services\Export\Qr\QrRenderer;
use App\Services\GivingAccess;
use App\Services\SectionVisibility;
use App\Services\SettingsService;
use App\Services\SignOffService;
use App\Services\Translations\FormLabels;
use App\Services\Treasury\GiverRows;
use App\Services\Treasury\LocalFunds;
use App\Services\Treasury\SignOffRequirements;
use App\Support\ConferenceClock;
use App\Support\CurrencyPlaces;
use App\Support\Settings\Settings;
use ArrayObject;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Collection;

/**
 * The one paper model of a report (L109, API_CONTRACT.md "Phase 4"): a list of print blocks in
 * paper order with the letterhead, title block, meta line and footer around them. The PDF Blade
 * view, the Excel sheet and the app's paper view (GET /submissions/{id}/paper) all render it, so
 * screen, PDF and Excel match (D9, D30).
 *
 * Rules: hidden items (visible_if) never print; the viewer's section cut and the giving audit
 * apply (D2, D27); label overlays (L11) and label tokens (D30, D72) apply; empty answers are dotted;
 * there is never a "late" or "on time" mark (D53); the generic signature block is gone, the
 * definition's sign_off sections carry the digital confirmations (D3).
 */
final class PaperData
{
    /** The version of the JSON shape. */
    public const MODEL = 1;

    /** The revision actions that are a sent version of a report (each gets a verify token, L112). */
    public const SENT_ACTIONS = SubmissionRevision::SENT_ACTIONS;

    /** Default margins of `print.margins_mm` (docs/form-definition-v2.md 8.1). */
    private const MARGINS = ['top' => 18, 'right' => 14, 'bottom' => 18, 'left' => 14];

    /**
     * The least bottom margin of every print: the footer band holds the QR code (PaperPrint::QR_MM)
     * above a 3 mm edge and 1 mm clear of the body (L132). A larger margin of the form stays.
     */
    public const FOOTER_MM = 18;

    /** Ruled lines the paper gives a narrative answer, and a long answer inside a fields section. */
    private const NARRATIVE_LINES = 6;

    private const LONG_TEXT_LINES = 3;

    private const NUMERIC_TYPES = ['integer', 'decimal', 'percent', 'currency', 'calculated', 'rating'];

    /** Places a percent prints with unless the definition sets `decimals` (95.3%). */
    private const PERCENT_DECIMALS = 1;

    /** Places any other non-whole number prints with unless the definition sets `decimals`. */
    private const DECIMALS = 2;

    /** The language labels print in while a print is built (L11; English fallback per label). */
    private static string $locale = 'en';

    /** The places money prints with while a model is built: the conference currency's (L319.4). */
    private static int $moneyPlaces = 0;

    /** The page of the model being built: table columns are fitted to it (ColumnFit). */
    private static ?array $page = null;

    /**
     * @param  SubmissionRevision|null  $revision  a sent revision to show (its snapshot); null = the current answers
     * @param  string  $context  the giving audit context: export, paper, verify
     * @return array<string, mixed>
     */
    public static function build(Submission $submission, ?User $viewer = null, string $locale = 'en', ?SubmissionRevision $revision = null, string $context = 'export'): array
    {
        return self::inLocale($locale, fn () => self::inMoney((int) $submission->conference_id,
            fn () => self::model($submission, $viewer, $locale, $revision, $context)));
    }

    /**
     * The paper model of a definition filled with sample answers (B10, L151: the builder's paper
     * preview). The same blocks, letterhead and page as a report's print (L109), marked `sample`,
     * with no report, subject, sender, reference, verify code or QR code. Hidden items (visible_if),
     * label overlays (L11) and label tokens of the period apply; there is no viewer, so no section
     * cut and no giving audit: the answers are typed sample figures, never a report. Nothing is read
     * from a report and nothing is stored.
     *
     * @param  array{form_key: string, conference_id: int, version: int, locale?: string, period?: ?Period}  $ctx
     * @return array<string, mixed>
     */
    public static function fromDefinition(array $definition, array $answers, array $ctx): array
    {
        $locale = $ctx['locale'] ?? 'en';

        return self::inLocale($locale, fn () => self::inMoney((int) $ctx['conference_id'], fn () => self::sampleModel($definition, $answers, $ctx, $locale)));
    }

    /**
     * The paper model of a compiled report (L197, Compiler): the form's own blocks filled with the
     * compiled answers, headed by the Compiler's notes ("Compiled from N of M district reports").
     * Status `compiled`, no report, sender, reference, verify code or QR code; never a late mark
     * (D53). The answers are already trimmed per report (visible_if), so nothing is trimmed here;
     * an item the Compiler does not sum prints "—".
     *
     * @param  array{form_key: string, conference_id: int, version: int, locale?: string, period: Period, zone: ?Zone, notes: list<array<string, mixed>>, compiled: array<string, mixed>}  $ctx
     * @return array<string, mixed>
     */
    public static function compiled(array $definition, array $answers, array $ctx): array
    {
        $locale = $ctx['locale'] ?? 'en';

        return self::inLocale($locale, fn () => self::inMoney((int) $ctx['conference_id'], fn () => self::sampleModel($definition, $answers, $ctx, $locale, true)));
    }

    /** A label in the print's language, falling back to English. */
    public static function label(mixed $label): string
    {
        return FormLabels::text($label, self::$locale);
    }

    /** The print's language while a model is being built. */
    public static function locale(): string
    {
        return self::$locale;
    }

    /** Runs $callback with labels printing in $locale (the assembled export). */
    public static function inLocale(string $locale, callable $callback): mixed
    {
        $previous = self::$locale;
        self::$locale = $locale;
        try {
            return $callback();
        } finally {
            self::$locale = $previous;
        }
    }

    /** Runs $callback with money printing in the places of the conference's default currency (L319.4). */
    private static function inMoney(int $conferenceId, callable $callback): mixed
    {
        $previous = self::$moneyPlaces;
        self::$moneyPlaces = CurrencyPlaces::of($conferenceId);
        try {
            return $callback();
        } finally {
            self::$moneyPlaces = $previous;
        }
    }

    /** The sent versions of a report, oldest first (submit, resubmit and edit revisions). */
    public static function sentRevisions(Submission $submission): Collection
    {
        return SubmissionRevision::query()->with('actor:id,name')
            ->where('submission_id', $submission->id)
            ->whereIn('action', self::SENT_ACTIONS)
            ->orderBy('version')
            ->get();
    }

    /** The page box of a definition's `print` (docs/form-definition-v2.md 8.1), sizes following the orientation. */
    public static function page(array $definition): array
    {
        $print = is_array($definition['print'] ?? null) ? $definition['print'] : [];
        $orientation = ($print['orientation'] ?? 'portrait') === 'landscape' ? 'landscape' : 'portrait';
        $font = is_numeric($print['font_pt'] ?? null) ? max(8, $print['font_pt'] + 0) : 10;
        $margins = self::MARGINS;
        $given = $print['margins_mm'] ?? null;
        if (is_numeric($given)) {
            $margins = array_fill_keys(array_keys(self::MARGINS), $given + 0);
        } elseif (is_array($given)) {
            foreach (array_keys(self::MARGINS) as $side) {
                if (is_numeric($given[$side] ?? null)) {
                    $margins[$side] = $given[$side] + 0;
                }
            }
        }

        $margins['bottom'] = max($margins['bottom'], self::FOOTER_MM);

        return [
            'size' => 'A4',
            'orientation' => $orientation,
            'font_pt' => $font,
            'margins_mm' => $margins,
            'width_mm' => $orientation === 'landscape' ? 297 : 210,
            'height_mm' => $orientation === 'landscape' ? 210 : 297,
        ];
    }

    /** The address a verify code opens: the app's /verify/{token} (L112, L132), FRONTEND_URL in production. */
    public static function verifyUrl(string $token): string
    {
        return rtrim((string) config('app.frontend_url'), '/').'/verify/'.$token;
    }

    /**
     * The QR code of a shown sent version (D13, L132): its verify URL and the SVG that encodes it;
     * null for a draft, a returned report or a version without a token.
     *
     * @return array{url: string, svg: string}|null
     */
    public static function qr(?string $token): ?array
    {
        if ($token === null || $token === '') {
            return null;
        }
        $url = self::verifyUrl($token);
        $svg = app(QrRenderer::class)->svg($url);

        return $svg === null ? null : ['url' => $url, 'svg' => $svg];
    }

    /** @return array<string, mixed> */
    /** The `local_<slot>` columns headed by the church's approved local funds on the Sabbath (L304.2). */
    private static function localLabels(array $definition, Submission $submission): array
    {
        if ($submission->church_id === null || ! str_contains((string) json_encode($definition), '"local_slot"')) {
            return $definition;
        }
        $day = GiverRows::sabbathOf($submission->period);
        $labels = $day === null ? [] : LocalFunds::labelsOn((int) $submission->church_id, $day);
        foreach ($definition['sections'] ?? [] as $i => $section) {
            foreach ($section['columns'] ?? [] as $j => $column) {
                if (isset($column['local_slot'])) {
                    $definition['sections'][$i]['columns'][$j]['label'] = ['en' => $labels[(int) $column['local_slot']] ?? ''];
                }
            }
            foreach ($section['rows'] ?? [] as $j => $row) {
                if (is_array($row) && isset($row['local_slot'])) {
                    $definition['sections'][$i]['rows'][$j]['label'] = ['en' => $labels[(int) $row['local_slot']] ?? ''];
                }
            }
        }

        return $definition;
    }

    private static function model(Submission $submission, ?User $viewer, string $locale, ?SubmissionRevision $revision, string $context): array
    {
        $submission->loadMissing(['form', 'formVersion', 'period', 'district', 'zone', 'church', 'submitter', 'lastEditor']);
        $conferenceId = (int) $submission->conference_id;
        $definition = $submission->formVersion->definition;
        // Phase 11 (L304.2): a blank local column prints the church's own fund name on the report's Sabbath.
        $definition = self::localLabels($definition, $submission);

        $sent = self::sentRevisions($submission);
        $latest = $sent->last();
        $answers = $revision !== null
            ? (is_array($revision->snapshot['answers'] ?? null) ? $revision->snapshot['answers'] : [])
            : ($submission->answers ?? []);
        ['shown' => $shown, 'send' => $send, 'by' => $submittedBy, 'at' => $submittedAt, 'id' => $submitterId]
            = self::sender($submission, $revision, $sent);
        // L211.1: the stored scope decides which blocks print; read before the section cut.
        $blocksMeta = is_array($answers['_meta'] ?? null) ? $answers['_meta'] : [];

        // visible_if (L107): hidden items never print; their values stay stored. Decided on the
        // full answers, before the viewer's section cut.
        $definition = Visibility::trim($definition, $answers);
        if ($viewer !== null) {
            // Section visibility (D27, D68): the print shows only what this viewer may see.
            [$definition, $answers] = SectionVisibility::filter($definition, $answers, $viewer, $submission);
            // D2: a print that carries per-member giving is a read, audited once.
            if (GivingAccess::givingSections($definition) !== []) {
                GivingAccess::record($viewer, $submission, $context);
            }
        }
        // Saved form-label translations (L11), then D30, D72: the print shows the period's real
        // months and year, exactly like the paper view.
        $definition = FormLabels::overlay($definition, $submission->form->key, $conferenceId);
        $definition = LabelTokens::apply($definition, $submission->period);

        $letterhead = Letterhead::for($conferenceId, $locale);
        $time = fn (?DateTimeInterface $at) => self::time($at, $conferenceId);
        $page = self::page($definition);

        $receiver = $submission->received_by ? User::query()->find($submission->received_by, ['id', 'name']) : null;
        $ctx = [
            'submission' => $submission,
            'submitted_by' => $submittedBy,
            'submitted_at' => $submittedAt,
            'submitter_id' => $submitterId === null ? null : (int) $submitterId,
            // Answers worked out once per print and shared by every block (sentByPastorate).
            'memo' => new ArrayObject,
            'receiver' => $receiver?->name,
            'received_at' => $submission->received_at,
            'conference_id' => $conferenceId,
            'office_use_label' => $letterhead['office_use_label'],
            'blocks_meta' => $blocksMeta,
            // L190: the "not applicable" marks of the version shown; a marked field prints "N/A".
            'na_flags' => $revision !== null
                ? (is_array($revision->snapshot['na_flags'] ?? null) ? $revision->snapshot['na_flags'] : [])
                : ($submission->na_flags ?? []),
        ];

        $previousPage = self::$page;
        self::$page = $page;
        try {
            $blocks = [...self::formNote($definition, ['instructions', 'instruction'], 'instructions'), ...self::blocks($definition, $answers, $ctx),
                ...self::formNote($definition, ['notes'], 'footnote')];
        } finally {
            self::$page = $previousPage;
        }
        $title = self::label($definition['title'] ?? null) ?: $submission->form->key;
        $subtitle = self::nullable(self::label($definition['subtitle'] ?? null));
        $titleBlock = array_values(array_map(
            fn (array $item) => ['label' => self::label($item['label'] ?? null), 'value' => self::headerValue($item, $answers, $ctx)],
            array_filter($definition['header'] ?? [], fn ($item) => is_array($item) && ! in_array($item['type'] ?? null, ['heading', 'blank'], true)),
        ));
        // One sheet per church, as on the paper (D9, D44): a church block prints smaller when that
        // keeps it on one page.
        $blocks = SheetFit::fit($blocks, $page, [
            'logo' => Letterhead::logo($conferenceId) !== null,
            'lines' => count($letterhead['letterhead']),
            'title' => $title,
            'subtitle' => $subtitle,
            'title_block' => count($titleBlock),
            'meta_lines' => 2,
        ], $locale);

        return [
            'model' => self::MODEL,
            'locale' => $locale,
            'form' => [
                'key' => $submission->form->key,
                'version' => (int) $submission->formVersion->version,
                'entry_mode' => $definition['entry_mode'] ?? 'district',
            ],
            'submission' => [
                'id' => $submission->id,
                'status' => $submission->status,
                'revision' => $shown?->version,
                'latest_revision' => $latest?->version,
            ],
            'page' => $page,
            'letterhead' => [
                'conference' => $letterhead['conference'],
                'lines' => $letterhead['letterhead'],
                'logo_url' => SettingsService::logoUrl(Settings::instance()->conference($conferenceId)?->logo_path),
                'office_use_label' => $letterhead['office_use_label'],
            ],
            'title' => $title,
            'subtitle' => $subtitle,
            'title_block' => $titleBlock,
            'meta' => [
                'period' => $submission->period?->label ?? '',
                'subject' => self::subject($submission),
                'subject_level' => $submission->subject_type,
                'submitted_by' => $submittedBy,
                'submitted_at' => $time($submittedAt),
                'received_at' => $time($submission->received_at),
            ],
            'blocks' => $blocks,
            'footer' => [
                'reference_no' => $submission->reference_no,
                'version' => $shown?->version,
                'verify' => $shown?->verify_token ? ['code' => $shown->verify_token, 'path' => '/v/'.$shown->verify_token] : null,
                'edited' => self::edited($submission, $revision, $sent, $conferenceId),
                'text' => self::nullable($letterhead['footer_text']),
            ],
            'qr' => self::qr($shown?->verify_token),
            // L192: the warnings and notes of the version shown: its edit's when it is an edit that
            // recorded them (an edit that raised none prints none), otherwise its send's.
            'warnings' => self::warnings($shown?->action === 'edit' && is_array($shown->snapshot['warnings'] ?? null) ? $shown : $send),
        ];
    }

    /**
     * fromDefinition(): the model of a sample. An unsaved report stands in for the server sources,
     * so only the period's are filled; every other source and every sign-off line prints dotted.
     *
     * @return array<string, mixed>
     */
    private static function sampleModel(array $definition, array $answers, array $ctx, string $locale, bool $compiled = false): array
    {
        $conferenceId = (int) $ctx['conference_id'];
        $formKey = (string) $ctx['form_key'];
        $period = $ctx['period'] ?? null;
        $level = in_array($definition['subject_level'] ?? null, ['district', 'zone', 'church'], true) ? $definition['subject_level'] : 'district';

        if (! $compiled) {
            $definition = Visibility::trim($definition, $answers);
        }
        $definition = FormLabels::overlay($definition, $formKey, $conferenceId);
        $definition = LabelTokens::apply($definition, $period);
        $letterhead = Letterhead::for($conferenceId, $locale);
        $page = self::page($definition);

        $submission = (new Submission)->forceFill(['conference_id' => $conferenceId, 'status' => 'draft', 'subject_type' => $level]);
        foreach (['period' => $period, 'district' => null, 'zone' => $compiled ? ($ctx['zone'] ?? null) : null, 'church' => null, 'submitter' => null] as $relation => $value) {
            $submission->setRelation($relation, $value);
        }
        $context = [
            'submission' => $submission,
            'submitted_by' => null,
            'submitted_at' => null,
            'submitter_id' => null,
            'memo' => new ArrayObject,
            'receiver' => null,
            'received_at' => null,
            'conference_id' => $conferenceId,
            'office_use_label' => $letterhead['office_use_label'],
            'sample' => true,
            'compiled' => $compiled,
        ];

        $previousPage = self::$page;
        self::$page = $page;
        try {
            $blocks = [...($compiled ? $ctx['notes'] : []), ...self::formNote($definition, ['instructions', 'instruction'], 'instructions'),
                ...self::blocks($definition, $answers, $context), ...self::formNote($definition, ['notes'], 'footnote')];
        } finally {
            self::$page = $previousPage;
        }
        $title = self::label($definition['title'] ?? null) ?: $formKey;
        $subtitle = self::nullable(self::label($definition['subtitle'] ?? null));
        $titleBlock = array_values(array_map(
            fn (array $item) => ['label' => self::label($item['label'] ?? null), 'value' => self::headerValue($item, $answers, $context)],
            array_filter($definition['header'] ?? [], fn ($item) => is_array($item) && ! in_array($item['type'] ?? null, ['heading', 'blank'], true)),
        ));
        $blocks = SheetFit::fit($blocks, $page, [
            'logo' => Letterhead::logo($conferenceId) !== null,
            'lines' => count($letterhead['letterhead']),
            'title' => $title,
            'subtitle' => $subtitle,
            'title_block' => count($titleBlock),
            'meta_lines' => 2,
        ], $locale);

        if ($compiled) {
            $scope = $ctx['compiled']['scope'];

            return [
                'model' => self::MODEL,
                'locale' => $locale,
                'form' => ['key' => $formKey, 'version' => (int) $ctx['version'], 'entry_mode' => $definition['entry_mode'] ?? 'district'],
                'submission' => ['id' => null, 'status' => 'compiled', 'revision' => null, 'latest_revision' => null],
                'compiled' => $ctx['compiled'],
                'page' => $page,
                'letterhead' => [
                    'conference' => $letterhead['conference'],
                    'lines' => $letterhead['letterhead'],
                    'logo_url' => SettingsService::logoUrl(Settings::instance()->conference($conferenceId)?->logo_path),
                    'office_use_label' => $letterhead['office_use_label'],
                ],
                'title' => $title,
                'subtitle' => $subtitle,
                'title_block' => $titleBlock,
                'meta' => [
                    'period' => $period?->label ?? '',
                    'subject' => $scope['name'],
                    'subject_level' => $scope['type'] === 'conference' ? 'conference' : 'zone',
                    'submitted_by' => null,
                    'submitted_at' => null,
                    'received_at' => null,
                ],
                'blocks' => $blocks,
                'footer' => ['reference_no' => null, 'version' => null, 'verify' => null, 'edited' => null,
                    'text' => self::nullable($letterhead['footer_text'])],
                'qr' => null,
                'warnings' => [],
            ];
        }

        return [
            'model' => self::MODEL,
            'sample' => true,
            'locale' => $locale,
            'form' => ['key' => $formKey, 'version' => (int) $ctx['version'], 'entry_mode' => $definition['entry_mode'] ?? 'district'],
            'submission' => ['id' => null, 'status' => 'sample', 'revision' => null, 'latest_revision' => null],
            'page' => $page,
            'letterhead' => [
                'conference' => $letterhead['conference'],
                'lines' => $letterhead['letterhead'],
                'logo_url' => SettingsService::logoUrl(Settings::instance()->conference($conferenceId)?->logo_path),
                'office_use_label' => $letterhead['office_use_label'],
            ],
            'title' => $title,
            'subtitle' => $subtitle,
            'title_block' => $titleBlock,
            'meta' => [
                'period' => $period?->label ?? '',
                'subject' => '',
                'subject_level' => $level,
                'submitted_by' => null,
                'submitted_at' => null,
                'received_at' => null,
            ],
            'blocks' => $blocks,
            'footer' => [
                'reference_no' => null,
                'version' => null,
                'verify' => null,
                'edited' => null,
                'text' => self::nullable($letterhead['footer_text']),
            ],
            'qr' => null,
            'warnings' => [],
        ];
    }

    /**
     * The version a print shows, the send it belongs to and who sent it when (the `pastor.name`,
     * `submitter.name` and `submission.date` sources). A draft has no sender.
     *
     * @param  Collection<int, SubmissionRevision>  $sent  sentRevisions()
     * @return array{shown: ?SubmissionRevision, send: ?SubmissionRevision, by: ?string, at: mixed, id: mixed}
     */
    private static function sender(Submission $submission, ?SubmissionRevision $revision, Collection $sent): array
    {
        $shown = $revision ?? ($submission->status === 'submitted' ? $sent->last() : null);
        // The send (submit or resubmit) the shown version belongs to: its sender and warnings.
        $send = $shown === null ? null : $sent->filter(
            fn (SubmissionRevision $r) => $r->action !== 'edit' && $r->version <= $shown->version,
        )->last();
        if ($submission->status === 'draft') {
            return ['shown' => $shown, 'send' => $send, 'by' => null, 'at' => null, 'id' => null];
        }

        return [
            'shown' => $shown,
            'send' => $send,
            'by' => $send?->actor?->name ?? ($shown === null ? $submission->submitter?->name : null),
            'at' => $send?->created_at ?? ($shown === null ? $submission->submitted_at : null),
            'id' => $send?->actor_id ?? ($shown === null ? $submission->submitted_by : null),
        ];
    }

    /**
     * The server values of the `auto` fields (read-only by type) that have a `source` (L135), keyed
     * "<section>.<field>": the same text the print of the current answers shows for them (leader,
     * district, zone, dates, the Women's entity). A value the print leaves dotted is left out.
     * Only the sections of `$definition` are read, so pass the viewer's cut (SectionVisibility).
     *
     * @param  array<string, mixed>  $definition  the definition as the viewer sees it
     * @return array<string, string>
     */
    public static function autoValues(Submission $submission, array $definition): array
    {
        $fields = [];
        foreach ($definition['sections'] ?? [] as $section) {
            if (! is_array($section) || ! is_string($section['key'] ?? null)) {
                continue;
            }
            $rows = ($section['layout'] ?? null) === 'repeating_table' ? [] : ($section['rows'] ?? []);
            foreach ([...($section['fields'] ?? []), ...($section['items'] ?? []), ...$rows] as $field) {
                // An `auto` field is the server's: the print shows its source whatever `read_only` says.
                if (is_array($field) && ($field['type'] ?? null) === 'auto'
                    && is_string($field['key'] ?? null) && is_string($field['source'] ?? null)) {
                    $fields[$section['key'].'.'.$field['key']] = $field['source'];
                }
            }
        }
        if ($fields === []) {
            return [];
        }

        $submission->loadMissing(['period', 'district.zone', 'zone', 'church', 'submitter']);
        $needsSender = array_intersect($fields, ['pastor.name', 'submitter.name', 'submission.date']) !== [];
        $who = $needsSender ? self::sender($submission, null, self::sentRevisions($submission)) : ['by' => null, 'at' => null];
        $context = [
            'submission' => $submission,
            'submitted_by' => $who['by'],
            'submitted_at' => $who['at'],
            'received_at' => $submission->received_at,
            'conference_id' => (int) $submission->conference_id,
        ];

        $out = [];
        foreach ($fields as $path => $source) {
            if (($value = self::source($source, $context)) !== null) {
                $out[$path] = $value;
            }
        }

        return $out;
    }

    /**
     * The form's own printed text as a `note` block with no section: its instructions under the
     * title block, its footnote (`notes`) after the last section, as the paper prints them.
     *
     * @param  list<string>  $keys  the definition keys that hold it, first found wins
     * @return list<array<string, mixed>>
     */
    private static function formNote(array $definition, array $keys, string $role): array
    {
        foreach ($keys as $key) {
            $text = self::nullable(self::label($definition[$key] ?? null));
            if ($text !== null) {
                return [['kind' => 'note', 'section' => null, 'block' => null, 'role' => $role, 'text' => $text]];
            }
        }

        return [];
    }

    /** The subject line: the church and its district, the district, or the zone. */
    public static function subject(Submission $submission): string
    {
        if ($submission->church) {
            return $submission->church->name.' ('.$submission->district?->name.')';
        }

        return $submission->district?->name ?? $submission->zone?->name ?? '';
    }

    /** D50: edits after sending, up to the shown version (never late or on time, D53). */
    private static function edited(Submission $submission, ?SubmissionRevision $revision, Collection $sent, int $conferenceId): ?array
    {
        if ($revision === null) {
            return $submission->edit_count > 0 ? [
                'count' => (int) $submission->edit_count,
                'at' => self::time($submission->last_edited_at, $conferenceId),
                'by' => $submission->lastEditor?->name,
            ] : null;
        }
        $edits = $sent->filter(fn (SubmissionRevision $r) => $r->action === 'edit' && $r->version <= $revision->version);
        $last = $edits->last();

        return $last === null ? null : [
            'count' => $edits->count(),
            'at' => self::time($last->created_at, $conferenceId),
            'by' => $last->actor?->name,
        ];
    }

    /** The warnings acknowledged at a send or an edit, with the sender's or editor's notes. */
    private static function warnings(?SubmissionRevision $revision): array
    {
        $snapshot = $revision?->snapshot ?? [];
        $notes = is_array($snapshot['warning_notes'] ?? null) ? $snapshot['warning_notes'] : [];

        return collect($snapshot['warnings'] ?? [])
            ->filter(fn ($w) => is_array($w))
            ->map(fn (array $w) => [
                'id' => (string) ($w['id'] ?? ''),
                'message' => (string) ($w['message'] ?? ''),
                // L193: a note is read only when it is text; an old malformed note prints nothing.
                'note' => self::nullable(is_string($note = $notes[(string) ($w['id'] ?? '')] ?? null) ? $note : ''),
            ])
            ->values()
            ->all();
    }

    /** A header item's value: a server source, else the stored answer; null prints as a dotted line. */
    private static function headerValue(array $item, array $answers, array $context): ?string
    {
        $source = $item['source'] ?? null;
        if (is_string($source) && ($value = self::source($source, $context)) !== null) {
            return $value;
        }
        if (! empty($context['compiled'])) {
            return Compiler::DASH; // L197: a compiled report has no district, sender or date of its own
        }
        $key = $item['key'] ?? null;
        $stored = is_string($key) ? ($answers['_header'][$key] ?? $answers[$key] ?? null) : null;

        return is_scalar($stored) ? self::value($item, $stored)['text'] : null;
    }

    /** The server values a definition may name in `source` (header items and `auto` fields). */
    private static function source(string $source, array $context): ?string
    {
        /** @var Submission $submission */
        $submission = $context['submission'];
        $date = fn (?DateTimeInterface $at) => $at === null ? null
            : CarbonImmutable::instance($at)->setTimezone(ConferenceClock::timezone($context['conference_id']))->format('d/m/Y');

        $value = match ($source) {
            'period.label' => $submission->period?->label,
            'period.year' => $submission->period ? (string) $submission->period->year : null,
            'district.name' => $submission->district?->name,
            'zone.name' => $submission->zone?->name ?? $submission->district?->zone?->name,
            'church.name' => $submission->church?->name,
            'pastor.name', 'submitter.name' => $context['submitted_by'],
            'submission.date' => $date($context['submitted_at']),
            'submission.received_date' => $date($context['received_at']),
            'submission.reference' => $submission->reference_no,
            default => null,
        };

        return $value === null || $value === '' ? null : (string) $value;
    }

    /**
     * The print blocks of the sections, in paper order. With `pages` (D22) the sections follow the
     * pages and each page starts on a new sheet.
     *
     * @return list<array<string, mixed>>
     */
    private static function blocks(array $definition, array $answers, array $context): array
    {
        $definition = self::moneyMarked(self::withoutSlips($definition));
        $sections = [];
        foreach ($definition['sections'] ?? [] as $section) {
            if (is_array($section) && isset($section['key'])) {
                $sections[$section['key']] = $section;
            }
        }

        $blocks = [];
        $pages = is_array($definition['pages'] ?? null) ? $definition['pages'] : [];
        if ($pages !== []) {
            usort($pages, fn ($a, $b) => (int) ($a['no'] ?? 0) <=> (int) ($b['no'] ?? 0));
            foreach ($pages as $i => $page) {
                $pageBlocks = [];
                foreach ((array) ($page['sections'] ?? []) as $key) {
                    if (isset($sections[$key])) {
                        array_push($pageBlocks, ...self::section($sections[$key], $answers[$key] ?? null, $context));
                        unset($sections[$key]);
                    }
                }
                if ($pageBlocks === []) {
                    continue;
                }
                $later = $blocks !== [];
                if ($later) {
                    $blocks[] = ['kind' => 'page_break'];
                }
                if (($title = self::label($page['title'] ?? null)) !== '') {
                    // Phase 11 (P54): a titled page after the first is a paper of its own (the cash
                    // declaration): it prints the conference letterhead again with its title under it.
                    $blocks[] = self::sectionTitle(['key' => null, 'title' => $title], null) + ['page_title' => true, 'letterhead' => $later];
                }
                array_push($blocks, ...$pageBlocks);
            }
        }
        foreach ($sections as $key => $section) {
            array_push($blocks, ...self::section($section, $answers[$key] ?? null, $context));
        }

        // A section that starts a new page is preceded by a page break (never at the very top).
        $out = [];
        foreach ($blocks as $block) {
            if ($block['kind'] === 'section_title' && ! empty($block['page_break_before'])
                && $out !== [] && end($out)['kind'] !== 'page_break') {
                $out[] = ['kind' => 'page_break'];
            }
            $out[] = $block;
        }

        return $out;
    }

    /**
     * L305.2, L316.1.3 (D9, D30): the files a confirmation waits for (the deposit slips, the
     * version's `sign_off_requires`) are kept with the report, never on the paper; a section left
     * with no field is left out with its title.
     */
    private static function withoutSlips(array $definition): array
    {
        $slips = array_flip(SignOffRequirements::slipFields($definition));
        if ($slips === [] || ! is_array($definition['sections'] ?? null)) {
            return $definition;
        }
        $isSlip = fn ($f) => is_array($f) && ($f['type'] ?? null) === 'attachment' && isset($slips[(string) ($f['key'] ?? '')]);
        foreach ($definition['sections'] as $i => $section) {
            if (! is_array($section) || ! is_array($section['fields'] ?? null) || ! collect($section['fields'])->contains($isSlip)) {
                continue;
            }
            $fields = array_values(array_filter($section['fields'], fn ($f) => ! $isSlip($f)));
            if ($fields === []) {
                unset($definition['sections'][$i]);
            } else {
                $definition['sections'][$i]['fields'] = $fields;
            }
        }
        $definition['sections'] = array_values($definition['sections']);

        return $definition;
    }

    /**
     * L316.1.2: a calculated cell that works out money is marked `_money`, so it prints and exports
     * as typed money does: its formula reads a money field (a currency field, or a calculated one
     * that is money), or it sums fund columns (`sum_of_funds`, `combined_local`, a fund's row).
     */
    private static function moneyMarked(array $definition): array
    {
        $byKey = [];
        $bySection = [];
        $index = function (array $sections) use (&$index, &$byKey, &$bySection): void {
            foreach ($sections as $section) {
                if (! is_array($section)) {
                    continue;
                }
                $sectionKey = (string) ($section['key'] ?? '');
                foreach (['fields', 'columns', 'rows'] as $container) {
                    foreach ((array) ($section[$container] ?? []) as $element) {
                        if (is_array($element) && is_string($element['key'] ?? null)) {
                            $byKey[$element['key']] ??= $element;
                            $bySection[$sectionKey][$element['key']] = $element;
                        }
                    }
                }
                $index((array) ($section['block_sections'] ?? []));
            }
        };
        $index((array) ($definition['sections'] ?? []));
        $memo = [];
        $isMoney = function (array $element) use (&$isMoney, &$memo, $byKey, $bySection): bool {
            $type = $element['type'] ?? null;
            if ($type === 'currency') {
                return true;
            }
            if ($type !== 'calculated') {
                return false;
            }
            // The same key and formula give the same answer wherever they stand.
            $id = (string) ($element['key'] ?? '').'|'.(string) ($element['calc'] ?? '');
            if (array_key_exists($id, $memo)) {
                return $memo[$id];
            }
            $memo[$id] = false; // a formula that reads itself again is not money
            if (isset($element['sum_of_funds']) || ! empty($element['combined_local']) || isset($element['fund'])) {
                return $memo[$id] = true;
            }
            preg_match_all('/\$([A-Za-z0-9_]+)(?:\.([A-Za-z0-9_]+))?/', (string) ($element['calc'] ?? ''), $refs, PREG_SET_ORDER);
            foreach ($refs as $ref) {
                $target = isset($ref[2]) && $ref[2] !== '' ? ($bySection[$ref[1]][$ref[2]] ?? null) : ($byKey[$ref[1]] ?? null);
                if (is_array($target) && $isMoney($target)) {
                    return $memo[$id] = true;
                }
            }

            return $memo[$id];
        };
        $mark = function (array $sections) use (&$mark, $isMoney): array {
            foreach ($sections as $s => $section) {
                if (! is_array($section)) {
                    continue;
                }
                foreach (['fields', 'columns', 'rows'] as $container) {
                    foreach ((array) ($section[$container] ?? []) as $e => $element) {
                        if (is_array($element) && ($element['type'] ?? null) === 'calculated' && $isMoney($element)) {
                            $sections[$s][$container][$e]['_money'] = true;
                        }
                    }
                }
                if (is_array($section['block_sections'] ?? null)) {
                    $sections[$s]['block_sections'] = $mark($section['block_sections']);
                }
            }

            return $sections;
        };
        if (is_array($definition['sections'] ?? null)) {
            $definition['sections'] = $mark($definition['sections']);
        }

        return $definition;
    }

    /**
     * One section's blocks: its title, then its content in the paper's own columns.
     *
     * @return list<array<string, mixed>>
     */
    private static function section(array $section, mixed $data, array $context, ?string $block = null): array
    {
        $layout = $section['layout'] ?? 'fields';
        $data = is_array($data) ? $data : [];
        $out = [];
        $title = self::sectionTitle($section, $block);
        if ($layout !== 'sign_off' || $title['title'] !== '' || $title['letter'] !== null) {
            $out[] = $title;
        }
        $meta = ['section' => $section['key'], 'block' => $block];

        if ($layout === 'fields' && ($section['print_as'] ?? null) === 'row') {
            $layout = 'row';
        }
        $content = match ($layout) {
            'row' => [self::rowTable($section, $data, $meta, $context)],
            'fields', 'declaration' => self::fields($section['fields'] ?? [], $data, $meta, false, $context),
            'narrative' => self::fields($section['fields'] ?? [], $data, $meta, true, $context),
            'two_column_items' => self::twoColumns($section, $data, $meta, $context),
            'table' => [self::tableLayout($section, $data, $meta, $context)],
            'matrix', 'church_table' => [self::grid($section, $data, $meta)],
            'repeating_table' => self::repeatingParts($section, $data, $meta, ! empty($context['compiled'])),
            'blocks' => self::blockSections($section, $data, $context),
            'sign_off' => [self::signOff($section, $meta, $context)],
            default => [],
        };

        return [...$out, ...$content];
    }

    private static function sectionTitle(array $section, ?string $block, bool $caption = false): array
    {
        $title = self::label($section['title'] ?? null);
        $letter = $section['letter'] ?? null;
        $letter = is_string($letter) && $letter !== '' ? $letter : null;
        if ($letter !== null && str_starts_with($title, $letter.'. ')) {
            $title = substr($title, strlen($letter) + 2); // a saved translation may carry the letter
        }

        return [
            'kind' => 'section_title',
            'section' => $section['key'] ?? null,
            'block' => $block,
            'caption' => $caption,
            'letter' => $letter,
            'title' => $title,
            'instructions' => self::nullable(self::label($section['instructions'] ?? null)),
            'page_break_before' => ! empty($section['page_break_before']),
            'keep_together' => ! empty($section['keep_together']),
            'review_panel' => ! empty($section['review_panel']),
        ];
    }

    /**
     * A fields (or narrative) section. Numbered items print as a "No. | Item | Value" table; others
     * as label and value lines. Printed text is a note, long answers are narratives with ruled lines.
     *
     * @return list<array<string, mixed>>
     */
    private static function fields(array $fields, array $data, array $meta, bool $narrative, array $context): array
    {
        $numbered = collect($fields)->contains(fn ($f) => is_array($f) && ($f['no'] ?? '') !== '');
        $blocks = [];
        $group = [];
        $flush = function () use (&$group, &$blocks, $numbered, $meta) {
            if ($group === []) {
                return;
            }
            $blocks[] = $numbered ? self::numberedTable($group, $meta) : ['kind' => 'lines', ...$meta, 'items' => $group];
            $group = [];
        };

        foreach ($fields as $field) {
            if (! is_array($field)) {
                continue;
            }
            $type = $field['type'] ?? 'text';
            if ($type === 'static_text') {
                $flush();
                $blocks[] = ['kind' => 'note', ...$meta, 'text' => self::label($field['text'] ?? $field['label'] ?? null)];

                continue;
            }
            if ($type === 'heading') {
                $group[] = ['no' => self::nullable((string) ($field['no'] ?? '')), 'label' => self::label($field['label'] ?? $field['text'] ?? null), 'value' => null, 'heading' => true];

                continue;
            }
            if ($type === 'blank') {
                $group[] = ['no' => null, 'label' => '', 'value' => null];

                continue;
            }
            $value = self::fieldValue($field, $data, $context);
            if ($type === 'long_text' && ($narrative || ! $numbered)) {
                $flush();
                $blocks[] = ['kind' => 'narrative', ...$meta, 'label' => self::label($field['label'] ?? null),
                    'text' => $value['text'], 'lines' => $narrative ? self::NARRATIVE_LINES : self::LONG_TEXT_LINES];

                continue;
            }
            $group[] = [
                'no' => self::nullable((string) ($field['no'] ?? '')),
                'label' => self::label($field['label'] ?? null),
                'value' => $value['text'],
                ...self::numberKeys($value),
                ...self::tickKeys($value),
            ];
        }
        $flush();

        return $blocks;
    }

    /**
     * A fields section with `print_as: "row"`: the paper's grid of one row, each answer a column
     * headed by its label (the Women's report per district, D30). The fill screen is unchanged.
     */
    private static function rowTable(array $section, array $data, array $meta, array $context): array
    {
        $columns = [];
        $cells = [];
        foreach ($section['fields'] ?? [] as $field) {
            if (! is_array($field) || ! isset($field['key']) || in_array($field['type'] ?? null, ['heading', 'blank', 'static_text'], true)) {
                continue;
            }
            $column = self::typedColumn(['type' => $field['type'] ?? 'integer', ...$field]);
            if (($field['type'] ?? null) === 'auto') {
                $column['align'] = $field['align'] ?? 'left';
            }
            $columns[] = $column;
            $value = self::fieldValue($field, $data, $context);
            $cells[] = self::cell($value['text'], ! empty($field['calc']) ? 'calc' : 'value', $value);
        }

        return self::table($meta, $columns, [self::headerRow($columns)], [['kind' => 'data', 'cells' => $cells]], null);
    }

    /** Numbered field items as a "No. | Item | Value" table (L109). */
    private static function numberedTable(array $items, array $meta): array
    {
        $money = collect($items)->filter(fn ($i) => empty($i['heading']) && $i['value'] !== null)->every(fn ($i) => ! empty($i['money']));
        $columns = [
            self::column('_no', __('cuc.print.no', [], self::$locale), 0.6, 'center'),
            self::column('_label', __('cuc.print.item', [], self::$locale), 6, 'left'),
            self::column('value', __('cuc.print.value', [], self::$locale), 2.4, 'right', $money && $items !== []),
        ];
        $rows = [];
        foreach ($items as $item) {
            if (! empty($item['heading'])) {
                $rows[] = self::headingRow($item['label'], 3);

                continue;
            }
            $rows[] = ['kind' => 'data', 'cells' => [
                self::noCell($item['no']),
                self::cell($item['label']),
                self::cell($item['value'], 'value', $item),
            ]];
        }

        return self::table($meta, $columns, [self::headerRow($columns)], $rows, null);
    }

    /** two_column_items: the left and right lists side by side, as the paper prints them. */
    private static function twoColumns(array $section, array $data, array $meta, array $context): array
    {
        $left = [];
        $right = [];
        foreach ($section['items'] ?? [] as $item) {
            if (! is_array($item) || in_array($item['type'] ?? null, ['blank'], true)) {
                continue;
            }
            if (($item['column'] ?? 'left') === 'right') {
                $right[] = $item;
            } else {
                $left[] = $item;
            }
        }
        $side = function (?array $item) use ($data, $context): array {
            if ($item === null) {
                return [self::cell(null, 'value'), self::cell(null, 'value'), self::cell(null, 'value')];
            }
            if (in_array($item['type'] ?? null, ['heading', 'static_text'], true)) {
                return [['kind' => 'heading', 'text' => self::label($item['text'] ?? $item['label'] ?? null), 'colspan' => 3]];
            }
            $value = self::fieldValue($item, $data, $context);

            return [self::noCell($item['no'] ?? null), self::cell(self::label($item['label'] ?? null)), self::cell($value['text'], 'value', $value)];
        };

        $columns = [
            self::column('_no', __('cuc.print.no', [], self::$locale), 0.6, 'center'),
            self::column('_label', __('cuc.print.item', [], self::$locale), 5, 'left'),
            self::column('value', __('cuc.print.value', [], self::$locale), 1.6, 'right'),
            self::column('_no_r', __('cuc.print.no', [], self::$locale), 0.6, 'center'),
            self::column('_label_r', __('cuc.print.item', [], self::$locale), 5, 'left'),
            self::column('value_r', __('cuc.print.value', [], self::$locale), 1.6, 'right'),
        ];
        $rows = [];
        for ($i = 0, $n = max(count($left), count($right)); $i < $n; $i++) {
            $rows[] = ['kind' => 'data', 'cells' => [...$side($left[$i] ?? null), ...$side($right[$i] ?? null)]];
        }

        return [self::table($meta, $columns, [], $rows, null)];
    }

    /** table layout: fixed rows, the definition's own columns ("No. | Activity | Number/Details"). */
    private static function tableLayout(array $section, array $data, array $meta, array $context): array
    {
        $rows = array_values(array_filter($section['rows'] ?? [], 'is_array'));
        $declared = array_values(array_filter($section['columns'] ?? [], 'is_array'));
        $numbered = collect($rows)->contains(fn ($r) => ($r['no'] ?? '') !== '');
        $keys = count($declared) >= 3 || ($declared === [] && $numbered) ? ['_no', '_label', 'value'] : ['_label', 'value'];
        $defaults = [
            '_no' => [__('cuc.print.no', [], self::$locale), 0.6, 'center'],
            '_label' => ['', 6, 'left'],
            'value' => ['', 2.4, 'right'],
        ];
        $money = $rows !== [] && collect($rows)->filter(fn ($r) => ! in_array($r['type'] ?? 'integer', ['heading', 'blank', 'static_text'], true))
            ->every(fn ($r) => ($r['type'] ?? 'integer') === 'currency' || ! empty($r['_money']));
        $columns = [];
        foreach ($keys as $i => $key) {
            $c = $declared[$i] ?? [];
            [$label, $width, $align] = $defaults[$key];
            $columns[] = self::column(
                $key,
                isset($c['label']) ? self::label($c['label']) : $label,
                is_numeric($c['width'] ?? null) ? $c['width'] + 0 : $width,
                $c['align'] ?? $align,
                $key === 'value' && $money,
            );
        }

        $out = [];
        foreach ($rows as $row) {
            $type = $row['type'] ?? 'integer';
            if (in_array($type, ['heading', 'static_text'], true)) {
                $out[] = self::headingRow(self::label($row['text'] ?? $row['label'] ?? null), count($columns));

                continue;
            }
            if ($type === 'blank') {
                $out[] = self::dottedRow(count($columns));

                continue;
            }
            $value = self::fieldValue($row, $data, $context);
            $label = self::label($row['label'] ?? null);
            if (! in_array('_no', $keys, true) && ($row['no'] ?? '') !== '') {
                $label = $row['no'].'. '.$label;
            }
            $cells = in_array('_no', $keys, true) ? [self::noCell($row['no'] ?? null)] : [];
            $cells[] = self::cell($label);
            $cells[] = self::cell($value['text'], ! empty($row['calc']) ? 'calc' : 'value', $value);
            $out[] = ['kind' => 'data', 'cells' => $cells];
        }

        return self::table($meta, $columns, [self::headerRow($columns)], $out, null);
    }

    /** matrix and church_table: row label, the typed columns, group headers and the totals row. */
    private static function grid(array $section, array $data, array $meta): array
    {
        $isChurch = ($section['layout'] ?? null) === 'church_table';
        $typed = array_values(array_filter($section['columns'] ?? [], fn ($c) => is_array($c) && isset($c['key'])));
        $rowLabel = is_array($section['row_label_column'] ?? null) && isset($section['row_label_column']['label'])
            ? $section['row_label_column'] : ['label' => $section['row_label_column'] ?? null];

        $defRows = array_values(array_filter($section['rows'] ?? [], 'is_array'));
        $numbered = $isChurch ? ! empty($section['row_numbers'])
            : (($section['row_numbers'] ?? null) !== false && collect($defRows)->contains(fn ($r) => ($r['no'] ?? '') !== ''));

        $columns = self::leadColumns($numbered, self::label($rowLabel['label'] ?? null), $rowLabel['width'] ?? null, $typed);
        if (! is_numeric($rowLabel['width'] ?? null)) {
            // The row label's width is the system's, not the paper's: ColumnFit may widen it.
            $columns[count($columns) - 1]['grow'] = true;
        }
        foreach ($typed as $c) {
            $columns[] = self::typedColumn($c);
        }
        $lead = count($columns) - count($typed);

        $rows = [];
        if ($isChurch) {
            $n = 0;
            foreach ($data as $rowKey => $row) {
                if ($rowKey === '_totals' || ! is_array($row)) {
                    continue;
                }
                $cells = $numbered ? [self::cell((string) ++$n)] : [];
                $cells[] = self::cell((string) ($row['_church_name'] ?? $rowKey));
                foreach ($typed as $c) {
                    $cells[] = self::typedCell($c, $row[$c['key']] ?? null);
                }
                $rows[] = ['kind' => 'data', 'cells' => $cells];
            }
        } else {
            foreach ($defRows as $def) {
                $type = $def['type'] ?? null;
                if (in_array($type, ['heading', 'static_text'], true)) {
                    $rows[] = self::headingRow(self::label($def['text'] ?? $def['label'] ?? null), count($columns));

                    continue;
                }
                if ($type === 'blank' || ! isset($def['key'])) {
                    $rows[] = self::dottedRow(count($columns));

                    continue;
                }
                $row = is_array($data[$def['key']] ?? null) ? $data[$def['key']] : [];
                $cells = $numbered ? [self::noCell($def['no'] ?? null)] : [];
                $cells[] = self::cell(self::label($def['label'] ?? $def['key']));
                foreach ($typed as $c) {
                    $cells[] = self::typedCell($c, $row[$c['key']] ?? null);
                }
                $rows[] = ['kind' => 'data', 'cells' => $cells];
            }
        }

        $totals = null;
        $hasTotals = collect($typed)->contains(fn ($c) => ($c['total'] ?? null) === 'sum') || is_array($data['_totals'] ?? null);
        if ($hasTotals) {
            $cells = [['kind' => 'heading', 'text' => self::label($section['totals_label'] ?? null) ?: __('cuc.print.total', [], self::$locale), 'colspan' => $lead]];
            foreach ($typed as $c) {
                $value = $data['_totals'][$c['key']] ?? null;
                $cells[] = ($c['total'] ?? null) === 'sum' || $value !== null
                    ? self::typedCell($c, $value, 'calc') : self::cell(null, 'value');
            }
            $totals = ['cells' => $cells];
        }

        return self::table($meta, $columns, self::groupedHeader($columns, $lead, $section['column_groups'] ?? []), $rows, $totals);
    }

    /**
     * D105 (docs/form-definition-v2.md 8): a repeating table whose columns do not fit across the
     * page at the least size (ColumnFit::fitsAcross, with `print_parts.figure` whole in every money
     * column) prints in the parts its `print_parts` names, else as one table. Each part repeats the
     * `repeat` columns, has its own totals, takes the same rows in the same order (line n is the
     * same row in every part) and starts a page of its own under a small heading such as "Cash
     * book (1 of 2): Trust funds" (the words in lang `cuc.print.parts`). The screen's paper view,
     * the PDF and the Excel sheet read the same blocks (D30).
     *
     * @return list<array<string, mixed>>
     */
    private static function repeatingParts(array $section, array $data, array $meta, bool $compiled): array
    {
        $parts = $compiled || self::$page === null ? [] : PrintParts::parts($section, self::$locale);
        if ($parts === []) {
            return [self::repeating($section, $data, $meta, $compiled)];
        }
        $figure = PrintParts::figure($section);
        $figureText = $figure === null ? null : self::value(['type' => 'currency'], $figure)['text'];
        if (ColumnFit::fitsAcross(self::repeating($section, $data, $meta, false, ['fit' => false]), self::$page, $figureText)) {
            return [self::repeating($section, $data, $meta, false, ['figure' => $figureText])];
        }
        $title = PrintParts::title($section, self::$locale) ?? self::label($section['title'] ?? null);
        $typed = array_values(array_filter($section['columns'] ?? [], fn ($c) => is_array($c) && isset($c['key'])));
        $count = count($parts);
        $out = [];
        foreach ($parts as $i => ['label' => $label, 'columns' => $columns]) {
            if ($i > 0) {
                $out[] = ['kind' => 'page_break'];
            }
            $words = ['title' => $title, 'n' => $i + 1, 'count' => $count, 'part' => $label];
            $heading = __(PrintParts::LANG.($title !== '' ? 'heading' : 'heading_untitled'), $words, self::$locale);
            $out[] = self::sectionTitle(['key' => $section['key'] ?? null, 'title' => $heading], $meta['block'] ?? null, true)
                + ['part' => $i + 1, 'parts' => $count];
            $out[] = self::repeating([...$section, 'columns' => $columns], $data, $meta + ['part' => $i + 1, 'parts' => $count], false,
                ['rows_of' => $typed, 'figure' => $figureText]);
        }

        return $out;
    }

    /**
     * repeating_table: the numbered filled rows, then dotted rows up to `printed_rows`.
     * D105: a giver column (a name) gets ColumnFit::NAME_MM and the room the others leave (`grow`).
     * For a part of a split table, `rows_of` (the whole table's columns) decides which rows print, so
     * every part has the same rows, and the money columns hold `figure` whole; `fit` false gives the
     * table before ColumnFit, to measure it.
     *
     * @param  array{rows_of?: list<array<string, mixed>>, figure?: ?string, fit?: bool}  $options
     */
    private static function repeating(array $section, array $data, array $meta, bool $compiled = false, array $options = []): array
    {
        // L197: a compiled report prints a repeating table's totals only (the rows are the district reports').
        $compiledSums = $compiled ? (is_array($data['_totals'] ?? null) ? $data['_totals'] : []) : null;
        if ($compiled) {
            $data = [];
        }
        $typed = array_values(array_filter($section['columns'] ?? [], fn ($c) => is_array($c) && isset($c['key'])));
        $rowsOf = $options['rows_of'] ?? $typed;
        $numbered = ($section['row_numbers'] ?? true) !== false;
        $columns = $numbered ? [self::column('_no', __('cuc.print.no', [], self::$locale), self::noWidth($typed), 'center')] : [];
        // Phase 11 (L302.5): a giver column with `gender_label` prints as the paper's two columns,
        // the name and then the gender ("Name | Gender M/F").
        $printCols = [];
        $split = [];
        foreach ($typed as $c) {
            $columns[] = self::typedColumn($c) + (($c['type'] ?? null) === 'giver' ? ['grow' => true, 'least_mm' => ColumnFit::NAME_MM] : []);
            $printCols[] = ['column' => $c, 'gender' => false];
            if (($c['type'] ?? null) === 'giver' && ($genderLabel = self::label($c['gender_label'] ?? null)) !== '') {
                $columns[] = self::column($c['key'].'__gender', $genderLabel, 0.5, 'center');
                $printCols[] = ['column' => $c, 'gender' => true];
                $split[$c['key']] = true;
            }
        }
        $lead = $numbered ? 1 : 0;

        $rows = [];
        $sums = [];
        $n = 0;
        foreach ($data as $rowKey => $row) {
            // The stored `_totals` (and any other `_` key) is not a row: the TOTAL row sums the rows.
            if (str_starts_with((string) $rowKey, '_') || ! is_array($row) || self::blankRow($row, $rowsOf)) {
                continue;
            }
            $n++;
            $cells = $numbered ? [self::cell((string) $n)] : [];
            foreach ($printCols as ['column' => $c, 'gender' => $gender]) {
                $value = $row[$c['key']] ?? null;
                if ($gender) {
                    $cells[] = self::cell(is_array($value) && empty($value['loose']) && empty($value['anonymised'])
                        ? self::nullable((string) ($value['gender'] ?? '')) : null);

                    continue;
                }
                $cells[] = self::typedCell($c, isset($split[$c['key']]) && is_array($value) ? array_diff_key($value, ['gender' => true]) : $value);
                if (($c['total'] ?? null) === 'sum' && is_numeric($value)) {
                    $sums[$c['key']] = ($sums[$c['key']] ?? 0) + $value;
                }
            }
            $rows[] = ['kind' => 'data', 'cells' => $cells];
        }
        $printed = $compiled ? 0 : (is_numeric($section['printed_rows'] ?? null) ? (int) $section['printed_rows'] : 0);
        $sums = $compiledSums ?? $sums;
        for (++$n; $n <= $printed; $n++) {
            $row = self::dottedRow(count($columns));
            if ($numbered) {
                $row['cells'][0] = self::cell((string) $n); // the paper numbers its empty rows
            }
            $rows[] = $row;
        }

        $totals = null;
        if (collect($typed)->contains(fn ($c) => ($c['total'] ?? null) === 'sum') && $lead + count($typed) > 1) {
            // Phase 11 (P57): the paper's own words for the row ("TOTAL CASH") span the number and
            // the leading columns that have no total; without `totals_label` the row is unchanged.
            $summed = fn (array $p) => ! $p['gender'] && ($p['column']['total'] ?? null) === 'sum';
            $own = self::label($section['totals_label'] ?? null);
            $span = $lead;
            while ($span - $lead < count($printCols) - 1 && ! $summed($printCols[$span - $lead])) {
                $span++;
            }
            if ($own !== '' && $span > 0) {
                $cells = [['kind' => 'heading', 'text' => $own, 'colspan' => $span]];
                foreach (array_slice($printCols, $span - $lead) as $p) {
                    $cells[] = $summed($p) ? self::typedCell($p['column'], $sums[$p['column']['key']] ?? null, 'calc') : self::cell(null, 'value');
                }

                return self::table($meta, $columns, self::groupedHeader($columns, $lead, $section['column_groups'] ?? []), $rows, ['cells' => $cells],
                    $options['figure'] ?? null, $options['fit'] ?? true);
            }
            $cells = $lead > 0 ? [['kind' => 'heading', 'text' => __('cuc.print.total', [], self::$locale), 'colspan' => $lead]] : [];
            foreach ($printCols as $i => ['column' => $c, 'gender' => $gender]) {
                if ($gender) {
                    $cells[] = self::cell(null, 'value');

                    continue;
                }
                if ($lead === 0 && $i === 0 && ($c['total'] ?? null) !== 'sum') {
                    $cells[] = ['kind' => 'heading', 'text' => __('cuc.print.total', [], self::$locale)];

                    continue;
                }
                $cells[] = ($c['total'] ?? null) === 'sum' ? self::typedCell($c, $sums[$c['key']] ?? null, 'calc') : self::cell(null, 'value');
            }
            $totals = ['cells' => $cells];
        }

        return self::table($meta, $columns, self::groupedHeader($columns, $lead, $section['column_groups'] ?? []), $rows, $totals,
            $options['figure'] ?? null, $options['fit'] ?? true);
    }

    /**
     * blocks: one block per church (or the whole district), each starting on its own sheet as the
     * paper is one sheet per church; inner sections trimmed per block (visible_if). A report prints
     * its active blocks only (L211.1, Blocks::activeKeys on its stored scope); a sample prints all.
     *
     * @return list<array<string, mixed>>
     */
    private static function blockSections(array $section, array $data, array $context): array
    {
        $active = ! empty($context['sample']) ? null : array_flip(array_map('strval',
            Blocks::activeKeys($section, ['_meta' => $context['blocks_meta'] ?? [], $section['key'] => $data])));
        $out = [];
        foreach ($data as $blockKey => $block) {
            if (! is_array($block) || str_starts_with((string) $blockKey, '_totals')
                || ($active !== null && ! isset($active[(string) $blockKey]))) {
                continue;
            }
            if ($out !== []) {
                $out[] = ['kind' => 'page_break'];
            }
            $caption = $block['_church_name'] ?? ($blockKey === '_district' ? __('cuc.print.whole_district', [], self::$locale) : ucfirst(str_replace('_', ' ', (string) $blockKey)));
            $out[] = self::sectionTitle(['key' => $section['key'], 'title' => (string) $caption], (string) $blockKey, true);
            // L190: a block's own marks are keyed `<section>.<block>.<field>`.
            $blockContext = ['na_block' => $section['key'].'.'.$blockKey] + $context;
            // Compiled sums were trimmed per report before they were added: not again on the sums.
            $inners = ! empty($context['compiled'])
                ? array_values(array_filter((array) ($section['block_sections'] ?? []), fn ($s) => is_array($s) && is_string($s['key'] ?? null)))
                : Visibility::trimSections($section['block_sections'] ?? [], $block);
            foreach ($inners as $inner) {
                array_push($out, ...self::section($inner, $block[$inner['key']] ?? null, $blockContext, (string) $blockKey));
            }
        }

        return $out;
    }

    /** sign_off (D3): who confirmed the report in the app, and when, where the paper has its signature lines. */
    private static function signOff(array $section, array $meta, array $context): array
    {
        /** @var Submission $submission */
        $submission = $context['submission'];
        $summary = null;
        $entries = [];
        foreach ($section['entries'] ?? [] as $entry) {
            if (! is_array($entry)) {
                continue;
            }
            $role = (string) ($entry['role'] ?? '');
            // A sample (the builder's preview) has no confirmations: every line prints dotted.
            [$name, $at] = ! empty($context['sample']) ? [null, null] : match ($role) {
                'submitter' => [$context['submitted_by'], $context['submitted_at']],
                'receiver' => [$context['receiver'], $context['received_at']],
                'treasurer', 'pastor' => (function () use (&$summary, $submission, $role, $context) {
                    $summary ??= SignOffService::summary($submission);
                    if ($role === 'pastor' && ($summary['pastor'] ?? null) === null && self::sentByPastorate($submission, $context)) {
                        // R3: a district report the district pastor (or an associate, D24) sent
                        // carries their send as the District Leader's line, until the Lead decides
                        // how the stewardship sign-off is recorded.
                        return [$context['submitted_by'], $context['submitted_at']];
                    }

                    return [$summary[$role]['by'] ?? null, isset($summary[$role]['at']) ? CarbonImmutable::parse($summary[$role]['at']) : null];
                })(),
                default => [null, null],
            };
            $line = [
                'role' => $role,
                'label' => self::label($entry['label'] ?? null),
                'name' => $name ?: null,
                'at' => $name ? self::time($at, $context['conference_id']) : null,
            ];
            // Phase 11 (L305.4): the Official Use record prints who received it, the date and the receipt number.
            if ($role === 'conference_receipt' && empty($context['sample']) && is_array($submission->conference_receipt)) {
                $r = $submission->conference_receipt;
                $line['name'] = trim(__('cuc.print.received_by', [], self::$locale).': '.($r['received_by'] ?? '').'; '
                    .__('cuc.print.receipt_no', [], self::$locale).': '.($r['receipt_no'] ?? ''));
                $line['at'] = isset($r['date']) ? CarbonImmutable::parse((string) $r['date'])->format('d/m/Y') : null;
            }
            $entries[] = $line;
        }
        // Phase 11 (L310.5): a report of an audited period prints "Audited by … on …" with its sign-offs.
        if (empty($context['sample']) && ($audited = SignOffRequirements::audited($submission)) !== null && $audited['by'] !== null) {
            $entries[] = [
                'role' => 'audited', 'label' => __('cuc.print.audited', [], self::$locale),
                'name' => $audited['by'], 'at' => $audited['at'] ? self::time(CarbonImmutable::parse($audited['at']), $context['conference_id']) : null,
            ];
        }

        return ['kind' => 'sign_off', ...$meta, 'entries' => $entries];
    }

    /**
     * Whether the shown version was sent by a district pastor or associate (D24) of the report's
     * district, posted there on the day it was sent.
     */
    private static function sentByPastorate(Submission $submission, array $context): bool
    {
        $at = $context['submitted_at'] ?? null;
        if (empty($context['submitter_id']) || empty($context['submitted_by']) || ! $at instanceof DateTimeInterface || $submission->district_id === null) {
            return false;
        }
        $memo = $context['memo'] ?? new ArrayObject;
        if (isset($memo['pastorate'])) {
            return $memo['pastorate'];
        }
        $day = CarbonImmutable::instance($at)->setTimezone(ConferenceClock::timezone((int) $submission->conference_id))->toDateString();

        return $memo['pastorate'] = Posting::withoutGlobalScope('conference')
            ->where('conference_id', $submission->conference_id)
            ->where('user_id', $context['submitter_id'])
            ->where('post_type', Posting::TYPE_DISTRICT)
            ->where('district_id', $submission->district_id)
            ->whereIn('position', Posting::PASTOR_POSITIONS)
            ->whereIn('status', ['active', 'ended'])
            ->where(fn ($q) => $q->whereNull('starts_on')->orWhere('starts_on', '<=', $day))
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $day))
            ->exists();
    }

    // ----------------------------------------------------------------- table parts

    private static function table(array $meta, array $columns, array $headerRows, array $rows, ?array $totals, ?string $figure = null, bool $fit = true): array
    {
        $table = ['kind' => 'table', ...$meta, 'repeat_header' => true, 'columns' => $columns,
            'header_rows' => $headerRows, 'rows' => $rows, 'totals' => $totals];
        if (! $fit) {
            return $table;
        }

        if (self::$page === null) {
            $table['columns'] = array_map(function (array $c) {
                unset($c['grow'], $c['least_mm']);

                return $c;
            }, $columns);

            return $table;
        }

        return ColumnFit::fit($figure === null ? $table : $table + ['figure' => $figure], self::$page);
    }

    /** The leading columns of a grid: an optional "No." and the row label. */
    private static function leadColumns(bool $numbered, string $label, mixed $width, array $typed): array
    {
        $columns = $numbered ? [self::column('_no', __('cuc.print.no', [], self::$locale), self::noWidth($typed), 'center')] : [];
        $columns[] = self::column('_label', $label, is_numeric($width) ? $width + 0 : max(2.5, 0.25 * self::weights($typed)), 'left');

        return $columns;
    }

    private static function weights(array $typed): float
    {
        return (float) array_sum(array_map(fn ($c) => is_numeric($c['width'] ?? null) ? $c['width'] + 0 : 1, $typed));
    }

    private static function noWidth(array $typed): float
    {
        return round(max(0.5, 0.05 * self::weights($typed)), 2);
    }

    private static function column(string $key, string $label, float|int $width, string $align, bool $money = false): array
    {
        return ['key' => $key, 'label' => $label, 'width' => $width, 'align' => in_array($align, ['left', 'center', 'right'], true) ? $align : 'left', 'money' => $money];
    }

    private static function typedColumn(array $c): array
    {
        $type = $c['type'] ?? 'integer';
        $align = $c['align'] ?? (in_array($type, self::NUMERIC_TYPES, true) || ! empty($c['calc']) && $type !== 'text' ? 'right' : 'left');

        return self::column($c['key'], self::label($c['label'] ?? null), is_numeric($c['width'] ?? null) ? $c['width'] + 0 : 1, $align, $type === 'currency' || ! empty($c['_money']));
    }

    /** One header row of plain column labels. */
    private static function headerRow(array $columns): array
    {
        return array_map(fn ($c) => ['text' => $c['label'], 'colspan' => 1, 'rowspan' => 1], $columns);
    }

    /** Header rows with `column_groups` as a merged first row over their columns (L107). */
    private static function groupedHeader(array $columns, int $lead, mixed $groups): array
    {
        $groupOf = [];
        foreach (is_array($groups) ? $groups : [] as $g => $group) {
            foreach ((array) ($group['columns'] ?? []) as $key) {
                $groupOf[(string) $key] = $g;
            }
        }
        $keys = array_column($columns, 'key');
        if (! array_intersect(array_keys($groupOf), $keys)) {
            return [self::headerRow($columns)];
        }

        $top = [];
        $bottom = [];
        for ($i = 0, $n = count($columns); $i < $n; $i++) {
            $g = $i >= $lead ? ($groupOf[$keys[$i]] ?? null) : null;
            if ($g === null) {
                $top[] = ['text' => $columns[$i]['label'], 'colspan' => 1, 'rowspan' => 2];

                continue;
            }
            $span = 1;
            while ($i + $span < $n && ($groupOf[$keys[$i + $span]] ?? null) === $g) {
                $span++;
            }
            $top[] = ['text' => self::label($groups[$g]['label'] ?? null), 'colspan' => $span, 'rowspan' => 1];
            for ($j = $i; $j < $i + $span; $j++) {
                $bottom[] = ['text' => $columns[$j]['label'], 'colspan' => 1, 'rowspan' => 1];
            }
            $i += $span - 1;
        }

        return [$top, $bottom];
    }

    private static function headingRow(string $text, int $span): array
    {
        return ['kind' => 'heading', 'cells' => [['kind' => 'heading', 'text' => $text, 'colspan' => $span]]];
    }

    private static function dottedRow(int $span): array
    {
        return ['kind' => 'dotted', 'cells' => array_fill(0, $span, ['kind' => 'dotted', 'text' => null])];
    }

    /** A cell: text (null prints dotted), optionally its number for the exports. */
    private static function cell(?string $text, string $kind = 'value', array $value = []): array
    {
        if ($text === null || $text === '') {
            return ['kind' => 'dotted', 'text' => null];
        }

        return ['kind' => $kind, 'text' => $text, ...self::numberKeys($value), ...self::tickKeys($value)];
    }

    private static function typedCell(array $column, mixed $value, ?string $kind = null): array
    {
        $formatted = self::value($column, $value);

        return self::cell($formatted['text'], $kind ?? (! empty($column['calc']) ? 'calc' : 'value'), $formatted);
    }

    /** An item number cell: the number, or an empty cell where the paper leaves the No. blank. */
    private static function noCell(mixed $no): array
    {
        $no = self::nullable(is_scalar($no) ? (string) $no : null);

        return $no === null ? ['kind' => 'value', 'text' => ''] : ['kind' => 'value', 'text' => $no];
    }

    /**
     * `num` (the number, for Excel number formats) and `money` on numeric cells and items; a percent
     * also carries `percent: true` and its `decimals`.
     */
    private static function numberKeys(array $value): array
    {
        if (! isset($value['num'])) {
            return [];
        }
        $keys = ['num' => $value['num'], 'money' => $value['money']];
        if (! empty($value['percent'])) {
            $keys += ['percent' => true, 'decimals' => $value['decimals']];
        }

        return $keys;
    }

    /** `ticks` of a checkbox group: every option with whether it is ticked, as the paper's boxes. */
    private static function tickKeys(array $value): array
    {
        return isset($value['ticks']) ? ['ticks' => $value['ticks']] : [];
    }

    private static function blankRow(array $row, array $columns): bool
    {
        foreach ($columns as $c) {
            $v = $row[$c['key']] ?? null;
            if ($v !== null && $v !== '' && $v !== []) {
                return false;
            }
        }

        return true;
    }

    // ----------------------------------------------------------------- values

    /**
     * A scalar answer of a fields, items or table section. An `auto` field with a `source` prints its
     * server value (the district's name, the sender, the date sent), else the stored answer.
     */
    private static function fieldValue(array $field, array $data, array $context): array
    {
        $source = $field['source'] ?? null;
        if (($field['type'] ?? null) === 'auto' && is_string($source) && ($value = self::source($source, $context)) !== null) {
            return ['text' => $value];
        }
        if (! empty($context['compiled']) && ! Compiler::summable($field)) {
            return ['text' => Compiler::DASH]; // L197: text, choice and date answers are in the district reports
        }
        if (! empty($field['na']) && isset($field['key']) && self::markedNa((string) $field['key'], $context)) {
            // L190: the sender marked the field not applicable; the mark is what the report says.
            return ['text' => __('cuc.print.na', [], self::$locale)];
        }
        $stored = isset($field['key']) ? ($data[$field['key']] ?? null) : null;

        return self::value($field, $stored);
    }

    /**
     * Whether a field carries an N/A mark (L190): outside blocks by its key; inside a block only by
     * the block's path (L196: a bare key never marks a field inside blocks).
     */
    private static function markedNa(string $key, array $context): bool
    {
        $flags = is_array($context['na_flags'] ?? null) ? $context['na_flags'] : [];

        return isset($context['na_block'])
            ? ($flags[$context['na_block'].'.'.$key] ?? false) === true
            : ($flags[$key] ?? false) === true;
    }

    /**
     * The printed text of a value per field type (matching the app's formatting): money `#,##0`,
     * dates d/m/Y, months "October 2026", yes/no, option labels, "4 / 5", "Attached: …".
     *
     * @return array{text: ?string, num?: int|float, money?: bool}
     */
    private static function value(array $field, mixed $value): array
    {
        $type = $field['type'] ?? 'text';
        if ($value === null || $value === '' || $value === []) {
            // An unanswered checkbox group still prints its empty boxes, as the paper does.
            return $type === 'checkbox_group' && ! empty($field['options']) ? self::value($field, ['']) : ['text' => null];
        }
        $locale = self::$locale;
        // Phase 11 (L302.5): a giver prints as the name and gender the report was sent with;
        // loose cash and anonymised rows print their words; a masked cell prints the mask (D69).
        if ($type === 'giver') {
            $cell = is_array($value) ? $value : [];
            $text = match (true) {
                ! empty($cell['loose']) => __('cuc.print.loose_cash', [], $locale),
                ! empty($cell['anonymised']) => '',
                default => trim((string) ($cell['name'] ?? '').(isset($cell['gender']) && $cell['gender'] !== '' ? ' ('.$cell['gender'].')' : '')),
            };

            return ['text' => $text === '' ? null : $text];
        }
        if (in_array($type, ['yes_no', 'declaration'], true)) {
            return ['text' => in_array($value, [true, 'true', 'yes', 1, '1'], true) ? __('cuc.print.yes', [], $locale) : __('cuc.print.no_answer', [], $locale)];
        }
        if (in_array($type, ['single_choice', 'multi_choice', 'checkbox_group'], true)) {
            // The option's label prints, in the print's language; an unknown value prints as stored.
            $labels = [];
            foreach ((array) ($field['options'] ?? []) as $option) {
                if (is_array($option) && isset($option['value'])) {
                    $labels[(string) $option['value']] = self::label($option['label'] ?? $option['value']);
                }
            }
            $values = array_map(fn ($v) => is_scalar($v) ? (string) $v : '', is_array($value) ? $value : [$value]);
            if ($type === 'checkbox_group' && $labels !== []) {
                return self::ticks($labels, $values);
            }

            return ['text' => implode(', ', array_map(fn ($v) => $labels[$v] ?? $v, $values))];
        }
        if ($type === 'month' && is_string($value) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value)) {
            return ['text' => CarbonImmutable::createFromFormat('!Y-m', $value)->locale($locale)->translatedFormat('F Y')];
        }
        if ($type === 'date' && is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return ['text' => CarbonImmutable::createFromFormat('!Y-m-d', $value)->format('d/m/Y')];
        }
        if ($type === 'rating' && is_numeric($value)) {
            [, $max] = Rating::scale($field);

            return ['text' => self::plain($value + 0).' / '.$max, 'num' => $value + 0, 'money' => false];
        }
        if ($type === 'attachment') {
            $name = is_array($value) ? ($value['name'] ?? $value['file_name'] ?? null) : $value;

            return ['text' => __('cuc.print.attached', ['name' => is_scalar($name) ? basename((string) $name) : ''], $locale)];
        }
        if (is_numeric($value) && (in_array($type, self::NUMERIC_TYPES, true) || ! empty($field['calc']))) {
            $number = $value + 0;
            // L316.1.2: a calculated money cell is grouped by the same formatter as a typed one;
            // L319.4: in the places of the currency (UGX: none).
            if ($type === 'currency' || ! empty($field['_money'])) {
                return ['text' => number_format((float) $number, self::$moneyPlaces), 'num' => $number, 'money' => true];
            }
            if ($type === 'percent') {
                $decimals = self::decimals($field, self::PERCENT_DECIMALS);

                return ['text' => self::plain(round((float) $number, $decimals), $decimals).'%', 'num' => $number, 'money' => false,
                    'percent' => true, 'decimals' => $decimals];
            }

            return ['text' => self::plain($number, self::decimals($field, self::DECIMALS)), 'num' => $number, 'money' => false];
        }
        if (is_array($value)) {
            // Structured values (coordinate pairs, nested cells) render joined.
            return ['text' => implode(', ', array_map(fn ($v) => is_scalar($v) ? (string) $v : json_encode($v), $value))];
        }

        return ['text' => (string) $value];
    }

    /**
     * A count or measure as typed: no thousands separator, rounded to $decimals places with the
     * trailing zeros dropped (so 7.0 prints "7" and 3985.7142857 prints "3985.71").
     */
    private static function plain(int|float $number, int $decimals = self::DECIMALS): string
    {
        if (is_int($number)) {
            return (string) $number;
        }
        $rounded = round($number, $decimals);
        if (floor($rounded) === $rounded && abs($rounded) < 1e15) {
            return (string) (int) $rounded;
        }
        $text = rtrim(rtrim(number_format($rounded, $decimals, '.', ''), '0'), '.');

        return $text === '-0' ? '0' : $text;
    }

    /** The places a number prints with: the definition's `decimals` (0 to 6), else $default. */
    private static function decimals(array $field, int $default): int
    {
        $decimals = $field['decimals'] ?? null;

        return is_int($decimals) && $decimals >= 0 && $decimals <= 6 ? $decimals : $default;
    }

    /**
     * A checkbox group as the paper prints it: every option with its box, ticked or not, in the
     * definition's order (☑ ticked, ☐ not). A stored value that is no option is listed after them.
     *
     * @param  array<string, string>  $labels  option value => label
     * @param  list<string>  $values
     */
    private static function ticks(array $labels, array $values): array
    {
        $ticks = [];
        foreach ($labels as $optionValue => $label) {
            $ticks[] = ['label' => $label, 'ticked' => in_array((string) $optionValue, $values, true)];
        }
        foreach ($values as $v) {
            if ($v !== '' && ! array_key_exists($v, $labels)) {
                $ticks[] = ['label' => $v, 'ticked' => true];
            }
        }

        return [
            'text' => implode('   ', array_map(fn ($t) => ($t['ticked'] ? '☑' : '☐').' '.$t['label'], $ticks)),
            'ticks' => $ticks,
        ];
    }

    private static function nullable(?string $text): ?string
    {
        return $text === null || trim($text) === '' ? null : $text;
    }

    /** ISO 8601 in conference time, or null. */
    private static function time(mixed $at, int $conferenceId): ?string
    {
        if (! $at instanceof DateTimeInterface) {
            return null;
        }

        return CarbonImmutable::instance($at)->setTimezone(ConferenceClock::timezone($conferenceId))->toIso8601String();
    }
}
