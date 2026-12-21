@php
    $ancho = (int) ($cfg->ancho_tiquete ?: 80); $util = $ancho === 58 ? 48 : 72;
    $f = fn ($n) => $cfg->dinero($n); $cant = fn ($n) => rtrim(rtrim(number_format((float) $n, 3, '.', ''), '0'), '.');
    $nombre = $cfg->nombre_comercial ?: $d->venta->cyber->nombre;
@endphp
<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Nota de crédito {{ $d->numero }}</title>
@include('pos._tiquete-estilo')
<header class="c cabecera"><div class="nom texto">{{ $nombre }}</div>
@if($cfg->id_fiscal)<p>{{ $cfg->id_fiscal_tipo ?: 'ID' }}: {{ $cfg->id_fiscal }}</p>@endif
@if($cfg->telefono)<p class="peq">Tel. {{ $cfg->telefono }}</p>@endif
<hr><p class="rotulo">NOTA DE CRÉDITO · DEVOLUCIÓN</p><p class="b">{{ $d->numero }}</p></header>
<table class="metadatos">
<tr><td>Fecha</td><td>{{ $d->created_at->format('d/m/Y') }}<br>{{ $d->created_at->format('h:i:s A') }}</td></tr>
<tr><td>Venta</td><td>{{ $d->venta->numero }} · {{ $d->venta->created_at->format('d/m/Y') }}</td></tr>
<tr><td>Atendió</td><td>{{ $d->usuario?->name ?? '—' }}</td></tr>
<tr><td>Cliente</td><td>{{ $d->venta->nombreCliente() }}</td></tr>
</table>
<hr><table class="detalle"><thead><tr><th>ARTÍCULO DEVUELTO / CANT.</th><th class="r">IMPORTE</th></tr></thead><tbody>
@foreach($d->items as $it)<tr class="item"><td colspan="2">{{ $it->descripcion }}</td></tr><tr><td class="peq">{{ $cant($it->cantidad) }} × {{ $f($it->precio) }}{{ $it->repone ? '' : ' · no repone' }}</td><td class="importe b">{{ $f($it->total) }}</td></tr>@endforeach
</tbody></table><hr class="doble">
<table><tr><td>Subtotal</td><td class="r">{{ $f($d->subtotal) }}</td></tr>@if((float) $d->impuesto > 0)<tr><td>{{ $cfg->impuesto_nombre ?: 'Impuestos' }}</td><td class="r">{{ $f($d->impuesto) }}</td></tr>@endif<tr class="total"><td>TOTAL DEVUELTO</td><td class="r">{{ $f($d->total) }}</td></tr></table>
<hr><p class="peq texto"><b>Forma de reembolso:</b> {{ $d->formaReembolso($cfg) }}</p>
<p class="peq texto"><b>Motivo:</b> {{ $d->motivo }}</p>
<hr><p class="c peq separacion">Firma del cliente</p><p class="c separacion">______________________</p>
<p class="c peq separacion">Conserve este comprobante.</p>
</article><script>window.tarjetaLista=true;@if($modo==='imprimir')window.addEventListener('load',()=>setTimeout(()=>window.print(),200));@endif</script></body></html>
