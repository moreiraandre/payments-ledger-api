<?php

namespace App\Pix;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/** QR code (SVG) do payload copia e cola, pronto para `<img src="...">`. */
final class QrCode
{
    public static function svg(string $payload, int $size = 280): string
    {
        return (new Writer(new ImageRenderer(new RendererStyle($size, 1), new SvgImageBackEnd)))->writeString($payload);
    }

    public static function dataUri(string $payload): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode(self::svg($payload));
    }
}
