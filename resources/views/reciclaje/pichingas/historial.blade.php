<x-reciclaje.pagina titulo="Historial de pichingas" activo="rec-pichingas">
    <x-slot name="header">
        <div class="flex items-center justify-between flex-wrap gap-4">
            <div class="flex items-center gap-3">
                <div class="size-10 rounded-xl bg-azul-50 text-azul-800 flex items-center justify-center"><i data-lucide="history" class="size-5"></i></div>
                <div><h2 class="text-xl font-bold text-azul-950">Historial de Pichingas</h2><p class="text-sm text-gray-500">Consulta, filtros y trazabilidad completa de operaciones.</p></div>
            </div>
            <a href="{{ route('reciclaje.pichingas.index') }}" class="inline-flex items-center gap-2 border border-gray-300 bg-white hover:bg-gray-50 text-sm font-semibold px-4 py-2 rounded-lg"><i data-lucide="arrow-left" class="size-4"></i> Volver a pichingas</a>
        </div>
    </x-slot>

    <div class="max-w-7xl mx-auto space-y-5">
        <section class="bg-white rounded-2xl ring-1 ring-gray-200 overflow-hidden">
            <div class="px-5 md:px-6 py-4 border-b border-gray-100"><h3 class="font-bold text-azul-950">Filtros de consulta</h3><p class="text-sm text-gray-500 mt-1">Puede usar el mes o un rango manual para revisar la operación.</p></div>
            <form method="GET" class="p-5 md:p-6 grid sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <div><label class="block text-xs font-semibold text-gray-600 mb-1.5">Mes</label><input type="month" name="mes" value="{{ $mesFiltro }}" class="w-full rounded-lg border-gray-300 text-sm"></div>
                <div><label class="block text-xs font-semibold text-gray-600 mb-1.5">Desde</label><input type="date" name="desde" value="{{ request('desde') }}" class="w-full rounded-lg border-gray-300 text-sm"></div>
                <div><label class="block text-xs font-semibold text-gray-600 mb-1.5">Hasta</label><input type="date" name="hasta" value="{{ request('hasta') }}" class="w-full rounded-lg border-gray-300 text-sm"></div>
                <div><label class="block text-xs font-semibold text-gray-600 mb-1.5">Tipo</label><select name="tipo" class="w-full rounded-lg border-gray-300 text-sm"><option value="">Todos</option>@foreach($tipos as $t)<option value="{{ $t }}" @selected(request('tipo')===$t)>{{ $t }}</option>@endforeach</select></div>
                <div><label class="block text-xs font-semibold text-gray-600 mb-1.5">Movimiento</label><select name="movimiento" class="w-full rounded-lg border-gray-300 text-sm"><option value="">Todos</option><option value="lavada" @selected(request('movimiento')==='lavada')>Entrada / lavado</option><option value="salida" @selected(request('movimiento')==='salida')>Salida</option></select></div>
                <div><label class="block text-xs font-semibold text-gray-600 mb-1.5">Clase</label><select name="clase" class="w-full rounded-lg border-gray-300 text-sm"><option value="">Todas</option><option value="inventario" @selected(request('clase')==='inventario')>Inventario</option><option value="informativo" @selected(request('clase')==='informativo')>Informativo</option></select></div>
                <div><label class="block text-xs font-semibold text-gray-600 mb-1.5">Responsable</label><select name="responsable" class="w-full rounded-lg border-gray-300 text-sm"><option value="">Todos</option>@foreach($responsables as $r)<option value="{{ $r }}" @selected(request('responsable')===$r)>{{ $r }}</option>@endforeach</select></div>
                <div><label class="block text-xs font-semibold text-gray-600 mb-1.5">Buscar</label><input type="text" name="q" value="{{ request('q') }}" placeholder="Tipo, responsable o nota" class="w-full rounded-lg border-gray-300 text-sm"></div>
                <div class="sm:col-span-2 lg:col-span-4 flex flex-wrap gap-2 pt-1">
                    <button class="inline-flex items-center gap-2 bg-azul-800 hover:bg-azul-700 text-white text-sm font-semibold px-4 py-2.5 rounded-lg"><i data-lucide="filter" class="size-4"></i> Aplicar filtros</button>
                    <a href="{{ route('reciclaje.pichingas.historial') }}" class="inline-flex items-center gap-2 border border-gray-300 hover:bg-gray-50 text-sm font-semibold px-4 py-2.5 rounded-lg"><i data-lucide="rotate-ccw" class="size-4"></i> Limpiar</a>
                    <a href="{{ route('reciclaje.pichingas.pdf', request()->query()) }}" target="_blank" class="inline-flex items-center gap-2 border border-gray-300 hover:bg-gray-50 text-sm font-semibold px-4 py-2.5 rounded-lg"><i data-lucide="file-text" class="size-4"></i> Exportar PDF</a>
                </div>
            </form>
        </section>

        <section class="grid sm:grid-cols-2 xl:grid-cols-4 gap-3">
            <div class="bg-white rounded-2xl ring-1 ring-gray-200 p-5"><div class="text-xs uppercase tracking-wide text-gray-500 font-semibold">Registros</div><div class="text-3xl font-bold text-azul-950 mt-2">{{ $resumen['registros'] }}</div><div class="text-xs text-gray-500 mt-1">Movimientos encontrados</div></div>
            <div class="bg-white rounded-2xl ring-1 ring-gray-200 p-5"><div class="text-xs uppercase tracking-wide text-gray-500 font-semibold">Entradas</div><div class="text-3xl font-bold text-emerald-700 mt-2">{{ $resumen['lavadas'] }}</div><div class="text-xs text-gray-500 mt-1">Lavadas que aumentaron stock</div></div>
            <div class="bg-white rounded-2xl ring-1 ring-gray-200 p-5"><div class="text-xs uppercase tracking-wide text-gray-500 font-semibold">Salidas</div><div class="text-3xl font-bold text-amber-700 mt-2">{{ $resumen['salidas'] }}</div><div class="text-xs text-gray-500 mt-1">Unidades descontadas</div></div>
            <div class="bg-white rounded-2xl ring-1 ring-gray-200 p-5"><div class="text-xs uppercase tracking-wide text-gray-500 font-semibold">Informativos</div><div class="text-3xl font-bold text-gray-800 mt-2">{{ $resumen['informativas'] }}</div><div class="text-xs text-gray-500 mt-1">Sin impacto en stock</div></div>
        </section>

        <section class="bg-white rounded-2xl ring-1 ring-gray-200 overflow-hidden">
            <div class="px-5 md:px-6 py-5 border-b border-gray-100 flex items-center justify-between gap-3 flex-wrap">
                <div><h3 class="font-bold text-azul-950">Detalle de operaciones</h3><p class="text-sm text-gray-500 mt-1">{{ \Illuminate\Support\Carbon::parse($desde)->format('d/m/Y') }} al {{ \Illuminate\Support\Carbon::parse($hasta)->format('d/m/Y') }}</p></div>
                <span class="text-xs font-semibold text-gray-500 bg-gray-100 rounded-full px-3 py-1.5">{{ $resumen['registros'] }} registro(s)</span>
            </div>
            <div class="overflow-x-auto px-6">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500"><tr><th class="py-3 pr-3 text-left">Fecha</th><th class="py-3 pr-3 text-left">Tipo / descripción</th><th class="py-3 pr-3 text-left">Operación</th><th class="py-3 pr-3 text-center">Cantidad</th><th class="py-3 pr-3 text-left">Responsable</th><th class="py-3 pr-3 text-left">Nota</th><th class="py-3 text-right">Acciones</th></tr></thead>
                    @php $volver = request()->fullUrl(); @endphp
                    @forelse($movimientos as $m)
                        @include('reciclaje.pichingas._fila_movimiento', ['m' => $m, 'volver' => $volver, 'mostrarFecha' => true, 'mostrarTipo' => true, 'mostrarOperacion' => true, 'columnas' => 7])
                    @empty
                        <tbody><tr><td colspan="7" class="px-6 py-12 text-center text-gray-400">No hay movimientos con esos filtros.</td></tr></tbody>
                    @endforelse
                </table>
            </div>
            <div class="px-5 md:px-6 py-4 border-t border-gray-100">{{ $movimientos->links() }}</div>
        </section>
    </div>
</x-reciclaje.pagina>
