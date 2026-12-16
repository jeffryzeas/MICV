/* Enviar la tarjeta (o el CV) de un cliente por WhatsApp al número registrado, sin preguntar nada. */
(() => {
    'use strict';
    const D = window.WA_DOCS;
    if (!D) return;
    const csrf = () => document.querySelector('meta[name=csrf-token]')?.content || '';
    const alerta = (o) => window.Swal ? Swal.fire({ confirmButtonColor: '#0B3C74', ...o }) : alert(o.text || o.title);
    let ocupado = false;
    document.addEventListener('click', async (e) => {
        const b = e.target.closest('[data-wa-enviar]');
        if (!b || ocupado) return;
        e.preventDefault();
        b.closest('details')?.removeAttribute('open');
        const tipo = b.dataset.waEnviar === 'tarjeta' ? 'tarjeta' : 'cv';
        const medio = b.dataset.medio === 'telegram' ? 'Telegram' : 'WhatsApp';
        ocupado = true;
        window.Swal && Swal.fire({ title: (tipo === 'cv' ? 'Enviando el CV' : 'Enviando la tarjeta') + ' por ' + medio + '…', text: 'Al número registrado' + (b.dataset.telefono ? ' (' + b.dataset.telefono + ')' : '') + '.', allowOutsideClick: false, didOpen: () => Swal.showLoading() });
        try {
            const antes = b.dataset.antes ? window[b.dataset.antes] : null; // p. ej. guardar la tarjeta antes de enviarla
            if (typeof antes === 'function') await antes();
            const r = await fetch(b.dataset.url || (D.url + '/' + b.dataset.cliente + '/enviar/' + tipo), { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf() }, body: '{}' });
            const j = await r.json().catch(() => ({}));
            const texto = j.message || j.mensaje;
            if (!r.ok || j.ok === false) throw new Error(texto || 'No se pudo enviar.');
            alerta({ icon: 'success', title: j.estado === 'esperando' ? 'Mensaje enviado' : '¡Enviado!', text: texto });
        } catch (err) { alerta({ icon: 'error', title: 'No se pudo enviar', text: err.message }); }
        finally { ocupado = false; }
    });
})();
