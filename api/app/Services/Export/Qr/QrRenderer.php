<?php

namespace App\Services\Export\Qr;

/**
 * Draws the D13 QR code of a printed report: the verify link of that version (L112, L132). Bound
 * in AppServiceProvider to SvgQrRenderer (chillerlan/php-qrcode, D86).
 */
interface QrRenderer
{
    /**
     * The QR code of $text as a complete SVG document: no XML prolog, no script, a viewBox and no
     * fixed width or height, black modules on white with a quiet zone. Null to print the text only.
     */
    public function svg(string $text): ?string;
}
