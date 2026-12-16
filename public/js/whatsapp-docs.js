/* Enviar el CV o la tarjeta de un cliente por WhatsApp desde la ficha, la tarjeta o cualquier pantalla. */
(() => {
    'use strict';
    const D = window.WA_DOCS, dlg = document.getElementById('waDocDlg');
    if (!D || !dlg) return;
    const $ = (id) => document.getElementById(id);
    const csrf = () => document.querySelector('meta[name=csrf-token]')?.content || '';
    const aviso = (t, icon = 'error', extra = {}) => window.Swal ? Swal.fire({ icon, title: t, confirmButtonColor: '#0B3C74', ...extra }) : (window.jzAlerta ? jzAlerta({ icon, title: t }) : alert(t));
    let tipo = 'cv', cliente = null, antes = null;
    $('waDocDiseno').replaceChildren(...Object.entries(D.disenos).map(([k, t]) => Object.assign(document.createElement('option'), { value: k, textContent: t, selected: k === 'pro' })));
    $('waDocSinAviso').hidden = D.aviso;

    document.addEventListener('click', (e) => {
        const b = e.target.closest('[data-wa-enviar]');
        if (!b) return;
        e.preventDefault();
        b.closest('details')?.removeAttribute('open');
        tipo = b.dataset.waEnviar === 'tarjeta' ? 'tarjeta' : 'cv';
        cliente = b.dataset.cliente;
        antes = b.dataset.antes ? window[b.dataset.antes] : null; // p. ej. guardar la tarjeta antes de enviarla
        const nombre = b.dataset.nombre || 'el cliente';
        $('waDocT').textContent = tipo === 'cv' ? 'Enviar el CV por WhatsApp' : 'Enviar la tarjeta por WhatsApp';
        $('waDocPara').textContent = 'Para: ' + nombre + (b.dataset.telefono ? ' · ' + b.dataset.telefono : '');
        $('waDocCv').hidden = tipo !== 'cv';
        $('waDocHojaL').hidden = tipo !== 'tarjeta';
        const primer = (b.dataset.nombre || '').split(' ')[0];
        $('waDocTexto').value = tipo === 'cv' ? `¡Listo${primer ? ', ' + primer : ''}! Aquí está su currículum.` : `¡Listo${primer ? ', ' + primer : ''}! Aquí está su tarjeta de presentación.`;
        dlg.showModal();
    });

    $('waDocEnviar').onclick = async () => {
        const b = $('waDocEnviar'), et = b.querySelector('span'), txt = et.textContent;
        b.disabled = true; et.textContent = tipo === 'cv' ? 'Preparando…' : 'Guardando…';
        try {
            if (typeof antes === 'function') await antes();
            et.textContent = 'Enviando…';
            const datos = { texto: $('waDocTexto').value };
            if (tipo === 'cv') Object.assign(datos, { diseno: $('waDocDiseno').value, idioma: $('waDocIdioma').value });
            else datos.hoja = $('waDocHoja').checked ? 1 : 0;
            const r = await fetch(D.url + '/' + cliente + '/enviar/' + tipo, { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf() }, body: JSON.stringify(datos) });
            const j = await r.json().catch(() => ({}));
            if (!r.ok) throw new Error(j.message || (j.errors && Object.values(j.errors)[0]?.[0]) || 'No se pudo enviar.');
            dlg.close();
            if (window.Swal && j.chat) {
                Swal.fire({ icon: 'success', title: j.estado === 'esperando' ? 'Pregunta enviada' : '¡Enviado!', text: j.message, confirmButtonText: 'Abrir el chat', showCancelButton: true, cancelButtonText: 'Cerrar', confirmButtonColor: '#059669' })
                    .then(x => { if (x.isConfirmed) location.href = j.chat; });
            } else aviso(j.message, 'success');
        } catch (err) { aviso(err.message); }
        finally { b.disabled = false; et.textContent = txt; }
    };
})();
