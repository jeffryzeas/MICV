<?php
namespace App\Services\Pos;

use App\Models\Pos\{PosConfig,PosVenta};
use App\Support\Archivos;
use Picqer\Barcode\BarcodeGeneratorSVG;

/** Presentación de los importes guardados; nunca recalcula ni modifica una venta. */
class Comprobantes
{
    public static function referencia(PosVenta $venta):string
    {
        return 'PV'.str_pad((string)$venta->id,10,'0',STR_PAD_LEFT);
    }
    public function datos(PosVenta $venta,PosConfig $cfg,string $modo='pantalla'):array
    {
        $venta->loadMissing('items','pagos','usuario','cliente','cyber','caja');
        $referencia=self::referencia($venta);$g=new BarcodeGeneratorSVG;
        $svg=$g->getBarcode($referencia,$g::TYPE_CODE_128,1,36);
        $svg=preg_replace('/^.*?(?=<svg)/s','',$svg);
        if(preg_match('/<svg[^>]*width="([0-9.]+)"[^>]*height="([0-9.]+)"/',$svg,$m))$svg=preg_replace('/<svg\b/','<svg viewBox="0 0 '.$m[1].' '.$m[2].'"',$svg,1);
        $impuestos=$venta->items->groupBy(fn($i)=>number_format((float)$i->impuesto_tasa,2,'.',''))->map(fn($items,$tasa)=>[
            'tasa'=>(float)$tasa,'base'=>round($items->sum(fn($i)=>(float)$i->total-(float)$i->impuesto),2),'impuesto'=>round($items->sum('impuesto'),2),
        ])->values()->all();
        return ['v'=>$venta,'cfg'=>$cfg,'logo'=>Archivos::dataUri($venta->cyber->logo),'modo'=>$modo,'referencia'=>$referencia,'barras'=>$svg,'impuestos'=>$impuestos,'base'=>round((float)$venta->total-(float)$venta->impuesto,2)];
    }
    public function html(PosVenta $venta,PosConfig $cfg,string $modo='pantalla',string $formato='voucher'):string
    {
        return view($formato==='a4'?'pos.factura':'pos.tiquete',$this->datos($venta,$cfg,$modo))->render();
    }
}
