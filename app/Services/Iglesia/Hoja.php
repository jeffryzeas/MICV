<?php

namespace App\Services\Iglesia;

use App\Services\Nodo;
use App\Services\Reciclaje\Pdf;
use App\Support\Archivos;
use App\Support\Iglesia;
use Illuminate\Support\Facades\Cache;

/** Hojas y PDF de la iglesia: tipografías incrustadas, QR y el mismo motor de Chromium de los demás documentos. */
class Hoja
{
    /** Tipografías por nombre corto: [familia, archivo, peso, estilo]. */
    private const FUENTES = [
        'sans' => [['IgSans', 'montserrat-latin-400-normal', 400], ['IgSans', 'montserrat-latin-600-normal', 600], ['IgSans', 'montserrat-latin-700-normal', 700], ['IgSans', 'montserrat-latin-800-normal', 800]],
        'serif' => [['IgSerif', 'libros/eb-garamond-latin-400-normal', 400], ['IgSerif', 'libros/eb-garamond-latin-400-italic', 400, 'italic'], ['IgSerif', 'libros/eb-garamond-latin-700-normal', 700]],
        'titulo' => [['IgTitulo', 'libros/cinzel-latin-400-normal', 400], ['IgTitulo', 'libros/cinzel-latin-700-normal', 700]],
        'playfair' => [['IgPlayfair', 'libros/playfair-display-latin-700-normal', 700], ['IgPlayfair', 'libros/playfair-display-latin-900-normal', 900], ['IgPlayfair', 'libros/playfair-display-latin-400-italic', 400, 'italic']],
        'firma' => [['IgFirma', 'iglesia/great-vibes-latin-400-normal', 400]],
        'anton' => [['IgAnton', 'iglesia/anton-latin-400-normal', 400]],
        'bebas' => [['IgBebas', 'iglesia/bebas-neue-latin-400-normal', 400]],
        'oswald' => [['IgOswald', 'iglesia/oswald-latin-500-normal', 500]],
        'mano' => [['IgMano', 'iglesia/dancing-script-latin-700-normal', 700]],
    ];

    public static function fuentes(string ...$cuales): string
    {
        $css = '';
        foreach ($cuales as $c) {
            foreach (self::FUENTES[$c] as $f) {
                $css .= "@font-face{font-family:'{$f[0]}';src:url(".Archivos::dataUriLocal(resource_path("fonts/{$f[1]}.woff2")).") format('woff2');font-weight:{$f[2]};font-style:".($f[3] ?? 'normal').';font-display:block}';
            }
        }

        return $css;
    }

    /** QR en SVG con el texto dado (se guarda: el mismo enlace da siempre el mismo dibujo). */
    public static function qr(string $texto): string
    {
        return Cache::remember('igl-qr:'.sha1($texto), now()->addDays(30), fn () => Nodo::correr(resource_path('reports/qr.cjs'), [$texto], 20));
    }

    /** Hoja con su propio tamaño (@page en el HTML). */
    public static function pdf(string $html, string $nombre, bool $descargar = false)
    {
        return app(Pdf::class)->respuesta($html, $nombre, ['css_page' => true], $descargar);
    }

    /** Informe de varias páginas con franja de color, pie y número de página. */
    public static function informe(string $vista, array $datos, string $nombre, string $izq, bool $horizontal = false)
    {
        $p = Iglesia::perfil();
        $col = $p->copia();
        $html = view('iglesia.pdf._informe', ['contenido' => view($vista, $datos + ['p' => $p])->render(), 'p' => $p, 'logo' => $p->logoData(), 'color' => self::hex($col['color']), 'color2' => self::hex($col['color2'], '#C9971F')])->render();
        $o = Pdf::pro($p->nombreIglesia(), 'Generado '.now()->format('d/m/Y'), $izq, [self::hex($col['color']), self::hex($col['color2'], '#C9971F'), self::hex($col['color'])]);
        $o['orientacion'] = $horizontal ? 'landscape' : 'portrait';

        return app(Pdf::class)->respuesta($html, $nombre, $o);
    }

    public static function hex(?string $c, string $defecto = '#0B3C74'): string
    {
        return preg_match('/^#[0-9A-Fa-f]{6}$/', (string) $c) ? $c : $defecto;
    }

    /** Excel con la marca de la iglesia. */
    public static function excel(string $titulo, ?string $periodo, array $hojas, string $archivo)
    {
        $p = Iglesia::perfil();
        $c = $p->copia();
        $salida = tempnam(sys_get_temp_dir(), 'iglxls').'.xlsx';
        try {
            Nodo::correr(resource_path('reports/reciclaje-excel.cjs'), [$salida], 120, json_encode(['negocio' => $p->nombreIglesia(), 'titulo' => $titulo, 'periodo' => $periodo,
                'generado' => now()->format('d/m/Y H:i'), 'color' => self::hex($c['color']), 'color2' => self::hex($c['color2'], '#C9971F'), 'hojas' => $hojas], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR));
            $contenido = (string) file_get_contents($salida);
        } finally {
            @unlink($salida);
            @unlink(substr($salida, 0, -5));
        }

        return response($contenido, 200, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.preg_replace('/[^A-Za-z0-9._-]+/', '-', $archivo).'"', 'Cache-Control' => 'private, no-store']);
    }

    public static function dinero($n, string $moneda): string
    {
        $s = collect(\App\Support\PosPaises::PAISES)->firstWhere(0, $moneda);

        return ($s[1] ?? $moneda).' '.number_format((float) $n, $s[2] ?? 2);
    }
}
