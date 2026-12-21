<?php

namespace App\Services\Exportar;

use App\Models\Configuracion;
use App\Models\Cyber;
use App\Services\Nodo;
use App\Services\Reciclaje\Pdf;
use App\Support\Archivos;

/**
 * Exportaciones de cualquier módulo con la marca del negocio:
 *  - Excel (ExcelJS): encabezado con el nombre, tablas con filtros, totales y listo para imprimir.
 *  - PDF (Chromium): diseño «pro» (x-pdf.pro) con «Página X de Y» en cada hoja.
 */
class Exportar
{
    /** Nombre, logo y colores del negocio (o de MiCV para el administrador). */
    public static function marca(?Cyber $c): array
    {
        $cfg = Configuracion::actual();

        // Colores del negocio (Mi marca) o, si no tiene, los de MiCV: azul y dorado. El verde es solo de reciclaje.
        $p = self::hex($c?->color_primario) ?? '#0B3C74';
        $s = self::hex($c?->color_secundario) ?? '#C9971F';

        return [
            'nombre' => (string) ($c?->nombre ?: ($cfg->nombre_negocio ?: config('app.name', 'Mi CV'))),
            'logo' => $c ? Archivos::dataUri($c->logo) : null,
            'color' => $p, 'color2' => $s,
            'colores' => ['principal' => $p, 'acento' => $s, 'secundario' => $s, 'oscuro' => self::mezclar($p, '#000000', .45),
                'claro' => self::mezclar($p, '#FFFFFF', .93), 'resalte' => self::mezclar($s, '#FFFFFF', .35)],
        ];
    }

    private static function hex(?string $c): ?string
    {
        return $c && preg_match('/^#[0-9a-f]{6}$/i', $c) ? strtoupper($c) : null;
    }

    /** Mezcla dos colores (#RRGGBB): $t = cuánto del segundo. */
    public static function mezclar(string $a, string $b, float $t): string
    {
        $x = sscanf($a, '#%02x%02x%02x');
        $y = sscanf($b, '#%02x%02x%02x');

        return sprintf('#%02X%02X%02X', ...array_map(fn ($i) => (int) round($x[$i] + ($y[$i] - $x[$i]) * $t), [0, 1, 2]));
    }

    /**
     * @param  array<int, array{nombre:string, nota?:string, columnas:array, filas:array, totales?:bool, resaltar?:array}>  $hojas
     *         columnas: [{nombre, ancho?, tipo?: fecha|entero|decimal|peso|texto, total?: bool, ajustar?: bool, centrar?: bool}]
     */
    public static function excel(?Cyber $c, string $titulo, ?string $periodo, array $hojas, string $archivo)
    {
        $m = self::marca($c);
        $datos = ['negocio' => $m['nombre'], 'titulo' => $titulo, 'periodo' => $periodo, 'generado' => now()->format('d/m/Y H:i'),
            'color' => $m['color'], 'color2' => $m['color2'], 'hojas' => $hojas];
        $salida = tempnam(sys_get_temp_dir(), 'micvxls').'.xlsx';
        try {
            Nodo::correr(resource_path('reports/reciclaje-excel.cjs'), [$salida], 120, json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR));
            $contenido = (string) file_get_contents($salida);
        } finally {
            @unlink($salida);
        }

        return response($contenido, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.self::archivo($archivo, 'xlsx').'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** PDF a partir de una vista que usa <x-pdf.pro>. La vista recibe $marca. */
    public static function pdf(?Cyber $c, string $vista, array $datos, string $archivo, string $pie)
    {
        $marca = self::marca($c);
        $html = view($vista, $datos + ['marca' => $marca])->render();

        return app(Pdf::class)->respuesta($html, self::archivo($archivo, 'pdf'), Pdf::pro($pie, now()->format('d/m/Y'), mb_strtoupper($marca['nombre']), [$marca['color'], $marca['color2'], $marca['colores']['oscuro']]));
    }

    private static function archivo(string $nombre, string $ext): string
    {
        $n = preg_replace('/[^A-Za-z0-9._-]+/', '-', preg_replace('/\.(xlsx|pdf)$/i', '', $nombre)) ?: 'archivo';

        return trim($n, '-').'.'.$ext;
    }
}
