@php
    $f = fn ($n) => $cfg->dinero($n);
    $cant = fn ($n) => rtrim(rtrim(number_format((float) $n, 3, '.', ''), '0'), '.');
    $cajaAbierta = \App\Models\Pos\PosCaja::abiertaDe($cyberPos->id);
    $fueCredito = $v->pagos->contains('metodo', 'credito');
    $otrosMedios = $v->pagos->pluck('metodo')->reject(fn ($m) => in_array($m, ['efectivo', 'credito'], true))->unique()->values();
    $porDefecto = old('reembolso', $fueCredito ? 'saldo' : ($cajaAbierta ? 'efectivo' : ($v->cliente_id ? 'saldo' : 'metodo')));
    $lineas = $v->items->map(fn ($it) => [
        'id' => $it->id, 'restante' => max(0, round((float) $it->cantidad - (float) $it->devuelto, 3)),
        'unitario' => (float) $it->cantidad > 0 ? (float) $it->total / (float) $it->cantidad : 0,
    ]);
@endphp
<x-layout :titulo="'Devolver artículos · venta ' . $v->numero" activo="pos-devoluciones">
    @include('pos._barra')
    <div class="page-heading">
        <p class="text-sm text-gray-500">
            Venta <b class="text-azul-950">{{ $v->numero }}</b> del {{ $v->created_at->format('d/m/Y h:i a') }} · {{ $v->nombreCliente() }} ·
            total {{ $f($v->total) }}@if((float) $v->devuelto) · ya devuelto {{ $f($v->devuelto) }}@endif
        </p>
        <x-ui.button :href="route('pos.ventas.show', $v)" variant="secondary" icon="arrow-left">Volver a la venta</x-ui.button>
    </div>

    <form method="POST" action="{{ route('pos.devoluciones.guardar', $v) }}" id="formDevolucion" class="grid grid-cols-1 gap-5 xl:grid-cols-3">
        @csrf
        <input type="hidden" name="clave_operacion" value="{{ old('clave_operacion', (string) \Illuminate\Support\Str::uuid()) }}">

        <div class="xl:col-span-2">
            <div class="mb-3 flex items-center justify-between">
                <h2 class="text-sm font-semibold text-azul-950">Artículos de la venta</h2>
                <button type="button" id="todo" class="text-sm font-semibold text-azul-800 hover:underline">Devolver todo lo disponible</button>
            </div>
            <div class="table-wrap">
                <table class="tabla">
                    <thead><tr><th>Artículo</th><th class="text-right">Vendido</th><th class="text-right">Ya devuelto</th><th class="w-32">A devolver</th><th>Inventario</th><th class="text-right">Importe</th></tr></thead>
                    <tbody>
                        @foreach ($v->items as $i => $it)
                            @php $restante = max(0, round((float) $it->cantidad - (float) $it->devuelto, 3)); @endphp
                            <tr @class(['opacity-50' => $restante <= 0])>
                                <td class="font-semibold text-azul-950">{{ $it->descripcion }}<span class="block text-xs font-normal text-gray-500">{{ $f($it->precio) }} c/u</span></td>
                                <td class="text-right tabular-nums">{{ $cant($it->cantidad) }}</td>
                                <td class="text-right tabular-nums">{{ (float) $it->devuelto ? $cant($it->devuelto) : '—' }}</td>
                                <td>
                                    <input type="hidden" name="items[{{ $i }}][venta_item_id]" value="{{ $it->id }}">
                                    <input type="number" name="items[{{ $i }}][cantidad]" data-linea="{{ $i }}" min="0" max="{{ $restante }}" step="any"
                                        value="{{ old("items.$i.cantidad") }}" placeholder="0" @disabled($restante <= 0) class="campo min-h-0 py-1.5 text-right" aria-label="Cantidad a devolver de {{ $it->descripcion }}">
                                </td>
                                <td>
                                    @if ($it->producto_id)
                                        <label class="flex items-center gap-2 text-xs"><input type="hidden" name="items[{{ $i }}][repone]" value="0"><input type="checkbox" name="items[{{ $i }}][repone]" value="1" class="casilla" @checked(old("items.$i.repone", true)) @disabled($restante <= 0)> Vuelve al stock</label>
                                    @else
                                        <span class="text-xs text-gray-400">Servicio / libre</span>
                                    @endif
                                </td>
                                <td class="text-right font-semibold tabular-nums" data-importe="{{ $i }}">—</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="mt-2 text-xs text-gray-500">Desmarque «Vuelve al stock» si el artículo vino dañado: se devuelve el dinero pero no se suma al inventario.</p>
        </div>

        <aside class="space-y-4">
            <x-ui.panel title="Reembolso" icon="undo-2">
                <div class="space-y-2 text-sm">
                    @if ($fueCredito)
                        <p class="rounded-xl border border-amber-200 bg-amber-50 p-3 text-amber-800">Esta venta fue a crédito: la devolución se acredita al saldo del cliente.</p>
                    @endif
                    <label @class(['flex items-start gap-2 rounded-xl border p-3', 'opacity-50' => !$cajaAbierta || $fueCredito])>
                        <input type="radio" name="reembolso" value="efectivo" class="mt-0.5" @checked($porDefecto === 'efectivo') @disabled(!$cajaAbierta || $fueCredito)>
                        <span><b>Efectivo de la caja</b><span class="block text-xs text-gray-500">{{ $cajaAbierta ? 'Sale de la caja abierta y se descuenta del efectivo esperado.' : 'Abra la caja para devolver efectivo.' }}</span></span>
                    </label>
                    <label @class(['flex items-start gap-2 rounded-xl border p-3', 'opacity-50' => !$v->cliente_id])>
                        <input type="radio" name="reembolso" value="saldo" class="mt-0.5" @checked($porDefecto === 'saldo') @disabled(!$v->cliente_id)>
                        <span><b>Saldo a favor del cliente</b><span class="block text-xs text-gray-500">{{ $v->cliente_id ? 'Queda en su cuenta para su próxima compra o rebaja su deuda.' : 'La venta no tiene un cliente registrado.' }}</span></span>
                    </label>
                    @if ($otrosMedios->isNotEmpty() && !$fueCredito)
                        <label class="flex items-start gap-2 rounded-xl border p-3">
                            <input type="radio" name="reembolso" value="metodo" class="mt-0.5" @checked($porDefecto === 'metodo')>
                            <span class="flex-1"><b>Mismo medio de pago</b><span class="block text-xs text-gray-500">Se reintegra por el banco o la terminal, fuera del sistema.</span>
                                <select name="metodo" class="campo mt-2 min-h-0 py-1.5">@foreach ($otrosMedios as $m)<option value="{{ $m }}" @selected(old('metodo') === $m)>{{ $cfg->nombreMetodo($m) }}</option>@endforeach</select></span>
                        </label>
                    @endif
                </div>
                <x-ui.field label="Motivo" for="dev-motivo" error="motivo" class="mt-4">
                    <input id="dev-motivo" name="motivo" list="motivos" required minlength="3" maxlength="200" value="{{ old('motivo') }}" class="campo" placeholder="Ej.: producto defectuoso">
                    <datalist id="motivos"><option>Producto defectuoso</option><option>Producto equivocado</option><option>El cliente cambió de opinión</option><option>Se cobró de más</option><option>Producto vencido</option></datalist>
                </x-ui.field>
            </x-ui.panel>

            <div class="pos-total">
                <div><span class="font-semibold">A devolver</span><small id="dItems">0 artículos</small></div>
                <strong id="dTotal">{{ $f(0) }}</strong>
            </div>
            @error('items')<p class="rounded-xl bg-red-50 p-3 text-sm text-red-700">{{ $message }}</p>@enderror
            @error('reembolso')<p class="rounded-xl bg-red-50 p-3 text-sm text-red-700">{{ $message }}</p>@enderror
            <button type="submit" id="btnDevolver" class="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-emerald-600 py-3.5 text-lg font-bold text-white hover:bg-emerald-700 disabled:opacity-40" disabled>
                <x-icono name="check" class="size-5" /> Registrar devolución
            </button>
        </aside>
    </form>

    @push('scripts')
    <script>
    (() => {
        const lineas = @json($lineas);
        const cfg = @json($cfg->paraJs());
        const nf = new Intl.NumberFormat(cfg.locale, { minimumFractionDigits: cfg.decimales, maximumFractionDigits: 2 });
        const din = n => cfg.simbolo + nf.format(n);
        const form = document.getElementById('formDevolucion');
        const entradas = [...form.querySelectorAll('[data-linea]')];
        function calcular() {
            let total = 0, unidades = 0;
            entradas.forEach(e => {
                const l = lineas[+e.dataset.linea];
                let c = Math.max(0, +e.value || 0);
                if (c > l.restante) { c = l.restante; e.value = c; }
                const imp = Math.round(c * l.unitario * 100) / 100;
                document.querySelector(`[data-importe="${e.dataset.linea}"]`).textContent = c ? din(imp) : '—';
                total += imp; unidades += c;
            });
            document.getElementById('dTotal').textContent = din(total);
            document.getElementById('dItems').textContent = (Number.isInteger(unidades) ? unidades : unidades.toFixed(2)) + (unidades === 1 ? ' artículo' : ' artículos');
            document.getElementById('btnDevolver').disabled = total <= 0;
        }
        entradas.forEach(e => e.addEventListener('input', calcular));
        document.getElementById('todo').addEventListener('click', () => { entradas.forEach(e => { if (!e.disabled) e.value = lineas[+e.dataset.linea].restante; }); calcular(); });
        form.addEventListener('submit', e => {
            if (form.dataset.confirmado) return;
            e.preventDefault();
            Swal.fire({ title: '¿Registrar la devolución?', text: 'Total ' + document.getElementById('dTotal').textContent + '. Se emitirá una nota de crédito.', icon: 'question',
                showCancelButton: true, confirmButtonText: 'Sí, devolver', cancelButtonText: 'Revisar', confirmButtonColor: '#059669' })
                .then(r => { if (r.isConfirmed) { form.dataset.confirmado = '1'; form.requestSubmit(); } });
        });
        calcular();
    })();
    </script>
    @endpush
</x-layout>
