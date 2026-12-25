/* WhatsApp (API oficial) con el mismo diseño del chat del sistema. Todo lo que escribe el cliente se pinta como texto, nunca como HTML. */
(() => {
    'use strict';
    const W = window.WAB;
    if (!W) return;
    const $ = (id) => document.getElementById(id);
    const raiz = $('wab'), lista = $('wabLista'), hist = $('wabMensajes'), caja = $('wabItems'), texto = $('wabTexto'), conv = $('wabConv');
    const csrf = () => document.querySelector('meta[name=csrf-token]')?.content || '';
    let actual = null, ultimoId = 0, respondeA = null, ficha = null, panelAbierto = false, hayMas = false, cargados = 0, nuevosAbajo = 0, divisor = 0;
    const filtros = { filtro: 'todos', etapa: '', etiqueta: '' };
    let etiquetasUsadas = W.etiquetas || [], respuestas = W.respuestas || [];
    const vistos = new Map(); // id → { m, el }
    let contactos = [];

    // ───────── utilidades
    function h(tag, attrs = {}, ...hijos) {
        const e = document.createElement(tag);
        for (const [k, v] of Object.entries(attrs || {})) {
            if (v === null || v === undefined || v === false) continue;
            if (k === 'class') e.className = v;
            else if (k === 'text') e.textContent = v;
            else if (k.startsWith('on')) e.addEventListener(k.slice(2), v);
            else e.setAttribute(k, v === true ? '' : v);
        }
        for (const c of hijos.flat()) if (c !== null && c !== undefined && c !== false && c !== '') e.append(c instanceof Node ? c : document.createTextNode(String(c)));
        return e;
    }
    /** Ícono del sistema (copiado de la plantilla oculta de la página). */
    function ico(nombre, cls = 'size-4') {
        const t = $('wabIconos')?.content.querySelector(`[data-i="${nombre}"] svg`);
        if (!t) return h('span');
        const c = t.cloneNode(true); c.setAttribute('class', 'jz-icon ic ' + cls); return c;
    }
    const ic = (n, cls = '') => ico(n, cls);
    const boton = (cls, hijos, f, etq) => h('button', { type: 'button', class: cls, onclick: f, 'aria-label': etq, title: etq }, hijos);
    const NS = 'http://www.w3.org/2000/svg';
    const TICK = 'M10.9.7 4.6 8.1 1.8 5.4.6 6.6l4.1 4 7.4-8.6z', TICK2 = ['M15.1.7 8.8 8.1l-.9-.9-1.2 1.2 2.2 2.2 7.4-8.6z', TICK];
    /** Relojito, una palomita, dos, dos de color: igual que en el chat del sistema. */
    function marca(estado) {
        const t = { programado: 'Programado', esperando: 'Esperando que toque «Ver mensaje»', pendiente: 'Enviando', enviado: 'Enviado', entregado: 'Entregado', leido: 'Leído', fallido: 'No se envió', cancelado: 'Cancelado' }[estado];
        if (!t) return null;
        let s;
        if (['programado', 'esperando', 'pendiente'].includes(estado)) s = ic('clock', 'wa-tick pend');
        else if (['fallido', 'cancelado'].includes(estado)) s = ic('circle-alert', 'wa-tick err');
        else {
            s = document.createElementNS(NS, 'svg');
            s.setAttribute('viewBox', estado === 'enviado' ? '0 0 16 11' : '0 0 17 11'); s.setAttribute('class', 'ic wa-tick' + (estado === 'leido' ? ' leido' : ''));
            for (const d of [].concat(estado === 'enviado' ? TICK : TICK2)) { const x = document.createElementNS(NS, 'path'); x.setAttribute('d', d); x.setAttribute('fill', 'currentColor'); s.append(x); }
        }
        s.setAttribute('role', 'img'); s.setAttribute('aria-label', t); s.dataset.estado = estado;
        return s;
    }
    /** Color estable por etiqueta. */
    function colorEtq(t) {
        let n = 0; for (const ch of String(t).toLowerCase()) n = (n * 31 + ch.charCodeAt(0)) % 360;
        return `background:hsl(${n} 85% 93%);color:hsl(${n} 55% 28%)`;
    }
    const etiqueta = (t, quitar) => h('span', { class: 'wab-etq', style: colorEtq(t), title: t }, t, quitar ? h('button', { type: 'button', 'aria-label': 'Quitar etiqueta ' + t, onclick: quitar }, ico('x', 'size-3')) : null);
    const etapaChip = (e) => h('span', { class: 'wab-etapa ' + e }, W.etapas?.[e] || e);
    async function api(url, opciones = {}) {
        const r = await fetch(url, { credentials: 'same-origin', ...opciones, headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), ...(opciones.headers || {}) } });
        const j = await r.json().catch(() => ({}));
        if (!r.ok) throw Object.assign(new Error(j.message || (j.errors && Object.values(j.errors)[0]?.[0]) || 'No se pudo completar.'), { datos: j });
        return j;
    }
    let tToast = null;
    const aviso = (t, icono = 'error') => {
        const c = $('wabToast'); c.textContent = t; c.className = 'wa-toast' + (icono === 'error' ? ' error' : ''); c.hidden = false;
        // Dentro de un diálogo abierto el aviso se vería detrás: se pasa adentro.
        (document.querySelector('dialog[open]') || document.body).append(c);
        clearTimeout(tToast); tToast = setTimeout(() => { c.hidden = true; }, icono === 'error' ? 6000 : 3000);
    };
    window.jzAlerta = (o) => aviso(o.title, o.icon === 'success' || o.icon === 'info' ? 'info' : 'error');
    const hora = (iso) => new Date(iso).toLocaleTimeString('es-CR', { hour: 'numeric', minute: '2-digit' });
    const dia = (iso) => {
        const d = new Date(iso), hoy = new Date(), ayer = new Date(Date.now() - 864e5);
        if (d.toDateString() === hoy.toDateString()) return 'Hoy';
        if (d.toDateString() === ayer.toDateString()) return 'Ayer';
        return d.toLocaleDateString('es-CR', { weekday: 'long', day: 'numeric', month: 'long', year: d.getFullYear() !== hoy.getFullYear() ? 'numeric' : undefined });
    };
    const corta = (iso) => {
        if (!iso) return '';
        const d = new Date(iso);
        return d.toDateString() === new Date().toDateString() ? hora(iso) : (dia(iso) === 'Ayer' ? 'Ayer' : d.toLocaleDateString('es-CR', { day: 'numeric', month: 'short' }));
    };
    const duracion = (s) => { s = Math.max(0, Math.round(s || 0)); return Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0'); };
    const peso = (b) => (b == null ? '' : b < 1024 ? b + ' B' : b < 1048576 ? Math.round(b / 1024) + ' KB' : (b / 1048576).toFixed(1).replace('.', ',') + ' MB');
    const extDe = (n) => ((n || '').match(/\.([a-z0-9]{1,5})$/i) || [, ''])[1].toUpperCase();
    /** *negrita*, _cursiva_, ~tachado~, ```mono``` y enlaces, sin innerHTML. */
    function formato(t) {
        const frag = document.createDocumentFragment();
        String(t || '').split(/(https?:\/\/[^\s<]+)/g).forEach((parte, i) => {
            if (i % 2) { frag.append(h('a', { href: parte, target: '_blank', rel: 'noopener noreferrer nofollow', class: 'wa-link' }, parte)); return; }
            parte.split(/(```[\s\S]+?```|\*[^*\n]+\*|_[^_\n]+_|~[^~\n]+~)/g).forEach((p, j) => {
                if (!p) return;
                if (j % 2 === 0) frag.append(p);
                else if (p.startsWith('```')) frag.append(h('code', { class: 'wa-mono' }, p.slice(3, -3)));
                else frag.append(h({ '*': 'strong', _: 'em', '~': 's' }[p[0]], {}, p.slice(1, -1)));
            });
        });
        return frag;
    }
    const seg = new Intl.Segmenter('es', { granularity: 'grapheme' });
    const soloEmojis = (t) => {
        const s = (t || '').trim();
        if (!s || s.length > 24 || !/^(\p{Extended_Pictographic}|\p{Emoji_Component}|\u200d|\ufe0f|\s)+$/u.test(s) || /^[\d\s#*]+$/.test(s)) return 0;
        const n = [...seg.segment(s)].filter(x => x.segment.trim()).length;
        return n <= 3 ? n : 0;
    };
    const guardado = (k, d) => { try { return JSON.parse(localStorage.getItem(k)) ?? d; } catch { return d; } };
    const guardar = (k, v) => { try { localStorage.setItem(k, JSON.stringify(v)); } catch { /* sin almacenamiento */ } };

    // Alto real en celulares (teclado abierto) y tema claro / oscuro, compartido con el chat del sistema.
    const ajustar = () => document.documentElement.style.setProperty('--app-h', Math.round(window.visualViewport ? visualViewport.height : innerHeight) + 'px');
    window.visualViewport?.addEventListener('resize', ajustar); addEventListener('resize', ajustar); ajustar();
    function pintarTema() {
        const osc = document.documentElement.dataset.theme === 'dark';
        document.documentElement.classList.toggle('dark', osc);
        $('wabRailTema').replaceChildren(ic(osc ? 'sun' : 'moon'));
        $('wabTema').textContent = osc ? 'Tema claro' : 'Tema oscuro';
    }
    $('wabRailTema').onclick = $('wabTema').onclick = () => {
        const n = document.documentElement.dataset.theme === 'dark' ? 'claro' : 'oscuro';
        document.documentElement.dataset.theme = n === 'oscuro' ? 'dark' : 'light';
        try { localStorage.setItem('jz-tema', n); } catch { /* nada */ }
        pintarTema(); cerrarMenus();
    };
    pintarTema();

    // Menús desplegables
    function cerrarMenus() {
        document.querySelectorAll('.wa-menu, .wa-attach').forEach(m => { m.hidden = true; });
        document.querySelectorAll('[aria-haspopup=menu]').forEach(b => b.setAttribute('aria-expanded', 'false'));
        $('wabEmojis').hidden = true;
    }
    for (const [b, m] of [['wabMenuBtn', 'wabMenu'], ['wabConvMenuBtn', 'wabConvMenu'], ['wabAdjuntar', 'wabAdjMenu']]) {
        $(b).onclick = (e) => { e.stopPropagation(); const ver = $(m).hidden; cerrarMenus(); $(m).hidden = !ver; $(b).setAttribute('aria-expanded', String(ver)); };
    }
    document.addEventListener('click', (e) => { if (!e.target.closest('.wa-menu, .wa-attach, .wa-emojis')) cerrarMenus(); if (!e.target.closest('.wa-ctx, .wa-reac-bar')) cerrarContexto(); });
    document.addEventListener('keydown', (e) => {
        if (e.key !== 'Escape' || document.querySelector('dialog[open]')) return;
        if (ctx) cerrarContexto(); else if (visor) cerrarVisor(); else if (!$('wabPreview').hidden) cerrarPreview(); else cerrarMenus();
    });

    // ───────── lista de conversaciones
    function avatar(c, tam = 'md') {
        const a = h('span', { class: 'wa-av ' + tam });
        if (c?.cliente?.foto) a.append(h('img', { src: c.cliente.foto, alt: '', loading: 'lazy' }));
        else if (/^[+\d\s-]*$/.test(c?.nombre || '')) { a.classList.add('wa-av-vacio'); a.append(ic('user-round')); }
        else { a.classList.add('wa-av-letra'); a.textContent = c.nombre.trim().split(/\s+/).slice(0, 2).map(s => [...s][0]).join('').toUpperCase(); }
        return a;
    }
    const ICONO_TIPO = { image: 'camera', video: 'video', voz: 'mic', audio: 'headphones', document: 'file-text', sticker: 'sticky-note', location: 'map-pin' };
    const sinDibujo = (t) => String(t || '').replace(/^(📷|🎥|🎤|🎧|📄|📍)\s*/u, '');
    function pintarLista() {
        lista.replaceChildren(...contactos.map(c => {
            const u = c.ultimo, etqs = c.etiquetas || [];
            const prev = h('span', { class: 'wa-item-prev' }, u?.yo ? marca(u.estado) : null, u && ICONO_TIPO[u.tipo] ? ic(ICONO_TIPO[u.tipo]) : null, h('span', { class: 'wa-trunc' }, u ? sinDibujo(u.texto) : (c.cliente ? 'Cliente · ' + c.numero : c.numero)));
            const conChips = (c.etapa && c.etapa !== 'nuevo') || etqs.length;
            return h('button', { type: 'button', class: 'wa-item' + (actual?.id === c.id ? ' activo' : '') + (c.no_leidos ? ' sin-leer' : '') + (conChips ? ' con-chips' : ''), onclick: () => abrir(c.id) },
                avatar(c),
                h('span', { class: 'wa-item-cuerpo' },
                    h('span', { class: 'wa-item-arriba' }, h('span', { class: 'wa-item-nombre' }, h('span', { class: 'wa-trunc' }, c.nombre)), h('span', { class: 'wa-item-hora' }, corta(c.cuando))),
                    h('span', { class: 'wa-item-abajo' }, prev, c.no_contactar ? h('span', { class: 'wab-badge error' }, 'Baja') : null, c.fijado ? ic('pin', 'wab-pin') : null, c.no_leidos ? h('span', { class: 'wa-badge' }, c.no_leidos > 99 ? '99+' : String(c.no_leidos)) : null),
                    conChips ? h('span', { class: 'wab-etiquetas' }, c.etapa && c.etapa !== 'nuevo' ? etapaChip(c.etapa) : null, etqs.slice(0, 3).map(t => etiqueta(t))) : null));
        }));
        const filtrando = $('wabBuscar').value || filtros.filtro !== 'todos' || filtros.etapa || filtros.etiqueta;
        if (!contactos.length) lista.append(h('p', { class: 'wa-vacio-txt' }, filtrando ? 'No hay conversaciones con ese filtro.' : 'Todavía no hay conversaciones.'));
        if (filtros.filtro === 'todos' && !filtrando) {
            const n = contactos.reduce((a, c) => a + (c.no_leidos ? 1 : 0), 0);
            $('wabRailTotal').hidden = !n; $('wabRailTotal').textContent = n;
            document.title = (n ? '(' + n + ') ' : '') + 'WhatsApp · ' + W.marca;
        }
    }
    let buscarT = null;
    async function cargarLista() {
        try {
            const q = new URLSearchParams({ q: $('wabBuscar').value.trim(), filtro: filtros.filtro, etapa: filtros.etapa, etiqueta: filtros.etiqueta });
            contactos = await api(W.api + '/contactos?' + q);
            pintarLista();
        } catch { /* se reintenta en el próximo ciclo */ }
    }
    $('wabBuscar').addEventListener('input', () => { $('wabBuscarX').hidden = !$('wabBuscar').value; clearTimeout(buscarT); buscarT = setTimeout(cargarLista, 300); });
    $('wabBuscarX').onclick = () => { $('wabBuscar').value = ''; $('wabBuscarX').hidden = true; cargarLista(); };
    document.querySelectorAll('.wa-chip[data-filtro]').forEach(b => { b.onclick = () => {
        filtros.filtro = b.dataset.filtro;
        document.querySelectorAll('.wa-chip[data-filtro]').forEach(x => { x.classList.toggle('activo', x === b); x.setAttribute('aria-selected', String(x === b)); });
        cargarLista();
    }; });
    const selEtapa = $('wabFiltroEtapa'), selEtq = $('wabFiltroEtq');
    selEtapa.onchange = () => { filtros.etapa = selEtapa.value; selEtapa.classList.toggle('activo', !!selEtapa.value); cargarLista(); };
    selEtq.onchange = () => { filtros.etiqueta = selEtq.value; selEtq.classList.toggle('activo', !!selEtq.value); cargarLista(); };
    function pintarFiltroEtiquetas() {
        const v = selEtq.value;
        selEtq.replaceChildren(h('option', { value: '' }, 'Etiqueta'), ...etiquetasUsadas.map(t => h('option', { value: t, selected: t === v }, t)));
        selEtq.hidden = !etiquetasUsadas.length;
    }
    pintarFiltroEtiquetas();
    $('wabNuevoBtn').onclick = () => { const f = $('wabNuevo'); f.hidden = !f.hidden; if (!f.hidden) f.numero.focus(); };
    $('wabNuevo').onsubmit = async (e) => {
        e.preventDefault();
        try {
            const c = await api(W.api + '/contactos', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ numero: e.target.numero.value, codigo: e.target.codigo.value }) });
            e.target.reset(); e.target.hidden = true;
            await cargarLista(); abrir(c.id);
        } catch (err) { aviso(err.message); }
    };

    // ───────── un mensaje
    const TITULO = { image: 'Foto', video: 'Video', audio: 'Audio', document: 'Documento', sticker: 'Sticker', location: 'Ubicación' };
    const resumen = (m) => m.texto || (m.voz ? 'Nota de voz' : esFoto(m) ? 'Foto' : m.archivo_nombre || TITULO[m.tipo] || 'Mensaje');
    const nombreDe = (m) => (m.yo ? 'Usted' : actual?.nombre || '');
    const esFoto = (m) => m.archivo && (['image', 'sticker'].includes(m.tipo) || (m.tipo === 'template' && (m.mime || '').startsWith('image/')));
    function cita(o, alTocar) {
        const mini = o.m && esFoto(o.m) ? h('img', { src: o.m.archivo, alt: '', class: 'wa-cita-mini' }) : null;
        const tipo = o.m?.voz ? 'voz' : o.m?.tipo;
        return h('div', { class: 'wa-cita' + (o.m?.yo ? ' mia' : ''), onclick: alTocar, tabindex: alTocar ? 0 : null },
            h('div', { class: 'wa-cita-txt' }, h('strong', {}, o.titulo || (o.m ? nombreDe(o.m) : 'Mensaje anterior')), h('span', { class: 'wa-cita-linea' }, ICONO_TIPO[tipo] ? ic(ICONO_TIPO[tipo]) : null, h('span', { class: 'wa-trunc' }, o.m ? resumen(o.m) : 'Toque «Cargar mensajes anteriores» para verlo'))), mini);
    }
    const porWamid = (w) => { for (const x of vistos.values()) if (x.m.wamid === w) return x; return null; };
    function irA(x) { x.el.scrollIntoView({ block: 'center', behavior: 'smooth' }); x.el.classList.remove('destello'); void x.el.offsetWidth; x.el.classList.add('destello'); }
    function meta(m, sobre) {
        const prog = m.programado && m.estado === 'programado';
        return h('span', { class: 'wa-meta' + (sobre ? ' sobre' : '') }, h('time', { datetime: m.hora, title: new Date(m.hora).toLocaleString('es-CR') }, prog ? 'Sale el ' + new Date(m.programado).toLocaleString('es-CR', { dateStyle: 'medium', timeStyle: 'short' }) : hora(m.hora)), m.yo ? marca(m.estado) : null);
    }
    function leyenda(m, b) {
        if (!m.texto) return false;
        const e = h('span', { class: 'wa-espacio' }); e.style.width = (m.estado === 'programado' ? 190 : 62) + (m.yo ? 20 : 0) + 'px';
        b.append(h('div', { class: 'wa-texto' }, formato(m.texto), e), meta(m));
        return true;
    }
    const COLOR_DOC = { PDF: '#e5252a', DOC: '#2b579a', DOCX: '#2b579a', XLS: '#217346', XLSX: '#217346', CSV: '#217346' };
    const audios = new Set();
    function ondasDe(m) {
        if (m.ondas?.length >= 8) { const o = Array.from({ length: 40 }, (_, i) => m.ondas[Math.floor(i * m.ondas.length / 40)]), x = Math.max(10, ...o); return o.map(v => Math.max(8, Math.round(v / x * 100))); }
        let s = m.id * 9301 + 49297; return Array.from({ length: 40 }, () => ((s = (s * 9301 + 49297) % 233280), 15 + Math.round(s / 233280 * 70)));
    }
    function cuerpoAudio(m, b, art) {
        art.classList.add('con-audio');
        const lado = h('span', { class: 'wa-voz-av' + (m.voz ? '' : ' audio') }, m.voz ? [m.yo ? h('span', { class: 'wa-av sm wa-av-letra' }, W.yo) : avatar(actual, 'sm'), h('span', { class: 'wa-voz-mic' + (m.estado === 'leido' ? ' escuchado' : '') }, ic('mic'))] : ic('headphones'));
        const onda = h('div', { class: 'wa-onda', role: 'slider', 'aria-label': 'Avance', tabindex: 0 }, ondasDe(m).map(v => h('i', { style: 'height:' + v + '%' })), h('span', { class: 'wa-onda-punto' }));
        const tiempo = h('span', {}, m.duracion ? duracion(m.duracion) : m.voz ? 'Nota de voz' : 'Audio'), vel = boton('wa-voz-vel', '1×', null, 'Velocidad'); vel.hidden = true;
        const play = boton('wa-voz-play', ic('play'), null, 'Reproducir');
        const r = h('div', { class: 'wa-voz' + (m.voz ? '' : ' archivo-audio') });
        const centro = h('div', { class: 'wa-voz-centro' }, !m.voz && m.archivo_nombre ? h('div', { class: 'wa-voz-nombre wa-trunc' }, m.archivo_nombre) : null, onda, h('div', { class: 'wa-voz-pie' }, tiempo, vel));
        r.append(...(m.yo ? [play, centro, lado] : [lado, play, centro]));
        b.append(r, meta(m));
        let a = null, v = 1;
        const total = () => (a && isFinite(a.duration) && a.duration) || m.duracion || 0;
        const pintar = () => { const p = a ? Math.min(1, a.currentTime / (total() || 1)) : 0; onda.style.setProperty('--p', p); [...onda.children].forEach((x, i) => x.classList.toggle('on', i < Math.round(p * 40))); if (total()) tiempo.textContent = duracion(a && a.currentTime > 0 ? a.currentTime : total()); };
        const crear = () => {
            if (a) return a;
            a = new Audio(m.archivo); a.playbackRate = v; audios.add(a);
            a.ontimeupdate = a.onloadedmetadata = pintar;
            a.onplay = () => { for (const o of audios) if (o !== a) o.pause(); play.replaceChildren(ic('pause')); vel.hidden = false; lado.classList.add('sonando'); };
            a.onpause = () => { play.replaceChildren(ic('play')); lado.classList.remove('sonando'); };
            a.onended = () => { a.currentTime = 0; vel.hidden = true; pintar(); const s = art.nextElementSibling; if (m.voz && s?.classList.contains('con-audio')) s.querySelector('.wa-voz-play')?.click(); };
            a.onerror = () => { tiempo.textContent = 'No disponible'; r.classList.add('error'); };
            return a;
        };
        play.onclick = () => { const x = crear(); x.paused ? x.play().catch(() => aviso('No se pudo reproducir el audio.')) : x.pause(); };
        vel.onclick = () => { v = v === 1 ? 1.5 : v === 1.5 ? 2 : 1; vel.textContent = String(v).replace('.', ',') + '×'; if (a) a.playbackRate = v; };
        const saltar = (x) => { const o = crear(), rc = onda.getBoundingClientRect(), p = Math.min(1, Math.max(0, (x - rc.left) / rc.width)), ir = () => { o.currentTime = p * total(); pintar(); }; o.readyState ? ir() : o.addEventListener('loadedmetadata', ir, { once: true }); };
        onda.onpointerdown = (e) => { onda.setPointerCapture(e.pointerId); saltar(e.clientX); onda.onpointermove = (z) => saltar(z.clientX); };
        onda.onpointerup = () => { onda.onpointermove = null; };
        onda.onkeydown = (e) => { const d = { ArrowRight: 5, ArrowLeft: -5 }[e.key]; if (d) { const o = crear(); o.currentTime = Math.max(0, Math.min(total(), o.currentTime + d)); } };
    }
    function burbuja(m) {
        const art = h('article', { class: 'wa-msg ' + (m.yo ? 'out' : 'in') + (m.estado === 'cancelado' ? ' wab-cancelado' : ''), 'data-id': m.id });
        const b = h('div', { class: 'wa-burbuja' }); art.append(b);
        if (m.plantilla) b.append(h('div', { class: 'wa-aviso-sistema' }, 'Plantilla · ' + m.plantilla));
        if (m.origen === 'celular') b.append(h('div', { class: 'wa-reenviado' }, ic('smartphone'), 'Enviado desde el celular'));
        if (m.boton) b.append(h('div', { class: 'wa-reenviado' }, ic('reply'), 'Tocó un botón'));
        if (m.responde_a) { const o = porWamid(m.responde_a); b.append(cita({ m: o?.m }, o ? () => irA(o) : null)); }
        if (esFoto(m)) {
            art.classList.add('medio');
            const c = boton('wa-media', h('img', { src: m.archivo, alt: 'Foto', loading: 'lazy' }), () => verFoto(m.id), 'Ver foto');
            if (m.tipo === 'sticker') c.classList.add('wab-sticker');
            b.append(c); if (!leyenda(m, b)) { c.append(meta(m, true)); art.classList.add('sin-leyenda'); }
        } else if (m.archivo && m.tipo === 'video') {
            art.classList.add('medio');
            b.append(h('video', { src: m.archivo, controls: true, preload: 'metadata', playsinline: true, class: 'wab-vid' })); if (!leyenda(m, b)) b.append(meta(m));
        } else if (m.archivo && m.tipo === 'audio') cuerpoAudio(m, b, art);
        else if (m.archivo) {
            art.classList.add('con-doc');
            const n = m.archivo_nombre || 'Documento', x = extDe(n) || ((m.mime || '').includes('pdf') ? 'PDF' : 'DOC');
            b.append(h('a', { class: 'wa-doc', href: m.archivo, target: '_blank', rel: 'noopener', title: 'Abrir ' + n }, h('span', { class: 'wa-doc-ic', style: '--c:' + (COLOR_DOC[x] || '#5f6b7a') }, ic('file-text'), h('b', {}, x)), h('span', { class: 'wa-doc-txt' }, h('span', { class: 'wa-doc-nombre' }, n), h('small', {}, [x, peso(m.bytes)].filter(Boolean).join(' · '))), h('span', { class: 'wa-doc-bajar' }, ic('download'))));
            if (!leyenda(m, b)) b.append(meta(m));
        } else if (m.mapa) {
            art.classList.add('con-doc');
            b.append(h('a', { class: 'wa-doc', href: m.mapa, target: '_blank', rel: 'noopener' }, h('span', { class: 'wa-doc-ic', style: '--c:#1f9d55' }, ic('map-pin')), h('span', { class: 'wa-doc-txt' }, h('span', { class: 'wa-doc-nombre' }, m.texto || 'Ubicación'), h('small', {}, 'Abrir en el mapa')), h('span', { class: 'wa-doc-bajar' }, ic('external-link'))), meta(m));
        } else {
            const g = soloEmojis(m.texto);
            if (g && !m.plantilla) { art.classList.add('emoji-grande', 'e' + g); b.append(h('div', { class: 'wa-emoji-grande' }, m.texto.trim()), meta(m)); }
            else if (!leyenda(m, b)) b.append(h('div', { class: 'wa-texto wa-cursiva' }, 'Mensaje'), meta(m));
        }
        if (m.botones?.length) b.append(h('div', { class: 'wab-botones' }, m.botones.map(t => h('span', {}, t))));
        if (m.yo && m.estado === 'fallido') b.append(h('div', { class: 'wab-pie-msg error' }, h('span', {}, m.error || 'No se pudo enviar.'), h('button', { type: 'button', onclick: () => accionMensaje(m, 'reintentar') }, 'Reintentar')));
        if (m.yo && m.estado === 'esperando') b.append(h('div', { class: 'wab-pie-msg wab-espera' }, h('span', {}, 'Se envía cuando el cliente toque «Ver mensaje».'), h('button', { type: 'button', onclick: () => accionMensaje(m, 'cancelar') }, 'Cancelar envío')));
        if (m.yo && m.estado === 'programado') b.append(h('div', { class: 'wab-pie-msg' }, h('button', { type: 'button', onclick: () => accionMensaje(m, 'cancelar') }, 'Cancelar envío')));
        b.after(reacciones(m)); art.classList.toggle('con-reac', Object.keys(m.reacciones || {}).length > 0);
        interacciones(art, m, b);
        return art;
    }
    function reacciones(m) {
        const r = Object.values(m.reacciones || {}), c = h('div', { class: 'wa-reacciones' }); c.hidden = !r.length;
        if (r.length) c.append(h('button', { type: 'button', class: 'wa-reac-pill', title: Object.entries(m.reacciones).map(([q, e]) => (q === 'yo' ? 'Usted' : actual?.nombre) + ' ' + e).join(' · '), onclick: (e) => { e.stopPropagation(); if (m.reacciones.yo) reaccionar(m, null); } }, [...new Set(r)].map(e => h('span', {}, e)), r.length > 1 ? h('small', {}, String(r.length)) : null));
        return c;
    }
    function ponerReacciones(id, r) {
        const x = vistos.get(+id); if (!x || JSON.stringify(x.m.reacciones || {}) === JSON.stringify(r || {})) return;
        x.m.reacciones = r || {}; x.el.querySelector('.wa-reacciones').replaceWith(reacciones(x.m)); x.el.classList.toggle('con-reac', Object.keys(x.m.reacciones).length > 0);
    }
    async function reaccionar(m, emoji) {
        try { ponerReacciones(m.id, (await api(W.base + '/mensajes/' + m.id + '/reaccion', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ emoji }) })).reacciones); }
        catch (err) { aviso(err.message); }
    }

    // ───────── menú del mensaje, reacciones y deslizar para responder
    let ctx = null;
    function cerrarContexto() { ctx?.forEach(x => x.remove()); ctx = null; caja.querySelectorAll('.marcado').forEach(x => x.classList.remove('marcado')); }
    function colocar(n, x, y, ancla) {
        document.body.append(n);
        const r = n.getBoundingClientRect();
        if (ancla) { const a = ancla.getBoundingClientRect(); x = a.right - r.width; y = a.bottom + 4; if (x < 8) x = a.left; if (y + r.height > innerHeight - 8) y = a.top - r.height - 4; }
        n.style.left = Math.min(Math.max(8, x), innerWidth - r.width - 8) + 'px'; n.style.top = Math.max(8, Math.min(y, innerHeight - r.height - 8)) + 'px';
    }
    const puedeReaccionar = (m) => m.wamid && actual?.ventana && !actual.no_contactar;
    function barraReacciones(m, art, sola = true) {
        if (sola) cerrarContexto();
        const mia = m.reacciones?.yo, elegir = (e) => { cerrarContexto(); reaccionar(m, mia === e ? null : e); };
        const bar = h('div', { class: 'wa-reac-bar', role: 'menu' }, ['👍', '❤️', '😂', '😮', '😢', '🙏'].map(e => boton('wa-reac-op' + (mia === e ? ' activa' : ''), e, () => elegir(e), 'Reaccionar con ' + e)),
            boton('wa-reac-op mas', ic('plus'), (ev) => { ev.stopPropagation(); cerrarContexto(); const g = h('div', { class: 'wa-modal wa-modal-emoji', onclick: (z) => z.stopPropagation() }, h('div', { class: 'wa-modal-cuerpo' }, rejilla((e) => { f.remove(); reaccionar(m, e); }))), f = h('div', { class: 'wa-modal-fondo', onclick: () => f.remove() }, g); document.body.append(f); }, 'Más reacciones'));
        const b = art.querySelector('.wa-burbuja').getBoundingClientRect(); document.body.append(bar);
        const r = bar.getBoundingClientRect(); let y = b.top - r.height - 6; if (y < 60) y = b.bottom + 6;
        bar.style.left = Math.min(Math.max(8, art.classList.contains('out') ? b.right - r.width : b.left), innerWidth - r.width - 8) + 'px'; bar.style.top = Math.min(y, innerHeight - r.height - 8) + 'px';
        art.classList.add('marcado'); (ctx ??= []).push(bar);
    }
    function menuMensaje(m, art, ancla, x, y, tactil) {
        cerrarContexto();
        const op = (t, i, f) => h('button', { type: 'button', role: 'menuitem', onclick: (e) => { e.stopPropagation(); cerrarContexto(); f(); } }, ic(i), t);
        const menu = h('div', { class: 'wa-ctx', role: 'menu' }, m.wamid && !texto.disabled ? op('Responder', 'reply', () => responder(m)) : null, puedeReaccionar(m) && !tactil ? op('Reaccionar', 'smile', () => barraReacciones(m, art)) : null,
            m.texto ? op('Copiar', 'copy', () => navigator.clipboard?.writeText(m.texto).then(() => aviso('Mensaje copiado', 'info'))) : null, m.archivo ? op('Descargar', 'download', () => { const a = h('a', { href: m.archivo, download: m.archivo_nombre || '' }); document.body.append(a); a.click(); a.remove(); }) : null,
            m.texto ? op('Pasar a Notas', 'sticky-note', () => aNotas(m)) : null, m.yo && m.estado === 'fallido' ? op('Reintentar', 'refresh-cw', () => accionMensaje(m, 'reintentar')) : null, m.yo && ['programado', 'esperando'].includes(m.estado) ? op('Cancelar envío', 'x', () => accionMensaje(m, 'cancelar')) : null);
        if (!menu.children.length) return;
        ctx = [menu]; if (tactil && puedeReaccionar(m)) { barraReacciones(m, art, false); y += 12; }
        art.classList.add('marcado'); colocar(menu, x, y, ancla);
    }
    async function aNotas(m) {
        try { await api(W.notas, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ titulo: 'WhatsApp · ' + actual.nombre, texto: m.texto }) }); aviso('Guardado en Notas', 'info'); } catch (err) { aviso(err.message); }
    }
    function interacciones(art, m, b) {
        const fl = boton('wa-flecha', ic('chevron-down'), (e) => { e.stopPropagation(); menuMensaje(m, art, fl); }, 'Opciones del mensaje'); b.append(fl);
        if (m.wamid) art.append(boton('wa-reac-btn', ic('smile'), (e) => { e.stopPropagation(); puedeReaccionar(m) ? barraReacciones(m, art) : aviso('Solo se puede reaccionar dentro de las 24 horas desde el último mensaje del cliente.', 'info'); }, 'Reaccionar'));
        b.addEventListener('contextmenu', (e) => { if (e.target.closest('a')) return; e.preventDefault(); menuMensaje(m, art, null, e.clientX, e.clientY); });
        let x0 = null, y0 = 0, dx = 0, largo = null;
        b.addEventListener('pointerdown', (e) => { if (e.pointerType === 'mouse' || e.target.closest('.wa-onda, .wa-voz-play, .wa-voz-vel, video')) return; x0 = e.clientX; y0 = e.clientY; dx = 0; largo = setTimeout(() => { largo = null; navigator.vibrate?.(15); menuMensaje(m, art, null, x0, y0, true); }, 480); });
        b.addEventListener('pointermove', (e) => { if (x0 === null) return; const mx = e.clientX - x0, my = e.clientY - y0; if (Math.abs(my) > 12 || Math.abs(mx) > 10) clearTimeout(largo); if (Math.abs(my) > 30) return; dx = Math.max(0, Math.min(80, mx)); art.style.transform = dx > 4 ? 'translateX(' + dx + 'px)' : ''; });
        const fin = () => { clearTimeout(largo); if (x0 !== null && dx > 60 && m.wamid && !texto.disabled) responder(m); art.style.transform = ''; x0 = null; dx = 0; };
        b.addEventListener('pointerup', fin); b.addEventListener('pointercancel', fin);
    }

    // ───────── visor de fotos
    let visor = null;
    function verFoto(id) {
        const fotos = [...vistos.values()].map(x => x.m).filter(m => esFoto(m) && m.tipo !== 'sticker').sort((a, b) => new Date(a.hora) - new Date(b.hora)); let i = fotos.findIndex(m => m.id === id); if (i < 0) return;
        cerrarVisor();
        const escena = h('div', { class: 'wa-visor-escena', onclick: (e) => { if (e.target === escena) cerrarVisor(); } }), quien = h('div', { class: 'wa-visor-quien' }), bajar = h('a', { class: 'wa-ib', title: 'Descargar', 'aria-label': 'Descargar' }, ic('download')), pie = h('div', { class: 'wa-visor-leyenda' });
        const ant = boton('wa-visor-nav izq', ic('chevron-left'), () => ir(-1), 'Anterior'), sig = boton('wa-visor-nav der', ic('chevron-right'), () => ir(1), 'Siguiente');
        const v = h('div', { class: 'wa-visor', role: 'dialog', 'aria-modal': 'true', 'aria-label': 'Foto' }, h('header', { class: 'wa-visor-head' }, quien, h('div', { class: 'wa-visor-acc' }, bajar, boton('wa-ib', ic('x'), cerrarVisor, 'Cerrar'))), escena, ant, sig, pie);
        const ir = (d) => { i = Math.min(fotos.length - 1, Math.max(0, i + d)); const m = fotos[i]; quien.replaceChildren(h('div', { class: 'wa-visor-txt' }, h('strong', {}, nombreDe(m)), h('small', {}, dia(m.hora) + ', ' + hora(m.hora)))); escena.replaceChildren(h('img', { src: m.archivo, alt: m.texto || 'Foto' })); bajar.href = m.archivo; bajar.download = m.archivo_nombre || 'foto.jpg'; pie.textContent = m.texto || ''; pie.hidden = !m.texto; ant.hidden = i === 0; sig.hidden = i === fotos.length - 1; };
        const tecla = (e) => { if (e.key === 'ArrowLeft') ir(-1); if (e.key === 'ArrowRight') ir(1); };
        document.addEventListener('keydown', tecla); document.body.append(v); visor = { v, tecla }; ir(0);
    }
    function cerrarVisor() { if (visor) { visor.v.remove(); document.removeEventListener('keydown', visor.tecla); visor = null; } }

    // ───────── conversación
    let fijar = null;
    hist.addEventListener('load', () => fijar?.(), true);
    ['wheel', 'touchstart', 'pointerdown', 'keydown'].forEach(t => hist.addEventListener(t, () => { fijar = null; }, { passive: true }));
    const cerca = () => hist.scrollHeight - hist.scrollTop - hist.clientHeight < 120;
    const alFinal = () => { hist.scrollTop = hist.scrollHeight; nuevosAbajo = 0; pintarBajar(); };
    function pintarBajar() { $('wabBajar').hidden = cerca(); $('wabBajarN').hidden = !nuevosAbajo; $('wabBajarN').textContent = nuevosAbajo; }
    $('wabBajar').onclick = () => { hist.scrollTo({ top: hist.scrollHeight, behavior: 'smooth' }); nuevosAbajo = 0; };
    let tFecha = null;
    hist.addEventListener('scroll', () => {
        if (cerca()) nuevosAbajo = 0; pintarBajar();
        const f = $('wabFechaFlotante'), arriba = hist.getBoundingClientRect().top + 12; let d = null;
        for (const x of caja.querySelectorAll('.wa-dia')) { if (x.getBoundingClientRect().top <= arriba) d = x.textContent; else break; }
        f.hidden = !d || hist.scrollTop < 40; if (d) f.textContent = d; clearTimeout(tFecha); tFecha = setTimeout(() => { f.hidden = true; }, 1400);
    }, { passive: true });
    function agregar(m) {
        ultimoId = Math.max(ultimoId, m.id);
        const x = vistos.get(m.id), el = burbuja(m);
        if (x) x.el.replaceWith(el);
        vistos.set(m.id, { m, el });
    }
    /** Orden por fecha real (el historial del celular llega después), con días, no leídos y la «cola» en el primero de cada grupo. */
    function ordenar() {
        const l = [...vistos.values()].sort((a, b) => new Date(a.m.hora) - new Date(b.m.hora) || a.m.id - b.m.id), frag = document.createDocumentFragment();
        const corte = divisor ? l.filter(x => !x.m.yo).slice(-divisor)[0] : null;
        let ant = null;
        for (const x of l) {
            const otroDia = !ant || dia(ant.m.hora) !== dia(x.m.hora);
            if (otroDia) frag.append(h('div', { class: 'wa-dia' }, dia(x.m.hora)));
            if (x === corte) frag.append(h('div', { class: 'wa-no-leidos' }, divisor === 1 ? '1 mensaje no leído' : divisor + ' mensajes no leídos'));
            x.el.classList.toggle('cola', otroDia || x === corte || ant.m.yo !== x.m.yo); frag.append(x.el); ant = x;
        }
        caja.replaceChildren(frag);
    }
    function cabecera(c) {
        actual = c;
        $('wabCabAvatar').replaceChildren(avatar(c, 'sm'));
        $('wabCabNombre').textContent = c.nombre;
        $('wabFijar').textContent = c.fijado ? 'Desfijar conversación' : 'Fijar arriba';
        $('wabArchivar').textContent = c.archivado ? 'Sacar del archivo' : 'Archivar conversación';
        $('wabBaja').textContent = c.no_contactar ? 'Permitir mensajes otra vez' : 'Marcar «no contactar»';
        const f = $('wabFicha'); f.hidden = !c.cliente; if (c.cliente) f.href = c.cliente.url;
        $('wabCvBtn').hidden = $('wabTarjetaBtn').hidden = !c.cliente;
        // Con la plantilla «Inicio de conversación» aprobada se puede escribir siempre: primero llega el saludo con «Ver mensaje».
        const saluda = !c.ventana && !c.no_contactar && !!W.saludo;
        const v = $('wabVentana'); let txt = c.numero + (c.perfil && c.perfil !== c.nombre ? ' · ~' + c.perfil : '');
        if (c.no_contactar) { v.className = 'wab-ventana error'; v.textContent = 'Pidió no recibir mensajes'; v.title = ''; }
        else if (c.ventana) {
            const horas = Math.max(0, Math.round((new Date(c.ventana_cierra) - Date.now()) / 36e5));
            v.className = 'wab-ventana ok'; v.textContent = 'Puede escribir libre · ' + (horas >= 1 ? horas + ' h' : 'menos de 1 h'); v.title = 'El cliente escribió en las últimas 24 h. Cierra: ' + new Date(c.ventana_cierra).toLocaleString('es-CR');
        } else { v.className = 'wab-ventana aviso'; v.textContent = saluda ? 'Inicio de conversación' : 'Solo plantillas'; v.title = 'Pasaron más de 24 h desde el último mensaje del cliente.'; }
        $('wabCabSub').textContent = txt;
        const cerrada = (!c.ventana && !saluda) || c.no_contactar;
        $('wabAdjuntar').disabled = c.no_contactar; document.querySelectorAll('[data-pick]').forEach(b => { b.hidden = cerrada; }); $('wabRapidasBtn').hidden = $('wabRelojBtn').hidden = cerrada && !W.plantillas.length;
        texto.disabled = $('wabVoz').disabled = $('wabEmojiBtn').disabled = cerrada;
        texto.placeholder = cerrada ? 'Use una plantilla' : 'Escribe un mensaje';
        const av = $('wabAviso'); av.hidden = !cerrada && !saluda;
        if (saluda) {
            const g = new Date().getHours(), s = g >= 4 && g < 12 ? 'buenos días' : g >= 12 && g < 18 ? 'buenas tardes' : 'buenas noches';
            av.replaceChildren(h('span', {}, 'Escriba su mensaje normal. Primero le llega «Hola ' + (c.nombre || '').split(' ')[0].replace(/^\+\d+$/, '') + ', ' + s + '…» con el botón «Ver mensaje»; al tocarlo recibe el suyo.'), W.plantillas.length ? h('button', { type: 'button', class: 'wa-btn texto', onclick: abrirPlantilla }, 'Usar otra plantilla') : '');
        } else if (cerrada) av.replaceChildren(h('span', {}, c.no_contactar ? 'Este contacto escribió BAJA: no se le pueden enviar mensajes.' : 'Para escribirle, use una plantilla aprobada. Cuando el cliente responda, podrá escribir libremente por 24 h.'), c.no_contactar ? '' : h('button', { type: 'button', class: 'wa-btn primario', onclick: abrirPlantilla }, 'Usar plantilla'));
        botonesEnvio();
    }
    async function abrir(id) {
        const mismo = actual?.id === id;
        if (!mismo) { audios.forEach(a => a.pause()); audios.clear(); caja.replaceChildren(); vistos.clear(); ultimoId = cargados = nuevosAbajo = divisor = 0; quitarRespuesta(); cerrarPreview(); cancelarVoz(); cerrarBusqueda(); ficha = null; texto.value = guardado('wab:borrador:' + id, '') || ''; crecer(); }
        raiz.dataset.view = 'chat'; conv.hidden = false; $('wabVacio').hidden = true;
        try {
            const j = await api(W.api + '/contactos/' + id);
            if (!mismo) { divisor = j.sin_leer; cargados = j.mensajes.length; hayMas = j.mas; }
            cabecera(j.contacto);
            if (j.ficha) { ficha = j.ficha; pintarPanel(); }
            j.mensajes.forEach(agregar); ordenar(); $('wabAnteriores').hidden = !hayMas;
            // Las fotos cargan después y mueven todo: se vuelve a colocar hasta que usted toque la conversación.
            fijar = () => { const nl = caja.querySelector('.wa-no-leidos'); if (nl && !mismo) nl.scrollIntoView({ block: 'center' }); else alFinal(); };
            fijar();
            history.replaceState(null, '', W.base + '?contacto=' + id);
            const c = contactos.find(x => x.id === id); if (c) c.no_leidos = 0;
            pintarLista();
            if (!mismo && !texto.disabled && matchMedia('(pointer:fine)').matches) texto.focus({ preventScroll: true });
        } catch (err) { aviso(err.message); }
    }
    $('wabAnteriores').onclick = async () => {
        const b = $('wabAnteriores'), alto = hist.scrollHeight; b.disabled = true;
        try { const j = await api(W.api + '/contactos/' + actual.id + '?saltar=' + cargados); cargados += j.mensajes.length; hayMas = j.mas; j.mensajes.forEach(m => vistos.has(m.id) || agregar(m)); ordenar(); b.hidden = !hayMas; hist.scrollTop += hist.scrollHeight - alto; }
        catch (err) { aviso(err.message); } finally { b.disabled = false; }
    };
    function cerrarChat() { actual = null; raiz.dataset.view = 'list'; conv.hidden = true; $('wabVacio').hidden = false; mostrarPanel(false); history.replaceState(null, '', W.base); pintarLista(); }
    let vueltas = 0;
    async function refrescar() {
        if (!actual || document.hidden) return;
        try {
            const id = actual.id; vueltas++;
            const j = await api(W.api + '/contactos/' + id + '?despues=' + ultimoId + (panelAbierto && vueltas % 4 === 0 ? '&ficha=1' : ''));
            if (actual?.id !== id) return; // cambió de chat mientras llegaba
            const abajo = cerca();
            cabecera(j.contacto);
            if (j.ficha) { ficha = j.ficha; pintarPanel(true); }
            if (j.mensajes.length) { j.mensajes.forEach(agregar); cargados += j.mensajes.length; ordenar(); if (abajo) alFinal(); else { nuevosAbajo += j.mensajes.filter(m => !m.yo).length; pintarBajar(); } }
            for (const [k, e] of Object.entries(j.estados || {})) { const x = vistos.get(+k); if (x && x.m.estado !== e) { const antes = x.m.estado; x.m.estado = e; if (['esperando', 'programado', 'pendiente'].includes(antes) || ['fallido', 'cancelado'].includes(e)) { agregar(x.m); ordenar(); } else x.el.querySelector('.wa-meta .wa-tick')?.replaceWith(marca(e)); } }
            for (const [k, r] of Object.entries(j.reacciones || {})) ponerReacciones(k, r);
        } catch { /* sin conexión: se reintenta */ }
    }
    $('wabAtras').onclick = () => { raiz.dataset.view = 'list'; };
    $('wabCerrarChat').onclick = () => { cerrarMenus(); cerrarChat(); };
    $('wabBaja').onclick = async () => {
        cerrarMenus();
        try { cabecera(await api(W.api + '/contactos/' + actual.id + '/no-contactar', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ valor: !actual.no_contactar }) })); cargarLista(); }
        catch (err) { aviso(err.message); }
    };
    async function accionMensaje(m, que) {
        try { agregar((await api(W.base + '/mensajes/' + m.id + '/' + que, { method: 'POST' })).mensaje); ordenar(); } catch (err) { aviso(err.message); }
    }

    // Buscar en la conversación (los mensajes van cifrados en la base: se busca en lo que está cargado)
    const busq = $('wabBusqueda'), busqIn = $('wabBuscarMsg');
    let hallados = [], hi = 0;
    function cerrarBusqueda() { busq.hidden = true; busqIn.value = ''; hallados = []; }
    function buscarMsg(mover) {
        const q = busqIn.value.trim().toLowerCase();
        if (!mover) { hallados = q.length < 2 ? [] : [...vistos.values()].filter(x => (x.m.texto || x.m.archivo_nombre || '').toLowerCase().includes(q)).sort((a, b) => new Date(b.m.hora) - new Date(a.m.hora)); hi = 0; } else if (hallados.length) hi = (hi + mover + hallados.length) % hallados.length;
        $('wabBuscarN').textContent = q.length < 2 ? '' : hallados.length ? (hi + 1) + ' de ' + hallados.length : 'Nada' + (hayMas ? ' en lo cargado' : '');
        if (hallados[hi]) irA(hallados[hi]);
    }
    $('wabFind').onclick = () => { busq.hidden = !busq.hidden; if (!busq.hidden) busqIn.focus(); };
    busqIn.oninput = () => buscarMsg(0); busqIn.onkeydown = (e) => { if (e.key === 'Enter') { e.preventDefault(); buscarMsg(e.shiftKey ? -1 : 1); } if (e.key === 'Escape') { e.stopPropagation(); cerrarBusqueda(); } };
    $('wabBuscarSig').onclick = () => buscarMsg(1); $('wabBuscarAnt').onclick = () => buscarMsg(-1); $('wabBuscarCerrar').onclick = cerrarBusqueda;

    // ───────── redactar
    function responder(m) {
        respondeA = m;
        $('wabBarra').replaceChildren(h('div', { class: 'wa-bar-cita' }, cita({ m })), boton('wa-ib', ic('x'), quitarRespuesta, 'Cancelar')); $('wabBarra').hidden = false; texto.focus();
    }
    function quitarRespuesta() { respondeA = null; $('wabBarra').hidden = true; }
    function crecer() { texto.style.height = 'auto'; texto.style.height = Math.min(140, texto.scrollHeight) + 'px'; botonesEnvio(); }
    function botonesEnvio() { const hay = !!texto.value.trim(); $('wabEnviar').hidden = !hay; $('wabVoz').hidden = hay; }
    const cuando = () => ($('wabProgramar').hidden ? '' : $('wabCuando').value);
    $('wabRelojBtn').onclick = () => {
        cerrarMenus(); const p = $('wabProgramar'); p.hidden = false;
        const loc = (t) => new Date(t - new Date().getTimezoneOffset() * 6e4).toISOString().slice(0, 16);
        $('wabCuando').value = loc(Date.now() + 36e5); $('wabCuando').min = loc(Date.now()); texto.focus();
    };
    $('wabProgramarQuitar').onclick = () => { $('wabProgramar').hidden = true; };
    let tBorr = null;
    texto.addEventListener('input', () => { crecer(); clearTimeout(tBorr); const id = actual?.id; tBorr = setTimeout(() => id && guardar('wab:borrador:' + id, texto.value), 400); });
    texto.addEventListener('keydown', (e) => { if (e.key === 'Enter' && !e.shiftKey && !e.isComposing && matchMedia('(pointer: fine)').matches) { e.preventDefault(); enviar(); } });
    $('wabForm').onsubmit = (e) => { e.preventDefault(); enviar(); };

    // Emojis
    const NOMBRE_CAT = { '😀': 'Caritas', '👋': 'Personas', '❤️': 'Símbolos', '🐶': 'Naturaleza', '🍎': 'Comida', '⚽': 'Actividades', '💡': 'Objetos' };
    function rejilla(alElegir) {
        const E = window.JZ_EMOJIS || {}, rec = guardado('jzc:emojis', []), tabs = h('div', { class: 'wa-emo-tabs' }), grid = h('div', { class: 'wa-emo-grid' });
        const ver = (cat) => {
            const l = cat === 'rec' ? rec : [...seg.segment(E[cat])].map(s => s.segment).filter(s => s.trim());
            grid.replaceChildren(...l.map(e => h('button', { type: 'button', class: 'wa-emo-op', onclick: (ev) => { ev.stopPropagation(); guardar('jzc:emojis', [e, ...guardado('jzc:emojis', []).filter(x => x !== e)].slice(0, 32)); alElegir(e); } }, e)));
            tabs.querySelectorAll('button').forEach(b => b.classList.toggle('activo', b.dataset.cat === cat));
        };
        for (const k of ['rec', ...Object.keys(E)]) tabs.append(h('button', { type: 'button', 'data-cat': k, title: NOMBRE_CAT[k] || 'Recientes', 'aria-label': NOMBRE_CAT[k] || 'Recientes', onclick: (ev) => { ev.stopPropagation(); ver(k); } }, k === 'rec' ? ic('clock') : k));
        ver(rec.length ? 'rec' : '😀');
        return h('div', { class: 'wa-emo' }, tabs, grid);
    }
    $('wabEmojiBtn').onclick = (e) => {
        e.stopPropagation(); const p = $('wabEmojis'), ver = p.hidden; cerrarMenus(); if (!ver) return;
        p.replaceChildren(rejilla((em) => { const s = texto.selectionStart ?? texto.value.length, f = texto.selectionEnd ?? s; texto.setRangeText(em, s, f, 'end'); texto.dispatchEvent(new Event('input')); texto.focus(); })); p.hidden = false;
    };

    // Archivos: menú de adjuntar, arrastrar, pegar y vista previa con leyenda
    const ACEPTA = { doc: '.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt', media: 'image/jpeg,image/png,image/webp,video/mp4,video/3gpp', audio: 'audio/mpeg,audio/ogg,audio/mp4,audio/aac,.mp3,.m4a,.ogg' };
    let cola = [], ci = 0;
    document.querySelectorAll('[data-pick]').forEach(b => { b.onclick = () => { cerrarMenus(); if (b.dataset.pick === 'camara') return $('wabCamara').click(); $('wabArchivo').accept = ACEPTA[b.dataset.pick]; $('wabArchivo').click(); }; });
    $('wabArchivo').onchange = $('wabCamara').onchange = (e) => { preparar([...e.target.files]); e.target.value = ''; };
    async function preparar(fs) {
        if (!actual || texto.disabled) return;
        for (let f of fs) {
            // WhatsApp admite fotos JPG o PNG de hasta 5 MB: las de celular se achican aquí.
            if (/^image\//.test(f.type) && (f.size > 4.5e6 || !['image/jpeg', 'image/png'].includes(f.type))) {
                try { const b = await createImageBitmap(f), k = Math.min(1, 2560 / Math.max(b.width, b.height)), c = document.createElement('canvas'); c.width = b.width * k; c.height = b.height * k; const x = c.getContext('2d'); x.fillStyle = '#fff'; x.fillRect(0, 0, c.width, c.height); x.drawImage(b, 0, 0, c.width, c.height); f = new File([await new Promise(r => c.toBlob(r, 'image/jpeg', .88))], f.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' }); } catch { aviso('No se pudo abrir «' + f.name + '».'); continue; }
            }
            if (f.size > 16 * 1024 * 1024) { aviso('«' + f.name + '» pesa más de 16 MB (límite de WhatsApp).'); continue; }
            if (cola.length >= 10) { aviso('Puede mandar hasta 10 archivos por vez.'); break; }
            cola.push({ f, url: URL.createObjectURL(f), t: '' });
        }
        if (cola.length) { ci = cola.length - 1; pintarPreview(); }
    }
    function cerrarPreview() { cola.forEach(x => URL.revokeObjectURL(x.url)); cola = []; $('wabPreview').hidden = true; $('wabPreview').replaceChildren(); }
    const miniatura = (x) => (/^image\//.test(x.f.type) ? h('img', { src: x.url, alt: '' }) : /^video\//.test(x.f.type) ? h('video', { src: x.url, muted: true }) : ic('file-text'));
    function pintarPreview() {
        const p = $('wabPreview'), x = cola[ci], im = /^image\//.test(x.f.type), vi = /^video\//.test(x.f.type), au = /^audio\//.test(x.f.type);
        const ley = h('input', { type: 'text', maxlength: 1024, placeholder: au ? 'Los audios van sin comentario' : 'Añade un comentario', 'aria-label': 'Comentario', disabled: au, oninput: (e) => { x.t = e.target.value; }, onkeydown: (e) => { if (e.key === 'Enter') { e.preventDefault(); enviarCola(); } } }); ley.value = x.t;
        p.replaceChildren(h('header', { class: 'wa-prev-head' }, boton('wa-ib', ic('x'), cerrarPreview, 'Cancelar'), h('span', { class: 'wa-trunc' }, x.f.name)),
            h('div', { class: 'wa-prev-escena' }, im ? h('img', { src: x.url, alt: '' }) : vi ? h('video', { src: x.url, controls: true }) : h('div', { class: 'wa-prev-doc' }, au ? h('audio', { src: x.url, controls: true }) : ic('file-text'), h('strong', {}, x.f.name), h('small', {}, [extDe(x.f.name), peso(x.f.size)].filter(Boolean).join(' · ')))),
            h('div', { class: 'wa-prev-pie' }, h('div', { class: 'wa-prev-leyenda' }, ley), h('div', { class: 'wa-prev-abajo' }, h('div', { class: 'wa-prev-tiras' }, cola.map((c, i) => h('div', { class: 'wa-prev-mini' + (i === ci ? ' activo' : ''), role: 'button', tabindex: 0, 'aria-label': c.f.name, onclick: () => { ci = i; pintarPreview(); } }, miniatura(c), boton('wa-prev-quitar', ic('x'), (e) => { e.stopPropagation(); URL.revokeObjectURL(c.url); cola.splice(i, 1); if (!cola.length) return cerrarPreview(); ci = Math.min(ci, cola.length - 1); pintarPreview(); }, 'Quitar'))), boton('wa-prev-mas', ic('plus'), () => $('wabArchivo').click(), 'Agregar otro')), h('button', { type: 'button', class: 'wa-send grande', 'aria-label': 'Enviar', onclick: enviarCola }, ic('send-horizontal'), cola.length > 1 ? h('span', { class: 'wa-send-n' }, String(cola.length)) : null))));
        p.hidden = false; if (matchMedia('(pointer:fine)').matches && !au) ley.focus();
    }
    async function enviarCola() {
        const l = cola.slice(), r = respondeA; if (enviando || !l.length) return;
        while (cola.length) {
            const x = cola[0];
            const j = await mandar({ modo: 'archivo', archivo: x.f, texto: x.t.trim(), responde_a: x === l[0] ? r?.wamid : null });
            if (!j) { ci = 0; return pintarPreview(); } // los que faltan se quedan para reintentar
            URL.revokeObjectURL(x.url); cola.shift();
        }
        $('wabProgramar').hidden = true; cerrarPreview(); quitarRespuesta();
    }
    ['dragover', 'dragleave', 'drop'].forEach(t => conv.addEventListener(t, (e) => { if (!e.dataTransfer?.types?.includes('Files')) return; e.preventDefault(); conv.classList.toggle('soltar', t === 'dragover' && !texto.disabled); if (t === 'drop') preparar([...e.dataTransfer.files]); }));
    texto.addEventListener('paste', (e) => { const f = [...(e.clipboardData?.files || [])]; if (f.length) { e.preventDefault(); preparar(f); } });

    // Nota de voz
    let g = null;
    const formatoVoz = () => ['audio/ogg;codecs=opus', 'audio/webm;codecs=opus', 'audio/mp4', 'audio/webm'].find(m => window.MediaRecorder?.isTypeSupported?.(m)) || '';
    const segundos = () => (g ? g.acum + (g.pausa ? 0 : (Date.now() - g.ini) / 1000) : 0);
    $('wabVoz').onclick = async () => {
        if (!actual || g) return;
        if (!navigator.mediaDevices?.getUserMedia || !window.MediaRecorder) return aviso('Este navegador no permite grabar audio.');
        let s; try { s = await navigator.mediaDevices.getUserMedia({ audio: { echoCancellation: true, noiseSuppression: true, autoGainControl: true } }); } catch { return aviso('Permita el uso del micrófono para grabar notas de voz.'); }
        const mime = formatoVoz(), rec = new MediaRecorder(s, mime ? { mimeType: mime, audioBitsPerSecond: 48000 } : undefined), ac = new (window.AudioContext || window.webkitAudioContext)(), an = ac.createAnalyser(); an.fftSize = 1024; ac.createMediaStreamSource(s).connect(an);
        g = { s, rec, ac, an, partes: [], mime: (mime || 'audio/webm').split(';')[0], niveles: [], ini: Date.now(), acum: 0, pausa: false, id: actual.id };
        rec.ondataavailable = (e) => { if (e.data.size) g?.partes.push(e.data); }; rec.start(500);
        $('wabForm').hidden = true; $('wabGrabando').hidden = false; $('wabGrabPausa').replaceChildren(ic('pause')); $('wabGrabPunto').className = 'wa-rec-dot';
        const c = $('wabOnda'), x = c.getContext('2d'), d = new Uint8Array(an.fftSize), yo = g;
        const paso = () => {
            if (g !== yo) return; $('wabGrabTiempo').textContent = duracion(segundos()); if (segundos() >= 600) return terminarVoz(true);
            if (!g.pausa) { an.getByteTimeDomainData(d); let q = 0; for (const v of d) q += ((v - 128) / 128) ** 2; g.niveles.push(Math.min(1, Math.sqrt(q / d.length) * 4)); const u = g.niveles.slice(-Math.floor(c.width / 4)); x.clearRect(0, 0, c.width, c.height); x.fillStyle = getComputedStyle(c).color; u.forEach((v, i) => { const a = Math.max(3, v * c.height); x.fillRect(c.width - (u.length - i) * 4, (c.height - a) / 2, 2.5, a); }); }
            g.raf = requestAnimationFrame(paso);
        };
        paso();
    };
    $('wabGrabPausa').onclick = () => { if (!g) return; if (g.pausa) { g.rec.resume(); g.ini = Date.now(); } else { g.acum += (Date.now() - g.ini) / 1000; g.rec.pause(); } g.pausa = !g.pausa; $('wabGrabPausa').replaceChildren(ic(g.pausa ? 'mic' : 'pause')); $('wabGrabPausa').setAttribute('aria-label', g.pausa ? 'Seguir grabando' : 'Pausar'); $('wabGrabPunto').className = 'wa-rec-dot' + (g.pausa ? ' pausa' : ''); };
    const cancelarVoz = () => terminarVoz(false);
    $('wabGrabCancelar').onclick = cancelarVoz; $('wabGrabEnviar').onclick = () => terminarVoz(true);
    function terminarVoz(enviarla) {
        const z = g; if (!z) return; const dur = segundos(); g = null; cancelAnimationFrame(z.raf);
        const fin = async () => {
            z.s.getTracks().forEach(t => t.stop()); z.ac.close().catch(() => {}); $('wabGrabando').hidden = true; $('wabForm').hidden = false;
            if (!enviarla || z.id !== actual?.id) return; if (dur < 1) return aviso('La nota de voz es muy corta.', 'info');
            const n = z.niveles, ondas = Array.from({ length: 64 }, (_, i) => Math.round(Math.max(0, ...n.slice(Math.floor(i * n.length / 64), Math.max(Math.floor(i * n.length / 64) + 1, Math.floor((i + 1) * n.length / 64)))) * 100));
            const j = await mandar({ modo: 'voz', archivo: new File([new Blob(z.partes, { type: z.mime })], 'voz.' + ({ 'audio/ogg': 'ogg', 'audio/mp4': 'm4a' }[z.mime] || 'webm'), { type: z.mime }), duracion: dur.toFixed(1), ondas: ondas.join(','), responde_a: respondeA?.wamid }); if (j) quitarRespuesta();
        };
        if (z.rec.state !== 'inactive') { z.rec.onstop = fin; z.rec.stop(); } else fin();
    }

    let enviando = false;
    async function mandar(datos) {
        if (enviando || !actual) return null;
        enviando = true; $('wabEnviar').disabled = true; $('wabEstado').hidden = datos.modo === 'texto'; $('wabEstado').textContent = 'Enviando…';
        const id = actual.id, prog = datos.modo === 'voz' ? '' : cuando();
        try {
            const fd = new FormData();
            for (const [k, v] of Object.entries(datos)) {
                if (v === null || v === undefined || v === '') continue;
                if (k === 'valores') Object.entries(v).forEach(([i, x]) => fd.append(`valores[${i}]`, x));
                else fd.append(k, v);
            }
            if (prog) fd.append('cuando', prog);
            const r = await fetch(W.api + '/contactos/' + id + '/enviar', { method: 'POST', body: fd, credentials: 'same-origin', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf() } });
            const j = await r.json().catch(() => ({}));
            if (actual?.id === id) { if (j.mensaje) { divisor = 0; agregar(j.mensaje); cargados++; ordenar(); alFinal(); } if (j.contacto) cabecera(j.contacto); }
            if (!r.ok) { aviso(j.message || j.mensaje?.error || (j.errors && Object.values(j.errors)[0]?.[0]) || 'No se pudo enviar.'); return j.mensaje ? j : null; } // si quedó guardado, se reintenta desde la burbuja
            if (prog) { if (datos.modo !== 'archivo') $('wabProgramar').hidden = true; aviso('Mensaje programado', 'info'); }
            cargarLista();
            return j;
        } catch { aviso('Sin conexión. Intente de nuevo.'); return null; }
        finally { enviando = false; $('wabEnviar').disabled = false; $('wabEstado').hidden = true; }
    }
    async function enviar() {
        const t = texto.value.trim(), id = actual?.id;
        if (!id || !t) return;
        const j = await mandar({ modo: 'texto', texto: t, responde_a: respondeA?.wamid });
        if (j) { texto.value = ''; clearTimeout(tBorr); guardar('wab:borrador:' + id, ''); crecer(); quitarRespuesta(); texto.focus(); }
    }

    // ───────── plantillas
    const etiquetaVar = (p, i) => W.variables[p.variables?.[i] || 'libre'] || 'Lo escribo al enviar';
    function camposPlantilla(p, cont, vista) {
        cont.replaceChildren();
        if (!p) return;
        for (let i = 1; i <= p.n; i++) {
            const campo = p.variables?.[i] || 'libre';
            const auto = campo !== 'libre';
            const inp = h('input', { class: 'campo !py-1.5 text-sm', 'data-i': i, maxlength: 1000, placeholder: auto ? 'Automático: ' + etiquetaVar(p, i).toLowerCase() + ' (puede cambiarlo)' : 'Escriba el dato', required: !auto });
            inp.addEventListener('input', () => vistaPlantilla(p, cont, vista));
            cont.append(h('label', { class: 'grid gap-1 text-sm' }, h('span', { class: 'font-semibold text-gray-700' }, `{{${i}}} · ${etiquetaVar(p, i)}`), inp));
        }
        vistaPlantilla(p, cont, vista);
    }
    function valoresDe(cont) {
        const v = {};
        cont.querySelectorAll('input[data-i]').forEach(x => { v[x.dataset.i] = x.value.trim(); });
        return v;
    }
    function vistaPlantilla(p, cont, vista) {
        if (!vista) return;
        vista.replaceChildren();
        if (!p) return;
        if (p.encabezado === 'TEXT' && p.encabezado_texto) vista.append(h('strong', { class: 'block' }, p.encabezado_texto));
        if (p.encabezado === 'DOCUMENT') vista.append(h('span', { class: 'wab-doc-ejemplo' }, '📄 Documento'));
        if (p.encabezado === 'IMAGE') vista.append(h('span', { class: 'wab-doc-ejemplo' }, '🖼️ Imagen'));
        const v = valoresDe(cont);
        p.cuerpo.split(/(\{\{\d+\}\})/g).forEach(parte => {
            const m = parte.match(/^\{\{(\d+)\}\}$/);
            if (m) vista.append(h('mark', {}, v[m[1]] || ('[' + etiquetaVar(p, +m[1]) + ']')));
            else vista.append(parte);
        });
        if (p.pie) vista.append(h('small', { class: 'mt-1 block text-gray-500' }, p.pie));
    }
    const plSel = $('wabPlSel');
    function abrirPlantilla() {
        if (!W.plantillas.length) { aviso('No hay plantillas aprobadas todavía. Créelas en la pestaña Plantillas.', 'info'); return; }
        plSel.replaceChildren(...W.plantillas.map(p => h('option', { value: p.id }, p.nombre + ' (' + p.idioma + ')')));
        cambiarPlantilla();
        $('wabDlgPlantilla').showModal();
    }
    function cambiarPlantilla() {
        const p = W.plantillas.find(x => x.id == plSel.value);
        camposPlantilla(p, $('wabPlCampos'), $('wabPlVista'));
        const conArchivo = p && ['DOCUMENT', 'IMAGE'].includes(p.encabezado);
        $('wabPlArchivoL').hidden = !conArchivo;
        $('wabPlArchivoT').textContent = p?.encabezado === 'IMAGE' ? 'Imagen del encabezado' : 'Documento del encabezado (PDF)';
        $('wabPlCvL').hidden = !(p?.encabezado === 'DOCUMENT' && actual?.cliente);
        $('wabPlCv').checked = p?.encabezado === 'DOCUMENT' && !!actual?.cliente;
        $('wabPlArchivoL').hidden = !conArchivo || $('wabPlCv').checked;
        $('wabPlNota').textContent = p?.categoria === 'MARKETING' ? 'Plantilla de promoción: Meta la cobra a tarifa de marketing y puede no entregarla si el cliente recibe muchas.' : 'Plantilla de servicio.';
    }
    plSel.onchange = cambiarPlantilla;
    $('wabPlCv').onchange = () => { $('wabPlArchivoL').hidden = $('wabPlCv').checked; };
    $('wabPlantillaBtn').onclick = () => { cerrarMenus(); abrirPlantilla(); };
    $('wabPlEnviar').onclick = async () => {
        const p = W.plantillas.find(x => x.id == plSel.value);
        const valores = valoresDe($('wabPlCampos'));
        const faltan = [...$('wabPlCampos').querySelectorAll('input[required]')].filter(x => !x.value.trim());
        if (faltan.length) { faltan[0].focus(); return; }
        let j;
        if (p.encabezado === 'DOCUMENT' && $('wabPlCv').checked) j = await mandar({ modo: 'cv', plantilla_id: p.id, valores, diseno: 'pro' });
        else {
            const f = $('wabPlArchivo').files[0];
            if (['DOCUMENT', 'IMAGE'].includes(p.encabezado) && !f) { aviso('Esta plantilla necesita un archivo en el encabezado.'); return; }
            j = await mandar({ modo: 'plantilla', plantilla_id: p.id, valores, archivo: f || null });
        }
        if (j) $('wabDlgPlantilla').close();
    };

    // ───────── CV y tarjeta (directo si escribió hoy; si no, «¿Desea recibirlo?» con Sí / No)
    const cvPl = $('wabCvPlantilla');
    let docTipo = 'cv';
    $('wabCvDiseno').replaceChildren(...Object.entries(W.disenos).map(([k, t]) => h('option', { value: k, selected: k === 'pro' }, t)));
    function infoEnvio() {
        const abierta = actual.ventana && !actual.no_contactar;
        const preguntar = $('wabCvPreguntar').checked;
        const info = $('wabCvInfo');
        const nombre = docTipo === 'cv' ? 'el CV' : 'la tarjeta';
        const sinAviso = !abierta && !W.aviso;
        $('wabCvCerrada').hidden = !(sinAviso && docTipo === 'cv');
        $('wabCvAbierta').hidden = sinAviso;
        $('wabCvPreguntarL').hidden = !(abierta && W.aviso);
        if (abierta && !preguntar) { info.className = 'wab-info-envio ok'; info.textContent = `El cliente escribió en las últimas 24 h: ${nombre} se envía directo.`; }
        else if (W.aviso) { info.className = 'wab-info-envio ok'; info.textContent = `Le llega «Hola, … tiene listo su ${docTipo === 'cv' ? 'currículum' : 'tarjeta de presentación'}. ¿Desea recibirlo ahora?» con los botones «Sí, enviármelo» y «No, gracias». Al tocar Sí, ${nombre} le llega solo.`; }
        else {
            info.className = 'wab-info-envio aviso';
            info.replaceChildren('Para preguntarle si quiere recibirlo, cree la plantilla «Documento listo» en ', h('a', { href: W.plantillasUrl, class: 'font-semibold underline' }, 'Plantillas del sistema'), '.');
        }
        $('wabCvEnviar').disabled = sinAviso && docTipo === 'tarjeta';
    }
    function abrirDocumento(tipo) {
        if (!actual?.cliente) return;
        docTipo = tipo;
        $('wabDlgCvT').textContent = tipo === 'cv' ? 'Enviar el CV por WhatsApp' : 'Enviar la tarjeta por WhatsApp';
        $('wabCvOpciones').hidden = tipo !== 'cv';
        $('wabTjHojaL').hidden = tipo !== 'tarjeta';
        $('wabCvPreguntar').checked = false;
        const primer = actual.nombre.split(' ')[0] || '';
        $('wabCvTexto').value = tipo === 'cv' ? `Hola ${primer}, aquí está su currículum.` : `Hola ${primer}, aquí está su tarjeta de presentación.`;
        const docs = W.plantillas.filter(p => p.encabezado === 'DOCUMENT');
        cvPl.replaceChildren(...(docs.length ? docs.map(p => h('option', { value: p.id }, p.nombre)) : [h('option', { value: '' }, 'No hay plantillas aprobadas con documento')]));
        camposPlantilla(docs.find(x => x.id == cvPl.value), $('wabCvCampos'), null);
        infoEnvio();
        $('wabDlgCv').showModal();
    }
    $('wabCvPreguntar').onchange = infoEnvio;
    cvPl.onchange = () => camposPlantilla(W.plantillas.find(x => x.id == cvPl.value), $('wabCvCampos'), null);
    $('wabCvBtn').onclick = () => { cerrarMenus(); abrirDocumento('cv'); };
    $('wabTarjetaBtn').onclick = () => { cerrarMenus(); abrirDocumento('tarjeta'); };
    $('wabCvEnviar').onclick = async () => {
        const b = $('wabCvEnviar'), et = b.querySelector('span'), txt = et.textContent;
        const abierta = actual.ventana && !actual.no_contactar;
        b.disabled = true; et.textContent = 'Enviando…';
        try {
            if (!abierta && !W.aviso && docTipo === 'cv') {
                // Sin la plantilla del sistema: como antes, el PDF dentro de una plantilla con documento.
                if (!cvPl.value) { aviso('Cree la plantilla «Documento listo» (Plantillas del sistema) o una plantilla con documento.', 'info'); return; }
                const j = await mandar({ modo: 'cv', diseno: $('wabCvDiseno').value, idioma: $('wabCvIdioma').value, plantilla_id: cvPl.value, valores: valoresDe($('wabCvCampos')) });
                if (j) $('wabDlgCv').close();
                return;
            }
            const datos = { texto: $('wabCvTexto').value, preguntar: $('wabCvPreguntar').checked ? 1 : 0 };
            if (docTipo === 'cv') Object.assign(datos, { diseno: $('wabCvDiseno').value, idioma: $('wabCvIdioma').value });
            else datos.hoja = $('wabTjHoja').checked ? 1 : 0;
            const j = await api(W.ofrecer + '/' + actual.cliente.id + '/enviar/' + docTipo, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(datos) });
            $('wabDlgCv').close();
            window.jzAlerta?.({ icon: 'success', title: j.message });
            await refrescar(); recargarFicha(); cargarLista();
        } catch (err) { aviso(err.message); }
        finally { b.disabled = false; et.textContent = txt; }
    };

    // ───────── Panel del contacto (CRM)
    const panel = $('wabPanel'), panelCuerpo = $('wabPanelCuerpo');
    function mostrarPanel(si) {
        panelAbierto = si;
        panel.hidden = !si;
        raiz.classList.toggle('con-info', si);
        try { localStorage.setItem('wabPanel', si ? '1' : '0'); } catch { /* sin almacenamiento */ }
        if (si) pintarPanel();
    }
    $('wabPanelBtn').onclick = () => { cerrarMenus(); mostrarPanel(!panelAbierto); };
    $('wabCabInfo').onclick = () => mostrarPanel(true);
    $('wabPanelCerrar').onclick = () => mostrarPanel(false);
    async function recargarFicha() {
        if (!actual) return;
        try { const j = await api(W.api + '/contactos/' + actual.id + '?despues=' + ultimoId + '&ficha=1'); if (j.mensajes.length) { j.mensajes.forEach(agregar); ordenar(); } if (j.ficha) { ficha = j.ficha; pintarPanel(true); } }
        catch { /* se reintenta */ }
    }
    async function actualizar(datos) {
        if (!actual) return;
        const j = await api(W.api + '/contactos/' + actual.id, { method: 'PATCH', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(datos) });
        cabecera(j.contacto); ficha = j.ficha; etiquetasUsadas = j.etiquetas || etiquetasUsadas;
        const i = contactos.findIndex(x => x.id === j.contacto.id);
        if (i >= 0) contactos[i] = { ...contactos[i], ...j.contacto };
        pintarFiltroEtiquetas(); pintarLista(); pintarPanel(true);
        return j;
    }
    const sec = (titulo, ...hijos) => h('section', { class: 'wab-ficha-sec' }, h('h3', {}, titulo), ...hijos);
    const dato = (icono, txt, href) => txt ? h(href ? 'a' : 'p', { class: 'wab-dato' + (href ? ' hover:underline' : ''), href, target: href ? '_blank' : null, rel: href ? 'noopener' : null }, ico(icono), h('span', { class: 'min-w-0 truncate' }, txt)) : null;
    function pintarPanel(suave) {
        if (!panelAbierto || !actual) return;
        // Al refrescar no se repinta mientras escribe en las notas o en una etiqueta.
        if (suave && panel.contains(document.activeElement) && ['TEXTAREA', 'INPUT'].includes(document.activeElement.tagName)) return;
        const c = actual, f = ficha || {};
        const cuerpo = [];
        cuerpo.push(h('div', { class: 'wab-ficha-perfil' }, avatar(c, 'xxl'), h('p', { class: 'mt-2 text-lg font-semibold text-azul-950' }, c.nombre), h('p', { class: 'text-sm text-gray-500' }, c.numero),
            c.perfil && c.perfil !== c.nombre ? h('p', { class: 'text-xs text-gray-400' }, '~' + c.perfil) : null));
        // Etapa
        const sel = h('select', { class: 'campo !py-1.5 text-sm', 'aria-label': 'Etapa', onchange: (e) => actualizar({ etapa: e.target.value }).catch(err => aviso(err.message)) },
            ...Object.entries(W.etapas).map(([k, t]) => h('option', { value: k, selected: k === c.etapa }, t)));
        cuerpo.push(sec('Etapa', sel));
        // Etiquetas
        const lista = c.etiquetas || [];
        const dl = h('datalist', { id: 'wabEtqSug' }, ...etiquetasUsadas.filter(t => !lista.includes(t)).map(t => h('option', { value: t })));
        const inp = h('input', { class: 'wab-etq-input', placeholder: '+ Etiqueta', list: 'wabEtqSug', maxlength: 30, 'aria-label': 'Agregar etiqueta' });
        const agregarEtq = () => { const v = inp.value.trim(); if (!v) return; inp.value = ''; actualizar({ etiquetas: [...lista, v] }).catch(err => aviso(err.message)); };
        inp.addEventListener('keydown', (e) => { if (e.key === 'Enter' || e.key === ',') { e.preventDefault(); agregarEtq(); } });
        inp.addEventListener('change', () => { if (etiquetasUsadas.includes(inp.value.trim())) agregarEtq(); });
        cuerpo.push(sec('Etiquetas', h('div', { class: 'flex flex-wrap items-center gap-1.5' }, ...lista.map(t => etiqueta(t, () => actualizar({ etiquetas: lista.filter(x => x !== t) }).catch(err => aviso(err.message)))), inp, dl)));
        // Cliente
        if (f.cliente) {
            cuerpo.push(sec('Cliente',
                dato('briefcase', f.cliente.profesion), dato('mail', f.cliente.correo, f.cliente.correo ? 'mailto:' + f.cliente.correo : null), dato('phone', f.cliente.telefono),
                h('div', { class: 'flex flex-wrap gap-x-4 gap-y-1 text-sm' },
                    h('a', { href: f.cliente.ficha, class: 'inline-flex items-center gap-1 font-semibold text-azul-800 hover:underline' }, ico('id-card'), 'Ficha'),
                    h('a', { href: f.cliente.cv, target: '_blank', rel: 'noopener', class: 'inline-flex items-center gap-1 font-semibold text-azul-800 hover:underline' }, ico('file-text'), 'Ver CV'),
                    h('a', { href: f.cliente.tarjeta, class: 'inline-flex items-center gap-1 font-semibold text-azul-800 hover:underline' }, ico('contact'), 'Tarjeta')),
                h('div', { class: 'wab-ficha-acciones' },
                    h('button', { type: 'button', class: 'wab-accion pri', disabled: c.no_contactar, onclick: () => abrirDocumento('cv') }, ico('file-text'), 'Enviar CV'),
                    h('button', { type: 'button', class: 'wab-accion', disabled: c.no_contactar, onclick: () => abrirDocumento('tarjeta') }, ico('contact'), 'Enviar tarjeta'))));
        } else {
            const res = h('div', { class: 'grid gap-1' });
            const buscar = h('input', { type: 'search', class: 'campo !py-1.5 text-sm', placeholder: 'Buscar cliente por nombre o cédula', 'aria-label': 'Buscar cliente para vincular' });
            let t = null;
            buscar.addEventListener('input', () => {
                clearTimeout(t);
                t = setTimeout(async () => {
                    const q = buscar.value.trim();
                    if (q.length < 2) { res.replaceChildren(); return; }
                    try {
                        const l = await api(W.clientes + '?q=' + encodeURIComponent(q));
                        res.replaceChildren(...(l.length ? l.slice(0, 6).map(x => h('button', { type: 'button', class: 'wab-entrega w-full text-left hover:bg-emerald-50', onclick: () => actualizar({ cliente_id: x.id }).catch(err => aviso(err.message)) },
                            ico('link-2'), h('span', { class: 'min-w-0 flex-1 truncate' }, x.nombre), h('small', { class: 'text-gray-500' }, x.telefono))) : [h('p', { class: 'text-xs text-gray-500' }, 'Sin resultados.')]));
                    } catch { /* nada */ }
                }, 300);
            });
            cuerpo.push(sec('Cliente', h('p', { class: 'text-sm text-gray-500' }, 'Este número no está vinculado a un cliente. Vincúlelo para enviarle su CV o su tarjeta.'), buscar, res));
        }
        // Notas
        const notas = h('textarea', { class: 'wab-notas', maxlength: 5000, placeholder: 'Notas internas (solo las ve usted)…', 'aria-label': 'Notas del contacto' });
        notas.value = f.notas || '';
        const guardado = h('small', { class: 'text-xs text-gray-400' }, '');
        let tn = null;
        const guardarNotas = async () => { clearTimeout(tn); if ((ficha?.notas || '') === notas.value) return; guardado.textContent = 'Guardando…'; try { await api(W.api + '/contactos/' + c.id, { method: 'PATCH', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ notas: notas.value }) }); if (ficha) ficha.notas = notas.value; guardado.textContent = '✓ Guardado'; } catch (err) { guardado.textContent = ''; aviso(err.message); } };
        notas.addEventListener('input', () => { clearTimeout(tn); guardado.textContent = ''; tn = setTimeout(guardarNotas, 1200); });
        notas.addEventListener('blur', guardarNotas);
        cuerpo.push(sec('Notas', notas, guardado));
        // Envíos de CV / tarjeta
        if (f.entregas?.length) {
            const colores = { esperando: 'aviso', enviando: 'info', enviado: 'ok', rechazado: '', vencido: '', fallido: 'error' };
            cuerpo.push(sec('CV y tarjetas enviados', ...f.entregas.map(e => h('div', { class: 'wab-entrega' },
                ico(e.tipo === 'cv' ? 'file-text' : 'contact'),
                h('span', { class: 'min-w-0 flex-1' }, h('span', { class: 'block font-semibold text-gray-800' }, e.nombre), h('small', { class: 'block text-xs text-gray-500' }, corta(e.cuando) + (e.error ? ' · ' + e.error : ''))),
                h('span', { class: 'wab-badge ' + (colores[e.estado] || '') }, e.estado_texto),
                e.estado === 'fallido' ? h('button', { type: 'button', class: 'wab-icono-btn !size-7', title: 'Reintentar', 'aria-label': 'Reintentar', onclick: async () => { try { await api(W.api + '/entregas/' + e.id + '/reintentar', { method: 'POST' }); recargarFicha(); refrescar(); } catch (err) { aviso(err.message); } } }, ico('refresh-cw')) : null))));
        }
        // Acciones
        cuerpo.push(sec('Conversación',
            h('div', { class: 'grid grid-cols-2 gap-2' },
                h('button', { type: 'button', class: 'wab-accion', onclick: () => actualizar({ fijado: !c.fijado }) }, ico(c.fijado ? 'pin-off' : 'pin'), c.fijado ? 'Desfijar' : 'Fijar'),
                h('button', { type: 'button', class: 'wab-accion', onclick: () => actualizar({ archivado: !c.archivado }) }, ico(c.archivado ? 'archive-restore' : 'archive'), c.archivado ? 'Desarchivar' : 'Archivar')),
            f.desde ? h('p', { class: 'text-xs text-gray-400' }, 'Primer contacto: ' + new Date(f.desde).toLocaleDateString('es-CR', { dateStyle: 'medium' }) + ' · ' + (f.total || 0) + ' mensajes') : null));
        panelCuerpo.replaceChildren(...cuerpo);
    }
    const cerrarMenu = cerrarMenus;
    $('wabFijar').onclick = () => { cerrarMenu(); actualizar({ fijado: !actual.fijado }).catch(err => aviso(err.message)); };
    $('wabArchivar').onclick = () => { cerrarMenu(); actualizar({ archivado: !actual.archivado }).then(() => { if (actual.archivado) window.jzAlerta?.({ icon: 'success', title: 'Conversación archivada' }); }).catch(err => aviso(err.message)); };
    $('wabNoLeido').onclick = async () => { cerrarMenu(); try { await actualizar({ no_leido: true }); cerrarChat(); cargarLista(); } catch (err) { aviso(err.message); } };

    // ───────── Respuestas rápidas («/atajo» en el chat)
    const rapidas = $('wabRapidas');
    let rapSel = 0, rapVisibles = [];
    const conNombre = (t) => t.replace(/\{nombre\}/gi, (actual?.nombre || '').split(' ')[0] || '');
    function usarRapida(r) {
        texto.value = conNombre(r.texto); rapidas.hidden = true;
        texto.dispatchEvent(new Event('input')); texto.focus();
    }
    function pintarRapidas() {
        const m = texto.value.match(/^\/(\S*)$/);
        if (!m || texto.disabled) { rapidas.hidden = true; return; }
        const q = m[1].toLowerCase();
        rapVisibles = respuestas.filter(r => r.atajo.includes(q) || r.texto.toLowerCase().includes(q)).slice(0, 8);
        rapSel = Math.min(rapSel, Math.max(0, rapVisibles.length - 1));
        rapidas.replaceChildren(...(rapVisibles.length
            ? rapVisibles.map((r, i) => h('button', { type: 'button', role: 'option', class: i === rapSel ? 'activo' : '', 'aria-selected': i === rapSel ? 'true' : 'false', onmousedown: (e) => { e.preventDefault(); usarRapida(r); } }, h('b', {}, '/' + r.atajo), h('span', {}, r.texto)))
            : [h('button', { type: 'button', onmousedown: (e) => { e.preventDefault(); abrirRapidas(); } }, h('b', {}, respuestas.length ? 'Sin coincidencias' : 'Todavía no hay respuestas rápidas'), h('span', {}, 'Toque aquí para crearlas.'))]));
        rapidas.hidden = false;
    }
    texto.addEventListener('input', pintarRapidas);
    texto.addEventListener('keydown', (e) => {
        if (rapidas.hidden || !rapVisibles.length) { if (e.key === 'Escape') rapidas.hidden = true; return; }
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); rapSel = (rapSel + (e.key === 'ArrowDown' ? 1 : -1) + rapVisibles.length) % rapVisibles.length; pintarRapidas(); }
        else if (e.key === 'Enter' || e.key === 'Tab') { e.preventDefault(); e.stopImmediatePropagation(); usarRapida(rapVisibles[rapSel]); }
        else if (e.key === 'Escape') rapidas.hidden = true;
    }, true);
    texto.addEventListener('blur', () => setTimeout(() => { rapidas.hidden = true; }, 150));
    $('wabRapidasBtn').onclick = () => { cerrarMenus(); if (texto.disabled) { abrirRapidas(); return; } texto.value = '/'; texto.focus(); pintarRapidas(); };
    function pintarListaRapidas() {
        $('wabRapLista').replaceChildren(...(respuestas.length ? respuestas.map(r => h('li', { class: 'wab-entrega' },
            h('span', { class: 'min-w-0 flex-1' }, h('b', { class: 'block font-mono text-xs text-emerald-700' }, '/' + r.atajo), h('span', { class: 'line-clamp-2 block text-gray-700' }, r.texto)),
            h('button', { type: 'button', class: 'wab-icono-btn !size-8', title: 'Editar', 'aria-label': 'Editar /' + r.atajo, onclick: () => { $('wabRapId').value = r.id; $('wabRapAtajo').value = r.atajo; $('wabRapTexto').value = r.texto; $('wabRapAtajo').focus(); } }, ico('pencil')),
            h('button', { type: 'button', class: 'wab-icono-btn !size-8', title: 'Borrar', 'aria-label': 'Borrar /' + r.atajo, onclick: async () => { try { respuestas = await api(W.api + '/respuestas/' + r.id, { method: 'DELETE' }); pintarListaRapidas(); } catch (err) { aviso(err.message); } } }, ico('trash-2'))))
            : [h('li', { class: 'rounded-lg bg-gray-50 p-4 text-center text-sm text-gray-500' }, 'Todavía no hay respuestas rápidas.')]));
    }
    function abrirRapidas() { cerrarMenu(); pintarListaRapidas(); $('wabRapLimpiar').click(); $('wabDlgRapidas').showModal(); }
    $('wabRapidasBtn2').onclick = abrirRapidas;
    $('wabRapLimpiar').onclick = () => { $('wabRapId').value = ''; $('wabRapAtajo').value = ''; $('wabRapTexto').value = ''; };
    $('wabRapGuardar').onclick = async () => {
        const atajo = $('wabRapAtajo').value.trim().replace(/^\//, ''), t = $('wabRapTexto').value.trim();
        if (!atajo || !t) { aviso('Escriba el atajo y el texto.'); return; }
        try {
            respuestas = await api(W.api + '/respuestas', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ id: $('wabRapId').value || null, atajo, texto: t }) });
            pintarListaRapidas(); $('wabRapLimpiar').click();
        } catch (err) { aviso(err.message); }
    };

    // ───────── arranque y actualización automática
    cargarLista().then(() => {
        if (W.abrir) abrir(W.abrir).then(() => { if (W.accion) setTimeout(() => abrirDocumento(W.accion), 300); });
        else {
            const q = new URLSearchParams(location.search).get('contacto');
            if (q) abrir(+q);
        }
    });
    try { if (localStorage.getItem('wabPanel') === '1' && window.matchMedia('(min-width: 1280px)').matches) { panelAbierto = true; panel.hidden = false; raiz.classList.add('con-info'); } } catch { /* nada */ }
    setInterval(refrescar, 4000);
    setInterval(() => { if (!document.hidden) cargarLista(); }, 12000);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) { refrescar(); cargarLista(); } });
})();
