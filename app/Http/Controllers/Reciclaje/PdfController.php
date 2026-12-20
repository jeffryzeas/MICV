<?php

namespace App\Http\Controllers\Reciclaje;

use App\Http\Controllers\Controller;
use App\Models\Reciclaje\Certificado;
use App\Models\Reciclaje\Despacho;
use App\Models\Reciclaje\Etiqueta;
use App\Models\Reciclaje\OrdenTrabajo;
use App\Services\Reciclaje\Pdf;

/**
 * PDF de Orden de trabajo, Despacho, Certificado y Etiqueta.
 * Antes: captura de pantalla (html2canvas) convertida a imagen. Ahora: Chromium en el servidor
 * con el mismo diseño Carta, texto real y nítido.
 */
class PdfController extends Controller
{
    /** Diseño de hoja Carta exacta (816 × 1056 px = 8.5 × 11 in). */
    private const CARTA = '@page{size:8.5in 11in;margin:0}';

    public function orden(OrdenTrabajo $orden, Pdf $pdf)
    {
        $orden->load('despachos', 'certificados', 'etiquetas');
        $html = Pdf::documento(view('reciclaje.ordenes._pdf_documento', compact('orden'))->render(),
            self::CARTA.'.rei-orden-page{break-after:page;page-break-after:always}.rei-orden-page:last-child{break-after:auto;page-break-after:auto}', 'Orden '.$orden->numero);

        return $pdf->respuesta($html, 'OT-'.$orden->numero.'.pdf', ['css_page' => true]);
    }

    public function despacho(Despacho $despacho, Pdf $pdf)
    {
        $despacho->load('ordenTrabajo.certificados');
        $html = Pdf::documento(view('reciclaje.despachos._pdf_documento', compact('despacho'))->render(), self::CARTA, 'Despacho '.$despacho->numero);

        return $pdf->respuesta($html, 'Despacho-'.$despacho->numero.'.pdf', ['css_page' => true]);
    }

    public function certificado(Certificado $certificado, Pdf $pdf)
    {
        $certificado->load('ordenTrabajo');
        $html = Pdf::documento(view('reciclaje.certificados._pdf_documento', compact('certificado'))->render(), self::CARTA, 'Certificado '.$certificado->consecutivo);

        return $pdf->respuesta($html, 'Certificado-'.$certificado->consecutivo.'.pdf', ['css_page' => true]);
    }

    /** Etiqueta autoadhesiva de 90 × 90 mm. */
    public function etiqueta(Etiqueta $etiqueta, Pdf $pdf)
    {
        $etiqueta->load('ordenTrabajo');
        $html = Pdf::documento(view('reciclaje.pdf.etiqueta', compact('etiqueta'))->render(), '@page{size:90mm 90mm;margin:5mm}', 'Etiqueta');

        return $pdf->respuesta($html, 'Etiqueta-'.$etiqueta->numero_lote.'.pdf', ['formato' => 'medida', 'ancho_mm' => 90, 'alto_mm' => 90, 'css_page' => true]);
    }
}
