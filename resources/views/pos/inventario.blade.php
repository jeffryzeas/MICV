@php
    $cant = fn ($n) => rtrim(rtrim(number_format((float) $n, 2, '.', ','), '0'), '.');
    $t = $totales;
    $qs = array_filter($f);
    $ej = \App\Support\Ejemplos::de($cfg->pais);
@endphp
<x-layout titulo="Inventario valorizado" activo="pos-inventario">
    @include('pos._barra')
    <div class="page-heading">
        <p class="text-sm text-gray-500">Lo que hay en bodega hoy: cuánto le costó, cuánto vale vendido y cuánto le dejaría de ganancia.</p>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('pos.inventario.exportar', $qs + ['formato' => 'excel']) }}" class="btn btn-sec" data-sin-cargando><x-icono name="file-spreadsheet" class="size-4"/><span>Excel</span></a>
            <a href="{{ route('pos.inventario.exportar', $qs + ['formato' => 'pdf']) }}" class="btn btn-sec" target="_blank" rel="noopener" data-sin-cargando><x-icono name="file-down" class="size-4"/><span>PDF</span></a>
            <x-ui.button :href="route('pos.productos')" variant="secondary" icon="package">Productos</x-ui.button>
        </div>
    </div>

    {{-- Lo más importante, grande y siempre a la vista --}}
    <div class="mb-5 grid grid-cols-1 gap-3 sm:grid-cols-3">
        <div class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-gray-900/5">
            <p class="flex items-center gap-2 text-sm font-semibold text-gray-500"><x-icono name="wallet" class="size-4"/>Valor al costo</p>
            <p class="mt-1 text-3xl font-black tabular-nums text-azul-950">{{ $cfg->dinero($t['valor_costo']) }}</p>
            <p class="mt-1 text-xs text-gray-500">Lo que le costó todo lo que tiene.</p>
        </div>
        <div class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-gray-900/5">
            <p class="flex items-center gap-2 text-sm font-semibold text-gray-500"><x-icono name="tags" class="size-4"/>Valor a la venta</p>
            <p class="mt-1 text-3xl font-black tabular-nums text-azul-950">{{ $cfg->dinero($t['valor_venta']) }}</p>
            <p class="mt-1 text-xs text-gray-500">Lo que cobraría si lo vende todo a su precio.</p>
        </div>
        <div class="rounded-2xl bg-emerald-600 p-5 text-white shadow-sm">
            <p class="flex items-center gap-2 text-sm font-semibold text-emerald-50"><x-icono name="piggy-bank" class="size-4"/>Ganancia del inventario</p>
            <p class="mt-1 text-3xl font-black tabular-nums">{{ $cfg->dinero($t['ganancia']) }}</p>
            <p class="mt-1 text-xs text-emerald-50">@if($t['margen'] !== null)Margen de {{ $cant($t['margen']) }} %. @endif{{ $cfg->preciosIncluyen() ? 'Sin el impuesto incluido en el precio.' : 'Venta menos costo.' }}</p>
        </div>
    </div>
    <div class="mb-5 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <div class="stat-card"><p class="text-sm text-gray-500">Productos</p><strong class="mt-1 block text-2xl font-bold tabular-nums text-azul-950">{{ $t['productos'] }}</strong></div>
        <div class="stat-card"><p class="text-sm text-gray-500">Unidades en bodega</p><strong class="mt-1 block text-2xl font-bold tabular-nums text-azul-950">{{ $cant($t['unidades']) }}</strong></div>
        <a href="{{ route('pos.inventario', ['ver' => 'bajo']) }}" class="stat-card hover:ring-2 hover:ring-amber-200"><p class="text-sm text-gray-500">Por agotarse / agotados</p><strong @class(['mt-1 block text-2xl font-bold tabular-nums', 'text-red-600' => $t['bajos'], 'text-azul-950' => !$t['bajos']])>{{ $t['bajos'] }} / {{ $t['agotados'] }}</strong></a>
        <a href="{{ route('pos.inventario', ['ver' => 'sin_costo']) }}" class="stat-card hover:ring-2 hover:ring-amber-200"><p class="text-sm text-gray-500">Sin costo registrado</p><strong @class(['mt-1 block text-2xl font-bold tabular-nums', 'text-amber-600' => $t['sin_costo'], 'text-azul-950' => !$t['sin_costo']])>{{ $t['sin_costo'] }}</strong>
            @if($t['sin_costo'])<span class="mt-1 block text-xs text-amber-700">Póngales costo para que la ganancia sea real.</span>@endif</a>
    </div>
    @if($general)
        <p class="mb-3 rounded-lg bg-blue-50 px-3 py-2 text-xs text-azul-900">Mostrando solo lo filtrado. Todo el inventario: costo {{ $cfg->dinero($general['valor_costo']) }} · venta {{ $cfg->dinero($general['valor_venta']) }} · ganancia <b>{{ $cfg->dinero($general['ganancia']) }}</b>. <a href="{{ route('pos.inventario') }}" class="font-semibold underline">Quitar filtro</a></p>
    @endif

    <form method="GET" class="toolbar">
        <label class="min-w-[200px] flex-1">Buscar
            <x-pos.buscar :value="$f['q'] ?? ''" :placeholder="'Nombre o SKU · ej. '.$ej['codigo_barras']" /></label>
        <label>Categoría
            <select name="categoria" class="campo" onchange="this.form.submit()"><option value="">Todas</option>@foreach($categorias as $c)<option value="{{ $c->id }}" @selected(($f['categoria'] ?? '') == $c->id)>{{ $c->nombre }}</option>@endforeach</select></label>
        <label>Mostrar
            <select name="ver" class="campo" onchange="this.form.submit()"><option value="">Todo</option><option value="bajo" @selected(($f['ver'] ?? '') === 'bajo')>Por agotarse</option><option value="agotado" @selected(($f['ver'] ?? '') === 'agotado')>Agotados</option><option value="sin_costo" @selected(($f['ver'] ?? '') === 'sin_costo')>Sin costo</option></select></label>
        <x-ui.button type="submit" variant="secondary" icon="search">Buscar</x-ui.button>
    </form>

    {{-- Celular: tarjetas --}}
    <div class="space-y-2 md:hidden">
        @forelse($filas as $x)
            <a href="{{ route('pos.productos.ficha', $x->producto) }}" class="block rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-900/5">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0"><div class="font-semibold text-azul-950 break-words">{{ $x->producto->nombre }}</div><div class="text-xs text-gray-500">{{ $cant($x->stock) }} {{ $x->producto->unidad }} · costo {{ $cfg->dinero($x->costo) }} · precio {{ $cfg->dinero($x->precio) }}</div></div>
                    @if($x->agotado)<span class="shrink-0 rounded-full bg-red-50 px-2 py-0.5 text-xs font-bold text-red-700">Agotado</span>@elseif($x->bajo)<span class="shrink-0 rounded-full bg-amber-50 px-2 py-0.5 text-xs font-bold text-amber-700">Por agotarse</span>@endif
                </div>
                <div class="mt-2 grid grid-cols-3 gap-2 text-center text-xs">
                    <div class="rounded-lg bg-gray-50 p-2"><span class="block text-gray-500">Costo</span><b class="tabular-nums">{{ $cfg->dinero($x->valor_costo) }}</b></div>
                    <div class="rounded-lg bg-gray-50 p-2"><span class="block text-gray-500">Venta</span><b class="tabular-nums">{{ $cfg->dinero($x->valor_venta) }}</b></div>
                    <div class="rounded-lg bg-emerald-50 p-2"><span class="block text-emerald-700">Ganancia</span><b class="tabular-nums text-emerald-800">{{ $cfg->dinero($x->ganancia) }}</b></div>
                </div>
            </a>
        @empty
            <div class="rounded-xl bg-white p-8 text-center text-sm text-gray-500 ring-1 ring-gray-900/5">No hay productos con control de existencias{{ $f ? ' con ese filtro' : '' }}.</div>
        @endforelse
    </div>

    <div class="table-wrap hidden md:block">
        <table class="tabla">
            <thead><tr><th>Producto</th><th class="text-right">Existencias</th><th class="text-right">Costo</th><th class="text-right">Precio</th><th class="text-right">Valor al costo</th><th class="text-right">Valor a la venta</th><th class="text-right">Ganancia</th><th class="text-right">Margen</th><th></th></tr></thead>
            <tbody>
            @forelse($filas as $x)
                <tr>
                    <td><a href="{{ route('pos.productos.ficha', $x->producto) }}" class="font-semibold text-azul-950 hover:underline">{{ $x->producto->nombre }}</a>
                        <span class="block text-xs text-gray-500">{{ $x->producto->categoria?->nombre ?? 'Sin categoría' }}@if($x->producto->codigo) · <span class="font-mono">SKU {{ $x->producto->codigo }}</span>@endif</span></td>
                    <td @class(['text-right tabular-nums font-semibold', 'text-red-600' => $x->bajo])>{{ $cant($x->stock) }} <span class="text-xs font-normal text-gray-400">{{ $x->producto->unidad }}</span></td>
                    <td @class(['text-right tabular-nums', 'text-amber-600' => $x->sin_costo])>{{ $x->sin_costo ? 'Sin costo' : $cfg->dinero($x->costo) }}</td>
                    <td class="text-right tabular-nums">{{ $cfg->dinero($x->precio) }}</td>
                    <td class="text-right tabular-nums">{{ $cfg->dinero($x->valor_costo) }}</td>
                    <td class="text-right tabular-nums">{{ $cfg->dinero($x->valor_venta) }}</td>
                    <td @class(['text-right font-bold tabular-nums', 'text-emerald-700' => $x->ganancia >= 0, 'text-red-600' => $x->ganancia < 0])>{{ $cfg->dinero($x->ganancia) }}</td>
                    <td class="text-right text-sm tabular-nums text-gray-600">{{ $x->margen !== null ? $cant($x->margen).' %' : '—' }}</td>
                    <td class="text-right"><a href="{{ route('pos.productos.ficha', $x->producto) }}" class="btn btn-sec">Ficha</a></td>
                </tr>
            @empty
                <tr><td colspan="9" class="py-10 text-center text-gray-500">No hay productos con control de existencias{{ $f ? ' con ese filtro' : '' }}.</td></tr>
            @endforelse
            </tbody>
            @if($filas->isNotEmpty())
                <tfoot><tr class="font-bold"><td>TOTAL</td><td class="text-right tabular-nums">{{ $cant($t['unidades']) }}</td><td></td><td></td>
                    <td class="text-right tabular-nums">{{ $cfg->dinero($t['valor_costo']) }}</td><td class="text-right tabular-nums">{{ $cfg->dinero($t['valor_venta']) }}</td>
                    <td class="text-right tabular-nums text-emerald-700">{{ $cfg->dinero($t['ganancia']) }}</td><td class="text-right tabular-nums">{{ $t['margen'] !== null ? $cant($t['margen']).' %' : '' }}</td><td></td></tr></tfoot>
            @endif
        </table>
    </div>
</x-layout>
