<x-layout titulo="Cuentas por cobrar" activo="pos-cuentas">
    @include('pos._barra')
    <div class="page-heading">
        <p class="text-sm text-gray-500">
            Clientes con crédito (fiado).
            @unless ($cfg->credito_activo)
                <span class="font-semibold text-amber-700">Las ventas a crédito están desactivadas: actívelas en la configuración del POS.</span>
            @endunless
        </p>
        @if (auth()->user()->tienePermiso('pos.config'))
            <x-ui.button :href="route('pos.config')" variant="secondary" icon="settings">Configurar crédito</x-ui.button>
        @endif
    </div>

    <div class="mb-5 grid grid-cols-1 gap-4 sm:grid-cols-3">
        <div class="stat-card"><p class="flex items-center gap-2 text-sm text-gray-500"><x-icono name="hand-coins" class="size-4" />Total por cobrar</p><strong class="mt-2 block text-2xl font-bold tabular-nums text-azul-950">{{ $cfg->dinero($porCobrar) }}</strong></div>
        <div class="stat-card"><p class="flex items-center gap-2 text-sm text-gray-500"><x-icono name="users" class="size-4" />Clientes que deben</p><strong class="mt-2 block text-2xl font-bold tabular-nums text-azul-950">{{ $deudores }}</strong></div>
        <div class="stat-card"><p class="flex items-center gap-2 text-sm text-gray-500"><x-icono name="wallet" class="size-4" />Saldos a favor</p><strong class="mt-2 block text-2xl font-bold tabular-nums text-azul-950">{{ $cfg->dinero($aFavor) }}</strong></div>
    </div>

    <form method="GET" class="toolbar">
        <label class="min-w-[240px] flex-1">Cliente
            <input name="q" value="{{ $q }}" class="campo" placeholder="Nombre o documento">
        </label>
        <label>Mostrar
            <select name="filtro" class="campo" onchange="this.form.submit()">
                @foreach (['deben' => 'Con saldo pendiente', 'favor' => 'Con saldo a favor', 'todas' => 'Todas las cuentas'] as $k => $t)
                    <option value="{{ $k }}" @selected($filtro === $k)>{{ $t }}</option>
                @endforeach
            </select>
        </label>
        <x-ui.button type="submit" variant="secondary" icon="search">Buscar</x-ui.button>
    </form>

    <div class="table-wrap">
        <table class="tabla" data-tarjetas>
            <thead><tr><th>Cliente</th><th>Estado</th><th class="text-right">Límite</th><th class="text-right">Disponible</th><th class="text-right">Saldo</th><th></th></tr></thead>
            <tbody>
                @forelse ($cuentas as $c)
                    @php $saldo = (float) $c->saldo; @endphp
                    <tr>
                        <td class="font-semibold text-azul-950">{{ $c->cliente?->nombreCompleto() }}<span class="block text-xs font-normal text-gray-500">{{ $c->cliente?->documentoFormateado() }}</span></td>
                        <td><span @class(['rounded-full px-2 py-0.5 text-xs font-semibold', 'bg-emerald-50 text-emerald-700' => $c->activo, 'bg-gray-100 text-gray-600' => !$c->activo])>{{ $c->activo ? 'Activa' : 'Suspendida' }}</span></td>
                        <td class="text-right tabular-nums">{{ $c->limite === null ? 'Sin límite' : $cfg->dinero($c->limite) }}</td>
                        <td class="text-right tabular-nums">{{ $c->disponible() === null ? '—' : $cfg->dinero($c->disponible()) }}</td>
                        <td @class(['text-right font-bold tabular-nums', 'text-red-700' => $saldo > 0, 'text-emerald-700' => $saldo < 0])>{{ $saldo < 0 ? 'A favor ' : '' }}{{ $cfg->dinero(abs($saldo)) }}</td>
                        <td class="text-right"><x-ui.button :href="route('pos.cuentas.show', $c)" variant="secondary">{{ $saldo > 0 ? 'Cobrar' : 'Ver' }}</x-ui.button></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-10 text-center text-gray-500">
                        {{ $filtro === 'deben' ? 'Nadie debe en este momento.' : 'No hay cuentas con ese filtro.' }}
                        <span class="block text-xs">Las cuentas se crean solas la primera vez que se vende a crédito a un cliente.</span>
                    </td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $cuentas->links() }}</div>
</x-layout>
