{{-- Base del catálogo en línea (público). Colores de Mi marca del negocio o los de MiCV. --}}
@php
    $c = $marca['colores'];
    $tituloPagina = trim($__env->yieldContent('titulo')) ?: $negocio;
    $descPagina = trim($__env->yieldContent('descripcion')) ?: ($cfg->catalogo_mensaje ?: 'Vea nuestros productos y haga su pedido por WhatsApp.');
    $imagenPagina = trim($__env->yieldContent('imagen'));
    $tel = preg_replace('/[^0-9+]/', '', (string) $cfg->telefono);
    $mapa = $cfg->direccion ? 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($cfg->direccion) : null;
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>{{ $tituloPagina }}</title>
<meta name="description" content="{{ $descPagina }}">
<meta property="og:type" content="website">
<meta property="og:site_name" content="{{ $negocio }}">
<meta property="og:title" content="{{ $tituloPagina }}">
<meta property="og:description" content="{{ $descPagina }}">
@if($imagenPagina)<meta property="og:image" content="{{ $imagenPagina }}">@endif
<meta name="theme-color" content="{{ $c['principal'] }}">
<link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
<link rel="stylesheet" href="{{ asset('css/tema.css') }}?v={{ @filemtime(public_path('css/tema.css')) }}">
<style>
:root{--pri:{{ $c['principal'] }};--acc:{{ $c['acento'] }};--osc:{{ $c['oscuro'] }};--claro:{{ $c['claro'] }}}
html{scroll-behavior:smooth}
body{background:#f4f6fa;font-family:Inter,ui-sans-serif,system-ui,-apple-system,'Segoe UI',Roboto,sans-serif;color:#0f172a;-webkit-tap-highlight-color:transparent}
.t-pri{color:var(--pri)}.bg-pri{background:var(--pri)}.bg-acc{background:var(--acc)}.bg-claro{background:var(--claro)}
.btn-pri{background:var(--pri);color:#fff;transition:transform .15s,filter .15s}.btn-pri:hover{filter:brightness(1.12)}.btn-pri:active{transform:scale(.96)}
.btn-wa{background:#16a34a;color:#fff;transition:transform .15s,background .15s}.btn-wa:hover{background:#15803d}.btn-wa:active{transform:scale(.97)}
.heroe{background:radial-gradient(120% 140% at 100% 0%,color-mix(in srgb,var(--acc) 55%,transparent) 0,transparent 45%),radial-gradient(90% 120% at 0% 100%,color-mix(in srgb,#fff 12%,transparent) 0,transparent 50%),linear-gradient(135deg,var(--pri),var(--osc))}
.foto-fondo{background:radial-gradient(color-mix(in srgb,var(--pri) 16%,transparent) 1.2px,transparent 1.7px) 0 0/18px 18px,linear-gradient(160deg,var(--claro),#fff)}
.tarjeta{transition:transform .2s,box-shadow .2s}.tarjeta:hover{transform:translateY(-3px);box-shadow:0 18px 40px -18px color-mix(in srgb,var(--pri) 45%,transparent)}
.sin-barra::-webkit-scrollbar{display:none}.sin-barra{scrollbar-width:none}
.salto{animation:salto .35s ease}@keyframes salto{40%{transform:scale(1.06)}}
.aviso-in{animation:avisoIn .25s ease}@keyframes avisoIn{from{opacity:0;transform:translate(-50%,10px)}}
[hidden]{display:none!important}
</style>
</head>
<body class="min-h-screen pb-32">

@if(trim($__env->yieldContent('compacto')))
<header class="heroe sticky top-0 z-30 text-white shadow-lg">
    <div class="mx-auto flex max-w-6xl items-center gap-3 px-3 py-2.5 sm:px-4">
        <a href="{{ route('catalogo.ver', $slug) }}" class="grid size-10 shrink-0 place-items-center rounded-full bg-white/15 hover:bg-white/25" aria-label="Volver al catálogo"><x-icono name="arrow-left" class="size-5" /></a>
        <a href="{{ route('catalogo.ver', $slug) }}" class="grid size-10 shrink-0 place-items-center overflow-hidden rounded-xl bg-white">@if($logoUrl)<img src="{{ $logoUrl }}" alt="" class="h-full w-full object-contain p-0.5">@else<span class="text-lg font-black t-pri">{{ mb_strtoupper(mb_substr($negocio, 0, 1)) }}</span>@endif</a>
        <div class="min-w-0 flex-1"><p class="truncate font-black leading-tight">{{ $negocio }}</p><p class="truncate text-xs text-white/75">Catálogo en línea</p></div>
        @if($wa)<a href="https://wa.me/{{ $wa }}" target="_blank" rel="noopener" class="btn-wa grid size-10 shrink-0 place-items-center rounded-full" aria-label="WhatsApp"><x-icono name="message-circle" class="size-5" /></a>@endif
    </div>
</header>
@else
<header class="heroe relative overflow-hidden text-white">
    <div class="pointer-events-none absolute -right-20 -top-24 size-72 rounded-full bg-white/10 blur-2xl"></div>
    <div class="relative mx-auto max-w-6xl px-4 pb-8 pt-7 sm:pb-10 sm:pt-10">
        <div class="flex flex-col items-center gap-4 text-center sm:flex-row sm:items-center sm:text-left">
            <a href="{{ route('catalogo.ver', $slug) }}" class="grid size-24 shrink-0 place-items-center overflow-hidden rounded-[28px] bg-white shadow-xl ring-4 ring-white/25 sm:size-28">
                @if($logoUrl)<img src="{{ $logoUrl }}" alt="{{ $negocio }}" class="h-full w-full object-contain p-1.5">@else<span class="text-4xl font-black t-pri">{{ mb_strtoupper(mb_substr($negocio, 0, 1)) }}</span>@endif
            </a>
            <div class="min-w-0 flex-1">
                <p class="text-xs font-bold uppercase tracking-[.2em] text-white/70">Catálogo en línea</p>
                <h1 class="mt-1 text-3xl font-black leading-tight tracking-tight sm:text-4xl">{{ $negocio }}</h1>
                <p class="mt-1.5 text-sm text-white/85 sm:text-base">{{ $cfg->catalogo_mensaje ?: 'Elija sus productos y envíenos el pedido por WhatsApp.' }}</p>
            </div>
        </div>
        <div class="mt-5 flex flex-wrap justify-center gap-2 sm:justify-start">
            @if($wa)<a href="https://wa.me/{{ $wa }}?text={{ rawurlencode('Hola '.$negocio.', vi su catálogo.') }}" target="_blank" rel="noopener" class="btn-wa inline-flex items-center gap-2 rounded-full px-4 py-2.5 text-sm font-bold shadow-lg"><x-icono name="message-circle" class="size-4" /> WhatsApp</a>@endif
            @if($tel)<a href="tel:{{ $tel }}" class="inline-flex items-center gap-2 rounded-full bg-white/15 px-4 py-2.5 text-sm font-semibold backdrop-blur hover:bg-white/25"><x-icono name="phone" class="size-4" /> Llamar</a>@endif
            @if($mapa)<a href="{{ $mapa }}" target="_blank" rel="noopener" class="inline-flex items-center gap-2 rounded-full bg-white/15 px-4 py-2.5 text-sm font-semibold backdrop-blur hover:bg-white/25"><x-icono name="map-pin" class="size-4" /> Cómo llegar</a>@endif
            <button type="button" data-compartir-catalogo class="inline-flex items-center gap-2 rounded-full bg-white/15 px-4 py-2.5 text-sm font-semibold backdrop-blur hover:bg-white/25"><x-icono name="share-2" class="size-4" /> Compartir</button>
        </div>
        @if($cfg->direccion)<p class="mt-3 text-center text-xs text-white/70 sm:text-left"><x-icono name="map-pin" class="inline size-3.5" /> {{ $cfg->direccion }}</p>@endif
    </div>
</header>
@endif

<main class="mx-auto max-w-6xl px-3 sm:px-4">
    @yield('contenido')
</main>

<footer class="mx-auto mt-12 max-w-6xl px-4 text-center text-xs leading-relaxed text-gray-400">
    Precios sujetos a cambio y a existencias. El pedido se confirma por WhatsApp con {{ $negocio }}.<br>
    <span class="font-semibold text-gray-500">Catálogo hecho con Mi CV</span>
</footer>

{{-- Aviso corto al agregar --}}
<div id="avisoAgregado" hidden class="aviso-in fixed bottom-28 left-1/2 z-50 -translate-x-1/2 rounded-full bg-gray-900/90 px-4 py-2 text-sm font-semibold text-white shadow-xl"></div>

{{-- Pedido: barra flotante y panel --}}
<div id="barraPedido" hidden class="fixed inset-x-0 bottom-0 z-30 px-3 pt-3" style="padding-bottom:max(.75rem,env(safe-area-inset-bottom))">
    <button type="button" id="abrirPedido" class="btn-pri mx-auto flex w-full max-w-xl items-center justify-between rounded-[22px] px-4 py-3.5 text-left shadow-[0_20px_50px_-12px_rgba(0,0,0,.45)]">
        <span class="flex items-center gap-3">
            <span class="relative grid size-11 place-items-center rounded-2xl bg-white/20"><x-icono name="shopping-bag" class="size-5" /><b id="pCant" class="absolute -right-1.5 -top-1.5 grid size-6 place-items-center rounded-full bg-white text-xs font-black t-pri">0</b></span>
            <span><b class="block">Ver mi pedido</b><small class="text-xs text-white/80"><span id="pCantTxt"></span> · enviar por WhatsApp</small></span>
        </span>
        <b id="pTotal" class="text-xl tabular-nums"></b>
    </button>
</div>
<div id="panelPedido" hidden class="fixed inset-0 z-40 flex items-end justify-center bg-black/50 backdrop-blur-sm sm:items-center" role="dialog" aria-modal="true" aria-labelledby="tPedido">
    <div class="flex max-h-[92vh] w-full max-w-lg flex-col rounded-t-[28px] bg-white shadow-2xl sm:rounded-[28px]">
        <div class="mx-auto mt-2.5 h-1.5 w-12 rounded-full bg-gray-200 sm:hidden"></div>
        <div class="flex items-center justify-between px-5 pb-3 pt-3"><h2 id="tPedido" class="text-xl font-black">Mi pedido</h2><button type="button" id="cerrarPedido" class="grid size-10 place-items-center rounded-full bg-gray-100 hover:bg-gray-200" aria-label="Cerrar"><x-icono name="x" class="size-5" /></button></div>
        <ul id="listaPedido" class="flex-1 divide-y divide-gray-100 overflow-y-auto px-5"></ul>
        <div class="space-y-3 border-t border-gray-100 bg-gray-50/70 px-5 py-4 sm:rounded-b-[28px]">
            <div class="flex items-baseline justify-between"><span class="font-semibold text-gray-600">Total aproximado</span><b id="pTotal2" class="text-2xl font-black tabular-nums t-pri"></b></div>
            <div class="grid gap-2 sm:grid-cols-2">
                <label class="block text-xs font-semibold text-gray-600">Su nombre <span class="font-normal text-gray-400">(opcional)</span><input id="pNombre" maxlength="80" autocomplete="name" class="mt-1 w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-base" placeholder="Ej: {{ \App\Support\Ejemplos::de($cfg->pais)['nombre_persona'] }}"></label>
                <label class="block text-xs font-semibold text-gray-600">Nota <span class="font-normal text-gray-400">(entrega, hora…)</span><input id="pNota" maxlength="200" class="mt-1 w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-base" placeholder="Ej: Paso a las 5 pm"></label>
            </div>
            @if($wa)
                <button type="button" id="enviarPedido" class="btn-wa flex w-full items-center justify-center gap-2 rounded-2xl py-4 text-base font-bold shadow-lg"><x-icono name="send" class="size-5" /> Enviar pedido por WhatsApp</button>
            @else
                <p class="rounded-xl bg-amber-50 p-3 text-sm text-amber-800">Este negocio todavía no tiene WhatsApp para pedidos. Muestre esta lista en el local.</p>
            @endif
            <button type="button" id="vaciarPedido" class="w-full text-sm font-semibold text-gray-400 hover:text-red-600">Vaciar pedido</button>
        </div>
    </div>
</div>

<script>
(() => {
    'use strict';
    const CLAVE = 'pedido-{{ $slug }}', WA = @json($wa), NEGOCIO = @json($negocio), URL = @json(route('catalogo.ver', $slug));
    const nf = new Intl.NumberFormat(@json($cfg->locale ?: 'es'), { minimumFractionDigits: {{ (int) $cfg->decimales }}, maximumFractionDigits: {{ (int) $cfg->decimales }} });
    const din = n => @json($cfg->simbolo) + nf.format(n);
    const $ = id => document.getElementById(id);
    let pedido = {};
    try { pedido = JSON.parse(localStorage.getItem(CLAVE) || '{}') || {}; } catch (e) { pedido = {}; }
    const guardar = () => { try { localStorage.setItem(CLAVE, JSON.stringify(pedido)); } catch (e) {} };
    const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
    let tAviso = null;
    const avisar = t => { const a = $('avisoAgregado'); a.textContent = t; a.hidden = false; a.classList.remove('aviso-in'); void a.offsetWidth; a.classList.add('aviso-in'); clearTimeout(tAviso); tAviso = setTimeout(() => a.hidden = true, 1600); };

    function pintar() {
        const items = Object.values(pedido), cant = items.reduce((a, x) => a + x.q, 0), total = items.reduce((a, x) => a + x.q * x.p, 0);
        $('barraPedido').hidden = !cant;
        $('pCant').textContent = cant; $('pCantTxt').textContent = cant === 1 ? '1 artículo' : cant + ' artículos';
        $('pTotal').textContent = din(total); $('pTotal2').textContent = din(total);
        $('listaPedido').innerHTML = items.length ? items.map(x => `<li class="flex items-center gap-3 py-3">
            ${x.f ? `<img src="${esc(x.f)}" alt="" class="size-14 shrink-0 rounded-2xl object-cover">` : '<span class="foto-fondo size-14 shrink-0 rounded-2xl"></span>'}
            <div class="min-w-0 flex-1"><p class="line-clamp-2 text-sm font-semibold leading-snug">${esc(x.n)}</p><p class="text-xs text-gray-500 tabular-nums">${din(x.p)} c/u · <b class="text-gray-800">${din(x.p * x.q)}</b></p></div>
            <div class="flex items-center rounded-full bg-gray-100"><button type="button" data-menos="${x.id}" class="grid size-9 place-items-center text-lg font-bold" aria-label="Menos">−</button><b class="w-6 text-center tabular-nums">${x.q}</b><button type="button" data-mas="${x.id}" class="grid size-9 place-items-center text-lg font-bold" aria-label="Más">+</button></div></li>`).join('')
            : '<li class="py-12 text-center text-gray-400">Su pedido está vacío.</li>';
        // Botón de cada producto: «Agregar» o el contador − n +
        document.querySelectorAll('[data-control]').forEach(el => {
            const x = pedido[el.dataset.control];
            el.querySelector('[data-agregar]').hidden = !!x;
            const st = el.querySelector('[data-stepper]'); st.hidden = !x;
            if (x) st.querySelector('b').textContent = x.q;
        });
        document.querySelectorAll('[data-en-pedido]').forEach(el => { const x = pedido[el.dataset.enPedido]; el.textContent = x ? x.q : ''; el.hidden = !x; });
    }
    function agregar(d, n = 1) {
        const id = String(d.id);
        pedido[id] = pedido[id] || { id, n: d.n, p: +d.p, f: d.f || '', q: 0 };
        pedido[id].q = Math.max(0, Math.min(999, pedido[id].q + n));
        if (!pedido[id].q) delete pedido[id];
        guardar(); pintar();
        if (n > 0) { avisar('✓ ' + d.n + ' agregado'); const b = $('abrirPedido'); b.classList.remove('salto'); void b.offsetWidth; b.classList.add('salto'); }
    }
    document.addEventListener('click', e => {
        const a = e.target.closest('[data-agregar]');
        if (a) { e.preventDefault(); agregar(JSON.parse(a.dataset.agregar), +(document.getElementById('cantDetalle')?.value || 1) || 1); return; }
        const m = e.target.closest('[data-mas]'), me = e.target.closest('[data-menos]');
        if (m && pedido[m.dataset.mas]) agregar(pedido[m.dataset.mas], 1);
        if (me && pedido[me.dataset.menos]) agregar(pedido[me.dataset.menos], -1);
        const sc = e.target.closest('[data-compartir-catalogo]');
        if (sc) { const d = { title: NEGOCIO, text: 'Vea el catálogo de ' + NEGOCIO + ' y haga su pedido:', url: URL };
            if (navigator.share) navigator.share(d).catch(() => {}); else window.open('https://wa.me/?text=' + encodeURIComponent(d.text + ' ' + URL), '_blank', 'noopener'); }
    });
    $('abrirPedido').onclick = () => { $('panelPedido').hidden = false; };
    $('cerrarPedido').onclick = () => { $('panelPedido').hidden = true; };
    $('panelPedido').addEventListener('click', e => { if (e.target === $('panelPedido')) $('panelPedido').hidden = true; });
    document.addEventListener('keydown', e => { if (e.key === 'Escape') $('panelPedido').hidden = true; });
    $('vaciarPedido').onclick = () => { if (confirm('¿Vaciar el pedido?')) { pedido = {}; guardar(); pintar(); $('panelPedido').hidden = true; } };
    $('enviarPedido')?.addEventListener('click', () => {
        const items = Object.values(pedido); if (!items.length) return;
        const total = items.reduce((a, x) => a + x.q * x.p, 0), nombre = $('pNombre').value.trim(), nota = $('pNota').value.trim();
        const txt = [`Hola ${NEGOCIO}, quiero hacer este pedido:`, '', ...items.map(x => `• ${x.q} × ${x.n} — ${din(x.q * x.p)}`), '', `*Total aproximado: ${din(total)}*`,
            nombre ? `Nombre: ${nombre}` : '', nota ? `Nota: ${nota}` : '', '', `(Desde su catálogo: ${URL})`].filter((l, i, a) => l !== '' || a[i - 1] !== '').join('\n');
        window.open('https://wa.me/' + WA + '?text=' + encodeURIComponent(txt), '_blank', 'noopener');
    });
    pintar();
})();
</script>
@stack('scripts')
</body>
</html>
