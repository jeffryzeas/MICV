<x-reciclaje.pagina titulo="Insumos" activo="rec-insumos">
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <div class="flex items-center gap-2"><i data-lucide="package-2" class="size-5 text-azul-800"></i><h2 class="text-xl font-bold text-azul-950">Insumos (trapos, fibra, alambrina, esponja, otros)</h2></div>
            <a href="{{ route('reciclaje.insumos.create') }}" class="inline-flex items-center gap-2 bg-oro-500 hover:bg-oro-700 text-white text-sm font-semibold px-4 py-2.5 rounded-lg"><i data-lucide="plus" class="size-4"></i> Nuevo insumo</a>
        </div>
    </x-slot>
    <div class="bg-white rounded-xl shadow p-6">
        <form method="GET" class="flex flex-wrap items-center gap-2 mb-4">
            <div class="relative flex-1 min-w-[200px]"><i data-lucide="search" class="absolute left-3 top-2.5 size-4 text-gray-400"></i><input type="text" name="q" value="{{ request('q') }}" placeholder="Buscar insumo..." class="w-full rounded-lg border-gray-300 pl-9 text-sm focus:border-azul-600 focus:ring-azul-600"></div>
            <select name="categoria" class="rounded-lg border-gray-300 text-sm focus:border-azul-600 focus:ring-azul-600"><option value="">Todas</option>@foreach (\App\Models\Reciclaje\Insumo::categorias() as $k => $v)<option value="{{ $k }}" @selected(request('categoria')===$k)>{{ $v }}</option>@endforeach</select>
            <button class="inline-flex items-center gap-2 bg-azul-800 hover:bg-oro-500 text-white text-sm font-semibold px-4 py-2 rounded-lg"><i data-lucide="search" class="size-4"></i> Buscar</button>
        </form>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead><tr class="text-left text-xs uppercase text-gray-500 border-b"><th class="py-2 pr-3">Código</th><th class="py-2 pr-3">Insumo</th><th class="py-2 pr-3">Categoría</th><th class="py-2 pr-3 text-center">Stock</th><th class="py-2 pr-3">Acciones</th></tr></thead>
                <tbody>
                @forelse ($insumos as $i)
                    <tr class="border-b last:border-0">
                        <td class="py-2.5 pr-3 font-mono text-xs text-gray-500">{{ $i->codigo ?? '—' }}</td><td class="py-2.5 pr-3 font-medium">{{ $i->nombre }}</td>
                        <td class="py-2.5 pr-3">{{ \App\Models\Reciclaje\Insumo::categorias()[$i->categoria] ?? $i->categoria }}</td>
                        <td class="py-2.5 pr-3 text-center font-bold {{ $i->porAgotarse() ? 'text-red-600' : 'text-emerald-700' }}">{{ rtrim(rtrim(number_format($i->stock(),2),'0'),'.') }} {{ $i->unidad }} @if($i->porAgotarse())<i data-lucide="alert-triangle" class="size-3.5 inline text-red-600"></i>@endif</td>
                        <td class="py-2.5"><div class="flex items-center gap-3">
                            <a href="{{ route('reciclaje.insumos.show', $i) }}" class="inline-flex items-center gap-1 text-xs font-semibold text-azul-800 hover:text-oro-700"><i data-lucide="eye" class="size-3.5"></i> Ver</a>
                            @if(\App\Support\Reciclaje::esJefe())<form action="{{ route('reciclaje.insumos.destroy', $i) }}" method="POST" data-confirm="¿Eliminar insumo?">@csrf @method('DELETE')<button class="inline-flex items-center text-xs font-semibold text-red-500 hover:text-red-700"><i data-lucide="trash-2" class="size-3.5"></i></button></form>@endif
                        </div></td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="py-8 text-center text-gray-400">No hay insumos registrados.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $insumos->links() }}</div>
    </div>
</x-reciclaje.pagina>
