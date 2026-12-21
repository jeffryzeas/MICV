@php
    $f = fn ($d) => \Illuminate\Support\Carbon::parse($d)->format('d/m/Y');
    $g = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
    $porTipo = $desechos->groupBy(fn ($d) => $d->tipo_residuo ?: 'Sin tipo')->map(fn ($l, $t) => (object) ['tipo' => $t, 'registros' => $l->count(), 'peso' => (float) $l->sum('peso')])->sortByDesc('peso')->values();
    $filtros = array_filter([$tipoResiduo ? 'Residuo: '.$tipoResiduo : null, $busqueda ? 'Búsqueda: «'.$busqueda.'»' : null]);
    $n = 0;
@endphp
<x-reciclaje.pdf titulo="Informe de Desechos" proceso="Control de residuos"
    :strip="[['Período', $f($desde).' al '.$f($hasta), true], ['Registros', $totalRegistros], ['Peso total', $g($pesoTotal).' kg'], ['Tipos', $porTipo->count()], ['Emitido', now()->format('d-m-Y')]]">

  <div class="sec"><span class="num">{{ ++$n }}</span><h2>Resumen</h2><span class="ln"></span></div>
  <div class="kpis">
    <div class="kpi ok"><span class="l">Peso total</span><span class="v">{{ $g($pesoTotal) }} <small>kg</small></span></div>
    <div class="kpi"><span class="l">Registros</span><span class="v">{{ $totalRegistros }}</span></div>
    <div class="kpi"><span class="l">Promedio por registro</span><span class="v">{{ $totalRegistros ? $g($pesoTotal / $totalRegistros) : 0 }} <small>kg</small></span></div>
    <div class="kpi az"><span class="l">Tipos de residuo</span><span class="v">{{ $porTipo->count() }}</span></div>
  </div>
  @if($filtros)<div class="nota" style="margin-top:6px"><b>Filtros:</b> {{ implode(' · ', $filtros) }}</div>@endif

  @if($porTipo->isNotEmpty())
    <div class="sec"><span class="num">{{ ++$n }}</span><h2>Por tipo de residuo</h2><span class="ln"></span></div>
    <table class="t">
      <thead><tr><th>Tipo de residuo</th><th class="r">Registros</th><th class="r">Peso</th><th class="r" style="width:60px">%</th></tr></thead>
      <tbody>@foreach($porTipo as $t)<tr><td><b>{{ $t->tipo }}</b></td><td class="r n">{{ $t->registros }}</td><td class="r big">{{ $g($t->peso) }} kg</td><td class="r sub">{{ $pesoTotal ? number_format($t->peso * 100 / $pesoTotal, 1) : 0 }}%</td></tr>@endforeach</tbody>
      <tfoot><tr><td>TOTAL</td><td class="r">{{ $totalRegistros }}</td><td class="r">{{ $g($pesoTotal) }} kg</td><td class="r">100%</td></tr></tfoot>
    </table>
  @endif

  <div class="sec"><span class="num">{{ ++$n }}</span><h2>Detalle de registros</h2><span class="ln"></span></div>
  <table class="t">
    <thead><tr><th style="width:72px">Fecha</th><th class="r">Peso</th><th>Origen</th><th>Tipo estañón</th><th>Tipo de residuo</th><th>Quién sacó</th><th>Nota</th></tr></thead>
    <tbody>
    @forelse($desechos as $d)
      <tr><td>{{ optional($d->fecha)->format('d/m/Y') }}</td><td class="r big">{{ $d->peso !== null ? $g($d->peso).' kg' : '—' }}</td><td>{{ $d->origen ?: '—' }}</td>
        <td>{{ $d->tipo_estanon ?: '—' }}</td><td>{{ $d->tipo_residuo ?: '—' }}</td><td>{{ $d->quien_saco ?: '—' }}</td><td>{{ $d->nota ?: '—' }}</td></tr>
    @empty
      <tr><td colspan="7" class="vacio">No hay registros para los filtros seleccionados.</td></tr>
    @endforelse
    </tbody>
  </table>

  <div class="firmas f2">
    <div class="sig"><div class="role">Responsable</div><div class="name"></div><div class="line">Firma</div></div>
    <div class="sig alt"><div class="role">Revisado por</div><div class="name"></div><div class="line">Firma</div></div>
  </div>
</x-reciclaje.pdf>
