@php
    [$titulo, $menu, $ic, $ruta, $que] = $def;
    $sug = $clase === 'aseo' ? \App\Support\Iglesia::ASEO : \App\Support\Iglesia::PRIVILEGIOS;
    $p = array_filter(['campo' => $campo, 'fecha' => $fecha->toDateString()]);
    $viejas = old('filas');
    $lista = $viejas ? array_map(fn ($f) => ['tarea' => $f['tarea'] ?? '', 'm' => null, 'nombre' => $f['nombre'] ?? null], array_values($viejas)) : $filas;
@endphp
<x-iglesia.pagina :titulo="$titulo" :activo="$menu" :volver="route($ruta.'.index', $p)" :nota="ucfirst($fecha->locale('es')->translatedFormat('l j \d\e F \d\e Y')).($campo ? ' · '.\App\Models\Iglesia\Campo::find($campo)?->nombre : '')">
    <x-slot name="acciones"><x-ui.button :href="route($ruta.'.edit', $p + ['repartir' => 1])" variant="secondary" icon="wand-sparkles">Repartir automáticamente</x-ui.button></x-slot>
    @if($repartido)<p class="ig-dicho"><x-icono name="wand-sparkles" /><span>Repartido empezando por quien lleva más tiempo sin servir. Revíselo, cambie lo que quiera y guarde.</span></p>@endif
    <form method="POST" action="{{ route($ruta.'.store') }}" class="ig-form">@csrf<input type="hidden" name="campo_id" value="{{ $campo }}">
        <section class="ig-caja"><div class="ig-cuerpo">
            <div class="max-w-xs"><x-iglesia.f n="fecha" t="Para el día" tipo="date" :v="$fecha" req /></div>
            <div data-filas class="mt-3">
                @foreach($lista as $k => $f)<div class="ig-renglon" data-fila><x-iglesia.f :n="'filas['.$k.'][tarea]'" :t="$que" :v="$f['tarea']" list="igl-tareas" maxlength="80" autocomplete="off" /><x-iglesia.persona :n="'filas['.$k.'][miembro_id]'" t="Le toca a" :libre="'filas['.$k.'][nombre]'" :m="$f['m']" :valor-libre="$f['nombre']" ej="Busque o escriba el nombre" /><button type="button" data-quitar-fila aria-label="Quitar renglón"><x-icono name="x" class="size-4" /></button></div>@endforeach
            </div>
            <button type="button" class="btn btn-sec mt-3" data-otra-fila><x-icono name="plus" class="size-4" />{{ $clase === 'aseo' ? 'Otra área' : 'Otro privilegio' }}</button>
            <datalist id="igl-tareas">@foreach($sug as $s)<option value="{{ $s }}">@endforeach</datalist>
            <x-iglesia.f n="nota" t="Nota (opcional)" tipo="textarea" filas="2" :v="$rol?->nota" class="mt-4" :placeholder="$clase === 'aseo' ? 'Ej: llegar el sábado a las 3 pm' : 'Ej: ayuno a las 8 am'" />
        </div></section>
        <div class="ig-pie"><x-ui.button :href="route($ruta.'.index', $p)" variant="secondary">Cancelar</x-ui.button><x-ui.button type="submit" icon="save">Guardar</x-ui.button></div>
    </form>
</x-iglesia.pagina>
