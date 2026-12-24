<?php

namespace App\Services\Export\Qr;

use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

/**
 * The QR code as SVG (D86, L132), drawn by chillerlan/php-qrcode: error correction M, so a creased
 * or smudged print still scans; a quiet zone of two modules; black modules on a white square
 * (QrSvgOutput), so the code reads on any background (the app's dark mode, a tinted print). The SVG has no
 * prolog and no size, only its viewBox, so the PDF and the app size it themselves.
 */
final class SvgQrRenderer implements QrRenderer
{
    /** Modules of white around the code. ISO 18004 asks for 4; 2 scans with phones and saves space in the footer. */
    public const QUIET_ZONE = 2;

    public function svg(string $text): ?string
    {
        if ($text === '') {
            return null;
        }

        $options = new QROptions([
            'outputInterface' => QrSvgOutput::class,
            'outputBase64' => false,
            'svgAddXmlHeader' => false,
            'eccLevel' => EccLevel::M,
            'addQuietzone' => true,
            'quietzoneSize' => self::QUIET_ZONE,
            'drawLightModules' => false,
            'connectPaths' => true,
            'svgUseFillAttributes' => true,
        ]);

        return trim((new QRCode($options))->render($text));
    }
}
