<x-reciclaje.pagina titulo="Personal" activo="rec-personal">
    <x-slot name="header">
        <div class="flex items-center justify-between flex-wrap gap-3">
            <div class="flex items-center gap-2">
                <i data-lucide="id-card" class="size-5 text-azul-800"></i>
                <div>
                    <h2 class="text-xl font-bold text-azul-950">Personal</h2>
                    <p class="text-xs text-gray-500 mt-0.5">Directorio y trazabilidad del personal registrado</p>
                </div>
            </div>
            <a href="{{ route('reciclaje.personal.create') }}" class="inline-flex items-center gap-2 bg-oro-500 hover:bg-oro-700 text-white text-sm font-semibold px-4 py-2.5 rounded-lg">
                <i data-lucide="user-plus" class="size-4"></i> Nuevo personal
            </a>
        </div>
    </x-slot>

    <div class="space-y-5">
        <div class="grid sm:grid-cols-2 xl:grid-cols-4 gap-4">
            <div class="bg-white rounded-xl shadow p-5">
                <div class="text-xs uppercase text-gray-400 font-semibold">Total</div>
                <div class="text-2xl font-bold text-azul-950 mt-1">{{ $resumen['total'] }}</div>
                <div class="text-xs text-gray-500 mt-1">Personas registradas</div>
            </div>
            <div class="bg-white rounded-xl shadow p-5">
                <div class="text-xs uppercase text-gray-400 font-semibold">Activos</div>
                <div class="text-2xl font-bold text-emerald-700 mt-1">{{ $resumen['activos'] }}</div>
                <div class="text-xs text-gray-500 mt-1">Disponibles para nuevos registros</div>
            </div>
            <div class="bg-white rounded-xl shadow p-5">
                <div class="text-xs uppercase text-gray-400 font-semibold">Inactivos</div>
                <div class="text-2xl font-bold text-gray-500 mt-1">{{ $resumen['inactivos'] }}</div>
                <div class="text-xs text-gray-500 mt-1">Conservados por historial</div>
            </div>
            <div class="bg-white rounded-xl shadow p-5">
                <div class="text-xs uppercase text-gray-400 font-semibold">Sin cargos</div>
                <div class="text-2xl font-bold text-amber-700 mt-1">{{ $resumen['sin_puesto'] }}</div>
                <div class="text-xs text-gray-500 mt-1">Pendientes de clasificación</div>
            </div>
        </div>

        <div class="bg-white rounded-xl shadow p-6">
            <form method="GET" class="grid lg:grid-cols-[1fr_180px_220px_auto_auto] gap-3 items-end mb-5">
                <div>
                    <label class="block text-xs font-medium text-gray-500 mb-1">Buscar</label>
                    <div class="relative">
                        <i data-lucide="search" class="absolute left-3 top-2.5 size-4 text-gray-400"></i>
                        <input type="text" name="q" value="{{ request('q') }}" placeholder="Nombre, cédula, teléfono o correo…" class="w-full rounded-lg border-gray-300 pl-9 text-sm focus:border-azul-600 focus:ring-azul-600">
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-500 mb-1">Estado</label>
                    <select name="estado" class="w-full rounded-lg border-gray-300 text-sm focus:border-azul-600 focus:ring-azul-600">
                        <option value="">Todos</option>
                        <option value="activo" @selected(request('estado') === 'activo')>Activos</option>
                        <option value="inactivo" @selected(request('estado') === 'inactivo')>Inactivos</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-500 mb-1">Cargo</label>
                    <select name="puesto" class="w-full rounded-lg border-gray-300 text-sm focus:border-azul-600 focus:ring-azul-600">
                        <option value="">Todos los cargos</option>
                        @foreach($puestos as $clave => $texto)
                            <option value="{{ $clave }}" @selected(request('puesto') === $clave)>{{ $texto }}</option>
                        @endforeach
                    </select>
                </div>
                <button class="inline-flex items-center justify-center gap-2 bg-azul-800 hover:bg-oro-500 text-white text-sm font-semibold px-4 py-2 rounded-lg">
                    <i data-lucide="filter" class="size-4"></i> Filtrar
                </button>
                @if(request()->hasAny(['q','estado','puesto']))
                    <a href="{{ route('reciclaje.personal.index') }}" class="inline-flex items-center justify-center gap-1 text-sm text-gray-500 hover:text-gray-700 px-2 py-2">
                        <i data-lucide="x" class="size-4"></i> Limpiar
                    </a>
                @endif
            </form>

            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-left text-xs uppercase text-gray-500 border-b">
                            <th class="py-2 pr-3">Nombre</th>
                            <th class="py-2 pr-3">Puesto</th>
                            <th class="py-2 pr-3">Cédula</th>
                            <th class="py-2 pr-3">Contacto</th>
                            <th class="py-2 pr-3">Estado</th>
                            <th class="py-2">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                    @forelse ($personal as $p)
                        <tr class="border-b last:border-0">
                            <td class="py-3 pr-3">
                                <a href="{{ route('reciclaje.personal.show', $p) }}" class="font-semibold text-azul-950 hover:text-oro-700">{{ $p->nombre }}</a>
                                @if($p->email)<div class="text-xs text-gray-400 mt-0.5">{{ $p->email }}</div>@endif
                            </td>
                            <td class="py-3 pr-3">{{ $p->cargosTexto() }}</td>
                            <td class="py-3 pr-3 font-mono text-xs">{{ $p->cedula ?? '—' }}</td>
                            <td class="py-3 pr-3">{{ $p->telefono ?? '—' }}</td>
                            <td class="py-3 pr-3">
                                <span class="px-2 py-0.5 rounded-full text-xs font-semibold {{ $p->activo ? 'bg-emerald-50 text-emerald-700' : 'bg-gray-100 text-gray-500' }}">
                                    {{ $p->activo ? 'Activo' : 'Inactivo' }}
                                </span>
                            </td>
                            <td class="py-3">
                                <div class="flex items-center gap-3">
                                    <a href="{{ route('reciclaje.personal.show', $p) }}" class="inline-flex items-center gap-1 text-xs font-semibold text-azul-800 hover:text-oro-700"><i data-lucide="eye" class="size-3.5"></i> Ver</a>
                                    <a href="{{ route('reciclaje.personal.edit', $p) }}" class="inline-flex items-center gap-1 text-xs font-semibold text-gray-500 hover:text-azul-800"><i data-lucide="pencil" class="size-3.5"></i> Editar</a>
                                    @if(\App\Support\Reciclaje::esJefe())
                                        <form action="{{ route('reciclaje.personal.destroy', $p) }}" method="POST" data-confirm="¿Eliminar este registro? Si tiene historial, el sistema lo conservará como inactivo.">
                                            @csrf @method('DELETE')
                                            <button class="inline-flex items-center gap-1 text-xs font-semibold text-red-500 hover:text-red-700"><i data-lucide="trash-2" class="size-3.5"></i></button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-10 text-center text-gray-400">No hay personal que coincida con los filtros.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $personal->links() }}</div>
        </div>
    </div>
</x-reciclaje.pagina>
