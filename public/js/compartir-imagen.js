/*
 * Compartir o descargar una imagen generada por el servidor (ficha de producto, comprobante).
 * jzCompartirImagen({ url, archivo, titulo, texto })  → en celular abre "Compartir" (WhatsApp, etc.);
 *   en computadora la descarga y ofrece abrir WhatsApp.
 * jzDescargarImagen({ url, archivo })                 → la descarga en HD.
 */
(() => {
    'use strict';
    async function traer(url) {
        window.jzMostrarCargando?.('Preparando la imagen en HD…');
        try {
            const r = await fetch(url, { headers: { Accept: 'image/png' }, credentials: 'same-origin' });
            if (!r.ok || !(r.headers.get('Content-Type') || '').startsWith('image/')) throw new Error('imagen');
            return await r.blob();
        } finally { window.jzOcultarCargando?.(); }
    }
    function bajar(blob, archivo) {
        const u = URL.createObjectURL(blob), a = document.createElement('a');
        a.href = u; a.download = archivo; document.body.appendChild(a); a.click(); a.remove();
        setTimeout(() => URL.revokeObjectURL(u), 4000);
    }
    const fallo = () => window.Swal?.fire({ icon: 'error', title: 'No se pudo crear la imagen', text: 'Intente de nuevo en un momento.', confirmButtonColor: '#0B3C74' });

    window.jzDescargarImagen = async ({ url, archivo }) => {
        try { bajar(await traer(url), archivo); } catch (e) { fallo(); }
    };
    window.jzCompartirImagen = async ({ url, archivo, titulo, texto }) => {
        let blob;
        try { blob = await traer(url); } catch (e) { fallo(); return; }
        const file = new File([blob], archivo, { type: 'image/png' });
        if (navigator.canShare && navigator.canShare({ files: [file] })) {
            try { await navigator.share({ files: [file], title: titulo || archivo, text: texto || '' }); return; }
            catch (e) { if (e.name === 'AbortError') return; }
        }
        bajar(blob, archivo);
        const r = await window.Swal?.fire({ icon: 'success', title: 'Imagen descargada', text: 'Adjúntela en WhatsApp desde la galería o la carpeta de descargas.',
            confirmButtonText: 'Abrir WhatsApp', showCancelButton: true, cancelButtonText: 'Cerrar', confirmButtonColor: '#16a34a' });
        if (r?.isConfirmed) window.open('https://wa.me/?text=' + encodeURIComponent(texto || ''), '_blank', 'noopener');
    };
    // Botones genéricos: <button data-compartir-imagen="url" data-archivo=".." data-texto=".."> y data-descargar-imagen
    document.addEventListener('click', e => {
        const c = e.target.closest('[data-compartir-imagen]'), d = e.target.closest('[data-descargar-imagen]');
        if (c) { e.preventDefault(); window.jzCompartirImagen({ url: c.dataset.compartirImagen, archivo: c.dataset.archivo || 'imagen.png', titulo: c.dataset.titulo, texto: c.dataset.texto }); }
        else if (d) { e.preventDefault(); window.jzDescargarImagen({ url: d.dataset.descargarImagen, archivo: d.dataset.archivo || 'imagen.png' }); }
    });
})();
