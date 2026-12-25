<?php

namespace App\Services\Export\Qr;

use chillerlan\QRCode\Output\QRMarkupSVG;

/**
 * chillerlan's SVG output with one white rectangle under the dark modules, in place of one white
 * square per light module: the same black-on-white code at half the size.
 */
final class QrSvgOutput extends QRMarkupSVG
{
    protected function paths(): string
    {
        [$width, $height] = $this->getOutputDimensions();

        return sprintf('<rect width="%d" height="%d" fill="#fff"/>%s%s', $width, $height, $this->eol, parent::paths());
    }
}
