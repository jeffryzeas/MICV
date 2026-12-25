@php
    $maxHora = max(1, max($horasHoy), max($horasAyer));
    $maxSemana = max(1, max($semana ?: [0]));
    $totalMetodos = max(1, array_sum($porMetodo));
    $horaActual = (int) $ahora->format('G');
    // Solo se muestran las horas con actividad (o la jornada típica 7:00–21:00).
    $conVentas = array_keys(array_filter(array_map(fn ($a, $b) => $a + $b, $horasHoy, $horasAyer)));
    $desdeHora = min(7, $conVentas ? min($conVentas) : 7);
    $hastaHora = max(21, $conVentas ? max($conVentas) : 21, $horaActual);
    $tarjetas = [
        ['Vendido hoy', $cfg->dinero($hoy['total']), 'trending-up', $variacion['total'], 'Ayer a esta hora: ' . $cfg->dinero($ayer['total'])],
        ['Ventas', number_format($hoy['ventas']), 'receipt-text', $variacion['ventas'], 'Ayer a esta hora: ' . number_format($ayer['ventas'])],
        ['Tiquete promedio', $cfg->dinero($hoy['promedio']), 'shopping-bag', $variacion['promedio'], 'Ayer: ' . $cfg->dinero($ayer['promedio'])],
        ['Ganancia estimada', $cfg->dinero($hoy['ganancia']), 'piggy-bank', $variacion['ganancia'], $cfg->usaImpuesto() ? 'Sin impuesto y descontando el costo' : 'Lo vendido menos el costo'],
    ];
@endphp

<div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
    @foreach ($tarjetas as [$etiqueta, $valor, $icono, $cambio, $nota])
        <div class="stat-card">
            <div class="flex items-center justify-between text-sm text-gray-500">
                <span class="flex items-center gap-2"><x-icono :name="$icono" class="size-4" />{{ $etiqueta }}</span>
                @if ($cambio !== null)
                    <span @class(['rounded-full px-2 py-0.5 text-xs font-semibold tabular-nums',
                        'bg-emerald-50 text-emerald-700' => $cambio >= 0,
                        'bg-red-50 text-red-700' => $cambio < 0])>{{ $cambio >= 0 ? '+' : '' }}{{ $cambio }} %</span>
                @endif
            </div>
            <strong class="mt-2 block text-2xl font-bold tabular-nums text-azul-950">{{ $valor }}</strong>
            <p class="mt-1 text-xs text-gray-500">{{ $nota }}</p>
        </div>
    @endforeach
</div>

<div class="mt-4 grid grid-cols-1 gap-4 xl:grid-cols-3">
    {{-- Ventas por hora --}}
    <x-ui.panel title="Ventas por hora" icon="clock" class="xl:col-span-2">
        <div class="mb-3 flex gap-4 text-xs text-gray-500">
            <span class="flex items-center gap-1.5"><span class="inline-block size-2.5 rounded-sm bg-azul-800"></span>Hoy</span>
            <span class="flex items-center gap-1.5"><span class="inline-block size-2.5 rounded-sm bg-gray-300"></span>Ayer</span>
        </div>
        <div class="flex h-48 items-end gap-1" role="img" aria-label="Ventas por hora de hoy comparadas con ayer">
            @for ($h = $desdeHora; $h <= $hastaHora; $h++)
                <div class="group relative flex h-full flex-1 flex-col justify-end">
                    <div class="flex h-full items-end gap-px">
                        <div class="flex-1 rounded-t bg-gray-300" style="height: {{ round($horasAyer[$h] / $maxHora * 100, 1) }}%"></div>
                        <div @class(['flex-1 rounded-t', 'bg-azul-800' => $h !== $horaActual, 'bg-oro-500' => $h === $horaActual])
                            style="height: {{ round($horasHoy[$h] / $maxHora * 100, 1) }}%"></div>
                    </div>
                    <span class="mt-1 text-center text-[10px] tabular-nums text-gray-400">{{ $h }}</span>
                    <span class="pointer-events-none absolute bottom-full left-1/2 z-10 mb-1 hidden -translate-x-1/2 whitespace-nowrap rounded-lg bg-azul-950 px-2 py-1 text-xs text-white group-hover:block">
                        {{ $h }}:00 · hoy {{ $cfg->dinero($horasHoy[$h]) }} · ayer {{ $cfg->dinero($horasAyer[$h]) }}
                    </span>
                </div>
            @endfor
        </div>
    </x-ui.panel>

    {{-- Caja abierta --}}
    <x-ui.panel title="Caja" icon="wallet">
        @if ($caja)
            <p class="text-sm text-gray-500">Abierta por <b class="text-azul-950">{{ $caja->usuario?->name }}</b> {{ $caja->abierta_en->diffForHumans() }}</p>
            <p class="label-campo mt-4">Efectivo que debería haber</p>
            <p class="text-3xl font-bold tabular-nums text-azul-950">{{ $cfg->dinero($cajaResumen['esperado']) }}</p>
            <dl class="mt-4 space-y-1.5 text-sm">
                <div class="flex justify-between"><dt class="text-gray-500">Fondo inicial</dt><dd class="tabular-nums">{{ $cfg->dinero($caja->monto_inicial) }}</dd></div>
                <div class="flex justify-between"><dt class="text-gray-500">Ventas en esta caja</dt><dd class="tabular-nums">{{ $cajaResumen['ventas'] }} · {{ $cfg->dinero($cajaResumen['total']) }}</dd></div>
                @if ($cajaResumen['ingresos'] || $cajaResumen['retiros'])
                    <div class="flex justify-between"><dt class="text-gray-500">Ingresos / retiros</dt><dd class="tabular-nums">+{{ $cfg->dinero($cajaResumen['ingresos']) }} / −{{ $cfg->dinero($cajaResumen['retiros']) }}</dd></div>
                @endif
            </dl>
            <x-ui.button :href="route('pos.caja')" variant="secondary" icon="wallet" class="mt-4 w-full">Ver caja y cerrar turno</x-ui.button>
        @else
            <p class="text-sm text-gray-500">No hay una caja abierta. Ábrala para empezar a vender.</p>
            <x-ui.button :href="route('pos.vender')" icon="unlock" class="mt-4 w-full">Abrir caja</x-ui.button>
        @endif
    </x-ui.panel>
