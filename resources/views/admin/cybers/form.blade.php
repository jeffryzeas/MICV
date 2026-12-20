@php($editando = $cyber->exists)
<x-layout :titulo="$editando ? 'Editar negocio' : 'Registrar negocio'" activo="cybers">
    <div class="page-heading">
        <p class="text-sm text-gray-500">Datos generales, módulos habilitados e identidad visual.</p><x-ui.button :href="route('admin.cybers.index')"
            variant="secondary" icon="arrow-left">Volver a negocios</x-ui.button>
    </div>
    <form method="POST" enctype="multipart/form-data"
        action="{{ $editando ? route('admin.cybers.update', $cyber) : route('admin.cybers.store') }}" class="space-y-5">@csrf @if ($editando)
            @method('PUT')
        @endif
        <input type="hidden" name="activo" value="0">
        <x-ui.panel title="Datos del negocio" icon="building-2"
            description="El país define los valores iniciales de moneda. Revise los impuestos antes de operar.">
            <div class="grid grid-cols-1 gap-5 sm:grid-cols-2 xl:grid-cols-3">
                <x-ui.field label="Código" for="negocio-codigo"><input id="negocio-codigo" class="campo uppercase font-mono" name="codigo"
                        value="{{ old('codigo', $cyber->codigo) }}" maxlength="20" required></x-ui.field><x-ui.field label="Nombre comercial"
                    for="negocio-nombre" class="sm:col-span-2"><input id="negocio-nombre" class="campo" name="nombre"
                        value="{{ old('nombre', $cyber->nombre) }}" maxlength="120" required placeholder="Nombre del negocio"></x-ui.field>
                <x-ui.field label="Tipo de negocio" for="negocio-tipo"><select id="negocio-tipo" class="campo" name="tipo_negocio"
                        required>
                        @foreach (\App\Support\Negocios::TIPOS as $key => $label)
                            <option value="{{ $key }}" @selected(old('tipo_negocio', $cyber->tipo_negocio ?? 'comercio') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </x-ui.field>
                <x-ui.field label="Naturaleza" for="negocio-naturaleza"><select id="negocio-naturaleza" class="campo" name="naturaleza"
                        required>
                        <option value="natural" @selected(old('naturaleza', $cyber->naturaleza) === 'natural')>Persona natural</option>
                        <option value="juridica" @selected(old('naturaleza', $cyber->naturaleza) === 'juridica')>Persona jurídica</option>
                    </select></x-ui.field>
                <x-ui.field label="País y moneda inicial" for="negocio-pais"><select class="campo" name="pais" id="negocio-pais"
                        required>
                        @foreach (\App\Support\PosPaises::PAISES as $key => $values)
                            <option value="{{ $key }}" @selected(old('pais', $cyber->pais ?? 'NI') === $key)>{{ \App\Support\Pais::de($key)['nombre'] }} ·
                                {{ $values[0] }} {{ $values[1] }}</option>
                        @endforeach
                    </select>
                </x-ui.field>
                @foreach (['identificacion_fiscal' => 'Identificación fiscal', 'telefono' => 'Teléfono', 'correo' => 'Correo electrónico'] as $campo => $label)
                    <x-ui.field :label="$label" :for="'negocio-' . $campo"><input id="negocio-{{ $campo }}" class="campo"
                            name="{{ $campo }}" type="{{ $campo === 'correo' ? 'email' : 'text' }}"
                            value="{{ old($campo, $cyber->$campo) }}" maxlength="{{ $campo === 'correo' ? 150 : 50 }}"></x-ui.field>
                @endforeach
                <x-ui.field label="Dirección" for="negocio-direccion" class="sm:col-span-2 xl:col-span-3"><input id="negocio-direccion"
                        class="campo" name="direccion" value="{{ old('direccion', $cyber->direccion) }}" maxlength="255"></x-ui.field>
            </div>
        </x-ui.panel>
        <x-ui.panel title="Módulos y funcionamiento" icon="layout-dashboard">
            <div class="form-grid"><label>Uso principal<select class="campo" name="perfil_uso" id="negocio-perfil" required>
                        @foreach (\App\Support\Negocios::PERFILES as $key => $label)
                            <option value="{{ $key }}" @selected(old('perfil_uso', $cyber->perfil_uso ?? 'integral') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <div class="rounded-lg border border-gray-200 bg-gray-50 p-3 text-sm text-gray-500">Los usuarios solo podrán utilizar los
                    módulos habilitados para este negocio.</div>
            </div>
            <fieldset class="mt-5 rounded-lg border border-gray-200 p-4" id="negocio-modulos">
                <legend class="px-1 text-sm font-semibold text-azul-950">Módulos personalizados</legend>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
                    @foreach (\App\Support\Negocios::MODULOS as $key => $label)
                        <label class="flex items-start gap-2 text-sm"><input class="casilla mt-0.5" type="checkbox" name="modulos[]"
                                value="{{ $key }}" @checked(in_array($key, old('modulos', $cyber->modulos ?? array_keys(\App\Support\Negocios::MODULOS)), true))><span>{{ $label }}</span></label>
                    @endforeach
                </div>
            </fieldset><label class="mt-5 flex items-start gap-2 text-sm"><input class="casilla mt-0.5" type="checkbox"
                    name="contabilidad_pos" value="1" @checked(old('contabilidad_pos', $cyber->contabilidad_pos))><span>Vincular las ventas nuevas del POS con
                    ingresos y gastos<small class="mt-1 block text-xs text-gray-500">Requiere ambos módulos. No importa ventas anteriores ni
                        registra automáticamente compras o gastos.</small></span></label>
        </x-ui.panel>
        <x-ui.panel title="Módulos de reciclaje (REI)" icon="recycle">
            <p class="mb-3 text-sm text-gray-500">Para recicladoras: active solo los módulos que usa este negocio. Su encargado después le da permiso a su personal en <b>Equipo</b>.</p>
            <div class="mb-3 flex flex-wrap gap-2">
                <button type="button" class="btn btn-sec !min-h-0 !py-1.5 text-xs" onclick="document.querySelectorAll('[name=\'modulos_reciclaje[]\']').forEach(c => c.checked = true)">Marcar todos</button>
                <button type="button" class="btn btn-sec !min-h-0 !py-1.5 text-xs" onclick="document.querySelectorAll('[name=\'modulos_reciclaje[]\']').forEach(c => c.checked = false)">Ninguno</button>
            </div>
            @foreach (\App\Support\Reciclaje::GRUPOS as $grupo => $claves)
                <fieldset class="mb-3 rounded-lg border border-gray-200 p-4">
                    <legend class="px-1 text-sm font-semibold text-azul-950">{{ $grupo }}</legend>
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
                        @foreach ($claves as $key)
                            <label class="flex items-start gap-2 text-sm"><input class="casilla mt-0.5" type="checkbox" name="modulos_reciclaje[]"
                                    value="{{ $key }}" @checked(in_array($key, old('modulos_reciclaje', (array) ($cyber->modulos ?? [])), true))><span>{{ \App\Support\Reciclaje::MODULOS[$key] }}</span></label>
                        @endforeach
                    </div>
                </fieldset>
            @endforeach
        </x-ui.panel>
        <x-ui.panel title="Marca y estado" icon="palette">
            <div class="form-grid"><label>Color primario<input type="color" name="color_primario"
                        value="{{ old('color_primario', $cyber->color_primario ?: '#0B3C74') }}" class="campo"></label><label>Color
                    secundario<input type="color" name="color_secundario"
                        value="{{ old('color_secundario', $cyber->color_secundario ?: '#C9971F') }}" class="campo"></label>
                <div><label class="label-campo" for="negocio-logo">Logo (opcional)</label><input id="negocio-logo" type="file"
                        name="logo" accept="image/png,image/jpeg,image/webp" class="campo">
                    @if ($cyber->logoUrl())
                        <div class="mt-3 flex flex-wrap items-center gap-3"><img src="{{ $cyber->logoUrl() }}"
                                class="h-12 max-w-[120px] object-contain" alt="Logo actual"><label
                                class="flex items-center gap-2 text-sm"><input class="casilla" type="checkbox" name="quitar_logo"
                                    value="1">Quitar logo</label></div>
                    @endif
                </div>
                <label class="flex items-center gap-2"><input class="casilla" type="checkbox" name="activo" value="1"
                        @checked(old('activo', $cyber->activo ?? true))>Negocio activo</label>
            </div>
        </x-ui.panel>
        <div class="panel flex flex-wrap justify-end gap-3"><x-ui.button :href="route('admin.cybers.index')"
                variant="secondary">Cancelar</x-ui.button><x-ui.button type="submit"
                icon="save">{{ $editando ? 'Guardar cambios' : 'Registrar negocio' }}</x-ui.button></div>
    </form>
    @push('scripts')
        <script>
            const perfilNegocio = document.getElementById('negocio-perfil'),
                modulosNegocio = document.getElementById('negocio-modulos');

            function mostrarModulos() {
                modulosNegocio.hidden = perfilNegocio.value !== 'personalizado';
            }
            perfilNegocio.addEventListener('change', mostrarModulos);
            mostrarModulos();
        </script>
    @endpush
</x-layout>
