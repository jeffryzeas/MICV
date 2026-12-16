/*
 * Lector de códigos de barras:
 *  - Pistola o lector de mano (USB/Bluetooth): escribe el código muy rápido y termina con Enter.
 *    Se reconoce aunque el cursor no esté en el buscador.
 *  - Cámara del celular o la computadora: BarcodeDetector del navegador o, si no lo tiene, ZXing (local).
 * Uso: jzEscaner.pistola(fn)  ·  jzEscaner.camara(fn, { continuo: true })
 */
(() => {
    'use strict';
    const ZXING = document.currentScript?.dataset.zxing || '/js/vendor/zxing-0.21.3.min.js';
    const FORMATOS = ['ean_13', 'ean_8', 'upc_a', 'upc_e', 'code_128', 'code_39', 'code_93', 'itf', 'codabar', 'qr_code', 'data_matrix'];

    // ── Pitido corto al leer
    let audio = null;
    function pitar() {
        try {
            audio = audio || new (window.AudioContext || window.webkitAudioContext)();
            const o = audio.createOscillator(), g = audio.createGain();
            o.type = 'square'; o.frequency.value = 1600; g.gain.value = 0.05;
            o.connect(g); g.connect(audio.destination); o.start(); o.stop(audio.currentTime + 0.09);
        } catch (e) { /* sin sonido */ }
        try { navigator.vibrate?.(60); } catch (e) { /* nada */ }
    }

    // ── Pistola (teclado muy rápido + Enter)
    function pistola(alLeer, opciones = {}) {
        const minimo = opciones.minimo || 4, maxPausa = opciones.pausa || 45;
        let buf = '', ultimo = 0, inicio = 0, destino = null, valorAntes = '';
        document.addEventListener('keydown', e => {
            if (e.ctrlKey || e.altKey || e.metaKey) return;
            const ahora = performance.now();
            if (e.key === 'Enter' || e.key === 'Tab') {
                const rapido = buf.length >= minimo && (ultimo - inicio) / Math.max(1, buf.length - 1) < maxPausa && ahora - ultimo < 120;
                if (rapido && !(opciones.ignorar && opciones.ignorar(e.target))) {
                    e.preventDefault(); e.stopImmediatePropagation();
                    // Si el código se escribió dentro de otro campo, se quita de ahí.
                    if (destino && 'value' in destino && destino.value.endsWith(buf) && destino.value.length === valorAntes.length + buf.length) {
                        destino.value = valorAntes; destino.dispatchEvent(new Event('input', { bubbles: true }));
                    }
                    const codigo = buf; buf = '';
                    pitar(); alLeer(codigo, 'pistola');
                    return;
                }
                buf = '';
                return;
            }
            if (e.key.length !== 1) return;
            if (ahora - ultimo > maxPausa * 2) {
                buf = ''; inicio = ahora; destino = e.target;
                valorAntes = destino && 'value' in destino ? String(destino.value || '') : '';
            }
            buf += e.key; ultimo = ahora;
        }, true);
    }

    // ── Cámara
    let zxingCarga = null;
    const cargarZxing = () => zxingCarga ||= new Promise((ok, mal) => {
        if (window.ZXing) return ok(window.ZXing);
        const s = document.createElement('script'); s.src = ZXING; s.onload = () => ok(window.ZXing); s.onerror = () => mal(new Error('No se pudo cargar el lector.'));
        document.head.appendChild(s);
    });

    let dlg = null;
    function ventana() {
        if (dlg) return dlg;
        dlg = document.createElement('dialog');
        dlg.className = 'jz-escaner';
        dlg.setAttribute('aria-label', 'Escanear código de barras');
        dlg.innerHTML = `<div class="jz-escaner-caja">
            <div class="jz-escaner-cab"><strong>Escanear código</strong><span data-estado>Apunte la cámara al código de barras</span>
                <button type="button" data-cambiar class="jz-escaner-btn" title="Cambiar de cámara" aria-label="Cambiar de cámara">⟲</button>
                <button type="button" data-cerrar class="jz-escaner-btn" aria-label="Cerrar">✕</button></div>
            <div class="jz-escaner-video"><video playsinline muted></video><div class="jz-escaner-marco"><span></span></div></div>
            <div class="jz-escaner-pie"><span data-ultimo></span><form data-manual><input inputmode="numeric" autocomplete="off" placeholder="…o escriba el código" aria-label="Escribir el código"><button>Usar</button></form></div>
        </div>`;
        document.body.appendChild(dlg);
        dlg.addEventListener('close', detener);
        dlg.querySelector('[data-cerrar]').onclick = () => dlg.close();
        dlg.addEventListener('click', e => { if (e.target === dlg) dlg.close(); });
        return dlg;
    }

    let flujo = null, lector = null, bucle = 0, camaras = [], camaraIdx = 0, sesion = 0;
    function detener() {
        sesion++;
        cancelAnimationFrame(bucle); bucle = 0;
        try { lector?.reset?.(); } catch (e) { /* nada */ }
        lector = null;
        flujo?.getTracks().forEach(t => t.stop()); flujo = null;
    }

    async function camara(alLeer, opciones = {}) {
        const d = ventana(), video = d.querySelector('video'), estado = d.querySelector('[data-estado]'), ultimoTxt = d.querySelector('[data-ultimo]');
        const continuo = !!opciones.continuo;
        ultimoTxt.textContent = '';
        let ultimo = '', ultimoEn = 0;
        const leido = codigo => {
            codigo = String(codigo || '').trim(); if (!codigo) return;
            const ahora = Date.now();
            if (codigo === ultimo && ahora - ultimoEn < 1800) return; // el mismo código pegado a la cámara
            ultimo = codigo; ultimoEn = ahora;
            pitar();
            ultimoTxt.textContent = '✓ ' + codigo;
            const seguir = alLeer(codigo, 'camara');
            if (!continuo || seguir === false) d.close();
        };
        d.querySelector('[data-manual]').onsubmit = e => { e.preventDefault(); const i = e.target.querySelector('input'); leido(i.value); i.value = ''; };
        if (!d.open) d.showModal();
        if (!navigator.mediaDevices?.getUserMedia) { estado.textContent = 'Este navegador no permite usar la cámara. Escriba el código abajo.'; return; }

        const iniciar = async () => {
            detener();
            const mia = ++sesion;
            estado.textContent = 'Abriendo la cámara…';
            try {
                const cam = camaras[camaraIdx];
                flujo = await navigator.mediaDevices.getUserMedia({ video: cam ? { deviceId: { exact: cam.deviceId } } : { facingMode: { ideal: 'environment' }, width: { ideal: 1280 }, height: { ideal: 720 } }, audio: false });
                if (mia !== sesion) { flujo.getTracks().forEach(t => t.stop()); return; }
                video.srcObject = flujo; await video.play();
                if (!camaras.length) { try { camaras = (await navigator.mediaDevices.enumerateDevices()).filter(x => x.kind === 'videoinput'); } catch (e) { camaras = []; } }
                d.querySelector('[data-cambiar]').hidden = camaras.length < 2;
                estado.textContent = 'Apunte la cámara al código de barras';
                if ('BarcodeDetector' in window) {
                    let soportados = FORMATOS;
                    try { const s = await window.BarcodeDetector.getSupportedFormats(); soportados = FORMATOS.filter(f => s.includes(f)); } catch (e) { /* usar todos */ }
                    const det = new window.BarcodeDetector({ formats: soportados });
                    const mirar = async () => {
                        if (mia !== sesion) return;
                        try { if (video.readyState >= 2) { const r = await det.detect(video); if (r[0]) leido(r[0].rawValue); } } catch (e) { /* cuadro sin leer */ }
                        if (mia === sesion && d.open) bucle = requestAnimationFrame(() => setTimeout(mirar, 120));
                    };
                    mirar();
                } else {
                    const Z = await cargarZxing();
                    if (mia !== sesion) return;
                    const pistas = new Map(); pistas.set(Z.DecodeHintType.TRY_HARDER, true);
                    lector = new Z.BrowserMultiFormatReader(pistas, 250);
                    lector.decodeFromStream(flujo, video, (r) => { if (r && mia === sesion) leido(r.getText()); });
                }
            } catch (e) {
                estado.textContent = e && e.name === 'NotAllowedError' ? 'Permita el uso de la cámara en el navegador (candado de la barra de direcciones) o escriba el código abajo.'
                    : 'No se pudo abrir la cámara. Escriba el código abajo.';
            }
        };
        d.querySelector('[data-cambiar]').onclick = () => { if (camaras.length > 1) { camaraIdx = (camaraIdx + 1) % camaras.length; iniciar(); } };
        iniciar();
    }

    // Botones genéricos: <button data-escanear="#campo" [data-escanear-enter]> llena el campo con lo leído por la cámara.
    document.addEventListener('click', e => {
        const b = e.target.closest('[data-escanear]');
        if (!b) return;
        e.preventDefault();
        const campo = document.querySelector(b.dataset.escanear);
        if (!campo) return;
        camara(codigo => {
            campo.value = codigo; campo.dispatchEvent(new Event('input', { bubbles: true })); campo.focus();
            if ('escanearEnter' in b.dataset) campo.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true, cancelable: true }));
        });
    });

    window.jzEscaner = { pistola, camara, pitar };
})();