</div>

<div class="mt-4 grid grid-cols-1 gap-4 lg:grid-cols-2 xl:grid-cols-3">
    {{-- Más vendidos --}}
    <x-ui.panel title="Más vendidos hoy" icon="trophy">
        @forelse ($top as $i => $t)
            <div class="flex items-center gap-3 border-t border-gray-100 py-2.5 first:border-0 first:pt-0">
                <span class="flex size-7 shrink-0 items-center justify-center rounded-full bg-azul-800/10 text-xs font-bold text-azul-800">{{ $i + 1 }}</span>
                <span class="min-w-0 flex-1 truncate text-sm font-semibold text-azul-950">{{ $t->descripcion }}</span>
                <span class="text-xs tabular-nums text-gray-500">{{ rtrim(rtrim(number_format((float) $t->cant, 2, '.', ''), '0'), '.') }} ud.</span>
                <span class="w-24 text-right text-sm font-semibold tabular-nums">{{ $cfg->dinero($t->total) }}</span>
            </div>
        @empty
            <p class="text-sm text-gray-500">Todavía no hay ventas hoy.</p>
        @endforelse
    </x-ui.panel>

    {{-- Métodos de pago --}}
    <x-ui.panel title="Cobrado por método" icon="credit-card">
        @forelse ($porMetodo as $metodo => $monto)
            <div class="border-t border-gray-100 py-2.5 first:border-0 first:pt-0">
                <div class="flex justify-between text-sm">
                    <span class="font-semibold text-azul-950">{{ $cfg->nombreMetodo($metodo) }}</span>
                    <span class="tabular-nums">{{ $cfg->dinero($monto) }}</span>
                </div>
                <div class="mt-1.5 h-2 overflow-hidden rounded-full bg-gray-100">
                    <div class="h-full rounded-full bg-azul-800" style="width: {{ round(max(0, $monto) / $totalMetodos * 100, 1) }}%"></div>
                </div>
            </div>
        @empty
            <p class="text-sm text-gray-500">Sin cobros hoy.</p>
        @endforelse
        @if ($anuladasHoy)
            <p class="mt-3 text-xs text-red-700">{{ $anuladasHoy }} venta(s) anulada(s) hoy.</p>
        @endif
        @if ($devolucionesHoy->n)
            <p class="mt-2 text-xs text-amber-800">{{ $devolucionesHoy->n }} devolución(es) hoy · {{ $cfg->dinero($devolucionesHoy->total) }}</p>
        @endif
        @if ($porCobrar > 0)
            <a href="{{ route('pos.cuentas.index') }}" class="mt-3 flex items-center justify-between rounded-xl bg-azul-800/5 px-3 py-2 text-sm hover:bg-azul-800/10">
                <span class="flex items-center gap-2 text-azul-950"><x-icono name="hand-coins" class="size-4" />Por cobrar (crédito)</span>
                <b class="tabular-nums text-azul-950">{{ $cfg->dinero($porCobrar) }}</b>
            </a>
        @endif
    </x-ui.panel>

    {{-- Stock bajo --}}
    <x-ui.panel title="Por agotarse" icon="triangle-alert">
        @isset($inventario)
            <a href="{{ route('pos.inventario') }}" class="mb-3 block rounded-xl bg-emerald-50 p-3 ring-1 ring-emerald-100 hover:ring-emerald-300">
                <span class="flex items-center justify-between text-xs font-semibold text-emerald-800"><span class="flex items-center gap-1.5"><x-icono name="boxes" class="size-4"/>Inventario de hoy</span><span>Ver →</span></span>
                <span class="mt-1 grid grid-cols-3 gap-2 text-center text-[11px] text-gray-600">
                    <span>Costo<b class="block text-sm tabular-nums text-azul-950">{{ $cfg->dinero($inventario['valor_costo']) }}</b></span>
                    <span>Venta<b class="block text-sm tabular-nums text-azul-950">{{ $cfg->dinero($inventario['valor_venta']) }}</b></span>
                    <span>Ganancia<b class="block text-sm tabular-nums text-emerald-700">{{ $cfg->dinero($inventario['ganancia']) }}</b></span>
                </span>
            </a>
        @endisset
        @forelse ($bajos as $p)
            <div class="flex items-center justify-between gap-3 border-t border-gray-100 py-2.5 first:border-0 first:pt-0">
                <span class="min-w-0 truncate text-sm font-semibold text-azul-950">{{ $p->nombre }}</span>
                <span @class(['shrink-0 rounded-full px-2 py-0.5 text-xs font-semibold tabular-nums',
                    'bg-red-50 text-red-700' => $p->stock <= 0,
                    'bg-amber-50 text-amber-800' => $p->stock > 0])>
                    {{ $p->stock <= 0 ? 'Agotado' : 'Quedan ' . rtrim(rtrim(number_format((float) $p->stock, 2, '.', ''), '0'), '.') }}
                </span>
            </div>
        @empty
            <p class="text-sm text-gray-500">Todo el inventario está sobre el mínimo.</p>
        @endforelse
        @if ($porVencer->isNotEmpty())
            <a href="{{ route('pos.productos', ['ver' => 'vence']) }}" class="mt-3 block rounded-xl bg-amber-50 p-3 text-sm text-amber-900 ring-1 ring-amber-200 hover:ring-amber-400">
                <b class="flex items-center gap-1.5"><x-icono name="calendar-x" class="size-4" />Vencidos o por vencer</b>
                @foreach ($porVencer as $p)<span class="mt-1.5 flex justify-between gap-3"><span class="min-w-0 truncate">{{ $p->nombre }}</span><span class="shrink-0 font-semibold {{ $p->vencido() ? 'text-red-700' : '' }}">{{ $p->vencido() ? 'Venció' : 'Vence' }} {{ $p->vence_en->format('d/m/Y') }}</span></span>@endforeach
            </a>
        @endif
        @if ($bajos->isNotEmpty())
            <x-ui.button :href="route('pos.compras.crear')" variant="secondary" icon="truck" class="mt-3 w-full">Registrar compra</x-ui.button>
        @endif
    </x-ui.panel>
