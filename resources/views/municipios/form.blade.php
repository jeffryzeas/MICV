@php
    $nuevo = !$fila->exists;
    $accion = $nuevo ? route('admin.municipios-ni.store') : route('admin.municipios-ni.update', $fila);
@endphp
<x-layout :titulo="$nuevo ? 'Nuevo código de cédula' : 'Editar código ' . $fila->codigo" activo="municipios-ni">
    <div class="page-heading">
        <p class="text-sm text-gray-500">
            {{ $nuevo ? 'Registre un código de cédula respaldado por una fuente.' : $fila->codigo . ' · ' . $fila->municipio }}
        </p>
        <x-ui.button :href="route('municipios.index')" variant="secondary" icon="arrow-left">Volver al catálogo</x-ui.button>
    </div>

    <x-ui.panel title="Datos del código" icon="map-pin" description="El código no se puede renumerar después de crearlo. Puede corregir el nombre o desactivar un código erróneo." class="max-w-3xl">
        <form method="POST" action="{{ $accion }}">
            @csrf
            @unless ($nuevo)
                @method('PUT')
                <input type="hidden" name="version" value="{{ old('version', $fila->version) }}">
            @endunless

            <div class="form-grid">
                <x-ui.field label="Código de tres dígitos" for="mun-codigo" hint="Conserve los ceros: 001, 041, 081." error="codigo">
                    @if ($nuevo)
                        <input id="mun-codigo" name="codigo" value="{{ old('codigo') }}" pattern="[0-9]{3}" minlength="3" maxlength="3"
                            inputmode="numeric" placeholder="Ej.: 615" required class="campo">
                    @else
                        <input id="mun-codigo" value="{{ $fila->codigo }}" readonly aria-readonly="true" class="campo" disabled>
                    @endif
                </x-ui.field>

                <x-ui.field label="Municipio o descripción" for="mun-nombre" error="municipio">
                    <input id="mun-nombre" name="municipio" value="{{ old('municipio', $fila->municipio) }}" required maxlength="120" class="campo">
                </x-ui.field>

                <x-ui.field label="Departamento / región" for="mun-dep" error="departamento">
                    <select id="mun-dep" name="departamento" required class="campo">
                        <option value="">Seleccione el departamento o región</option>
                        @foreach ([...$departamentos, 'Registro especial'] as $dep)
                            <option @selected(old('departamento', $fila->departamento) === $dep)>{{ $dep }}</option>
                        @endforeach
                    </select>
                </x-ui.field>

                <x-ui.field label="Alias o nombre alternativo" for="mun-alias" hint="Ej.: Paiwas; Bocana Paiwás" error="alias">
                    <input id="mun-alias" name="alias" value="{{ old('alias', $fila->alias) }}" maxlength="200" class="campo">
                </x-ui.field>

                <x-ui.field label="Fuente o documento que respalda el código" for="mun-fuente" error="fuente" class="sm:col-span-2">
                    <textarea id="mun-fuente" name="fuente" rows="3" required maxlength="500" class="campo"
                        placeholder="URL, catálogo, oficio o referencia verificable">{{ old('fuente', $fila->fuente) }}</textarea>
                </x-ui.field>

                <x-ui.field label="Notas" for="mun-notas" error="notas" class="sm:col-span-2">
                    <textarea id="mun-notas" name="notas" rows="3" maxlength="1000" class="campo">{{ old('notas', $fila->notas) }}</textarea>
                </x-ui.field>
            </div>

            <div class="mt-5 flex flex-wrap gap-x-6 gap-y-3 text-sm">
                <label class="flex items-center gap-2">
                    <input type="hidden" name="activo" value="0">
                    <input class="casilla" type="checkbox" name="activo" value="1" @checked(old('activo', $fila->activo))>
                    Código activo para validar
                </label>
                <label class="flex items-center gap-2">
                    <input type="hidden" name="especial" value="0">
                    <input class="casilla" type="checkbox" name="especial" value="1" @checked(old('especial', $fila->especial))>
                    Código especial sin municipio
                </label>
            </div>

            <p class="mt-5 rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800">
                Desactivar impide validar nuevas entradas con este código. Las fichas de clientes existentes se conservan y no se modifican automáticamente.
            </p>

            <div class="mt-6 flex flex-wrap justify-end gap-3 border-t border-gray-200 pt-5">
                <x-ui.button :href="route('municipios.index')" variant="secondary">Cancelar</x-ui.button>
                <x-ui.button type="submit" icon="save">Guardar código</x-ui.button>
            </div>
        </form>
    </x-ui.panel>
</x-layout>
