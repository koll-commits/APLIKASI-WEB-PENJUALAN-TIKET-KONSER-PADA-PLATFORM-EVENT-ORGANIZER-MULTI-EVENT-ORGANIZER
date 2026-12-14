<?php

namespace App\Modules\Payments\Services;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/**
 * Merender payload EMVCo QRIS menjadi SVG agar dapat dipindai e-wallet.
 * Nominal terkunci di dalam payload sehingga tidak dapat diubah pelanggan.
 */
final class QrisImage
{
    public function svg(string $payload, int $size = 260): string
    {
        $renderer = new ImageRenderer(new RendererStyle($size, 1), new SvgImageBackEnd);

        return (new Writer($renderer))->writeString($payload);
    }
}
