<?php

namespace App\Services\Reciclaje;

use App\Models\Reciclaje\PerfilNegocio;
use App\Services\Nodo;

/** Excel profesional de reciclaje (ExcelJS): marca de la recicladora, tablas con filtros, totales y listo para imprimir. */
class Excel
{
    /**
     * @param  array<int, array{nombre:string, nota?:string, columnas:array, filas:array, totales?:bool, resaltar?:array}>  $hojas
     */
    public function descargar(string $titulo, ?string $periodo, array $hojas, string $archivo)
    {
        $perfil = PerfilNegocio::actual();
        $datos = [
            'negocio' => (string) ($perfil->nombre ?: 'Recicladora'), 'titulo' => $titulo, 'periodo' => $periodo,
            'generado' => now()->format('d/m/Y H:i'), 'color' => $perfil->color_primario ?: '#0B3C74', 'color2' => $perfil->color_secundario ?: '#C9971F',
            'hojas' => $hojas,
        ];
        $salida = tempnam(sys_get_temp_dir(), 'recxls').'.xlsx';
        try {
            Nodo::correr(resource_path('reports/reciclaje-excel.cjs'), [$salida], 120, json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR));
            $contenido = (string) file_get_contents($salida);
        } finally {
            @unlink($salida);
        }

        return response($contenido, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.preg_replace('/[^A-Za-z0-9._-]+/', '-', $archivo).'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
