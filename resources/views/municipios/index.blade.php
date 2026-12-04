<x-layout titulo="Municipios y códigos de cédula · Nicaragua" activo="municipios-ni">
    <div class="page-heading">
        <p class="text-sm text-gray-500">Catálogo de Nicaragua por municipio, departamento o región.</p>
        @if ($editar)
            <x-ui.button :href="route('admin.municipios-ni.create')" icon="plus">Registrar código</x-ui.button>
        @endif
    </div>

    <div class="mb-5 grid grid-cols-1 gap-4 sm:grid-cols-3">
        @foreach ([[$total, 'Municipios catalogados', 'map'], [$especiales, 'Código(s) especial(es)', 'badge-info'], [$activos, 'Códigos activos', 'circle-check']] as [$valor, $etiqueta, $icono])
            <div class="stat-card">
                <div class="flex items-center gap-2 text-sm text-gray-500"><x-icono :name="$icono" class="size-4" />{{ $etiqueta }}</div>
                <strong class="mt-2 block text-2xl font-bold tabular-nums text-azul-950">{{ $valor }}</strong>
            </div>
        @endforeach
    </div>

    <div class="mb-5 flex gap-3 rounded-xl border border-azul-800/15 bg-azul-800/5 p-4 text-sm leading-relaxed text-azul-950">
        <x-icono name="info" class="size-5 shrink-0 text-azul-800" />
        <p>
            Son códigos para <strong>cédulas de Nicaragua</strong>, no códigos postales ni censales. La comprobación local revisa
            código, fecha y letra; no consulta el padrón ni confirma la identidad o vigencia ante el CSE.
            @if ($editar)
                Los cambios se aplican inmediatamente. Registre una fuente antes de agregar o corregir un código.
            @else
                Puede consultar la lista; los cambios al catálogo se realizan desde la cuenta administradora.
            @endif
        </p>
    </div>

    <form method="GET" class="toolbar">
        <label class="min-w-[240px] flex-1">Código, municipio o alias
            <input id="municipio-buscar" name="q" value="{{ request('q') }}" maxlength="80" placeholder="Ej.: 615, Paiwas, Wiwilí" class="campo">
        </label>
        <label>Departamento o región
            <select name="departamento" class="campo">
                <option value="">Todos</option>
                @foreach ([...$departamentos, 'Registro especial'] as $dep)
                    <option @selected(request('departamento') === $dep)>{{ $dep }}</option>
                @endforeach
            </select>
        </label>
        <label>Estado
            <select name="estado" class="campo">
                @foreach (['todos' => 'Todos', 'activos' => 'Activos', 'inactivos' => 'Inactivos'] as $k => $v)
                    <option value="{{ $k }}" @selected(request('estado', 'todos') === $k)>{{ $v }}</option>
                @endforeach
            </select>
        </label>
        <x-ui.button type="submit" variant="secondary" icon="search" aria-label="Buscar municipios">Buscar</x-ui.button>
    </form>

    <div class="mb-3 flex justify-between text-xs text-gray-500">
        <span>{{ $mostrados }} código(s) encontrados</span>
        <a href="{{ route('municipios.index') }}" class="font-semibold text-azul-800 hover:underline">Limpiar filtros</a>
    </div>

    <div class="table-wrap">
        <table class="tabla">
            <thead>
                <tr>
                    <th>Código</th>
                    <th>Municipio</th>
                    <th>Departamento / región</th>
                    <th>Estado</th>
                    <th>Fuente y notas</th>
                    @if ($editar)
                        <th></th>
                    @endif
                </tr>
            </thead>
            <tbody>
                @forelse ($grupos as $dep => $filas)
                    @foreach ($filas as $fila)
                        <tr data-codigo="{{ $fila['codigo'] }}">
                            <td class="font-mono font-semibold text-azul-950">{{ $fila['codigo'] }}</td>
                            <td>
                                {{ $fila['municipio'] }}
                                @if (!empty($fila['alias']))
                                    <p class="mt-1 text-xs text-gray-500">También: {{ $fila['alias'] }}</p>
                                @endif
                                @if ($fila['especial'])
                                    <p class="mt-1 text-xs text-gray-500">Código especial; no se deduce un municipio.</p>
                                @endif
                            </td>
                            <td>{{ $dep }}</td>
                            <td>
                                <span @class(['inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold',
                                    'bg-emerald-50 text-emerald-700' => $fila['activo'],
                                    'bg-gray-100 text-gray-600' => !$fila['activo']])>{{ $fila['activo'] ? 'Activo' : 'Inactivo' }}</span>
                            </td>
                            <td>
                                <details>
                                    <summary class="cursor-pointer text-xs font-semibold text-azul-800">Ver fuente</summary>
                                    <p class="mt-2 text-xs text-gray-500">{{ $fila['fuente'] }}</p>
                                    @if (!empty($fila['notas']))
                                        <p class="mt-1 text-xs text-gray-500">{{ $fila['notas'] }}</p>
                                    @endif
                                </details>
                            </td>
                            @if ($editar)
                                <td class="text-right"><x-ui.button :href="route('admin.municipios-ni.edit', $fila['codigo'])" variant="secondary">Editar</x-ui.button></td>
                            @endif
                        </tr>
                    @endforeach
                @empty
                    <tr>
                        <td colspan="6" class="py-10 text-center text-gray-500">No se encontraron códigos. Revise la búsqueda o limpie los filtros.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <p class="mt-4 text-xs leading-relaxed text-gray-500">
        Referencia inicial: UNAN-Managua, catálogo de 153 municipios, anexo 2 (2013). Los nombres se presentan con ortografía normalizada y
        denominación de Costa Caribe Norte/Sur. El prefijo 888 está separado como registro especial documentado en publicaciones oficiales.
        El catálogo puede revisarse desde este módulo.
    </p>
</x-layout>
