@php($I = \App\Support\Iglesia::class)
<x-iglesia.pagina titulo="Directivas y cargos" activo="igl-directivas">
    <x-slot name="acciones"><x-ui.button :href="route('iglesia.cargos.create')" variant="secondary" icon="user-check">Asignar cargo</x-ui.button><x-ui.button :href="route('iglesia.directivas.create')" icon="plus">Nueva directiva</x-ui.button></x-slot>
    @if($I::campos()->isNotEmpty())<x-iglesia.filtros :buscar="false"><x-iglesia.campo-select filtro /></x-iglesia.filtros>@endif
    <div class="ig-gente">
        @forelse($directivas as $d)
            @php($pre = $d->presidente())
            <a href="{{ route('iglesia.directivas.show', $d) }}" class="ig-caja block {{ $d->activa ? '' : 'opacity-60' }}">
                <span class="ig-fila"><span class="ig-ic"><x-icono name="network" /></span><span class="ig-t"><b>{{ $d->nombre }}</b><small>{{ $I::nombreDe($d) }}{{ $d->periodo() ? ' · '.$d->periodo() : '' }}{{ $d->activa ? '' : ' · Terminada' }}</small></span></span>
                <span class="ig-fila">@if($pre)<x-iglesia.avatar :m="$pre" class="size-10 text-xs" /><span class="ig-t"><b>{{ $pre->nombreCompleto() }}</b><small>{{ $pre->pivot->cargo }}</small></span>@else<span class="ig-t"><small>Sin presidente todavía</small></span>@endif<span class="ig-d"><b>{{ $d->integrantes->count() }}</b>{{ $d->integrantes->count() === 1 ? 'integrante' : 'integrantes' }}</span></span>
            </a>
        @empty<section class="ig-caja col-span-full"><x-iglesia.vacio icono="network" t="Todavía no hay directivas" nota="Damas, jóvenes, caballeros, junta directiva… Cada una con sus integrantes, su dinero y sus actas." :enlace="route('iglesia.directivas.create')" boton="Crear la primera" /></section>@endforelse
    </div>
    <x-iglesia.caja t="Cargos de la iglesia" icono="user-check" lista :enlace="route('iglesia.cargos.create')" ver="Asignar cargo">
        @forelse($cargos as $c)
            <div class="ig-fila"><x-iglesia.avatar :m="$c->miembro" class="size-12 text-sm" /><span class="ig-t"><b>{{ $c->miembro->nombreCompleto() }}</b><small>{{ $c->cargo }} · {{ $I::nombreDe($c) }}{{ $c->desde ? ' · desde el '.$c->desde->format('d/m/Y') : '' }}</small></span>
                <form method="POST" action="{{ route('iglesia.cargos.terminar', $c) }}" data-pregunta="¿{{ $c->miembro->nombreCompleto() }} termina su cargo de {{ mb_strtolower($c->cargo) }}?">@csrf<button class="btn btn-sec !min-h-0 !py-1.5 text-xs">Terminar</button></form></div>
        @empty<p class="ig-cuerpo text-sm text-gray-500">Diáconos, maestros, líder de alabanza, tesorero… Al pastor se le registra en Miembros.</p>@endforelse
    </x-iglesia.caja>
</x-iglesia.pagina>
