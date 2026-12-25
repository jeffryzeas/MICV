@php
    use App\Support\Iglesia;
    [$titulo, $menu, $ic, $ruta] = $def;
    $con = fn ($x) => array_filter(['campo' => $campo] + $x);
    $prox = Iglesia::domingo();
@endphp
<x-iglesia.pagina :titulo="$titulo" :activo="$menu">
    <x-slot name="acciones">
        @if($rol)<x-ui.button :href="route($ruta.'.index', $con(['fecha' => $fecha->toDateString(), 'formato' => 'pdf']))" target="_blank" variant="secondary" icon="printer">Imprimir</x-ui.button>@endif
        <x-ui.button :href="route($ruta.'.edit', $con(['fecha' => $fecha->toDateString()]))" icon="pencil">{{ $rol ? 'Cambiar' : 'Asignar' }}</x-ui.button>
    </x-slot>
    @if(Iglesia::campos()->isNotEmpty())<form method="GET" class="ig-filtros" data-auto><input type="hidden" name="fecha" value="{{ $fecha->toDateString() }}"><x-iglesia.f n="campo" t="Iglesia" :v="$campo" :vacio="Iglesia::perfil()->nombreIglesia()" :op="Iglesia::campos()->pluck('nombre', 'id')->all()" /></form>@endif
    <div class="ig-fechas"><a href="{{ route($ruta.'.index', $con(['fecha' => $fecha->copy()->subWeek()->toDateString()])) }}" aria-label="Semana anterior"><x-icono name="chevron-left" class="size-6" /></a><div><small>{{ $fecha->isSameDay($prox) ? 'Próximo domingo' : ($fecha->lt($prox) ? 'Ya pasó' : 'Más adelante') }}</small><b>{{ ucfirst($fecha->locale('es')->translatedFormat('l j \d\e F')) }}</b></div><a href="{{ route($ruta.'.index', $con(['fecha' => $fecha->copy()->addWeek()->toDateString()])) }}" aria-label="Semana siguiente"><x-icono name="chevron-right" class="size-6" /></a></div>
    @if($rol)
        <div class="ig-roles">@foreach($rol->tareas as $t)<div class="ig-rol {{ $t->quien() ? '' : 'falta' }}">@if($t->miembro)<x-iglesia.avatar :m="$t->miembro" class="size-12 text-sm" />@else<span class="ig-ic" style="--c:#6b7280"><x-icono :name="$t->nombre ? 'user-round' : 'circle-help'" /></span>@endif<span class="min-w-0"><small>{{ $t->tarea }}</small><b>{{ $t->quien() ?: 'Por asignar' }}</b></span></div>@endforeach</div>
        @if($rol->nota)<p class="ig-dicho"><x-icono name="info" /><span>{{ $rol->nota }}</span></p>@endif
        <div class="flex flex-wrap gap-2"><a class="btn btn-pri" target="_blank" rel="noopener" href="https://wa.me/?text={{ rawurlencode($texto) }}"><x-icono name="message-circle" class="size-4" />Enviar por WhatsApp</a><button type="button" class="btn btn-sec" data-copiar="{{ $texto }}"><x-icono name="copy" class="size-4" />Copiar el mensaje</button></div>
    @else
        <section class="ig-caja"><div class="ig-vacio"><x-icono :name="$ic" /><b>{{ $clase === 'aseo' ? 'Todavía no hay equipo de aseo' : 'Todavía no se han repartido los privilegios' }}</b><p>El sistema puede repartirlos solo, empezando por quien lleva más tiempo sin que le toque.</p><div class="mt-2 flex flex-wrap justify-center gap-2"><a class="btn btn-pri" href="{{ route($ruta.'.edit', $con(['fecha' => $fecha->toDateString(), 'repartir' => 1])) }}"><x-icono name="wand-sparkles" class="size-4" />Repartir automáticamente</a><a class="btn btn-sec" href="{{ route($ruta.'.edit', $con(['fecha' => $fecha->toDateString()])) }}">Asignar a mano</a></div></div></section>
    @endif
    @if($otros->isNotEmpty())<x-iglesia.caja t="Otras fechas" icono="history" lista>@foreach($otros as $o)<a class="ig-fila" href="{{ route($ruta.'.index', $con(['fecha' => $o->fecha->toDateString()])) }}"><span class="ig-t"><b>{{ ucfirst($o->fecha->locale('es')->translatedFormat('l j \d\e F')) }}</b><small>{{ \Illuminate\Support\Str::limit($o->tareas->map(fn ($t) => $t->tarea.': '.($t->quien() ?: 'por asignar'))->implode(' · '), 160) }}</small></span></a>@endforeach</x-iglesia.caja>@endif
</x-iglesia.pagina>
