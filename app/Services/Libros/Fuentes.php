<?php

namespace App\Services\Libros;

/** Tipografías libres (OFL) incrustadas en el PDF y en la portada. */
class Fuentes
{
    /** familia CSS => [archivo => [peso, estilo]] */
    private const FAMILIAS = [
        'EB Garamond' => ['eb-garamond-latin-400-normal' => [400, 'normal'], 'eb-garamond-latin-400-italic' => [400, 'italic'], 'eb-garamond-latin-600-normal' => [600, 'normal'], 'eb-garamond-latin-600-italic' => [600, 'italic'], 'eb-garamond-latin-700-normal' => [700, 'normal']],
        'Lora' => ['lora-latin-400-normal' => [400, 'normal'], 'lora-latin-400-italic' => [400, 'italic'], 'lora-latin-700-normal' => [700, 'normal'], 'lora-latin-700-italic' => [700, 'italic']],
        'Playfair Display' => ['playfair-display-latin-400-normal' => [400, 'normal'], 'playfair-display-latin-400-italic' => [400, 'italic'], 'playfair-display-latin-700-normal' => [700, 'normal'], 'playfair-display-latin-900-normal' => [900, 'normal']],
        'Montserrat' => ['montserrat-latin-400-normal' => [400, 'normal'], 'montserrat-latin-600-normal' => [600, 'normal'], 'montserrat-latin-800-normal' => [800, 'normal']],
        'Cinzel' => ['cinzel-latin-400-normal' => [400, 'normal'], 'cinzel-latin-700-normal' => [700, 'normal']],
    ];

    public static function css(array $familias): string
    {
        $css = '';
        foreach ($familias as $f) {
            foreach (self::FAMILIAS[$f] ?? [] as $archivo => [$peso, $estilo]) {
                $ruta = resource_path('fonts/libros/'.$archivo.'.woff2');
                if (!is_file($ruta)) continue;
                $css .= "@font-face{font-family:'{$f}';font-weight:{$peso};font-style:{$estilo};font-display:block;src:url(data:font/woff2;base64,".base64_encode(file_get_contents($ruta)).") format('woff2')}\n";
            }
        }

        return $css;
    }

    public static function delLibro(string $tipografia): string
    {
        return ['garamond' => 'EB Garamond', 'lora' => 'Lora', 'playfair' => 'Playfair Display'][$tipografia] ?? 'EB Garamond';
    }
}
