<x-reciclaje.pagina titulo="Desechos" activo="rec-desechos">
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <div class="flex items-center gap-2"><i data-lucide="trash-2" class="size-5 text-azul-800"></i><h2 class="text-xl font-bold text-azul-950">Desechos de envases</h2></div>
            <a href="{{ route('reciclaje.desechos.create') }}" class="inline-flex items-center gap-2 bg-oro-500 hover:bg-oro-700 text-white text-sm font-semibold px-4 py-2.5 rounded-lg"><i data-lucide="plus" class="size-4"></i> Registrar desecho</a>
        </div>
    </x-slot>
    <div class="bg-white rounded-xl shadow p-6">
        <form method="GET" class="flex flex-wrap items-center gap-2 mb-4">
            <div class="relative flex-1 min-w-[200px]"><i data-lucide="search" class="absolute left-3 top-2.5 size-4 text-gray-400"></i><input type="text" name="q" value="{{ request('q') }}" placeholder="Buscar por origen, residuo, estañón, persona o nota..." class="w-full rounded-lg border-gray-300 pl-9 text-sm focus:border-azul-600 focus:ring-azul-600"></div>
            <input type="month" name="mes" value="{{ request('mes', $mesFiltro) }}" title="Mes" class="rounded-lg border-gray-300 text-sm focus:border-azul-600 focus:ring-azul-600">
            <input type="date" name="desde" value="{{ request('desde') }}" title="Desde (si se usa rango, reemplaza el mes)" class="rounded-lg border-gray-300 text-sm focus:border-azul-600 focus:ring-azul-600">
            <input type="date" name="hasta" value="{{ request('hasta') }}" title="Hasta (si se usa rango, reemplaza el mes)" class="rounded-lg border-gray-300 text-sm focus:border-azul-600 focus:ring-azul-600">
            <select name="tipo_residuo" title="Tipo de residuo" class="rounded-lg border-gray-300 text-sm focus:border-azul-600 focus:ring-azul-600">
                <option value="">Todos los residuos</option>
                @foreach($tiposResiduo as $tipo)
                    <option value="{{ $tipo }}" @selected(request('tipo_residuo') === $tipo)>{{ $tipo }}</option>
                @endforeach
            </select>
            <button class="inline-flex items-center gap-2 bg-azul-800 hover:bg-oro-500 text-white text-sm font-semibold px-4 py-2 rounded-lg"><i data-lucide="search" class="size-4"></i> Buscar</button>
            <a href="{{ route('reciclaje.desechos.pdf', request()->only(['q','mes','desde','hasta','tipo_residuo'])) }}" target="_blank" class="inline-flex items-center gap-2 border border-gray-300 hover:bg-gray-50 text-sm font-semibold px-4 py-2 rounded-lg"><i data-lucide="file-text" class="size-4"></i> Informe PDF</a>
            @if(request()->hasAny(['q','mes','desde','hasta','tipo_residuo']))<a href="{{ route('reciclaje.desechos.index') }}" class="text-sm text-gray-500 hover:text-gray-700">Limpiar</a>@endif
        </form>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead><tr class="text-left text-xs uppercase text-gray-500 border-b"><th class="py-2 pr-3">Fecha</th><th class="py-2 pr-3 text-center">Peso</th><th class="py-2 pr-3">Origen</th><th class="py-2 pr-3">Tipo estañón</th><th class="py-2 pr-3">Residuo</th><th class="py-2 pr-3">Quién sacó</th><th class="py-2">Acciones</th></tr></thead>
                <tbody>
                @forelse ($desechos as $d)
                    <tr class="border-b last:border-0">
                        <td class="py-2.5 pr-3">{{ optional($d->fecha)->format('d/m/Y') }}</td>
                        <td class="py-2.5 pr-3 text-center font-semibold">{{ $d->peso !== null ? rtrim(rtrim(number_format((float)$d->peso,2),'0'),'.').' kg' : '—' }}</td>
                        <td class="py-2.5 pr-3">{{ $d->origen ?? '—' }}</td>
                        <td class="py-2.5 pr-3">{{ $d->tipo_estanon ?? '—' }}</td>
                        <td class="py-2.5 pr-3">{{ $d->tipo_residuo ?? '—' }}</td>
                        <td class="py-2.5 pr-3">{{ $d->quien_saco ?? '—' }}</td>
                        <td class="py-2.5"><div class="flex items-center gap-3">
                            <a href="{{ route('reciclaje.desechos.edit', $d) }}" class="inline-flex items-center gap-1 text-xs font-semibold text-azul-800 hover:text-oro-700"><i data-lucide="pencil" class="size-3.5"></i> Editar</a>
                            @if(\App\Support\Reciclaje::esJefe())<form action="{{ route('reciclaje.desechos.destroy', $d) }}" method="POST" data-confirm="¿Eliminar este registro de desecho?">@csrf @method('DELETE')<button class="inline-flex items-center text-xs font-semibold text-red-500 hover:text-red-700" title="Eliminar"><i data-lucide="trash-2" class="size-3.5"></i></button></form>@endif
                        </div></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="py-8 text-center text-gray-400">No hay desechos registrados para los filtros seleccionados.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4 flex items-center justify-between">
            <div class="text-sm text-gray-500">Peso total (filtro): <span class="font-bold text-azul-950">{{ rtrim(rtrim(number_format($pesoTotal,2),'0'),'.') }} kg</span> · {{ $totalRegistros }} {{ $totalRegistros === 1 ? 'registro' : 'registros' }}</div>
            {{ $desechos->links() }}
        </div>
    </div>
</x-reciclaje.pagina>
