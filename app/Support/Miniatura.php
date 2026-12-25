<?php

namespace App\Support;

/** Reduce una imagen conservando la nitidez del texto y la transparencia. */
class Miniatura
{
    public static function reducir(\GdImage $im, int $ancho): \GdImage
    {
        $alto = (int) round(imagesy($im) * $ancho / imagesx($im));
        $m = imagecreatetruecolor($ancho, $alto);
        imagealphablending($m, false);
        imagesavealpha($m, true);
        imagefill($m, 0, 0, imagecolorallocatealpha($m, 255, 255, 255, 127));
        imagecopyresampled($m, $im, 0, 0, 0, 0, $ancho, $alto, imagesx($im), imagesy($im));

        return $m;
    }
}
