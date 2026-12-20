<x-reciclaje.pagina titulo="Solventes" activo="rec-solventes">
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <div class="flex items-center gap-2"><i data-lucide="fuel" class="size-5 text-azul-800"></i><h2 class="text-xl font-bold text-azul-950">Solventes (Thinner / Varsol)</h2></div>
            <a href="{{ route('reciclaje.solventes.create') }}" class="inline-flex items-center gap-2 bg-oro-500 hover:bg-oro-700 text-white text-sm font-semibold px-4 py-2.5 rounded-lg"><i data-lucide="plus" class="size-4"></i> Nuevo estañón</a>
        </div>
    </x-slot>

    <div class="bg-white rounded-xl shadow p-6">
        <div class="flex items-start gap-3 bg-azul-50 border border-azul-100 rounded-lg px-4 py-3 mb-4">
            <i data-lucide="info" class="size-4 text-azul-800 mt-0.5 shrink-0"></i>
            <p class="text-xs text-gray-600">Por defecto se muestran únicamente los solventes <strong>activos</strong>. Los finalizados quedan en histórico y se consultan con el filtro de estado y, si se desea, por rango de fechas.</p>
        </div>

        <form method="GET" class="grid lg:grid-cols-12 gap-2 mb-5 items-end">
            <div class="lg:col-span-4">
                <label class="block text-xs font-medium text-gray-500 mb-1">Buscar</label>
                <div class="relative"><i data-lucide="search" class="absolute left-3 top-2.5 size-4 text-gray-400"></i><input type="text" name="q" value="{{ request('q') }}" placeholder="Nombre o código..." class="w-full rounded-lg border-gray-300 pl-9 text-sm focus:border-azul-600 focus:ring-azul-600"></div>
            </div>
            <div class="lg:col-span-2">
                <label class="block text-xs font-medium text-gray-500 mb-1">Tipo</label>
                <select name="tipo" class="w-full rounded-lg border-gray-300 text-sm focus:border-azul-600 focus:ring-azul-600"><option value="">Todos</option><option value="thinner" @selected(request('tipo')==='thinner')>Thinner</option><option value="varsol" @selected(request('tipo')==='varsol')>Varsol</option></select>
            </div>
            <div class="lg:col-span-2">
                <label class="block text-xs font-medium text-gray-500 mb-1">Estado</label>
                <select name="estado" class="w-full rounded-lg border-gray-300 text-sm focus:border-azul-600 focus:ring-azul-600">
                    <option value="activo" @selected($estado==='activo')>Activos</option>
                    <option value="finalizado" @selected($estado==='finalizado')>Finalizados / inactivos</option>
                    <option value="todos" @selected($estado==='todos')>Todos</option>
                </select>
            </div>
            <div class="lg:col-span-2"><label class="block text-xs font-medium text-gray-500 mb-1">Desde</label><input type="date" name="fecha_desde" value="{{ $desde }}" class="w-full rounded-lg border-gray-300 text-sm focus:border-azul-600 focus:ring-azul-600"></div>
            <div class="lg:col-span-2"><label class="block text-xs font-medium text-gray-500 mb-1">Hasta</label><input type="date" name="fecha_hasta" value="{{ $hasta }}" class="w-full rounded-lg border-gray-300 text-sm focus:border-azul-600 focus:ring-azul-600"></div>
            <div class="lg:col-span-12 flex flex-wrap justify-end gap-2 mt-1">
                <a href="{{ route('reciclaje.solventes.index') }}" class="inline-flex items-center gap-2 border border-gray-300 hover:bg-gray-50 text-gray-700 text-sm font-semibold px-4 py-2 rounded-lg"><i data-lucide="rotate-ccw" class="size-4"></i> Limpiar</a>
                <button class="inline-flex items-center gap-2 bg-azul-800 hover:bg-oro-500 text-white text-sm font-semibold px-4 py-2 rounded-lg"><i data-lucide="filter" class="size-4"></i> Aplicar filtros</button>
            </div>
        </form>

        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead><tr class="text-left text-xs uppercase text-gray-500 border-b"><th class="py-2 pr-3">Nombre</th><th class="py-2 pr-3">Tipo</th><th class="py-2 pr-3">Propósito</th><th class="py-2 pr-3 text-center">Total</th><th class="py-2 pr-3 text-center">Disponible</th><th class="py-2 pr-3">Estado</th><th class="py-2">Acciones</th></tr></thead>
                <tbody>
                @forelse ($solventes as $s)
                    <tr class="border-b last:border-0">
                        <td class="py-2.5 pr-3 font-medium">{{ $s->nombre }} @if($s->codigo)<span class="block text-[10px] font-mono text-gray-400">{{ $s->codigo }}</span>@endif</td>
                        <td class="py-2.5 pr-3">{{ \App\Models\Reciclaje\Solvente::tipos()[$s->tipo] ?? $s->tipo }}</td>
                        <td class="py-2.5 pr-3">{{ \App\Models\Reciclaje\Solvente::propositos()[$s->proposito] ?? $s->proposito }}</td>
                        <td class="py-2.5 pr-3 text-center">{{ rtrim(rtrim(number_format($s->galones_total,2),'0'),'.') }} gal</td>
                        <td class="py-2.5 pr-3 text-center font-bold {{ $s->disponible() <= 5 ? 'text-red-600' : 'text-emerald-700' }}">{{ rtrim(rtrim(number_format($s->disponible(),2),'0'),'.') }} gal</td>
                        <td class="py-2.5 pr-3"><span class="px-2 py-0.5 rounded-full text-xs font-semibold {{ $s->estado === 'finalizado' ? 'bg-gray-100 text-gray-600' : 'bg-emerald-50 text-emerald-700' }}">{{ $s->estado === 'finalizado' ? 'Finalizado' : 'Activo' }}</span>@if($s->fecha_finalizado)<span class="block text-[10px] text-gray-400 mt-1">{{ optional($s->fecha_finalizado)->format('d/m/Y') }}</span>@endif</td>
                        <td class="py-2.5"><div class="flex items-center gap-3">
                            <a href="{{ route('reciclaje.solventes.show', $s) }}" class="inline-flex items-center gap-1 text-xs font-semibold text-azul-800 hover:text-oro-700"><i data-lucide="eye" class="size-3.5"></i> Ver</a>
                            @if(\App\Support\Reciclaje::esJefe())<form action="{{ route('reciclaje.solventes.destroy', $s) }}" method="POST" data-confirm="¿Eliminar este solvente y todos sus retiros?">@csrf @method('DELETE')<button class="inline-flex items-center text-xs font-semibold text-red-500 hover:text-red-700"><i data-lucide="trash-2" class="size-3.5"></i></button></form>@endif
                        </div></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="py-8 text-center text-gray-400">No hay solventes que coincidan con los filtros.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $solventes->links() }}</div>
    </div>
</x-reciclaje.pagina>
