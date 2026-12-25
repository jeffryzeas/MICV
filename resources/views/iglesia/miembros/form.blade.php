@php
    use App\Support\Iglesia;
    $pastor = $como === 'pastor';
    $amigo = $como === 'amigo';
    $nuevo = !$m->exists;
    $titulo = $nuevo ? ($pastor ? 'Registrar al pastor' : 'Registrar '.mb_strtolower($nino ? 'como miembro a '.$nino->nombres : \App\Http\Controllers\Iglesia\MiembroController::COMO[$como][0])) : 'Editar a '.$m->nombreCompleto();
    // «Casado», «Casada» y «Casado(a)» son lo mismo en la lista.
    $civil = collect(Iglesia::ESTADO_CIVIL)->first(fn ($x) => $m->estado_civil && mb_strtolower(mb_substr($x, 0, 5)) === mb_strtolower(mb_substr($m->estado_civil, 0, 5))) ?? $m->estado_civil;
@endphp
<x-iglesia.pagina :titulo="$titulo" activo="igl-miembros" :volver="$nuevo ? route('iglesia.miembros.elegir') : route('iglesia.miembros.show', $m)">
    <form method="POST" enctype="multipart/form-data" action="{{ $nuevo ? route('iglesia.miembros.store') : route('iglesia.miembros.update', $m) }}" class="ig-form">
        @csrf @unless($nuevo) @method('PUT') @endunless
        @if($nino)<input type="hidden" name="nino_id" value="{{ $nino->id }}">@endif
        @if($pastor)<input type="hidden" name="pastor" value="1">@endif

        <x-iglesia.seccion t="Documento" icono="id-card" nota="Se comprueba mientras escribe. Con la cédula se llenan solos la fecha y el lugar de nacimiento.">
            <x-iglesia.documento :m="$m" />
        </x-iglesia.seccion>

        <x-iglesia.seccion t="Datos personales" icono="user">
            <div class="w2"><x-iglesia.foto :m="$m" /></div>
            <x-iglesia.nombre :m="$m" />
            <x-iglesia.sexo :v="$m->sexo" />
            <x-iglesia.f n="estado_civil" t="Estado civil" :v="$civil" vacio="Elija" :op="collect([...Iglesia::ESTADO_CIVIL, $civil])->filter()->unique()->mapWithKeys(fn ($x) => [$x => $x])->all()" />
            <x-iglesia.f n="profesion" t="Profesión u oficio" :v="$m->profesion" placeholder="Ej: maestra, albañil" />
            <div class="w2" data-si="estado_civil=casad*|uni*"><x-iglesia.persona n="conyuge_id" t="Esposo o esposa" libre="conyuge" :m="$m->conyugeMiembro" :valor-libre="$m->conyuge" ej="Ej: José Pérez" nota="Opcional. Si está en el sistema, quedan enlazados los dos." /></div>
        </x-iglesia.seccion>

        <x-iglesia.seccion t="Contacto" icono="phone">
            <x-iglesia.f n="telefono_codigo" t="Código de país" :v="$m->telefono_codigo ?: '+505'" :op="\App\Support\Pais::telefonos()" />
            <x-iglesia.f n="telefono" t="Teléfono" tipo="tel" :v="$m->telefono" placeholder="Ej: 8888 1234" />
            <x-iglesia.f n="correo" t="Correo" tipo="email" :v="$m->correo" placeholder="Ej: maria@correo.com" class="w2" />
            <x-iglesia.f n="direccion" t="Dirección" :v="$m->direccion" class="w2" placeholder="Ej: Barrio El Rosario, del parque 2 c. al sur" />
            <x-iglesia.f n="municipio" t="Municipio donde vive" :v="$m->municipio" placeholder="Ej: Estelí" />
            <x-iglesia.f n="departamento" t="Departamento" :v="$m->departamento" placeholder="Ej: Estelí" />
        </x-iglesia.seccion>

        <x-iglesia.seccion t="En la iglesia" icono="church" :nota="$amigo ? 'Cuando acepte a Cristo, anótelo en su ficha y pasará a catecúmeno.' : null">
            @unless($pastor)<div class="w2"><x-iglesia.campo-select :v="$m->campo_id" nota="Queda en la membresía de esta iglesia." /></div>@endunless
            @if($nuevo && !$pastor)
                <fieldset class="w2 min-w-0" data-estado-sugerido><legend class="label-campo">Se registra como</legend>
                    <div class="ig-opciones">@foreach(Iglesia::ESTADOS_AYUDA as $k => $t)<label class="ig-op"><input type="radio" name="estado" value="{{ $k }}" @checked(old('estado', $m->estado) === $k)><span><b>{{ Iglesia::ESTADOS[$k] }}</b><small>{{ $t }}</small></span></label>@endforeach</div>
                    <p class="mt-2 text-xs font-semibold text-emerald-700 dark:text-emerald-300" data-porque></p></fieldset>
            @endif
            @if(!$amigo || !$nuevo)
                <x-iglesia.f n="fecha_conversion" t="Aceptó a Cristo" tipo="date" :v="$m->fecha_conversion" max="{{ now()->toDateString() }}" />
                <x-iglesia.f n="fecha_ingreso" t="Ingresó a la iglesia" tipo="date" :v="$m->fecha_ingreso" max="{{ now()->toDateString() }}" />
                <x-iglesia.f n="bautizado_en" t="Bautismo en agua" tipo="date" :v="$m->bautizado_en" max="{{ now()->toDateString() }}" nota="Vacío si todavía no se bautiza." />
                <x-iglesia.f n="bautismo_lugar" t="Dónde se bautizó" :v="$m->bautismo_lugar" placeholder="Ej: Río Estelí" />
                <div class="min-w-0"><p class="label-campo">Bautismo del Espíritu Santo</p><input type="hidden" name="espiritu_santo" value="0"><x-interruptor name="espiritu_santo" :marcado="(bool) old('espiritu_santo', $m->espiritu_santo)" icono="flame" texto="Ya lo recibió" /></div>
                <div data-si="espiritu_santo=1"><x-iglesia.f n="espiritu_santo_en" t="¿Cuándo?" tipo="date" :v="$m->espiritu_santo_en" max="{{ now()->toDateString() }}" /></div>
                <x-iglesia.f n="procedencia" t="Viene de otra iglesia" :v="$m->procedencia" placeholder="Ej: Iglesia Betel, Managua" class="w2" />
                <x-iglesia.f n="ministerio" t="Ministerio o dones" :v="$m->ministerio" placeholder="Ej: alabanza, enseñanza" class="w2" />
            @endif
            @if(Iglesia::esJefe())<x-iglesia.f n="notas" t="Notas pastorales" tipo="textarea" :v="$m->notas" class="w2" nota="Se guardan cifradas y solo las ve el encargado." />@endif
        </x-iglesia.seccion>

        <div class="ig-pie"><x-ui.button :href="$nuevo ? route('iglesia.miembros.index') : route('iglesia.miembros.show', $m)" variant="secondary">Cancelar</x-ui.button><x-ui.button type="submit" icon="save">{{ $nuevo ? 'Registrar' : 'Guardar cambios' }}</x-ui.button></div>
    </form>
</x-iglesia.pagina>
