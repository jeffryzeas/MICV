<x-reciclaje.pagina titulo="Pichinga" activo="rec-pichingas">
    <x-slot name="header">
        <div class="flex items-center justify-between flex-wrap gap-3">
            <div class="flex items-center gap-3">
                <i data-lucide="package-check" class="size-5 text-azul-800"></i>
                <h2 class="text-xl font-bold text-azul-950">{{ $tipo->nombre }}</h2>
                <span class="px-3 py-1 rounded-full text-xs font-bold {{ $tipo->activo ? 'bg-emerald-100 text-emerald-700' : 'bg-gray-200 text-gray-600' }}">{{ $tipo->activo ? 'ACTIVO' : 'INACTIVO' }}</span>
            </div>
            <a href="{{ route('reciclaje.pichingas.index') }}" class="inline-flex items-center gap-2 border border-gray-300 hover:bg-gray-50 text-sm px-3 py-2 rounded-lg"><i data-lucide="arrow-left" class="size-4"></i> Volver</a>
        </div>
    </x-slot>

    @php
        $tabs = ['resumen', 'entrada', 'salida', 'historial'];
        $tabInicial = in_array(request('tab'), $tabs, true) ? request('tab') : 'resumen';
        if ($tabInicial === 'entrada' && ! $tipo->activo) $tabInicial = 'resumen';
    @endphp

    <div class="max-w-5xl mx-auto" x-data="{ tab: '{{ $tabInicial }}' }">
        <div class="flex flex-wrap gap-1 bg-white rounded-xl shadow p-1 mb-6">
            <button type="button" @click="tab='resumen'" :class="tab==='resumen' ? 'bg-azul-800 text-white' : 'text-gray-600 hover:bg-gray-50'" class="inline-flex items-center gap-2 px-4 py-2 rounded-lg text-sm font-semibold"><i data-lucide="gauge" class="size-4"></i> Resumen</button>
            @if($tipo->activo)<button type="button" @click="tab='entrada'" :class="tab==='entrada' ? 'bg-azul-800 text-white' : 'text-gray-600 hover:bg-gray-50'" class="inline-flex items-center gap-2 px-4 py-2 rounded-lg text-sm font-semibold"><i data-lucide="plus-circle" class="size-4"></i> Entrada (lavado)</button>@endif
            <button type="button" @click="tab='salida'" :class="tab==='salida' ? 'bg-azul-800 text-white' : 'text-gray-600 hover:bg-gray-50'" class="inline-flex items-center gap-2 px-4 py-2 rounded-lg text-sm font-semibold"><i data-lucide="minus-circle" class="size-4"></i> Salida</button>
            <button type="button" @click="tab='historial'" :class="tab==='historial' ? 'bg-azul-800 text-white' : 'text-gray-600 hover:bg-gray-50'" class="inline-flex items-center gap-2 px-4 py-2 rounded-lg text-sm font-semibold"><i data-lucide="history" class="size-4"></i> Historial</button>
        </div>

        {{-- RESUMEN --}}
        <div x-show="tab==='resumen'" x-cloak class="space-y-4">
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div class="bg-white rounded-xl shadow p-4 flex items-center gap-3"><div class="size-11 rounded-xl bg-emerald-500/15 flex items-center justify-center shrink-0"><i data-lucide="arrow-down-to-line" class="size-5 text-emerald-600"></i></div><div><div class="text-xs text-gray-500">Entradas (lavadas)</div><div class="text-xl font-bold text-emerald-700">{{ $totales['lavadas'] }}</div></div></div>
                <div class="bg-white rounded-xl shadow p-4 flex items-center gap-3"><div class="size-11 rounded-xl bg-amber-500/15 flex items-center justify-center shrink-0"><i data-lucide="arrow-up-from-line" class="size-5 text-amber-600"></i></div><div><div class="text-xs text-gray-500">Salidas</div><div class="text-xl font-bold text-amber-600">{{ $totales['salidas'] }}</div></div></div>
                <div class="bg-white rounded-xl shadow p-4 flex items-center gap-3"><div class="size-11 rounded-xl {{ $totales['disponible'] > 0 ? 'bg-azul-800/10' : 'bg-gray-500/10' }} flex items-center justify-center shrink-0"><i data-lucide="boxes" class="size-5 {{ $totales['disponible'] > 0 ? 'text-azul-800' : 'text-gray-500' }}"></i></div><div><div class="text-xs text-gray-500">Disponible</div><div class="text-xl font-bold {{ $totales['disponible'] > 0 ? 'text-azul-950' : 'text-gray-500' }}">{{ $totales['disponible'] }}</div></div></div>
            </div>
            <div class="bg-azul-50 border border-azul-100 rounded-xl px-4 py-3 text-sm text-gray-600 flex gap-3"><i data-lucide="calendar-days" class="size-4 text-azul-800 mt-0.5 shrink-0"></i><div><strong>Hoy:</strong> {{ $totales['hoy_lavadas'] }} entrada(s) y {{ $totales['hoy_salidas'] }} salida(s). @if(! $tipo->activo) Este tipo está <strong>inactivo</strong>: no admite entradas nuevas, solo salidas. @endif</div></div>
        </div>

        {{-- ENTRADA --}}
        @if($tipo->activo)
        <div x-show="tab==='entrada'" x-cloak class="bg-white rounded-xl shadow p-6">
            <div class="flex items-center justify-between gap-3 mb-4 flex-wrap"><h3 class="flex items-center gap-2 text-sm font-bold uppercase text-azul-800"><i data-lucide="plus-circle" class="size-4"></i> Registrar entrada (pichingas lavadas)</h3><span class="text-xs text-gray-500">Disponible actual: <strong>{{ $totales['disponible'] }}</strong></span></div>
            <form action="{{ route('pichingas.tipo.movimiento', $tipo) }}" method="POST" class="grid md:grid-cols-5 gap-3 items-end">
                @csrf
                <input type="hidden" name="movimiento" value="lavada">
                <div><label class="block text-xs font-medium text-gray-500 mb-1">Fecha</label><input type="date" name="fecha" value="{{ old('fecha', now()->format('Y-m-d')) }}" required class="w-full rounded-lg border-gray-300 text-sm focus:border-azul-600 focus:ring-azul-600"></div>
                <div><label class="block text-xs font-medium text-gray-500 mb-1">Cantidad</label><input type="number" name="cantidad" min="1" step="1" value="{{ old('cantidad') }}" required placeholder="0" class="w-full rounded-lg border-gray-300 text-sm focus:border-azul-600 focus:ring-azul-600"></div>
                <div><label class="block text-xs font-medium text-gray-500 mb-1">Responsable</label><select name="responsable" required class="w-full rounded-lg border-gray-300 text-sm focus:border-azul-600 focus:ring-azul-600"><option value="">— Elegí —</option>@foreach($personal as $per)<option value="{{ $per->nombre }}" @selected(old('responsable')===$per->nombre)>{{ $per->nombre }}</option>@endforeach</select></div>
                <div><label class="block text-xs font-medium text-gray-500 mb-1">Nota</label><input type="text" name="nota" value="{{ old('nota') }}" maxlength="255" placeholder="Opcional" class="w-full rounded-lg border-gray-300 text-sm focus:border-azul-600 focus:ring-azul-600"></div>
                <button class="inline-flex items-center justify-center gap-2 bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-semibold px-4 py-2 rounded-lg"><i data-lucide="plus" class="size-4"></i> Registrar entrada</button>
            </form>
        </div>
        @endif

        {{-- SALIDA --}}
        <div x-show="tab==='salida'" x-cloak class="bg-white rounded-xl shadow p-6">
            <div class="flex items-center justify-between gap-3 mb-4 flex-wrap"><h3 class="flex items-center gap-2 text-sm font-bold uppercase text-azul-800"><i data-lucide="minus-circle" class="size-4"></i> Registrar salida</h3><span class="text-xs text-gray-500">Máximo disponible: <strong>{{ $totales['disponible'] }}</strong></span></div>
            @if($totales['disponible'] > 0)
            <form action="{{ route('pichingas.tipo.movimiento', $tipo) }}" method="POST" class="grid md:grid-cols-5 gap-3 items-end">
                @csrf
                <input type="hidden" name="movimiento" value="salida">
                <div><label class="block text-xs font-medium text-gray-500 mb-1">Fecha</label><input type="date" name="fecha" value="{{ old('fecha', now()->format('Y-m-d')) }}" required class="w-full rounded-lg border-gray-300 text-sm focus:border-azul-600 focus:ring-azul-600"></div>
                <div><label class="block text-xs font-medium text-gray-500 mb-1">Cantidad</label><input type="number" name="cantidad" min="1" max="{{ $totales['disponible'] }}" step="1" value="{{ old('cantidad') }}" required placeholder="0" class="w-full rounded-lg border-gray-300 text-sm focus:border-azul-600 focus:ring-azul-600"></div>
                <div><label class="block text-xs font-medium text-gray-500 mb-1">Responsable</label><select name="responsable" required class="w-full rounded-lg border-gray-300 text-sm focus:border-azul-600 focus:ring-azul-600"><option value="">— Elegí —</option>@foreach($personal as $per)<option value="{{ $per->nombre }}" @selected(old('responsable')===$per->nombre)>{{ $per->nombre }}</option>@endforeach</select></div>
                <div><label class="block text-xs font-medium text-gray-500 mb-1">Nota</label><input type="text" name="nota" value="{{ old('nota') }}" maxlength="255" placeholder="Ej. cliente, despacho..." class="w-full rounded-lg border-gray-300 text-sm focus:border-azul-600 focus:ring-azul-600"></div>
                <button class="inline-flex items-center justify-center gap-2 bg-azul-800 hover:bg-oro-500 text-white text-sm font-semibold px-4 py-2 rounded-lg"><i data-lucide="minus" class="size-4"></i> Registrar salida</button>
            </form>
            <p class="text-xs text-gray-400 mt-3">El sistema no permite sacar más de lo disponible.</p>
            @else
            <div class="text-sm text-gray-500 bg-gray-50 rounded-lg px-4 py-6 text-center">No hay pichingas disponibles de este tipo. Registre primero una entrada.</div>
            @endif
        </div>

        {{-- HISTORIAL --}}
        <div x-show="tab==='historial'" x-cloak class="bg-white rounded-xl shadow p-6">
            <div class="flex items-center justify-between flex-wrap gap-3 mb-4">
                <div><h3 class="flex items-center gap-2 text-sm font-bold uppercase text-azul-800"><i data-lucide="history" class="size-4"></i> Historial de {{ $tipo->nombre }}</h3><p class="text-xs text-gray-400 mt-1">Por defecto se carga el mes actual. Use Editar o Eliminar si se equivocó.</p></div>
                <a href="{{ route('reciclaje.pichingas.pdf', ['tipo' => $tipo->nombre, 'clase' => 'inventario', 'desde' => $desde, 'hasta' => $hasta]) }}" target="_blank" class="inline-flex items-center gap-2 border border-red-200 text-red-700 hover:bg-red-50 text-xs font-semibold px-3 py-2 rounded-lg"><i data-lucide="file-text" class="size-4"></i> PDF del período</a>
            </div>
            <form method="GET" class="grid sm:grid-cols-2 lg:grid-cols-6 gap-2 items-end mb-4 bg-gray-50 rounded-lg p-3">
                <input type="hidden" name="tab" value="historial">
                <div class="lg:col-span-2"><label class="block text-xs font-medium text-gray-500 mb-1">Desde</label><input type="date" name="desde" value="{{ $desde }}" class="w-full rounded-lg border-gray-300 text-sm focus:border-azul-600 focus:ring-azul-600"></div>
                <div class="lg:col-span-2"><label class="block text-xs font-medium text-gray-500 mb-1">Hasta</label><input type="date" name="hasta" value="{{ $hasta }}" class="w-full rounded-lg border-gray-300 text-sm focus:border-azul-600 focus:ring-azul-600"></div>
                <button class="inline-flex items-center justify-center gap-1 bg-azul-800 hover:bg-oro-500 text-white text-xs font-semibold px-3 py-2 rounded-lg"><i data-lucide="filter" class="size-3.5"></i> Filtrar</button>
                <a href="{{ route('pichingas.tipo.show', [$tipo, 'tab' => 'historial']) }}" class="inline-flex items-center justify-center gap-1 border border-gray-300 hover:bg-white text-gray-600 text-xs font-semibold px-3 py-2 rounded-lg"><i data-lucide="calendar-days" class="size-3.5"></i> Mes actual</a>
            </form>

            <div class="grid grid-cols-2 gap-3 mb-4">
                <div class="rounded-lg border border-emerald-100 bg-emerald-50 px-4 py-3"><div class="text-[11px] uppercase font-semibold text-emerald-700">Entradas período</div><div class="text-lg font-bold text-emerald-800">{{ $totalesPeriodo['lavadas'] }}</div></div>
                <div class="rounded-lg border border-amber-100 bg-amber-50 px-4 py-3"><div class="text-[11px] uppercase font-semibold text-amber-700">Salidas período</div><div class="text-lg font-bold text-amber-800">{{ $totalesPeriodo['salidas'] }}</div></div>
            </div>

            @php $volver = request()->fullUrlWithQuery(['tab' => 'historial']); @endphp
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead><tr class="text-left text-xs uppercase text-gray-500 border-b"><th class="py-2 pr-3">Fecha</th><th class="py-2 pr-3">Operación</th><th class="py-2 pr-3 text-center">Cantidad</th><th class="py-2 pr-3">Responsable</th><th class="py-2 pr-3">Nota</th><th class="py-2 text-right">Acciones</th></tr></thead>
                    @forelse($movimientos as $m)
                        @include('reciclaje.pichingas._fila_movimiento', ['m' => $m, 'volver' => $volver, 'mostrarFecha' => true, 'mostrarTipo' => false, 'mostrarOperacion' => true, 'columnas' => 6])
                    @empty
                        <tbody><tr><td colspan="6" class="py-6 text-center text-gray-400">No hay movimientos en el período seleccionado.</td></tr></tbody>
                    @endforelse
                </table>
            </div>
            <div class="mt-4">{{ $movimientos->links() }}</div>
        </div>
    </div>
</x-reciclaje.pagina>
