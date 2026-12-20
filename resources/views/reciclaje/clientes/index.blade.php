<x-reciclaje.pagina titulo="Clientes" activo="rec-clientes">
    <x-slot name="header">
        <div class="flex items-center justify-between flex-wrap gap-3">
            <div>
                <div class="flex items-center gap-2"><i data-lucide="users" class="size-5 text-azul-800"></i><h2 class="text-xl font-bold text-azul-950">Clientes</h2></div>
                <p class="text-sm text-gray-500 mt-1">Directorio de clientes, contactos y actividad relacionada.</p>
            </div>
            <a href="{{ route('reciclaje.clientes.create') }}" class="inline-flex items-center gap-2 bg-oro-500 hover:bg-oro-700 text-white text-sm font-semibold px-4 py-2.5 rounded-lg"><i data-lucide="user-plus" class="size-4"></i> Nuevo cliente</a>
        </div>
    </x-slot>

    <div class="space-y-6">
        @if(session('ok'))<div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('ok') }}</div>@endif
        @if(session('error'))<div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">{{ session('error') }}</div>@endif

        <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="bg-white rounded-xl shadow p-5"><div class="text-xs uppercase text-gray-400 font-semibold">Total</div><div class="text-2xl font-bold text-azul-950 mt-1">{{ $resumen['total'] }}</div></div>
            <div class="bg-white rounded-xl shadow p-5"><div class="text-xs uppercase text-gray-400 font-semibold">Activos</div><div class="text-2xl font-bold text-emerald-700 mt-1">{{ $resumen['activos'] }}</div></div>
            <div class="bg-white rounded-xl shadow p-5"><div class="text-xs uppercase text-gray-400 font-semibold">Inactivos</div><div class="text-2xl font-bold text-gray-500 mt-1">{{ $resumen['inactivos'] }}</div></div>
            <div class="bg-white rounded-xl shadow p-5"><div class="text-xs uppercase text-gray-400 font-semibold">Con correo</div><div class="text-2xl font-bold text-azul-800 mt-1">{{ $resumen['conCorreo'] }}</div></div>
        </div>

        <div class="bg-white rounded-xl shadow p-6">
            <form method="GET" class="grid lg:grid-cols-[1fr_180px_auto_auto] gap-3 items-end mb-5">
                <div>
                    <label class="block text-xs font-medium text-gray-500 mb-1">Buscar</label>
                    <div class="relative"><i data-lucide="search" class="absolute left-3 top-2.5 size-4 text-gray-400"></i><input type="text" name="q" value="{{ request('q') }}" placeholder="Nombre, contacto, teléfono, correo o dirección…" class="w-full rounded-lg border-gray-300 pl-9 text-sm focus:border-azul-600 focus:ring-azul-600"></div>
                </div>
                <div><label class="block text-xs font-medium text-gray-500 mb-1">Estado</label><select name="estado" class="w-full rounded-lg border-gray-300 text-sm"><option value="">Todos</option><option value="activo" @selected(request('estado')==='activo')>Activos</option><option value="inactivo" @selected(request('estado')==='inactivo')>Inactivos</option></select></div>
                <button class="inline-flex justify-center items-center gap-2 bg-azul-800 hover:bg-oro-500 text-white text-sm font-semibold px-4 py-2 rounded-lg"><i data-lucide="filter" class="size-4"></i> Filtrar</button>
                @if(request('q') || request('estado'))<a href="{{ route('reciclaje.clientes.index') }}" class="text-sm text-gray-500 hover:text-gray-700 px-2 py-2">Limpiar</a>@endif
            </form>

            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead><tr class="text-left text-xs uppercase text-gray-500 border-b"><th class="py-2 pr-3">Cliente</th><th class="py-2 pr-3">Contacto</th><th class="py-2 pr-3">Teléfono</th><th class="py-2 pr-3">Correo</th><th class="py-2 pr-3">Estado</th><th class="py-2">Acciones</th></tr></thead>
                    <tbody>
                    @forelse($clientes as $c)
                        <tr class="border-b last:border-0">
                            <td class="py-3 pr-3"><div class="font-semibold text-gray-900">{{ $c->nombre }}</div><div class="text-xs text-gray-400 mt-0.5">{{ $c->direccion ?: 'Sin dirección registrada' }}</div></td>
                            <td class="py-3 pr-3">{{ $c->contacto ?: '—' }}</td>
                            <td class="py-3 pr-3">{{ $c->telefono ?: '—' }}</td>
                            <td class="py-3 pr-3">{{ $c->email ?: '—' }}</td>
                            <td class="py-3 pr-3"><span class="px-2 py-0.5 rounded-full text-xs font-semibold {{ $c->activo ? 'bg-emerald-50 text-emerald-700' : 'bg-gray-100 text-gray-500' }}">{{ $c->activo ? 'Activo' : 'Inactivo' }}</span></td>
                            <td class="py-3"><div class="flex items-center gap-3"><a href="{{ route('reciclaje.clientes.show',$c) }}" class="inline-flex items-center gap-1 text-xs font-semibold text-azul-800 hover:text-oro-700"><i data-lucide="eye" class="size-3.5"></i> Ver</a><a href="{{ route('reciclaje.clientes.edit',$c) }}" class="inline-flex items-center gap-1 text-xs font-semibold text-gray-600 hover:text-azul-800"><i data-lucide="pencil" class="size-3.5"></i> Editar</a>@if(\App\Support\Reciclaje::esJefe())<form action="{{ route('reciclaje.clientes.destroy',$c) }}" method="POST" data-confirm="¿Eliminar este cliente?">@csrf @method('DELETE')<button class="text-red-500 hover:text-red-700"><i data-lucide="trash-2" class="size-3.5"></i></button></form>@endif</div></td>
                        </tr>
                    @empty<tr><td colspan="6" class="py-10 text-center text-gray-400">No hay clientes que coincidan con los filtros.</td></tr>@endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $clientes->links() }}</div>
        </div>
    </div>
</x-reciclaje.pagina>
