@php
    $f = fn ($d) => \Illuminate\Support\Carbon::parse($d)->format('d/m/Y');
    $g = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ','), '0'), '.');
    $n = 0;
@endphp
<x-reciclaje.pdf titulo="Informe General de Inventario y Operación" proceso="Resumen de la recicladora"
    :strip="[['Período', $f($desde).' al '.$f($hasta), true], ['Boletas', $resumen['boletas']], ['Despachos', $resumen['despachos']], ['Pichingas lavadas', $resumen['pichingas_lavadas']], ['Emitido', now()->format('d-m-Y')]]">

  <div class="sec"><span class="num">{{ ++$n }}</span><h2>Indicadores del período</h2><span class="ln"></span></div>
  <div class="kpis">
    <div class="kpi"><span class="l">Solvente consumido</span><span class="v">{{ $g($resumen['solvente_consumido']) }} <small>gal</small></span></div>
    <div class="kpi"><span class="l">Pintura gastada</span><span class="v">{{ $g($resumen['pintura_gasto']) }} <small>cub</small></span></div>
    <div class="kpi"><span class="l">Desechos</span><span class="v">{{ $g($resumen['desechos_peso']) }} <small>kg</small></span></div>
    <div class="kpi ok"><span class="l">Pichingas lavadas</span><span class="v">{{ $resumen['pichingas_lavadas'] }}</span></div>
    <div class="kpi az"><span class="l">Boletas</span><span class="v">{{ $resumen['boletas'] }}</span></div>
    <div class="kpi az"><span class="l">Despachos</span><span class="v">{{ $resumen['despachos'] }}</span></div>
    <div class="kpi"><span class="l">Insumos en alerta</span><span class="v" style="{{ $resumen['insumos_alerta'] ? 'color:#B45309' : '' }}">{{ $resumen['insumos_alerta'] }}</span></div>
    <div class="kpi"><span class="l">Registros de desecho</span><span class="v">{{ $resumen['desechos_registros'] }}</span></div>
  </div>
  <div class="nota" style="margin-top:6px">Los movimientos corresponden al período; las existencias son las de hoy.</div>

  <div class="sec"><span class="num">{{ ++$n }}</span><h2>Operación: boletas y despachos</h2><span class="ln"></span></div>
  <table class="t">
    <thead><tr><th></th><th class="r">Total</th><th class="r">Recolección / completos</th><th class="r">Entrega / parciales</th></tr></thead>
    <tbody>
      <tr><td><b>Boletas</b></td><td class="r big">{{ $boletasResumen['total'] }}</td><td class="r n">{{ $boletasResumen['entradas'] }}</td><td class="r n">{{ $boletasResumen['salidas'] }}</td></tr>
      <tr><td><b>Despachos</b></td><td class="r big">{{ $despachosResumen['total'] }}</td><td class="r n">{{ $despachosResumen['completos'] }}</td><td class="r n">{{ $despachosResumen['parciales'] }}</td></tr>
    </tbody>
  </table>

  <div class="sec"><span class="num">{{ ++$n }}</span><h2>Solventes</h2><span class="ln"></span></div>
  <table class="t">
    <thead><tr><th>Código</th><th>Nombre</th><th>Tipo</th><th class="r">Consumido</th><th class="r">Lavados</th><th class="r">Disponible</th><th>Estado</th></tr></thead>
    <tbody>@forelse($solventes as $s)<tr><td class="sub">{{ $s['codigo'] ?: '—' }}</td><td><b>{{ $s['nombre'] }}</b></td><td>{{ $s['tipo'] }}</td><td class="r n">{{ $g($s['consumido_periodo']) }} gal</td><td class="r n">{{ $s['lavados_periodo'] }}</td><td class="r big">{{ $g($s['disponible_actual']) }} gal</td><td class="sub">{{ ucfirst($s['estado']) }}</td></tr>@empty<tr><td colspan="7" class="vacio">Sin solventes.</td></tr>@endforelse</tbody>
  </table>

  <div class="sec"><span class="num">{{ ++$n }}</span><h2>Pintura</h2><span class="ln"></span></div>
  <table class="t">
    <thead><tr><th>Código</th><th>Nombre</th><th class="r">Gasto del período</th><th class="r">Estañones pintados</th><th class="r">Disponible</th></tr></thead>
    <tbody>@forelse($pinturas as $pt)<tr><td class="sub">{{ $pt['codigo'] ?: '—' }}</td><td><b>{{ $pt['nombre'] }}</b></td><td class="r n">{{ $g($pt['gasto_periodo']) }} cub</td><td class="r n">{{ $pt['pintados_periodo'] }}</td><td class="r big">{{ $g($pt['disponible_actual']) }} cub</td></tr>@empty<tr><td colspan="5" class="vacio">Sin pinturas.</td></tr>@endforelse</tbody>
  </table>

  <div class="sec"><span class="num">{{ ++$n }}</span><h2>Insumos</h2><span class="ln"></span></div>
  <table class="t">
    <thead><tr><th>Código</th><th>Nombre</th><th>Categoría</th><th class="r">Entradas</th><th class="r">Salidas</th><th class="r">Stock</th></tr></thead>
    <tbody>@forelse($insumos as $i)<tr><td class="sub">{{ $i['codigo'] ?: '—' }}</td><td><b>{{ $i['nombre'] }}</b></td><td>{{ $i['categoria'] }}</td><td class="r n">{{ $g($i['entradas_periodo']) }}</td><td class="r n">{{ $g($i['salidas_periodo']) }}</td><td class="r big">{{ $g($i['stock_actual']) }} <span class="sub">{{ $i['unidad'] }}</span></td></tr>@empty<tr><td colspan="6" class="vacio">Sin insumos.</td></tr>@endforelse</tbody>
  </table>

  <div class="sec"><span class="num">{{ ++$n }}</span><h2>Pichingas</h2><span class="ln"></span></div>
  <table class="t">
    <thead><tr><th>Tipo</th><th class="r">Lavadas</th><th class="r">Salidas</th><th class="r">Disponible hoy</th></tr></thead>
    <tbody>@forelse($pichingas as $pc)<tr><td><b>{{ $pc->tipo }}</b></td><td class="r n">{{ (int) $pc->lavadas }}</td><td class="r n">{{ (int) $pc->salidas }}</td><td class="r big">{{ (int) $pc->stock_actual }}</td></tr>@empty<tr><td colspan="4" class="vacio">Sin movimientos.</td></tr>@endforelse</tbody>
  </table>

  <div class="sec"><span class="num">{{ ++$n }}</span><h2>Desechos por tipo</h2><span class="ln"></span></div>
  <table class="t">
    <thead><tr><th>Tipo</th><th class="r">Registros</th><th class="r">Peso</th></tr></thead>
    <tbody>@forelse($desechosPorTipo as $d)<tr><td><b>{{ $d->tipo }}</b></td><td class="r n">{{ $d->registros }}</td><td class="r big">{{ $g($d->peso) }} kg</td></tr>@empty<tr><td colspan="3" class="vacio">Sin desechos.</td></tr>@endforelse</tbody>
  </table>

  <div class="firmas f2">
    <div class="sig"><div class="role">Elaborado por</div><div class="name">{{ auth()->user()?->name }}</div><div class="line">Firma</div></div>
    <div class="sig alt"><div class="role">Gerente General</div><div class="name"></div><div class="line">Firma</div></div>
  </div>
</x-reciclaje.pdf>
