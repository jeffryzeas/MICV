/*
 * Reproduce un video partido en pedacitos (HLS), como Netflix: el navegador pide cada pedacito de ~6 s
 * a medida que avanza y elige la calidad (240p…720p) según la velocidad del internet. Safari/iPhone lo hacen solos; en los demás se usa hls.js (local, se carga al necesitarlo).
 * Si algo falla, vuelve al archivo completo ($alterno).
 * Uso: const c = jzHlsVideo(video, urlLista, urlCompleto, { autoplay: true });  …  c.destruir();
 */
(() => {
    'use strict';
    const HLS_JS = document.currentScript?.dataset.hls || '/vendor/hls.min.js';
    let carga = null;
    const cargarHls = () => carga ||= new Promise((ok, mal) => {
        if (window.Hls) return ok(window.Hls);
        const s = document.createElement('script');
        s.src = HLS_JS; s.onload = () => ok(window.Hls); s.onerror = () => { carga = null; mal(new Error('hls.js')); };
        document.head.appendChild(s);
    });

    window.jzHlsVideo = function (video, lista, alterno, op = {}) {
        let hls = null, vivo = true, alternoPuesto = false, redes = 0;
        const jugar = () => { if (op.autoplay && vivo) video.play().catch(() => {}); };
        const usarAlterno = () => {
            if (!vivo || alternoPuesto) return;
            alternoPuesto = true;
            if (hls) { hls.destroy(); hls = null; }
            if (!alterno) return;
            const t = video.currentTime || 0;
            video.src = alterno; video.load();
            if (t > 0) video.addEventListener('loadedmetadata', () => { try { video.currentTime = t; } catch (e) { /* nada */ } }, { once: true });
            jugar();
        };
        if (!lista) { if (alterno) video.src = alterno; jugar(); return { destruir() { vivo = false; }, modo: 'completo' }; }

        const nativo = video.canPlayType('application/vnd.apple.mpegurl');
        const control = { destruir() { vivo = false; if (hls) { hls.destroy(); hls = null; } }, modo: 'hls' };
        if (nativo && !(window.MediaSource && /Android/i.test(navigator.userAgent))) {
            video.src = lista;
            video.addEventListener('error', usarAlterno, { once: true });
            jugar();
            return control;
        }
        cargarHls().then(Hls => {
            if (!vivo) return;
            if (!Hls || !Hls.isSupported()) { usarAlterno(); return; }
            // Arranca en calidad baja (rápido aunque el internet sea lento) y sube o baja sola según la velocidad.
            hls = new Hls({ enableWorker: false, maxBufferLength: 30, maxMaxBufferLength: 60, backBufferLength: 30,
                startLevel: -1, abrEwmaDefaultEstimate: 400000, capLevelToPlayerSize: true, testBandwidth: true,
                fragLoadingMaxRetry: 6, fragLoadingRetryDelay: 1000, manifestLoadingMaxRetry: 3, levelLoadingMaxRetry: 3 });
            hls.on(Hls.Events.ERROR, (_, d) => {
                if (!d.fatal) return;
                if (d.type === Hls.ErrorTypes.NETWORK_ERROR && redes < 3) { redes++; setTimeout(() => hls && hls.startLoad(), 1000 * redes); return; }
                if (d.type === Hls.ErrorTypes.MEDIA_ERROR && redes < 3) { redes++; hls.recoverMediaError(); return; }
                usarAlterno();
            });
            hls.on(Hls.Events.FRAG_LOADED, () => { redes = 0; });
            hls.on(Hls.Events.MANIFEST_PARSED, jugar);
            hls.loadSource(lista);
            hls.attachMedia(video);
        }).catch(usarAlterno);
        return control;
    };
})();
