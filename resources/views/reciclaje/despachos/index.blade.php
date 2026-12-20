<x-reciclaje.pagina titulo="Despachos" activo="rec-despachos">
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <div class="flex items-center gap-2"><i data-lucide="truck" class="size-5 text-azul-800"></i><h2 class="text-xl font-bold text-azul-950">Registros de Despacho</h2></div>
            <div class="flex items-center gap-2">
                <a href="{{ route('reciclaje.despachos.exportar', request()->only('q','estado')) }}" class="inline-flex items-center gap-2 border border-gray-300 hover:bg-gray-50 text-sm font-semibold px-4 py-2.5 rounded-lg"><i data-lucide="file-spreadsheet" class="size-4"></i> Exportar</a>
                <a href="{{ route('reciclaje.despachos.create') }}" class="inline-flex items-center gap-2 bg-oro-500 hover:bg-oro-700 text-white text-sm font-semibold px-4 py-2.5 rounded-lg">
                    <i data-lucide="plus" class="size-4"></i> Nuevo despacho
                </a>
            </div>
        </div>
    </x-slot>

    <div class="bg-white rounded-xl shadow p-6">
        <form method="GET" class="flex flex-wrap items-center gap-2 mb-4">
            <div class="relative flex-1 min-w-[200px]">
                <i data-lucide="search" class="absolute left-3 top-2.5 size-4 text-gray-400"></i>
                <input type="text" name="q" value="{{ request('q') }}" placeholder="Buscar por registro, código, cliente o factura..." class="w-full rounded-lg border-gray-300 pl-9 text-sm focus:border-azul-600 focus:ring-azul-600">
            </div>
            <select name="estado" class="rounded-lg border-gray-300 text-sm focus:border-azul-600 focus:ring-azul-600"><option value="">Todos</option><option value="parcial" @selected(request('estado')==='parcial')>En ruta</option><option value="completo" @selected(request('estado')==='completo')>Terminado</option></select>
            <button class="inline-flex items-center gap-2 bg-azul-800 hover:bg-oro-500 text-white text-sm font-semibold px-4 py-2 rounded-lg"><i data-lucide="search" class="size-4"></i> Buscar</button>
            @if(request('q') || request('estado'))<a href="{{ route('reciclaje.despachos.index') }}" class="text-sm text-gray-500 hover:text-gray-700">Limpiar</a>@endif
        </form>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead><tr class="text-left text-xs uppercase text-gray-500 border-b">
                    <th class="py-2 pr-3">N.° Registro</th><th class="py-2 pr-3">Viaje</th><th class="py-2 pr-3">OT</th>
                    <th class="py-2 pr-3">Cliente</th><th class="py-2 pr-3">Estado</th><th class="py-2">Acciones</th>
                </tr></thead>
                <tbody>
                @forelse ($despachos as $d)
                    <tr class="border-b last:border-0">
                        <td class="py-2.5 pr-3 font-mono text-xs">{{ $d->numero }}</td>
                        <td class="py-2.5 pr-3">{{ $d->numero_viaje ?? '—' }}</td>
                        <td class="py-2.5 pr-3 font-mono text-xs">{{ $d->ordenTrabajo->numero ?? '—' }}</td>
                        <td class="py-2.5 pr-3">{{ $d->cliente ?? '—' }}</td>
                        <td class="py-2.5 pr-3">
                            <span class="px-2 py-0.5 rounded-full text-xs font-semibold {{ $d->estado === 'completo' ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700' }}">{{ ucfirst($d->estado) }}</span>
                        </td>
                        <td class="py-2.5">
                            <div class="flex items-center gap-3">
                                <a href="{{ route('reciclaje.despachos.show', $d) }}" class="inline-flex items-center gap-1 text-xs font-semibold text-azul-800 hover:text-oro-700" title="Ver"><i data-lucide="eye" class="size-3.5"></i> Ver</a>
                                <a href="{{ route('reciclaje.despachos.llenar', $d) }}" class="inline-flex items-center gap-1 text-xs font-semibold text-gray-500 hover:text-azul-800" title="Llenar"><i data-lucide="clipboard-pen" class="size-3.5"></i> Llenar</a>
                                <a href="{{ route('reciclaje.pdf.despacho', $d) }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1 text-xs font-semibold text-gray-500 hover:text-azul-800" title="Imprimir"><i data-lucide="printer" class="size-3.5"></i> PDF</a>
                                @if(\App\Support\Reciclaje::esJefe())<form action="{{ route('reciclaje.despachos.destroy', $d) }}" method="POST" data-confirm="¿Eliminar?">@csrf @method('DELETE')<button class="inline-flex items-center gap-1 text-xs font-semibold text-red-500 hover:text-red-700" title="Eliminar"><i data-lucide="trash-2" class="size-3.5"></i></button></form>@endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-8 text-center text-gray-400">No hay despachos todavía.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $despachos->links() }}</div>
    </div>
</x-reciclaje.pagina>
