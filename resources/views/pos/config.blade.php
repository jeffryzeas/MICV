@php
    $in = 'campo';
    $lb = 'label-campo';
    $card = 'rounded-xl bg-white shadow-sm ring-1 ring-gray-900/5 p-5';
    $v = fn ($k) => old($k, $cfg->{$k});
    $ej = \App\Support\Ejemplos::de($cfg->pais); // ejemplos del país del negocio
    $metodos = $cfg->metodos ?: \App\Support\PosPaises::metodos();
@endphp
<x-layout titulo="Configuración del punto de venta" activo="pos-config">
    @include('pos._barra')
    <form method="POST" action="{{ route('pos.config.actualizar') }}" class="grid grid-cols-1 xl:grid-cols-3 gap-5">
        @csrf @method('PUT')
        <div class="xl:col-span-2 space-y-5">
            <section class="{{ $card }}">
                <h2 class="font-semibold text-azul-950 mb-1 flex items-center gap-2"><x-icono name="globe" class="size-[18px] text-oro-500" /> País, moneda e impuesto</h2>
                <p class="text-xs text-gray-500 mb-4">Al cambiar el país se llenan la moneda, el impuesto y la identificación fiscal. Revise la tasa con su contador: las leyes cambian.</p>
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
                    <div class="col-span-2"><label class="{{ $lb }}">País</label><select name="pais" id="cPais" class="{{ $in }}">
                        @foreach($paises as $cod => $p)<option value="{{ $cod }}" @selected($v('pais') === $cod)>{{ $p['nombre'] }}</option>@endforeach</select></div>
                    <div><label class="{{ $lb }}">Moneda</label><input name="moneda" maxlength="3" value="{{ $v('moneda') }}" class="{{ $in }} uppercase"></div>
                    <div><label class="{{ $lb }}">Símbolo</label><input name="simbolo" maxlength="6" value="{{ $v('simbolo') }}" class="{{ $in }}"></div>
                    <div><label class="{{ $lb }}">Decimales</label><select name="decimales" class="{{ $in }}"><option value="2" @selected($v('decimales') == 2)>2 (ej. 10,50)</option><option value="0" @selected($v('decimales') == 0)>Sin decimales</option></select></div>
                    <input type="hidden" name="locale" value="{{ $v('locale') }}">
                    <div class="col-span-2 flex items-end"><p class="text-sm text-gray-500">Así se ven los montos: <b id="ejemplo" class="text-azul-950">{{ $cfg->dinero(1234.5) }}</b></p></div>
                </div>
                {{-- IVA opcional: apagado, no se cobra ni aparece en ningún lado. --}}
                <div class="mt-5 rounded-xl border border-gray-200 p-4">
                    <label class="flex items-start gap-3"><input type="hidden" name="usa_impuesto" value="0"><input type="checkbox" name="usa_impuesto" value="1" id="cUsaImp" class="mt-1" @checked($v('usa_impuesto'))>
                        <span><b class="text-azul-950">Trabajo con {{ $v('impuesto_nombre') ?: 'IVA' }}</b><span class="block text-xs text-gray-500">Si no lo marca, las ventas no llevan impuesto y no se muestra en tiquetes, facturas, productos ni reportes.</span></span></label>
                    <div id="bloqueImp" class="mt-4 grid grid-cols-2 gap-4 sm:grid-cols-4" @if(!$v('usa_impuesto')) hidden @endif>
                        <div><label class="{{ $lb }}">Nombre del impuesto</label><input name="impuesto_nombre" maxlength="30" value="{{ $v('impuesto_nombre') }}" class="{{ $in }}" placeholder="Ej: IVA"></div>
                        <div><label class="{{ $lb }}">Tasa general (%)</label><input name="impuesto_tasa" type="number" min="0" max="100" step="any" value="{{ (float) $v('impuesto_tasa') }}" class="{{ $in }}" placeholder="Ej: 13"></div>
                        <label class="col-span-2 inline-flex items-center gap-2 self-end pb-2 text-sm"><input type="checkbox" name="precios_con_impuesto" value="1" @checked($v('precios_con_impuesto'))> Los precios ya incluyen el impuesto (lo normal en tiendas)</label>
                    </div>
                </div>
            </section>

            <section class="{{ $card }}">
                <h2 class="font-semibold text-azul-950 mb-4 flex items-center gap-2"><x-icono name="store" class="size-[18px] text-oro-500" /> Datos del negocio (salen en el comprobante)</h2>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div><label class="{{ $lb }}">Nombre comercial</label><input name="nombre_comercial" maxlength="120" value="{{ $v('nombre_comercial') }}" class="{{ $in }}"></div>
                    <div><label class="{{ $lb }}">Razón social / dueño</label><input name="razon_social" maxlength="150" value="{{ $v('razon_social') }}" class="{{ $in }}"></div>
                    <div><label class="{{ $lb }}">Tipo de identificación fiscal</label><input name="id_fiscal_tipo" id="cIdTipo" maxlength="40" value="{{ $v('id_fiscal_tipo') }}" class="{{ $in }}"></div>
                    <div><label class="{{ $lb }}">Número</label><input name="id_fiscal" maxlength="40" value="{{ $v('id_fiscal') }}" class="{{ $in }}"></div>
                    <div><label class="{{ $lb }}">Teléfono</label><input name="telefono" maxlength="40" value="{{ $v('telefono') }}" placeholder="Ej: {{ $ej['telefono'] }}" class="{{ $in }}"></div>
                    <div><label class="{{ $lb }}">WhatsApp para pedidos</label><input name="whatsapp" maxlength="40" inputmode="tel" value="{{ $v('whatsapp') }}" placeholder="Ej: {{ $ej['prefijo'] }} {{ $ej['telefono'] }}" class="{{ $in }}"><p class="mt-1 text-xs text-gray-500">Sale en la ficha del producto que comparte por WhatsApp. Con el código del país.</p></div>
                    <div class="sm:col-span-2"><label class="{{ $lb }}">Correo</label><input name="correo" type="email" maxlength="150" value="{{ $v('correo') }}" placeholder="Ej: {{ $ej['correo'] }}" class="{{ $in }}"></div>
                    <div class="sm:col-span-2"><label class="{{ $lb }}">Dirección</label><input name="direccion" maxlength="200" value="{{ $v('direccion') }}" class="{{ $in }}"></div>
                </div>
                <p class="text-xs text-gray-400 mt-2">El logo es el de <a href="{{ auth()->user()->esAdmin() ? route('admin.cybers.index') : route('marca.edit') }}" class="underline">la marca del Negocio</a>.</p>
            </section>

            {{-- Catálogo en línea: enlace fijo para mandarle a los clientes. --}}
            <section id="catalogo" class="{{ $card }}">
                <h2 class="font-semibold text-azul-950 mb-1 flex items-center gap-2"><x-icono name="store" class="size-[18px] text-oro-500" /> Catálogo en línea</h2>
                <p class="mb-4 text-sm text-gray-500">Un enlace fijo con sus productos, fotos y precios. El cliente arma su pedido y se lo manda por WhatsApp. <a href="{{ route('pos.catalogo') }}" class="font-semibold text-azul-800 underline">Administrar catálogo, QR y productos →</a></p>
                <input type="hidden" name="catalogo_activo" value="0">
                <label class="flex items-center gap-2 font-semibold"><input type="checkbox" name="catalogo_activo" value="1" id="cCat" @checked(old('catalogo_activo', $cfg->catalogo_activo))> Publicar mi catálogo</label>
                <div id="bloqueCat" class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2" @if(!old('catalogo_activo', $cfg->catalogo_activo)) hidden @endif>
                    <div class="sm:col-span-2"><label class="{{ $lb }}">Dirección del enlace</label>
                        <div class="flex items-stretch overflow-hidden rounded-lg border border-gray-300 focus-within:ring-2 focus-within:ring-azul-800"><span class="flex items-center bg-gray-50 px-3 text-sm text-gray-500">{{ preg_replace('#^https?://#', '', url('tienda')) }}/</span><input name="catalogo_slug" maxlength="60" value="{{ old('catalogo_slug', $cfg->catalogo_slug) }}" placeholder="Ej: {{ \Illuminate\Support\Str::slug($cfg->nombre_comercial ?: ($cyberPos->nombre ?? 'mi-negocio')) }}" class="min-w-0 flex-1 border-0 px-2 py-2 text-sm focus:ring-0"></div>
                        <p class="mt-1 text-xs text-gray-500">Solo minúsculas, números y guiones. Si lo deja vacío se arma con el nombre del negocio. Si lo cambia, el enlace viejo deja de servir.</p></div>
                    <div class="sm:col-span-2"><label class="{{ $lb }}">Mensaje de bienvenida</label><input name="catalogo_mensaje" maxlength="300" value="{{ old('catalogo_mensaje', $cfg->catalogo_mensaje) }}" placeholder="Ej: Entregas a domicilio en {{ $ej['ciudad'] }} · Pedidos de 7 am a 7 pm" class="{{ $in }}"></div>
                    <label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="hidden" name="catalogo_existencias" value="0"><input type="checkbox" name="catalogo_existencias" value="1" @checked(old('catalogo_existencias', $cfg->catalogo_existencias))> Mostrar cuántas unidades quedan</label>
                    @if($cfg->catalogo_activo && $cfg->catalogo_slug)
                        @php $enlace = route('catalogo.ver', $cfg->catalogo_slug); @endphp
                        <div class="rounded-xl bg-emerald-50 p-3 sm:col-span-2">
                            <p class="text-xs font-semibold uppercase tracking-wider text-emerald-800">Su enlace</p>
                            <a href="{{ $enlace }}" target="_blank" rel="noopener" class="block break-all font-semibold text-emerald-900 underline">{{ $enlace }}</a>
                            <div class="mt-2 flex flex-wrap gap-2">
                                <button type="button" class="btn btn-sec" onclick="navigator.clipboard.writeText(@js($enlace)).then(()=>{this.querySelector('span').textContent='¡Copiado!'})"><x-icono name="copy" class="size-4" /><span>Copiar</span></button>
                                <a class="btn inline-flex items-center gap-2 bg-[#25D366] text-white" target="_blank" rel="noopener" href="https://wa.me/?text={{ rawurlencode('Vea nuestros productos y haga su pedido aquí: '.$enlace) }}"><x-icono name="message-circle" class="size-4" /> Mandar por WhatsApp</a>
                                <a class="btn btn-sec" href="{{ $enlace }}" target="_blank" rel="noopener"><x-icono name="external-link" class="size-4" /> Abrir</a>
                            </div>
                        </div>
                    @endif
                    <p class="text-xs text-gray-500 sm:col-span-2">Salen los productos activos marcados «Mostrar en el catálogo en línea». Los pedidos llegan al WhatsApp para pedidos{{ $cfg->whatsapp || $cfg->telefono ? '' : ' (todavía no lo ha puesto arriba)' }}.</p>
                </div>
            </section>

            <section class="{{ $card }}">
                <h2 class="font-semibold text-azul-950 mb-4 flex items-center gap-2"><x-icono name="credit-card" class="size-[18px] text-oro-500" /> Formas de pago</h2>
                <div class="space-y-2">
                    @foreach($metodos as $m)
                        <div class="flex items-center gap-3">
                            <input type="hidden" name="metodos[{{ $m['clave'] }}][activo]" value="0">
                            <input type="checkbox" name="metodos[{{ $m['clave'] }}][activo]" value="1" @checked($m['activo']) @disabled($m['clave'] === 'efectivo') aria-label="Activar {{ $m['nombre'] }}" class="casilla">
                            <input name="metodos[{{ $m['clave'] }}][nombre]" aria-label="Nombre del método {{ $m['nombre'] }}" maxlength="30" value="{{ $m['nombre'] }}" class="{{ $in }} max-w-xs">
                            <span class="text-xs text-gray-400">{{ ['efectivo' => 'siempre activo, da cambio', 'tarjeta' => 'datáfono / POS', 'transferencia' => 'pago desde el celular o banco', 'otro' => 'cualquier otro'][$m['clave']] ?? '' }}</span>
                        </div>
                    @endforeach
                </div>
            </section>

            @if($cfg->moneda !== 'USD')
            <section class="{{ $card }}">
                <h2 class="font-semibold text-azul-950 mb-1 flex items-center gap-2"><x-icono name="dollar-sign" class="size-[18px] text-emerald-600" /> Dólares (US$)</h2>
                <p class="text-xs text-gray-500 mb-3">Moneda internacional: el cliente puede pagar en dólares. El cambio y el resto se dan siempre en {{ $cfg->moneda }}.</p>
                <label class="flex items-start gap-2 text-sm mb-3"><input type="hidden" name="usd_activo" value="0"><input type="checkbox" name="usd_activo" value="1" class="casilla mt-0.5" @checked(old('usd_activo', $cfg->usd_activo ?? true))> Aceptar pagos en dólares</label>
                <label class="block text-[11px] font-semibold uppercase text-azul-800 mb-1" for="tasaUsd">Tipo de cambio: {{ $cfg->simbolo }} por US$1 (compra)</label>
                <input type="number" id="tasaUsd" name="tasa_usd" min="0" max="1000000" step="0.0001" value="{{ old('tasa_usd', $cfg->tasa_usd !== null ? rtrim(rtrim(number_format((float) $cfg->tasa_usd, 4, '.', ''), '0'), '.') : '') }}" placeholder="Ej.: 505" class="{{ $in }} max-w-xs">
                @error('tasa_usd')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                @if($cfg->tasa_usd_en)<p class="mt-1 text-xs text-gray-400">Actualizada el {{ $cfg->tasa_usd_en->timezone('America/Costa_Rica')->format('d/m/Y h:i a') }}. También se cambia desde la caja.</p>@endif
            </section>
            @endif
        </div>

        <div class="space-y-5">
            <section class="{{ $card }}">
                <h2 class="font-semibold text-azul-950 mb-4 flex items-center gap-2"><x-icono name="receipt-text" class="size-[18px] text-oro-500" /> Comprobante</h2>
                <div class="space-y-4">
                    <div><label class="{{ $lb }}">Impresora</label><select name="ancho_tiquete" class="{{ $in }}"><option value="80" @selected($v('ancho_tiquete') == 80)>Térmica de 80 mm (la más común)</option><option value="58" @selected($v('ancho_tiquete') == 58)>Térmica de 58 mm (pequeña)</option></select></div>
                    <div class="grid grid-cols-2 gap-3">
                        <div><label class="{{ $lb }}">Prefijo</label><input name="prefijo" maxlength="10" value="{{ $v('prefijo') }}" placeholder="Ej: T-" class="{{ $in }}"></div>
                        <div><label class="{{ $lb }}">Siguiente número</label><input name="siguiente_numero" type="number" min="1" value="{{ $v('siguiente_numero') }}" class="{{ $in }}"></div>
                    </div>
                    <div><label class="{{ $lb }}">Prefijo de notas de crédito (devoluciones)</label><input name="prefijo_nota" maxlength="10" value="{{ $v('prefijo_nota') ?: 'NC-' }}" placeholder="NC-" class="{{ $in }}"></div>
                    <div><label class="{{ $lb }}">Mensaje al final</label><input name="pie_tiquete" maxlength="300" value="{{ $v('pie_tiquete') }}" class="{{ $in }}"></div>
                    <div><label class="{{ $lb }}">Aviso legal</label><textarea name="aviso_fiscal" rows="2" maxlength="200" class="{{ $in }}">{{ $v('aviso_fiscal') }}</textarea>
                        <p class="text-[11px] text-gray-400 mt-1">Este comprobante es interno. Donde la ley pide factura electrónica (por ejemplo Costa Rica, México, Guatemala…), hágala con su sistema autorizado.</p></div>
                </div>
            </section>
            <section class="{{ $card }}">
                <h2 class="font-semibold text-azul-950 mb-4 flex items-center gap-2"><x-icono name="hand-coins" class="size-[18px] text-oro-500" /> Crédito a clientes (fiado)</h2>
                <div class="space-y-4">
                    <label class="flex items-start gap-2 text-sm"><input type="hidden" name="credito_activo" value="0"><input type="checkbox" name="credito_activo" value="1" class="casilla mt-0.5" @checked(old('credito_activo', $cfg->credito_activo))>
                        <span>Permitir ventas a crédito<span class="block text-xs text-gray-500">Aparece «Crédito» al cobrar cuando la venta tiene un cliente registrado. Los abonos se reciben en Cuentas por cobrar.</span></span></label>
                    <div><label class="{{ $lb }}">Límite para cuentas nuevas</label><input name="credito_limite" type="number" min="0" step="any" value="{{ old('credito_limite', $cfg->credito_limite) }}" placeholder="Vacío = sin límite" class="{{ $in }}">
                        <p class="text-[11px] text-gray-400 mt-1">Cada cliente puede tener su propio límite desde su estado de cuenta.</p></div>
                </div>
            </section>
            <button class="w-full inline-flex items-center justify-center gap-2 bg-azul-800 hover:bg-oro-500 text-white font-semibold py-3 rounded-xl"><x-icono name="check" class="size-4" /> Guardar configuración</button>
        </div>
    </form>
    @push('scripts')
    <script>
    (function () {
        const D = @json($defectos);
        const f = n => document.querySelector('[name="' + n + '"]');
        function ejemplo() { const dec = +f('decimales').value, loc = f('locale').value || 'es'; try { document.getElementById('ejemplo').textContent = f('simbolo').value + new Intl.NumberFormat(loc, { minimumFractionDigits: dec, maximumFractionDigits: dec }).format(1234.5); } catch (e) {} }
        document.getElementById('cPais').addEventListener('change', async e => {
            const d = D[e.target.value]; if (!d) return;
            const r = await Swal.fire({ title: '¿Usar los valores de este país?', html: `Moneda <b>${d.moneda} (${d.simbolo})</b>, ${d.impuesto_nombre} <b>${d.impuesto_tasa} %</b>, identificación <b>${d.id_fiscal_tipo}</b>.`, showCancelButton: true, confirmButtonText: 'Sí, usarlos', cancelButtonText: 'Solo cambiar el país', confirmButtonColor: '#0B3C74' });
            if (!r.isConfirmed) return;
            f('moneda').value = d.moneda; f('simbolo').value = d.simbolo; f('decimales').value = d.decimales; f('impuesto_nombre').value = d.impuesto_nombre;
            f('impuesto_tasa').value = d.impuesto_tasa; f('locale').value = d.locale; document.getElementById('cIdTipo').value = d.id_fiscal_tipo;
            d.metodos.forEach(m => { const i = f('metodos[' + m.clave + '][nombre]'); if (i) i.value = m.nombre; });
            ejemplo();
        });
        ['simbolo', 'decimales'].forEach(n => f(n).addEventListener('input', ejemplo));
    })();
            document.getElementById('cUsaImp')?.addEventListener('change', function () { document.getElementById('bloqueImp').hidden = !this.checked; });
            document.getElementById('cCat')?.addEventListener('change', function () { document.getElementById('bloqueCat').hidden = !this.checked; });
    </script>
    @endpush
</x-layout>
