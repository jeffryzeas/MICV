/* Enviar una plantilla de WhatsApp a uno o varios clientes desde el sistema. */
(() => {
    'use strict';
    const D = window.WAB_ENVIO, dlg = document.getElementById('wabEnvio');
    if (!D || !dlg) return;
    const $ = (id) => document.getElementById(id);
    const csrf = () => document.querySelector('meta[name=csrf-token]')?.content || '';
    function h(tag, attrs = {}, ...hijos) {
        const e = document.createElement(tag);
        for (const [k, v] of Object.entries(attrs)) {
            if (v === null || v === undefined || v === false) continue;
            if (k === 'class') e.className = v; else if (k.startsWith('on')) e.addEventListener(k.slice(2), v); else e.setAttribute(k, v === true ? '' : v);
        }
        for (const c of hijos.flat()) if (c !== null && c !== undefined && c !== false) e.append(c instanceof Node ? c : document.createTextNode(String(c)));
        return e;
    }
    const aviso = (t, icon = 'error') => window.jzAlerta ? jzAlerta({ icon, title: t }) : alert(t);
    const sel = $('weSel');
    let elegidos = []; // {tipo:'cliente'|'numero', id?, nombre, telefono, baja}

    sel.replaceChildren(...D.plantillas.map(p => h('option', { value: p.id }, p.nombre + ' (' + p.idioma + ')' + (p.categoria === 'MARKETING' ? ' · promoción' : ''))));
    const actual = () => D.plantillas.find(p => p.id == sel.value);

    // ───────── destinatarios
    function pintarElegidos() {
        $('weElegidos').replaceChildren(...elegidos.map((x, i) => h('span', { class: 'we-chip' + (x.baja ? ' baja' : ''), title: x.telefono + (x.baja ? ' · pidió BAJA: se saltará' : '') },
            x.nombre, h('button', { type: 'button', 'aria-label': 'Quitar ' + x.nombre, onclick: () => { elegidos.splice(i, 1); pintarElegidos(); } }, '×'))));
        $('weCuenta').textContent = elegidos.length ? '(' + elegidos.length + (elegidos.length >= 100 ? ', máximo' : '') + ')' : '';
        vista();
    }
    function agregar(x) {
        if (elegidos.length >= 100) return aviso('Hasta 100 destinatarios por envío.');
        if (elegidos.some(y => (x.id && y.id === x.id) || (!x.id && y.telefono === x.telefono))) return;
        elegidos.push(x); pintarElegidos();
    }
    let t = null, ultimo = '';
    const res = $('weResultados');
    $('weBuscar').addEventListener('input', (e) => {
        clearTimeout(t);
        const q = e.target.value.trim();
        if (q.length < 2) { res.hidden = true; return; }
        t = setTimeout(async () => {
            ultimo = q;
            try {
                const r = await fetch(D.buscar + '?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                const lista = await r.json();
                if (ultimo !== q) return;
                res.replaceChildren(...(lista.length ? lista.map(c => h('li', {}, h('button', { type: 'button', disabled: !c.valido, onclick: () => { agregar({ tipo: 'cliente', id: c.id, nombre: c.nombre, telefono: c.telefono, baja: c.baja }); $('weBuscar').value = ''; res.hidden = true; $('weBuscar').focus(); } },
                    h('span', { class: 'min-w-0' }, h('b', { class: 'block truncate' }, c.nombre), h('small', { class: 'text-gray-500' }, c.telefono + (c.profesion ? ' · ' + c.profesion : ''))),
                    c.baja ? h('span', { class: 'wab-badge error' }, 'BAJA') : (c.valido ? h('span', { class: 'wab-badge info' }, '+ Agregar') : h('span', { class: 'wab-badge' }, 'Teléfono no válido')))))
                    : [h('li', { class: 'p-3 text-sm text-gray-500' }, 'Sin clientes con teléfono que coincidan.')]));
                res.hidden = false;
            } catch { /* */ }
        }, 250);
    });
    document.addEventListener('click', (e) => { if (!e.target.closest('#weResultados, #weBuscar')) res.hidden = true; });
    const agregarNumero = () => {
        const n = $('weNumero').value.trim();
        if (n.replace(/\D/g, '').length < 8) return aviso('Escriba un número completo.');
        agregar({ tipo: 'numero', nombre: n, telefono: n }); $('weNumero').value = '';
    };
    $('weNumeroBtn').onclick = agregarNumero;
    $('weNumero').addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); agregarNumero(); } });

    // ───────── variables, encabezado y vista previa
    const etiqueta = (p, i) => D.variables[p.variables?.[i] || 'libre'] || 'Lo escribo al enviar';
    function campos() {
        const p = actual(); const c = $('weCampos'); c.replaceChildren();
        if (!p) return;
        for (let i = 1; i <= p.n; i++) {
            const auto = (p.variables?.[i] || 'libre') !== 'libre';
            const inp = h('input', { class: 'campo !py-1.5 text-sm', 'data-i': i, maxlength: 1000, required: !auto,
                placeholder: auto ? 'Automático para cada cliente: ' + etiqueta(p, i).toLowerCase() + ' (si escribe algo, va igual para todos)' : 'Escriba el dato (va igual para todos)' });
            inp.addEventListener('input', vista);
            c.append(h('label', { class: 'grid gap-1 text-sm' }, h('span', { class: 'font-semibold text-gray-700' }, `{{${i}}} · ${etiqueta(p, i)}`), inp));
        }
        const enc = ['DOCUMENT', 'IMAGE'].includes(p.encabezado);
        $('weEncabezado').hidden = !enc;
        $('weCvL').hidden = p.encabezado !== 'DOCUMENT';
        $('weEncT').textContent = p.encabezado === 'IMAGE' ? 'Imagen del encabezado' : 'Documento del encabezado';
        if (p.encabezado === 'IMAGE') dlg.querySelector('input[name=weEnc][value=archivo]').checked = true;
        else dlg.querySelector('input[name=weEnc][value=cv]').checked = true;
        modoArchivo();
        vista();
    }
    function modoArchivo() { $('weArchivo').hidden = dlg.querySelector('input[name=weEnc]:checked')?.value !== 'archivo'; }
    dlg.querySelectorAll('input[name=weEnc]').forEach(r => r.onchange = modoArchivo);
    function vista() {
        const p = actual(), v = $('weVista'); v.replaceChildren();
        if (!p) return;
        const primero = elegidos[0];
        if (p.encabezado === 'DOCUMENT') v.append(h('span', { class: 'wab-doc-ejemplo' }, '📄 ' + (dlg.querySelector('input[name=weEnc]:checked')?.value === 'cv' ? 'CV del cliente.pdf' : 'Documento')));
        if (p.encabezado === 'IMAGE') v.append(h('span', { class: 'wab-doc-ejemplo' }, '🖼️ Imagen'));
        if (p.encabezado === 'TEXT' && p.encabezado_texto) v.append(h('strong', { class: 'block' }, p.encabezado_texto));
        const escritos = {}; $('weCampos').querySelectorAll('input[data-i]').forEach(x => escritos[x.dataset.i] = x.value.trim());
        p.cuerpo.split(/(\{\{\d+\}\})/g).forEach(parte => {
            const m = parte.match(/^\{\{(\d+)\}\}$/);
            if (!m) return v.append(parte);
            const campo = p.variables?.[m[1]] || 'libre';
            let val = escritos[m[1]];
            if (!val && primero?.tipo === 'cliente') val = campo === 'primer_nombre' ? primero.nombre.split(' ')[0] : campo === 'nombre_completo' ? primero.nombre : '';
            v.append(h('mark', {}, val || '[' + etiqueta(p, +m[1]) + ']'));
        });
        if (p.pie) v.append(h('small', { class: 'mt-1 block text-gray-500' }, p.pie));
    }
    sel.onchange = campos;
    $('weProg').onchange = (e) => {
        $('weCuando').disabled = !e.target.checked;
        if (e.target.checked && !$('weCuando').value) $('weCuando').value = new Date(Date.now() + 36e5 - new Date().getTimezoneOffset() * 6e4).toISOString().slice(0, 16);
    };

    // ───────── abrir, enviar y resultado
    function abrir(id) {
        if (id) sel.value = id;
        $('wabEnvioForm').hidden = false; $('weResultado').hidden = true; $('weEnviar').hidden = false;
        campos(); pintarElegidos();
        dlg.showModal();
        setTimeout(() => $('weBuscar').focus(), 50);
    }
    document.querySelectorAll('[data-enviar]').forEach(b => b.addEventListener('click', () => abrir(b.dataset.enviar)));
    dlg.querySelectorAll('[data-cerrar]').forEach(b => b.onclick = () => dlg.close());

    $('weEnviar').onclick = async () => {
        const p = actual();
        if (!elegidos.length) { $('weBuscar').focus(); return aviso('Elija al menos un destinatario.', 'info'); }
        const faltan = [...$('weCampos').querySelectorAll('input[required]')].filter(x => !x.value.trim());
        if (faltan.length) { faltan[0].focus(); return; }
        const fd = new FormData();
        elegidos.forEach(x => x.tipo === 'cliente' ? fd.append('clientes[]', x.id) : fd.append('numeros[]', x.telefono));
        $('weCampos').querySelectorAll('input[data-i]').forEach(x => x.value.trim() && fd.append(`valores[${x.dataset.i}]`, x.value.trim()));
        if (['DOCUMENT', 'IMAGE'].includes(p.encabezado)) {
            if (dlg.querySelector('input[name=weEnc]:checked')?.value === 'cv' && p.encabezado === 'DOCUMENT') { fd.append('cv', '1'); fd.append('diseno', $('weDiseno').value); }
            else if ($('weArchivo').files[0]) fd.append('archivo', $('weArchivo').files[0]);
            else return aviso('Elija el archivo del encabezado.');
        }
        if ($('weProg').checked && $('weCuando').value) fd.append('cuando', $('weCuando').value);
        const b = $('weEnviar'); b.disabled = true; b.lastChild.textContent = 'Enviando…';
        try {
            const r = await fetch(D.enviar + '/' + p.id + '/enviar', { method: 'POST', body: fd, credentials: 'same-origin', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf() } });
            const j = await r.json().catch(() => ({}));
            if (!r.ok) throw new Error(j.message || (j.errors && Object.values(j.errors)[0]?.[0]) || 'No se pudo enviar.');
            resultado(j);
        } catch (e) { aviso(e.message); }
        finally { b.disabled = false; b.lastChild.textContent = 'Enviar'; }
    };
    function resultado(j) {
        $('wabEnvioForm').hidden = true; $('weEnviar').hidden = true;
        const caja = $('weResultado'); caja.hidden = false;
        const fila = (txt, cls) => h('div', { class: 'wab-kpi' }, h('small', {}, txt[0]), h('strong', { class: cls }, String(txt[1])));
        caja.replaceChildren(...[
            h('div', { class: 'grid gap-2 sm:grid-cols-4' }, fila(['Enviados', j.enviados], 'ok'), fila(['En cola / programados', j.programados], ''), fila(['No se enviaron', j.fallidos.length], j.fallidos.length ? 'error' : ''), fila(['Saltados', j.saltados.length], j.saltados.length ? 'aviso' : '')),
            j.fallidos.length || j.saltados.length ? h('ul', { class: 'mt-3 grid gap-1 text-sm' }, ...j.fallidos.map(([n, e]) => h('li', { class: 'text-red-700' }, '✗ ' + n + ': ' + e)), ...j.saltados.map(([n, e]) => h('li', { class: 'text-amber-800' }, '↷ ' + n + ': ' + e))) : null,
            j.programados ? h('p', { class: 'mt-3 text-sm' }, h('a', { href: D.programados, class: 'font-semibold text-azul-800 underline' }, 'Ver los programados')) : null].filter(Boolean));
        elegidos = [];
    }

    if (D.pre?.length) { D.pre.forEach(c => c.valido && agregar({ tipo: 'cliente', id: c.id, nombre: c.nombre, telefono: c.telefono, baja: c.baja })); abrir(); }
})();
