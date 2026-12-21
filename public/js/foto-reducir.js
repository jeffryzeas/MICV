/*
 * Fotos de cualquier tamaño: antes de subirlas se achican en el propio celular o computadora
 * (máx. 2000 px por lado, JPEG de ~1 MB), así el servidor nunca las rechaza por pesadas.
 * Uso: <input type="file" accept="image/*" data-reducir-foto data-vista="#idImg" data-aviso="#idTexto">
 */
(() => {
    'use strict';
    const MAX_LADO = 2000, LIMITE = 1.6 * 1024 * 1024;
    const kb = n => n > 1048576 ? (n / 1048576).toFixed(1).replace('.', ',') + ' MB' : Math.max(1, Math.round(n / 1024)) + ' KB';

    async function decodificar(file) {
        try { return await createImageBitmap(file, { imageOrientation: 'from-image' }); } catch (e) { /* sigue con <img> */ }
        return await new Promise((ok, mal) => {
            const u = URL.createObjectURL(file), img = new Image();
            img.onload = () => { ok(img); setTimeout(() => URL.revokeObjectURL(u), 1000); };
            img.onerror = () => { URL.revokeObjectURL(u); mal(new Error('formato')); };
            img.src = u;
        });
    }
    async function reducir(file) {
        const img = await decodificar(file);
        const w = img.width || img.naturalWidth, h = img.height || img.naturalHeight;
        const k = Math.min(1, MAX_LADO / Math.max(w, h));
        const c = document.createElement('canvas'); c.width = Math.round(w * k); c.height = Math.round(h * k);
        const x = c.getContext('2d'); x.fillStyle = '#fff'; x.fillRect(0, 0, c.width, c.height);
        x.imageSmoothingQuality = 'high'; x.drawImage(img, 0, 0, c.width, c.height);
        let calidad = 0.9, blob;
        do { blob = await new Promise(r => c.toBlob(r, 'image/jpeg', calidad)); calidad -= 0.1; } while (blob && blob.size > LIMITE && calidad > 0.45);
        if (!blob) throw new Error('canvas');
        const nombre = (file.name || 'foto').replace(/\.[^.]+$/, '') + '.jpg';
        return new File([blob], nombre, { type: 'image/jpeg', lastModified: Date.now() });
    }

    document.addEventListener('change', async e => {
        const input = e.target;
        if (!input.matches?.('input[type=file][data-reducir-foto]') || !input.files?.length) return;
        const original = input.files[0], aviso = document.querySelector(input.dataset.aviso || '#_'), vista = document.querySelector(input.dataset.vista || '#_');
        const decir = (t, mal) => { if (aviso) { aviso.textContent = t; aviso.classList.toggle('text-red-600', !!mal); aviso.classList.toggle('text-emerald-700', !mal); } };
        if (!/^image\//.test(original.type) && !/\.(heic|heif|jpe?g|png|webp|gif|bmp|avif)$/i.test(original.name)) { decir('Ese archivo no es una foto.', true); input.value = ''; return; }
        decir('Preparando la foto…');
        const form = input.form, boton = form?.querySelector('[type=submit]');
        if (boton) boton.disabled = true;
        try {
            const lista = await reducir(original);
            const dt = new DataTransfer(); dt.items.add(lista); input.files = dt.files;
            if (vista) { vista.src = URL.createObjectURL(lista); vista.hidden = false; }
            decir('✓ Foto lista: ' + kb(lista.size) + (original.size > lista.size ? ' (era ' + kb(original.size) + ')' : ''));
        } catch (err) {
            if (original.size > LIMITE) { decir('Este celular no puede abrir ese formato de foto. Tómela de nuevo o guárdela como JPG y súbala.', true); input.value = ''; }
            else decir('Se subirá tal cual (' + kb(original.size) + ').');
        } finally { if (boton) boton.disabled = false; }
    });
})();
