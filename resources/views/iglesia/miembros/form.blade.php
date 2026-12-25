<x-iglesia.pagina :titulo="$m->exists ? 'Editar a '.$m->nombreCompleto() : 'Registrar miembro'" activo="igl-miembros">
    <x-slot name="acciones"><x-ui.button :href="$m->exists ? route('iglesia.miembros.show', $m) : route('iglesia.miembros.index')" variant="secondary" icon="arrow-left">Volver</x-ui.button></x-slot>
    <form method="POST" enctype="multipart/form-data" action="{{ $m->exists ? route('iglesia.miembros.update', $m) : route('iglesia.miembros.store') }}" class="space-y-5">
        @csrf @if($m->exists) @method('PUT') @endif @if($nino)<input type="hidden" name="nino_id" value="{{ $nino->id }}">@endif
        <x-ui.panel title="Documento y foto" icon="id-card">
            <div class="grid gap-5 lg:grid-cols-[auto_1fr]">
                <x-iglesia.foto :m="$m" />
                <div>
                    <div class="grid gap-4 sm:grid-cols-3">
                        <x-iglesia.f n="pais" t="País del documento" :v="$m->pais ?: 'NI'" :op="collect(\App\Support\Pais::paraJs())->map(fn ($p, $k) => \App\Support\Pais::de($k)['nombre'])->all()" data-doc-pais />
                        <x-iglesia.f n="tipo_documento" t="Tipo" :v="$m->tipo_documento ?: 'cedula'" :op="\App\Support\Pais::de(old('pais', $m->pais ?: 'NI'))['documentos']" data-doc-tipo />
                        <x-iglesia.f n="numero_documento" t="Número" :v="$m->documentoFormateado()" autocomplete="off" data-doc-numero data-ignorar="{{ $m->cliente_id }}" />
                    </div>
                    <p class="mt-1 text-xs text-gray-500" data-doc-ayuda></p>
                    <div class="live-status" data-doc-estado role="status"></div>
                </div>
            </div>
        </x-ui.panel>
        <x-ui.panel title="Datos personales" icon="user">
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <x-iglesia.f n="primer_nombre" t="Primer nombre" :v="$m->primer_nombre" req maxlength="60" /><x-iglesia.f n="segundo_nombre" t="Segundo nombre" :v="$m->segundo_nombre" maxlength="60" />
                <x-iglesia.f n="primer_apellido" t="Primer apellido" :v="$m->primer_apellido" req maxlength="60" /><x-iglesia.f n="segundo_apellido" t="Segundo apellido" :v="$m->segundo_apellido" maxlength="60" />
                <x-iglesia.f n="sexo" t="Sexo" :v="$m->sexo" vacio="Elija" :op="['M' => 'Masculino', 'F' => 'Femenino']" req /><x-iglesia.f n="fecha_nacimiento" t="Fecha de nacimiento" tipo="date" :v="$m->fecha_nacimiento" data-doc-nacimiento nota="Con cédula se llena sola." />
                <x-iglesia.f n="estado_civil" t="Estado civil" :v="$m->estado_civil" vacio="—" :op="collect(['Soltero(a)', 'Casado(a)', 'Unión libre', 'Divorciado(a)', 'Viudo(a)', $m->estado_civil])->filter()->unique()->mapWithKeys(fn ($x) => [$x => $x])->all()" />
                <x-iglesia.persona n="conyuge_id" t="Cónyuge" libre="conyuge" :m="$m->conyugeMiembro" :valor-libre="$m->conyuge" />
                <x-iglesia.f n="telefono_codigo" t="Código de país" :v="$m->telefono_codigo ?: '+505'" :op="\App\Support\Pais::telefonos()" /><x-iglesia.f n="telefono" t="Teléfono" tipo="tel" :v="$m->telefono" /><x-iglesia.f n="correo" t="Correo" tipo="email" :v="$m->correo" /><x-iglesia.f n="profesion" t="Profesión u oficio" :v="$m->profesion" />
                <x-iglesia.f n="direccion" t="Dirección" :v="$m->direccion" class="sm:col-span-2" /><x-iglesia.f n="municipio" t="Municipio" :v="$m->municipio" /><x-iglesia.f n="departamento" t="Departamento" :v="$m->departamento" />
            </div>
        </x-ui.panel>
        <x-ui.panel title="Vida en la iglesia" icon="church">
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                @unless($m->exists)<x-iglesia.f n="estado" t="Entra como" :v="$m->estado" :op="['activo' => 'Miembro activo', 'catecumeno' => 'Catecúmeno', 'pasivo' => 'Miembro pasivo']" req />@endunless
                <x-iglesia.campo-select :v="$m->campo_id" />
                <x-iglesia.f n="fecha_conversion" t="Aceptó a Cristo" tipo="date" :v="$m->fecha_conversion" /><x-iglesia.f n="fecha_ingreso" t="Ingresó a la iglesia" tipo="date" :v="$m->fecha_ingreso" />
                <x-iglesia.f n="procedencia" t="Viene de otra iglesia" :v="$m->procedencia" placeholder="Nombre de la iglesia" /><x-iglesia.f n="bautizado_en" t="Bautismo en agua" tipo="date" :v="$m->bautizado_en" /><x-iglesia.f n="bautismo_lugar" t="Lugar del bautismo" :v="$m->bautismo_lugar" />
                <div><p class="label-campo">Bautismo del Espíritu Santo</p><input type="hidden" name="espiritu_santo" value="0"><x-interruptor name="espiritu_santo" :marcado="(bool) old('espiritu_santo', $m->espiritu_santo)" icono="flame" texto="Lo recibió" /></div>
                <x-iglesia.f n="espiritu_santo_en" t="¿Cuándo lo recibió?" tipo="date" :v="$m->espiritu_santo_en" /><x-iglesia.f n="ministerio" t="Ministerio o dones" :v="$m->ministerio" class="sm:col-span-2" placeholder="Ej: alabanza, enseñanza" />
            </div>
            @if(\App\Support\Iglesia::esJefe())<x-iglesia.f n="notas" t="Notas pastorales (solo las ve el encargado)" tipo="textarea" :v="$m->notas" class="mt-4" />@endif
        </x-ui.panel>
        <x-ui.panel title="Mi CV" icon="file-text">
            <x-interruptor name="en_micv" :marcado="(bool) old('en_micv', !$m->exists || $m->cliente_id)" icono="file-text" texto="También en Mi CV, para poder hacerle su currículum" nota="Necesita documento y tener 16 años o más. Solo pasan sus datos personales, con permiso de la persona; su vida en la iglesia no se comparte." />
        </x-ui.panel>
        <div class="flex justify-end"><x-ui.button type="submit" icon="save">{{ $m->exists ? 'Guardar cambios' : 'Registrar miembro' }}</x-ui.button></div>
    </form>
    @push('scripts')<script>window.IGL_DOC = { url: @json(route('api.consultar-documento')), paises: @json(\App\Support\Pais::paraJs()), ayuda: @json(\App\Support\Documentos::ayudas()) };</script>@endpush
</x-iglesia.pagina>