</div>

<div class="mt-4 grid grid-cols-1 gap-4 xl:grid-cols-3">
    {{-- Últimas ventas --}}
    <div class="xl:col-span-2">
        <div class="table-wrap">
            <table class="tabla" data-tarjetas>
                <thead><tr><th>Venta</th><th>Hora</th><th>Cajero</th><th>Cliente</th><th class="text-right">Total</th></tr></thead>
                <tbody>
                    @forelse ($ultimas as $v)
                        <tr>
                            <td>
                                <a href="{{ route('pos.ventas.show', $v) }}" class="font-semibold text-azul-800 hover:underline">{{ $v->numero }}</a>
                                @if ($v->estado === 'anulada')
                                    <span class="ml-1 rounded-full bg-red-50 px-2 py-0.5 text-xs font-semibold text-red-700">Anulada</span>
                                @endif
                            </td>
                            <td class="tabular-nums">{{ $v->created_at->format($v->created_at->isToday() ? 'h:i a' : 'd/m h:i a') }}</td>
                            <td>{{ $v->usuario?->name }}</td>
                            <td class="max-w-[180px] truncate">{{ $v->nombreCliente() }}</td>
                            <td class="text-right font-semibold tabular-nums">{{ $cfg->dinero($v->total) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-8 text-center text-gray-500">Aún no hay ventas registradas.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Últimos 7 días --}}
    <x-ui.panel title="Últimos 7 días" icon="calendar-days">
        <div class="space-y-2">
            @foreach ($semana as $dia => $total)
                @php $fecha = \Illuminate\Support\Carbon::parse($dia); @endphp
                <div class="flex items-center gap-3 text-sm">
                    <span @class(['w-14 shrink-0 text-xs', 'font-bold text-azul-950' => $fecha->isToday(), 'text-gray-500' => !$fecha->isToday()])>
                        {{ $fecha->isToday() ? 'Hoy' : ucfirst($fecha->locale('es')->isoFormat('ddd D')) }}
                    </span>
                    <div class="h-2.5 flex-1 overflow-hidden rounded-full bg-gray-100">
                        <div @class(['h-full rounded-full', 'bg-oro-500' => $fecha->isToday(), 'bg-azul-800' => !$fecha->isToday()]) style="width: {{ round($total / $maxSemana * 100, 1) }}%"></div>
                    </div>
                    <span class="w-24 text-right text-xs tabular-nums">{{ $cfg->dinero($total) }}</span>
                </div>
            @endforeach
        </div>
    </x-ui.panel>
</div>
