<!DOCTYPE html><html><head><meta charset="utf-8">
@php $p = $perfil ?? \App\Models\Reciclaje\PerfilNegocio::actual(); $azul = optional($p)->color_primario ?: '#0B3C74'; @endphp
<style>
body{font-family:sans-serif;color:#111;font-size:11px}h1{color:{{ $azul }};font-size:17px;margin:0}h2{color:{{ $azul }};font-size:12px;margin:14px 0 5px}.sub{color:#555;font-size:10px;margin-top:3px}.rule{border-bottom:2px solid {{ $azul }};margin:8px 0 12px}table{width:100%;border-collapse:collapse;margin-top:6px}th{background:#eef3fb;color:{{ $azul }};text-align:left;padding:6px;border:1px solid #cfe0f3;font-size:9px}td{padding:6px;border:1px solid #e5e5e5;font-size:10px}.der{text-align:right}.centro{text-align:center}.tot{font-weight:bold;background:#f7f9fc}.entrada{color:#087b50}.gasto{color:#9a5a00}
</style></head><body>
@include('reciclaje.pdf._cabecera_reporte')
<h1>Historial de Pintura — {{ $pintura->nombre }}</h1>
<div class="sub">{{ $pintura->codigo ? 'Código: '.$pintura->codigo.' · ' : '' }}Período: {{ \Illuminate\Support\Carbon::parse($desde)->format('d/m/Y') }} al {{ \Illuminate\Support\Carbon::parse($hasta)->format('d/m/Y') }} · Filtro: {{ $tipoHistorial === 'todos' ? 'entradas y gastos' : $tipoHistorial }} · {{ $p->nombre ?? 'REI' }}</div>
<div class="rule"></div>
<div>Disponible actual: <b>{{ rtrim(rtrim(number_format($pintura->disponible(),2),'0'),'.') }} cubetas</b> · Total acumulado: <b>{{ rtrim(rtrim(number_format($pintura->cubetas_total,2),'0'),'.') }}</b> · Gastado histórico: <b>{{ rtrim(rtrim(number_format($pintura->gastado(),2),'0'),'.') }}</b></div>

@if($tipoHistorial !== 'gasto')
<h2>ENTRADAS</h2>
<table><tr><th>Fecha</th><th class="der">Cubetas</th><th>Descripción / procedencia</th><th>Responsable</th></tr>
@php $te=0; @endphp
@forelse($entradas as $en)@php $te += (float)$en->cubetas; @endphp<tr><td>{{ optional($en->fecha)->format('d/m/Y') }}</td><td class="der entrada">+{{ rtrim(rtrim(number_format($en->cubetas,2),'0'),'.') }}</td><td>{{ $en->descripcion ?? '—' }}</td><td>{{ $en->responsable ?? '—' }}</td></tr>@empty<tr><td colspan="4" class="centro" style="color:#888">Sin entradas en el período.</td></tr>@endforelse
@if($entradas->count())<tr class="tot"><td>TOTAL ENTRADAS</td><td class="der">{{ rtrim(rtrim(number_format($te,2),'0'),'.') }}</td><td colspan="2"></td></tr>@endif</table>
@endif

@if($tipoHistorial !== 'entrada')
<h2>GASTOS / SALIDAS</h2>
<table><tr><th>Fecha</th><th class="der">Cubetas</th><th class="der">Gal. pintura</th><th class="der">Gal. thinner</th><th class="der">Pintados</th><th>Color</th><th>Responsable</th></tr>
@php $tg=0;$tp=0;$tt=0;$tpi=0; @endphp
@forelse($gastos as $g)@php $tg+=(float)$g->cubetas;$tp+=(float)$g->galones_pintura;$tt+=(float)$g->galones_thinner;$tpi+=(int)$g->estanones_pintados; @endphp<tr><td>{{ optional($g->fecha)->format('d/m/Y') }}</td><td class="der gasto">-{{ rtrim(rtrim(number_format($g->cubetas,2),'0'),'.') }}</td><td class="der">{{ $g->galones_pintura !== null ? rtrim(rtrim(number_format($g->galones_pintura,2),'0'),'.') : '—' }}</td><td class="der">{{ $g->galones_thinner !== null ? rtrim(rtrim(number_format($g->galones_thinner,2),'0'),'.') : '—' }}</td><td class="der">{{ $g->estanones_pintados ?? '—' }}</td><td>{{ $g->color ?? '—' }}</td><td>{{ $g->responsable ?? '—' }}</td></tr>@empty<tr><td colspan="7" class="centro" style="color:#888">Sin gastos en el período.</td></tr>@endforelse
@if($gastos->count())<tr class="tot"><td>TOTALES</td><td class="der">{{ rtrim(rtrim(number_format($tg,2),'0'),'.') }}</td><td class="der">{{ rtrim(rtrim(number_format($tp,2),'0'),'.') }}</td><td class="der">{{ rtrim(rtrim(number_format($tt,2),'0'),'.') }}</td><td class="der">{{ $tpi }}</td><td colspan="2"></td></tr>@endif</table>
@endif
</body></html>
