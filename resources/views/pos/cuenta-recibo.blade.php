@php
    $ancho = (int) ($cfg->ancho_tiquete ?: 80); $util = $ancho === 58 ? 48 : 72;
    $f = fn ($n) => $cfg->dinero($n);
    $nombre = $cfg->nombre_comercial ?: $cyberPos->nombre;
    $saldo = (float) $m->saldo;
@endphp
<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Recibo {{ $m->numero }}</title>
@include('pos._tiquete-estilo')
<header class="c cabecera"><div class="nom texto">{{ $nombre }}</div>
@if($cfg->id_fiscal)<p>{{ $cfg->id_fiscal_tipo ?: 'ID' }}: {{ $cfg->id_fiscal }}</p>@endif
@if($cfg->telefono)<p class="peq">Tel. {{ $cfg->telefono }}</p>@endif
<hr><p class="rotulo">RECIBO DE ABONO</p><p class="b">{{ $m->numero }}</p></header>
<table class="metadatos">
<tr><td>Fecha</td><td>{{ $m->created_at->format('d/m/Y') }}<br>{{ $m->created_at->format('h:i:s A') }}</td></tr>
<tr><td>Cliente</td><td>{{ $m->cuenta->cliente?->nombreCompleto() }}</td></tr>
@if($m->cuenta->cliente?->numero_documento)<tr><td>Documento</td><td>{{ $m->cuenta->cliente->documentoFormateado() }}</td></tr>@endif
<tr><td>Recibió</td><td>{{ $m->usuario?->name ?? '—' }}</td></tr>
</table>
<hr class="doble">
<table>
<tr><td>Saldo anterior</td><td class="r">{{ $f($saldo - (float) $m->monto) }}</td></tr>
<tr class="total"><td>ABONO</td><td class="r">{{ $f(-(float) $m->monto) }}</td></tr>
<tr><td class="texto">{{ $cfg->nombreMetodo((string) $m->metodo) }}</td><td class="r">{{ $m->referencia ?: '' }}</td></tr>
<tr><td class="b">{{ $saldo < 0 ? 'SALDO A FAVOR' : 'SALDO PENDIENTE' }}</td><td class="r b">{{ $f(abs($saldo)) }}</td></tr>
</table>
@if($m->notas)<hr><p class="peq texto">{{ $m->notas }}</p>@endif
<hr><p class="c peq separacion">Gracias por su pago.</p>
</article><script>window.tarjetaLista=true;@if($modo==='imprimir')window.addEventListener('load',()=>setTimeout(()=>window.print(),200));@endif</script></body></html>
