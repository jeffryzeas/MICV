@php($H = \App\Support\Iglesia::HECHOS)
<x-iglesia.pagina titulo="Reconciliados, descarriados y más" activo="igl-miembros" :nota="$periodo" :volver="route('iglesia.miembros.index')" volver-a="Miembros">
    <x-slot name="acciones"><x-ui.button :href="route('iglesia.miembros.movimientos', ['formato' => 'pdf', 'tipo' => $tipo] + request()->query())" target="_blank" variant="secondary" icon="file-down">PDF</x-ui.button></x-slot>
    <div class="flex flex-wrap gap-2">
        @for($i = 0; $i < 4; $i++)@php($mes = now()->startOfMonth()->subMonths($i))<a class="btn {{ $desde->isSameMonth($mes) && $hasta->isSameMonth($mes) ? 'btn-pri' : 'btn-sec' }}" href="{{ route('iglesia.miembros.movimientos', ['tipo' => $tipo, 'desde' => $mes->toDateString(), 'hasta' => $mes->copy()->endOfMonth()->toDateString()] + request()->only('campo')) }}">{{ ucfirst($mes->locale('es')->translatedFormat('F Y')) }}</a>@endfor
    </div>
    <x-iglesia.filtros :buscar="false" :limpiar="route('iglesia.miembros.movimientos')">
        <x-iglesia.f n="tipo" t="Qué pasó" :v="$tipo" :op="collect($H)->except(['nota', 'cargo', 'campo'])->map(fn ($x, $k) => $x[0].' ('.($cuenta[$k] ?? 0).')')->all()" />
        <x-iglesia.f n="desde" t="Desde" tipo="date" :v="$desde" /><x-iglesia.f n="hasta" t="Hasta" tipo="date" :v="$hasta" /><x-iglesia.campo-select filtro />
    </x-iglesia.filtros>
    <x-iglesia.caja :t="$H[$tipo][0].': '.$lista->count()" :icono="$H[$tipo][1]" lista>
        @forelse($lista as $h)
            <a class="ig-fila" href="{{ route('iglesia.miembros.show', $h->miembro) }}"><x-iglesia.avatar :m="$h->miembro" class="size-12 text-sm" /><span class="ig-t"><b>{{ $h->miembro->nombreCompleto() }}</b><small>{{ \App\Support\Iglesia::nombreDe($h->miembro) }}</small>@if($h->detalle)<small>{{ $h->detalle }}</small>@endif</span><span class="ig-d"><b>{{ $h->fecha->format('d/m/Y') }}</b>{{ $h->miembro->estadoLegible() }}</span></a>
        @empty<x-iglesia.vacio :icono="$H[$tipo][1]" t="Nadie en este período" nota="Cambie las fechas o el tipo de movimiento." />@endforelse
    </x-iglesia.caja>
</x-iglesia.pagina>
