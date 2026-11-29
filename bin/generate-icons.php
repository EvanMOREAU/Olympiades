<?php

/**
 * Génère les icônes PWA (public/icons/*.png). Nécessite l'extension GD.
 * Usage : php -d extension=gd bin/generate-icons.php
 */
$font = 'C:\\Windows\\Fonts\\impact.ttf';
if (!extension_loaded('gd') || !is_file($font)) {
    fwrite(STDERR, "GD ou la police Impact est introuvable.\n");
    exit(1);
}

$outDir = __DIR__.'/../public/icons';
@mkdir($outDir, 0777, true);

/** $content : part de la taille occupée par le médaillon (0.62 = zone sûre pour les icônes « maskable »). */
function icon(int $size, float $content, bool $rounded, string $font): GdImage
{
    $s = 4; // supersampling
    $big = $size * $s;
    $img = imagecreatetruecolor($big, $big);
    imagealphablending($img, false);
    imagesavealpha($img, true);
    imagefill($img, 0, 0, imagecolorallocatealpha($img, 0, 0, 0, 127));
    imagealphablending($img, true);

    $ink = imagecolorallocate($img, 11, 16, 38);
    $ink2 = imagecolorallocate($img, 27, 37, 82);
    $gold = imagecolorallocate($img, 255, 201, 74);
    $gold2 = imagecolorallocate($img, 255, 159, 28);
    $cream = imagecolorallocate($img, 255, 242, 184);

    // Fond (arrondi pour les icônes classiques, plein pour les « maskable »)
    if ($rounded) {
        $r = (int) ($big * 0.22);
        imagefilledrectangle($img, $r, 0, $big - $r, $big, $ink);
        imagefilledrectangle($img, 0, $r, $big, $big - $r, $ink);
        foreach ([[$r, $r], [$big - $r, $r], [$r, $big - $r], [$big - $r, $big - $r]] as [$x, $y]) {
            imagefilledellipse($img, $x, $y, $r * 2, $r * 2, $ink);
        }
    } else {
        imagefilledrectangle($img, 0, 0, $big, $big, $ink);
    }
    // Halo
    $c = $big / 2;
    imagefilledellipse($img, (int) $c, (int) $c, (int) ($big * $content * 1.18), (int) ($big * $content * 1.18), $ink2);

    // Médaillon : anneau doré dégradé
    $d = (int) ($big * $content);
    for ($i = 0; $i < 24; ++$i) {
        $t = $i / 23;
        $col = imagecolorallocate($img, 255, (int) (242 - 83 * $t), (int) (184 - 156 * $t));
        imagefilledellipse($img, (int) $c, (int) $c, (int) ($d * (1 - $t * 0.04)), (int) ($d * (1 - $t * 0.04)), $col);
    }
    imagefilledellipse($img, (int) $c, (int) $c, (int) ($d * 0.9), (int) ($d * 0.9), $gold);
    imagefilledellipse($img, (int) $c, (int) $c, (int) ($d * 0.82), (int) ($d * 0.82), $gold2);
    imagefilledellipse($img, (int) $c, (int) $c, (int) ($d * 0.8), (int) ($d * 0.8), $gold);

    // « 104 » centré
    $fontSize = $d * 0.4;
    $box = imagettfbbox($fontSize, 0, $font, '104');
    $tw = $box[2] - $box[0];
    $th = $box[1] - $box[7];
    imagettftext($img, $fontSize, 0, (int) ($c - $tw / 2 - $box[0]), (int) ($c + $th / 2 - $box[1] + ($box[1] - $box[7]) * 0.0), $ink, $font, '104');

    $out = imagecreatetruecolor($size, $size);
    imagealphablending($out, false);
    imagesavealpha($out, true);
    imagecopyresampled($out, $img, 0, 0, 0, 0, $size, $size, $big, $big);

    return $out;
}

$targets = [
    'icon-192.png' => [192, 0.78, true],
    'icon-512.png' => [512, 0.78, true],
    'icon-maskable-512.png' => [512, 0.58, false],
    'apple-touch-icon.png' => [180, 0.7, false], // iOS applique son propre arrondi
];
foreach ($targets as $file => [$size, $content, $rounded]) {
    imagepng(icon($size, $content, $rounded, $font), "$outDir/$file");
    echo "$file\n";
}
