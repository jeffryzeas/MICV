@php
    $f = fn ($d) => \Illuminate\Support\Carbon::parse($d)->format('d/m/Y');
    $g = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
    $ent = (float) $movimientos->where('tipo', 'entrada')->sum('cantidad');
    $sal = (float) $movimientos->where('tipo', '!=', 'entrada')->sum('cantidad');
    $u = $insumo->unidad;
    $n = 0;
@endphp
<x-reciclaje.pdf titulo="Historial de Insumo" proceso="Entradas y salidas de bodega"
    :strip="[['Código', $insumo->codigo ?: '—', true], ['Insumo', $insumo->nombre], ['Período', $f($desde).' al '.$f($hasta)], ['Filtro', $tipoHistorial === 'todos' ? 'Entradas y salidas' : ucfirst($tipoHistorial).'s'], ['Emitido', now()->format('d-m-Y')]]">

  <div class="sec"><span class="num">{{ ++$n }}</span><h2>Existencia</h2><span class="ln"></span></div>
  <div class="kpis">
    <div class="kpi ok"><span class="l">Stock actual</span><span class="v">{{ $g($insumo->stock()) }} <small>{{ $u }}</small></span></div>
    <div class="kpi"><span class="l">Entradas del período</span><span class="v">{{ $g($ent) }} <small>{{ $u }}</small></span></div>
    <div class="kpi"><span class="l">Salidas del período</span><span class="v">{{ $g($sal) }} <small>{{ $u }}</small></span></div>
    <div class="kpi az"><span class="l">Movimientos</span><span class="v">{{ $movimientos->count() }}</span></div>
  </div>

  <div class="sec"><span class="num">{{ ++$n }}</span><h2>Movimientos del período</h2><span class="ln"></span></div>
  <table class="t">
    <thead><tr><th style="width:72px">Fecha</th><th style="width:70px">Tipo</th><th class="r" style="width:90px">Cantidad</th><th>Responsable</th><th>Nota</th></tr></thead>
    <tbody>
    @forelse($movimientos as $m)
      @php $esEnt = $m->tipo === 'entrada'; @endphp
      <tr><td>{{ optional($m->fecha)->format('d/m/Y') }}</td><td class="{{ $esEnt ? 'mas' : 'menos' }}">{{ ucfirst($m->tipo) }}</td>
        <td class="r big">{{ $esEnt ? '+' : '-' }}{{ $g($m->cantidad) }}</td><td>{{ $m->responsable ?: '—' }}</td><td>{{ $m->nota ?: '—' }}</td></tr>
    @empty
      <tr><td colspan="5" class="vacio">Sin movimientos en el período seleccionado.</td></tr>
    @endforelse
    </tbody>
    @if($movimientos->count())<tfoot><tr><td colspan="2">TOTALES</td><td class="r">+{{ $g($ent) }} / -{{ $g($sal) }}</td><td colspan="2">{{ $u }}</td></tr></tfoot>@endif
  </table>

  <div class="firmas f2">
    <div class="sig"><div class="role">Encargado de bodega</div><div class="name"></div><div class="line">Firma</div></div>
    <div class="sig alt"><div class="role">Revisado por</div><div class="name"></div><div class="line">Firma</div></div>
  </div>
</x-reciclaje.pdf>
