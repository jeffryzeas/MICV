/* Chats de Telegram: lista, conversación y respuesta (cuenta de Telegram del sistema). */
(() => {
    'use strict';
    const T = window.TGC, raiz = document.getElementById('tgc');
    if (!T || !raiz) return;
    const $ = (id) => document.getElementById(id);
    const csrf = () => document.querySelector('meta[name=csrf-token]')?.content || '';
    const h = (tag, attrs = {}, ...hijos) => {
        const e = document.createElement(tag);
        for (const [k, v] of Object.entries(attrs || {})) {
            if (v === null || v === undefined || v === false) continue;
            if (k.startsWith('on') && typeof v === 'function') e.addEventListener(k.slice(2), v);
            else if (k === 'class') e.className = v;
            else e.setAttribute(k, v === true ? '' : v);
        }
        for (const x of hijos.flat()) if (x !== null && x !== undefined && x !== false) e.append(x instanceof Node ? x : document.createTextNode(String(x)));
        return e;
    };
    const iniciales = (n) => (String(n || '?').trim().split(/\s+/).slice(0, 2).map(p => p[0]).join('') || '?').toUpperCase();
    const fecha = (ts) => new Date(ts * 1000);
    const hora = (ts) => fecha(ts).toLocaleTimeString('es-CR', { hour: 'numeric', minute: '2-digit' });
    function corta(ts) {
        if (!ts) return '';
        const d = fecha(ts), hoy = new Date();
        if (d.toDateString() === hoy.toDateString()) return hora(ts);
        const ayer = new Date(hoy); ayer.setDate(hoy.getDate() - 1);
        if (d.toDateString() === ayer.toDateString()) return 'Ayer';
        return d.toLocaleDateString('es-CR', { day: 'numeric', month: 'short' });
    }
    function dia(ts) {
        const d = fecha(ts), hoy = new Date();
        if (d.toDateString() === hoy.toDateString()) return 'Hoy';
        const ayer = new Date(hoy); ayer.setDate(hoy.getDate() - 1);
        if (d.toDateString() === ayer.toDateString()) return 'Ayer';
        return d.toLocaleDateString('es-CR', { weekday: 'long', day: 'numeric', month: 'long' });
    }
    const TIPOS = { foto: '📷 Foto', voz: '🎤 Nota de voz', video: '🎬 Video', sticker: '💟 Sticker', documento: '📄 Documento', ubicacion: '📍 Ubicación', contacto: '👤 Contacto' };
    const resumen = (u) => u ? (u.texto || TIPOS[u.tipo] || 'Mensaje') : '';

    let chats = [], actual = null, ultimoId = 0, ultimoDia = '', visto = 0, enviando = false;
    const vistos = new Map();
    const lista = $('tgcLista'), caja = $('tgcMensajes');

    async function pedir(url, op = {}) {
        const r = await fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf() }, ...op });
        const j = await r.json().catch(() => ({}));
        if (!r.ok) { const e = new Error(j.message || 'No se pudo completar.'); e.estado = r.status; e.motivo = j.motivo; throw e; }
        return j;
    }

    // ── Lista
    function pintarLista() {
        const q = $('tgcBuscar').value.trim().toLowerCase();
        const vis = chats.filter(c => !q || c.nombre.toLowerCase().includes(q) || (c.usuario || '').toLowerCase().includes(q) || (c.telefono || '').includes(q));
        lista.replaceChildren(...vis.map(c => h('li', {}, h('button', { type: 'button', class: 'wab-item' + (actual?.id === c.id ? ' activo' : ''), onclick: () => abrir(c) },
            h('span', { class: 'wab-avatar' }, iniciales(c.nombre)),
            h('span', { class: 'min-w-0 flex-1' },
                h('span', { class: 'wab-item-fila' }, h('strong', { class: 'truncate' }, c.nombre), h('small', { class: c.no_leidos ? 'font-semibold text-sky-600' : '' }, corta(c.ultimo?.fecha))),
                h('span', { class: 'wab-item-fila' },
                    h('span', { class: 'wab-item-txt' }, c.ultimo?.saliente ? '✓ ' : '', resumen(c.ultimo)),
                    c.no_leidos ? h('span', { class: 'wab-noleidos' }, String(c.no_leidos)) : null))))));
        if (!vis.length) lista.append(h('li', { class: 'p-6 text-center text-sm text-gray-500' }, chats.length ? 'Ningún chat coincide.' : 'Todavía no hay chats privados.'));
    }
    let errorLista = '';
    async function cargarLista() {
        try {
            chats = await pedir(T.lista);
            errorLista = '';
            if (actual) { const a = chats.find(c => c.id === actual.id); if (a) actual = { ...actual, ...a }; }
            pintarLista();
        } catch (e) {
            // «Ocupada» o límite: se reintenta solo en la próxima vuelta.
            if (e.estado === 429) return;
            if (!chats.length || e.message !== errorLista) { errorLista = e.message; lista.replaceChildren(h('li', { class: 'p-6 text-center text-sm text-red-700' }, e.message)); }
        }
    }
    $('tgcBuscar').addEventListener('input', pintarLista);
    $('tgcRefrescar').addEventListener('click', cargarLista);

    // ── Conversación
    function burbuja(m) {
        const b = h('div', { class: 'wab-msg ' + (m.saliente ? 'yo' : 'ellos'), 'data-id': m.id });
        if (m.responde_a) { const o = caja.querySelector(`[data-id="${m.responde_a}"] .wab-msg-txt`); b.append(h('span', { class: 'wab-msg-cita' }, o ? o.textContent.slice(0, 120) : 'Respuesta a un mensaje')); }
        if (m.tipo !== 'texto') b.append(h('span', { class: 'wab-msg-pl' }, (TIPOS[m.tipo] || 'Archivo') + (m.archivo ? ' · ' + m.archivo : '')));
        if (m.texto) b.append(h('span', { class: 'wab-msg-txt' }, m.texto));
        const pie = h('span', { class: 'wab-msg-pie' }, h('span', {}, hora(m.fecha)));
        if (m.saliente) pie.append(h('span', { class: 'ml-1 ' + (m.pendiente ? 'text-gray-400' : (m.id && m.id <= visto ? 'text-sky-500' : 'text-gray-400')), title: m.pendiente ? 'Enviando' : (m.id <= visto ? 'Leído' : 'Enviado') }, m.pendiente ? '🕓' : (m.id <= visto ? '✓✓' : '✓')));
        b.append(pie);
        b.dataset.t = String(m.fecha);
        return b;
    }
    function agregar(m) {
        if (vistos.has(m.id)) { const viejo = vistos.get(m.id), nuevo = burbuja(m); viejo.replaceWith(nuevo); vistos.set(m.id, nuevo); return; }
        ultimoId = Math.max(ultimoId, m.id);
        const d = dia(m.fecha);
        if (d !== ultimoDia) { caja.append(h('div', { class: 'wab-dia' }, h('span', {}, d))); ultimoDia = d; }
        const b = burbuja(m); vistos.set(m.id, b); caja.append(b);
    }
    function repintarVistos() {
        caja.querySelectorAll('.wab-msg.yo').forEach(b => {
            const id = +b.dataset.id, s = b.querySelector('.wab-msg-pie span:last-child');
            if (s && id && id <= visto && s.textContent === '✓') { s.textContent = '✓✓'; s.className = 'ml-1 text-sky-500'; s.title = 'Leído'; }
        });
    }
    async function abrir(c) {
        actual = c; ultimoId = 0; ultimoDia = ''; visto = 0; vistos.clear();
        caja.replaceChildren(h('p', { class: 'm-auto text-sm text-gray-500' }, 'Cargando mensajes…'));
        raiz.dataset.vista = 'chat';
        $('tgcVacio').hidden = true; ['tgcCab', 'tgcMensajes', 'tgcRedactar'].forEach(x => $(x).hidden = false);
        $('tgcAvatar').textContent = iniciales(c.nombre);
        $('tgcNombre').textContent = c.nombre;
        $('tgcSub').textContent = [c.telefono, c.usuario ? '@' + c.usuario : ''].filter(Boolean).join(' · ') || 'Telegram';
        const ab = $('tgcAbrir'); ab.hidden = !c.usuario; if (c.usuario) ab.href = 'https://t.me/' + encodeURIComponent(c.usuario);
        $('tgcAviso').hidden = true;
        pintarLista();
        try {
            const j = await pedir(`${T.base}/${c.id}/mensajes?leer=1`);
            if (actual?.id !== c.id) return;
            caja.replaceChildren(); visto = j.visto || 0;
            j.mensajes.forEach(agregar);
            if (!j.mensajes.length) caja.append(h('p', { class: 'm-auto text-sm text-gray-500' }, 'Sin mensajes recientes.'));
            caja.scrollTop = caja.scrollHeight;
            c.no_leidos = 0; pintarLista();
        } catch (e) {
            if (actual?.id !== c.id) return;
            caja.replaceChildren(h('p', { class: 'm-auto max-w-sm text-center text-sm text-red-700' }, e.estado === 429 ? 'Telegram está ocupado. Se vuelve a intentar en unos segundos…' : e.message));
        }
        $('tgcTexto').focus();
    }
    async function refrescar() {
        if (!actual || document.hidden) return;
        const id = actual.id;
        try {
            const j = await pedir(`${T.base}/${id}/mensajes?desde=${ultimoId}&leer=1`);
            if (actual?.id !== id) return;
            if (!ultimoId && caja.querySelector('p')) caja.replaceChildren();
            const abajo = caja.scrollHeight - caja.scrollTop - caja.clientHeight < 80;
            if (j.visto > visto) { visto = j.visto; repintarVistos(); }
            j.mensajes.forEach(agregar);
            if (j.mensajes.length && abajo) caja.scrollTop = caja.scrollHeight;
        } catch (e) { /* se reintenta en la próxima vuelta */ }
    }
    $('tgcAtras').addEventListener('click', () => { raiz.dataset.vista = 'lista'; actual = null; pintarLista(); });

    // ── Responder
    const texto = $('tgcTexto');
    texto.addEventListener('input', () => { texto.style.height = 'auto'; texto.style.height = Math.min(texto.scrollHeight, 160) + 'px'; });
    texto.addEventListener('keydown', e => { if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); enviar(); } });
    $('tgcEnviar').addEventListener('click', enviar);
    async function enviar() {
        const t = texto.value.trim();
        if (!t || !actual || enviando) return;
        enviando = true; $('tgcEnviar').disabled = true; $('tgcAviso').hidden = true;
        const temporal = burbuja({ id: 0, saliente: true, texto: t, tipo: 'texto', fecha: Math.floor(Date.now() / 1000), pendiente: true });
        caja.querySelector('p')?.remove();
        caja.append(temporal); caja.scrollTop = caja.scrollHeight;
        texto.value = ''; texto.style.height = 'auto';
        try {
            const m = await pedir(`${T.base}/${actual.id}/enviar`, { method: 'POST', body: JSON.stringify({ texto: t }) });
            temporal.remove(); agregar(m); caja.scrollTop = caja.scrollHeight;
            cargarLista();
        } catch (e) {
            temporal.remove(); texto.value = t;
            const av = $('tgcAviso'); av.textContent = e.message; av.hidden = false;
        } finally { enviando = false; $('tgcEnviar').disabled = false; texto.focus(); }
    }

    cargarLista();
    setInterval(refrescar, 6000);
    setInterval(() => { if (!document.hidden) cargarLista(); }, 20000);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) { refrescar(); cargarLista(); } });
})();
