<?php
namespace App\Services\Pos;
use App\Services\Nodo;

/** Chromium genera en memoria un A4 o un rollo con la altura real del voucher. */
class DocumentoPdf
{
    public function generar(string $html,string $formato='a4',int $ancho=80,string $orientacion='portrait'):string
    {
        abort_unless(in_array($formato,['a4','voucher'],true)&&in_array($ancho,[58,80],true)&&in_array($orientacion,['portrait','landscape'],true),422);
        $cfg=config('micv.pdf');
        $pdf=Nodo::correr(resource_path('reports/pos-documento.cjs'),[],max(15,(int)$cfg['timeout'])+10,json_encode([
            'html'=>$html,'formato'=>$formato,'ancho'=>$ancho,'orientacion'=>$orientacion,'chrome'=>$cfg['chrome_path']?:null,'no_sandbox'=>(bool)$cfg['no_sandbox'],'timeout'=>max(10,(int)$cfg['timeout'])*1000,
        ],JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE));
        if(!str_starts_with($pdf,'%PDF-'))throw new \RuntimeException('No se pudo generar el documento PDF.');
        return $pdf;
    }
}
