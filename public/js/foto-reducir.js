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
        const originales = Array.from(input.files), aviso = document.querySelector(input.dataset.aviso || '#_');
        const vista = document.querySelector(input.dataset.vista || '#_'), vistas = document.querySelector(input.dataset.vistas || '#_');
        const max = +input.dataset.max || 0;
        const decir = (t, mal) => { if (aviso) { aviso.textContent = t; aviso.classList.toggle('text-red-600', !!mal); aviso.classList.toggle('text-emerald-700', !mal); } };
        let lista = originales.filter(f => /^image\//.test(f.type) || /\.(heic|heif|jpe?g|png|webp|gif|bmp|avif)$/i.test(f.name));
        if (!lista.length) { decir('Ese archivo no es una foto.', true); input.value = ''; return; }
        let avisoMax = '';
        if (max && lista.length > max) { lista = lista.slice(0, max); avisoMax = ' Solo caben ' + max + ' más; se tomaron las primeras.'; }
        decir(lista.length > 1 ? 'Preparando ' + lista.length + ' fotos…' : 'Preparando la foto…');
        const boton = input.form?.querySelector('[type=submit]');
        if (boton) boton.disabled = true;
        const dt = new DataTransfer(); let antes = 0, despues = 0, malas = 0;
        for (const f of lista) {
            try { const r = await reducir(f); dt.items.add(r); antes += f.size; despues += r.size; }
            catch (err) { if (f.size > LIMITE) malas++; else { dt.items.add(f); antes += f.size; despues += f.size; } }
        }
        input.files = dt.files;
        if (vistas) {
            vistas.innerHTML = '';
            Array.from(dt.files).forEach(f => { const im = document.createElement('img'); im.src = URL.createObjectURL(f); im.alt = ''; im.className = 'aspect-square w-full rounded-lg object-cover ring-1 ring-gray-200'; vistas.appendChild(im); });
            vistas.hidden = !dt.files.length;
        }
        if (vista && dt.files[0]) { vista.src = URL.createObjectURL(dt.files[0]); vista.hidden = false; }
        if (!dt.files.length) decir('Este celular no puede abrir ese formato de foto. Tómela de nuevo o guárdela como JPG y súbala.', true);
        else decir('✓ ' + (dt.files.length > 1 ? dt.files.length + ' fotos listas: ' : 'Foto lista: ') + kb(despues) + (antes > despues ? ' (era ' + kb(antes) + ')' : '') + '.'
            + (malas ? ' ' + malas + ' no se pudo abrir; guárdela como JPG.' : '') + avisoMax, !!malas);
        if (boton) boton.disabled = false;
    });
})();
