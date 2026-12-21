@php
    $card = 'rounded-2xl bg-white p-4 shadow-sm ring-1 ring-gray-900/5 sm:p-5';
    $publicado = $cfg->catalogo_activo && $enlace;
    $ej = \App\Support\Ejemplos::de($cfg->pais);
    $sinWa = !$cfg->whatsapp && !$cfg->telefono;
@endphp
<x-layout titulo="Catálogo en línea" activo="pos-catalogo">
    @include('pos._barra')

    <div class="grid gap-5 lg:grid-cols-[minmax(0,1fr)_340px]">
        <div class="min-w-0 space-y-5">
            {{-- Estado y enlace --}}
            <section class="{{ $card }} relative overflow-hidden">
                <div class="flex flex-wrap items-start gap-4">
                    <span class="grid size-12 shrink-0 place-items-center rounded-2xl {{ $publicado ? 'bg-emerald-50 text-emerald-600' : 'bg-gray-100 text-gray-500' }}"><x-icono name="store" class="size-6" /></span>
                    <div class="min-w-0 flex-1">
                        <h2 class="text-lg font-bold text-azul-950">{{ $publicado ? 'Su catálogo está publicado' : 'Su catálogo está apagado' }}</h2>
                        <p class="text-sm text-gray-500">{{ $publicado ? 'Cualquier persona con el enlace ve sus productos y le pide por WhatsApp.' : 'Actívelo para tener un enlace fijo con sus productos, fotos y precios.' }}</p>
                    </div>
                    <span class="rounded-full px-3 py-1 text-xs font-bold {{ $publicado ? 'bg-emerald-600 text-white' : 'bg-gray-200 text-gray-600' }}">{{ $publicado ? 'PUBLICADO' : 'APAGADO' }}</span>
                </div>

                @if($publicado)
                    <div class="mt-4 rounded-xl bg-azul-50/60 p-3 ring-1 ring-azul-100">
                        <p class="text-xs font-semibold uppercase tracking-wider text-azul-800">Enlace para sus clientes</p>
                        <a href="{{ $enlace }}" target="_blank" rel="noopener" class="mt-0.5 block break-all text-base font-bold text-azul-950 underline decoration-azul-300 underline-offset-4">{{ $enlace }}</a>
                        <div class="mt-3 grid grid-cols-2 gap-2 sm:flex sm:flex-wrap">
                            <button type="button" id="btnCopiar" class="btn btn-sec justify-center"><x-icono name="copy" class="size-4" /><span>Copiar enlace</span></button>
                            <a class="btn justify-center bg-[#25D366] text-white hover:bg-[#1ebe5b]" target="_blank" rel="noopener" href="https://wa.me/?text={{ rawurlencode('¡Hola! Vea nuestros productos y haga su pedido aquí 👉 '.$enlace) }}"><x-icono name="message-circle" class="size-4" /> WhatsApp</a>
                            <button type="button" id="btnCompartir" class="btn btn-sec justify-center"><x-icono name="share-2" class="size-4" /> Compartir</button>
                            <a class="btn btn-sec justify-center" href="{{ $enlace }}" target="_blank" rel="noopener"><x-icono name="external-link" class="size-4" /> Ver catálogo</a>
                        </div>
                        <p id="estadoEnlace" class="mt-2 text-xs font-semibold text-gray-500" aria-live="polite">Comprobando el enlace…</p>
                    </div>
                    @if($sinWa)
                        <p class="mt-3 rounded-xl bg-amber-50 p-3 text-sm text-amber-800"><b>Falta su WhatsApp.</b> Sin él, los clientes no pueden enviarle el pedido. @if($puedeConfigurar)Póngalo en <a href="{{ route('pos.config') }}" class="font-semibold underline">Configuración</a> (WhatsApp para pedidos).@endif</p>
                    @endif
                @endif
            </section>

            {{-- Ajustes del catálogo --}}
            @if($puedeConfigurar)
                <form method="POST" action="{{ route('pos.catalogo.guardar') }}" class="{{ $card }} space-y-4">
                    @csrf @method('PUT')
                    <h2 class="font-semibold text-azul-950">Ajustes</h2>
                    <label class="flex cursor-pointer items-center justify-between gap-3 rounded-xl bg-gray-50 p-3">
                        <span><b class="block">Publicar mi catálogo</b><span class="text-xs text-gray-500">Si lo apaga, el enlace deja de mostrarse pero no se pierde.</span></span>
                        <input type="hidden" name="catalogo_activo" value="0"><input type="checkbox" name="catalogo_activo" value="1" class="size-6 accent-emerald-600" @checked(old('catalogo_activo', $cfg->catalogo_activo))>
                    </label>
                    <div>
                        <label class="label-campo" for="slug">Dirección del enlace</label>
                        <div class="mt-1.5 flex items-stretch overflow-hidden rounded-lg border border-gray-300 focus-within:ring-2 focus-within:ring-azul-800">
                            <span class="hidden items-center bg-gray-50 px-3 text-sm text-gray-500 sm:flex">{{ preg_replace('#^https?://#', '', url('tienda')) }}/</span>
                            <input id="slug" name="catalogo_slug" maxlength="60" value="{{ old('catalogo_slug', $cfg->catalogo_slug) }}" placeholder="Ej: {{ \Illuminate\Support\Str::slug($cfg->nombre_comercial ?: $cyberPos->nombre) ?: 'mi-tienda' }}" class="min-w-0 flex-1 border-0 px-3 py-2.5 text-sm focus:ring-0" autocomplete="off" autocapitalize="none">
                        </div>
                        <p class="mt-1 text-xs text-gray-500">Solo minúsculas, números y guiones. Si lo deja vacío se arma con el nombre del negocio. Si lo cambia, el enlace anterior deja de funcionar.</p>
                        @error('catalogo_slug')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="label-campo" for="msj">Mensaje de bienvenida</label>
                        <input id="msj" name="catalogo_mensaje" maxlength="300" value="{{ old('catalogo_mensaje', $cfg->catalogo_mensaje) }}" placeholder="Ej: Entregas a domicilio en {{ $ej['ciudad'] }} · Pedidos de 7 am a 7 pm" class="campo mt-1.5">
                    </div>
                    <label class="flex items-center gap-2 text-sm"><input type="hidden" name="catalogo_existencias" value="0"><input type="checkbox" name="catalogo_existencias" value="1" @checked(old('catalogo_existencias', $cfg->catalogo_existencias))> Mostrar cuántas unidades quedan</label>
                    <x-ui.button type="submit" icon="save">Guardar</x-ui.button>
                </form>
            @endif

            {{-- Qué productos salen --}}
            <section class="{{ $card }}">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="font-semibold text-azul-950">Productos en el catálogo</h2>
                    <a href="{{ route('pos.productos.crear') }}" class="text-sm font-semibold text-azul-800 hover:underline">+ Nuevo producto</a>
                </div>
                <div class="mt-3 grid grid-cols-3 gap-2 text-center">
                    @foreach(['visibles' => ['Se ven', 'text-emerald-700 bg-emerald-50'], 'ocultos' => ['Ocultos', 'text-gray-700 bg-gray-100'], 'sin_foto' => ['Sin foto', 'text-amber-800 bg-amber-50']] as $k => [$t, $col])
                        <a href="{{ route('pos.catalogo', request('ver') === $k ? [] : ['ver' => $k]) }}" class="rounded-xl p-2 {{ $col }} {{ request('ver') === $k ? 'ring-2 ring-current' : '' }}"><b class="block text-xl">{{ $resumen[$k] }}</b><span class="text-xs font-semibold">{{ $t }}</span></a>
                    @endforeach
                </div>
                <form method="GET" class="mt-3">@if(request('ver'))<input type="hidden" name="ver" value="{{ request('ver') }}">@endif<x-pos.buscar :value="request('q')" placeholder="Buscar por nombre o SKU" /></form>

                <ul class="mt-3 divide-y divide-gray-100">
                    @forelse($productos as $p)
                        <li class="flex items-center gap-3 py-2.5">
                            <span class="grid size-12 shrink-0 place-items-center overflow-hidden rounded-lg bg-gray-50 ring-1 ring-gray-200">@if($p->fotoUrl())<img src="{{ $p->fotoUrl() }}" alt="" loading="lazy" class="h-full w-full object-cover">@else<x-icono name="image-off" class="size-5 text-gray-300" />@endif</span>
                            <div class="min-w-0 flex-1">
                                <a href="{{ route('pos.productos.ficha', $p) }}" class="block truncate text-sm font-semibold text-gray-900 hover:text-azul-800">{{ $p->nombre }}</a>
                                <p class="text-xs text-gray-500">{{ $cfg->dinero($p->precio) }}@if($p->categoria) · {{ $p->categoria->nombre }}@endif @if(!$p->foto)· <span class="text-amber-700">sin foto</span>@endif</p>
                            </div>
                            @if($puedeEditar)
                                <label class="flex shrink-0 cursor-pointer items-center gap-2 text-xs font-semibold" title="Mostrar en el catálogo">
                                    <span data-txt class="{{ $p->en_catalogo ? 'text-emerald-700' : 'text-gray-400' }}">{{ $p->en_catalogo ? 'Se ve' : 'Oculto' }}</span>
                                    <input type="checkbox" class="size-5 accent-emerald-600" data-producto="{{ route('pos.catalogo.producto', $p) }}" @checked($p->en_catalogo)>
                                </label>
                            @else
                                <span class="text-xs font-semibold {{ $p->en_catalogo ? 'text-emerald-700' : 'text-gray-400' }}">{{ $p->en_catalogo ? 'Se ve' : 'Oculto' }}</span>
                            @endif
                        </li>
                    @empty
                        <li class="py-8 text-center text-sm text-gray-400">No hay productos con ese filtro.</li>
                    @endforelse
                </ul>
                <div class="mt-3">{{ $productos->links() }}</div>
            </section>
        </div>

        {{-- QR para imprimir o pegar en el local --}}
        <aside class="space-y-5">
            @if($publicado)
                <section class="{{ $card }} text-center">
                    <h2 class="font-semibold text-azul-950">Código QR del catálogo</h2>
                    <p class="text-xs text-gray-500">Para pegarlo en el mostrador o en su publicidad.</p>
                    <div id="qr" class="mx-auto mt-3 aspect-square w-full max-w-[260px] rounded-2xl bg-white p-3 ring-1 ring-gray-200"></div>
                    <button type="button" id="btnQr" class="btn btn-sec mt-3 w-full justify-center"><x-icono name="download" class="size-4" /> Descargar QR</button>
                </section>
            @endif
            <section class="{{ $card }} text-sm text-gray-600">
                <h2 class="mb-2 font-semibold text-azul-950">¿Cómo funciona?</h2>
                <ol class="list-decimal space-y-1.5 pl-5">
                    <li>Mande el enlace por WhatsApp, redes o péguelo en su estado.</li>
                    <li>El cliente ve fotos, precios y arma su pedido.</li>
                    <li>Le llega a usted por WhatsApp con el detalle y el total.</li>
                    <li>Usted confirma y lo cobra en <a href="{{ route('pos.vender') }}" class="font-semibold text-azul-800 underline">Vender</a>.</li>
                </ol>
                <p class="mt-3 text-xs text-gray-500">Consejo: suba varias fotos a cada producto y escriba una descripción; se vende más.</p>
            </section>
        </aside>
    </div>

    @push('scripts')
    @if($publicado)<script src="{{ asset('vendor/qr-code-styling.min.js') }}"></script>@endif
    <script>
    (() => {
        const enlace = @json($enlace), token = document.querySelector('meta[name=csrf-token]')?.content;
        document.getElementById('btnCopiar')?.addEventListener('click', async function () {
            try { await navigator.clipboard.writeText(enlace); } catch (e) { const t = document.createElement('textarea'); t.value = enlace; document.body.appendChild(t); t.select(); document.execCommand('copy'); t.remove(); }
            this.querySelector('span').textContent = '¡Copiado!'; setTimeout(() => this.querySelector('span').textContent = 'Copiar enlace', 2000);
        });
        document.getElementById('btnCompartir')?.addEventListener('click', async () => {
            const d = { title: @json($cfg->nombre_comercial ?: $cyberPos->nombre), text: 'Vea nuestros productos y haga su pedido aquí:', url: enlace };
            if (navigator.share) { try { await navigator.share(d); } catch (e) {} } else window.open('https://wa.me/?text=' + encodeURIComponent(d.text + ' ' + enlace), '_blank', 'noopener');
        });
        // Comprueba que el enlace abra de verdad (como lo vería un cliente).
        const est = document.getElementById('estadoEnlace');
        if (est && enlace) fetch(enlace, { credentials: 'omit', redirect: 'follow' }).then(r => {
            if (r.ok) { est.textContent = '✓ El enlace funciona: sus clientes ya pueden verlo.'; est.className = 'mt-2 text-xs font-semibold text-emerald-700'; }
            else { est.textContent = '✗ El enlace respondió con error ' + r.status + '. Si acaba de actualizar el sistema, pida que corran «php artisan optimize:clear» en el servidor.'; est.className = 'mt-2 text-xs font-semibold text-red-600'; }
        }).catch(() => { est.textContent = 'No se pudo comprobar el enlace desde aquí.'; });
        if (enlace && window.QRCodeStyling && document.getElementById('qr')) {
            const qr = new QRCodeStyling({ width: 900, height: 900, type: 'canvas', data: enlace, margin: 20, qrOptions: { errorCorrectionLevel: 'M' },
                dotsOptions: { type: 'rounded', color: '#0B3C74' }, cornersSquareOptions: { type: 'extra-rounded', color: '#0B3C74' }, cornersDotOptions: { type: 'dot', color: '#C9971F' }, backgroundOptions: { color: '#ffffff' } });
            qr.append(document.getElementById('qr'));
            const c = document.querySelector('#qr canvas'); if (c) { c.style.width = '100%'; c.style.height = 'auto'; }
            document.getElementById('btnQr').addEventListener('click', () => qr.download({ name: 'QR-catalogo', extension: 'png' }));
        }
        // Mostrar / ocultar un producto con un toque
        document.querySelectorAll('[data-producto]').forEach(ch => ch.addEventListener('change', async () => {
            const txt = ch.parentNode.querySelector('[data-txt]'), on = ch.checked;
            txt.textContent = on ? 'Se ve' : 'Oculto'; txt.className = on ? 'text-emerald-700' : 'text-gray-400';
            try {
                const r = await fetch(ch.dataset.producto, { method: 'PATCH', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token }, body: JSON.stringify({ en_catalogo: on }) });
                if (!r.ok) throw 0;
            } catch (e) { ch.checked = !on; txt.textContent = !on ? 'Se ve' : 'Oculto'; window.Swal?.fire({ icon: 'error', title: 'No se pudo guardar', confirmButtonColor: '#0B3C74' }); }
        }));
    })();
    </script>
    @endpush
</x-layout>
