@php
    $p = $perfil ?? \App\Models\Reciclaje\PerfilNegocio::actual();
    $azul = $p->color_primario ?: '#0B3C74';
    $oro = $p->color_secundario ?: '#c9971f';
@endphp
<style>
    body{font-family:"DejaVu Sans",Arial,sans-serif;color:#111827;font-size:10px}
    .tit{font-size:19px;font-weight:bold;color:{{ $azul }};margin:4px 0 1px}
    .sub{font-size:10px;color:#64748b;margin-bottom:10px;text-transform:capitalize}
    .kpis{display:grid;grid-template-columns:repeat(4,1fr);gap:7px;margin:8px 0 12px}
    .kpi{border:1px solid #dfe6ef;border-left:4px solid {{ $azul }};border-radius:6px;padding:7px 9px}
    .kpi .k{font-size:7.5px;text-transform:uppercase;letter-spacing:.4px;color:#64748b}
    .kpi .v{font-size:16px;font-weight:bold;color:{{ $azul }};margin-top:2px}
    .kpi.oro{border-left-color:{{ $oro }}} .kpi.verde{border-left-color:#16a34a} .kpi.rojo{border-left-color:#dc2626}
    h2{font-size:11.5px;color:{{ $azul }};margin:14px 0 5px;border-bottom:1.5px solid {{ $oro }};padding-bottom:3px;break-after:avoid}
    table{width:100%;border-collapse:collapse}
    th{background:#f2f6fb;color:{{ $azul }};padding:5px;border:1px solid #d7e1ed;font-size:8.5px;text-align:left}
    td{padding:5px;border:1px solid #e5e7eb;font-size:9px}
    tr{break-inside:avoid}
    .r{text-align:right}.c{text-align:center}
    .chip{display:inline-block;background:#ecfdf5;color:#047857;border-radius:10px;padding:2px 8px;margin:2px 4px 2px 0;font-size:9px;font-weight:bold}
    .chip.nuevo{background:#eff6ff;color:#1d4ed8}.chip.fin{background:#fef3c7;color:#92400e}
    .alerta{background:#fef2f2;border:1px solid #fecaca;color:#991b1b;border-radius:6px;padding:6px 9px;margin:3px 0;font-size:9px}
    .cumple{background:#fdf4ff;border:1px solid #f5d0fe;color:#86198f;border-radius:6px;padding:7px 9px;font-size:10px;font-weight:bold}
    .vacio{color:#94a3b8;font-style:italic;text-align:center;padding:14px}
    .lema{text-align:center;color:{{ $azul }};font-style:italic;font-size:8.5px;margin-top:16px}
</style>
@include('reciclaje.pdf._cabecera_reporte')
<div class="tit">Resumen del día</div>
<div class="sub">{{ $d['fecha']->locale('es')->isoFormat('dddd D [de] MMMM [de] YYYY') }} · {{ $d['negocio'] }}</div>

<div class="kpis">
    @isset($d['boletas'])<div class="kpi"><div class="k">Boletas</div><div class="v">{{ $d['boletas']['total'] }}</div></div>@endisset
    @isset($d['despachos'])<div class="kpi oro"><div class="k">Despachos</div><div class="v">{{ $d['despachos']['total'] }}</div></div>@endisset
    @isset($d['pichingas'])<div class="kpi verde"><div class="k">Pichingas lavadas</div><div class="v">{{ $d['pichingas']['lavadas'] }}</div></div>
        <div class="kpi"><div class="k">Pichingas que salieron</div><div class="v">{{ $d['pichingas']['salidas'] }}</div></div>@endisset
    @isset($d['solventes'])<div class="kpi oro"><div class="k">Solvente usado</div><div class="v">{{ $n($d['solventes']['galones']) }} gal</div></div>
        <div class="kpi verde"><div class="k">Estañones lavados</div><div class="v">{{ $d['solventes']['lavados'] }}</div></div>@endisset
    @isset($d['pintura'])<div class="kpi"><div class="k">Pintura gastada</div><div class="v">{{ $n($d['pintura']['cubetas']) }} cub</div></div>@endisset
    @isset($d['desechos'])<div class="kpi rojo"><div class="k">Desechos</div><div class="v">{{ $n($d['desechos']['peso']) }} kg</div></div>@endisset
</div>

@if($d['cumpleanos'])
    <div class="cumple">🎂 Hoy cumple años: {{ implode(', ', $d['cumpleanos']) }}</div>
@endif

@if(!empty($d['pichingas']['tipos_nuevos']) || !empty($d['solventes']['nuevos']) || !empty($d['solventes']['terminados']))
    <h2>Novedades</h2>
    @foreach($d['pichingas']['tipos_nuevos'] ?? [] as $t)<span class="chip nuevo">Nuevo tipo de pichinga: {{ $t }}</span>@endforeach
    @foreach($d['solventes']['nuevos'] ?? [] as $t)<span class="chip nuevo">Solvente nuevo: {{ $t }}</span>@endforeach
    @foreach($d['solventes']['terminados'] ?? [] as $t)<span class="chip fin">Solvente terminado: {{ $t }}</span>@endforeach
@endif

@isset($d['boletas'])
    <h2>Boletas</h2>
    @if($d['boletas']['lista'])
        <table><tr><th>N.º</th><th>Nombre</th><th class="r">Envases recolectados</th><th class="r">Envases entregados</th></tr>
            @foreach($d['boletas']['lista'] as $b)<tr><td>{{ $b['numero'] }}</td><td>{{ $b['nombre'] }}</td><td class="r">{{ $b['recolectados'] ?: '—' }}</td><td class="r">{{ $b['entregados'] ?: '—' }}</td></tr>@endforeach
            <tr><th colspan="2">Total · {{ $n($d['boletas']['peso']) }} kg</th><th class="r">{{ $d['boletas']['recolectados'] }}</th><th class="r">{{ $d['boletas']['entregados'] }}</th></tr>
        </table>
    @else<div class="vacio">Sin boletas este día.</div>@endif
@endisset

@isset($d['despachos'])
    <h2>Despachos</h2>
    @if($d['despachos']['lista'])
        <table><tr><th>Registro</th><th>Cliente</th><th>Estado</th></tr>
            @foreach($d['despachos']['lista'] as $x)<tr><td>{{ $x['numero'] }}</td><td>{{ $x['cliente'] }}</td><td>{{ $x['estado'] }}</td></tr>@endforeach
        </table>
    @else<div class="vacio">Sin despachos este día.</div>@endif
@endisset

@isset($d['pichingas'])
    <h2>Lavado de pichingas</h2>
    @if($d['pichingas']['por_tipo'])
        <table><tr><th>Tipo</th><th class="r">Lavadas</th><th class="r">Salidas</th></tr>
            @foreach($d['pichingas']['por_tipo'] as $tipo => $x)<tr><td>{{ $tipo }}</td><td class="r">{{ $x['lavadas'] }}</td><td class="r">{{ $x['salidas'] }}</td></tr>@endforeach
        </table>
    @else<div class="vacio">Sin movimientos de pichingas.</div>@endif
@endisset

@isset($d['solventes'])
    <h2>Solventes</h2>
    @if($d['solventes']['consumos'])
        <table><tr><th>Persona</th><th>Solvente</th><th>Uso</th><th class="r">Galones</th><th class="r">Estañones lavados</th></tr>
            @foreach($d['solventes']['consumos'] as $c)<tr><td>{{ $c['persona'] }}</td><td>{{ $c['solvente'] }}</td><td>{{ $c['uso'] }}</td><td class="r">{{ $n($c['galones']) }}</td><td class="r">{{ $c['lavados'] ?: '—' }}</td></tr>@endforeach
        </table>
    @else<div class="vacio">Sin consumo de solventes.</div>@endif
@endisset

@if(isset($d['pintura']) || !empty($d['insumos']))
    <h2>Pintura e insumos</h2>
    <table>
        @isset($d['pintura'])<tr><td>Pintura gastada</td><td class="r">{{ $n($d['pintura']['cubetas']) }} cubetas · {{ $d['pintura']['estanones'] }} estañones pintados</td></tr>
            <tr><td>Entradas de pintura</td><td class="r">{{ $n($d['pintura']['entradas']) }} cubetas</td></tr>
            <tr><td>Pintura disponible</td><td class="r">{{ $n($d['pintura']['disponible']) }} cubetas</td></tr>@endisset
        @foreach($d['insumos'] ?? [] as $i)<tr><td>Insumo · {{ $i['nombre'] }}</td><td class="r">{{ ucfirst($i['tipo']) }}: {{ $n($i['cantidad']) }} {{ $i['unidad'] }}</td></tr>@endforeach
    </table>
@endif

@if($d['alertas'])
    <h2>Por agotarse</h2>
    @foreach($d['alertas'] as $a)<div class="alerta">⚠ {{ $a }}</div>@endforeach
@endif

<div class="lema">{{ $p->frase_pdf ?: 'Resumen generado por el sistema.' }}</div>
