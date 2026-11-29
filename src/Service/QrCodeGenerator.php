<?php

namespace App\Service;

use BaconQrCode\Renderer\Color\Rgb;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\Fill;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

class QrCodeGenerator
{
    /** Retourne un SVG (sans GD) : sombre sur fond blanc pour rester lisible depuis un téléphone. */
    public function svg(string $content, int $size = 280): string
    {
        $style = new RendererStyle($size, 2, null, null, Fill::uniformColor(new Rgb(255, 255, 255), new Rgb(11, 16, 38)));
        $writer = new Writer(new ImageRenderer($style, new SvgImageBackEnd()));

        return $writer->writeString($content);
    }
}
