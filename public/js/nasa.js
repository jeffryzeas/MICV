/* Módulo NASA de Mi CV. Todo el contenido externo se pinta con nodos DOM (textContent), nunca con innerHTML. */
(() => {
    'use strict';
    const raiz = document.querySelector('[data-nasa]');
    if (!raiz) return;
    const pagina = raiz.dataset.nasa;
    const API = raiz.dataset.api;
    const ESTA = raiz.dataset.base;
    const csrf = () => document.querySelector('meta[name=csrf-token]')?.content || '';

    // ───────── utilidades
    const NS = 'http://www.w3.org/2000/svg';
    function h(tag, attrs = {}, ...hijos) {
        const e = tag.startsWith('svg:') ? document.createElementNS(NS, tag.slice(4)) : document.createElement(tag);
        for (const [k, v] of Object.entries(attrs || {})) {
            if (v === null || v === undefined || v === false) continue;
            if (k === 'class') e.setAttribute('class', v);
            else if (k === 'text') e.textContent = v;
            else if (k.startsWith('on') && typeof v === 'function') e.addEventListener(k.slice(2), v);
            else if (k === 'style' && typeof v === 'object') Object.assign(e.style, v);
            else e.setAttribute(k, v === true ? '' : v);
        }
        for (const c of hijos.flat()) if (c !== null && c !== undefined && c !== false) e.append(c instanceof Node ? c : document.createTextNode(String(c)));
        return e;
    }
    const plantilla = document.getElementById('nasa-iconos')?.content;
    const ic = (n, cls = 'size-4') => {
        const s = plantilla?.querySelector(`[data-i="${n}"] svg`);
        const c = s ? s.cloneNode(true) : document.createElementNS(NS, 'svg');
        c.setAttribute('class', cls);
        return c;
    };
    const $ = (sel, base = document) => base.querySelector(sel);
    const num = (n, d = 0) => (n === null || n === undefined || Number.isNaN(+n)) ? '—' : (+n).toLocaleString('es-CR', { maximumFractionDigits: d, minimumFractionDigits: 0 });
    const fFecha = (s, conHora = false) => {
        if (!s) return '—';
        const d = new Date(String(s).replace(' ', 'T').replace(/Z?$/, String(s).includes('T') || String(s).includes(' ') ? '' : 'T12:00:00'));
        if (Number.isNaN(d.getTime())) return String(s);
        return d.toLocaleDateString('es-CR', { day: 'numeric', month: 'short', year: 'numeric', ...(conHora ? { hour: 'numeric', minute: '2-digit' } : {}) });
    };
    const hoyISO = () => new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10);
    const sumarDias = (iso, n) => { const d = new Date(iso + 'T12:00:00'); d.setDate(d.getDate() + n); return d.toISOString().slice(0, 10); };

    async function api(ruta, params = {}) {
        const u = new URL(API + ruta, location.origin);
        for (const [k, v] of Object.entries(params)) if (v !== '' && v !== null && v !== undefined) u.searchParams.set(k, v);
        const r = await fetch(u, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
        let j = {};
        try { j = await r.json(); } catch { /* */ }
        if (r.status === 429) throw new Error('Demasiadas consultas seguidas. Espere un minuto.');
        if (!r.ok || j.ok === false) throw new Error(j.message || 'No se pudo cargar la información de la NASA.');
        return j;
    }
    const cargando = (caja, txt = 'Conectando con la NASA…') => caja.replaceChildren(h('div', { class: 'nasa-cargando' }, h('span', { class: 'inline-flex items-center gap-2' }, h('span', { class: 'size-4 animate-spin rounded-full border-2 border-oro-500 border-t-transparent' }), txt)));
    const error = (caja, e, reintentar) => caja.replaceChildren(h('div', { class: 'nasa-error flex flex-wrap items-center justify-between gap-3' }, h('span', {}, e.message || String(e)), reintentar ? h('button', { class: 'nasa-btn chico', type: 'button', onclick: reintentar }, 'Reintentar') : null));
    const avisoViejo = (j) => j && j.desactualizado ? h('p', { class: 'nasa-aviso-viejo' }, 'La NASA no respondió: se muestran los últimos datos guardados.') : null;
    const toast = (t) => window.Swal ? Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: t, timer: 1800, showConfirmButton: false }) : null;

    // ───────── favoritos
    let favs = new Set();
    const cargarFavs = fetch(API + '/favoritos', { headers: { Accept: 'application/json' }, credentials: 'same-origin' }).then(r => r.ok ? r.json() : []).then(l => (favs = new Set(l))).catch(() => {});
    function botonFav(dato) {
        const clave = dato.tipo + ':' + dato.ref;
        const b = h('button', { type: 'button', class: 'nasa-fav' + (favs.has(clave) ? ' si' : ''), title: 'Guardar en favoritos', 'aria-label': 'Guardar en favoritos', 'aria-pressed': String(favs.has(clave)) }, ic('star'));
        cargarFavs.then(() => { b.classList.toggle('si', favs.has(clave)); b.setAttribute('aria-pressed', String(favs.has(clave))); });
        b.addEventListener('click', async (e) => {
            e.stopPropagation(); e.preventDefault();
            b.disabled = true;
            try {
                const r = await fetch(API + '/favoritos', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf() }, body: JSON.stringify(dato) });
                const j = await r.json();
                if (!r.ok) throw new Error(j.message || 'No se pudo guardar.');
                j.favorito ? favs.add(clave) : favs.delete(clave);
                b.classList.toggle('si', j.favorito); b.setAttribute('aria-pressed', String(j.favorito));
                toast(j.favorito ? 'Guardado en favoritos' : 'Quitado de favoritos');
            } catch (er) { window.jzAlerta?.({ icon: 'error', title: er.message }); }
            b.disabled = false;
        });
        return b;
    }

    // ───────── visor de pantalla completa
    function visor({ titulo, imagen, video, audio, texto, enlace, descarga }) {
        const cerrar = () => { v.remove(); document.removeEventListener('keydown', tecla); };
        const tecla = (e) => e.key === 'Escape' && cerrar();
        const escena = h('div', { class: 'nasa-visor-escena', onclick: (e) => e.target === escena && cerrar() });
        if (video) escena.append(h('video', { src: video, controls: true, autoplay: true, playsinline: true, preload: 'metadata' }));
        else if (audio) escena.append(h('div', { class: 'absolute inset-0 grid place-items-center' }, h('audio', { src: audio, controls: true, autoplay: true })));
        else if (imagen) {
            const im = h('img', { src: imagen, alt: titulo || '' });
            im.addEventListener('click', (e) => { im.classList.toggle('zoom'); const r = im.getBoundingClientRect(); im.style.transformOrigin = `${((e.clientX - r.left) / r.width) * 100}% ${((e.clientY - r.top) / r.height) * 100}%`; });
            escena.append(im);
        }
        const acc = h('div', { class: 'flex flex-wrap gap-2' },
            descarga ? h('a', { class: 'nasa-btn chico', href: descarga, target: '_blank', rel: 'noopener' }, ic('download'), 'Original') : null,
            enlace ? h('a', { class: 'nasa-btn chico', href: enlace, target: '_blank', rel: 'noopener' }, ic('external-link'), 'Ver en la NASA') : null,
            h('button', { type: 'button', class: 'nasa-btn chico', onclick: cerrar, 'aria-label': 'Cerrar' }, ic('x')));
        const v = h('div', { class: 'nasa-visor', role: 'dialog', 'aria-modal': 'true', 'aria-label': titulo || 'Visor' },
            h('div', { class: 'nasa-visor-top' }, h('strong', { class: 'min-w-0 truncate' }, titulo || ''), acc), escena,
            texto ? h('div', { class: 'nasa-visor-pie' }, texto) : null);
        document.body.append(v);
        document.addEventListener('keydown', tecla);
        acc.lastChild.focus();
    }

    // ───────── gráficas SVG sencillas
    function barras(datos, { alto = 160, color = '#c9971f', etiqueta = (d) => d.x, valor = (d) => d.y, titulo = (d) => `${d.x}: ${d.y}` } = {}) {
        const max = Math.max(1, ...datos.map(valor));
        const cada = Math.ceil(datos.length / 14);
        return h('div', { class: 'nasa-barras', role: 'img', 'aria-label': datos.map(titulo).join('; ') },
            datos.map((d, i) => {
                const v = valor(d);
                return h('div', { class: 'nasa-barra-col', title: titulo(d) },
                    h('div', { class: 'nasa-barra-zona', style: { height: alto + 'px' } }, h('span', { style: { height: (v > 0 ? Math.max(2, v / max * 100) : 0) + '%', background: typeof color === 'function' ? color(d) : color } })),
                    h('small', {}, i % cada === 0 ? etiqueta(d) : '\u00a0'));
            }));
    }
    function barrasH(pares, { color = '#38bdf8' } = {}) {
        const max = Math.max(1, ...pares.map(p => p[1]));
        return h('div', { class: 'grid gap-2' }, pares.map(([k, v]) => h('div', { class: 'grid grid-cols-[minmax(0,10rem)_1fr_auto] items-center gap-2 text-xs' },
            h('span', { class: 'truncate text-slate-300', title: k }, k),
            h('span', { class: 'h-2.5 overflow-hidden rounded-full bg-white/5' }, h('span', { class: 'block h-full rounded-full', style: { width: (v / max * 100) + '%', background: color } })),
            h('strong', { class: 'tabular-nums text-white' }, num(v)))));
    }
    const kpi = (titulo, valor, sub, cls = '') => h('div', { class: 'nasa-kpi ' + cls }, h('small', {}, titulo), h('strong', {}, valor), sub ? h('span', {}, sub) : null);

    // ───────── Foto del día (APOD)
    function pintarApod(caja, foto, opciones = {}) {
        const media = h('div', { class: 'nasa-hero-media' });
        if (foto.tipo === 'video' && foto.video) {
            if (foto.video.tipo === 'mp4') media.append(h('video', { src: foto.video.embed, controls: true, playsinline: true, poster: foto.imagen || null }));
            else media.append(h('iframe', { src: foto.video.embed, title: foto.titulo, allow: 'autoplay; encrypted-media; picture-in-picture; fullscreen', allowfullscreen: true, loading: 'lazy', referrerpolicy: 'strict-origin-when-cross-origin' }));
        } else if (foto.imagen) {
            const im = h('img', { src: foto.imagen, alt: foto.titulo, decoding: 'async' });
            im.addEventListener('click', () => visor({ titulo: foto.titulo, imagen: foto.hd || foto.imagen, texto: foto.explicacion, enlace: foto.enlace, descarga: foto.hd }));
            media.append(im);
        } else {
            media.append(h('div', { class: 'absolute inset-0 grid place-items-center p-6 text-center text-slate-400' }, 'Este día la NASA publicó un video que solo se puede ver en su sitio.'));
        }
        if (opciones.fav !== false) media.append(botonFav({ tipo: 'apod', ref: foto.id, titulo: foto.titulo, imagen: foto.imagen || null, enlace: foto.enlace || null, datos: { fecha: foto.fecha } }));
        const traducir = 'https://translate.google.com/?sl=en&tl=es&op=translate&text=' + encodeURIComponent((foto.titulo + '\n\n' + foto.explicacion).slice(0, 4500));
        const compartir = async () => {
            const url = ESTA + '/foto-del-dia?fecha=' + foto.fecha;
            try { if (navigator.share) await navigator.share({ title: foto.titulo, url }); else { await navigator.clipboard.writeText(url); toast('Enlace copiado'); } } catch { /* cancelado */ }
        };
        const txt = h('div', { class: 'nasa-hero-txt' },
            h('span', { class: 'nasa-fecha' }, foto.fecha ? fFecha(foto.fecha) : ''),
            h('h2', {}, foto.titulo),
            foto.credito ? h('p', { class: 'nasa-credito' }, '© ', foto.credito) : null,
            h('div', { class: 'nasa-texto' }, foto.explicacion || ''),
            h('div', { class: 'nasa-acciones' },
                foto.hd ? h('button', { type: 'button', class: 'nasa-btn pri chico', onclick: () => visor({ titulo: foto.titulo, imagen: foto.hd, texto: foto.explicacion, enlace: foto.enlace, descarga: foto.hd }) }, ic('maximize'), 'Ver en HD') : null,
                foto.hd ? h('a', { class: 'nasa-btn chico', href: foto.hd, target: '_blank', rel: 'noopener' }, ic('download'), 'Descargar') : null,
                h('a', { class: 'nasa-btn chico', href: traducir, target: '_blank', rel: 'noopener' }, ic('languages'), 'Traducir'),
                h('button', { type: 'button', class: 'nasa-btn chico', onclick: compartir }, ic('share-2'), 'Compartir'),
                foto.enlace ? h('a', { class: 'nasa-btn chico', href: foto.enlace, target: '_blank', rel: 'noopener' }, ic('external-link'), 'NASA') : null));
        caja.replaceChildren(h('div', { class: 'nasa-hero' }, media, txt));
    }
    function tarjetaApod(f, alClic) {
        const img = h('div', { class: 'nasa-tarjeta-img' }, f.imagen ? h('img', { src: f.imagen, alt: '', loading: 'lazy', decoding: 'async' }) : h('div', { class: 'grid size-full place-items-center text-slate-500' }, ic('video', 'size-8')), f.tipo === 'video' ? h('span', { class: 'nasa-play' }, ic('play', 'size-5')) : null);
        const t = h('button', { type: 'button', class: 'nasa-tarjeta w-full', onclick: () => alClic(f) }, img, h('div', { class: 'nasa-tarjeta-txt' }, h('strong', {}, f.titulo), h('small', {}, fFecha(f.fecha))));
        const w = h('div', { class: 'relative' }, t, botonFav({ tipo: 'apod', ref: f.id, titulo: f.titulo, imagen: f.imagen || null, enlace: f.enlace || null, datos: { fecha: f.fecha } }));
        return w;
    }

    const paginas = {};

    paginas.index = () => {
        const hero = $('#nasa-hero');
        cargando(hero, 'Trayendo la foto astronómica de hoy…');
        api('/inicio/apod').then(j => pintarApod(hero, j.foto)).catch(e => error(hero, e, () => paginas.index()));
        const datos = {
            asteroides: (j) => `${num(j.hoy?.total)} pasan cerca hoy · ${num(j.resumen?.peligrosos)} potencialmente peligrosos esta semana`,
            eventos: (j) => `${num(j.total)} eventos naturales activos · ${(j.por_categoria || []).map(c => c.nombre).slice(0, 2).join(', ')}`,
            clima: (j) => `${num(j.llamaradas)} llamaradas en 7 días${j.mas_fuerte ? ' · máx. ' + j.mas_fuerte.clase : ''} · Kp máx. ${j.kp_max ?? '—'}`,
            exoplanetas: (j) => `${num(j.total)} planetas confirmados · ${num(j.este_anio)} este año`,
        };
        for (const [k, f] of Object.entries(datos)) {
            const el = document.querySelector(`[data-dato="${k}"]`);
            if (!el) continue;
            api('/inicio/' + k).then(j => (el.textContent = f(j))).catch(() => (el.textContent = 'Sin datos por ahora'));
        }
    };

    paginas.apod = () => {
        const hero = $('#apod-hero'), fecha = $('#apod-fecha'), arch = $('#apod-archivo');
        const max = hoyISO();
        fecha.max = max;
        let actual = null;
        const mostrar = (j) => {
            actual = j.foto;
            pintarApod(hero, j.foto);
            hero.prepend(avisoViejo(j) || '');
            if (j.foto.fecha) { fecha.value = j.foto.fecha; history.replaceState(null, '', '?fecha=' + j.foto.fecha); }
            $('#apod-sig').disabled = !j.foto.fecha || j.foto.fecha >= max;
        };
        const ir = (params) => { cargando(hero); hero.scrollIntoView({ behavior: 'smooth', block: 'start' }); return api('/apod', params).then(mostrar).catch(e => error(hero, e, () => ir(params))); };
        $('#apod-hoy').onclick = () => ir({ modo: 'hoy' });
        $('#apod-azar').onclick = () => ir({ modo: 'azar' });
        $('#apod-ant').onclick = () => actual?.fecha && ir({ modo: 'fecha', fecha: sumarDias(actual.fecha, -1) });
        $('#apod-sig').onclick = () => actual?.fecha && ir({ modo: 'fecha', fecha: sumarDias(actual.fecha, 1) });
        fecha.onchange = () => fecha.value && ir({ modo: 'fecha', fecha: fecha.value });
        const q = new URLSearchParams(location.search).get('fecha');
        ir(q ? { modo: 'fecha', fecha: q } : { modo: 'hoy' });

        // Archivo: recientes, rango o búsqueda
        let modo = 'lista', pag = 1;
        const grid = h('div', { class: 'nasa-galeria' }), pie = h('div', { class: 'mt-4 flex justify-center' });
        arch.replaceChildren(grid, pie);
        const verEnHero = (f) => { actual = f; pintarApod(hero, f); fecha.value = f.fecha || ''; hero.scrollIntoView({ behavior: 'smooth' }); };
        async function cargar(reiniciar) {
            if (reiniciar) { pag = 1; grid.replaceChildren(); }
            pie.replaceChildren(h('span', { class: 'nasa-sub' }, 'Cargando…'));
            const p = { modo, pagina: pag };
            if (modo === 'rango') Object.assign(p, { desde: $('#apod-desde').value, hasta: $('#apod-hasta').value });
            if (modo === 'buscar') p.q = $('#apod-q').value.trim();
            try {
                const j = await api('/apod', p);
                if (!j.fotos.length && pag === 1) grid.replaceChildren(h('p', { class: 'nasa-sub col-span-full' }, 'No se encontraron fotos.'));
                j.fotos.forEach(f => grid.append(tarjetaApod(f, verEnHero)));
                pie.replaceChildren(j.pagina < j.paginas ? h('button', { type: 'button', class: 'nasa-btn', onclick: () => { pag++; cargar(false); } }, 'Ver más fotos', h('span', { class: 'nasa-sub' }, ` (página ${j.pagina} de ${num(j.paginas)})`)) : h('span', { class: 'nasa-sub' }, j.total ? `${num(j.total)} fotos` : ''));
            } catch (e) { error(pie, e, () => cargar(false)); }
        }
        document.querySelectorAll('[data-apod-modo]').forEach(b => b.addEventListener('click', () => {
            modo = b.dataset.apodModo;
            document.querySelectorAll('[data-apod-modo]').forEach(x => x.classList.toggle('activo', x === b));
            document.querySelectorAll('[data-apod-panel]').forEach(x => (x.hidden = x.dataset.apodPanel !== modo));
            if (modo === 'lista') cargar(true);
        }));
        $('#apod-hasta').value = max; $('#apod-desde').value = sumarDias(max, -13);
        $('#apod-rango-ir').onclick = () => cargar(true);
        $('#apod-buscar-form').onsubmit = (e) => { e.preventDefault(); cargar(true); };
        cargar(true);
    };

    // ───────── Asteroides
    function orbitaSvg(lista) {
        const tam = 520, c = tam / 2, maxLD = Math.max(80, ...lista.map(a => a.distancia_lunar));
        const radio = (ld) => 26 + (Math.log10(1 + ld) / Math.log10(1 + maxLD)) * (c - 40);
        const s = h('svg:svg', { viewBox: `0 0 ${tam} ${tam}`, class: 'size-full', role: 'img', 'aria-label': 'Distancia de cada asteroide a la Tierra (escala logarítmica)' });
        const defs = h('svg:defs', {}, h('svg:radialGradient', { id: 'tierraG' }, h('svg:stop', { offset: '0%', 'stop-color': '#60a5fa' }), h('svg:stop', { offset: '100%', 'stop-color': '#1e3a8a' })));
        s.append(defs);
        [1, 10, 50, maxLD > 100 ? 100 : null].filter(Boolean).forEach(ld => {
            s.append(h('svg:circle', { cx: c, cy: c, r: radio(ld), fill: 'none', stroke: ld === 1 ? '#c9971f' : 'rgba(148,163,184,.25)', 'stroke-dasharray': ld === 1 ? '' : '4 6' }));
            s.append(h('svg:text', { x: c + 4, y: c - radio(ld) - 4, text: ld === 1 ? 'Órbita de la Luna' : ld + ' veces la distancia a la Luna' }));
        });
        s.append(h('svg:circle', { cx: c, cy: c, r: 14, fill: 'url(#tierraG)' }));
        const tip = h('div', { class: 'nasa-orb-tooltip', hidden: true });
        lista.forEach((a, i) => {
            const ang = (i / lista.length) * Math.PI * 2 + (a.cuando % 1000) / 160;
            const r = radio(a.distancia_lunar), x = c + Math.cos(ang) * r, y = c + Math.sin(ang) * r;
            const rr = Math.max(2.5, Math.min(11, Math.log10(Math.max(10, a.diametro_max)) * 2.6));
            const p = h('svg:circle', { cx: x, cy: y, r: rr, fill: a.peligroso ? '#f87171' : '#38bdf8', 'fill-opacity': 0.85, stroke: '#0b1430', class: 'cursor-pointer transition hover:opacity-100' });
            p.addEventListener('mouseenter', () => { tip.hidden = false; tip.textContent = `${a.nombre} · ${num(a.distancia_lunar, 1)} DL · ${num(a.diametro_min)}–${num(a.diametro_max)} m`; tip.style.left = (x / tam * 100) + '%'; tip.style.top = (y / tam * 100) + '%'; });
            p.addEventListener('mouseleave', () => (tip.hidden = true));
            p.addEventListener('click', () => detalleAsteroide(a.id));
            s.append(p);
        });
        return h('div', { class: 'nasa-orbita mx-auto' }, s, tip);
    }
    async function detalleAsteroide(id) {
        const cuerpo = h('div', { class: 'nasa-cargando' }, 'Consultando la órbita…');
        visorPanel('Asteroide', cuerpo);
        try {
            const a = await api('/asteroides/detalle', { id });
            const o = a.orbita || {};
            cuerpo.replaceWith(h('div', { class: 'grid gap-4' },
                h('div', { class: 'flex flex-wrap items-center gap-2' }, h('h3', { class: 'text-xl font-bold text-white' }, a.nombre_completo || a.nombre), a.peligroso ? h('span', { class: 'nasa-etq rojo' }, ic('shield-alert', 'size-3'), 'Potencialmente peligroso') : h('span', { class: 'nasa-etq verde' }, 'Sin riesgo conocido'), a.sentry ? h('span', { class: 'nasa-etq oro' }, 'En la lista de vigilancia Sentry') : null),
                h('div', { class: 'nasa-kpis' }, kpi('Tamaño estimado', `${num(a.diametro_min)}–${num(a.diametro_max)} m`), kpi('Órbita alrededor del Sol', o.periodo_dias ? num(o.periodo_dias / 365.25, 2) + ' años' : '—', o.clase_descripcion || o.clase || ''), kpi('Inclinación', o.inclinacion !== null ? num(o.inclinacion, 1) + '°' : '—'), kpi('Excentricidad', num(o.excentricidad, 3), 'Qué tan alargada es la órbita')),
                h('div', { class: 'grid gap-4 md:grid-cols-2' },
                    h('div', {}, h('h4', { class: 'nasa-h2' }, 'Próximos acercamientos a la Tierra'), a.proximos?.length ? h('div', { class: 'nasa-lista' }, a.proximos.map(p => h('div', { class: 'nasa-item' }, h('span', { class: 'nasa-punto bg-sky-400' }), h('div', {}, h('strong', { class: 'text-white' }, fFecha(p.fecha)), h('p', { class: 'nasa-sub' }, `${num(p.distancia_lunar, 1)} veces la distancia a la Luna · ${num(p.velocidad_kms, 1)} km/s`))))) : h('p', { class: 'nasa-sub' }, 'No tiene acercamientos futuros registrados.')),
                    h('div', {}, h('h4', { class: 'nasa-h2' }, 'Observación'), h('p', { class: 'nasa-sub' }, `Primera: ${o.primera_observacion || '—'} · Última: ${o.ultima_observacion || '—'} · ${num(o.observaciones)} observaciones`), h('p', { class: 'nasa-sub mt-2' }, `Perihelio ${num(o.perihelio_au, 2)} UA · Afelio ${num(o.afelio_au, 2)} UA (1 UA = distancia Tierra-Sol)`), a.jpl ? h('a', { class: 'nasa-btn chico mt-3', href: a.jpl, target: '_blank', rel: 'noopener' }, ic('external-link'), 'Ficha en el JPL') : null)),
                botonFavInline({ tipo: 'asteroide', ref: a.id, titulo: a.nombre, enlace: a.jpl, datos: { peligroso: a.peligroso } })));
        } catch (e) { error(cuerpo, e); }
    }
    function botonFavInline(dato) {
        const b = botonFav(dato);
        b.className = b.className.replace('nasa-fav', 'nasa-fav !static !size-auto !rounded-xl px-3 py-2 gap-2 inline-flex w-fit');
        b.append(' Favorito');
        return b;
    }
    function visorPanel(titulo, contenido) {
        const cerrar = () => { v.remove(); document.removeEventListener('keydown', tecla); };
        const tecla = (e) => e.key === 'Escape' && cerrar();
        const v = h('div', { class: 'nasa-visor !bg-black/80 p-3 sm:p-8', role: 'dialog', 'aria-modal': 'true', onclick: (e) => e.target === v && cerrar() },
            h('div', { class: 'nasa mx-auto w-full max-w-4xl !m-0 max-h-full overflow-y-auto !rounded-2xl border border-white/10 !min-h-0' },
                h('div', { class: 'mb-4 flex items-center justify-between gap-3' }, h('span', { class: 'nasa-fecha' }, titulo), h('button', { type: 'button', class: 'nasa-btn chico', onclick: cerrar, 'aria-label': 'Cerrar' }, ic('x'))), contenido));
        document.body.append(v);
        document.addEventListener('keydown', tecla);
    }

    paginas.asteroides = () => {
        const caja = $('#ast-contenido');
        let inicio = hoyISO();
        const tabs = document.querySelectorAll('[data-ast]');
        const vistas = {
            async semana() {
                cargando(caja, 'Consultando asteroides de la semana…');
                try {
                    const j = await api('/asteroides/semana', { inicio });
                    const r = j.resumen;
                    let orden = 'cuando', asc = true;
                    const cuerpoTabla = h('tbody');
                    const pintarTabla = () => {
                        const l = [...j.asteroides].sort((a, b) => (a[orden] > b[orden] ? 1 : -1) * (asc ? 1 : -1));
                        cuerpoTabla.replaceChildren(...l.map(a => h('tr', { class: 'cursor-pointer', onclick: () => detalleAsteroide(a.id) },
                            h('td', {}, h('strong', { class: 'text-white' }, a.nombre), a.peligroso ? h('span', { class: 'nasa-etq rojo ml-2' }, 'Peligroso') : null),
                            h('td', {}, fFecha(a.fecha, true)), h('td', { class: 'tabular-nums' }, num(a.distancia_lunar, 1)), h('td', { class: 'tabular-nums' }, num(a.distancia_km)),
                            h('td', { class: 'tabular-nums' }, `${num(a.diametro_min)}–${num(a.diametro_max)} m`), h('td', { class: 'tabular-nums' }, num(a.velocidad_kmh)))));
                    };
                    const th = (t, k) => h('th', { class: 'cursor-pointer select-none', onclick: () => { asc = orden === k ? !asc : true; orden = k; pintarTabla(); } }, t);
                    pintarTabla();
                    caja.replaceChildren(
                        avisoViejo(j) || '',
                        h('div', { class: 'mb-4 flex flex-wrap items-center justify-between gap-2' },
                            h('div', { class: 'flex gap-2' }, h('button', { type: 'button', class: 'nasa-btn chico', onclick: () => { inicio = sumarDias(inicio, -7); vistas.semana(); } }, ic('chevron-left'), 'Semana anterior'), h('button', { type: 'button', class: 'nasa-btn chico', onclick: () => { inicio = sumarDias(inicio, 7); vistas.semana(); } }, 'Siguiente', ic('chevron-right'))),
                            h('span', { class: 'nasa-sub' }, `Del ${fFecha(j.desde)} al ${fFecha(j.hasta)}`)),
                        h('div', { class: 'nasa-kpis mb-4' }, kpi('Pasan cerca', num(r.total), 'objetos esta semana', 'cian'), kpi('Potencialmente peligrosos', num(r.peligrosos), 'Órbita que cruza cerca de la Tierra y más de ~140 m', 'rojo'), kpi('El más cercano', r.mas_cerca ? num(r.mas_cerca.distancia_lunar, 2) + ' DL' : '—', r.mas_cerca ? r.mas_cerca.nombre : '', 'oro'), kpi('El más rápido', r.mas_rapido ? num(r.mas_rapido.velocidad_kmh) + ' km/h' : '—', r.mas_rapido?.nombre || '')),
                        h('div', { class: 'grid gap-4 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.1fr)]' },
                            h('section', { class: 'nasa-panel' }, h('h2', {}, ic('orbit'), 'Mapa de distancias'), h('p', { class: 'nasa-sub mb-2' }, 'La Tierra al centro. Cada punto es un asteroide: rojo = potencialmente peligroso. Toque uno para ver su órbita. (DL = distancias a la Luna, escala logarítmica)'), orbitaSvg(j.asteroides)),
                            h('section', { class: 'nasa-panel' }, h('h2', {}, ic('activity'), 'Por día'), barras(j.por_dia, { etiqueta: d => fFecha(d.fecha).split(' ').slice(0, 2).join(' '), valor: d => d.total, titulo: d => `${fFecha(d.fecha)}: ${d.total} asteroides, ${d.peligrosos} peligrosos` }),
                                h('div', { class: 'nasa-tabla-scroll mt-4' }, h('table', { class: 'nasa-tabla' }, h('thead', {}, h('tr', {}, th('Nombre', 'nombre'), th('Máximo acercamiento', 'cuando'), th('Dist. lunar', 'distancia_lunar'), th('Distancia km', 'distancia_km'), th('Tamaño', 'diametro_max'), th('km/h', 'velocidad_kmh'))), cuerpoTabla)))));
                } catch (e) { error(caja, e, vistas.semana); }
            },
            async cercanos() {
                cargando(caja, 'Consultando al JPL…');
                try {
                    const j = await api('/asteroides/cercanos', { dias: 90, ld: 10 });
                    caja.replaceChildren(avisoViejo(j) || '', h('section', { class: 'nasa-panel' }, h('h2', {}, ic('orbit'), `Próximos 90 días: ${j.acercamientos.length} objetos a menos de 10 distancias lunares`),
                        h('div', { class: 'nasa-tabla-scroll' }, h('table', { class: 'nasa-tabla' }, h('thead', {}, h('tr', {}, ['Objeto', 'Fecha (UTC)', 'Dist. lunar', 'Distancia km', 'Velocidad', 'Tamaño'].map(t => h('th', {}, t)))),
                            h('tbody', {}, j.acercamientos.map(a => h('tr', {}, h('td', {}, h('strong', { class: 'text-white' }, a.nombre)), h('td', {}, a.fecha), h('td', { class: 'tabular-nums' }, h('span', { class: 'nasa-etq ' + (a.distancia_lunar < 1 ? 'rojo' : a.distancia_lunar < 3 ? 'oro' : 'cian') }, num(a.distancia_lunar, 2))), h('td', { class: 'tabular-nums' }, num(a.distancia_km)), h('td', { class: 'tabular-nums' }, num(a.velocidad_kms, 1) + ' km/s'), h('td', { class: 'tabular-nums' }, a.diametro_m ? num(a.diametro_m) + ' m' : '≈ ' + num(a.diametro_aprox_m) + ' m'))))))));
                } catch (e) { error(caja, e, vistas.cercanos); }
            },
            async bolidos() {
                cargando(caja, 'Consultando bólidos registrados…');
                try {
                    const j = await api('/asteroides/bolidos', { limite: 300 });
                    const mapa = h('div', { class: 'nasa-mapa !h-[460px]' });
                    caja.replaceChildren(avisoViejo(j) || '', h('section', { class: 'nasa-panel' }, h('h2', {}, ic('flame'), 'Bólidos: rocas espaciales que explotaron en la atmósfera'), h('p', { class: 'nasa-sub mb-3' }, 'Cada círculo es un bólido detectado por sensores del gobierno de EE. UU.; el tamaño indica la energía del impacto (kilotones de TNT).'), mapa,
                        h('div', { class: 'nasa-tabla-scroll mt-4' }, h('table', { class: 'nasa-tabla' }, h('thead', {}, h('tr', {}, ['Fecha (UTC)', 'Energía', 'Lugar', 'Altura', 'Velocidad'].map(t => h('th', {}, t)))),
                            h('tbody', {}, j.bolidos.slice(0, 120).map(b => h('tr', {}, h('td', {}, b.fecha), h('td', { class: 'tabular-nums' }, b.impacto_kt !== null ? num(b.impacto_kt, 2) + ' kt' : '—'), h('td', { class: 'tabular-nums' }, b.lat !== null ? `${num(b.lat, 1)}°, ${num(b.lon, 1)}°` : 'Sin ubicación'), h('td', {}, b.altitud_km !== null ? num(b.altitud_km, 1) + ' km' : '—'), h('td', {}, b.velocidad_kms !== null ? num(b.velocidad_kms, 1) + ' km/s' : '—'))))))));
                    const m = mapaBase(mapa, { zoom: 2 });
                    j.bolidos.filter(b => b.lat !== null && b.lon !== null).forEach(b => {
                        L.circleMarker([b.lat, b.lon], { radius: Math.max(4, Math.min(28, 4 + Math.log10(1 + (b.impacto_kt || 0.01) * 100) * 5)), color: '#f97316', weight: 1, fillColor: '#fb923c', fillOpacity: 0.55 })
                            .bindPopup(`<b>${b.fecha}</b><br>${b.impacto_kt ?? '?'} kt · ${b.altitud_km ?? '?'} km de altura`).addTo(m);
                    });
                } catch (e) { error(caja, e, vistas.bolidos); }
            },
            async riesgo() {
                cargando(caja, 'Consultando la lista Sentry…');
                try {
                    const j = await api('/asteroides/riesgo');
                    caja.replaceChildren(avisoViejo(j) || '', h('section', { class: 'nasa-panel' }, h('h2', {}, ic('shield-alert'), `Vigilancia de impactos (Sentry): ${num(j.total)} objetos`),
                        h('p', { class: 'nasa-sub mb-3' }, 'Objetos con una probabilidad mínima de chocar con la Tierra en los próximos 100 años. Escala de Turín 0 = ningún peligro; Palermo negativo = menos riesgo que el de fondo natural. Hoy ninguno es una amenaza.'),
                        h('div', { class: 'nasa-tabla-scroll' }, h('table', { class: 'nasa-tabla' }, h('thead', {}, h('tr', {}, ['Objeto', 'Probabilidad', 'Turín', 'Palermo', 'Tamaño', 'Periodo', 'Posibles impactos'].map(t => h('th', {}, t)))),
                            h('tbody', {}, j.objetos.map(o => h('tr', {}, h('td', {}, h('strong', { class: 'text-white' }, o.nombre)), h('td', { class: 'tabular-nums' }, o.probabilidad ? '1 en ' + num(1 / o.probabilidad) : '—'), h('td', {}, h('span', { class: 'nasa-etq ' + (o.torino > 0 ? 'oro' : 'verde') }, String(o.torino))), h('td', { class: 'tabular-nums' }, num(o.palermo, 2)), h('td', { class: 'tabular-nums' }, o.diametro_m ? num(o.diametro_m) + ' m' : '—'), h('td', {}, o.periodo), h('td', { class: 'tabular-nums' }, num(o.impactos)))))))));
                } catch (e) { error(caja, e, vistas.riesgo); }
            },
        };
        tabs.forEach(t => t.addEventListener('click', () => { tabs.forEach(x => x.classList.toggle('activo', x === t)); vistas[t.dataset.ast](); }));
        vistas.semana();
    };

    // ───────── Mapa base (Leaflet)
    function mapaBase(el, { zoom = 3, centro = [12, -84] } = {}) {
        const m = L.map(el, { worldCopyJump: true, zoomControl: true, minZoom: 1, maxZoom: 9, attributionControl: true }).setView(centro, zoom);
        L.tileLayer('https://gibs.earthdata.nasa.gov/wmts/epsg3857/best/VIIRS_Black_Marble/default/2016-01-01/GoogleMapsCompatible_Level8/{z}/{y}/{x}.png', { maxNativeZoom: 8, attribution: 'NASA GIBS · Black Marble' }).addTo(m);
        setTimeout(() => m.invalidateSize(), 120);
        return m;
    }

    // ───────── Tierra en vivo
    paginas.tierra = () => {
        const capas = JSON.parse($('#tierra-capas').textContent);
        const cats = JSON.parse($('#tierra-categorias').textContent);
        const fecha = $('#tierra-fecha');
        const ayer = sumarDias(hoyISO(), -1);
        fecha.max = hoyISO(); fecha.value = ayer;
        const m = L.map('tierra-mapa', { worldCopyJump: true, minZoom: 2, maxZoom: 9 }).setView([12, -60], 3);
        let capa = null;
        const sel = $('#tierra-capa');
        const poner = () => {
            const c = capas.find(x => x.clave === sel.value) || capas[0];
            if (capa) m.removeLayer(capa);
            capa = L.tileLayer(c.url.replace('{fecha}', c.fija || fecha.value), { maxNativeZoom: c.nivel, maxZoom: 9, attribution: 'Imágenes: NASA EOSDIS GIBS', opacity: +$('#tierra-opacidad').value, bounds: [[-85, -180], [85, 180]] }).addTo(m);
            capa.bringToBack();
            $('#tierra-capa-desc').textContent = c.descripcion + (c.fija ? ' (imagen fija del ' + c.fija + ')' : '');
            fecha.disabled = !!c.fija;
        };
        sel.onchange = poner; fecha.onchange = poner;
        $('#tierra-opacidad').oninput = (e) => capa && capa.setOpacity(+e.target.value);
        $('#tierra-dia-ant').onclick = () => { fecha.value = sumarDias(fecha.value, -1); poner(); };
        $('#tierra-dia-sig').onclick = () => { if (fecha.value < hoyISO()) { fecha.value = sumarDias(fecha.value, 1); poner(); } };
        poner();
        // Eventos naturales sobre el mapa
        const grupo = L.layerGroup().addTo(m);
        const lista = $('#tierra-eventos');
        const filtro = $('#tierra-cat');
        async function eventos() {
            cargando(lista, 'Buscando eventos naturales…');
            try {
                const j = await api('/tierra/eventos', { estado: 'open', dias: 60, categoria: filtro.value });
                grupo.clearLayers();
                $('#tierra-eventos-total').textContent = `${num(j.eventos.length)} activos`;
                j.eventos.forEach(ev => {
                    if (ev.lat === null) return;
                    if (ev.trayectoria.length > 1) L.polyline(ev.trayectoria, { color: ev.color, weight: 2, opacity: 0.8, dashArray: '4 4' }).addTo(grupo);
                    const mk = L.circleMarker([ev.lat, ev.lon], { radius: 7, color: '#fff', weight: 1.5, fillColor: ev.color, fillOpacity: 0.95 }).addTo(grupo);
                    const div = document.createElement('div');
                    div.append(h('strong', {}, ev.titulo), h('br'), h('span', {}, `${ev.categoria_nombre} · ${fFecha(ev.fecha)}`), ev.magnitud ? h('div', {}, ev.magnitud) : '', ...ev.fuentes.slice(0, 2).map(s => h('div', {}, h('a', { href: s.url, target: '_blank', rel: 'noopener' }, 'Fuente: ' + s.id))));
                    mk.bindPopup(div);
                    ev._mk = mk;
                });
                lista.replaceChildren(avisoViejo(j) || '', ...j.eventos.slice(0, 150).map(ev => h('button', { type: 'button', class: 'nasa-item w-full text-left hover:border-oro-500/40', onclick: () => { if (ev.lat !== null) { m.flyTo([ev.lat, ev.lon], 6); ev._mk?.openPopup(); $('#tierra-mapa').scrollIntoView({ behavior: 'smooth', block: 'center' }); } } },
                    h('span', { class: 'nasa-punto', style: { background: ev.color } }), h('span', { class: 'min-w-0' }, h('strong', { class: 'block truncate text-sm text-white' }, ev.titulo), h('small', { class: 'nasa-sub' }, `${ev.categoria_nombre} · ${fFecha(ev.fecha)}`)))));
                if (!j.eventos.length) lista.append(h('p', { class: 'nasa-sub' }, 'No hay eventos activos en esta categoría.'));
                $('#tierra-resumen').replaceChildren(barrasH(j.por_categoria.map(c => [c.nombre, c.total]), { color: '#c9971f' }));
            } catch (e) { error(lista, e, eventos); }
        }
        filtro.onchange = eventos;
        eventos();
        // EPIC: la Tierra completa
        const epic = $('#epic'), epicFecha = $('#epic-fecha'), epicTipo = $('#epic-tipo');
        let fotos = [], idx = 0, timer = null;
        const ver = h('div', { class: 'relative mx-auto aspect-square w-full max-w-[520px] overflow-hidden rounded-full bg-black shadow-2xl shadow-sky-500/20' });
        const info = h('p', { class: 'nasa-sub text-center' });
        const tiras = h('div', { class: 'flex gap-2 overflow-x-auto pb-2' });
        const play = h('button', { type: 'button', class: 'nasa-btn chico' }, ic('play'), 'Animar el día');
        const mostrar = (i) => {
            idx = (i + fotos.length) % fotos.length; const f = fotos[idx];
            ver.replaceChildren(h('img', { src: f.imagen, alt: f.titulo, class: 'size-full cursor-zoom-in object-cover', onclick: () => visor({ titulo: 'La Tierra · ' + fFecha(f.fecha, true), imagen: f.hd, descarga: f.hd, texto: f.titulo }) }), botonFav({ tipo: 'epic', ref: f.id, titulo: 'La Tierra desde DSCOVR · ' + fFecha(f.fecha, true), imagen: f.imagen }));
            info.textContent = `${fFecha(f.fecha, true)} · centro de la foto: ${num(f.lat, 1)}°, ${num(f.lon, 1)}°`;
            [...tiras.children].forEach((t, k) => t.classList.toggle('ring-2', k === idx));
        };
        play.onclick = () => {
            if (timer) { clearInterval(timer); timer = null; play.replaceChildren(ic('play'), 'Animar el día'); return; }
            fotos.forEach(f => { const i = new Image(); i.src = f.imagen; });
            timer = setInterval(() => mostrar(idx + 1), 700);
            play.replaceChildren(ic('x'), 'Detener');
        };
        epic.replaceChildren(ver, info, h('div', { class: 'flex justify-center' }, play), tiras);
        async function cargarEpic() {
            if (timer) play.click();
            ver.replaceChildren(h('div', { class: 'nasa-cargando size-full' }, 'Trayendo fotos del satélite DSCOVR…'));
            try {
                const j = await api('/tierra/epic', { tipo: epicTipo.value, fecha: epicFecha.value });
                fotos = j.fotos;
                tiras.replaceChildren(...fotos.map((f, k) => h('button', { type: 'button', class: 'size-16 shrink-0 overflow-hidden rounded-lg ring-oro-500', onclick: () => mostrar(k), 'aria-label': fFecha(f.fecha, true) }, h('img', { src: f.mini, alt: '', loading: 'lazy', class: 'size-full object-cover' }))));
                mostrar(0);
            } catch (e) { error(ver, e, cargarEpic); }
        }
        api('/tierra/epic-fechas', { tipo: 'natural' }).then(j => {
            epicFecha.replaceChildren(h('option', { value: '' }, 'Las más recientes'), ...j.fechas.slice(0, 120).map(f => h('option', { value: f }, fFecha(f))));
        }).catch(() => {});
        epicFecha.onchange = cargarEpic; epicTipo.onchange = cargarEpic;
        cargarEpic();
    };

    // ───────── Clima espacial
    paginas.clima = () => {
        const res = $('#clima-resumen'), cont = $('#clima-lista');
        cargando(res, 'Consultando la actividad del Sol…');
        api('/clima/resumen', { dias: 30 }).then(j => {
            res.replaceChildren(
                h('div', { class: 'nasa-kpis mb-4' }, kpi('Llamaradas (30 días)', num(j.llamaradas), `${num(j.llamaradas_x)} extremas (X) · ${num(j.llamaradas_m)} fuertes (M)`, 'oro'), kpi('La más fuerte', j.mas_fuerte?.clase || '—', j.mas_fuerte ? fFecha(j.mas_fuerte.pico || j.mas_fuerte.inicio, true) : '', 'rojo'), kpi('Tormentas geomagnéticas', num(j.tormentas), j.escala_max ? 'Máxima: ' + j.escala_max : 'Sin tormentas', 'cian'), kpi('Eyecciones de masa', num(j.eyecciones), `${num(j.eyecciones_tierra)} con impacto posible en la Tierra`)),
                h('section', { class: 'nasa-panel' }, h('h2', {}, ic('activity'), 'Actividad solar por día (llamarada más fuerte)'),
                    barras(j.por_dia, { color: (d) => d.max >= 1e4 ? '#f87171' : d.max >= 1e3 ? '#fb923c' : d.max >= 1e2 ? '#c9971f' : '#475569', etiqueta: d => d.fecha.slice(8), valor: d => d.max ? Math.log10(d.max) : 0, titulo: d => `${fFecha(d.fecha)}: ${d.total} llamaradas` }),
                    h('p', { class: 'nasa-sub mt-2' }, 'Gris: sin llamaradas o débiles · dorado: clase C · naranja: clase M · rojo: clase X. Las llamaradas fuertes pueden afectar el GPS y las comunicaciones por radio; las tormentas geomagnéticas producen auroras.')));
        }).catch(e => error(res, e));
        const desde = $('#clima-desde'), hasta = $('#clima-hasta');
        hasta.value = hoyISO(); desde.value = sumarDias(hoyISO(), -30);
        let tipo = 'FLR';
        const colorClase = (c) => c.startsWith('X') ? 'rojo' : c.startsWith('M') ? 'oro' : c.startsWith('C') ? 'cian' : 'gris';
        async function cargar() {
            cargando(cont);
            try {
                const j = await api('/clima/' + tipo, { desde: desde.value, hasta: hasta.value });
                if (!j.eventos.length) return cont.replaceChildren(h('p', { class: 'nasa-sub' }, 'No hubo eventos de este tipo en esas fechas.'));
                const filas = {
                    FLR: (e) => h('div', { class: 'nasa-item' }, h('span', { class: 'nasa-etq ' + colorClase(e.clase) }, e.clase || '?'), h('div', { class: 'min-w-0 flex-1' }, h('strong', { class: 'text-white' }, e.nivel), h('p', { class: 'nasa-sub' }, `Inicio ${fFecha(e.inicio, true)} · pico ${fFecha(e.pico, true)}${e.region ? ' · región activa ' + e.region : ''}${e.ubicacion ? ' · ' + e.ubicacion : ''}`)), e.enlace ? h('a', { href: e.enlace, target: '_blank', rel: 'noopener', class: 'nasa-btn chico' }, ic('external-link')) : null),
                    GST: (e) => h('div', { class: 'nasa-item' }, h('span', { class: 'nasa-etq ' + (e.kp >= 7 ? 'rojo' : e.kp >= 6 ? 'oro' : 'cian') }, 'Kp ' + num(e.kp, 1)), h('div', { class: 'min-w-0 flex-1' }, h('strong', { class: 'text-white' }, e.escala || 'Tormenta geomagnética'), h('p', { class: 'nasa-sub' }, `Inicio ${fFecha(e.inicio, true)} · ${e.lecturas.length} lecturas del índice Kp`), h('div', { class: 'mt-2 flex h-8 items-end gap-0.5' }, e.lecturas.map(l => h('span', { class: 'w-2 rounded-sm', title: `${fFecha(l.hora, true)}: Kp ${l.kp}`, style: { height: (l.kp / 9 * 100) + '%', background: l.kp >= 7 ? '#f87171' : l.kp >= 5 ? '#c9971f' : '#38bdf8' } })))), e.enlace ? h('a', { href: e.enlace, target: '_blank', rel: 'noopener', class: 'nasa-btn chico' }, ic('external-link')) : null),
                    CME: (e) => h('div', { class: 'nasa-item' }, h('span', { class: 'nasa-etq ' + (e.hacia_tierra ? 'rojo' : 'gris') }, e.velocidad ? num(e.velocidad) + ' km/s' : '?'), h('div', { class: 'min-w-0 flex-1' }, h('strong', { class: 'text-white' }, e.hacia_tierra ? 'Puede llegar a la Tierra' : 'Eyección de masa coronal'), h('p', { class: 'nasa-sub' }, `${fFecha(e.inicio, true)}${e.tipo ? ' · tipo ' + e.tipo : ''}${e.angulo ? ' · abertura ' + e.angulo + '°' : ''}`), e.nota ? h('p', { class: 'mt-1 text-xs text-slate-400' }, e.nota) : null), e.enlace ? h('a', { href: e.enlace, target: '_blank', rel: 'noopener', class: 'nasa-btn chico' }, ic('external-link')) : null),
                    notifications: (e) => h('details', { class: 'nasa-item block' }, h('summary', { class: 'cursor-pointer' }, h('span', { class: 'nasa-etq oro mr-2' }, e.tipo), h('strong', { class: 'text-white' }, fFecha(e.inicio, true))), h('pre', { class: 'mt-2 whitespace-pre-wrap text-xs text-slate-300' }, e.texto)),
                };
                const f = filas[tipo] || ((e) => h('div', { class: 'nasa-item' }, h('strong', { class: 'text-white' }, fFecha(e.inicio, true)), h('span', { class: 'nasa-sub' }, (e.instrumentos || []).join(', ') || e.lugar || '')));
                cont.replaceChildren(avisoViejo(j) || '', h('p', { class: 'nasa-sub mb-3' }, `${num(j.eventos.length)} registros`), h('div', { class: 'nasa-lista max-h-[680px] overflow-y-auto pr-1' }, j.eventos.map(f)));
            } catch (e) { error(cont, e, cargar); }
        }
        document.querySelectorAll('[data-clima]').forEach(b => b.addEventListener('click', () => { tipo = b.dataset.clima; document.querySelectorAll('[data-clima]').forEach(x => x.classList.toggle('activo', x === b)); cargar(); }));
        $('#clima-ir').onclick = cargar;
        cargar();
    };

    // ───────── Biblioteca
    paginas.biblioteca = () => {
        const form = $('#bib-form'), grid = $('#bib-grid'), pie = $('#bib-pie'), info = $('#bib-info');
        let pag = 1;
        async function abrir(it) {
            try {
                const a = await api('/biblioteca/archivos', { id: it.id });
                visor({ titulo: it.titulo, imagen: it.tipo === 'image' ? (a.grande || it.mini) : null, video: it.tipo === 'video' ? a.video : null, audio: it.tipo === 'audio' ? a.audio : null, texto: `${it.fecha} · ${it.centro}\n\n${it.descripcion}`, descarga: a.original || a.video_hd || a.audio, enlace: 'https://images.nasa.gov/details/' + encodeURIComponent(it.id) });
            } catch (e) { window.jzAlerta?.({ icon: 'error', title: e.message }); }
        }
        const tarjeta = (it) => h('div', { class: 'relative' }, h('button', { type: 'button', class: 'nasa-tarjeta w-full', onclick: () => abrir(it) },
            h('div', { class: 'nasa-tarjeta-img' }, it.mini ? h('img', { src: it.mini, alt: '', loading: 'lazy' }) : h('div', { class: 'grid size-full place-items-center text-slate-500' }, ic(it.tipo === 'audio' ? 'music' : 'image', 'size-8')), it.tipo !== 'image' ? h('span', { class: 'nasa-play' }, ic(it.tipo === 'audio' ? 'music' : 'play', 'size-5')) : null),
            h('div', { class: 'nasa-tarjeta-txt' }, h('strong', {}, it.titulo), h('small', {}, `${it.fecha} · ${it.centro}`))),
            botonFav({ tipo: 'imagen', ref: it.id, titulo: it.titulo, imagen: it.mini || null, enlace: 'https://images.nasa.gov/details/' + encodeURIComponent(it.id), datos: { tipo: it.tipo } }));
        async function buscar(reiniciar) {
            if (reiniciar) { pag = 1; grid.replaceChildren(); }
            const p = Object.fromEntries(new FormData(form));
            if (!p.q.trim()) return;
            pie.replaceChildren(h('span', { class: 'nasa-sub' }, 'Buscando…'));
            try {
                const j = await api('/biblioteca/buscar', { ...p, pagina: pag });
                info.textContent = `${num(j.total)} resultados${j.consulta !== p.q.toLowerCase() ? ' (buscado como «' + j.consulta + '»)' : ''}`;
                j.items.forEach(it => grid.append(tarjeta(it)));
                if (!j.items.length && pag === 1) grid.replaceChildren(h('p', { class: 'nasa-sub col-span-full' }, 'Sin resultados. Pruebe con otras palabras (la biblioteca está en inglés).'));
                pie.replaceChildren(j.hay_mas ? h('button', { type: 'button', class: 'nasa-btn', onclick: () => { pag++; buscar(false); } }, 'Cargar más') : '');
                history.replaceState(null, '', '?' + new URLSearchParams(p));
            } catch (e) { error(pie, e, () => buscar(false)); }
        }
        form.onsubmit = (e) => { e.preventDefault(); buscar(true); };
        document.querySelectorAll('[data-sugerencia]').forEach(b => b.addEventListener('click', () => { form.q.value = b.dataset.sugerencia; buscar(true); }));
        const q = new URLSearchParams(location.search);
        for (const [k, v] of q) if (form[k]) form[k].value = v;
        if (!form.q.value) form.q.value = 'James Webb';
        buscar(true);
    };

    // ───────── Exoplanetas
    paginas.exoplanetas = () => {
        const res = $('#exo-resumen'), form = $('#exo-form'), lista = $('#exo-lista'), pie = $('#exo-pie');
        let pag = 1;
        cargando(res, 'Consultando el archivo de exoplanetas…');
        api('/exoplanetas/resumen').then(j => {
            const anios = Object.entries(j.por_anio).map(([x, y]) => ({ x, y }));
            res.replaceChildren(avisoViejo(j) || '',
                h('div', { class: 'nasa-kpis mb-4' }, kpi('Planetas confirmados', num(j.total), `en ${num(j.sistemas)} sistemas estelares`, 'oro'), kpi('Descubiertos este año', num(j.este_anio), '', 'cian'), kpi('Potencialmente habitables', num(j.habitables), 'Tamaño y temperatura parecidos a la Tierra', 'verde'), kpi('El más cercano', j.mas_cercano ? num(j.mas_cercano.distancia_al, 1) + ' años luz' : '—', j.mas_cercano?.nombre || '')),
                h('div', { class: 'grid gap-4 lg:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)]' },
                    h('section', { class: 'nasa-panel' }, h('h2', {}, ic('activity'), 'Descubrimientos por año'), barras(anios, { etiqueta: d => "'" + String(d.x).slice(2), valor: d => d.y, titulo: d => `${d.x}: ${d.y} planetas` })),
                    h('section', { class: 'nasa-panel' }, h('h2', {}, ic('globe'), 'Cómo se descubrieron'), barrasH(Object.entries(j.por_metodo).slice(0, 7)), h('h2', { class: 'mt-5' }, ic('orbit'), 'Qué tipo de planetas son'), barrasH(Object.entries(j.por_tipo), { color: '#c9971f' }))));
        }).catch(e => error(res, e));
        const tamano = (r) => { const px = Math.max(6, Math.min(120, Math.sqrt(r || 1) * 22)); return px; };
        function detalle(p) {
            visorPanel('Exoplaneta', h('div', { class: 'grid gap-4' },
                h('div', { class: 'flex flex-wrap items-center gap-2' }, h('h3', { class: 'text-2xl font-bold text-white' }, p.nombre), h('span', { class: 'nasa-etq cian' }, p.tipo), p.habitable ? h('span', { class: 'nasa-etq verde' }, 'Zona habitable') : null),
                h('div', { class: 'flex items-end justify-center gap-10 rounded-2xl bg-black/40 p-6' },
                    h('div', { class: 'grid justify-items-center gap-2' }, h('span', { class: 'rounded-full', style: { width: tamano(1) + 'px', height: tamano(1) + 'px', background: 'radial-gradient(circle at 30% 30%,#93c5fd,#1d4ed8)' } }), h('small', { class: 'nasa-sub' }, 'Tierra')),
                    h('div', { class: 'grid justify-items-center gap-2' }, h('span', { class: 'rounded-full', style: { width: tamano(p.radio_tierras) + 'px', height: tamano(p.radio_tierras) + 'px', background: p.temperatura_k > 700 ? 'radial-gradient(circle at 30% 30%,#fdba74,#b91c1c)' : p.radio_tierras > 4 ? 'radial-gradient(circle at 30% 30%,#fde68a,#a16207)' : 'radial-gradient(circle at 30% 30%,#a7f3d0,#0f766e)' } }), h('small', { class: 'nasa-sub' }, p.radio_tierras ? `${num(p.radio_tierras, 2)} veces la Tierra` : 'Tamaño desconocido'))),
                h('div', { class: 'nasa-kpis' }, kpi('Distancia', p.distancia_al ? num(p.distancia_al, 1) + ' años luz' : '—'), kpi('Año (órbita)', p.periodo_dias ? num(p.periodo_dias, 1) + ' días' : '—'), kpi('Temperatura', p.temperatura_c !== null ? num(p.temperatura_c) + ' °C' : '—'), kpi('Masa', p.masa_tierras ? num(p.masa_tierras, 1) + ' Tierras' : '—'), kpi('Estrella', p.estrella, p.tipo_estrella ? 'Tipo ' + p.tipo_estrella : ''), kpi('Descubierto', String(p.anio || '—'), `${p.metodo} · ${p.instalacion}`), kpi('Planetas en su sistema', num(p.planetas_sistema)), kpi('Parecido a la Tierra', p.parecido !== null ? p.parecido + ' / 100' : '—')),
                h('a', { class: 'nasa-btn chico w-fit', href: 'https://exoplanetarchive.ipac.caltech.edu/overview/' + encodeURIComponent(p.nombre), target: '_blank', rel: 'noopener' }, ic('external-link'), 'Ficha en el archivo de la NASA'),
                botonFavInline({ tipo: 'exoplaneta', ref: p.nombre.slice(0, 120), titulo: p.nombre, enlace: 'https://exoplanetarchive.ipac.caltech.edu/overview/' + encodeURIComponent(p.nombre), datos: { tipo: p.tipo } })));
        }
        async function buscar(reiniciar) {
            if (reiniciar) pag = 1;
            const p = Object.fromEntries(new FormData(form));
            p.habitables = form.habitables.checked ? 1 : '';
            cargando(lista);
            try {
                const j = await api('/exoplanetas/buscar', { ...p, pagina: pag });
                lista.replaceChildren(h('div', { class: 'nasa-tabla-scroll' }, h('table', { class: 'nasa-tabla' }, h('thead', {}, h('tr', {}, ['Planeta', 'Tipo', 'Tamaño', 'Temperatura', 'Distancia', 'Descubierto'].map(t => h('th', {}, t)))),
                    h('tbody', {}, j.planetas.map(x => h('tr', { class: 'cursor-pointer', onclick: () => detalle(x) }, h('td', {}, h('strong', { class: 'text-white' }, x.nombre), x.habitable ? h('span', { class: 'nasa-etq verde ml-2' }, 'Habitable') : null), h('td', {}, x.tipo), h('td', { class: 'tabular-nums' }, x.radio_tierras ? num(x.radio_tierras, 2) + ' × Tierra' : '—'), h('td', { class: 'tabular-nums' }, x.temperatura_c !== null ? num(x.temperatura_c) + ' °C' : '—'), h('td', { class: 'tabular-nums' }, x.distancia_al ? num(x.distancia_al, 1) + ' al' : '—'), h('td', {}, `${x.anio || '—'} · ${x.metodo}`)))))));
                pie.replaceChildren(h('div', { class: 'flex flex-wrap items-center justify-between gap-2' }, h('span', { class: 'nasa-sub' }, `${num(j.total)} planetas · página ${j.pagina} de ${num(j.paginas)}`), h('div', { class: 'flex gap-2' }, h('button', { type: 'button', class: 'nasa-btn chico', disabled: j.pagina <= 1, onclick: () => { pag--; buscar(false); } }, ic('chevron-left'), 'Anterior'), h('button', { type: 'button', class: 'nasa-btn chico', disabled: j.pagina >= j.paginas, onclick: () => { pag++; buscar(false); } }, 'Siguiente', ic('chevron-right')))));
            } catch (e) { error(lista, e, () => buscar(false)); }
        }
        form.onsubmit = (e) => { e.preventDefault(); buscar(true); };
        form.querySelectorAll('select, input[type=checkbox]').forEach(x => x.addEventListener('change', () => buscar(true)));
        buscar(true);
    };

    paginas.favoritos = () => {
        document.querySelectorAll('[data-fav-quitar]').forEach(b => b.addEventListener('click', async () => {
            const dato = JSON.parse(b.dataset.favQuitar);
            const r = await fetch(API + '/favoritos', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf() }, body: JSON.stringify(dato) });
            if (r.ok) b.closest('[data-fav]').remove();
        }));
    };

    (paginas[pagina] || (() => {}))();
})();
