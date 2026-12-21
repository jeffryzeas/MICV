@php
    $dinero = fn ($v) => $cfg ? $cfg->dinero($v) : number_format((float) $v, 2);
    $N = fn ($c) => \App\Http\Controllers\ClienteFacturacionController::nombre($c);
@endphp
<x-layout titulo="Clientes" activo="clientes">
    <div class="page-heading">
        <p class="text-sm text-gray-500">Sus clientes para facturar, con lo que compran y lo que deben.</p>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('clientes.exportar', ['formato' => 'excel', 'q' => $q, 'filtro' => $filtro]) }}" class="btn btn-sec" data-sin-cargando><x-icono name="file-spreadsheet" class="size-4"/><span>Excel</span></a>
            <a href="{{ route('clientes.exportar', ['formato' => 'pdf', 'q' => $q, 'filtro' => $filtro]) }}" class="btn btn-sec" target="_blank" rel="noopener" data-sin-cargando><x-icono name="file-down" class="size-4"/><span>PDF</span></a>
            @if($puedeEditar)<x-ui.button :href="route('clientes.create')" icon="user-plus">Nuevo cliente</x-ui.button>@endif
        </div>
    </div>

    <div class="mb-5 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <div class="stat-card"><p class="flex items-center gap-2 text-sm text-gray-500"><x-icono name="users" class="size-4"/>Clientes</p><strong class="mt-2 block text-2xl font-bold tabular-nums text-azul-950">{{ number_format($kpi['clientes']) }}</strong></div>
        <div class="stat-card"><p class="flex items-center gap-2 text-sm text-gray-500"><x-icono name="user-plus" class="size-4"/>Nuevos este mes</p><strong class="mt-2 block text-2xl font-bold tabular-nums text-azul-950">{{ number_format($kpi['nuevos']) }}</strong></div>
        <a href="{{ route('clientes.index', ['filtro' => 'deben']) }}" class="stat-card hover:ring-2 hover:ring-red-200"><p class="flex items-center gap-2 text-sm text-gray-500"><x-icono name="hand-coins" class="size-4"/>Le deben</p><strong class="mt-2 block text-2xl font-bold tabular-nums text-red-700">{{ number_format($kpi['deben']) }}</strong></a>
        <div class="stat-card"><p class="flex items-center gap-2 text-sm text-gray-500"><x-icono name="wallet" class="size-4"/>Total por cobrar</p><strong class="mt-2 block text-2xl font-bold tabular-nums text-red-700">{{ $dinero($kpi['por_cobrar']) }}</strong></div>
    </div>

    <form method="GET" class="toolbar">
        <label class="min-w-[220px] flex-1">Buscar
            <input name="q" value="{{ $q }}" class="campo" placeholder="Nombre, cédula, teléfono o correo" autocomplete="off">
        </label>
        <label>Mostrar
            <select name="filtro" class="campo" onchange="this.form.submit()">
                <option value="">Todos</option>
                <option value="deben" @selected($filtro === 'deben')>Solo los que deben</option>
            </select>
        </label>
        <x-ui.button type="submit" variant="secondary" icon="search">Buscar</x-ui.button>
    </form>

    {{-- Celular: tarjetas. Computadora: tabla. --}}
    <div class="space-y-2 md:hidden">
        @forelse($clientes as $c)
            <a href="{{ route('clientes.show', $c) }}" class="block rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-900/5">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0"><div class="font-semibold text-azul-950 break-words">{{ $N($c) }}</div>
                        <div class="text-xs text-gray-500">{{ $c->documentoFormateado() ?: 'Sin identificación' }}@if($c->telefono) · {{ $c->telefono }}@endif</div></div>
                    @if((float) $c->saldo_pos > 0)<span class="shrink-0 rounded-full bg-red-50 px-2 py-0.5 text-xs font-bold text-red-700">Debe {{ $dinero($c->saldo_pos) }}</span>@endif
                </div>
                <div class="mt-2 text-xs text-gray-500">{{ (int) $c->compras_pos }} compra(s) · {{ $dinero($c->total_pos) }}</div>
            </a>
        @empty
            <div class="rounded-xl bg-white p-8 text-center text-sm text-gray-500 ring-1 ring-gray-900/5">No hay clientes{{ $q ? ' con «'.$q.'»' : '' }}.</div>
        @endforelse
    </div>
    <div class="table-wrap hidden md:block">
        <table class="tabla">
            <thead><tr><th>Cliente</th><th>Identificación</th><th>Contacto</th><th class="text-right">Compras</th><th class="text-right">Total comprado</th><th class="text-right">Debe</th><th>Última compra</th><th></th></tr></thead>
            <tbody>
                @forelse($clientes as $c)
                    <tr>
                        <td class="font-semibold text-azul-950"><a href="{{ route('clientes.show', $c) }}" class="hover:underline">{{ $N($c) }}</a>
                            <span class="block text-xs font-normal text-gray-500">{{ $c->tipo_persona === 'juridica' ? 'Persona jurídica' : 'Persona física' }}{{ $c->nombre_comercial ? ' · '.$c->nombre_comercial : '' }}</span></td>
                        <td class="tabular-nums">{{ $c->documentoFormateado() ?: '—' }}</td>
                        <td class="text-sm">{{ $c->telefono ?: '—' }}<span class="block text-xs text-gray-500">{{ $c->correo }}</span></td>
                        <td class="text-right tabular-nums">{{ (int) $c->compras_pos }}</td>
                        <td class="text-right tabular-nums">{{ $dinero($c->total_pos) }}</td>
                        <td @class(['text-right font-bold tabular-nums', 'text-red-700' => (float) $c->saldo_pos > 0, 'text-gray-400' => (float) $c->saldo_pos <= 0])>{{ (float) $c->saldo_pos > 0 ? $dinero($c->saldo_pos) : '—' }}</td>
                        <td class="text-sm text-gray-600">{{ $c->ultima_pos ? \Illuminate\Support\Carbon::parse($c->ultima_pos)->format('d/m/Y') : '—' }}</td>
                        <td class="text-right whitespace-nowrap">
                            @if(auth()->user()->tienePermiso('pos.vender'))<a href="{{ route('pos.vender', ['cliente' => $c->id]) }}" class="btn btn-sec" title="Vender a este cliente"><x-icono name="shopping-cart" class="size-4"/></a>@endif
                            <a href="{{ route('clientes.show', $c) }}" class="btn btn-sec">Ver</a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="py-10 text-center text-gray-500">No hay clientes{{ $q ? ' con «'.$q.'»' : '' }}.@if($puedeEditar && !$q) <a href="{{ route('clientes.create') }}" class="font-semibold text-azul-800 underline">Registre el primero</a>.@endif</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $clientes->links() }}</div>
</x-layout>
