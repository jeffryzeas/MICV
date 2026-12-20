<!DOCTYPE html><html><head><meta charset="utf-8">
@php $p = $perfil ?? \App\Models\Reciclaje\PerfilNegocio::actual(); $azul = optional($p)->color_primario ?: '#0B3C74'; @endphp
<style>
body{font-family:sans-serif;color:#111;font-size:11px}h1{color:{{ $azul }};font-size:17px;margin:0}.sub{color:#555;font-size:10px;margin-top:3px}.rule{border-bottom:2px solid {{ $azul }};margin:8px 0 12px}.cards{width:100%;margin-bottom:10px}.card{border:1px solid #dfe7f0;padding:7px;background:#f7f9fc}.label{font-size:9px;color:#666;text-transform:uppercase}.value{font-size:14px;font-weight:bold;color:{{ $azul }}}table{width:100%;border-collapse:collapse;margin-top:8px}th{background:#eef3fb;color:{{ $azul }};text-align:left;padding:6px;border:1px solid #cfe0f3;font-size:9px}td{padding:6px;border:1px solid #e5e5e5;font-size:10px}.der{text-align:right}.centro{text-align:center}.tot{font-weight:bold;background:#f7f9fc}
</style></head><body>
@include('reciclaje.pdf._cabecera_reporte')
<h1>Historial de Solvente — {{ $solvente->nombre }}</h1>
<div class="sub">{{ $solvente->codigo ? 'Código: '.$solvente->codigo.' · ' : '' }}Período: {{ \Illuminate\Support\Carbon::parse($desde)->format('d/m/Y') }} al {{ \Illuminate\Support\Carbon::parse($hasta)->format('d/m/Y') }} · {{ $p->nombre ?? 'REI' }}</div>
<div class="rule"></div>
<table class="cards"><tr><td class="card"><div class="label">Total registrado</div><div class="value">{{ rtrim(rtrim(number_format($solvente->galones_total,2),'0'),'.') }} gal</div></td><td class="card"><div class="label">Consumido histórico</div><div class="value">{{ rtrim(rtrim(number_format($solvente->consumido(),2),'0'),'.') }} gal</div></td><td class="card"><div class="label">Disponible actual</div><div class="value">{{ rtrim(rtrim(number_format($solvente->disponible(),2),'0'),'.') }} gal</div></td><td class="card"><div class="label">Estado</div><div class="value">{{ ucfirst($solvente->estado) }}</div></td></tr></table>
<table>
<tr><th>Fecha</th><th>Persona</th><th class="der">Galones</th>@if($solvente->proposito==='lavar')<th class="der">Lavados</th><th class="der">Revisados</th><th class="der">Pendientes</th>@endif<th>Nota</th></tr>
@php $total=0; @endphp
@forelse($consumos as $c)
@php $total += (float)$c->galones; @endphp
<tr><td>{{ optional($c->fecha)->format('d/m/Y') }}</td><td>{{ $c->persona ?? '—' }}{{ $c->uso_vario ? ' (uso vario)' : '' }}</td><td class="der">{{ rtrim(rtrim(number_format($c->galones,2),'0'),'.') }}</td>@if($solvente->proposito==='lavar')<td class="der">{{ $c->estanones_lavados ?? '—' }}</td><td class="der">{{ $c->revisados ?? '—' }}</td><td class="der">{{ $c->pendientes ?? '—' }}</td>@endif<td>{{ $c->nota ?? '—' }}</td></tr>
@empty<tr><td colspan="{{ $solvente->proposito==='lavar' ? 7 : 4 }}" class="centro" style="color:#888">Sin movimientos en el período seleccionado.</td></tr>@endforelse
@if($consumos->count())<tr class="tot"><td colspan="2">TOTAL PERÍODO</td><td class="der">{{ rtrim(rtrim(number_format($total,2),'0'),'.') }} gal</td>@if($solvente->proposito==='lavar')<td colspan="4"></td>@else<td></td>@endif</tr>@endif
</table>
</body></html>
