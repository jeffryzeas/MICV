<x-reciclaje.pagina titulo="Órdenes de Trabajo" activo="rec-ordenes">
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <div class="flex items-center gap-2"><i data-lucide="clipboard-list" class="size-5 text-azul-800"></i><h2 class="text-xl font-bold text-azul-950">Órdenes de Trabajo</h2></div>
        </div>
    </x-slot>
    <div class="bg-white rounded-xl shadow p-6">
        <form method="GET" class="flex flex-wrap items-center gap-2 mb-4">
            <div class="relative flex-1 min-w-[200px]">
                <i data-lucide="search" class="absolute left-3 top-2.5 size-4 text-gray-400"></i>
                <input type="text" name="q" value="{{ request('q') }}" placeholder="Buscar por N.º, código, cliente o lote..." class="w-full rounded-lg border-gray-300 pl-9 text-sm focus:border-azul-600 focus:ring-azul-600">
            </div>
            <select name="estado" class="rounded-lg border-gray-300 text-sm focus:border-azul-600 focus:ring-azul-600"><option value="">Todos</option><option value="pendiente" @selected(request('estado')==='pendiente')>Pendiente</option><option value="finalizada" @selected(request('estado')==='finalizada')>Finalizada</option><option value="archivada" @selected(request('estado')==='archivada')>Archivada</option></select>
            <button class="inline-flex items-center gap-2 bg-azul-800 hover:bg-oro-500 text-white text-sm font-semibold px-4 py-2 rounded-lg"><i data-lucide="search" class="size-4"></i> Buscar</button>
            @if(request('q') || request('estado'))<a href="{{ route('reciclaje.ordenes.index') }}" class="text-sm text-gray-500 hover:text-gray-700">Limpiar</a>@endif
        </form>
        <p class="text-gray-500 text-sm mb-4">Las órdenes normalmente se crean solas al registrar un despacho. Aquí el encargado de planta llena los datos del proceso.</p>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead><tr class="text-left text-xs uppercase text-gray-500 border-b">
                    <th class="py-2 pr-3">N.° OT</th><th class="py-2 pr-3">Cliente</th><th class="py-2 pr-3">Lote</th>
                    <th class="py-2 pr-3">Estado</th><th class="py-2">Acciones</th>
                </tr></thead>
                <tbody>
                @forelse ($ordenes as $o)
                    <tr class="border-b last:border-0">
                        <td class="py-2.5 pr-3 font-mono text-xs">{{ $o->numero }}</td>
                        <td class="py-2.5 pr-3">{{ $o->cliente }}</td>
                        <td class="py-2.5 pr-3 font-mono text-xs text-gray-500">{{ $o->codigo_lote ?? '—' }}</td>
                        <td class="py-2.5 pr-3"><span class="px-2 py-0.5 rounded-full text-xs font-semibold {{ $o->estado === 'finalizada' ? 'bg-emerald-50 text-emerald-700' : ($o->estado === 'archivada' ? 'bg-gray-100 text-gray-600' : 'bg-amber-50 text-amber-700') }}">{{ ucfirst($o->estado) }}</span></td>
                        <td class="py-2.5">
                            <div class="flex items-center gap-3">
                                <a href="{{ route('reciclaje.ordenes.show', $o) }}" class="inline-flex items-center gap-1 text-xs font-semibold text-azul-800 hover:text-oro-700"><i data-lucide="eye" class="size-3.5"></i> Ver</a>
                                <a href="{{ route('reciclaje.ordenes.edit', $o) }}" class="inline-flex items-center gap-1 text-xs font-semibold text-gray-500 hover:text-azul-800"><i data-lucide="pencil" class="size-3.5"></i> Llenar OT</a>
                                <a href="{{ route('reciclaje.pdf.orden', $o) }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1 text-xs font-semibold text-gray-500 hover:text-azul-800"><i data-lucide="printer" class="size-3.5"></i> PDF</a>
                                @if(\App\Support\Reciclaje::esJefe())<form action="{{ route('reciclaje.ordenes.destroy', $o) }}" method="POST" data-confirm="¿Eliminar?">@csrf @method('DELETE')<button class="inline-flex items-center text-xs font-semibold text-red-500 hover:text-red-700"><i data-lucide="trash-2" class="size-3.5"></i></button></form>@endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="py-8 text-center text-gray-400">No hay órdenes todavía.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $ordenes->links() }}</div>
    </div>
</x-reciclaje.pagina>
