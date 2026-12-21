@php
    $f = fn ($d) => \Illuminate\Support\Carbon::parse($d)->format('d/m/Y');
    $n = 0;
@endphp
<x-reciclaje.pdf titulo="Reporte de Boletas" proceso="Recolección y entrega de envases"
    :strip="[['Período', $f($desde).' al '.$f($hasta), true], ['Boletas', $resumen['total']], ['Con recolección', $resumen['entradas']], ['Con entrega', $resumen['salidas']], ['Emitido', now()->format('d-m-Y')]]">

  <div class="sec"><span class="num">{{ ++$n }}</span><h2>Resumen del período</h2><span class="ln"></span></div>
  <div class="kpis">
    <div class="kpi ok"><span class="l">Total de boletas</span><span class="v">{{ $resumen['total'] }}</span></div>
    <div class="kpi"><span class="l">Con recolección</span><span class="v">{{ $resumen['entradas'] }}</span></div>
    <div class="kpi"><span class="l">Con entrega</span><span class="v">{{ $resumen['salidas'] }}</span></div>
    <div class="kpi az"><span class="l">Mixtas</span><span class="v">{{ $resumen['mixtas'] }}</span></div>
  </div>

  <div class="sec"><span class="num">{{ ++$n }}</span><h2>Por cliente o proveedor</h2><span class="ln"></span></div>
  <table class="t">
    <thead><tr><th>Nombre</th><th class="r">Boletas</th><th class="r">Recolección</th><th class="r">Entrega</th></tr></thead>
    <tbody>
    @forelse($porProveedor as $r)
      <tr><td><b>{{ $r->nombre ?: '—' }}</b></td><td class="r big">{{ $r->total }}</td><td class="r n">{{ $r->entradas }}</td><td class="r n">{{ $r->salidas }}</td></tr>
    @empty
      <tr><td colspan="4" class="vacio">Sin datos en el período.</td></tr>
    @endforelse
    </tbody>
    @if(count($porProveedor))<tfoot><tr><td>TOTAL</td><td class="r">{{ $resumen['total'] }}</td><td class="r">{{ $resumen['entradas'] }}</td><td class="r">{{ $resumen['salidas'] }}</td></tr></tfoot>@endif
  </table>

  <div class="sec"><span class="num">{{ ++$n }}</span><h2>Detalle de boletas</h2><span class="ln"></span></div>
  <table class="t">
    <thead><tr><th style="width:60px">N.º</th><th style="width:72px">Fecha</th><th>Cliente / proveedor</th><th>Responsable</th><th class="c" style="width:76px">Recolección</th><th class="c" style="width:62px">Entrega</th></tr></thead>
    <tbody>
    @forelse($boletas as $b)
      <tr><td class="n">{{ $b->numero }}</td><td>{{ optional($b->fecha)->format('d/m/Y') }}</td><td><b>{{ $b->nombre ?: '—' }}</b></td><td>{{ $b->responsable ?: '—' }}</td>
        <td class="c">{!! $b->tieneEntrada() ? '<span class="mas">Sí</span>' : '—' !!}</td><td class="c">{!! $b->tieneSalida() ? '<span class="mas">Sí</span>' : '—' !!}</td></tr>
    @empty
      <tr><td colspan="6" class="vacio">Sin boletas en el período.</td></tr>
    @endforelse
    </tbody>
  </table>

  <div class="firmas f2">
    <div class="sig"><div class="role">Elaborado por</div><div class="name">{{ auth()->user()?->name }}</div><div class="line">Firma</div></div>
    <div class="sig alt"><div class="role">Revisado por</div><div class="name"></div><div class="line">Firma</div></div>
  </div>
</x-reciclaje.pdf>
