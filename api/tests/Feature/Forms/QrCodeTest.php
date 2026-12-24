<?php

use App\Exports\PaperSheetExport;
use App\Http\Controllers\Api\V1\ExportController;
use App\Models\Form;
use App\Models\Period;
use App\Models\Submission;
use App\Models\User;
use App\Services\Export\PaperData;
use App\Services\Export\PaperPrint;
use App\Services\Export\Qr\QrRenderer;
use App\Services\Export\Qr\SvgQrRenderer;
use App\Services\SubmissionService;
use App\Support\CurrentConference;
use chillerlan\QRCode\QRCode;
use Dompdf\Canvas;
use Dompdf\Frame;
use Dompdf\FrameDecorator\Image as ImageFrame;
use Illuminate\Support\Facades\Auth;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\PermissionRegistrar;

/*
 * The QR code of printed reports (D13, D86, L132): chillerlan/php-qrcode draws an SVG of
 * FRONTEND_URL/verify/{token}; the paper model carries it as `qr: {url, svg}`, the PDF draws it in
 * the footer of every page beside the reference and verify link, and the Excel footer note names
 * the address. A version without a token has no QR code.
 */

function qrIn(callable $fn): mixed
{
    $registrar = app(PermissionRegistrar::class);
    $previous = $registrar->getPermissionsTeamId();
    $id = test()->cuc()->id;
    $registrar->setPermissionsTeamId($id);
    try {
        return app(CurrentConference::class)->within($id, $fn);
    } finally {
        $registrar->setPermissionsTeamId($previous);
    }
}

/** A district_monthly draft for October 2026, every typed input filled (like PaperModelTest). */
function qrDraftMonthly(User $pastor): Submission
{
    return qrIn(function () use ($pastor) {
        $period = Period::query()->where('cycle', 'monthly')->where('year', 2026)->where('number', 10)->firstOrFail();
        $draft = SubmissionService::draft($pastor, Form::query()->where('key', 'district_monthly')->firstOrFail(), $period);
        $answers = $draft->answers ?? [];
        foreach ($draft->formVersion->definition['sections'] as $section) {
            foreach ([...($section['fields'] ?? []), ...($section['rows'] ?? [])] as $field) {
                if (! isset($field['key']) || ! empty($field['calc']) || ! empty($field['read_only'])) {
                    continue;
                }
                $value = match ($field['type'] ?? 'integer') {
                    'integer' => 7,
                    'currency' => 125000,
                    'yes_no', 'declaration' => true,
                    'text', 'long_text' => 'QR note '.$field['key'],
                    default => null,
                };
                if ($value !== null) {
                    $answers[$section['key']][$field['key']] = $value;
                }
            }
        }
        $answers['e']['e_submitted'] = 0;
        $answers['k'] = [['challenge' => 'Roads', 'action_taken' => 'Wrote to the council', 'support_required' => 'A vehicle']];
        SubmissionService::saveDraft($draft, $answers, [], $pastor);

        return $draft->fresh();
    });
}

/** Sends a draft through the service, its warnings acknowledged. */
function qrSend(Submission $draft, User $pastor): Submission
{
    return qrIn(function () use ($draft, $pastor) {
        $warnings = collect(SubmissionService::preview($draft->fresh())['violations'])->where('severity', 'warning')->pluck('id')->all();

        return SubmissionService::submit($draft->fresh(), $pastor, $warnings)->fresh();
    });
}

/**
 * Reads a QR code SVG of this renderer back to its text: the dark unit squares of the path drawn
 * on a GD image, then chillerlan's own decoder. Proves the SVG, not just the library, encodes it.
 */
function qrDecodeSvg(string $svg): string
{
    preg_match('/viewBox="0 0 (\d+) (\d+)"/', $svg, $box);
    $size = (int) $box[1];
    $scale = 8;
    $image = imagecreatetruecolor($size * $scale, $size * $scale);
    imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
    $black = imagecolorallocate($image, 0, 0, 0);
    preg_match('/<path[^>]*fill="#000"[^>]*d="([^"]+)"/s', $svg, $path);
    preg_match_all('/M(\d+) (\d+) h1 v1 h-1Z/', $path[1], $squares, PREG_SET_ORDER);
    foreach ($squares as [, $x, $y]) {
        imagefilledrectangle($image, (int) $x * $scale, (int) $y * $scale, ((int) $x + 1) * $scale - 1, ((int) $y + 1) * $scale - 1, $black);
    }
    ob_start();
    imagepng($image);
    $png = (string) ob_get_clean();

    return (string) (new QRCode)->readFromBlob($png);
}

