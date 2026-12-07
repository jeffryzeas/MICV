@php
    $saldo = (float) $cuenta->saldo;
    $puedeCobrar = auth()->user()->tienePermiso('pos.credito');
    $puedeConfigurar = auth()->user()->tienePermiso('pos.config');
    $cajaAbierta = \App\Models\Pos\PosCaja::abiertaDe($cyberPos->id);
@endphp
<x-layout :titulo="'Estado de cuenta · ' . $cuenta->cliente?->nombreCompleto()" activo="pos-cuentas">
    @include('pos._barra')
    <div class="page-heading">
        <p class="text-sm text-gray-500">{{ $cuenta->cliente?->documentoFormateado() }} · cuenta {{ $cuenta->activo ? 'activa' : 'suspendida' }}</p>
        <x-ui.button :href="route('pos.cuentas.index')" variant="secondary" icon="arrow-left">Cuentas por cobrar</x-ui.button>
    </div>

    @if (session('recibo'))
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800">
            <span>Abono registrado.</span>
            <a href="{{ route('pos.cuentas.recibo', [session('recibo'), 'imprimir' => 1]) }}" target="_blank" class="btn btn-sec"><x-icono name="printer" class="size-4" /> Imprimir recibo</a>
        </div>
    @endif

    <div class="grid grid-cols-1 gap-5 xl:grid-cols-3">
        <div class="space-y-4 xl:col-span-2">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                <div class="stat-card"><p class="text-sm text-gray-500">{{ $saldo < 0 ? 'Saldo a favor' : 'Saldo pendiente' }}</p><strong @class(['mt-1 block text-3xl font-black tabular-nums', 'text-red-700' => $saldo > 0, 'text-emerald-700' => $saldo < 0, 'text-azul-950' => $saldo == 0])>{{ $cfg->dinero(abs($saldo)) }}</strong></div>
                <div class="stat-card"><p class="text-sm text-gray-500">Límite</p><strong class="mt-1 block text-2xl font-bold tabular-nums text-azul-950">{{ $cuenta->limite === null ? 'Sin límite' : $cfg->dinero($cuenta->limite) }}</strong></div>
                <div class="stat-card"><p class="text-sm text-gray-500">Disponible para fiar</p><strong class="mt-1 block text-2xl font-bold tabular-nums text-azul-950">{{ $cuenta->disponible() === null ? 'Sin límite' : $cfg->dinero($cuenta->disponible()) }}</strong></div>
            </div>

            <div class="table-wrap">
                <table class="tabla">
                    <thead><tr><th>Fecha</th><th>Movimiento</th><th>Documento</th><th class="text-right">Cargo</th><th class="text-right">Abono</th><th class="text-right">Saldo</th></tr></thead>
                    <tbody>
                        @forelse ($movimientos as $m)
                            @php $monto = (float) $m->monto; @endphp
                            <tr>
                                <td class="tabular-nums">{{ $m->created_at->format('d/m/Y h:i a') }}</td>
                                <td>{{ $m->nombre() }}@if ($m->metodo)<span class="block text-xs text-gray-500">{{ $cfg->nombreMetodo($m->metodo) }}{{ $m->referencia ? ' · ' . $m->referencia : '' }}</span>@endif</td>
                                <td>
                                    @if ($m->venta_id && $m->tipo !== 'nota_credito')<a href="{{ route('pos.ventas.show', $m->venta_id) }}" class="text-azul-800 hover:underline">{{ $m->venta?->numero ?? $m->numero }}</a>
                                    @elseif ($m->devolucion_id)<a href="{{ route('pos.devoluciones.show', $m->devolucion_id) }}" class="text-azul-800 hover:underline">{{ $m->numero }}</a>
                                    @elseif ($m->tipo === 'abono')<a href="{{ route('pos.cuentas.recibo', $m) }}" target="_blank" class="text-azul-800 hover:underline">{{ $m->numero }}</a>
                                    @else{{ $m->numero ?: '—' }}@endif
                                </td>
                                <td class="text-right tabular-nums">{{ $monto > 0 ? $cfg->dinero($monto) : '' }}</td>
                                <td class="text-right tabular-nums text-emerald-700">{{ $monto < 0 ? $cfg->dinero(-$monto) : '' }}</td>
                                <td class="text-right font-semibold tabular-nums">{{ (float) $m->saldo < 0 ? '−' : '' }}{{ $cfg->dinero(abs((float) $m->saldo)) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="py-10 text-center text-gray-500">Todavía no hay movimientos.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div>{{ $movimientos->links() }}</div>
        </div>

        <aside class="space-y-4">
            @if ($puedeCobrar)
                <x-ui.panel title="Recibir abono" icon="banknote">
                    @if ($saldo <= 0)
                        <p class="text-sm text-gray-500">El cliente no tiene saldo pendiente.</p>
                    @else
                        <form method="POST" action="{{ route('pos.cuentas.abonar', $cuenta) }}" class="space-y-3">
                            @csrf
                            <input type="hidden" name="clave_operacion" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                            <x-ui.field label="Monto" for="ab-monto" error="monto">
                                <input id="ab-monto" name="monto" type="number" min="0.01" max="{{ $saldo }}" step="any" required value="{{ old('monto') }}" class="campo text-right text-xl font-bold tabular-nums">
                            </x-ui.field>
                            <button type="button" onclick="document.getElementById('ab-monto').value='{{ $saldo }}'" class="text-sm font-semibold text-azul-800 hover:underline">Pagar todo ({{ $cfg->dinero($saldo) }})</button>
                            <x-ui.field label="Forma de pago" for="ab-metodo" error="metodo">
                                <select id="ab-metodo" name="metodo" class="campo">
                                    @foreach ($cfg->metodosActivos() as $m)
                                        <option value="{{ $m['clave'] }}" @disabled($m['clave'] === 'efectivo' && !$cajaAbierta)>{{ $m['nombre'] }}{{ $m['clave'] === 'efectivo' && !$cajaAbierta ? ' (abra la caja)' : '' }}</option>
                                    @endforeach
                                </select>
                            </x-ui.field>
                            <x-ui.field label="Referencia (opcional)" for="ab-ref">
                                <input id="ab-ref" name="referencia" maxlength="60" class="campo" placeholder="N.º de SINPE o voucher">
                            </x-ui.field>
                            <x-ui.button type="submit" icon="check" class="w-full">Registrar abono</x-ui.button>
                        </form>
                    @endif
                </x-ui.panel>
            @endif

            @if ($puedeConfigurar)
                <x-ui.panel title="Condiciones" icon="settings">
                    <form method="POST" action="{{ route('pos.cuentas.actualizar', $cuenta) }}" class="space-y-3">
                        @csrf @method('PUT')
                        <x-ui.field label="Límite de crédito" for="cu-limite" hint="Vacío = sin límite." error="limite">
                            <input id="cu-limite" name="limite" type="number" min="0" step="any" value="{{ old('limite', $cuenta->limite) }}" class="campo">
                        </x-ui.field>
                        <x-ui.field label="Notas" for="cu-notas">
                            <input id="cu-notas" name="notas" maxlength="300" value="{{ old('notas', $cuenta->notas) }}" class="campo" placeholder="Ej.: paga los viernes">
                        </x-ui.field>
                        <label class="flex items-center gap-2 text-sm"><input type="hidden" name="activo" value="0"><input type="checkbox" name="activo" value="1" class="casilla" @checked($cuenta->activo)> Cuenta activa (puede comprar a crédito)</label>
                        <x-ui.button type="submit" variant="secondary" icon="save" class="w-full">Guardar</x-ui.button>
                    </form>
                </x-ui.panel>
            @endif
        </aside>
    </div>
</x-layout>
