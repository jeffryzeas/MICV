/* Bandeja de WhatsApp (API oficial). Todo lo que escribe el cliente se pinta como texto, nunca como HTML. */
(() => {
    'use strict';
    const W = window.WAB;
    if (!W) return;
    const $ = (id) => document.getElementById(id);
    const raiz = $('wab'), lista = $('wabLista'), caja = $('wabMensajes'), texto = $('wabTexto');
    const csrf = () => document.querySelector('meta[name=csrf-token]')?.content || '';
    let actual = null, ultimoId = 0, archivo = null, respondeA = null;
    const vistos = new Map(); // id → nodo del mensaje
    let contactos = [];

    // ───────── utilidades
    const NS = 'http://www.w3.org/2000/svg';
    function h(tag, attrs = {}, ...hijos) {
        const e = document.createElement(tag);
        for (const [k, v] of Object.entries(attrs || {})) {
            if (v === null || v === undefined || v === false) continue;
            if (k === 'class') e.className = v;
            else if (k === 'text') e.textContent = v;
            else if (k.startsWith('on')) e.addEventListener(k.slice(2), v);
            else e.setAttribute(k, v === true ? '' : v);
        }
        for (const c of hijos.flat()) if (c !== null && c !== undefined && c !== false) e.append(c instanceof Node ? c : document.createTextNode(String(c)));
        return e;
    }
    function svg(d, cls = 'size-4') {
        const s = document.createElementNS(NS, 'svg');
        s.setAttribute('viewBox', '0 0 24 24'); s.setAttribute('fill', 'none'); s.setAttribute('stroke', 'currentColor'); s.setAttribute('stroke-width', '2'); s.setAttribute('stroke-linecap', 'round'); s.setAttribute('stroke-linejoin', 'round'); s.setAttribute('class', cls); s.setAttribute('aria-hidden', 'true');
        for (const p of [].concat(d)) { const x = document.createElementNS(NS, 'path'); x.setAttribute('d', p); s.append(x); }
        return s;
    }
    const IC = {
        check: 'M20 6 9 17l-5-5', checks: ['M18 6 7 17l-5-5', 'm22 10-7.5 7.5L13 16'], reloj: ['M12 6v6l4 2', 'M22 12a10 10 0 1 1-20 0 10 10 0 0 1 20 0'],
        alerta: ['M12 8v4', 'M12 16h.01', 'M22 12a10 10 0 1 1-20 0 10 10 0 0 1 20 0'], doc: ['M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7Z', 'M14 2v4a2 2 0 0 0 2 2h4'],
        bajar: ['M12 15V3', 'M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4', 'm7 10 5 5 5-5'], responder: ['m9 17-5-5 5-5', 'M20 18v-2a4 4 0 0 0-4-4H4'],
    };
    async function api(url, opciones = {}) {
        const r = await fetch(url, { credentials: 'same-origin', ...opciones, headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), ...(opciones.headers || {}) } });
        const j = await r.json().catch(() => ({}));
        if (!r.ok) throw Object.assign(new Error(j.message || (j.errors && Object.values(j.errors)[0]?.[0]) || 'No se pudo completar.'), { datos: j });
        return j;
    }
    const aviso = (t, icono = 'error') => window.jzAlerta ? jzAlerta({ icon: icono, title: t }) : alert(t);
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
    /** Texto con enlaces y *negrita* / _cursiva_ de WhatsApp, sin innerHTML. */
    function formato(t) {
        const frag = document.createDocumentFragment();
        String(t || '').split(/(https?:\/\/[^\s<]+)/g).forEach((parte, i) => {
            if (i % 2) { frag.append(h('a', { href: parte, target: '_blank', rel: 'noopener noreferrer' }, parte)); return; }
            parte.split(/(\*[^*\n]+\*|_[^_\n]+_)/g).forEach((p, j) => {
                if (j % 2) frag.append(h(p[0] === '*' ? 'strong' : 'em', {}, p.slice(1, -1)));
                else if (p) frag.append(p);
            });
        });
        return frag;
    }

    // ───────── lista de conversaciones
    function avatar(c) {
        const a = h('span', { class: 'wab-avatar' });
        if (c.cliente?.foto) a.append(h('img', { src: c.cliente.foto, alt: '', loading: 'lazy' }));
        else a.textContent = c.iniciales;
        return a;
    }
    function pintarLista() {
        lista.replaceChildren(...contactos.map(c => {
            const ult = c.ultimo;
            const li = h('li', {}, h('button', { type: 'button', class: 'wab-item' + (actual?.id === c.id ? ' activo' : ''), onclick: () => abrir(c.id) },
                avatar(c),
                h('span', { class: 'min-w-0 flex-1' },
                    h('span', { class: 'wab-item-fila' }, h('strong', { class: 'truncate' }, c.nombre), h('small', { class: c.no_leidos ? 'text-emerald-600 font-semibold' : '' }, corta(c.cuando))),
                    h('span', { class: 'wab-item-fila' },
                        h('span', { class: 'wab-item-txt' }, ult?.yo ? marca(ult.estado, true) : null, ult ? ult.texto : (c.cliente ? 'Cliente · ' + c.numero : c.numero)),
                        c.no_leidos ? h('span', { class: 'wab-noleidos' }, String(c.no_leidos)) : (c.no_contactar ? h('span', { class: 'wab-badge error' }, 'Baja') : null)))));
            return li;
        }));
        if (!contactos.length) lista.append(h('li', { class: 'p-6 text-center text-sm text-gray-500' }, $('wabBuscar').value ? 'Sin resultados.' : 'Todavía no hay conversaciones.'));
    }
    let buscarT = null;
    async function cargarLista() {
        try {
            contactos = await api(W.api + '/contactos?q=' + encodeURIComponent($('wabBuscar').value.trim()));
            pintarLista();
        } catch { /* se reintenta en el próximo ciclo */ }
    }
    $('wabBuscar').addEventListener('input', () => { clearTimeout(buscarT); buscarT = setTimeout(cargarLista, 300); });
    $('wabNuevoBtn').onclick = () => { const f = $('wabNuevo'); f.hidden = !f.hidden; if (!f.hidden) f.numero.focus(); };
    $('wabNuevo').onsubmit = async (e) => {
        e.preventDefault();
        try {
            const c = await api(W.api + '/contactos', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ numero: e.target.numero.value, codigo: e.target.codigo.value }) });
            e.target.reset(); e.target.hidden = true;
            await cargarLista(); abrir(c.id);
        } catch (err) { aviso(err.message); }
    };

    // ───────── conversación
    function marca(estado, chica) {
        const cls = chica ? 'size-3.5' : 'size-4';
        const m = {
            programado: [IC.reloj, 'Programado'], pendiente: [IC.reloj, 'Enviando'], enviado: [IC.check, 'Enviado'],
            entregado: [IC.checks, 'Entregado'], leido: [IC.checks, 'Leído'], fallido: [IC.alerta, 'No se envió'], cancelado: [IC.alerta, 'Cancelado'],
        }[estado];
        if (!m) return null;
        const s = h('span', { class: 'wab-tick ' + estado, title: m[1], 'aria-label': m[1] });
        s.append(svg(m[0], cls));
        return s;
    }
    function contenidoArchivo(m) {
        if (!m.archivo) return null;
        const mime = m.mime || '';
        if (m.tipo === 'image' || m.tipo === 'sticker' || (m.tipo === 'template' && mime.startsWith('image/')))
            return h('a', { href: m.archivo, target: '_blank', rel: 'noopener', class: 'wab-img' }, h('img', { src: m.archivo, alt: m.archivo_nombre || 'Imagen', loading: 'lazy' }));
        if (m.tipo === 'audio') return h('audio', { src: m.archivo, controls: true, preload: 'none' });
        if (m.tipo === 'video') return h('video', { src: m.archivo, controls: true, preload: 'none', class: 'wab-video' });
        const d = h('a', { href: m.archivo, target: '_blank', rel: 'noopener', class: 'wab-doc' });
        d.append(svg(IC.doc, 'size-7 shrink-0'), h('span', { class: 'min-w-0 flex-1 truncate' }, m.archivo_nombre || 'Documento'), svg(IC.bajar, 'size-4 shrink-0'));
        return d;
    }
    function burbuja(m) {
        const b = h('div', { class: 'wab-msg ' + (m.yo ? 'yo' : 'ellos') + (m.estado === 'cancelado' ? ' cancelado' : ''), 'data-id': m.id });
        if (m.plantilla) b.append(h('span', { class: 'wab-msg-pl' }, 'Plantilla · ' + m.plantilla));
        if (m.origen === 'celular') b.append(h('span', { class: 'wab-msg-pl' }, '📱 Enviado desde el celular'));
        if (m.responde_a) {
            const orig = caja.querySelector(`[data-wamid="${CSS.escape(m.responde_a)}"] .wab-msg-txt`);
            b.append(h('span', { class: 'wab-msg-cita' }, orig ? orig.textContent.slice(0, 120) : 'Respuesta a un mensaje'));
        }
        const arch = contenidoArchivo(m);
        if (arch) b.append(arch);
        if (m.texto) b.append(h('span', { class: 'wab-msg-txt' }, formato(m.texto)));
        if (!m.texto && !arch) b.append(h('span', { class: 'wab-msg-txt italic text-gray-500' }, m.tipo === 'reaction' ? 'Reacción' : 'Mensaje'));
        const pie = h('span', { class: 'wab-msg-pie' });
        if (m.programado && m.estado === 'programado') pie.append('Programado: ' + new Date(m.programado).toLocaleString('es-CR', { dateStyle: 'medium', timeStyle: 'short' }) + ' ');
        else pie.append(hora(m.hora));
        if (m.yo) pie.append(marca(m.estado));
        b.append(pie);
        if (m.yo && m.estado === 'fallido') {
            b.append(h('span', { class: 'wab-msg-error' }, m.error || 'No se pudo enviar.'),
                h('button', { type: 'button', class: 'wab-msg-accion', onclick: () => accionMensaje(m, 'reintentar') }, 'Reintentar'));
        }
        if (m.yo && m.estado === 'programado') b.append(h('button', { type: 'button', class: 'wab-msg-accion', onclick: () => accionMensaje(m, 'cancelar') }, 'Cancelar envío'));
        if (!m.yo && m.wamid) {
            b.dataset.wamid = m.wamid;
            b.append(h('button', { type: 'button', class: 'wab-msg-resp', title: 'Responder', 'aria-label': 'Responder a este mensaje', onclick: () => responder(m) }, svg(IC.responder, 'size-4')));
        }
        return b;
    }
    let ultimoDia = '';
    function agregar(m) {
        if (vistos.has(m.id)) { const viejo = vistos.get(m.id); const nuevo = burbuja(m); nuevo.dataset.t = viejo.dataset.t; viejo.replaceWith(nuevo); vistos.set(m.id, nuevo); return; }
        ultimoId = Math.max(ultimoId, m.id);
        const b = burbuja(m);
        b.dataset.t = new Date(m.hora).getTime();
        vistos.set(m.id, b);
        // El historial del celular puede llegar después con fechas viejas: se ubica en su lugar.
        const posterior = [...caja.querySelectorAll('.wab-msg')].find(x => +x.dataset.t > +b.dataset.t);
        if (posterior) { posterior.before(b); return; }
        const d = dia(m.hora);
        if (d !== ultimoDia) { caja.append(h('div', { class: 'wab-dia' }, h('span', {}, d))); ultimoDia = d; }
        caja.append(b);
    }
    function cabecera(c) {
        actual = c;
        const av = $('wabCabAvatar'); av.replaceWith(Object.assign(avatar(c), { id: 'wabCabAvatar' }));
        $('wabCabNombre').textContent = c.nombre;
        $('wabCabSub').textContent = c.numero + (c.perfil && c.perfil !== c.nombre ? ' · ~' + c.perfil : '');
        const f = $('wabFicha'); f.hidden = !c.cliente; if (c.cliente) f.href = c.cliente.url;
        $('wabCvBtn').hidden = !c.cliente;
        $('wabBaja').textContent = c.no_contactar ? 'Permitir mensajes otra vez' : 'Marcar «no contactar»';
        const v = $('wabVentana');
        if (c.no_contactar) { v.className = 'wab-ventana error'; v.textContent = 'Pidió no recibir mensajes'; }
        else if (c.ventana) {
            const horas = Math.max(0, Math.round((new Date(c.ventana_cierra) - Date.now()) / 36e5));
            v.className = 'wab-ventana ok'; v.textContent = 'Puede escribir libre · ' + (horas >= 1 ? horas + ' h' : 'menos de 1 h');
            v.title = 'El cliente escribió en las últimas 24 h. Cierra: ' + new Date(c.ventana_cierra).toLocaleString('es-CR');
        } else { v.className = 'wab-ventana aviso'; v.textContent = 'Solo plantillas'; v.title = 'Pasaron más de 24 h desde el último mensaje del cliente.'; }
        const cerrada = !c.ventana || c.no_contactar;
        texto.disabled = cerrada;
        $('wabAdjuntar').disabled = cerrada;
        const av2 = $('wabAviso');
        av2.hidden = !cerrada;
        if (cerrada) {
            av2.replaceChildren(h('span', {}, c.no_contactar ? 'Este contacto escribió BAJA: no se le pueden enviar mensajes.' : 'Para escribirle, use una plantilla aprobada. Cuando el cliente responda, podrá escribir libremente por 24 h.'),
                c.no_contactar ? '' : h('button', { type: 'button', class: 'btn btn-pri !py-1.5', onclick: abrirPlantilla }, 'Usar plantilla'));
        }
        texto.placeholder = cerrada ? 'Use una plantilla' : 'Escriba un mensaje';
    }
    async function abrir(id) {
        const mismo = actual?.id === id;
        if (!mismo) { caja.replaceChildren(); vistos.clear(); ultimoId = 0; ultimoDia = ''; quitarArchivo(); respondeA = null; }
        raiz.dataset.vista = 'chat';
        ['wabCab', 'wabMensajes', 'wabRedactar'].forEach(x => $(x).hidden = false);
        $('wabVacio').hidden = true;
        try {
            const j = await api(W.api + '/contactos/' + id);
            cabecera(j.contacto);
            j.mensajes.forEach(agregar);
            caja.scrollTop = caja.scrollHeight;
            history.replaceState(null, '', W.base + '?contacto=' + id);
            const c = contactos.find(x => x.id === id); if (c) c.no_leidos = 0;
            pintarLista();
            if (!mismo && !texto.disabled) texto.focus({ preventScroll: true });
        } catch (err) { aviso(err.message); }
    }
    async function refrescar() {
        if (!actual || document.hidden) return;
        try {
            const abajo = caja.scrollHeight - caja.scrollTop - caja.clientHeight < 80;
            const j = await api(W.api + '/contactos/' + actual.id + '?despues=' + ultimoId);
            cabecera(j.contacto);
            j.mensajes.forEach(agregar);
            for (const [id, estado] of Object.entries(j.estados || {})) {
                const n = vistos.get(+id);
                const t = n?.querySelector('.wab-tick');
                if (t && !t.classList.contains(estado)) { const m2 = marca(estado); if (m2) t.replaceWith(m2); }
            }
            if (abajo && j.mensajes.length) caja.scrollTop = caja.scrollHeight;
        } catch { /* sin conexión: se reintenta */ }
    }
    $('wabAtras').onclick = () => { raiz.dataset.vista = 'lista'; };
    $('wabBaja').onclick = async () => {
        try { cabecera(await api(W.api + '/contactos/' + actual.id + '/no-contactar', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ valor: !actual.no_contactar }) })); cargarLista(); }
        catch (err) { aviso(err.message); }
        document.querySelector('.wab-menu')?.removeAttribute('open');
    };
    async function accionMensaje(m, que) {
        try {
            const j = await api(W.base + '/mensajes/' + m.id + '/' + que, { method: 'POST' });
            agregar(j.mensaje);
        } catch (err) { aviso(err.message); }
    }
    function responder(m) {
        respondeA = m.wamid;
        const av = $('wabAdjunto');
        av.hidden = false; $('wabAdjuntoNombre').textContent = 'Respondiendo: ' + (m.texto || 'archivo').slice(0, 80);
        texto.focus();
    }

    // ───────── redactar
    function quitarArchivo() { archivo = null; respondeA = null; $('wabAdjunto').hidden = true; $('wabArchivo').value = ''; }
    $('wabAdjuntar').onclick = () => $('wabArchivo').click();
    $('wabArchivo').onchange = (e) => {
        const f = e.target.files[0]; if (!f) return;
        if (f.size > 16 * 1024 * 1024) { aviso('El archivo pesa más de 16 MB (límite de WhatsApp).'); e.target.value = ''; return; }
        archivo = f; $('wabAdjunto').hidden = false; $('wabAdjuntoNombre').textContent = f.name + ' · escriba un comentario si quiere';
        texto.focus();
    };
    $('wabAdjuntoQuitar').onclick = quitarArchivo;
    $('wabRelojBtn').onclick = () => {
        const p = $('wabProgramar'); p.hidden = !p.hidden;
        if (!p.hidden) { const d = new Date(Date.now() + 36e5 - new Date().getTimezoneOffset() * 6e4); $('wabCuando').value = d.toISOString().slice(0, 16); $('wabCuando').min = new Date(Date.now() - new Date().getTimezoneOffset() * 6e4).toISOString().slice(0, 16); }
    };
    $('wabProgramarQuitar').onclick = () => { $('wabProgramar').hidden = true; };
    const cuando = () => ($('wabProgramar').hidden ? '' : $('wabCuando').value);
    texto.addEventListener('input', () => { texto.style.height = 'auto'; texto.style.height = Math.min(160, texto.scrollHeight) + 'px'; });
    texto.addEventListener('keydown', (e) => { if (e.key === 'Enter' && !e.shiftKey && !e.isComposing && window.matchMedia('(pointer: fine)').matches) { e.preventDefault(); enviar(); } });
    $('wabEnviar').onclick = () => enviar();

    let enviando = false;
    async function mandar(datos) {
        if (enviando) return null;
        enviando = true; $('wabEnviar').disabled = true;
        try {
            const fd = new FormData();
            for (const [k, v] of Object.entries(datos)) {
                if (v === null || v === undefined || v === '') continue;
                if (k === 'valores') Object.entries(v).forEach(([i, x]) => fd.append(`valores[${i}]`, x));
                else fd.append(k, v);
            }
            if (cuando()) fd.append('cuando', cuando());
            const r = await fetch(W.api + '/contactos/' + actual.id + '/enviar', { method: 'POST', body: fd, credentials: 'same-origin', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf() } });
            const j = await r.json().catch(() => ({}));
            if (j.mensaje) { agregar(j.mensaje); caja.scrollTop = caja.scrollHeight; }
            if (j.contacto) cabecera(j.contacto);
            if (!r.ok) { aviso(j.message || j.mensaje?.error || (j.errors && Object.values(j.errors)[0]?.[0]) || 'No se pudo enviar.'); return null; }
            if (cuando()) { $('wabProgramar').hidden = true; window.jzAlerta?.({ icon: 'success', title: 'Mensaje programado' }); }
            cargarLista();
            return j;
        } catch { aviso('Sin conexión. Intente de nuevo.'); return null; }
        finally { enviando = false; $('wabEnviar').disabled = false; }
    }
    async function enviar() {
        if (!actual) return;
        const t = texto.value.trim();
        if (archivo) {
            const j = await mandar({ modo: 'archivo', archivo, texto: t });
            if (j) { texto.value = ''; texto.style.height = ''; quitarArchivo(); }
            return;
        }
        if (!t) return;
        const j = await mandar({ modo: 'texto', texto: t, responde_a: respondeA });
        if (j) { texto.value = ''; texto.style.height = ''; quitarArchivo(); }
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
    $('wabPlantillaBtn').onclick = abrirPlantilla;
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

    // ───────── CV
    const cvPl = $('wabCvPlantilla');
    $('wabCvDiseno').replaceChildren(...Object.entries(W.disenos).map(([k, t]) => h('option', { value: k, selected: k === 'pro' }, t)));
    function abrirCv() {
        if (!actual?.cliente) return;
        const abierta = actual.ventana && !actual.no_contactar;
        $('wabCvAbierta').hidden = !abierta; $('wabCvCerrada').hidden = abierta;
        $('wabCvTexto').value = 'Hola ' + (actual.nombre.split(' ')[0] || '') + ', aquí está su currículum.';
        const docs = W.plantillas.filter(p => p.encabezado === 'DOCUMENT');
        cvPl.replaceChildren(...(docs.length ? docs.map(p => h('option', { value: p.id }, p.nombre)) : [h('option', { value: '' }, 'No hay plantillas aprobadas con documento')]));
        camposPlantilla(docs.find(x => x.id == cvPl.value), $('wabCvCampos'), null);
        $('wabDlgCv').showModal();
    }
    cvPl.onchange = () => camposPlantilla(W.plantillas.find(x => x.id == cvPl.value), $('wabCvCampos'), null);
    $('wabCvBtn').onclick = abrirCv;
    $('wabCvEnviar').onclick = async () => {
        const b = $('wabCvEnviar'); b.disabled = true; const txt = b.lastChild.textContent; b.lastChild.textContent = 'Generando el PDF…';
        const abierta = !$('wabCvAbierta').hidden;
        const datos = { modo: 'cv', diseno: $('wabCvDiseno').value, idioma: $('wabCvIdioma').value };
        if (abierta) datos.texto = $('wabCvTexto').value;
        else {
            if (!cvPl.value) { aviso('Primero cree y apruebe una plantilla con documento (pestaña Plantillas → idea «CV listo»).', 'info'); b.disabled = false; b.lastChild.textContent = txt; return; }
            datos.plantilla_id = cvPl.value; datos.valores = valoresDe($('wabCvCampos'));
        }
        const j = await mandar(datos);
        b.disabled = false; b.lastChild.textContent = txt;
        if (j) $('wabDlgCv').close();
    };

    // ───────── arranque y actualización automática
    cargarLista().then(() => {
        if (W.abrir) abrir(W.abrir).then(() => { if (W.accion === 'cv') setTimeout(abrirCv, 300); });
        else {
            const q = new URLSearchParams(location.search).get('contacto');
            if (q) abrir(+q);
        }
    });
    setInterval(refrescar, 4000);
    setInterval(() => { if (!document.hidden) cargarLista(); }, 12000);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) { refrescar(); cargarLista(); } });
})();
