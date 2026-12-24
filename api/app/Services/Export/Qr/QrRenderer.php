<?php

namespace App\Services\Export\Qr;

/**
 * Draws the D13 QR code of a printed report: the verify link of that version (L112). Bound in
 * AppServiceProvider. Until the QR library is added (D86: chillerlan/php-qrcode, SVG output) the
 * binding is TextQrRenderer, which draws nothing and leaves the link and code as text.
 */
interface QrRenderer
{
    /** A data URI of the QR image (`data:image/svg+xml;base64,…`) for $text, or null to print the text only. */
    public function dataUri(string $text): ?string;
}
