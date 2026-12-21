@php
    $dinero = fn ($v) => $cfg ? $cfg->dinero($v) : number_format((float) $v, 2);
    $nombre = \App\Http\Controllers\ClienteFacturacionController::nombre($cliente);
    $saldo = (float) ($cuenta->saldo ?? 0);
    $tel = preg_replace('/\D/', '', ($cliente->telefono_codigo_pais ?? '').($cliente->telefono ?? ''));
    $u = auth()->user();
@endphp
<x-layout :titulo="$nombre" activo="clientes">
    <div class="mb-5 flex flex-wrap items-start justify-between gap-4 rounded-xl bg-white p-5 shadow-sm ring-1 ring-gray-900/5">
        <div class="flex min-w-0 items-center gap-4">
            <span class="grid size-14 shrink-0 place-items-center rounded-2xl bg-azul-50 text-azul-800"><x-icono :name="$cliente->tipo_persona === 'juridica' ? 'building-2' : 'user-round'" class="size-7"/></span>
            <div class="min-w-0">
                <h2 class="text-xl font-bold text-azul-950 break-words">{{ $nombre }}</h2>
                <p class="text-sm text-gray-500">{{ $cliente->tipo_persona === 'juridica' ? 'Empresa' : 'Persona' }}@if($cliente->numero_documento) · {{ $cliente->tipoDocumentoLegible() }} {{ $cliente->documentoFormateado() }}@endif @if($cliente->nombre_comercial) · {{ $cliente->nombre_comercial }}@endif</p>
            </div>
        </div>
        <div class="flex flex-wrap gap-2">
            @if($u->tienePermiso('pos.vender'))<x-ui.button :href="route('pos.vender', ['cliente' => $cliente->id])" icon="shopping-cart">Vender</x-ui.button>@endif
            @if($tel)<a href="https://wa.me/{{ $tel }}" target="_blank" rel="noopener" class="btn btn-sec"><x-icono name="message-circle" class="size-4"/><span>WhatsApp</span></a>@endif
            @if($puedeEditar)<x-ui.button :href="route('clientes.edit', $cliente)" variant="secondary" icon="pencil">Editar</x-ui.button>@endif
        </div>
    </div>

    <div class="mb-5 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <div class="stat-card"><p class="text-sm text-gray-500">Debe</p><strong @class(['mt-1 block text-2xl font-bold tabular-nums', 'text-red-700' => $saldo > 0, 'text-emerald-700' => $saldo <= 0])>{{ $saldo < 0 ? 'A favor ' : '' }}{{ $dinero(abs($saldo)) }}</strong>
            @if($cuenta && $u->tienePermiso('pos.credito'))<a href="{{ route('pos.cuentas.show', $cuenta) }}" class="mt-1 inline-block text-xs font-semibold text-azul-800 underline">{{ $saldo > 0 ? 'Registrar abono' : 'Ver cuenta' }}</a>@endif</div>
        <div class="stat-card"><p class="text-sm text-gray-500">Compras</p><strong class="mt-1 block text-2xl font-bold tabular-nums text-azul-950">{{ $resumen['compras'] }}</strong></div>
        <div class="stat-card"><p class="text-sm text-gray-500">Total comprado</p><strong class="mt-1 block text-2xl font-bold tabular-nums text-azul-950">{{ $dinero($resumen['total']) }}</strong></div>
        <div class="stat-card"><p class="text-sm text-gray-500">Compra promedio</p><strong class="mt-1 block text-2xl font-bold tabular-nums text-azul-950">{{ $dinero($resumen['promedio']) }}</strong></div>
    </div>

    <div class="grid gap-5 lg:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
        <div class="space-y-5 min-w-0">
            <div class="panel">
                <h3 class="mb-3 flex items-center gap-2 font-bold text-azul-950"><x-icono name="receipt-text" class="size-5"/>Últimas compras</h3>
                <div class="table-wrap">
                    <table class="tabla">
                        <thead><tr><th>N.º</th><th>Fecha</th><th class="text-right">Total</th><th>Estado</th><th></th></tr></thead>
                        <tbody>
                        @forelse($ventas as $v)
                            <tr>
                                <td class="font-semibold tabular-nums">{{ $v->numero }}</td>
                                <td class="text-sm">{{ $v->created_at->format('d/m/Y h:i a') }}</td>
                                <td class="text-right font-semibold tabular-nums">{{ $dinero($v->total) }}</td>
                                <td><span @class(['rounded-full px-2 py-0.5 text-xs font-semibold', 'bg-gray-100 text-gray-600' => $v->estado === 'anulada', 'bg-emerald-50 text-emerald-700' => $v->estado !== 'anulada'])>{{ $v->estado === 'anulada' ? 'Anulada' : 'Pagada' }}</span></td>
                                <td class="text-right">@if($u->tienePermiso('pos.ventas'))<a href="{{ route('pos.ventas.show', $v) }}" class="btn btn-sec">Ver</a>@endif</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="py-8 text-center text-gray-500">Todavía no le ha vendido.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            @if($movimientos->isNotEmpty())
                <div class="panel">
                    <h3 class="mb-3 flex items-center gap-2 font-bold text-azul-950"><x-icono name="hand-coins" class="size-5"/>Movimientos de su cuenta</h3>
                    <ul class="divide-y divide-gray-100 text-sm">
                        @foreach($movimientos as $m)
                            <li class="flex items-center justify-between gap-3 py-2"><span>{{ $m->created_at->format('d/m/Y') }} · {{ ucfirst($m->tipo) }}</span><b class="tabular-nums">{{ $dinero($m->monto) }}</b></li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </div>

        <div class="panel h-fit">
            <h3 class="mb-3 flex items-center gap-2 font-bold text-azul-950"><x-icono name="contact" class="size-5"/>Datos</h3>
            <dl class="space-y-3 text-sm">
                @if($cliente->contacto_nombre)<div><dt class="text-xs text-gray-500">Contacto</dt><dd class="font-semibold">{{ $cliente->contacto_nombre }}</dd></div>@endif
                <div><dt class="text-xs text-gray-500">Teléfono</dt><dd class="font-semibold">{{ $cliente->telefono ? trim($cliente->telefono_codigo_pais.' '.$cliente->telefono) : '—' }}@if($cliente->telefono_whatsapp) <span class="text-xs font-normal text-emerald-700">· WhatsApp</span>@endif</dd></div>
                <div><dt class="text-xs text-gray-500">Correo</dt><dd class="font-semibold break-all">{{ $cliente->correo ?: '—' }}</dd></div>
                <div><dt class="text-xs text-gray-500">Dirección</dt><dd>{{ $cliente->direccion ?: '—' }}</dd></div>
                <div><dt class="text-xs text-gray-500">Límite de crédito</dt><dd class="font-semibold">{{ $cuenta ? ($cuenta->limite === null ? 'Sin límite' : $dinero($cuenta->limite)) : 'Sin crédito' }}</dd></div>
                <div><dt class="text-xs text-gray-500">Cliente desde</dt><dd>{{ $cliente->created_at?->format('d/m/Y') }}@if($resumen['ultima']) · última compra {{ \Illuminate\Support\Carbon::parse($resumen['ultima'])->format('d/m/Y') }}@endif</dd></div>
                @if($cliente->notas)<div><dt class="text-xs text-gray-500">Notas</dt><dd class="whitespace-pre-line rounded-lg bg-amber-50 p-2 text-amber-900">{{ $cliente->notas }}</dd></div>@endif
            </dl>
        </div>
    </div>
</x-layout>
