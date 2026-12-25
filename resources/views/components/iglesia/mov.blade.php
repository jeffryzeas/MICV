@props(['m'])
{{-- Un movimiento de dinero en una lista. --}}
<a href="{{ route('iglesia.finanzas.show', $m) }}" class="ig-fila {{ $m->anulado_en ? 'anulado' : '' }}">
    <span class="ig-ic" style="--c:{{ $m->salida ? '#a8431f' : ($m->esMaterial() ? '#6b4fa3' : ($m->tipo === 'diezmo' ? '#8a6512' : '#0f7a4d')) }}"><x-icono :name="['diezmo' => 'landmark', 'gasto' => 'shopping-cart', 'material' => 'package', 'recaudo' => 'piggy-bank', 'entrega_pastor' => 'user-check', 'presbiterio' => 'landmark'][$m->tipo] ?? 'hand-coins'" /></span>
    <span class="ig-t"><b>{{ $q = $m->quien() === '—' ? ($m->concepto ?: '—') : $m->quien() }}</b><small>{{ $m::TIPOS[$m->tipo] ?? $m->tipo }}{{ $m->concepto && $m->concepto !== $q ? ' · '.$m->concepto : '' }}</small><small>{{ $m->numero }} · {{ $m->fecha->format('d/m/Y') }}{{ $m->campo ? ' · '.$m->campo->nombre : '' }}</small></span>
    <span class="ig-d">@if($m->esMaterial())<b>No es dinero</b>@else<b class="{{ $m->salida ? 'sale' : '' }}">{{ $m->salida ? '−' : '' }}{{ \App\Services\Iglesia\Hoja::dinero($m->monto, $m->moneda) }}</b>@endif{{ $m->anulado_en ? 'Anulado' : ($m->esMaterial() ? '' : $m::METODOS[$m->metodo] ?? '') }}</span>
</a>
