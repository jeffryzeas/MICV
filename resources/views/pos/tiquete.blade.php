@php
 $ancho=(int)($cfg->ancho_tiquete?:80);$util=$ancho===58?48:72;
 $f=fn($n)=>$cfg->dinero($n);$cant=fn($n)=>rtrim(rtrim(number_format((float)$n,2,'.',''),'0'),'.');
 $nombre=$cfg->nombre_comercial?:$v->cyber->nombre;
@endphp
<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Voucher {{ $v->numero }}</title>
<style>
@page{size:{{ $ancho }}mm auto;margin:0}*{box-sizing:border-box;margin:0;padding:0}html,body{background:{{ $modo==='pantalla'?'#e5e7eb':'#fff' }}}body{font:{{ $ancho===58?'10.5':'12' }}px/1.4 'Courier New',monospace;color:#000;-webkit-print-color-adjust:exact;print-color-adjust:exact}.tiq{width:{{ $util }}mm;max-width:100%;background:#fff;margin:{{ $modo==='pantalla'?'16px auto':'0 auto' }};padding:3mm 0;{{ $modo==='pantalla'?'box-shadow:0 3px 18px #0002;':'' }}.c{text-align:center}.r{text-align:right;white-space:nowrap}.b{font-weight:700}.peq{font-size:.86em}.nom{font:700 1.35em/1.25 Arial,sans-serif;margin-bottom:1mm}.logo{max-width:25mm;max-height:17mm;display:block;margin:0 auto 2mm;filter:grayscale(1)}.texto{overflow-wrap:anywhere}hr{border:0;border-top:1px dashed #000;margin:2mm 0}.doble{border-top:2px solid #000}.rotulo{font-weight:700;letter-spacing:.07em;margin:1mm 0}.anulada{border:2px solid #000;padding:1mm;font-size:1.4em;letter-spacing:.1em;font-weight:700;margin:2mm 0}table{width:100%;border-collapse:collapse}td,th{vertical-align:top;padding:.4mm 0}th{font-size:.83em;text-align:left;border-bottom:1px solid #000}.item td{padding-top:1.5mm;overflow-wrap:anywhere}.total td{font-size:1.45em;font-weight:700;padding:1mm 0}.codigo{width:48mm;max-width:100%;padding:2mm 4mm 1mm;margin:0 auto;background:#fff}.codigo svg{display:block;width:100%;height:11mm}.referencia{font:10px monospace;letter-spacing:.04em}.separacion{margin-top:1.5mm}.metadatos td:first-child{width:30%}.metadatos td:last-child{text-align:right;overflow-wrap:anywhere}.cabecera{font-size:.95em}.importe{width:26%;text-align:right;white-space:nowrap}@media print{html,body{background:white}.tiq{margin:0 auto;padding:2mm 0;box-shadow:none}}
</style></head><body><article class="tiq">
<header class="c cabecera">@if($logo)<img class="logo" src="{{ $logo }}" alt="">@endif<div class="nom texto">{{ $nombre }}</div>
@if($cfg->razon_social&&$cfg->razon_social!==$nombre)<p class="texto">{{ $cfg->razon_social }}</p>@endif
@if($cfg->id_fiscal)<p>{{ $cfg->id_fiscal_tipo?:'ID' }}: {{ $cfg->id_fiscal }}</p>@endif
@if($cfg->direccion)<p class="peq texto">{{ $cfg->direccion }}</p>@endif
@if($cfg->telefono)<p class="peq">Tel. {{ $cfg->telefono }}</p>@endif
@if($cfg->correo)<p class="peq texto">{{ $cfg->correo }}</p>@endif
<hr><p class="rotulo">COMPROBANTE DE VENTA</p><p class="b">{{ $v->numero }}</p></header>
@if($v->estado==='anulada')<p class="anulada c">ANULADA</p>@endif
<table class="metadatos"><tr><td>Fecha</td><td>{{ $v->created_at->format('d/m/Y') }}<br>{{ $v->created_at->format('h:i:s A') }}</td></tr><tr><td>Caja</td><td>{{ $v->caja_id }} · {{ $v->usuario?->name??'—' }}</td></tr><tr><td>Cliente</td><td>{{ $v->nombreCliente() }}</td></tr>@if($v->cliente?->numero_documento)<tr><td>Documento</td><td>{{ $v->cliente->documentoFormateado() }}</td></tr>@endif</table>
<hr><table class="detalle"><thead><tr><th>DESCRIPCIÓN / CANT. × PRECIO</th><th class="r">IMPORTE</th></tr></thead><tbody>
@foreach($v->items as $it)<tr class="item"><td colspan="2">{{ $it->descripcion }}</td></tr><tr><td class="peq">{{ $cant($it->cantidad) }} × {{ $f($it->precio) }} @if((float)$it->descuento>0)<br>Desc. −{{ $f($it->descuento) }}@endif <span>{{ (float)$it->impuesto_tasa===0?'EX':$cant($it->impuesto_tasa).'%' }}</span></td><td class="importe b">{{ $f($it->total) }}</td></tr>@endforeach
</tbody></table><hr class="doble">
<table><tr><td>Subtotal neto</td><td class="r">{{ $f($base) }}</td></tr>@if((float) $v->impuesto > 0)<tr><td>{{ $cfg->impuesto_nombre?:'Impuestos' }}</td><td class="r">{{ $f($v->impuesto) }}</td></tr>@endif<tr class="total"><td>TOTAL</td><td class="r">{{ $f($v->total) }}</td></tr></table>
@if((float)$v->descuento>0)<p class="peq">Descuentos aplicados en los artículos: {{ $f($v->descuento) }}.</p>@endif
<hr><table>@foreach($v->pagos as $p)<tr><td class="texto">{{ $cfg->nombreMetodo($p->metodo) }}</td><td class="r">{{ $f($p->monto) }}</td></tr>@if($p->referencia)<tr><td colspan="2" class="peq texto">Ref.: {{ $p->referencia }}</td></tr>@endif @if($p->moneda === 'USD')<tr><td colspan="2" class="peq texto">Recibido {{ \App\Models\Pos\PosConfig::dolares($p->monto_moneda) }} × T.C. {{ $cfg->tasaTxt((float) $p->tasa) }}</td></tr>@endif @endforeach<tr><td class="b">CAMBIO{{ $v->tasa_usd ? ' ('.$cfg->moneda.')' : '' }}</td><td class="r b">{{ $f($v->cambio) }}</td></tr></table>
@if($v->tasa_usd)<p class="peq texto">Compra de dólares a T.C. {{ $cfg->tasaTxt((float) $v->tasa_usd) }} por US$1. Total equivalente: {{ \App\Models\Pos\PosConfig::dolares((float) $v->total / (float) $v->tasa_usd) }}. El cambio se entrega en {{ $cfg->moneda }}.</p>@endif
@if((float) $v->impuesto > 0)<hr><table class="peq"><thead><tr><th>IMPUESTO</th><th class="r">BASE</th><th class="r">MONTO</th></tr></thead><tbody>@foreach($impuestos as $t)<tr><td>{{ $t['tasa']===0.0?'EXENTO':$cant($t['tasa']).'%' }}</td><td class="r">{{ $f($t['base']) }}</td><td class="r">{{ $f($t['impuesto']) }}</td></tr>@endforeach</tbody></table>@endif
<p class="peq separacion">{{ $v->items->count() }} líneas de artículos · {{ $cfg->moneda }}</p>
@if($v->notas)<hr><p class="peq texto">{{ $v->notas }}</p>@endif
<hr><div class="codigo" role="img" aria-label="Código de barras {{ $referencia }}">{!! $barras !!}</div><p class="c referencia">{{ $referencia }}</p><p class="c peq separacion">Conserve este comprobante.</p>
<p class="c b separacion texto">{{ $cfg->pie_tiquete?:'Gracias por su compra' }}</p>@if($cfg->aviso_fiscal)<p class="c peq separacion texto">{{ $cfg->aviso_fiscal }}</p>@endif
</article><script>window.tarjetaLista=true;@if($modo==='imprimir')window.addEventListener('load',()=>setTimeout(()=>window.print(),200));@endif</script></body></html>
