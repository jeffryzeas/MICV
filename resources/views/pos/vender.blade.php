<x-layout titulo="Vender" activo="pos-vender">
    {{-- Modo terminal: se aplica antes de pintar para que no parpadee el menú. --}}
    <script>try { if (localStorage.getItem('pos-terminal') === '1') document.documentElement.classList.add('pos-terminal'); } catch (e) {}</script>
    @include('pos._barra')
    <script src="{{ asset('js/pos-workspace.js') }}" defer></script>
    <script src="{{ asset('js/compartir-imagen.js') }}?v={{ filemtime(public_path('js/compartir-imagen.js')) }}" defer></script>

    <header class="pos-barra">
        <div class="pos-barra-negocio min-w-0">
            <strong class="truncate">{{ $cfg->nombre_comercial ?: $cyberPos->nombre }}</strong>
            <small>Caja abierta {{ $caja->abierta_en->diffForHumans() }} · {{ $caja->usuario?->name }} · {{ $cfg->moneda }}</small>
        </div>
        <div id="ultimaVenta" class="pos-ultima hidden" aria-live="polite">
            <x-icono name="receipt-text" class="size-4 text-azul-800" />
            <span>Última venta <b id="uNumero"></b> · <span id="uTotal" class="tabular-nums"></span></span>
            <button type="button" id="btnReimprimir" class="font-semibold text-azul-800 hover:underline">Reimprimir <span class="text-xs opacity-70">(F10)</span></button>
        </div>
        <p id="posSinRed" class="hidden items-center gap-2 rounded-lg bg-red-600 px-3 py-2 text-sm font-semibold text-white" role="status"><x-icono name="wifi-off" class="size-4" />Sin internet: la venta queda guardada aquí; cobre cuando vuelva.</p>
        <div class="flex flex-wrap gap-2">
            @if($cfg->aceptaDolares())
                <button type="button" id="btnTasa" class="btn btn-sec !border-emerald-200 !text-emerald-700" title="Tipo de cambio del dólar (compra)"><x-icono name="dollar-sign" /><span id="lblTasa">{{ $cfg->tasaDolar() ? 'US$1 = '.$cfg->tasaTxt() : 'Poner tasa US$' }}</span></button>
            @endif
            <button type="button" id="btnAtajos" class="btn btn-sec hidden lg:inline-flex" title="Atajos de teclado (F1)"><x-icono name="keyboard" /><span class="hidden xl:inline">Atajos</span></button>
            <button type="button" id="btnTerminal" class="btn btn-sec" title="Ocultar el menú para usar toda la pantalla (también en celular)"><x-icono name="monitor" /><span id="lblTerminal">Modo terminal</span></button>
            <button type="button" id="pos-fullscreen" class="btn btn-sec hidden lg:inline-flex"><x-icono name="maximize" /><span class="hidden xl:inline">Pantalla completa</span></button>
            <x-ui.button :href="route('pos.caja')" variant="secondary" icon="wallet">Caja</x-ui.button>
        </div>
    </header>

    <div class="pos-workspace grid grid-cols-1 gap-4 lg:grid-cols-[1fr_minmax(340px,400px)] lg:grid-rows-[minmax(0,1fr)]" id="pos">
        {{-- Productos --}}
        <section class="panel flex min-h-0 flex-col p-0">
            <div class="space-y-2 border-b border-gray-100 p-3">
                <div class="flex gap-2">
                    <div class="relative flex-1">
                        <x-icono name="scan-barcode" class="absolute left-3 top-1/2 size-5 -translate-y-1/2 text-gray-400" />
                        <input id="buscar" type="search" autocomplete="off" placeholder="Nombre, SKU o escanee · 3*SKU = 3 unidades (F2)" class="campo pl-10 pr-3">
                    </div>
                    <button type="button" id="btnCamara" class="btn btn-sec shrink-0" title="Escanear con la cámara" aria-label="Escanear código de barras con la cámara"><x-icono name="camera" /><span class="hidden sm:inline">Escanear</span></button>
                    <button type="button" id="btnLibre" class="btn btn-sec shrink-0" title="Cobrar algo que no está en la lista (F8)"><x-icono name="plus" /><span class="hidden sm:inline">Otro</span></button>
                </div>
                <div class="-mx-1 flex gap-1.5 overflow-x-auto px-1 pb-1" id="cats">
                    <button type="button" data-cat="" class="jz-cat shrink-0 rounded-full bg-azul-800 px-3 py-1.5 text-xs font-semibold text-white">Todos</button>
                    <button type="button" data-cat="fav" class="jz-cat shrink-0 rounded-full bg-gray-100 px-3 py-1.5 text-xs font-semibold text-gray-600"><x-icono name="star" class="size-4" /> Favoritos</button>
                    @foreach ($categorias as $cat)
                        <button type="button" data-cat="{{ $cat->id }}" class="jz-cat shrink-0 rounded-full bg-gray-100 px-3 py-1.5 text-xs font-semibold text-gray-600"><span class="mr-1 inline-block size-2 rounded-full" style="background: {{ $cat->color }}"></span>{{ $cat->nombre }}</button>
                    @endforeach
                </div>
            </div>
            <p id="gridEstado" class="px-3 pt-2 text-xs text-gray-500" aria-live="polite"></p>
            <div id="grid" class="grid max-h-[60vh] flex-1 grid-cols-[repeat(auto-fill,minmax(125px,1fr))] content-start gap-2 overflow-y-auto p-3 lg:max-h-none"></div>
        </section>

        {{-- Carrito --}}
        <section class="panel flex min-h-0 flex-col p-0" id="carritoCaja">
            <div class="relative z-30 shrink-0 rounded-t-xl border-b border-gray-100 bg-azul-800/5 p-3">
                <div class="flex items-center justify-between gap-2"><label for="cliente" class="pos-cliente-etiqueta label-campo">Cliente de la venta · opcional <span class="font-normal normal-case text-gray-400">(F4)</span></label>
                    @if(auth()->user()->tienePermiso('clientes.editar'))<button type="button" id="btnClienteNuevo" class="inline-flex items-center gap-1 text-xs font-semibold text-azul-800 hover:underline"><x-icono name="user-plus" class="size-3.5" />Nuevo cliente</button>@endif</div>
                <div class="relative">
                    <x-icono name="user-round" class="absolute left-3 top-1/2 size-5 -translate-y-1/2 text-gray-400" />
                    <input id="cliente" type="text" autocomplete="off" placeholder="Buscar nombre o documento" class="campo pl-10 pr-10">
                    <button type="button" id="quitarCliente" class="absolute right-2 top-1/2 hidden -translate-y-1/2 rounded-lg p-1 text-gray-400 hover:text-red-600" aria-label="Quitar cliente"><x-icono name="x" class="size-4" /></button>
                </div>
                <p id="clienteAyuda" class="pos-cliente-ayuda mt-1 text-xs text-gray-500">Sin seleccionar: Cliente general</p>
                <div id="clientesRes" class="absolute left-2 right-2 top-full z-20 hidden max-h-64 overflow-y-auto rounded-xl bg-white shadow-lg ring-1 ring-gray-200"></div>
            </div>
            <ul id="lineas" class="min-h-[96px] flex-1 divide-y divide-gray-100 overflow-y-auto"></ul>
            <div class="pos-pie shrink-0 space-y-1.5 border-t border-gray-100 p-3 text-sm">
                <div class="pos-desglose flex justify-between text-gray-500"><span>Subtotal</span><span id="tSub" class="tabular-nums"></span></div>
                <div class="pos-desglose flex items-center justify-between text-gray-500">
                    <button type="button" id="btnDesc" class="inline-flex items-center gap-1 hover:text-azul-800"><x-icono name="percent" class="size-3.5" /> Descuento <span id="descPct"></span> <span class="text-xs text-gray-400">(F6)</span></button>
                    <span id="tDesc" class="tabular-nums"></span>
                </div>
                <div @class(['pos-desglose flex justify-between text-gray-500', 'hidden' => !$cfg->usaImpuesto()])><span>{{ $cfg->impuesto_nombre }} {{ $cfg->preciosIncluyen() ? '(incluido)' : '' }}</span><span id="tImp" class="tabular-nums"></span></div>
                <div class="pos-total mt-2">
                    <div><span class="font-semibold">Total</span><small id="tItems">0 artículos</small></div>
                    <strong id="tTotal"></strong>
                </div>
                <div class="grid grid-cols-3 gap-2 pt-2" aria-label="Ventas en espera y cotizaciones">
                    <button type="button" id="btnEspera" class="btn btn-sec px-2 text-xs" title="Poner en espera (F7)"><x-icono name="clock" class="size-4" /> En espera</button>
                    <button type="button" id="btnCotizar" class="btn btn-sec px-2 text-xs"><x-icono name="file-text" class="size-4" /> Cotizar</button>
                    <a class="btn btn-sec px-2 text-xs" href="{{ route('pos.pendientes.index') }}"><x-icono name="list" class="size-4" /> Pendientes</a>
                </div>
                <div class="grid grid-cols-[auto_1fr] gap-2 pt-1">
                    <button type="button" id="btnVaciar" class="rounded-xl border border-gray-300 px-3 text-gray-500 hover:border-red-300 hover:text-red-600" title="Vaciar la venta" aria-label="Vaciar la venta"><x-icono name="trash-2" class="size-5" /></button>
                    <button type="button" id="btnCobrar" class="inline-flex items-center justify-center gap-2 rounded-xl bg-emerald-600 py-4 text-lg font-bold text-white hover:bg-emerald-700 disabled:opacity-40"><x-icono name="banknote" class="size-6" /> Cobrar <span class="text-xs font-semibold opacity-75">(F9)</span></button>
                </div>
            </div>
        </section>
    </div>

    {{-- Cobro --}}
    <div id="modalCobro" class="fixed inset-0 z-50 flex hidden items-end justify-center bg-black/60 sm:items-center sm:p-4">
        <div class="pos-modal flex max-h-[96dvh] w-full flex-col overflow-hidden rounded-t-3xl bg-white shadow-2xl sm:max-w-lg sm:rounded-3xl">
            <div id="pasoPago" class="flex min-h-0 flex-1 flex-col">
                <div class="flex shrink-0 items-center justify-between gap-3 border-b border-gray-100 px-5 py-3">
                    <div><h2 class="text-lg font-bold text-azul-950">Cobrar</h2></div>
                    <p class="ml-auto text-right"><span class="block text-[11px] font-semibold uppercase tracking-widest text-gray-400">Total a pagar</span><span id="cTotal" class="pos-cobro-total text-4xl font-black tabular-nums text-azul-950"></span><span id="cTotalUsd" class="block text-sm font-semibold tabular-nums text-emerald-700"></span></p>
                    <button type="button" data-cerrar class="text-gray-400 hover:text-gray-600" aria-label="Cerrar (Esc)"><x-icono name="x" class="size-6" /></button>
                </div>
                <div class="min-h-0 flex-1 overflow-y-auto px-5 py-4">
                <div id="metodos" class="grid grid-cols-2 gap-2 sm:grid-cols-4"></div>
                <div class="mt-4">
                    <label class="label-campo" id="lblMonto" for="monto">Monto</label>
                    <div class="relative"><span id="simMonto" class="absolute left-4 top-1/2 -translate-y-1/2 text-xl font-bold text-gray-400">{{ $cfg->simbolo }}</span>
                        <input id="monto" type="number" inputmode="decimal" min="0" step="{{ $cfg->decimales ? '0.01' : '1' }}" class="campo py-3 pl-14 pr-4 text-right text-2xl font-bold tabular-nums"></div>
                    <p id="usdEquiv" class="mt-1 hidden text-right text-sm font-semibold text-emerald-700 tabular-nums"></p>
                    <div id="billetes" class="mt-2 flex flex-wrap gap-1.5"></div>
                    <input id="referencia" type="text" maxlength="60" placeholder="Referencia o comprobante (opcional)" class="campo mt-2 hidden">
                    <button type="button" id="btnAgregarPago" class="mt-2 text-sm font-semibold text-azul-800 hover:underline">+ Pagar una parte con otro método</button>
                </div>
                <ul id="pagosLista" class="mt-3 space-y-1"></ul>
                <input id="notas" type="text" maxlength="300" placeholder="Nota (opcional)" class="campo mt-3">
                </div>
                {{-- Siempre visible: el cambio y el botón de confirmar no se esconden aunque la pantalla sea baja. --}}
                <div class="shrink-0 space-y-3 border-t border-gray-100 bg-white px-5 py-3">
                    <div class="flex items-center justify-between rounded-2xl p-3" id="cajaCambio">
                        <span class="font-semibold" id="lblCambio">Cambio</span><span class="text-right"><span id="cCambio" class="block text-3xl font-black tabular-nums"></span><span id="cCambioUsd" class="block text-xs font-semibold opacity-75"></span></span>
                    </div>
                    <button type="button" id="btnConfirmar" class="inline-flex w-full items-center justify-center gap-2 rounded-2xl bg-emerald-600 py-4 text-lg font-bold text-white hover:bg-emerald-700 disabled:opacity-40"><x-icono name="check" class="size-6" /> Confirmar venta <span class="text-xs opacity-75">(Enter)</span></button>
                </div>
            </div>
            <div id="pasoListo" class="hidden overflow-y-auto p-6 text-center">
                <div class="mx-auto flex size-16 items-center justify-center rounded-full bg-emerald-50 text-emerald-600"><x-icono name="check" class="size-9" /></div>
                <h2 class="mt-3 text-xl font-bold text-azul-950">Venta <span id="lNumero"></span></h2>
                <p class="text-gray-500"><span id="lTotal"></span></p>
                <p id="lUsd" class="mt-1 hidden text-sm font-semibold text-emerald-700"></p>
                <div id="lCambioCaja" class="mt-4 rounded-2xl bg-amber-50 py-4 text-amber-800"><p class="text-xs font-semibold uppercase tracking-widest">Entregue de cambio</p><p id="lCambio" class="text-5xl font-black tabular-nums"></p></div>
                <div class="mt-5 grid grid-cols-2 gap-2">
                    <button type="button" id="btnImprimir" class="btn btn-pri col-span-2"><x-icono name="printer" class="size-5" /> Imprimir voucher <span class="text-xs opacity-75">(F10)</span></button>
                    <button type="button" id="btnWhats" class="inline-flex items-center justify-center gap-2 rounded-xl bg-[#25D366] py-3 font-semibold text-white hover:bg-[#1ebe5b]"><x-icono name="message-circle" class="size-5" /> WhatsApp</button>
                    <button type="button" id="btnCorreo" class="btn btn-sec"><x-icono name="mail" class="size-5" /> Correo</button>
                    <button type="button" id="btnImagen" class="btn btn-sec col-span-2"><x-icono name="image-down" class="size-5" /> Descargar imagen HD</button>
                    <a id="btnFacturaA4" href="#" target="_blank" rel="noopener" class="btn btn-sec"><x-icono name="file-text" class="size-4" />Factura A4</a>
                    <a id="btnVer" href="#" class="btn btn-sec"><x-icono name="receipt-text" class="size-5" /> Ver</a>
                </div>
                <button type="button" id="btnNueva" class="mt-3 inline-flex w-full items-center justify-center gap-2 rounded-2xl bg-emerald-600 py-3.5 text-lg font-bold text-white hover:bg-emerald-700"><x-icono name="plus" class="size-5" /> Nueva venta <span class="text-xs opacity-75">(Esc)</span></button>
            </div>
        </div>
    </div>
    <iframe id="impresion" class="hidden" title="Impresión"></iframe>
    @include('pos._escaner')

    {{-- En celular: botón fijo para ir a cobrar --}}
    <div class="fixed inset-x-0 bottom-0 z-30 border-t border-gray-200 bg-white/95 p-3 backdrop-blur lg:hidden">
        <button type="button" onclick="document.getElementById('carritoCaja').scrollIntoView({behavior:'smooth'})" class="flex w-full items-center justify-between rounded-xl bg-azul-800 px-4 py-3 font-semibold text-white"><span><span id="mCant">0</span> artículos</span><span id="mTotal" class="text-lg font-black tabular-nums"></span></button>
    </div>
    <div class="h-20 lg:hidden"></div>

    @push('scripts')
    <script>
    (function () {
        const CFG = @json($cfg->paraJs());
        const PUEDE_PRECIO = @json(auth()->user()->tienePermiso('pos.precios')), PUEDE_DESCUENTO = @json(auth()->user()->tienePermiso('pos.descuentos'));
        let PRODUCTOS = @json($productos);           // memoria de productos ya vistos (rápidos + búsquedas)
        const RAPIDOS = PRODUCTOS.map(p => p.id);     // favoritos y lo más vendido: lo que se ve sin buscar
        const EJ = @json(\App\Support\Ejemplos::de($cfg->pais)), TOTAL_PRODUCTOS = @json($totalProductos), URL_BUSCAR = @json(route('pos.vender.buscar'));
        const guardarEnMemoria = lista => { lista.forEach(n => { const i = PRODUCTOS.findIndex(p => p.id === n.id); if (i >= 0) PRODUCTOS[i] = n; else PRODUCTOS.push(n); }); return lista; };
        async function buscarServidor(params) {
            const r = await fetch(URL_BUSCAR + '?' + new URLSearchParams(params), { headers: { Accept: 'application/json' } });
            if (!r.ok) throw new Error('busqueda');
            return guardarEnMemoria((await r.json()).productos || []);
        }
        const COLORES = @json($categorias->pluck('color', 'id'));
        const URL_VENTA = @json(route('pos.ventas.guardar')), URL_CLIENTES = @json(route('cartas.buscar'));
        const URL_PENDIENTES = @json(route('pos.pendientes.guardar'));
        const URL_SALDO = @json(route('pos.cuentas.saldo'));
        const PUEDE_CREDITO = @json(auth()->user()->tienePermiso('pos.credito'));
        const PUEDE_TASA = @json(auth()->user()->tienePermiso('pos.config')), URL_TASA = @json(route('pos.config.tasa'));
        const USD = CFG.usd; // null si la moneda local ya es el dólar
        const nfUsd = new Intl.NumberFormat('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        const dinUsd = n => (n < 0 ? '-' : '') + 'US$' + nfUsd.format(Math.abs(n));
        const ceil2 = n => Math.ceil(Math.round(n * 10000) / 100) / 100;
        let cuentaCliente = null; // saldo y crédito disponible del cliente elegido
        const PENDIENTE_PRE = {{ Illuminate\Support\Js::from($pendientePre) }};
        const token = document.querySelector('meta[name=csrf-token]').content;
        const $ = id => document.getElementById(id);
        $('btnLibre').hidden = !PUEDE_PRECIO; $('btnLibre').style.display = PUEDE_PRECIO ? '' : 'none';
        $('btnDesc').hidden = !PUEDE_DESCUENTO; $('btnDesc').style.display = PUEDE_DESCUENTO ? '' : 'none';

        const nf = new Intl.NumberFormat(CFG.locale, { minimumFractionDigits: CFG.decimales, maximumFractionDigits: CFG.decimales });
        const nfFracciones = new Intl.NumberFormat(CFG.locale, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        const din = n => (n < 0 ? '-' : '') + CFG.simbolo + (CFG.decimales === 0 && Math.abs(n - Math.round(n)) > 0.004 ? nfFracciones : nf).format(Math.abs(n));
        const r2 = n => Math.round((n + Number.EPSILON) * 100) / 100;
        const rd = n => { const f = Math.pow(10, CFG.decimales); return Math.round((n + Number.EPSILON) * f) / f; };
        const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
        const nfCant = n => Number.isInteger(+n) ? String(+n) : (+n).toFixed(2);
        const aviso = (titulo, icono = 'warning') => Swal.fire({ toast: true, position: 'top', icon: icono, title: titulo, showConfirmButton: false, timer: 1800 });

        const CLAVE_CARRITO = 'pos-venta-' + @json($cyberPos->id) + '-usuario-' + @json(auth()->id());
        const CLAVE_ULTIMA = CLAVE_CARRITO + '-ultima';
        // Cada cajero conserva su propio carrito.
        let venta = { lineas: [], descPct: 0, cliente: @json($clientePre), clienteNombre: '' };
        try { const g = JSON.parse(localStorage.getItem(CLAVE_CARRITO)); if (g && g.lineas && !venta.cliente) venta = Object.assign(venta, g); } catch (e) {}
        const guardarLocal = () => { try { localStorage.setItem(CLAVE_CARRITO, JSON.stringify(venta)); } catch (e) {} };

        const uuid = () => ([1e7]+-1e3+-4e3+-8e3+-1e11).replace(/[018]/g, c => (c ^ crypto.getRandomValues(new Uint8Array(1))[0] & 15 >> c / 4).toString(16));
        const datosCarrito = () => ({
            items: venta.lineas.map(l => ({ producto_id: l.id, descripcion: l.n, cantidad: l.cant, precio: l.precio, descuento: l.desc || 0 })),
            descuento_pct: venta.descPct,
            cliente_id: venta.cliente?.id ?? null,
            cliente_nombre: venta.cliente ? null : (venta.clienteNombre || null)
        });

        // ── Cálculo (igual que el servidor)
        function linea(l) {
            const bruto = r2(l.precio * l.cant);
            let desc = (l.desc || 0); desc += (bruto - desc) * venta.descPct / 100; desc = Math.max(0, Math.min(bruto, r2(desc)));
            const neto = bruto - desc, t = l.tasa;
            let total, imp;
            if (CFG.incluido) { total = rd(neto); imp = t > 0 ? r2(total - total / (1 + t / 100)) : 0; }
            else { total = rd(neto * (1 + t / 100)); imp = t > 0 ? r2(total - total / (1 + t / 100)) : 0; }
            return { bruto, desc, total, imp };
        }
        function totales() {
            let sub = 0, desc = 0, imp = 0, total = 0;
            venta.lineas.forEach(l => { const c = linea(l); sub += c.bruto; desc += c.desc; imp += c.imp; total += c.total; });
            return { sub: r2(sub), desc: r2(desc), imp: r2(imp), total: rd(total) };
        }
        const enCarrito = id => venta.lineas.filter(l => l.id === id).reduce((a, l) => a + l.cant, 0);

        // ── Productos
        let catActual = '';
        function insigniaStock(p) {
            if (p.s === null || p.s === undefined) return '';
            if (p.s <= 0) return '<span class="pos-insignia bg-red-50 text-red-700">Agotado</span>';
            if (p.min !== null && p.s <= p.min) return `<span class="pos-insignia bg-amber-50 text-amber-800">Quedan ${nfCant(p.s)}</span>`;
            return `<span class="pos-insignia bg-gray-100 text-gray-500">${nfCant(p.s)} ${esc(p.u)}</span>`;
        }
        // Sin buscar: solo los rápidos. Al escribir o elegir categoría se pregunta al servidor (hasta 60).
        let ultimaLista = null, temporizador = null, turno = 0;
        function pintarProductos() {
            const q = $('buscar').value.trim().replace(/^\d+(?:[.,]\d+)?\s*[*x]\s*/, '');
            if (!q && !catActual) { dibujar(RAPIDOS.map(id => PRODUCTOS.find(p => p.id === id)).filter(Boolean), ''); return; }
            clearTimeout(temporizador);
            $('gridEstado').textContent = 'Buscando…';
            temporizador = setTimeout(async () => {
                const mio = ++turno;
                try { const lista = await buscarServidor({ q, cat: catActual }); if (mio === turno) dibujar(lista, q); }
                catch (e) { if (mio === turno) $('gridEstado').textContent = 'No se pudo buscar. Revise la conexión.'; }
            }, q ? 220 : 0);
        }
        function dibujar(lista, q) {
            ultimaLista = lista;
            $('gridEstado').textContent = q || catActual
                ? (lista.length >= 60 ? 'Mostrando 60. Escriba más para afinar.' : lista.length + ' resultado(s).')
                : (TOTAL_PRODUCTOS > lista.length ? 'Favoritos y lo más vendido. Escriba o escanee para buscar entre ' + TOTAL_PRODUCTOS + ' productos.' : '');
            $('grid').innerHTML = lista.length ? lista.map(p => {
                const cant = enCarrito(p.id);
                return `<button type="button" data-id="${p.id}" class="jz-prod pos-prod ${p.s !== null && p.s <= 0 ? 'opacity-50' : ''}" style="--cat:${esc(COLORES[p.cat] || 'transparent')}">
                    <span class="pos-prod-cant ${cant ? '' : 'hidden'}" data-cant>${nfCant(cant)}</span>
                    ${p.foto ? `<img src="${esc(p.foto)}" alt="" loading="lazy" class="mb-2 h-20 w-full rounded-lg object-contain">` : ''}
                    <span class="line-clamp-2 pr-6 text-sm font-semibold leading-tight text-azul-950">${p.f ? '<span class="text-oro-500">' + window.jzIcono('star', 'size-4') + '</span> ' : ''}${esc(p.n)}</span>
                    <span class="mt-2 flex items-end justify-between gap-1"><span class="text-base font-bold tabular-nums text-azul-800">${din(p.p)}</span>${insigniaStock(p)}</span>
                </button>`;
            }).join('')
                : `<div class="col-span-full py-10 text-center text-gray-400">${TOTAL_PRODUCTOS ? 'Nada coincide con «' + esc(q) + '».' : 'Todavía no hay productos. <a class="font-semibold text-azul-800 underline" href="{{ route('pos.productos') }}">Agregar productos</a>'}</div>`;
        }
        // Actualiza solo los contadores de las tarjetas, sin volver a dibujar la cuadrícula.
        function actualizarCantidades() {
            document.querySelectorAll('#grid .jz-prod').forEach(b => {
                const c = enCarrito(+b.dataset.id), s = b.querySelector('[data-cant]');
                if (s) { s.textContent = nfCant(c); s.classList.toggle('hidden', !c); }
            });
        }
        $('grid').addEventListener('click', e => { const b = e.target.closest('.jz-prod'); if (b) agregar(PRODUCTOS.find(p => p.id === +b.dataset.id)); });
        $('cats').addEventListener('click', e => {
            const b = e.target.closest('.jz-cat'); if (!b) return; catActual = b.dataset.cat;
            document.querySelectorAll('.jz-cat').forEach(x => { const on = x === b; x.classList.toggle('bg-azul-800', on); x.classList.toggle('text-white', on); x.classList.toggle('bg-gray-100', !on); x.classList.toggle('text-gray-600', !on); });
            pintarProductos();
        });
        $('buscar').addEventListener('input', pintarProductos);
        $('buscar').addEventListener('keydown', async e => {
            if (e.key !== 'Enter') return; e.preventDefault();
            let q = $('buscar').value.trim(); if (!q) return;
            // Multiplicador: "3*código" o "3x código" agrega 3 unidades.
            let n = 1; const m = q.match(/^(\d+(?:[.,]\d+)?)\s*[*x]\s*(.+)$/i);
            if (m) { n = +m[1].replace(',', '.'); q = m[2].trim(); }
            if (!(n > 0)) return;
            // 1) código exacto (lector, cámara o escrito); 2) si la búsqueda dejó uno solo, ese.
            const p = await productoPorCodigo(q) || (ultimaLista && ultimaLista.length === 1 ? ultimaLista[0] : null);
            if (p) { if (agregar(p, null, n)) { $('buscar').value = ''; pintarProductos(); } }
            else if (!ultimaLista || !ultimaLista.length) aviso('No hay ningún producto con «' + q + '»');
        });
        async function productoPorCodigo(codigo) {
            const q = String(codigo).trim().toLowerCase();
            const enMemoria = PRODUCTOS.find(x => (x.c || '').toLowerCase() === q);
            if (enMemoria) return enMemoria;
            try { return (await buscarServidor({ codigo: String(codigo).trim() }))[0] || null; } catch (e) { return null; }
        }

        // ── Lector de códigos: pistola (en cualquier parte de la caja) y cámara.
        // Un pitido corto si entró y uno grave si no: el cajero no tiene que mirar la pantalla.
        let audio = null;
        function pitido(bien) {
            try {
                audio ??= new (window.AudioContext || window.webkitAudioContext)();
                const o = audio.createOscillator(), g = audio.createGain(), t = audio.currentTime, d = bien ? 0.08 : 0.28;
                o.frequency.value = bien ? 1320 : 220; g.gain.setValueAtTime(0.12, t); g.gain.exponentialRampToValueAtTime(0.0001, t + d);
                o.connect(g); g.connect(audio.destination); o.start(t); o.stop(t + d);
            } catch (e) { /* sin sonido en este equipo */ }
        }
        async function porCodigo(codigo, n = 1) {
            const p = await productoPorCodigo(codigo);
            if (!p) { pitido(false); aviso("No hay ningún producto con el SKU " + codigo); return false; }
            if (agregar(p, null, n)) { actualizarCantidades(); pitido(true); aviso(p.n, 'success'); } else pitido(false);
            return true;
        }
        if (window.jzEscaner) {
            // En el buscador ya funciona con Enter (y con 3*código); con el cobro abierto no se agregan productos.
            jzEscaner.pistola(c => porCodigo(c), { ignorar: t => t?.id === 'buscar' || !$('modalCobro').classList.contains('hidden') });
            $('btnCamara').addEventListener('click', () => jzEscaner.camara(c => { porCodigo(c); }, { continuo: true }));
        } else { $('btnCamara').hidden = true; }

        function agregar(p, extra, n = 1) {
            if (p.s !== null && p.s !== undefined) {
                if (enCarrito(p.id) + n > p.s) { aviso(p.s <= 0 ? 'Producto agotado' : 'Solo quedan ' + nfCant(p.s)); return false; }
            }
            if (p.v) aviso('«' + p.n + '» venció el ' + p.v + '. Revíselo antes de venderlo.');
            const igual = venta.lineas.find(l => l.id && l.id === p.id && !l.manual && !l.desc);
            if (igual && !extra) { igual.cant = r2(igual.cant + n); abierta = venta.lineas.indexOf(igual); pintarCarrito(); }
            else { venta.lineas.push(Object.assign({ id: p.id, n: p.n, precio: p.p, cant: n, desc: 0, tasa: p.tasa, u: p.u }, extra || {})); pintarCarrito(true); }
            return true;
        }
        async function articuloLibre() {
            if (!PUEDE_PRECIO) return;
            // Campos a lo ancho (se ve bien en celular) y con ejemplos del país del negocio.
            const r = await Swal.fire({ title: 'Otro artículo o servicio', width: 'min(32rem, 94vw)', customClass: { title: '!text-xl !pt-5', htmlContainer: '!mx-3 !mt-3' }, html:
                '<div class="grid gap-3 text-left">' +
                '<label class="label-campo">¿Qué es?<input id="lDesc" class="campo mt-1.5 w-full" placeholder="Ej: ' + esc(EJ.servicio) + '" maxlength="150" autocomplete="off"></label>' +
                '<div class="grid grid-cols-2 gap-3"><label class="label-campo">Precio unitario<input id="lPrecio" type="number" min="0" step="any" inputmode="decimal" class="campo mt-1.5 w-full" placeholder="Ej: ' + esc(EJ.precio) + '"></label>' +
                '<label class="label-campo">Cantidad<input id="lCant" type="number" min="1" step="any" inputmode="decimal" value="1" class="campo mt-1.5 w-full"></label></div>' +
                '<p class="text-xs text-gray-500">Para cobrar algo que no está en la lista de productos (no descuenta inventario).</p></div>',
                showCancelButton: true, confirmButtonText: 'Agregar', cancelButtonText: 'Cancelar', confirmButtonColor: '#0B3C74', focusConfirm: false,
                didOpen: () => document.getElementById('lDesc').focus(),
                preConfirm: () => { const d = document.getElementById('lDesc').value.trim(), p = +document.getElementById('lPrecio').value, c = +document.getElementById('lCant').value || 1;
                    if (!d || !(p >= 0) || document.getElementById('lPrecio').value === '') { Swal.showValidationMessage('Escriba la descripción y el precio'); return false; } return { d, p, c }; } });
            if (r.isConfirmed) agregar({ id: null, n: r.value.d, p: r.value.p, tasa: CFG.tasa, u: '' }, { cant: r.value.c });
        }
        $('btnLibre').addEventListener('click', articuloLibre);

        // ── Carrito
        let abierta = -1;
        // Precio por mayor: se aplica solo al llegar a la cantidad (y se quita si bajan), salvo que hayan cambiado el precio a mano.
        function precioMayor() {
            venta.lineas.forEach(l => {
                if (!l.id || l.manual) return;
                // Tras recargar, un producto buscado ya no está en memoria: la línea recuerda sus precios.
                const p = PRODUCTOS.find(x => x.id === l.id) || (l.base ? { id: l.id, ...l.base } : null);
                if (!p) return;
                if (l.base === undefined && Math.abs(l.precio - p.p) > 0.004 && l.precio !== p.pm) { l.manual = true; return; } // precio puesto a mano antes de esta versión
                l.base = { p: p.p, pm: p.pm ?? null, md: p.md ?? null };
                { l.mayor = !!(p.pm !== null && p.pm !== undefined && p.md && enCarrito(p.id) >= p.md); l.precio = l.mayor ? p.pm : p.p; }
            });
        }
        function pintarCarrito(nuevo) {
            precioMayor();
            if (nuevo) abierta = venta.lineas.length - 1;
            const ul = $('lineas');
            if (!venta.lineas.length) { ul.innerHTML = '<li class="flex h-full flex-col items-center justify-center py-10 text-gray-300"><x-icono name="shopping-cart" class="size-12" /><p class="mt-2 text-sm text-gray-400">Toque un producto o escanee un código</p></li>'; }
            else ul.innerHTML = venta.lineas.map((l, i) => { const c = linea(l); return `
                <li class="px-3 py-2.5 ${i === abierta ? 'bg-azul-800/5' : ''}" data-i="${i}">
                    <div class="flex items-start gap-2">
                        <button type="button" data-acc="abrir" class="min-w-0 flex-1 text-left"><span class="block truncate text-sm font-semibold text-azul-950">${esc(l.n)}</span>
                            <span class="text-xs tabular-nums text-gray-500">${nfCant(l.cant)} × ${din(l.precio)}${l.desc ? ' − ' + din(l.desc) : ''}${l.mayor ? ' · <b class="text-emerald-700">por mayor</b>' : ''}</span></button>
                        <div class="flex shrink-0 items-center gap-1">
                            <button type="button" data-acc="menos" class="size-8 rounded-lg bg-gray-100 font-bold text-gray-600 hover:bg-gray-200" aria-label="Una unidad menos">−</button>
                            <span class="w-8 text-center text-sm font-bold tabular-nums">${nfCant(l.cant)}</span>
                            <button type="button" data-acc="mas" class="size-8 rounded-lg bg-gray-100 font-bold text-gray-600 hover:bg-gray-200" aria-label="Una unidad más">+</button>
                        </div>
                        <span class="w-24 text-right text-sm font-bold tabular-nums text-azul-950">${din(c.total)}</span>
                    </div>
                    ${i === abierta ? `<div class="mt-2 grid grid-cols-[1fr_1fr_1fr_auto] gap-2 text-[11px] text-gray-500">
                        <label>Cantidad<input data-campo="cant" type="number" min="0.01" step="any" value="${l.cant}" class="campo min-h-0 px-2 py-1.5"></label>
                        <label>Precio<input data-campo="precio" ${PUEDE_PRECIO ? '' : 'disabled'} type="number" min="0" step="any" value="${l.precio}" class="campo min-h-0 px-2 py-1.5"></label>
                        <label>Descuento<input data-campo="desc" ${PUEDE_DESCUENTO ? '' : 'disabled'} type="number" min="0" step="any" value="${l.desc || ''}" class="campo min-h-0 px-2 py-1.5"></label>
                        <button type="button" data-acc="quitar" class="flex size-9 items-center justify-center self-end rounded-lg text-red-500 hover:bg-red-50" title="Quitar (Supr)"><x-icono name="trash-2" class="size-4" /></button>
                    </div>` : ''}
                </li>`; }).join('');
            const t = totales(), unidades = venta.lineas.reduce((a, l) => a + l.cant, 0);
            $('tSub').textContent = din(t.sub); $('tDesc').textContent = t.desc ? '−' + din(t.desc) : din(0); $('tImp').textContent = din(t.imp); $('tTotal').textContent = din(t.total);
            $('tItems').textContent = nfCant(unidades) + (unidades === 1 ? ' artículo' : ' artículos');
            $('descPct').textContent = venta.descPct ? '(' + r2(venta.descPct) + ' %)' : '';
            $('btnCobrar').disabled = !venta.lineas.length;
            $('btnEspera').disabled = $('btnCotizar').disabled = !venta.lineas.length;
            $('mCant').textContent = nfCant(unidades); $('mTotal').textContent = din(t.total);
            const cl = $('cliente'); if (venta.cliente) { cl.value = venta.cliente.texto; cl.readOnly = true; $('quitarCliente').classList.remove('hidden'); } else { cl.readOnly = false; $('quitarCliente').classList.add('hidden'); if (document.activeElement !== cl) cl.value = venta.clienteNombre || ''; }
            pintarCuentaCliente();
            const sel = ul.querySelector(`[data-i="${abierta}"]`); if (sel) sel.scrollIntoView({ block: 'nearest' });
            lucide.createIcons(); guardarLocal(); actualizarCantidades();
        }
        function cambiarCantidad(i, delta) {
            const l = venta.lineas[i]; if (!l) return;
            if (delta > 0) { const p = PRODUCTOS.find(x => x.id === l.id); if (p && p.s !== null && enCarrito(p.id) + delta > p.s) { aviso('Solo quedan ' + nfCant(p.s)); return; } }
            l.cant = r2(l.cant + delta);
            if (l.cant <= 0) { venta.lineas.splice(i, 1); abierta = Math.min(abierta, venta.lineas.length - 1); }
            pintarCarrito();
        }
        $('lineas').addEventListener('click', e => {
            const li = e.target.closest('[data-i]'), b = e.target.closest('[data-acc]'); if (!li || !b) return;
            const i = +li.dataset.i;
            ({ abrir: () => { abierta = abierta === i ? -1 : i; pintarCarrito(); },
               mas: () => { abierta = i; cambiarCantidad(i, 1); },
               menos: () => { abierta = i; cambiarCantidad(i, -1); },
               quitar: () => { venta.lineas.splice(i, 1); abierta = -1; pintarCarrito(); } })[b.dataset.acc]();
        });
        $('lineas').addEventListener('change', e => {
            const inp = e.target.closest('[data-campo]'), li = e.target.closest('[data-i]'); if (!inp || !li) return;
            const l = venta.lineas[+li.dataset.i], v = Math.max(0, +inp.value || 0);
            if (inp.dataset.campo === 'cant') { if (v <= 0) venta.lineas.splice(+li.dataset.i, 1); else l.cant = r2(v); }
            else { l[inp.dataset.campo] = r2(v); if (inp.dataset.campo === 'desc') l.descG = 0; if (inp.dataset.campo === 'precio') { l.manual = true; l.mayor = false; } }
            pintarCarrito();
        });
        async function guardarPendiente(tipo) {
            if (!venta.lineas.length) return;
            const esCotizacion = tipo === 'cotizacion';
            const opcion = await Swal.fire({
                title: esCotizacion ? 'Guardar cotización' : 'Poner venta en espera',
                input: 'text', inputLabel: 'Nombre o referencia', inputValue: venta.pendienteNombre || '',
                inputAttributes: { maxlength: 100 }, showCancelButton: true,
                confirmButtonText: 'Guardar', cancelButtonText: 'Cancelar',
                showLoaderOnConfirm: true,
                allowOutsideClick: () => !Swal.isLoading(),
                allowEscapeKey: () => !Swal.isLoading(),
                inputValidator: value => value.trim() ? undefined : 'Escriba un nombre o referencia.',
                preConfirm: async value => {
                    const id = venta.pendienteId || (venta.pendienteIntento ||= uuid());
                    guardarLocal();
                    try {
                        const r = await fetch(URL_PENDIENTES, {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token },
                            body: JSON.stringify({ ...datosCarrito(), id, tipo, nombre: value.trim() })
                        });
                        const j = await r.json().catch(() => ({}));
                        if (!r.ok || !j.ok) throw new Error(Object.values(j.errors || {})[0]?.[0] || j.message || 'Intente guardar nuevamente.');
                        return true;
                    } catch (e) {
                        Swal.showValidationMessage('No se pudo guardar. ' + e.message);
                        return false;
                    }
                }
            });
            if (!opcion.isConfirmed) return;
            nuevaVenta();
            await Swal.fire({
                icon: 'success', title: esCotizacion ? 'Cotización guardada' : 'Venta en espera',
                text: esCotizacion ? 'Puede descargar el PDF desde Pendientes.' : 'Puede retomarla desde Pendientes.'
            });
        }

        $('btnEspera').addEventListener('click', () => guardarPendiente('espera'));
        $('btnCotizar').addEventListener('click', () => guardarPendiente('cotizacion'));

        async function retomarPendiente() {
            if (!PENDIENTE_PRE) return;
            const url = new URL(location.href);
            url.searchParams.delete('pendiente');
            history.replaceState(null, '', url);
            if (venta.pendienteId === PENDIENTE_PRE.id && venta.lineas.length) return;
            if (venta.lineas.length) {
                await Swal.fire({ icon: 'info', title: 'Hay una venta en el carrito', text: 'Póngala en espera o finalice el cobro antes de retomar otro pendiente.' });
                return;
            }
            const { carrito, id, nombre, cliente } = PENDIENTE_PRE;
            venta = {
                pendienteId: id, pendienteNombre: nombre, cliente, clienteNombre: carrito.cliente_nombre || '',
                descPct: PUEDE_DESCUENTO ? Number(carrito.descuento_pct || 0) : 0,
                lineas: carrito.items.map(item => {
                    const p = PRODUCTOS.find(producto => producto.id === Number(item.producto_id));
                    return {
                        id: p?.id ?? (item.producto_id ? Number(item.producto_id) : null),
                        n: p?.n ?? item.descripcion, cant: Number(item.cantidad),
                        precio: !PUEDE_PRECIO && p ? p.p : Number(item.precio),
                        manual: !!(PUEDE_PRECIO && p && Math.abs(Number(item.precio) - p.p) > 0.004 && Number(item.precio) !== p.pm),
                        desc: PUEDE_DESCUENTO ? Number(item.descuento || 0) : 0,
                        tasa: p?.tasa ?? CFG.tasa, u: p?.u ?? ''
                    };
                })
            };
            pintarCarrito();
        }

        $('btnVaciar').addEventListener('click', async () => { if (!venta.lineas.length) return; const r = await Swal.fire({ title: '¿Vaciar la venta?', icon: 'question', showCancelButton: true, confirmButtonText: 'Vaciar', cancelButtonText: 'No', confirmButtonColor: '#c0392b' }); if (r.isConfirmed) nuevaVenta(); });
        async function descuentoGeneral() {
            if (!PUEDE_DESCUENTO || !venta.lineas.length) return;
            // En porcentaje o en dinero. En dinero se rebaja del precio de los artículos, en proporción a lo que vale cada uno.
            const neto = l => Math.max(0, r2(r2(l.precio * l.cant) - (l.desc || 0) + (l.descG || 0))), antes = r2(venta.lineas.reduce((a, l) => a + neto(l), 0));
            const yaMonto = r2(venta.lineas.reduce((a, l) => a + (l.descG || 0), 0));
            const r = await Swal.fire({ title: 'Descuento a toda la venta', html: '<div class="grid grid-cols-2 gap-3 text-left"><label class="label-campo">Porcentaje (%)<input id="dPct" type="number" min="0" max="100" step="any" inputmode="decimal" class="campo mt-1.5 w-full" value="' + (venta.descPct ? r2(venta.descPct) : '') + '"></label><label class="label-campo">O en dinero (' + esc(CFG.simbolo) + ')<input id="dMonto" type="number" min="0" step="any" inputmode="decimal" class="campo mt-1.5 w-full" value="' + (yaMonto || '') + '"></label></div>',
                showCancelButton: true, confirmButtonText: 'Aplicar', cancelButtonText: 'Cancelar', confirmButtonColor: '#0B3C74', focusConfirm: false,
                didOpen: () => { const a = document.getElementById('dPct'), b = document.getElementById('dMonto'); a.focus(); a.select(); a.oninput = () => { b.value = ''; }; b.oninput = () => { a.value = ''; }; [a, b].forEach(i => { i.onkeydown = e => { if (e.key === 'Enter') Swal.clickConfirm(); }; }); },
                preConfirm: () => { const m = +document.getElementById('dMonto').value || 0, x = +document.getElementById('dPct').value || 0;
                    if (m > antes + 0.004) { Swal.showValidationMessage('El descuento no puede pasar de ' + din(antes)); return false; } return { m: rd(m), pct: m > 0 ? 0 : Math.max(0, Math.min(100, x)) }; } });
            if (!r.isConfirmed) return;
            const paso = CFG.decimales ? 0.01 : 1, partes = venta.lineas.map(l => Math.floor(r.value.m * neto(l) / antes / paso + 1e-9) * paso);
            let resto = r2(r.value.m - partes.reduce((a, x) => a + x, 0));
            venta.lineas.forEach((l, i) => { // los centavos que sobran van a las primeras líneas donde quepan: la suma es exacta
                const cabe = r2(neto(l) - partes[i]), extra = r2(Math.min(resto, Math.max(0, cabe)));
                const g = r2(partes[i] + extra); resto = r2(resto - extra); l.desc = r2((l.desc || 0) - (l.descG || 0) + g); l.descG = g;
            });
            venta.descPct = r.value.pct; pintarCarrito();
        }
        $('btnDesc').addEventListener('click', descuentoGeneral);

        // ── Cliente
        function pintarCuentaCliente() {
            const p = $('clienteAyuda');
            p.className = 'pos-cliente-ayuda mt-1 text-xs text-gray-500';
            if (!venta.cliente) { p.textContent = 'Sin seleccionar: Cliente general'; return; }
            const c = cuentaCliente && cuentaCliente.id === venta.cliente.id ? cuentaCliente.cuenta : null;
            if (!c) { p.textContent = CFG.credito && PUEDE_CREDITO ? 'Sin deudas. Puede comprar a crédito.' : 'Cliente registrado.'; return; }
            if (!c.activo) { p.textContent = 'Crédito suspendido para este cliente.'; p.classList.add('text-amber-700'); return; }
            if (c.saldo > 0) { p.textContent = 'Debe ' + c.saldo_txt + ' · disponible ' + c.disponible_txt; p.classList.add('font-semibold', 'text-red-700'); }
            else if (c.saldo < 0) { p.textContent = 'Saldo a favor ' + c.saldo_txt; p.classList.add('font-semibold', 'text-emerald-700'); }
            else p.textContent = 'Al día · disponible ' + c.disponible_txt;
        }
        async function cargarCuentaCliente() {
            if (!venta.cliente || !(CFG.credito || PUEDE_CREDITO)) { cuentaCliente = null; pintarCuentaCliente(); return; }
            const id = venta.cliente.id;
            try {
                const r = await fetch(URL_SALDO + '?cliente_id=' + id, { headers: { Accept: 'application/json' } });
                if (!r.ok) return;
                const j = await r.json();
                cuentaCliente = { id, cuenta: j.cuenta, limiteNuevo: j.limite_nuevo };
                pintarCuentaCliente();
            } catch (e) { /* sin conexión: se valida igual al cobrar */ }
        }
        let tBusca = null;
        $('cliente').addEventListener('input', e => {
            venta.clienteNombre = e.target.value; guardarLocal();
            clearTimeout(tBusca); const q = e.target.value.trim(); if (q.length < 2) { $('clientesRes').classList.add('hidden'); return; }
            tBusca = setTimeout(async () => {
                const r = await fetch(URL_CLIENTES + '?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' } }); const lista = await r.json().catch(() => []);
                $('clientesRes').innerHTML = (lista.length ? lista.map(c => `<button type="button" data-id="${c.id}" class="block w-full px-3 py-2 text-left text-sm hover:bg-gray-50">${esc(c.texto)}</button>`).join('') : '') +
                    `<div class="border-t px-3 py-2 text-[11px] text-gray-400">O deje el nombre escrito: sale así en el comprobante.</div>`;
                $('clientesRes').classList.remove('hidden');
            }, 250);
        });
        $('clientesRes').addEventListener('click', e => { const b = e.target.closest('[data-id]'); if (!b) return; venta.cliente = { id: +b.dataset.id, texto: b.textContent }; venta.clienteNombre = ''; $('clientesRes').classList.add('hidden'); cuentaCliente = null; pintarCarrito(); cargarCuentaCliente(); $('buscar').focus(); });
        $('quitarCliente').addEventListener('click', () => { venta.cliente = null; venta.clienteNombre = ''; cuentaCliente = null; $('cliente').value = ''; pintarCarrito(); });
        document.addEventListener('click', e => { if (!e.target.closest('#clientesRes') && e.target.id !== 'cliente') $('clientesRes').classList.add('hidden'); });

        $('btnClienteNuevo')?.addEventListener('click', async () => {
            const DOCS = @json(\App\Support\Pais::de($cyberPos->pais ?: 'CR')['documentos']), escrito = venta.cliente ? '' : (venta.clienteNombre || '').trim(), corte = escrito.indexOf(' ');
            const r = await Swal.fire({ title: 'Nuevo cliente', width: 'min(34rem, 94vw)', showCancelButton: true, confirmButtonText: 'Guardar y usar', cancelButtonText: 'Cancelar', confirmButtonColor: '#0B3C74', focusConfirm: false, showLoaderOnConfirm: true,
                html: '<div class="grid gap-3 text-left sm:grid-cols-2"><label class="label-campo">Nombre *<input id="qNom" class="campo mt-1.5" maxlength="150" autocomplete="off"></label><label class="label-campo">Apellido<input id="qApe" class="campo mt-1.5" maxlength="80" autocomplete="off"></label><label class="label-campo">Documento<select id="qTipo" class="campo mt-1.5">' + Object.entries(DOCS).map(([k, t]) => '<option value="' + esc(k) + '">' + esc(t) + '</option>').join('') + '</select></label><label class="label-campo">Número<input id="qNum" class="campo mt-1.5" maxlength="30" autocomplete="off"></label><label class="label-campo sm:col-span-2">Teléfono<input id="qTel" type="tel" class="campo mt-1.5" maxlength="30" autocomplete="off"></label></div>',
                didOpen: () => { $('qNom').value = corte > 0 ? escrito.slice(0, corte) : escrito; $('qApe').value = corte > 0 ? escrito.slice(corte + 1) : ''; $('qNom').focus(); },
                preConfirm: async () => {
                    if (!$('qNom').value.trim()) { Swal.showValidationMessage('Escriba el nombre del cliente.'); return false; }
                    try {
                        const x = await fetch(@json(route('pos.vender.cliente')), { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token }, body: JSON.stringify({ primer_nombre: $('qNom').value, primer_apellido: $('qApe').value, tipo_documento: $('qTipo').value, numero_documento: $('qNum').value.trim(), telefono: $('qTel').value }) });
                        const j = await x.json().catch(() => ({}));
                        if (!x.ok) { Swal.showValidationMessage((j.errors && Object.values(j.errors)[0][0]) || j.message || 'No se pudo guardar.'); return false; }
                        return j;
                    } catch (e) { Swal.showValidationMessage('No hay conexión. Intente de nuevo.'); return false; }
                } });
            if (!r.isConfirmed) return;
            venta.cliente = r.value.cliente; venta.clienteNombre = ''; cuentaCliente = null; pintarCarrito(); cargarCuentaCliente(); aviso(r.value.mensaje, 'success'); $('buscar').focus();
        });
        // Sin internet el carrito no se pierde (queda en este equipo); solo se avisa.
        const red = () => { const no = !navigator.onLine; $('posSinRed').classList.toggle('hidden', !no); $('posSinRed').classList.toggle('flex', no); };
        addEventListener('online', red); addEventListener('offline', red); red();

        // ── Cobro
        let pagos = [], metodo = 'efectivo', ultima = null;
        try { ultima = JSON.parse(localStorage.getItem(CLAVE_ULTIMA)); } catch (e) {}
        // Crédito aparece solo con un cliente registrado, si está activo y el cajero tiene permiso.
        const metodosCobro = () => CFG.metodos.slice(0, 1).concat(USD ? [{ clave: 'dolares', nombre: 'Dólares US$' }] : [], CFG.metodos.slice(1), CFG.credito && PUEDE_CREDITO && venta.cliente && !(cuentaCliente?.cuenta && !cuentaCliente.cuenta.activo) ? [{ clave: 'credito', nombre: 'Crédito (fiado)' }] : []);
        const nombreMetodo = k => (metodosCobro().find(m => m.clave === k) || { nombre: k === 'credito' ? 'Crédito' : k }).nombre;
        const efectivoLike = m => m === 'efectivo' || m === 'dolares';
        // Lo que vale en moneda local lo escrito en el monto (en dólares se convierte con la tasa).
        const montoLocal = () => { const m = +$('monto').value || 0; return metodo === 'dolares' ? (USD?.tasa ? r2(m * USD.tasa) : 0) : m; };
        async function pedirTasa() {
            if (!USD) return false;
            if (!PUEDE_TASA) { Swal.fire({ icon: 'info', title: 'Falta el tipo de cambio', text: 'Pida a quien administra el punto de venta que ponga la tasa del dólar.', confirmButtonColor: '#0B3C74' }); return false; }
            const r = await Swal.fire({ title: 'Tipo de cambio del dólar', text: 'Cuánto vale US$1 en ' + CFG.simbolo + ' (compra).', input: 'number', inputValue: USD.tasa || '', inputAttributes: { min: '0.0001', step: '0.0001', inputmode: 'decimal' },
                showCancelButton: true, confirmButtonText: 'Guardar', cancelButtonText: 'Cancelar', confirmButtonColor: '#059669', showLoaderOnConfirm: true,
                preConfirm: async v => {
                    if (!(+v > 0)) { Swal.showValidationMessage('Escriba la tasa (mayor que cero).'); return false; }
                    const x = await fetch(URL_TASA, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token }, body: JSON.stringify({ tasa_usd: +v }) });
                    const j = await x.json().catch(() => ({})); if (!x.ok) { Swal.showValidationMessage(j.message || 'No se pudo guardar.'); return false; } return j;
                } });
            if (!r.isConfirmed) return false;
            USD.tasa = r.value.tasa; $('lblTasa').textContent = 'US$1 = ' + r.value.texto;
            if (!$('modalCobro').classList.contains('hidden')) pintarCobro(true);
            return true;
        }
        $('btnTasa')?.addEventListener('click', pedirTasa);
        function creditoDisponible() {
            const c = cuentaCliente?.cuenta;
            if (c) return c.disponible;              // null = sin límite
            return cuentaCliente ? cuentaCliente.limiteNuevo : null;
        }
        function abrirCobro() {
            if (!venta.lineas.length || $('btnCobrar').disabled) return;
            pagos = []; metodo = 'efectivo'; $('pasoPago').classList.remove('hidden'); $('pasoListo').classList.add('hidden');
            $('modalCobro').classList.remove('hidden'); $('notas').value = '';
            pintarCobro(true); $('monto').focus(); $('monto').select();
        }
        function falta() { return r2(totales().total - pagos.reduce((a, p) => a + p.monto, 0)); }
        function pintarCobro(reiniciar) {
            const t = totales().total, f = falta();
            $('cTotal').textContent = din(t);
            $('cTotalUsd').textContent = USD?.tasa ? '≈ ' + dinUsd(t / USD.tasa) + ' · T.C. ' + din(USD.tasa) : '';
            const enUsd = metodo === 'dolares';
            $('simMonto').textContent = enUsd ? 'US$' : CFG.simbolo; $('simMonto').classList.toggle('text-emerald-600', enUsd);
            $('monto').step = enUsd ? '0.01' : (CFG.decimales ? '0.01' : '1'); $('monto').classList.toggle('pl-20', enUsd); $('monto').classList.toggle('pl-14', !enUsd);
            $('metodos').innerHTML = metodosCobro().map(m => `<button type="button" data-m="${m.clave}" class="rounded-xl border-2 py-3 text-sm font-semibold ${m.clave === metodo ? 'border-azul-800 bg-azul-800/5 text-azul-800' : 'border-gray-200 text-gray-600'}">${esc(m.nombre)}</button>`).join('');
            if (reiniciar) {
                let sugerido = f > 0 ? f : 0;
                if (metodo === 'credito') { const d = creditoDisponible(); if (d !== null && d !== undefined) sugerido = Math.min(sugerido, Math.max(0, d)); }
                if (enUsd) sugerido = USD?.tasa ? ceil2(sugerido / USD.tasa) : 0;
                $('monto').value = sugerido > 0 ? sugerido : '';
            }
            const disp = creditoDisponible();
            $('lblMonto').textContent = metodo === 'efectivo' ? 'Efectivo que entrega el cliente'
                : enUsd ? (USD?.tasa ? 'Dólares que entrega el cliente (US$) · T.C. ' + din(USD.tasa) : 'Falta poner el tipo de cambio del dólar')
                : metodo === 'credito' ? 'Monto a crédito' + (disp !== null && disp !== undefined ? ' · disponible ' + din(disp) : ' · sin límite')
                : 'Monto con ' + nombreMetodo(metodo);
            $('referencia').classList.toggle('hidden', efectivoLike(metodo) || metodo === 'credito');
            // Botones de billetes: el exacto y los billetes que alcanzan.
            const fu = enUsd && USD?.tasa ? ceil2(f / USD.tasa) : 0;
            const bs = metodo === 'efectivo' && f > 0 ? [f].concat(CFG.billetes.filter(b => b >= 1).map(b => Math.ceil(f / b) * b).filter((v, i, a) => v > f && a.indexOf(v) === i).sort((a, b) => a - b).slice(0, 5))
                : enUsd && fu > 0 ? [fu].concat([1, 5, 10, 20, 50, 100].map(b => Math.ceil(fu / b) * b).filter((v, i, a) => v > fu && a.indexOf(v) === i).sort((a, b) => a - b).slice(0, 5)) : [];
            $('billetes').innerHTML = bs.map((b, i) => `<button type="button" data-b="${b}" class="rounded-lg px-3 py-2 text-sm font-semibold tabular-nums ${i === 0 ? (enUsd ? 'bg-emerald-600 text-white' : 'bg-azul-800 text-white') : 'bg-gray-100 text-gray-700 hover:bg-gray-200'}">${i === 0 ? 'Exacto ' : ''}${enUsd ? dinUsd(b) : din(b)}</button>`).join('');
            if (enUsd && !USD?.tasa) $('billetes').innerHTML = `<button type="button" data-tasa class="rounded-lg bg-emerald-600 px-3 py-2 text-sm font-semibold text-white">Poner el tipo de cambio</button>`;
            $('pagosLista').innerHTML = pagos.map((p, i) => `<li class="flex items-center justify-between rounded-lg bg-gray-50 px-3 py-2 text-sm"><span>${esc(nombreMetodo(p.metodo))}${p.usd ? ' · ' + dinUsd(p.usd) : ''}${p.referencia ? ' · ' + esc(p.referencia) : ''}</span><span class="flex items-center gap-2 font-semibold tabular-nums">${din(p.monto)}<button type="button" data-quitar="${i}" class="text-gray-400 hover:text-red-600" aria-label="Quitar pago">✕</button></span></li>`).join('');
            calcularCambio();
        }
        function calcularCambio() {
            const f = falta(), m = montoLocal(), resto = r2(f - m);
            const enUsd = metodo === 'dolares';
            $('usdEquiv').classList.toggle('hidden', !enUsd || !USD?.tasa);
            if (enUsd && USD?.tasa) $('usdEquiv').textContent = '= ' + din(m) + (resto > 0.004 ? ' · el resto (' + din(resto) + ') en ' + CFG.simbolo + ' u otro método' : '');
            $('cCambioUsd').textContent = '';
            const caja = $('cajaCambio');
            if (resto > 0.004) { $('lblCambio').textContent = 'Falta'; $('cCambio').textContent = din(resto); caja.className = 'flex items-center justify-between rounded-2xl bg-red-50 p-3 text-red-700'; }
            else {
                $('lblCambio').textContent = efectivoLike(metodo) ? (enUsd ? 'Cambio en ' + CFG.simbolo : 'Cambio') : 'Completo';
                $('cCambio').textContent = din(efectivoLike(metodo) ? -resto : 0);
                if (enUsd && -resto > 0.004) $('cCambioUsd').textContent = '≈ ' + dinUsd(-resto / USD.tasa) + ' · se entrega en moneda local';
                caja.className = 'flex items-center justify-between rounded-2xl bg-emerald-50 p-3 text-emerald-700';
            }
            const disp = metodo === 'credito' ? creditoDisponible() : null;
            $('btnConfirmar').disabled = resto > 0.004 || (!efectivoLike(metodo) && m > f + 0.004) || (disp !== null && disp !== undefined && m > disp + 0.004) || (enUsd && !USD?.tasa && m > 0);
        }
        $('metodos').addEventListener('click', async e => { const b = e.target.closest('[data-m]'); if (!b) return; metodo = b.dataset.m; if (metodo === 'dolares' && !USD?.tasa) await pedirTasa(); pintarCobro(true); $('monto').focus(); $('monto').select(); });
        // El pago que está en pantalla, listo para enviarlo (en dólares lleva «usd»; el servidor vuelve a convertir).
        const pagoActual = () => { const m = +$('monto').value || 0; if (m <= 0) return null;
            return metodo === 'dolares' ? { metodo, usd: r2(m), monto: r2(m * (USD?.tasa || 0)), referencia: null } : { metodo, monto: r2(m), referencia: $('referencia').value.trim() || null }; };
        $('billetes').addEventListener('click', e => { if (e.target.closest('[data-tasa]')) { pedirTasa(); return; } const b = e.target.closest('[data-b]'); if (!b) return; $('monto').value = b.dataset.b; calcularCambio(); });
        $('monto').addEventListener('input', calcularCambio);
        $('btnAgregarPago').addEventListener('click', () => {
            const p = pagoActual(); if (!p) return;
            if (!efectivoLike(metodo)) p.monto = Math.min(p.monto, falta());
            if (metodo === 'dolares' && !USD?.tasa) return;
            pagos.push(p); $('referencia').value = '';
            metodo = metodosCobro().find(x => x.clave !== metodo && !pagos.some(p => p.metodo === x.clave))?.clave || 'efectivo'; pintarCobro(true);
        });
        $('pagosLista').addEventListener('click', e => { const b = e.target.closest('[data-quitar]'); if (b) { pagos.splice(+b.dataset.quitar, 1); pintarCobro(true); } });
        document.querySelectorAll('[data-cerrar]').forEach(b => b.addEventListener('click', () => $('modalCobro').classList.add('hidden')));

        $('btnConfirmar').addEventListener('click', async () => {
            const btn = $('btnConfirmar'); if (btn.disabled) return; btn.disabled = true;
            const todos = pagos.slice(); const actual = pagoActual();
            if (actual) todos.push(actual);
            if (!venta.clave_operacion) {
                venta.clave_operacion = uuid();
                guardarLocal();
            }
            const cuerpo = {
                ...datosCarrito(), clave_operacion: venta.clave_operacion,
                pendiente_id: venta.pendienteId || null, pagos: todos, notas: $('notas').value || null
            };
            try {
                const r = await fetch(URL_VENTA, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest' }, body: JSON.stringify(cuerpo) });
                const j = await r.json().catch(() => ({}));
                if (!r.ok || !j.ok) { const err = j.errors ? Object.values(j.errors)[0][0] : (j.mensaje || j.message || 'No se pudo registrar.'); throw new Error(err); }
                ultima = j;
                try { localStorage.setItem(CLAVE_ULTIMA, JSON.stringify({ venta: { numero: j.venta.numero, total: j.venta.total }, urls: j.urls, correo: j.correo || null })); } catch (e) {}
                pintarUltima();
                Object.entries(j.stock || {}).forEach(([id, s]) => { const p = PRODUCTOS.find(x => x.id === +id); if (p) p.s = s; });
                $('lNumero').textContent = j.venta.numero; $('lTotal').textContent = 'Total ' + j.venta.total;
                $('lCambio').textContent = j.venta.cambioTxt; $('lCambioCaja').classList.toggle('hidden', !(j.venta.cambio > 0));
                $('lUsd').textContent = j.venta.usdTxt || ''; $('lUsd').classList.toggle('hidden', !j.venta.usdTxt);
                $('btnVer').href = j.urls.ver;
                $('btnFacturaA4').href = j.urls.factura;
                $('pasoPago').classList.add('hidden'); $('pasoListo').classList.remove('hidden');
                venta = { lineas: [], descPct: 0, cliente: null, clienteNombre: '' }; abierta = -1; guardarLocal(); pintarCarrito(); pintarProductos();
            } catch (e) { Swal.fire({ icon: 'error', title: 'No se pudo cobrar', text: e.message, confirmButtonColor: '#0B3C74' }); }
            finally { btn.disabled = false; }
        });

        // ── Después de la venta
        function imprimir(url) {
            if (!url) return;
            const f = $('impresion');
            f.onload = () => { try { f.contentWindow.focus(); f.contentWindow.print(); } catch (e) { window.open(url, '_blank'); } };
            f.src = url;
        }
        function pintarUltima() {
            const hay = !!(ultima && ultima.urls);
            $('ultimaVenta').classList.toggle('hidden', !hay);
            if (hay) { $('uNumero').textContent = ultima.venta.numero; $('uTotal').textContent = ultima.venta.total; }
        }
        const reimprimir = () => imprimir(ultima && ultima.urls.tiquete);
        $('btnImprimir').addEventListener('click', reimprimir);
        $('btnReimprimir').addEventListener('click', reimprimir);
        $('btnWhats').addEventListener('click', async () => {
            jzMostrarCargando('Preparando el comprobante…');
            try {
                const r = await fetch(ultima.urls.imagen); const blob = await r.blob(); jzOcultarCargando();
                const archivo = new File([blob], 'Comprobante_' + ultima.venta.numero + '.png', { type: 'image/png' });
                if (navigator.canShare && navigator.canShare({ files: [archivo] })) { try { await navigator.share({ files: [archivo], title: 'Comprobante ' + ultima.venta.numero }); return; } catch (e) { if (e.name === 'AbortError') return; } }
                const u = URL.createObjectURL(blob), a = document.createElement('a'); a.href = u; a.download = archivo.name; document.body.appendChild(a); a.click(); a.remove();
                Swal.fire({ icon: 'info', title: 'Imagen descargada', text: 'Adjúntela en WhatsApp desde la galería o documentos.', confirmButtonText: 'Abrir WhatsApp', showCancelButton: true, cancelButtonText: 'Cerrar', confirmButtonColor: '#25D366' })
                    .then(x => { if (x.isConfirmed) window.open('https://wa.me/', '_blank'); });
            } catch (e) { jzOcultarCargando(); }
        });
        $('btnImagen').addEventListener('click', () => window.jzDescargarImagen({ url: ultima.urls.imagen + (ultima.urls.imagen.includes('?') ? '&' : '?') + 'descargar=1', archivo: 'Comprobante_' + ultima.venta.numero + '.png' }));
        $('btnCorreo').addEventListener('click', async () => {
            const r = await Swal.fire({ title: 'Enviar comprobante', input: 'email', inputValue: ultima.correo || '', inputPlaceholder: 'correo@ejemplo.com', showCancelButton: true, confirmButtonText: 'Enviar', cancelButtonText: 'Cancelar', confirmButtonColor: '#0B3C74', showLoaderOnConfirm: true,
                preConfirm: async (correo) => { const x = await fetch(ultima.urls.correo, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token }, body: JSON.stringify({ correo }) }); const j = await x.json().catch(() => ({})); if (!x.ok) { Swal.showValidationMessage(j.mensaje || j.message || 'No se pudo enviar'); return false; } return j; } });
            if (r.isConfirmed) Swal.fire({ icon: 'success', title: 'Enviado', text: r.value.mensaje, timer: 2000, showConfirmButton: false });
        });
        function nuevaVenta() { venta = { lineas: [], descPct: 0, cliente: null, clienteNombre: '' }; abierta = -1; $('modalCobro').classList.add('hidden'); pintarCarrito(); $('buscar').focus(); }
        $('btnNueva').addEventListener('click', nuevaVenta);
        $('btnCobrar').addEventListener('click', abrirCobro);

        // ── Alto de la terminal: ocupa justo lo que queda de pantalla, sea cual sea su tamaño.
        function ajustarAlto() {
            const w = $('pos');
            if (window.innerWidth < 1024) { w.style.height = ''; return; }
            const arriba = w.getBoundingClientRect().top + window.scrollY;
            w.style.height = Math.max(300, window.innerHeight - arriba - 12) + 'px';
        }
        window.addEventListener('resize', ajustarAlto);
        document.addEventListener('fullscreenchange', () => setTimeout(ajustarAlto, 50));

        // ── Modo terminal
        function pintarTerminal() {
            const on = document.documentElement.classList.contains('pos-terminal');
            $('lblTerminal').textContent = on ? 'Salir de terminal' : 'Modo terminal';
        }
        $('btnTerminal').addEventListener('click', () => {
            const on = document.documentElement.classList.toggle('pos-terminal');
            try { localStorage.setItem('pos-terminal', on ? '1' : '0'); } catch (e) {}
            pintarTerminal(); ajustarAlto(); $('buscar').focus();
        });

        // ── Atajos
        const ATAJOS = [
            ['F1', 'Ver esta ayuda'], ['F2', 'Buscar o escanear'], ['F4', 'Elegir cliente'], ['F6', 'Descuento a toda la venta'],
            ['F7', 'Poner la venta en espera'], ['F8', 'Artículo que no está en la lista'], ['F9', 'Cobrar'], ['F10', 'Reimprimir la última venta'],
            ['+ / −', 'Sumar o restar una unidad a la línea marcada'], ['Supr', 'Quitar la línea marcada'],
            ["3*SKU", "Agregar 3 unidades de una vez"], ['Enter', 'Confirmar el cobro'], ['Esc', 'Cerrar el cobro o empezar otra venta'],
        ];
        function mostrarAtajos() {
            Swal.fire({ title: 'Atajos de teclado', confirmButtonText: 'Entendido', confirmButtonColor: '#0B3C74',
                html: '<table class="pos-atajos"><tbody>' + ATAJOS.map(([k, t]) => `<tr><td><kbd>${esc(k)}</kbd></td><td>${esc(t)}</td></tr>`).join('') + '</tbody></table>' });
        }
        $('btnAtajos').addEventListener('click', mostrarAtajos);

        document.addEventListener('keydown', e => {
            const modal = !$('modalCobro').classList.contains('hidden'), listo = !$('pasoListo').classList.contains('hidden');
            if (document.querySelector('.swal2-popup:not(.swal2-toast)')) return; // un aviso pequeño no bloquea el teclado
            const escribiendo = e.target.matches('input, textarea, select') && e.target.id !== 'buscar';
            const enBuscador = e.target.id === 'buscar';
            const teclas = {
                F1: mostrarAtajos, F2: () => $('buscar').focus(), F4: () => { if (!venta.cliente) $('cliente').focus(); },
                F6: descuentoGeneral, F7: () => guardarPendiente('espera'), F8: articuloLibre, F10: reimprimir,
            };
            if (teclas[e.key] && !modal) { e.preventDefault(); teclas[e.key](); return; }
            if (e.key === 'F10' && modal && listo) { e.preventDefault(); reimprimir(); return; }
            if (e.key === 'F9' || (e.ctrlKey && e.key === 'Enter')) { e.preventDefault(); if (!modal) abrirCobro(); return; }
            if (e.key === 'Escape' && modal) { e.preventDefault(); listo ? nuevaVenta() : $('modalCobro').classList.add('hidden'); return; }
            if (e.key === 'Enter' && modal && !listo && e.target.id !== 'referencia' && e.target.id !== 'notas') { e.preventDefault(); $('btnConfirmar').click(); return; }
            // Sumar, restar o quitar en la línea marcada (o la última), sin interferir al escribir.
            if (modal || escribiendo || !venta.lineas.length) return;
            const vacio = !enBuscador || !$('buscar').value;
            const i = abierta >= 0 ? abierta : venta.lineas.length - 1;
            if ((e.key === '+' || e.key === 'Add') && vacio) { e.preventDefault(); abierta = i; cambiarCantidad(i, 1); }
            else if ((e.key === '-' || e.key === 'Subtract') && vacio) { e.preventDefault(); abierta = i; cambiarCantidad(i, -1); }
            else if (e.key === 'Delete' && vacio) { e.preventDefault(); venta.lineas.splice(i, 1); abierta = -1; pintarCarrito(); }
        });

        pintarProductos(); pintarCarrito(); pintarUltima(); pintarTerminal(); ajustarAlto(); cargarCuentaCliente(); $('buscar').focus();
        retomarPendiente();
    })();
    </script>
    @endpush
</x-layout>
