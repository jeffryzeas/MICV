<x-iglesia.pagina titulo="Clases y maestros" activo="igl-clases">
    @unless(\App\Support\Iglesia::soloSusClases())<x-slot name="acciones"><x-ui.button :href="route('iglesia.clases.create')" icon="plus">Nueva clase</x-ui.button></x-slot>
    @endunless
    @if(\App\Support\Iglesia::campos()->isNotEmpty())<x-iglesia.filtros :buscar="false"><x-iglesia.campo-select filtro /></x-iglesia.filtros>@endif
    @if($sinClase)<p class="ig-dicho"><x-icono name="triangle-alert" /><span>Hay {{ $sinClase }} {{ $sinClase === 1 ? 'niño' : 'niños' }} sin clase. <a class="font-semibold underline" href="{{ route('iglesia.ninos.index', ['clase' => 0]) }}">Verlos</a></span></p>@endif
    <div class="ig-gente">
        @forelse($clases as $c)
            <section class="ig-caja {{ $c->activa ? '' : 'opacity-60' }}">
                <div class="ig-fila"><span class="ig-ic"><x-icono name="school" /></span><span class="ig-t"><b>{{ $c->nombre }}{{ $c->activa ? '' : ' (terminada)' }}</b><small>{{ $c->edades() }}{{ $c->horario ? ' · '.$c->horario : '' }}</small><small>{{ \App\Support\Iglesia::nombreDe($c) }}</small></span><span class="ig-d"><b>{{ $c->ninos_count }}</b>{{ $c->ninos_count === 1 ? 'niño' : 'niños' }}</span></div>
                <div class="ig-fila">@if($c->maestro)<x-iglesia.avatar :m="$c->maestro" class="size-10 text-xs" /><span class="ig-t"><b>{{ $c->maestro->nombreCompleto() }}</b><small>{{ $c->maestro->g('Maestro', 'Maestra') }}{{ $c->maestroUsuario ? ' · entra con '.$c->maestroUsuario->usuario : '' }}</small></span>@else<span class="ig-t"><small>{{ $c->maestroUsuario ? 'A cargo de '.$c->maestroUsuario->name : 'Sin maestro asignado' }}</small></span>@endif</div>
                <div class="ig-cuerpo flex flex-wrap gap-2"><a class="btn btn-pri" href="{{ route('iglesia.clases.asistencia', $c) }}"><x-icono name="clipboard-check" class="size-4" />Pasar lista</a><a class="btn btn-sec" href="{{ route('iglesia.ninos.index', ['clase' => $c->id]) }}">Ver niños</a>@unless(\App\Support\Iglesia::soloSusClases())<a class="btn btn-sec" href="{{ route('iglesia.clases.edit', $c) }}">Editar</a>@endunless</div>
            </section>
        @empty<section class="ig-caja col-span-full"><x-iglesia.vacio icono="school" t="Todavía no hay clases" nota="Cree una por edades y asígnele su maestro. Los niños se acomodan solos según su edad." /></section>@endforelse
    </div>
</x-iglesia.pagina>
