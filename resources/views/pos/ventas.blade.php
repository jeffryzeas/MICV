@php $in = 'campo w-full'; $pagoTxt = fn ($v) => $v->pagos->map(fn ($p) => $cfg->nombreMetodo($p->metodo))->unique()->implode(' + '); @endphp
<x-layout titulo="Ventas y comprobantes" activo="pos-ventas">
    @include('pos._barra')
    <form class="mb-4 grid grid-cols-2 items-end gap-2 rounded-2xl bg-white p-3 shadow-sm ring-1 ring-gray-900/5 sm:flex sm:flex-wrap">
        <label class="text-xs text-gray-500">Desde<input type="date" name="desde" value="{{ $desde->format('Y-m-d') }}" class="{{ $in }} block"></label>
        <label class="text-xs text-gray-500">Hasta<input type="date" name="hasta" value="{{ $hasta->format('Y-m-d') }}" class="{{ $in }} block"></label>
        <label class="text-xs text-gray-500">Pago<select name="metodo" class="{{ $in }} block"><option value="">Todos</option>@foreach($cfg->metodosActivos() as $m)<option value="{{ $m['clave'] }}" @selected(request('metodo') === $m['clave'])>{{ $m['nombre'] }}</option>@endforeach</select></label>
        <label class="text-xs text-gray-500">Estado<select name="estado" class="{{ $in }} block"><option value="">Todas</option><option value="pagada" @selected(request('estado') === 'pagada')>Pagadas</option><option value="anulada" @selected(request('estado') === 'anulada')>Anuladas</option></select></label>
        <label class="col-span-2 text-xs text-gray-500 sm:min-w-[160px] sm:flex-1">Buscar<input type="search" name="q" value="{{ request('q') }}" placeholder="Número o cliente" class="{{ $in }} block w-full"></label>
        <button class="col-span-2 rounded-lg bg-azul-800 px-4 py-2.5 text-sm font-semibold text-white">Filtrar</button>
    </form>
    <x-exportar :ruta="route('pos.ventas.exportar')"/>
    <div class="mb-4 grid grid-cols-2 gap-3 sm:grid-cols-3">
        <div class="bg-white rounded-2xl shadow-sm ring-1 ring-gray-900/5 p-4"><p class="text-[11px] uppercase font-bold text-gray-500">Ventas</p><p class="text-2xl font-bold text-azul-950">{{ $totales->n }}</p></div>
        <div class="bg-white rounded-2xl shadow-sm ring-1 ring-gray-900/5 p-4"><p class="text-[11px] uppercase font-bold text-gray-500">Total</p><p class="break-words text-xl font-bold text-azul-950 tabular-nums sm:text-2xl">{{ $cfg->dinero($totales->total) }}</p></div>
        <div @class(['bg-white rounded-2xl shadow-sm ring-1 ring-gray-900/5 p-4', 'hidden' => !$cfg->usaImpuesto() && (float) $totales->impuesto <= 0])><p class="text-[11px] uppercase font-bold text-gray-500">{{ $cfg->impuesto_nombre }}</p><p class="break-words text-xl font-bold text-azul-950 tabular-nums sm:text-2xl">{{ $cfg->dinero($totales->impuesto) }}</p></div>
    </div>
    {{-- Celular: tarjetas. Desde sm: tabla. --}}
    <div class="divide-y divide-gray-100 overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-gray-900/5 sm:hidden">
        @forelse($ventas as $v)
            <a href="{{ route('pos.ventas.show', $v) }}" class="flex items-center gap-3 p-3 active:bg-gray-50 {{ $v->estado === 'anulada' ? 'opacity-60' : '' }}">
                <div class="min-w-0 flex-1">
                    <p class="flex items-center gap-2 font-mono text-sm font-semibold">{{ $v->numero }}@if($v->estado === 'anulada')<span class="rounded-full bg-red-50 px-2 py-0.5 font-sans text-[10px] font-semibold text-red-600">Anulada</span>@endif</p>
                    <p class="truncate text-sm text-gray-800">{{ $v->nombreCliente() }}</p>
                    <p class="text-xs text-gray-500">{{ $v->created_at->format('d/m h:i a') }} · {{ $pagoTxt($v) }}</p>
                </div>
                <div class="shrink-0 text-right"><p class="font-bold text-azul-950 tabular-nums">{{ $cfg->dinero($v->total) }}</p><p class="text-xs font-semibold text-azul-800">Ver ›</p></div>
            </a>
        @empty
            <p class="p-8 text-center text-gray-400">No hay ventas en esas fechas.</p>
        @endforelse
    </div>
    <div class="hidden overflow-x-auto rounded-2xl bg-white shadow-sm ring-1 ring-gray-900/5 sm:block">
        <table class="w-full text-sm">
            <thead><tr class="text-left text-xs uppercase text-gray-500 border-b"><th class="p-3">Número</th><th class="p-3">Fecha</th><th class="p-3">Cliente</th><th class="p-3">Pago</th><th class="p-3 text-right">Total</th><th></th></tr></thead>
            <tbody>
            @forelse($ventas as $v)
                <tr class="border-b last:border-0 {{ $v->estado === 'anulada' ? 'opacity-50' : '' }}">
                    <td class="p-3 font-mono font-semibold">{{ $v->numero }} @if($v->estado === 'anulada')<span class="ml-1 text-[10px] font-sans font-semibold px-2 py-0.5 rounded-full bg-red-50 text-red-600">Anulada</span>@endif</td>
                    <td class="p-3">{{ $v->created_at->format('d/m/Y h:i a') }}<span class="block text-xs text-gray-400">{{ $v->usuario?->name }}</span></td>
                    <td class="p-3">{{ $v->nombreCliente() }}</td>
                    <td class="p-3 text-xs">{{ $pagoTxt($v) }}</td>
                    <td class="whitespace-nowrap p-3 text-right font-semibold tabular-nums">{{ $cfg->dinero($v->total) }}</td>
                    <td class="p-3 text-right whitespace-nowrap"><a href="{{ route('pos.ventas.show', $v) }}" class="text-xs font-semibold text-azul-800 hover:underline">Ver</a></td>
                </tr>
            @empty
                <tr><td colspan="6" class="p-8 text-center text-gray-400">No hay ventas en esas fechas.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $ventas->links() }}</div>
</x-layout>