test('the renderer draws a safe, size-free SVG document with no skip on any host', function () {
    $url = 'https://reports.example.org/verify/q8Zt3kLm0aB7xYc2Vd9eWf4gHi5jKl6M';
    $svg = (new SvgQrRenderer)->svg($url);

    // A complete SVG document: valid XML, the root is <svg> in the SVG namespace, no prolog.
    $dom = new DOMDocument;
    expect(@$dom->loadXML($svg, LIBXML_NONET))->toBeTrue()
        ->and($dom->documentElement->localName)->toBe('svg')
        ->and($dom->documentElement->namespaceURI)->toBe('http://www.w3.org/2000/svg')
        ->and($svg)->toStartWith('<svg ')->not->toContain('<?xml');

    // Sized by its viewBox only, so the PDF and the app size it (no fixed width or height).
    $root = $dom->documentElement;
    expect($root->getAttribute('viewBox'))->toMatch('/^0 0 (\d+) \1$/')
        ->and($root->hasAttribute('width'))->toBeFalse()
        ->and($root->hasAttribute('height'))->toBeFalse();

    // Nothing executable or external: only rect and path elements, no event handlers or links.
    $names = [];
    $attributes = [];
    foreach ((new DOMXPath($dom))->query('//*') as $element) {
        $names[] = $element->localName;
        foreach ($element->attributes as $attribute) {
            $attributes[] = $attribute->name;
        }
    }
    expect(array_values(array_unique($names)))->toEqualCanonicalizing(['svg', 'rect', 'path'])
        ->and(array_filter($attributes, fn ($a) => str_starts_with(strtolower($a), 'on') || str_contains(strtolower($a), 'href')))->toBe([])
        ->and(strtolower($svg))->not->toContain('script')->not->toContain('foreignobject')->not->toContain('javascript:');

    // Black modules on a white square with a quiet zone of two modules.
    $rect = $dom->getElementsByTagName('rect')->item(0);
    $size = (int) explode(' ', $root->getAttribute('viewBox'))[2];
    expect($rect->getAttribute('fill'))->toBe('#fff')
        ->and((int) $rect->getAttribute('width'))->toBe($size)
        ->and($svg)->toContain('fill="#000"')->toContain('M2 2 h1 v1 h-1Z')->not->toContain('M0 0 h1')
        ->and((new SvgQrRenderer)->svg(''))->toBeNull();
});

// Only the decoding needs ext-gd: the safety and structure checks above run on every host (R12).
test('the SVG reads back to the verify link', function () {
    $url = 'https://reports.example.org/verify/q8Zt3kLm0aB7xYc2Vd9eWf4gHi5jKl6M';

    expect(qrDecodeSvg((new SvgQrRenderer)->svg($url)))->toBe($url);
})->skip(fn () => ! extension_loaded('gd'), 'decoding the SVG back needs ext-gd');

test('the paper model carries the QR code of the shown version: its verify URL on FRONTEND_URL, null without a token', function () {
    config(['app.frontend_url' => 'https://reports.example.org']);
    $seen = new ArrayObject;
    app()->instance(QrRenderer::class, new class($seen) implements QrRenderer
    {
        public function __construct(private ArrayObject $seen) {}

        public function svg(string $text): ?string
        {
            $this->seen[] = $text;

            return (new SvgQrRenderer)->svg($text);
        }
    });
    $pastor = $this->makeUser('district_pastor', $this->district('Makerere'));
    $draft = qrDraftMonthly($pastor);

    // A draft has no verify token: no QR code, nothing drawn.
    $model = qrIn(fn () => PaperData::build($draft->fresh(), $this->makeUser('president')));
    expect($model)->toHaveKey('qr')->and($model['qr'])->toBeNull()->and($seen->getArrayCopy())->toBe([]);

    $sent = qrSend($draft, $pastor);
    $token = qrIn(fn () => $sent->revisions()->where('action', 'submit')->value('verify_token'));
    expect($token)->toBeString();

    Auth::forgetGuards();
    $headers = $this->tokenHeaders($pastor);
    $paper = $this->getJson("/api/v1/submissions/{$draft->id}/paper", $headers)->assertOk()->json('paper');
    expect($paper['qr']['url'])->toBe('https://reports.example.org/verify/'.$token)
        ->and($paper['qr']['svg'])->toStartWith('<svg ')
        ->and($seen->getArrayCopy())->toContain('https://reports.example.org/verify/'.$token)
        // The footer keeps its code and path; the printed link is the QR's address.
        ->and($paper['footer']['verify'])->toBe(['code' => $token, 'path' => '/v/'.$token])
        ->and($paper['page']['margins_mm']['bottom'])->toBeGreaterThanOrEqual(PaperData::FOOTER_MM);
});

