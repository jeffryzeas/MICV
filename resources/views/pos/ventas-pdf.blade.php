@php
    $imp = $cfg->usaImpuesto() || (float) $pagadas->sum('impuesto') > 0;
    $porMetodo = [];
    foreach ($pagadas as $v) {
        foreach ($v->pagos as $p) { $porMetodo[$p->metodo] = ($porMetodo[$p->metodo] ?? 0) + (float) $p->monto; }
        if (isset($porMetodo['efectivo'])) { $porMetodo['efectivo'] -= (float) $v->cambio; } // el cambio sale del efectivo
    }
    $porMetodo = collect($porMetodo)->mapWithKeys(fn ($m, $k) => [$cfg->nombreMetodo($k) => $m])->all();
    arsort($porMetodo);
@endphp
<x-pdf.pro titulo="Ventas" proceso="Lista de ventas y comprobantes" :nombre="$marca['nombre']" :logo="$marca['logo']" :colores="$marca['colores']" lema=""
    :strip="[['Período', $periodo, true], ['Ventas', $pagadas->count()], ['Vendido', $cfg->dinero($pagadas->sum('total'))], ['Anuladas', $ventas->where('estado', 'anulada')->count()]]">

  <div class="sec"><span class="num">1</span><h2>Resumen</h2><span class="ln"></span></div>
  <div class="kpis">
    <div class="kpi"><span class="l">Ventas pagadas</span><span class="v">{{ $pagadas->count() }}</span></div>
    <div class="kpi ok"><span class="l">Total vendido</span><span class="v">{{ $cfg->dinero($pagadas->sum('total')) }}</span></div>
    <div class="kpi az"><span class="l">Ticket promedio</span><span class="v">{{ $cfg->dinero($pagadas->count() ? $pagadas->sum('total') / $pagadas->count() : 0) }}</span></div>
    @if($imp)<div class="kpi"><span class="l">{{ $cfg->impuesto_nombre }}</span><span class="v">{{ $cfg->dinero($pagadas->sum('impuesto')) }}</span></div>@endif
  </div>
  @if($porMetodo)
    <table class="t" style="margin-top:8px">
      <thead><tr><th>Forma de pago</th><th class="r">Monto</th></tr></thead>
      <tbody>@foreach($porMetodo as $m => $monto)<tr><td>{{ $m }}</td><td class="r n">{{ $cfg->dinero($monto) }}</td></tr>@endforeach</tbody>
    </table>
  @endif

  <div class="sec"><span class="num">2</span><h2>Detalle</h2><span class="ln"></span></div>
  <table class="t">
    <thead><tr><th>Número</th><th>Fecha</th><th>Cliente</th><th>Pago</th>@if($imp)<th class="r">{{ $cfg->impuesto_nombre }}</th>@endif<th class="r">Total</th></tr></thead>
    <tbody>
    @forelse($ventas as $v)
      <tr @if($v->estado === 'anulada') style="opacity:.55" @endif><td><b>{{ $v->numero }}</b>@if($v->estado === 'anulada')<br><span class="sub">Anulada</span>@endif</td>
        <td class="n">{{ $v->created_at->format('d/m/Y H:i') }}<br><span class="sub">{{ $v->usuario?->name }}</span></td>
        <td>{{ $v->nombreCliente() }}</td><td class="sub">{{ $v->pagos->map(fn ($p) => $cfg->nombreMetodo($p->metodo))->unique()->implode(' + ') }}</td>
        @if($imp)<td class="r n">{{ $cfg->dinero($v->impuesto) }}</td>@endif<td class="r big">{{ $cfg->dinero($v->total) }}</td></tr>
    @empty
      <tr><td colspan="6" class="vacio">No hay ventas en ese período.</td></tr>
    @endforelse
    </tbody>
    @if($pagadas->isNotEmpty())<tfoot><tr><td colspan="4">TOTAL (solo pagadas)</td>@if($imp)<td class="r">{{ $cfg->dinero($pagadas->sum('impuesto')) }}</td>@endif<td class="r">{{ $cfg->dinero($pagadas->sum('total')) }}</td></tr></tfoot>@endif
  </table>
</x-pdf.pro>
