@php
    use App\Services\Iglesia\Domingo;
    $max = max(1, $ultimos->max(fn ($c) => Domingo::total($c)) ?? 1);
    $prom = $ultimos->count() ? round($ultimos->avg(fn ($c) => Domingo::total($c))) : 0;
    $ult = $ultimos->last();
@endphp
<x-iglesia.pagina titulo="Asistencia dominical" activo="igl-asistencia">
    <x-slot name="acciones"><x-ui.button :href="route('iglesia.asistencia.create', request()->only('campo'))" icon="clipboard-check">Pasar lista</x-ui.button></x-slot>
    @if(\App\Support\Iglesia::campos()->isNotEmpty())<x-iglesia.filtros :buscar="false"><x-iglesia.campo-select filtro /></x-iglesia.filtros>@endif
    @if($ult)
        <div class="ig-kpis"><div class="ig-kpi fuerte"><span>Último domingo</span><b>{{ Domingo::total($ult) }}</b><small>{{ $ult->fecha->format('d/m/Y') }}</small></div><div class="ig-kpi"><span>Promedio</span><b>{{ $prom }}</b><small>{{ $ultimos->count() }} {{ $ultimos->count() === 1 ? 'domingo' : 'domingos' }}</small></div><div class="ig-kpi"><span>Visitas del último</span><b>{{ $ult->visitas }}</b></div><div class="ig-kpi"><span>Amigos del último</span><b>{{ $ult->amigos }}</b></div></div>
    @endif
    <div class="ig-cols">
        <div>
            @if($ultimos->count() > 1)<x-iglesia.caja t="Cómo va la asistencia" icono="chart-column"><div class="ig-grafica">@foreach($ultimos as $c)<a href="{{ route('iglesia.asistencia.show', $c) }}" title="{{ $c->fecha->format('d/m/Y') }}"><b>{{ Domingo::total($c) }}</b><i style="height:{{ round(Domingo::total($c) / $max * 100) }}%"></i><span>{{ $c->fecha->format('d/m') }}</span></a>@endforeach</div></x-iglesia.caja>@endif
            <x-iglesia.caja t="Listas guardadas" icono="clipboard-check" lista>
                @forelse($cultos as $c)<a class="ig-fila" href="{{ route('iglesia.asistencia.show', $c) }}"><span class="ig-ic"><x-icono name="calendar" /></span><span class="ig-t"><b>{{ ucfirst($c->fecha->locale('es')->translatedFormat('l j \d\e F')) }}</b><small>{{ $c::TIPOS[$c->tipo] ?? '' }} · {{ \App\Support\Iglesia::nombreDe($c) }}</small><small>{{ $c->miembros }} de la membresía · {{ $c->ninos }} niños · {{ $c->visitas }} visitas · {{ $c->amigos }} amigos</small></span><span class="ig-d"><b>{{ Domingo::total($c) }}</b>en total</span></a>
                @empty<x-iglesia.vacio icono="clipboard-check" t="Todavía no se ha pasado lista" nota="Cada domingo marque quién llegó. De las visitas y los amigos solo se anota cuántos fueron." :enlace="route('iglesia.asistencia.create')" boton="Pasar lista" />@endforelse
            </x-iglesia.caja>
            {{ $cultos->links() }}
        </div>
        <div><x-iglesia.caja t="Para visitar" icono="heart-handshake" lista :nota="'Faltaron los últimos '.Domingo::FALTAS.' domingos.'">@forelse($ausentes as $m)<a class="ig-fila" href="{{ \App\Support\Iglesia::puede('igl_miembros') ? route('iglesia.miembros.show', $m) : '#' }}"><x-iglesia.avatar :m="$m" class="size-11 text-xs" /><span class="ig-t"><b>{{ $m->nombreCompleto() }}</b><small>{{ $m->telefono ?: 'Sin teléfono' }}</small></span></a>@empty<p class="ig-cuerpo text-sm text-gray-500">Nadie lleva tres domingos seguidos faltando.</p>@endforelse</x-iglesia.caja></div>
    </div>
</x-iglesia.pagina>
