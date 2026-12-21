{{-- Base del catálogo en línea (público). Colores de Mi marca del negocio o los de MiCV. --}}
@php
    $c = $marca['colores'];
    $tituloPagina = trim($__env->yieldContent('titulo')) ?: $negocio;
    $descPagina = trim($__env->yieldContent('descripcion')) ?: ($cfg->catalogo_mensaje ?: 'Vea nuestros productos y haga su pedido por WhatsApp.');
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>{{ $tituloPagina }}</title>
<meta name="description" content="{{ $descPagina }}">
<meta property="og:type" content="website">
<meta property="og:title" content="{{ $tituloPagina }}">
<meta property="og:description" content="{{ $descPagina }}">
@if(trim($__env->yieldContent('imagen')))<meta property="og:image" content="@yield('imagen')">@endif
<meta name="theme-color" content="{{ $c['principal'] }}">
<link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
<link rel="stylesheet" href="{{ asset('css/tema.css') }}?v={{ @filemtime(public_path('css/tema.css')) }}">
<style>
:root{--pri:{{ $c['principal'] }};--acc:{{ $c['acento'] }};--osc:{{ $c['oscuro'] }};--claro:{{ $c['claro'] }}}
body{background:#f5f7fb;font-family:Inter,system-ui,-apple-system,'Segoe UI',Roboto,sans-serif;color:#0f172a}
.c-pri{background:var(--pri);color:#fff}.t-pri{color:var(--pri)}.b-pri{border-color:var(--pri)}
.c-acc{background:var(--acc)}.c-claro{background:var(--claro)}
.btn-pri{background:var(--pri);color:#fff}.btn-pri:hover{filter:brightness(1.1)}
.btn-wa{background:#16a34a;color:#fff}.btn-wa:hover{background:#15803d}
.foto-fondo{background:radial-gradient(color-mix(in srgb,var(--pri) 22%,transparent) 1.2px,transparent 1.7px) 0 0/18px 18px,linear-gradient(160deg,var(--claro),#fff);}
.chips::-webkit-scrollbar{display:none}.chips{scrollbar-width:none}
[hidden]{display:none!important}
</style>
</head>
<body class="min-h-screen pb-28">
<header class="c-pri relative overflow-hidden">
    <div class="pointer-events-none absolute -right-16 -top-16 size-56 rounded-full opacity-15 c-acc"></div>
    <div class="relative mx-auto flex max-w-6xl items-center gap-4 px-4 py-5">
        <a href="{{ route('catalogo.ver', $slug) }}" class="grid size-16 shrink-0 place-items-center overflow-hidden rounded-full bg-white shadow ring-4 ring-white/30">
            @if($logoUrl)<img src="{{ $logoUrl }}" alt="" class="h-full w-full object-contain">@else<span class="text-2xl font-extrabold t-pri">{{ mb_strtoupper(mb_substr($negocio, 0, 1)) }}</span>@endif
        </a>
        <div class="min-w-0 flex-1">
            <h1 class="truncate text-xl font-extrabold sm:text-2xl">{{ $negocio }}</h1>
            <p class="truncate text-sm text-white/80">{{ $cfg->catalogo_mensaje ?: 'Catálogo de productos · pida por WhatsApp' }}</p>
        </div>
        @if($wa)
            <a href="https://wa.me/{{ $wa }}?text={{ rawurlencode('Hola '.$negocio.', vi su catálogo.') }}" target="_blank" rel="noopener" class="hidden shrink-0 items-center gap-2 rounded-full bg-white px-4 py-2 text-sm font-bold text-emerald-700 shadow sm:inline-flex"><x-icono name="message-circle" class="size-4" /> Escribir</a>
        @endif
    </div>
    @if($cfg->direccion || $wa || $cfg->correo)
        <div class="relative border-t border-white/15 bg-black/10">
            <div class="mx-auto flex max-w-6xl flex-wrap gap-x-5 gap-y-1 px-4 py-2 text-xs text-white/90">
                @if($cfg->direccion)<span class="inline-flex items-center gap-1"><x-icono name="map-pin" class="size-3.5" /> {{ $cfg->direccion }}</span>@endif
                @if($wa)<a href="https://wa.me/{{ $wa }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1"><x-icono name="phone" class="size-3.5" /> {{ $cfg->whatsapp ?: $cfg->telefono }}</a>@endif
                @if($cfg->correo)<a href="mailto:{{ $cfg->correo }}" class="inline-flex items-center gap-1"><x-icono name="mail" class="size-3.5" /> {{ $cfg->correo }}</a>@endif
            </div>
        </div>
    @endif
</header>

<main class="mx-auto max-w-6xl px-3 sm:px-4">
    @yield('contenido')
</main>

<footer class="mx-auto mt-10 max-w-6xl px-4 text-center text-xs text-gray-400">
    Precios sujetos a cambio y a existencias. El pedido se confirma por WhatsApp con {{ $negocio }}.<br>Catálogo hecho con Mi CV.
</footer>

{{-- Pedido: barra flotante y panel --}}
<div id="barraPedido" hidden class="fixed inset-x-0 bottom-0 z-30 p-3" style="padding-bottom:max(.75rem,env(safe-area-inset-bottom))">
    <button type="button" id="abrirPedido" class="btn-pri mx-auto flex w-full max-w-xl items-center justify-between rounded-2xl px-5 py-4 text-left shadow-2xl">
        <span class="flex items-center gap-3"><span class="grid size-9 place-items-center rounded-full bg-white/20"><x-icono name="shopping-bag" class="size-5" /></span><span><b id="pCant">0</b> <span id="pCantTxt">artículos</span><small class="block text-xs text-white/80">Ver mi pedido</small></span></span>
        <b id="pTotal" class="text-xl tabular-nums"></b>
    </button>
</div>
<div id="panelPedido" hidden class="fixed inset-0 z-40 flex items-end justify-center bg-black/50 sm:items-center" role="dialog" aria-modal="true" aria-labelledby="tPedido">
    <div class="flex max-h-[92vh] w-full max-w-lg flex-col rounded-t-3xl bg-white shadow-2xl sm:rounded-3xl">
        <div class="flex items-center justify-between border-b px-5 py-4"><h2 id="tPedido" class="text-lg font-extrabold">Mi pedido</h2><button type="button" id="cerrarPedido" class="grid size-9 place-items-center rounded-full bg-gray-100" aria-label="Cerrar"><x-icono name="x" class="size-5" /></button></div>
        <ul id="listaPedido" class="flex-1 divide-y overflow-y-auto px-5"></ul>
        <div class="space-y-3 border-t px-5 py-4">
            <div class="flex items-center justify-between text-lg"><span class="font-semibold">Total aproximado</span><b id="pTotal2" class="tabular-nums t-pri"></b></div>
            <label class="block text-sm font-semibold text-gray-700">Su nombre <span class="font-normal text-gray-400">(opcional)</span><input id="pNombre" maxlength="80" autocomplete="name" class="mt-1 w-full rounded-xl border border-gray-300 px-3 py-2.5 text-base" placeholder="Ej: {{ \App\Support\Ejemplos::de($cfg->pais)['nombre_persona'] }}"></label>
            <label class="block text-sm font-semibold text-gray-700">Nota <span class="font-normal text-gray-400">(entrega, dirección…)</span><input id="pNota" maxlength="200" class="mt-1 w-full rounded-xl border border-gray-300 px-3 py-2.5 text-base" placeholder="Ej: Paso a recogerlo a las 5 pm"></label>
            @if($wa)
                <button type="button" id="enviarPedido" class="btn-wa flex w-full items-center justify-center gap-2 rounded-2xl py-4 text-base font-bold"><x-icono name="message-circle" class="size-5" /> Enviar pedido por WhatsApp</button>
            @else
                <p class="rounded-xl bg-amber-50 p-3 text-sm text-amber-800">Este negocio todavía no tiene WhatsApp para pedidos. Muestre esta lista en el local.</p>
            @endif
            <button type="button" id="vaciarPedido" class="w-full text-sm font-semibold text-gray-500">Vaciar pedido</button>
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

    function pintar() {
        const items = Object.values(pedido), cant = items.reduce((a, x) => a + x.q, 0), total = items.reduce((a, x) => a + x.q * x.p, 0);
        $('barraPedido').hidden = !cant;
        $('pCant').textContent = cant; $('pCantTxt').textContent = cant === 1 ? 'artículo' : 'artículos';
        $('pTotal').textContent = din(total); $('pTotal2').textContent = din(total);
        $('listaPedido').innerHTML = items.length ? items.map(x => `<li class="flex items-center gap-3 py-3">
            ${x.f ? `<img src="${esc(x.f)}" alt="" class="size-12 shrink-0 rounded-lg object-cover">` : '<span class="foto-fondo size-12 shrink-0 rounded-lg"></span>'}
            <div class="min-w-0 flex-1"><p class="truncate text-sm font-semibold">${esc(x.n)}</p><p class="text-xs text-gray-500 tabular-nums">${din(x.p)} c/u</p></div>
            <div class="flex items-center rounded-full bg-gray-100"><button type="button" data-menos="${x.id}" class="grid size-9 place-items-center text-lg font-bold" aria-label="Menos">−</button><b class="w-7 text-center tabular-nums">${x.q}</b><button type="button" data-mas="${x.id}" class="grid size-9 place-items-center text-lg font-bold" aria-label="Más">+</button></div></li>`).join('')
            : '<li class="py-10 text-center text-gray-400">Su pedido está vacío.</li>';
        document.querySelectorAll('[data-en-pedido]').forEach(el => { const x = pedido[el.dataset.enPedido]; el.textContent = x ? x.q : ''; el.hidden = !x; });
    }
    function agregar(d, n = 1) {
        const id = String(d.id);
        pedido[id] = pedido[id] || { id, n: d.n, p: +d.p, f: d.f || '', q: 0 };
        pedido[id].q = Math.max(0, Math.min(999, pedido[id].q + n));
        if (!pedido[id].q) delete pedido[id];
        guardar(); pintar();
    }
    window.catalogoAgregar = agregar;
    document.addEventListener('click', e => {
        const a = e.target.closest('[data-agregar]');
        if (a) { e.preventDefault(); const d = JSON.parse(a.dataset.agregar); agregar(d, +(document.getElementById('cantDetalle')?.value || 1) || 1);
            a.classList.add('scale-95'); setTimeout(() => a.classList.remove('scale-95'), 150); return; }
        const m = e.target.closest('[data-mas]'), me = e.target.closest('[data-menos]');
        if (m) agregar(pedido[m.dataset.mas], 1); if (me) agregar(pedido[me.dataset.menos], -1);
    });
    $('abrirPedido').onclick = () => { $('panelPedido').hidden = false; };
    $('cerrarPedido').onclick = () => { $('panelPedido').hidden = true; };
    $('panelPedido').addEventListener('click', e => { if (e.target === $('panelPedido')) $('panelPedido').hidden = true; });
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
