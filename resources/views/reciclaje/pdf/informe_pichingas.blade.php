@php
    $f = fn ($d) => \Illuminate\Support\Carbon::parse($d)->format('d/m/Y');
    $disp = (int) $inventario->sum('disponible');
    $n = 0;
@endphp
<x-reciclaje.pdf titulo="Historial de Lavado de Pichingas" proceso="Lavado e inventario"
    :strip="[['Período', $f($desde).' al '.$f($hasta), true], ['Lavadas', $resumen['lavadas']], ['Salidas', $resumen['salidas']], ['Disponibles hoy', $disp], ['Emitido', now()->format('d-m-Y')]]">

  <div class="sec"><span class="num">{{ ++$n }}</span><h2>Resumen del período</h2><span class="ln"></span></div>
  <div class="kpis">
    <div class="kpi ok"><span class="l">Pichingas lavadas</span><span class="v">{{ $resumen['lavadas'] }}</span></div>
    <div class="kpi"><span class="l">Salidas</span><span class="v">{{ $resumen['salidas'] }}</span></div>
    <div class="kpi"><span class="l">Registros</span><span class="v">{{ $resumen['registros'] }}</span></div>
    <div class="kpi az"><span class="l">Informativas</span><span class="v">{{ $resumen['informativas'] }}</span></div>
  </div>

  <div class="sec"><span class="num">{{ ++$n }}</span><h2>Existencia actual por tipo</h2><span class="ln"></span></div>
  <table class="t">
    <thead><tr><th>Tipo</th><th class="r">Lavadas acumuladas</th><th class="r">Salidas acumuladas</th><th class="r">Disponible</th><th class="c">Estado</th></tr></thead>
    <tbody>
    @forelse($inventario as $i)
      <tr><td><b>{{ $i->tipo }}</b></td><td class="r n">{{ $i->lavadas }}</td><td class="r n">{{ $i->salidas }}</td><td class="r big">{{ $i->disponible }}</td><td class="c sub">{{ $i->activo ? 'Activo' : 'Inactivo' }}</td></tr>
    @empty
      <tr><td colspan="5" class="vacio">Sin tipos de pichinga.</td></tr>
    @endforelse
    </tbody>
    @if($inventario->count())<tfoot><tr><td>TOTAL</td><td class="r">{{ (int) $inventario->sum('lavadas') }}</td><td class="r">{{ (int) $inventario->sum('salidas') }}</td><td class="r">{{ $disp }}</td><td></td></tr></tfoot>@endif
  </table>

  <div class="sec"><span class="num">{{ ++$n }}</span><h2>Movimientos del período</h2><span class="ln"></span></div>
  <table class="t">
    <thead><tr><th style="width:72px">Fecha</th><th>Tipo</th><th class="r" style="width:60px">Cant.</th><th style="width:80px">Clase</th><th>Responsable</th><th>Nota</th></tr></thead>
    <tbody>
    @forelse($movimientos as $m)
      @php $clase = !$m->cuenta ? 'Informativo' : ($m->movimiento === 'lavada' ? 'Lavado' : 'Salida'); @endphp
      <tr><td>{{ optional($m->fecha)->format('d/m/Y') }}</td><td><b>{{ $m->tipo }}</b></td><td class="r big">{{ $m->cantidad }}</td>
        <td class="{{ $clase === 'Lavado' ? 'mas' : ($clase === 'Salida' ? 'menos' : 'sub') }}">{{ $clase }}</td><td>{{ $m->responsable ?: '—' }}</td><td>{{ $m->nota ?: '—' }}</td></tr>
    @empty
      <tr><td colspan="6" class="vacio">Sin movimientos en el período.</td></tr>
    @endforelse
    </tbody>
  </table>

  <div class="firmas f2">
    <div class="sig"><div class="role">Responsable de lavado</div><div class="name"></div><div class="line">Firma</div></div>
    <div class="sig alt"><div class="role">Revisado por</div><div class="name"></div><div class="line">Firma</div></div>
  </div>
</x-reciclaje.pdf>
