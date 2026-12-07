@php
    $f = fn ($n) => $cfg->dinero($n);
    $cant = fn ($n) => rtrim(rtrim(number_format((float) $n, 3, '.', ''), '0'), '.');
@endphp
<x-layout :titulo="'Nota de crédito ' . $d->numero" activo="pos-devoluciones">
    @include('pos._barra')
    <div class="page-heading">
        <p class="text-sm text-gray-500">
            Devolución de la venta <a href="{{ route('pos.ventas.show', $d->venta) }}" class="font-semibold text-azul-800 hover:underline">{{ $d->venta->numero }}</a>
            · {{ $d->created_at->format('d/m/Y h:i a') }} · {{ $d->usuario?->name }}
        </p>
        <div class="flex flex-wrap gap-2">
            <x-ui.button :href="route('pos.devoluciones.tiquete', [$d, 'imprimir' => 1])" icon="printer" target="_blank">Imprimir nota</x-ui.button>
            @if ($d->venta->devolvible() > 0 && auth()->user()->tienePermiso('pos.devoluciones'))
                <x-ui.button :href="route('pos.devoluciones.crear', $d->venta)" variant="secondary" icon="undo-2">Devolver más artículos</x-ui.button>
            @endif
        </div>
    </div>

    <div class="grid grid-cols-1 gap-5 lg:grid-cols-3">
        <div class="space-y-4 lg:col-span-2">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                <div class="stat-card"><p class="text-sm text-gray-500">Total devuelto</p><strong class="mt-1 block text-2xl font-bold tabular-nums text-azul-950">{{ $f($d->total) }}</strong></div>
                <div class="stat-card"><p class="text-sm text-gray-500">Reembolso</p><p class="mt-1 text-sm font-semibold text-azul-950">{{ $d->formaReembolso($cfg) }}</p></div>
                <div class="stat-card"><p class="text-sm text-gray-500">Cliente</p><p class="mt-1 truncate text-sm font-semibold text-azul-950">{{ $d->venta->nombreCliente() }}</p></div>
            </div>
            <div class="table-wrap">
                <table class="tabla">
                    <thead><tr><th>Artículo</th><th class="text-right">Cantidad</th><th>Inventario</th><th class="text-right">Importe</th></tr></thead>
                    <tbody>
                        @foreach ($d->items as $it)
                            <tr>
                                <td class="font-semibold text-azul-950">{{ $it->descripcion }}</td>
                                <td class="text-right tabular-nums">{{ $cant($it->cantidad) }}</td>
                                <td>@if ($it->producto_id)<span @class(['rounded-full px-2 py-0.5 text-xs font-semibold', 'bg-emerald-50 text-emerald-700' => $it->repone, 'bg-gray-100 text-gray-600' => !$it->repone])>{{ $it->repone ? 'Volvió al stock' : 'No repone (dañado)' }}</span>@else<span class="text-xs text-gray-400">—</span>@endif</td>
                                <td class="text-right font-semibold tabular-nums">{{ $f($it->total) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="panel text-sm"><span class="label-campo">Motivo</span>{{ $d->motivo }}</p>
        </div>
        <iframe src="{{ route('pos.devoluciones.tiquete', $d) }}" class="h-[560px] w-full rounded-xl bg-gray-200 ring-1 ring-gray-200" title="Nota de crédito"></iframe>
    </div>
</x-layout>
