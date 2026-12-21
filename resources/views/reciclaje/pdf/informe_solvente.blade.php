@php
    $f = fn ($d) => \Illuminate\Support\Carbon::parse($d)->format('d/m/Y');
    $g = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
    $lavar = $solvente->proposito === 'lavar';
    $total = (float) $consumos->sum('galones');
    $lav = (int) $consumos->sum('estanones_lavados');
    $n = 0;
@endphp
<x-reciclaje.pdf titulo="Historial de Solvente" proceso="Control de consumo"
    :strip="[['Código', $solvente->codigo ?: '—', true], ['Solvente', $solvente->nombre], ['Período', $f($desde).' al '.$f($hasta)], ['Estado', ucfirst((string) $solvente->estado)], ['Emitido', now()->format('d-m-Y')]]">

  <div class="sec"><span class="num">{{ ++$n }}</span><h2>Información del solvente</h2><span class="ln"></span></div>
  <div class="grid g3">
    <div class="f"><span class="l">Nombre</span><span class="v">{{ $solvente->nombre }}</span></div>
    <div class="f"><span class="l">Tipo</span><span class="v">{{ ucfirst((string) $solvente->tipo) }}</span></div>
    <div class="f"><span class="l">Uso</span><span class="v">{{ $lavar ? 'Lavar estañones' : ucfirst((string) $solvente->proposito) }}</span></div>
  </div>
  <div class="kpis" style="margin-top:6px">
    <div class="kpi"><span class="l">Total registrado</span><span class="v">{{ $g($solvente->galones_total) }} <small>gal</small></span></div>
    <div class="kpi"><span class="l">Consumido histórico</span><span class="v">{{ $g($solvente->consumido()) }} <small>gal</small></span></div>
    <div class="kpi ok"><span class="l">Disponible actual</span><span class="v">{{ $g($solvente->disponible()) }} <small>gal</small></span></div>
    <div class="kpi az"><span class="l">Consumo del período</span><span class="v">{{ $g($total) }} <small>gal</small></span></div>
  </div>

  <div class="sec"><span class="num">{{ ++$n }}</span><h2>Consumos del período</h2><span class="ln"></span></div>
  <table class="t">
    <thead><tr><th style="width:72px">Fecha</th><th>Persona</th><th class="r">Galones</th>@if($lavar)<th class="r">Lavados</th><th class="r">Revisados</th><th class="r">Pendientes</th>@endif<th>Nota</th></tr></thead>
    <tbody>
    @forelse($consumos as $c)
      <tr><td>{{ optional($c->fecha)->format('d/m/Y') }}</td><td><b>{{ $c->persona ?? '—' }}</b>{!! $c->uso_vario ? ' <span class="sub">(uso vario)</span>' : '' !!}</td>
        <td class="r big">{{ $g($c->galones) }}</td>
        @if($lavar)<td class="r n">{{ $c->estanones_lavados ?? '—' }}</td><td class="r n">{{ $c->revisados ?? '—' }}</td><td class="r n">{{ $c->pendientes ?? '—' }}</td>@endif
        <td>{{ $c->nota ?: '—' }}</td></tr>
    @empty
      <tr><td colspan="{{ $lavar ? 7 : 4 }}" class="vacio">Sin consumos en el período seleccionado.</td></tr>
    @endforelse
    </tbody>
    @if($consumos->count())<tfoot><tr><td colspan="2">TOTAL DEL PERÍODO</td><td class="r">{{ $g($total) }} gal</td>@if($lavar)<td class="r">{{ $lav }}</td><td colspan="2"></td>@endif<td></td></tr></tfoot>@endif
  </table>

  <div class="firmas f2">
    <div class="sig"><div class="role">Responsable de bodega</div><div class="name">{{ $solvente->responsable }}</div><div class="line">Firma</div></div>
    <div class="sig alt"><div class="role">Revisado por</div><div class="name"></div><div class="line">Firma</div></div>
  </div>
</x-reciclaje.pdf>
