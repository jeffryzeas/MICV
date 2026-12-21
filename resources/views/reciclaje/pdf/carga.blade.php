@php
    // Productos × bloques: cuánto de cada producto va en cada bloque de estiba.
    $bloques = $carga->bloques;
    $matriz = [];
    foreach ($bloques as $b) {
        foreach ($b->items as $it) {
            $matriz[$it->nombre_producto][$b->id] = ($matriz[$it->nombre_producto][$b->id] ?? 0) + (int) $it->cantidad;
        }
    }
    $totalUnidades = (int) $totales->sum('cantidad_total');
    $porBloque = $bloques->mapWithKeys(fn ($b) => [$b->id => (int) $b->items->sum('cantidad')]);
    $conMatriz = $bloques->count() > 0 && $bloques->count() <= 8;
    $cargados = $totales->pluck('nombre')->map(fn ($n) => mb_strtolower($n))->all();
    $sinCargar = $carga->productos->filter(fn ($pr) => !in_array(mb_strtolower($pr->nombre), $cargados, true))->values();
    $quien = fn ($u) => $u?->name ?? $u?->usuario ?? null;
    $n = 0;
@endphp
<x-reciclaje.pdf :perfil="$perfil" :titulo="$modo === 'general' ? 'Registro General de Carga' : 'Productos Cargados'" proceso="Carga de viajes · Auditoría"
    :strip="[['Código', $carga->codigo, true], ['Fecha', optional($carga->fecha)->format('d-m-Y')], ['Estado', $carga->estaFinalizada() ? 'Finalizada' : 'En proceso'], ['Bloques', $bloques->count()], ['Unidades', number_format($totalUnidades)]]">

  <div class="sec"><span class="num">{{ ++$n }}</span><h2>Información general</h2><span class="ln"></span></div>
  <div class="grid g2">
    <div class="f"><span class="l">Viaje / título</span><span class="v">{{ $carga->titulo }}</span></div>
    <div class="f"><span class="l">Referencia</span><span class="v">{{ $carga->referencia ?: '—' }}</span></div>
    <div class="f"><span class="l">Creada por</span><span class="v">{{ $quien($carga->creador) ?? '—' }} <span class="sub">{{ optional($carga->created_at)->format('d/m/Y h:i a') }}</span></span></div>
    <div class="f"><span class="l">Finalizada por</span><span class="v">{{ $quien($carga->finalizador) ?? '—' }} <span class="sub">{{ optional($carga->finalizado_at)->format('d/m/Y h:i a') }}</span></span></div>
  </div>
  <div class="kpis" style="margin-top:6px">
    <div class="kpi ok"><span class="l">Unidades cargadas</span><span class="v">{{ number_format($totalUnidades) }}</span></div>
    <div class="kpi"><span class="l">Productos distintos</span><span class="v">{{ $totales->count() }}</span></div>
    <div class="kpi"><span class="l">Bloques de estiba</span><span class="v">{{ $bloques->count() }}</span></div>
    <div class="kpi az"><span class="l">Promedio por bloque</span><span class="v">{{ $bloques->count() ? number_format($totalUnidades / $bloques->count(), 1) : '0' }}</span></div>
  </div>

  <div class="sec"><span class="num">{{ ++$n }}</span><h2>Productos cargados — total del viaje</h2><span class="ln"></span></div>
  <table class="t">
    <thead><tr>
      <th style="width:26px">#</th><th>Producto</th>
      @if($conMatriz)@foreach($bloques as $b)<th class="r">B{{ str_pad((string) $b->numero, 2, '0', STR_PAD_LEFT) }}</th>@endforeach @endif
      <th class="r">Total</th><th class="r" style="width:52px">%</th>
    </tr></thead>
    <tbody>
    @forelse($totales as $i => $pr)
      <tr>
        <td class="sub">{{ str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT) }}</td>
        <td><b>{{ $pr->nombre }}</b>@if($pr->descripcion)<br><span class="sub">{{ $pr->descripcion }}</span>@endif</td>
        @if($conMatriz)@foreach($bloques as $b)<td class="r n">{{ $matriz[$pr->nombre][$b->id] ?? '—' }}</td>@endforeach @endif
        <td class="r big">{{ number_format((int) $pr->cantidad_total) }}</td>
        <td class="r sub">{{ $totalUnidades ? number_format($pr->cantidad_total * 100 / $totalUnidades, 1) : 0 }}%</td>
      </tr>
    @empty
      <tr><td colspan="{{ 4 + ($conMatriz ? $bloques->count() : 0) }}" class="vacio">Todavía no hay productos cargados en los bloques de estiba.</td></tr>
    @endforelse
    </tbody>
    @if($totales->isNotEmpty())
      <tfoot><tr>
        <td></td><td>TOTAL CARGADO</td>
        @if($conMatriz)@foreach($bloques as $b)<td class="r">{{ number_format($porBloque[$b->id]) }}</td>@endforeach @endif
        <td class="r">{{ number_format($totalUnidades) }}</td><td class="r">100%</td>
      </tr></tfoot>
    @endif
  </table>
  @if($sinCargar->isNotEmpty())
    <div class="nota" style="margin-top:6px"><b>Productos del catálogo sin cargar:</b> {{ $sinCargar->pluck('nombre')->implode(', ') }}.</div>
  @endif

  @if($modo === 'general')
    <div class="sec"><span class="num">{{ ++$n }}</span><h2>Detalle por bloque de estiba</h2><span class="ln"></span></div>
    @forelse($bloques as $b)
      <div class="blq">
        <div class="bt">{{ $b->titulo }} · {{ number_format($porBloque[$b->id]) }} unidades<span>{{ optional($b->created_at)->format('d/m/Y h:i a') }} · {{ $quien($b->creador) ?? 'Sistema' }}</span></div>
        <table class="t">
          <thead><tr><th>Producto</th><th class="r" style="width:80px">Cantidad</th><th style="width:34%">Comentario</th><th style="width:22%">Registró</th></tr></thead>
          <tbody>
          @forelse($b->items as $it)
            <tr><td><b>{{ $it->nombre_producto }}</b></td><td class="r big">{{ number_format((int) $it->cantidad) }}</td><td>{{ $it->comentario ?: '—' }}</td>
              <td class="sub">{{ $quien($it->creador) ?? 'Sistema' }} · {{ optional($it->created_at)->format('d/m/Y h:i a') }}</td></tr>
          @empty
            <tr><td colspan="4" class="vacio">Bloque sin productos.</td></tr>
          @endforelse
          </tbody>
        </table>
        @if($b->observacion)<div class="nota" style="border-radius:0 0 6px 6px;border-top:0"><b>Observación:</b> {{ $b->observacion }}</div>@endif
      </div>
    @empty
      <div class="nota">No hay bloques de estiba registrados.</div>
    @endforelse

    <div class="sec"><span class="num">{{ ++$n }}</span><h2>Trazabilidad del registro</h2><span class="ln"></span></div>
    <div class="grid g3">
      <div class="f"><span class="l">Creada</span><span class="v">{{ $quien($carga->creador) ?? 'Sistema' }}</span><span class="sub">{{ optional($carga->created_at)->format('d/m/Y h:i a') }}</span></div>
      <div class="f"><span class="l">Finalizada</span><span class="v">{{ $quien($carga->finalizador) ?? '—' }}</span><span class="sub">{{ optional($carga->finalizado_at)->format('d/m/Y h:i a') ?: 'Pendiente' }}</span></div>
      <div class="f"><span class="l">Última restauración</span><span class="v">{{ $quien($carga->restaurador) ?? '—' }}</span><span class="sub">{{ optional($carga->restaurado_at)->format('d/m/Y h:i a') ?: '—' }}</span></div>
    </div>
  @endif

  @if($carga->observaciones)
    <div class="sec"><span class="num">{{ ++$n }}</span><h2>Observaciones</h2><span class="ln"></span></div>
    <div class="nota">{{ $carga->observaciones }}</div>
  @endif

  <div class="sec"><span class="num">{{ ++$n }}</span><h2>Aprobaciones</h2><span class="ln"></span></div>
  <div class="firmas">
    <div class="sig"><div class="role">Responsable de carga</div><div class="name">{{ $quien($carga->creador) }}</div><div class="line">Firma</div></div>
    <div class="sig alt"><div class="role">Verificó</div><div class="name"></div><div class="line">Firma</div></div>
    <div class="sig"><div class="role">Chofer / Transporte</div><div class="name"></div><div class="line">Firma</div></div>
  </div>
</x-reciclaje.pdf>
