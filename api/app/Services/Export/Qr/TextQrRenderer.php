<?php

namespace App\Services\Export\Qr;

/** No QR image: the footer prints "Verify at <link>" and the reference as text (L112, before D86's library). */
final class TextQrRenderer implements QrRenderer
{
    public function dataUri(string $text): ?string
    {
        return null;
    }
}
