@php($ve = \App\Support\Iglesia::puede('igl_miembros'))
<x-iglesia.pagina :titulo="$n->exists ? 'Editar a '.$n->nombreCompleto() : 'Registrar niño'" activo="igl-ninos" :volver="$n->exists ? route('iglesia.ninos.show', $n) : route('iglesia.ninos.index')">
    <form method="POST" enctype="multipart/form-data" action="{{ $n->exists ? route('iglesia.ninos.update', $n) : route('iglesia.ninos.store') }}" class="ig-form">@csrf @if($n->exists) @method('PUT') @endif
        <x-iglesia.seccion t="El niño" icono="baby" nota="Si tiene el código del certificado de nacimiento, escríbalo primero: puede llenar la fecha y el lugar.">
            <div class="w2 min-w-0" data-doc-caja>
                <x-iglesia.f n="codigo_nacimiento" t="Código del certificado de nacimiento" :v="$n->codigo_nacimiento" autocomplete="off" autocapitalize="characters" placeholder="Ej: 001-230818-0012A" data-doc-numero data-doc-fijo="partida_nacimiento" nota="Opcional. Se guarda cifrado. Sin él, el sistema le asigna un código de la iglesia." />
                <div class="live-status" data-doc-estado role="status" aria-live="polite"></div>
            </div>
            <x-iglesia.f n="nombres" t="Nombres" :v="$n->nombres" req placeholder="Ej: Mateo José" /><x-iglesia.f n="apellidos" t="Apellidos" :v="$n->apellidos" req placeholder="Ej: Rivas Soto" />
            <x-iglesia.f n="fecha_nacimiento" t="Fecha de nacimiento" tipo="date" :v="$n->fecha_nacimiento" req max="{{ now()->toDateString() }}" /><x-iglesia.f n="lugar_nacimiento" t="Lugar de nacimiento" :v="$n->lugar_nacimiento" placeholder="Ej: Estelí, Estelí" />
            <x-iglesia.sexo :v="$n->sexo" nino />
            <div class="w2"><x-iglesia.foto :m="$n" ruta="iglesia.ninos.foto" t="Foto (con permiso de los papás)" icono="baby" /></div>
        </x-iglesia.seccion>
        <x-iglesia.seccion t="Familia" icono="users" nota="Si la mamá o el papá están registrados, búsquelos: el niño aparecerá en su ficha.">
            @if($ve)<x-iglesia.persona n="madre_id" t="Mamá" libre="madre" :m="$n->madreMiembro" :valor-libre="$n->madre" ej="Ej: Ana Soto" /><x-iglesia.persona n="padre_id" t="Papá" libre="padre" :m="$n->padreMiembro" :valor-libre="$n->padre" ej="Ej: Luis Rivas" />
            @else<x-iglesia.f n="madre" t="Mamá" :v="$n->madre" placeholder="Ej: Ana Soto" /><x-iglesia.f n="padre" t="Papá" :v="$n->padre" placeholder="Ej: Luis Rivas" />@endif
            <x-iglesia.f n="responsable" t="Responsable" :v="$n->responsable" placeholder="Ej: su abuela, Rosa Soto" nota="Vacío: la mamá o el papá." /><x-iglesia.f n="parentesco" t="Parentesco" :v="$n->parentesco" placeholder="Ej: Abuela" />
            <x-iglesia.f n="telefono" t="Teléfono" tipo="tel" :v="$n->telefono" placeholder="Ej: 8888 1234" /><x-iglesia.f n="retiran" t="También puede retirarlo" :v="$n->retiran" placeholder="Ej: su tía Marta" />
            <x-iglesia.f n="direccion" t="Dirección" :v="$n->direccion" class="w2" placeholder="Ej: Barrio Nuevo, casa 12" />
        </x-iglesia.seccion>
        <x-iglesia.seccion t="En la iglesia" icono="church">
            @if($clases->isNotEmpty() || \App\Support\Iglesia::soloSusClases())
                <div class="min-w-0"><label for="clase" class="label-campo">Clase</label><select id="clase" name="clase_id" class="campo" data-clase-edad @required(\App\Support\Iglesia::soloSusClases())><option value="">Sin clase</option>@foreach($clases as $c)<option value="{{ $c->id }}" data-desde="{{ $c->edad_desde }}" data-hasta="{{ $c->edad_hasta }}" data-campo="{{ $c->campo_id }}" @selected((string) old('clase_id', $n->clase_id) === (string) $c->id)>{{ $c->nombre }} ({{ $c->edades() }})</option>@endforeach</select><p class="mt-1.5 text-xs text-gray-500">Se elige sola según la edad.</p>@error('clase_id')<p class="mt-1 text-xs font-semibold text-red-700">{{ $message }}</p>@enderror</div>
            @endif
            <x-iglesia.campo-select :v="$n->campo_id" />
            <x-iglesia.f n="presentado_en" t="Presentado al Señor" tipo="date" :v="$n->presentado_en" max="{{ now()->toDateString() }}" /><x-iglesia.f n="acepto_en" t="Aceptó a Cristo" tipo="date" :v="$n->acepto_en" max="{{ now()->toDateString() }}" />
            <x-iglesia.f n="salud" t="Alergias o cuidados de salud" tipo="textarea" filas="2" :v="$n->salud" class="w2" placeholder="Ej: alergia al maní" nota="Se guarda cifrado." />
            <x-iglesia.f n="notas" t="Notas" tipo="textarea" filas="2" :v="$n->notas" class="w2" />
            @if($n->exists)<div class="w2"><x-interruptor name="activo" :marcado="$n->activo" texto="Sigue asistiendo" /></div>@endif
        </x-iglesia.seccion>
        <div class="ig-pie"><x-ui.button :href="$n->exists ? route('iglesia.ninos.show', $n) : route('iglesia.ninos.index')" variant="secondary">Cancelar</x-ui.button><x-ui.button type="submit" icon="save">{{ $n->exists ? 'Guardar cambios' : 'Registrar niño' }}</x-ui.button></div>
    </form>
</x-iglesia.pagina>
