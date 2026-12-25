<x-iglesia.pagina :titulo="$c->exists ? 'Editar '.$c->nombre : 'Nuevo campo'" activo="igl-campos" :volver="$c->exists ? route('iglesia.campos.show', $c) : route('iglesia.campos.index')">
    <form method="POST" enctype="multipart/form-data" action="{{ $c->exists ? route('iglesia.campos.update', $c) : route('iglesia.campos.store') }}" class="ig-form">@csrf @if($c->exists) @method('PUT') @endif
        <x-iglesia.seccion t="El campo" icono="map-pinned" nota="El nombre aparece en la ficha de cada miembro y en sus documentos.">
            <x-iglesia.f n="nombre" t="Nombre del campo" :v="$c->nombre" req maxlength="150" placeholder="Ej: Iglesia El Rosario" class="w2" />
            <x-iglesia.f n="direccion" t="Dirección o comunidad" :v="$c->direccion" class="w2" placeholder="Ej: comunidad El Rosario, km 12 carretera al norte" />
            <x-iglesia.f n="municipio" t="Municipio" :v="$c->municipio" placeholder="Ej: Condega" /><x-iglesia.f n="departamento" t="Departamento" :v="$c->departamento" placeholder="Ej: Estelí" />
            <x-iglesia.f n="telefono" t="Teléfono" tipo="tel" :v="$c->telefono" placeholder="Ej: 2715 0000" /><x-iglesia.f n="fundado_en" t="Fundado el" tipo="date" :v="$c->fundado_en" max="{{ now()->toDateString() }}" />
            <x-iglesia.f n="horarios" t="Horarios de culto" :v="$c->horarios" class="w2" placeholder="Ej: miércoles 6 pm y domingos 9 am" />
            @if($c->exists)<div class="w2"><x-interruptor name="activo" :marcado="$c->activo" texto="Campo activo" /></div>@endif
        </x-iglesia.seccion>
        @unless($c->exists)<x-iglesia.obrero :req="false" />@endunless
        <div class="ig-pie"><x-ui.button :href="$c->exists ? route('iglesia.campos.show', $c) : route('iglesia.campos.index')" variant="secondary">Cancelar</x-ui.button><x-ui.button type="submit" icon="save">{{ $c->exists ? 'Guardar cambios' : 'Crear campo' }}</x-ui.button></div>
    </form>
    @if($c->exists && \App\Support\Iglesia::esJefe())<form method="POST" action="{{ route('iglesia.campos.destroy', $c) }}" data-pregunta="¿Borrar este campo?">@csrf @method('DELETE')<button class="text-sm font-semibold text-red-700 dark:text-red-300">Borrar campo</button></form>@endif
</x-iglesia.pagina>
