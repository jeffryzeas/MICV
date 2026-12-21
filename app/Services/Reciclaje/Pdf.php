<?php

namespace App\Services\Reciclaje;

use App\Services\Nodo;

/**
 * PDF de reciclaje con Chromium: texto real (se puede seleccionar y buscar), nítido al imprimir,
 * hecho en el servidor. Reemplaza las capturas (html2canvas) y mPDF del sistema REI.
 */
class Pdf
{
    /**
     * @param  string  $html  documento completo
     * @param  array{formato?:string,orientacion?:string,pie?:string,pro?:array{izq?:string,centro?:string,der?:string},margen?:array,css_page?:bool}  $o
     */
    public function generar(string $html, array $o = []): string
    {
        $cfg = config('micv.pdf');
        $pdf = Nodo::correr(resource_path('reports/reciclaje-pdf.cjs'), [], max(20, (int) $cfg['timeout']) + 15, json_encode([
            'html' => $html,
            'formato' => $o['formato'] ?? 'letter',
            'orientacion' => $o['orientacion'] ?? 'portrait',
            'pie' => $o['pie'] ?? null,
            'pro' => $o['pro'] ?? null,
            'margen' => $o['margen'] ?? null,
            'css_page' => $o['css_page'] ?? false,
            'ancho_mm' => (int) ($o['ancho_mm'] ?? 0),
            'alto_mm' => (int) ($o['alto_mm'] ?? 0),
            'chrome' => $cfg['chrome_path'] ?: null,
            'no_sandbox' => (bool) $cfg['no_sandbox'],
            'timeout' => max(10, (int) $cfg['timeout']) * 1000,
        ], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
        if (!str_starts_with($pdf, '%PDF-')) {
            throw new \RuntimeException('No se pudo generar el PDF.');
        }

        return $pdf;
    }

    /** Respuesta para ver/descargar el PDF. */
    public function respuesta(string $html, string $nombre, array $o = [], bool $descargar = false)
    {
        $pdf = $this->generar($html, $o);
        $nombre = preg_replace('/[^A-Za-z0-9._-]+/', '-', $nombre) ?: 'documento.pdf';

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($descargar ? 'attachment' : 'inline').'; filename="'.$nombre.'"',
            'Content-Length' => (string) strlen($pdf),
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Opciones del diseño «pro» (franja de colores + pie con página X de Y). */
    /** @param  array{0:string,1:string,2:string}|null  $colores  franja de arriba y pie (por defecto, el verde de reciclaje) */
    public static function pro(string $izq, string $der = '', ?string $centro = null, ?array $colores = null): array
    {
        return ['formato' => 'letter', 'orientacion' => 'portrait', 'pro' => array_filter(['izq' => $izq, 'der' => $der, 'centro' => $centro, 'colores' => $colores], fn ($v) => $v !== null)];
    }

    /** Envuelve HTML suelto (o páginas) en un documento para imprimir. */
    public static function documento(string $cuerpo, string $css = '', string $titulo = 'Documento'): string
    {
        return '<!doctype html><html lang="es"><head><meta charset="utf-8"><title>'.e($titulo).'</title>'
            .'<style>html,body{margin:0;padding:0;background:#fff;-webkit-print-color-adjust:exact;print-color-adjust:exact}'
            .'body{font-family:"DejaVu Sans","Segoe UI",Arial,sans-serif}.rec-salto{page-break-after:always;break-after:page}'.$css.'</style></head><body>'
            .$cuerpo.'</body></html>';
    }
}
