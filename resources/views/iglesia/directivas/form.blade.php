<x-iglesia.pagina :titulo="$d->exists ? 'Editar directiva' : 'Nueva directiva'" activo="igl-directivas" :volver="$d->exists ? route('iglesia.directivas.show', $d) : route('iglesia.directivas.index')">
    <form method="POST" action="{{ $d->exists ? route('iglesia.directivas.update', $d) : route('iglesia.directivas.store') }}" class="ig-form">@csrf @if($d->exists) @method('PUT') @endif
        <x-iglesia.seccion t="La directiva" icono="network" nota="Después de guardarla agrega a sus integrantes y, si quiere, un usuario para su presidente.">
            <x-iglesia.f n="nombre" t="Nombre" :v="$d->nombre" req maxlength="150" placeholder="Ej: Directiva de jóvenes" list="igl-dir" autocomplete="off" class="w2" /><datalist id="igl-dir">@foreach(\App\Support\Iglesia::DIRECTIVAS as $x)<option value="{{ $x }}">@endforeach</datalist>
            <div class="w2"><x-iglesia.campo-select :v="$d->campo_id" /></div>
            <x-iglesia.f n="desde" t="Desde" tipo="date" :v="$d->desde" /><x-iglesia.f n="hasta" t="Hasta" tipo="date" :v="$d->hasta" nota="Fin de su período." />
            <x-iglesia.f n="notas" t="Notas" tipo="textarea" filas="2" :v="$d->notas" class="w2" placeholder="Ej: se reúnen los sábados a las 4 pm" />
            @if($d->exists)<div class="w2"><x-interruptor name="activa" :marcado="$d->activa" texto="Directiva activa" /></div>@endif
        </x-iglesia.seccion>
        <div class="ig-pie"><x-ui.button :href="$d->exists ? route('iglesia.directivas.show', $d) : route('iglesia.directivas.index')" variant="secondary">Cancelar</x-ui.button><x-ui.button type="submit" icon="save">{{ $d->exists ? 'Guardar cambios' : 'Crear directiva' }}</x-ui.button></div>
    </form>
    @if($d->exists && \App\Support\Iglesia::esJefe())<form method="POST" action="{{ route('iglesia.directivas.destroy', $d) }}" data-pregunta="¿Borrar la directiva {{ $d->nombre }}?">@csrf @method('DELETE')<button class="text-sm font-semibold text-red-700 dark:text-red-300">Borrar directiva</button></form>@endif
</x-iglesia.pagina>
