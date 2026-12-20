<x-reciclaje.pagina titulo="Boletas" activo="rec-boletas">
    <x-slot name="header">
        <div class="flex items-center justify-between flex-wrap gap-3">
            <div class="flex items-center gap-2"><i data-lucide="file-text" class="size-5 text-azul-800"></i><h2 class="text-xl font-bold text-azul-950">Boletas de Requisición</h2></div>
            <div class="flex items-center gap-2">
                <a href="{{ route('reciclaje.boletas.reporte') }}" class="inline-flex items-center gap-2 border border-gray-300 hover:bg-gray-50 text-sm font-semibold px-4 py-2.5 rounded-lg"><i data-lucide="bar-chart-3" class="size-4"></i> Reporte</a>
                <a href="{{ route('reciclaje.boletas.excel', request()->only('mes', 'desde', 'hasta', 'q')) }}" class="inline-flex items-center gap-2 border border-emerald-600 text-emerald-700 hover:bg-emerald-50 text-sm font-semibold px-4 py-2.5 rounded-lg"><i data-lucide="file-spreadsheet" class="size-4"></i> Excel</a>
                <a href="{{ route('reciclaje.boletas.create') }}" class="inline-flex items-center gap-2 bg-oro-500 hover:bg-oro-700 text-white text-sm font-semibold px-4 py-2.5 rounded-lg"><i data-lucide="plus" class="size-4"></i> Nueva boleta</a>
            </div>
        </div>
    </x-slot>
    <div class="bg-white rounded-xl shadow p-6">
        <form method="GET" class="flex flex-wrap items-end gap-2 mb-4">
            <div class="relative flex-1 min-w-[220px]"><i data-lucide="search" class="absolute left-3 top-8 size-4 text-gray-400"></i><label class="block text-xs font-medium text-gray-500 mb-1">Buscar</label><input type="text" name="q" value="{{ request('q') }}" placeholder="N.º, nombre, responsable..." class="w-full rounded-lg border-gray-300 pl-9 text-sm focus:border-azul-600 focus:ring-azul-600"></div>
            <div><label class="block text-xs font-medium text-gray-500 mb-1">Mes</label><input type="month" name="mes" value="{{ $mesFiltro }}" class="rounded-lg border-gray-300 text-sm"></div>
            <div><label class="block text-xs font-medium text-gray-500 mb-1">Desde</label><input type="date" name="desde" value="{{ request('desde') }}" class="rounded-lg border-gray-300 text-sm"></div>
            <div><label class="block text-xs font-medium text-gray-500 mb-1">Hasta</label><input type="date" name="hasta" value="{{ request('hasta') }}" class="rounded-lg border-gray-300 text-sm"></div>
            <button class="inline-flex items-center gap-2 bg-azul-800 hover:bg-oro-500 text-white text-sm font-semibold px-4 py-2 rounded-lg"><i data-lucide="search" class="size-4"></i> Buscar</button>
            <a href="{{ route('reciclaje.boletas.index') }}" class="text-sm text-gray-500 hover:text-gray-700 px-2 py-2">Mes actual</a>
        </form>
        <div class="text-xs text-gray-500 mb-3">Período: <strong>{{ \Illuminate\Support\Carbon::parse($desde)->format('d/m/Y') }}</strong> al <strong>{{ \Illuminate\Support\Carbon::parse($hasta)->format('d/m/Y') }}</strong> · {{ $totalBoletas }} boleta(s)</div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead><tr class="text-left text-xs uppercase text-gray-500 border-b"><th class="py-2 pr-3">N.°</th><th class="py-2 pr-3">Nombre</th><th class="py-2 pr-3">Fecha</th><th class="py-2 pr-3 text-center">Recolección</th><th class="py-2 pr-3 text-center">Entrega</th><th class="py-2">Acciones</th></tr></thead>
                <tbody>
                @forelse ($boletas as $b)
                    <tr class="border-b last:border-0">
                        <td class="py-2.5 pr-3 font-mono text-xs">{{ $b->numero }}</td>
                        <td class="py-2.5 pr-3">{{ $b->nombre ?? '—' }}</td>
                        <td class="py-2.5 pr-3 text-gray-500">{{ optional($b->fecha)->format('d/m/Y') }}</td>
                        <td class="py-2.5 pr-3 text-center">@if($b->tieneEntrada())<span class="px-2 py-0.5 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700">Sí</span>@else<span class="text-gray-300">—</span>@endif</td>
                        <td class="py-2.5 pr-3 text-center">@if($b->tieneSalida())<span class="px-2 py-0.5 rounded-full text-xs font-semibold bg-amber-50 text-amber-700">Sí</span>@else<span class="text-gray-300">—</span>@endif</td>
                        <td class="py-2.5"><div class="flex items-center gap-3"><a href="{{ route('reciclaje.boletas.show', $b) }}" class="inline-flex items-center gap-1 text-xs font-semibold text-azul-800 hover:text-oro-700"><i data-lucide="eye" class="size-3.5"></i> Ver</a><a href="{{ route('reciclaje.boletas.pdf', $b) }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1 text-xs font-semibold text-gray-500 hover:text-azul-800"><i data-lucide="download" class="size-3.5"></i> PDF</a><a href="{{ route('reciclaje.boletas.edit', $b) }}" class="inline-flex items-center gap-1 text-xs font-semibold text-gray-500 hover:text-azul-800"><i data-lucide="pencil" class="size-3.5"></i> Editar</a>@if(\App\Support\Reciclaje::esJefe())<form action="{{ route('reciclaje.boletas.destroy', $b) }}" method="POST" data-confirm="¿Eliminar?">@csrf @method('DELETE')<button class="inline-flex items-center text-xs font-semibold text-red-500 hover:text-red-700"><i data-lucide="trash-2" class="size-3.5"></i></button></form>@endif</div></td>
                    </tr>
                @empty<tr><td colspan="6" class="py-8 text-center text-gray-400">No hay boletas en el período seleccionado.</td></tr>@endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $boletas->links() }}</div>
    </div>
</x-reciclaje.pagina>
