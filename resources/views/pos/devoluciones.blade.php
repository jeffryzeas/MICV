<x-layout titulo="Devoluciones" activo="pos-devoluciones">
    @include('pos._barra')
    <div class="page-heading">
        <p class="text-sm text-gray-500">Notas de crédito emitidas. Para devolver artículos, abra la venta y pulse «Devolver artículos».</p>
        <x-ui.button :href="route('pos.ventas')" variant="secondary" icon="receipt-text">Buscar una venta</x-ui.button>
    </div>
    <form method="GET" class="toolbar">
        <label class="min-w-[240px] flex-1">Buscar
            <input name="q" value="{{ $q }}" class="campo" placeholder="Número de nota o de venta">
        </label>
        <x-ui.button type="submit" variant="secondary" icon="search">Buscar</x-ui.button>
    </form>
    <div class="table-wrap">
        <table class="tabla" data-tarjetas>
            <thead><tr><th>Nota</th><th>Fecha</th><th>Venta</th><th>Cliente</th><th>Reembolso</th><th>Atendió</th><th class="text-right">Total</th></tr></thead>
            <tbody>
                @forelse ($devoluciones as $d)
                    <tr>
                        <td><a href="{{ route('pos.devoluciones.show', $d) }}" class="font-semibold text-azul-800 hover:underline">{{ $d->numero }}</a></td>
                        <td class="tabular-nums">{{ $d->created_at->format('d/m/Y h:i a') }}</td>
                        <td><a href="{{ route('pos.ventas.show', $d->venta_id) }}" class="text-azul-800 hover:underline">{{ $d->venta?->numero }}</a></td>
                        <td class="max-w-[200px] truncate">{{ $d->venta?->nombreCliente() }}</td>
                        <td class="text-xs">{{ ['efectivo' => 'Efectivo', 'saldo' => 'Saldo a favor', 'metodo' => $cfg->nombreMetodo((string) $d->metodo)][$d->reembolso] ?? $d->reembolso }}</td>
                        <td>{{ $d->usuario?->name }}</td>
                        <td class="text-right font-semibold tabular-nums">{{ $cfg->dinero($d->total) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="py-10 text-center text-gray-500">No hay devoluciones{{ $q ? ' con esa búsqueda' : '' }}.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $devoluciones->links() }}</div>
</x-layout>
