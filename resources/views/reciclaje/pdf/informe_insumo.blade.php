<!DOCTYPE html><html><head><meta charset="utf-8">
@php $p = $perfil ?? \App\Models\Reciclaje\PerfilNegocio::actual(); $azul = optional($p)->color_primario ?: '#0B3C74'; @endphp
<style>
body{font-family:sans-serif;color:#111;font-size:11px}h1{color:{{ $azul }};font-size:17px;margin:0}.sub{color:#555;font-size:10px;margin-top:3px}.rule{border-bottom:2px solid {{ $azul }};margin:8px 0 12px}table{width:100%;border-collapse:collapse;margin-top:8px}th{background:#eef3fb;color:{{ $azul }};text-align:left;padding:6px;border:1px solid #cfe0f3;font-size:9px}td{padding:6px;border:1px solid #e5e5e5;font-size:10px}.der{text-align:right}.centro{text-align:center}.tot{font-weight:bold;background:#f7f9fc}.entrada{color:#087b50}.salida{color:#9a5a00}
</style></head><body>
@include('reciclaje.pdf._cabecera_reporte')
<h1>Historial de Insumo — {{ $insumo->nombre }}</h1>
<div class="sub">{{ $insumo->codigo ? 'Código: '.$insumo->codigo.' · ' : '' }}Período: {{ \Illuminate\Support\Carbon::parse($desde)->format('d/m/Y') }} al {{ \Illuminate\Support\Carbon::parse($hasta)->format('d/m/Y') }} · Filtro: {{ $tipoHistorial === 'todos' ? 'entradas y salidas' : $tipoHistorial }} · {{ $p->nombre ?? 'REI' }}</div>
<div class="rule"></div>
<div style="margin-bottom:8px">Stock actual: <b>{{ rtrim(rtrim(number_format($insumo->stock(),2),'0'),'.') }} {{ $insumo->unidad }}</b></div>
<table>
<tr><th>Fecha</th><th>Tipo</th><th class="der">Cantidad</th><th>Responsable</th><th>Nota</th></tr>
@php $entradas=0;$salidas=0; @endphp
@forelse($movimientos as $m)
@php if($m->tipo==='entrada') $entradas += (float)$m->cantidad; else $salidas += (float)$m->cantidad; @endphp
<tr><td>{{ optional($m->fecha)->format('d/m/Y') }}</td><td class="{{ $m->tipo==='entrada' ? 'entrada' : 'salida' }}">{{ ucfirst($m->tipo) }}</td><td class="der">{{ rtrim(rtrim(number_format($m->cantidad,2),'0'),'.') }}</td><td>{{ $m->responsable ?? '—' }}</td><td>{{ $m->nota ?? '—' }}</td></tr>
@empty<tr><td colspan="5" class="centro" style="color:#888">Sin movimientos en el período seleccionado.</td></tr>@endforelse
@if($movimientos->count())<tr class="tot"><td colspan="2">TOTALES DEL PERÍODO</td><td class="der">Entradas: {{ rtrim(rtrim(number_format($entradas,2),'0'),'.') }} / Salidas: {{ rtrim(rtrim(number_format($salidas,2),'0'),'.') }}</td><td colspan="2"></td></tr>@endif
</table>
</body></html>
