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
                <div class="rounded-lg border border-gray-200 bg-gray-50 p-3 text-sm text-gray-500">Define la pantalla de inicio y marca los módulos habituales. Después puede encender o apagar cualquiera.</div>
            </div>
            <fieldset class="mt-5 rounded-lg border border-gray-200 p-4" id="negocio-modulos" data-modulos>
                <legend class="px-1 text-sm font-semibold text-azul-950">Módulos encendidos</legend>
                <input type="hidden" name="modulos_enviados" value="1">
                @php($iconosModulo = ['clientes'=>'users','cv'=>'file-text','pos'=>'shopping-cart','contabilidad'=>'calculator','chat'=>'messages-square','correos'=>'mail-plus','documentos'=>'scan-line','fotos'=>'camera','tarjetas'=>'contact','cartas'=>'mail','autoservicio'=>'qr-code','notas'=>'sticky-note','pdf'=>'file-cog','nasa'=>'rocket'])
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2"><p class="text-sm text-gray-500">Dé o quite cada módulo. El uso principal solo marca los habituales; vale lo que quede encendido aquí.</p>
                    <span class="flex gap-2"><button type="button" class="btn btn-sec !min-h-0 !py-1.5 text-xs" data-todos="1">Todos</button><button type="button" class="btn btn-sec !min-h-0 !py-1.5 text-xs" data-todos="0">Ninguno</button></span></div>
                @error('modulos')<p class="mb-3 text-sm font-semibold text-red-700">{{ $message }}</p>@enderror
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
                    @foreach (\App\Support\Negocios::MODULOS as $key => $label)
                        <x-interruptor name="modulos[]" :value="$key" :texto="$label" :icono="$iconosModulo[$key] ?? 'circle'"
                            :marcado="in_array($key, old('modulos_enviados') ? (array) old('modulos', []) : ($cyber->modulos ?? array_keys(\App\Support\Negocios::MODULOS)), true)" />
                    @endforeach
                </div>
            </fieldset><label class="mt-5 flex items-start gap-2 text-sm"><input class="casilla mt-0.5" type="checkbox"
                    name="contabilidad_pos" value="1" @checked(old('contabilidad_pos', $cyber->contabilidad_pos))><span>Vincular las ventas nuevas del POS con
                    ingresos y gastos<small class="mt-1 block text-xs text-gray-500">Requiere ambos módulos. No importa ventas anteriores ni
                        registra automáticamente compras o gastos.</small></span></label>
        </x-ui.panel>
        @php($activos = (array) ($cyber->modulos ?? []))
        @foreach ([
            ['iglesia', 'Módulos de iglesia', 'church', 'Para iglesias evangélicas: membresía, campos, diezmos, certificados y afiches.', ['Iglesia' => array_keys(\App\Support\Iglesia::MODULOS)], \App\Support\Iglesia::MODULOS],
            ['reciclaje', 'Módulos de reciclaje (REI)', 'recycle', 'Para recicladoras: active solo los módulos que usa este negocio.', \App\Support\Reciclaje::GRUPOS, \App\Support\Reciclaje::MODULOS],
        ] as [$giro, $titulo, $icono, $texto, $grupos, $nombres])
            @php($marcados = old('modulos_enviados') ? (array) old('modulos_'.$giro, []) : $activos)
            <details class="panel" id="giro-{{ $giro }}" data-modulos @if(array_intersect(array_keys($nombres), $marcados)) open @endif>
                <summary class="flex cursor-pointer items-center gap-2 text-base font-semibold text-azul-950"><x-icono :name="$icono" class="size-5 text-azul-800" />{{ $titulo }}<x-icono name="chevron-down" class="ml-auto size-5 text-gray-400" /></summary>
                <div class="mb-3 mt-3 flex flex-wrap items-center justify-between gap-2"><p class="text-sm text-gray-500">{{ $texto }} Su encargado después le da permiso a su personal en <b>Mi equipo</b>.</p>
                    <span class="flex gap-2"><button type="button" class="btn btn-sec !min-h-0 !py-1.5 text-xs" data-todos="1">Todos</button><button type="button" class="btn btn-sec !min-h-0 !py-1.5 text-xs" data-todos="0">Ninguno</button></span></div>
                @foreach ($grupos as $grupo => $claves)
                    @if(count($grupos) > 1)<p class="mb-2 mt-4 text-xs font-bold uppercase text-gray-500">{{ $grupo }}</p>@endif
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
                        @foreach ($claves as $key)<x-interruptor :name="'modulos_'.$giro.'[]'" :value="$key" :texto="$nombres[$key]" :marcado="in_array($key, $marcados, true)" />@endforeach
                    </div>
                @endforeach
            </details>
        @endforeach
        @include('partials.modulos-js')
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
            (() => {
                const perfil = document.getElementById('negocio-perfil'), tipo = document.getElementById('negocio-tipo');
                const PRESETS = @json(collect(\App\Support\Negocios::PERFILES)->except('personalizado')->map(fn ($t, $k) => \App\Support\Negocios::modulos($k)));
                const marcar = (nombre, f) => document.querySelectorAll('[name="' + nombre + '[]"]').forEach(c => { c.checked = f(c); });
                perfil.addEventListener('change', () => {
                    if (!PRESETS[perfil.value]) return;
                    marcar('modulos', c => PRESETS[perfil.value].includes(c.value));
                    ['reciclaje', 'iglesia'].forEach(g => {
                        const suyo = perfil.value === g;
                        marcar('modulos_' + g, c => suyo);
                        document.getElementById('giro-' + g).open = suyo;
                    });
                });
                // Al elegir el tipo iglesia o recicladora se propone su uso principal.
                tipo.addEventListener('change', () => {
                    if (['iglesia', 'reciclaje'].includes(tipo.value) && perfil.value !== tipo.value) { perfil.value = tipo.value; perfil.dispatchEvent(new Event('change')); }
                });
            })();
        </script>
    @endpush
</x-layout>