test('the PDF draws the QR code in the footer of every page beside the reference and verify link; the sheet names its address', function () {
    config(['app.frontend_url' => 'https://reports.example.org']);
    $pastor = $this->makeUser('district_pastor', $this->district('Makerere'));
    $sent = qrSend(qrDraftMonthly($pastor), $pastor);
    $model = qrIn(fn () => PaperData::build($sent, $this->makeUser('president')));
    $url = $model['qr']['url'];

    $html = qrIn(fn () => view('reports.submission', $model)->render());
    expect($html)->toContain('<img class="qr" src="data:image/svg+xml;base64,'.base64_encode($model['qr']['svg']).'"')
        ->and($html)->toContain('Verify at '.$url)
        ->and(substr_count($html, 'class="qr"'))->toBe(1);

    // dompdf resolves the data URI as an SVG image (no broken-image message) and draws it at the
    // foot of every page, below the body and beside the footer text.
    $images = [];
    $texts = [];
    $pdf = qrIn(fn () => ExportController::pdfOf($model));
    $dompdf = $pdf->getDomPDF();
    $dompdf->setCallbacks([['event' => 'end_frame', 'f' => function (Frame $frame, Canvas $canvas) use (&$images, &$texts) {
        $node = $frame->get_node();
        if ($node->nodeName === 'img' && $node->getAttribute('class') === 'qr') {
            $images[] = ['page' => $canvas->get_page_number(), 'y' => (float) $frame->get_position('y'),
                'width' => (float) $frame->get_content_box()['w'], 'msg' => $frame instanceof ImageFrame ? $frame->get_image_msg() : null];
        } elseif ($node->nodeName === '#text' && str_contains((string) $node->nodeValue, 'Verify at')) {
            $texts[] = $canvas->get_page_number();
        }
    }]]);
    $bytes = $pdf->output();
    $pages = $dompdf->getCanvas()->get_page_count();
    $height = (float) $dompdf->getCanvas()->get_height();
    $mm = 72 / 25.4;

    expect($bytes)->toStartWith('%PDF')
        ->and(array_column($images, 'page'))->toBe(range(1, $pages))
        ->and(array_unique(array_map(fn ($i) => (string) $i['msg'], $images)))->toBe([''])
        ->and(abs($images[0]['width'] - PaperPrint::QR_MM * $mm))->toBeLessThan(1.0)
        // The image lies in the bottom margin band: under the body, above the page edge.
        ->and($images[0]['y'])->toBeGreaterThan($height - $model['page']['margins_mm']['bottom'] * $mm - 0.5)
        ->and($images[0]['y'] + $images[0]['width'])->toBeLessThan($height)
        ->and(array_values(array_unique($texts)))->toBe(range(1, $pages));

    // Excel: no image, the footer note names the QR's address.
    $book = IOFactory::load(qrIn(function () use ($model) {
        $path = tempnam(sys_get_temp_dir(), 'qr').'.xlsx';
        file_put_contents($path, Excel::raw(new PaperSheetExport($model, 'UGX'), ExcelFormat::XLSX));

        return $path;
    }));
    $cells = collect($book->getActiveSheet()->toArray(null, false, false))->flatten()->filter()->implode("\n");
    expect($cells)->toContain('QR code of this version: '.$url);
});
