@php
    $f = fn ($d) => \Illuminate\Support\Carbon::parse($d)->format('d/m/Y');
    $g = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
    $n = 0;
@endphp
<x-reciclaje.pdf titulo="Historial de Pintura" proceso="Entradas y gastos de pintura"
    :strip="[['Código', $pintura->codigo ?: '—', true], ['Pintura', $pintura->nombre], ['Período', $f($desde).' al '.$f($hasta)], ['Filtro', $tipoHistorial === 'todos' ? 'Entradas y gastos' : ucfirst($tipoHistorial).'s'], ['Emitido', now()->format('d-m-Y')]]">

  <div class="sec"><span class="num">{{ ++$n }}</span><h2>Existencia</h2><span class="ln"></span></div>
  <div class="kpis">
    <div class="kpi ok"><span class="l">Disponible actual</span><span class="v">{{ $g($pintura->disponible()) }} <small>cubetas</small></span></div>
    <div class="kpi"><span class="l">Total acumulado</span><span class="v">{{ $g($pintura->cubetas_total) }} <small>cubetas</small></span></div>
    <div class="kpi"><span class="l">Gastado histórico</span><span class="v">{{ $g($pintura->gastado()) }} <small>cubetas</small></span></div>
    <div class="kpi az"><span class="l">Estañones pintados (período)</span><span class="v">{{ (int) $gastos->sum('estanones_pintados') }}</span></div>
  </div>

  @if($tipoHistorial !== 'gasto')
    <div class="sec"><span class="num">{{ ++$n }}</span><h2>Entradas</h2><span class="ln"></span></div>
    <table class="t">
      <thead><tr><th style="width:72px">Fecha</th><th class="r" style="width:80px">Cubetas</th><th>Descripción / procedencia</th><th>Responsable</th></tr></thead>
      <tbody>
      @forelse($entradas as $en)
        <tr><td>{{ optional($en->fecha)->format('d/m/Y') }}</td><td class="r big"><span class="mas">+{{ $g($en->cubetas) }}</span></td><td>{{ $en->descripcion ?: '—' }}</td><td>{{ $en->responsable ?: '—' }}</td></tr>
      @empty
        <tr><td colspan="4" class="vacio">Sin entradas en el período.</td></tr>
      @endforelse
      </tbody>
      @if($entradas->count())<tfoot><tr><td>TOTAL</td><td class="r">+{{ $g($entradas->sum('cubetas')) }}</td><td colspan="2"></td></tr></tfoot>@endif
    </table>
  @endif

  @if($tipoHistorial !== 'entrada')
    <div class="sec"><span class="num">{{ ++$n }}</span><h2>Gastos / salidas</h2><span class="ln"></span></div>
    <table class="t">
      <thead><tr><th style="width:72px">Fecha</th><th class="r">Cubetas</th><th class="r">Gal. pintura</th><th class="r">Gal. thinner</th><th class="r">Pintados</th><th>Color</th><th>Responsable</th></tr></thead>
      <tbody>
      @forelse($gastos as $gs)
        <tr><td>{{ optional($gs->fecha)->format('d/m/Y') }}</td><td class="r big"><span class="menos">-{{ $g($gs->cubetas) }}</span></td>
          <td class="r n">{{ $gs->galones_pintura !== null ? $g($gs->galones_pintura) : '—' }}</td><td class="r n">{{ $gs->galones_thinner !== null ? $g($gs->galones_thinner) : '—' }}</td>
          <td class="r n">{{ $gs->estanones_pintados ?? '—' }}</td><td>{{ $gs->color ?: '—' }}</td><td>{{ $gs->responsable ?: '—' }}</td></tr>
      @empty
        <tr><td colspan="7" class="vacio">Sin gastos en el período.</td></tr>
      @endforelse
      </tbody>
      @if($gastos->count())<tfoot><tr><td>TOTALES</td><td class="r">-{{ $g($gastos->sum('cubetas')) }}</td><td class="r">{{ $g($gastos->sum('galones_pintura')) }}</td><td class="r">{{ $g($gastos->sum('galones_thinner')) }}</td><td class="r">{{ (int) $gastos->sum('estanones_pintados') }}</td><td colspan="2"></td></tr></tfoot>@endif
    </table>
  @endif

  <div class="firmas f2">
    <div class="sig"><div class="role">Responsable de pintura</div><div class="name"></div><div class="line">Firma</div></div>
    <div class="sig alt"><div class="role">Revisado por</div><div class="name"></div><div class="line">Firma</div></div>
  </div>
</x-reciclaje.pdf>
