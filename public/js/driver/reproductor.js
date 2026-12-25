/* Mi CV — Reproductor de video y audio del Driver.
   Línea de tiempo con vista previa, velocidad, repetir, imagen en imagen, pantalla completa,
   atajos de teclado (como YouTube), doble toque para saltar en el celular y recuerda dónde quedó. */
(function () {
  'use strict';
  const { ico, esc, duracion } = window.Drv;
  const VELOCIDADES = [0.25, 0.5, 0.75, 1, 1.25, 1.5, 1.75, 2];
  const guardado = (k, d) => { try { const v = localStorage.getItem(k); return v === null ? d : JSON.parse(v); } catch (e) { return d; } };
  const guardar = (k, v) => { try { localStorage.setItem(k, JSON.stringify(v)); } catch (e) { /* almacenamiento no disponible */ } };

  function Reproductor(contenedor, o) {
    const esAudio = !!o.audio;
    const raiz = document.createElement('div');
    raiz.className = 'jzp' + (esAudio ? ' audio' : '') + ' esperando';
    raiz.tabIndex = 0;
    raiz.setAttribute('role', 'region');
    raiz.setAttribute('aria-label', (esAudio ? 'Reproductor de audio: ' : 'Reproductor de video: ') + (o.titulo || ''));
    raiz.innerHTML =
      (esAudio ? '<div class="jzp-portada">' + (o.poster ? '<img alt="" src="' + esc(o.poster) + '">' : ico('music', 'size-20 text-white/60')) + '</div>' +
        '<p class="mb-1 max-w-full truncate text-lg font-bold">' + esc(o.tituloAudio || o.titulo || '') + '</p><p class="mb-4 text-sm text-white/60">' + esc(o.artista || '') + '</p>' : '') +
      '<' + (esAudio ? 'audio' : 'video') + ' preload="metadata" playsinline' + (o.poster && !esAudio ? ' poster="' + esc(o.poster) + '"' : '') + '></' + (esAudio ? 'audio' : 'video') + '>' +
      '<span class="jzp-cargando" aria-hidden="true"></span>' +
      (esAudio ? '' : '<span class="jzp-centro" aria-hidden="true"></span><span class="jzp-saltar" style="left:0" aria-hidden="true"></span><span class="jzp-saltar" style="right:0" aria-hidden="true"></span>') +
      (esAudio ? '' : '<button type="button" class="jzp-grande" aria-label="Reproducir">' + ico('play') + '</button>') +
      '<span class="jzp-aviso" aria-live="polite"></span>' +
      '<div class="jzp-capa">' +
      '<div class="jzp-linea" role="slider" tabindex="0" aria-label="Posición" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"><div class="jzp-riel"><span class="jzp-cargado"></span><span class="jzp-avance"></span><span class="jzp-perilla"></span></div>' +
      '<div class="jzp-previa"><div></div><span>0:00</span></div></div>' +
      '<div class="jzp-controles">' +
      '<button type="button" class="jzp-b" data-c="play" aria-label="Reproducir (k)">' + ico('play') + '</button>' +
      '<button type="button" class="jzp-b" data-c="atras" aria-label="Retroceder 10 segundos (j)">' + ico('rewind') + '</button>' +
      '<button type="button" class="jzp-b" data-c="adelante" aria-label="Adelantar 10 segundos (l)">' + ico('fast-forward') + '</button>' +
      '<span class="jzp-volumen flex items-center"><button type="button" class="jzp-b" data-c="mute" aria-label="Silenciar (m)">' + ico('volume-2') + '</button>' +
      '<span class="jzp-vol"><input type="range" min="0" max="1" step="0.02" aria-label="Volumen"></span></span>' +
      '<span class="jzp-tiempo"><span data-t="actual">0:00</span> / <span data-t="total">0:00</span></span>' +
      '<span class="flex-1"></span>' +
      '<button type="button" class="jzp-b" data-c="ajustes" aria-label="Velocidad y opciones" aria-haspopup="menu">' + ico('settings') + '</button>' +
      (esAudio ? '' : (document.pictureInPictureEnabled ? '<button type="button" class="jzp-b" data-c="pip" aria-label="Imagen en imagen (i)">' + ico('picture-in-picture-2') + '</button>' : '') +
        '<button type="button" class="jzp-b" data-c="pantalla" aria-label="Pantalla completa (f)">' + ico('maximize') + '</button>') +
      '</div></div>';
    contenedor.appendChild(raiz);

    const m = raiz.querySelector(esAudio ? 'audio' : 'video');
    const q = (s) => raiz.querySelector(s);
    const linea = q('.jzp-linea'), avance = q('.jzp-avance'), cargado = q('.jzp-cargado'), perilla = q('.jzp-perilla'), previa = q('.jzp-previa');
    const clave = o.recordar ? 'jzp:' + o.recordar : null;
    let ocultarT = null, avisoT = null, menu = null, destruido = false;

    m.volume = guardado('jzp:volumen', 1);
    m.muted = guardado('jzp:mudo', false);
    m.playbackRate = guardado('jzp:velocidad', 1);
    // Video largo partido en pedacitos (HLS): se carga por partes, como en Netflix.
    const pedacitos = !esAudio && o.hls && window.jzHlsVideo ? window.jzHlsVideo(m, o.hls, o.src) : null;
    if (!pedacitos) m.src = o.src;
    if (o.tipo && !pedacitos) m.setAttribute('type', o.tipo);

    // ── utilidades ──
    function avisar(t) { const a = q('.jzp-aviso'); a.textContent = t; a.classList.add('ver'); clearTimeout(avisoT); avisoT = setTimeout(() => a.classList.remove('ver'), 1100); }
    function centro(icono) { const c = q('.jzp-centro'); if (!c) return; c.innerHTML = ico(icono); c.classList.remove('ver'); void c.offsetWidth; c.classList.add('ver'); setTimeout(() => c.classList.remove('ver'), 450); }
    function boton(c, icono, etiqueta) { const b = q('[data-c="' + c + '"]'); if (b) { b.innerHTML = ico(icono); if (etiqueta) b.setAttribute('aria-label', etiqueta); } }
    const total = () => (isFinite(m.duration) ? m.duration : o.duracion || 0);

    function pintarTiempo() {
      const d = total(), t = m.currentTime || 0, p = d ? (t / d) * 100 : 0;
      avance.style.width = p + '%';
      perilla.style.left = p + '%';
      q('[data-t="actual"]').textContent = duracion(t);
      q('[data-t="total"]').textContent = duracion(d);
      linea.setAttribute('aria-valuenow', Math.round(p));
      linea.setAttribute('aria-valuetext', duracion(t) + ' de ' + duracion(d));
      if (m.buffered.length) {
        let fin = 0;
        for (let i = 0; i < m.buffered.length; i++) if (m.buffered.start(i) <= t + 1) fin = Math.max(fin, m.buffered.end(i));
        cargado.style.width = (d ? (fin / d) * 100 : 0) + '%';
      }
    }
    function pintarVolumen() {
      const v = m.muted ? 0 : m.volume;
      boton('mute', v === 0 ? 'volume-x' : v < 0.5 ? 'volume-1' : 'volume-2', m.muted ? 'Activar sonido (m)' : 'Silenciar (m)');
      q('.jzp-vol input').value = v;
    }

    function alternar() { if (m.paused || m.ended) { m.play().catch(() => {}); } else { m.pause(); } }
    function saltar(s) { m.currentTime = Math.max(0, Math.min(total(), m.currentTime + s)); avisar((s > 0 ? '+' : '−') + Math.abs(s) + ' s'); mostrar(); }
    function volumen(dv) { m.muted = false; m.volume = Math.max(0, Math.min(1, m.volume + dv)); avisar('Volumen ' + Math.round(m.volume * 100) + ' %'); }
    function velocidad(v) { m.playbackRate = v; guardar('jzp:velocidad', v); avisar(v === 1 ? 'Velocidad normal' : 'Velocidad ' + String(v).replace('.', ',') + '×'); }

    function mostrar() {
      raiz.classList.remove('oculto');
      clearTimeout(ocultarT);
      if (!esAudio && !m.paused && !menu) ocultarT = setTimeout(() => raiz.classList.add('oculto'), 2600);
    }

    async function pantalla() {
      try {
        if (document.fullscreenElement) await document.exitFullscreen();
        else { await raiz.requestFullscreen(); if (screen.orientation && screen.orientation.lock && m.videoWidth > m.videoHeight) screen.orientation.lock('landscape').catch(() => {}); }
      } catch (e) { if (m.webkitEnterFullscreen) m.webkitEnterFullscreen(); } // iPhone
    }
    async function pip() { try { if (document.pictureInPictureElement) await document.exitPictureInPicture(); else await m.requestPictureInPicture(); } catch (e) { avisar('No disponible'); } }

    function abrirMenu() {
      if (menu) return cerrarMenu();
      menu = document.createElement('div');
      menu.className = 'jzp-menu';
      menu.setAttribute('role', 'menu');
      menu.innerHTML = '<p>Velocidad</p>' + VELOCIDADES.map((v) => '<button type="button" role="menuitemradio" aria-checked="' + (m.playbackRate === v) + '" data-v="' + v + '">' + (v === 1 ? 'Normal' : String(v).replace('.', ',') + '×') + (m.playbackRate === v ? ico('check') : '') + '</button>').join('') +
        '<p>Opciones</p><button type="button" role="menuitemcheckbox" aria-checked="' + m.loop + '" data-repetir>Repetir ' + (m.loop ? ico('check') : '') + '</button>';
      raiz.appendChild(menu);
      menu.addEventListener('click', (e) => {
        const b = e.target.closest('button');
        if (!b) return;
        if (b.dataset.v) velocidad(parseFloat(b.dataset.v));
        if (b.hasAttribute('data-repetir')) { m.loop = !m.loop; avisar(m.loop ? 'Repetir activado' : 'Repetir desactivado'); }
        cerrarMenu();
      });
      const primero = menu.querySelector('[aria-checked=true]') || menu.querySelector('button');
      primero.focus();
      mostrar();
    }
    function cerrarMenu() { if (menu) { menu.remove(); menu = null; } mostrar(); }

    // ── línea de tiempo (mouse, toque y teclado) ──
    function posicion(e) { const r = linea.getBoundingClientRect(); return Math.max(0, Math.min(1, ((e.touches ? e.touches[0].clientX : e.clientX) - r.left) / r.width)); }
    function verPrevia(f) {
      const d = total(), t = f * d, r = linea.getBoundingClientRect();
      previa.querySelector('span').textContent = duracion(t);
      const caja = previa.querySelector('div');
      if (o.sprite && o.sprite.url) {
        const s = o.sprite, k = Math.min(s.n - 1, Math.floor(t / s.intervalo));
        Object.assign(caja.style, { width: s.ancho + 'px', height: s.alto + 'px', backgroundImage: 'url("' + s.url + '")', backgroundPosition: -(k % s.cols) * s.ancho + 'px ' + -Math.floor(k / s.cols) * s.alto + 'px', display: '' });
      } else caja.style.display = 'none';
      const mitad = (o.sprite ? o.sprite.ancho : 40) / 2 + 4;
      previa.style.left = Math.max(mitad, Math.min(r.width - mitad, f * r.width)) + 'px';
    }
    let arrastrando = false;
    linea.addEventListener('pointerdown', (e) => { arrastrando = true; linea.setPointerCapture(e.pointerId); linea.classList.add('activa'); const f = posicion(e); m.currentTime = f * total(); verPrevia(f); pintarTiempo(); });
    linea.addEventListener('pointermove', (e) => { const f = posicion(e); verPrevia(f); if (arrastrando) { m.currentTime = f * total(); pintarTiempo(); } mostrar(); });
    ['pointerup', 'pointercancel'].forEach((t) => linea.addEventListener(t, () => { arrastrando = false; linea.classList.remove('activa'); }));
    linea.addEventListener('keydown', (e) => {
      if (e.key === 'ArrowLeft' || e.key === 'ArrowRight') { e.preventDefault(); e.stopPropagation(); saltar(e.key === 'ArrowLeft' ? -5 : 5); }
      if (e.key === 'Home') { e.preventDefault(); m.currentTime = 0; }
      if (e.key === 'End') { e.preventDefault(); m.currentTime = Math.max(0, total() - 0.1); }
    });

    // ── botones ──
    raiz.querySelector('.jzp-controles').addEventListener('click', (e) => {
      const b = e.target.closest('[data-c]');
      if (!b) return;
      e.stopPropagation();
      ({ play: alternar, atras: () => saltar(-10), adelante: () => saltar(10), mute: () => { m.muted = !m.muted; }, ajustes: abrirMenu, pantalla, pip })[b.dataset.c]();
    });
    q('.jzp-vol input').addEventListener('input', (e) => { m.volume = +e.target.value; m.muted = m.volume === 0; });

    // ── clic, toques y gestos sobre el video ──
    if (!esAudio) {
      q('.jzp-grande').addEventListener('click', (e) => { e.stopPropagation(); alternar(); });
      let ultimoToque = 0, toqueX = 0, unoT = null, acumulado = 0, acumT = null;
      raiz.addEventListener('click', (e) => {
        if (e.target.closest('.jzp-capa,.jzp-menu,.jzp-grande')) return;
        if (menu) return cerrarMenu();
        if (Date.now() - ultimoToque < 800 || e.pointerType === 'touch' || (e.sourceCapabilities && e.sourceCapabilities.firesTouchEvents)) return; // se maneja abajo
        alternar();
      });
      raiz.addEventListener('dblclick', (e) => { if (!e.target.closest('.jzp-capa,.jzp-menu,.jzp-grande') && Date.now() - ultimoToque > 800) pantalla(); });
      raiz.addEventListener('touchend', (e) => {
        if (e.target.closest('.jzp-capa,.jzp-menu,.jzp-grande')) return;
        if (menu) { ultimoToque = Date.now(); return cerrarMenu(); }
        const ahora = Date.now(), x = e.changedTouches[0].clientX, r = raiz.getBoundingClientRect(), lado = (x - r.left) / r.width;
        if (ahora - ultimoToque < 320 && Math.abs(x - toqueX) < 60 && (lado < 0.35 || lado > 0.65)) {
          clearTimeout(unoT);
          const s = lado < 0.35 ? -10 : 10;
          acumulado += s;
          m.currentTime = Math.max(0, Math.min(total(), m.currentTime + s));
          const marca = raiz.querySelectorAll('.jzp-saltar')[s < 0 ? 0 : 1];
          marca.innerHTML = '<span class="flex flex-col items-center gap-1">' + ico(s < 0 ? 'rewind' : 'fast-forward', 'size-8') + Math.abs(acumulado) + ' s</span>';
          marca.classList.add('ver');
          clearTimeout(acumT);
          acumT = setTimeout(() => { marca.classList.remove('ver'); acumulado = 0; }, 700);
          ultimoToque = ahora;
          e.preventDefault();
          return;
        }
        ultimoToque = ahora; toqueX = x;
        clearTimeout(unoT);
        unoT = setTimeout(() => { if (raiz.classList.contains('oculto')) mostrar(); else if (m.paused) alternar(); else raiz.classList.add('oculto'); }, 280);
      }, { passive: false });
    }
    raiz.addEventListener('pointermove', mostrar);
    raiz.addEventListener('mouseleave', () => { if (!m.paused && !esAudio) raiz.classList.add('oculto'); });

    // ── teclado (con el reproductor enfocado o en el visor) ──
    function tecla(e) {
      if (destruido || e.ctrlKey || e.metaKey || e.altKey || /input|textarea|select/i.test(e.target.tagName)) return false;
      const k = e.key;
      if (k === ' ' || k === 'k' || k === 'K') { alternar(); centro(m.paused ? 'pause' : 'play'); }
      else if (k === 'j' || k === 'J') saltar(-10);
      else if (k === 'l' || k === 'L') saltar(10);
      else if (k === 'ArrowLeft') saltar(-5);
      else if (k === 'ArrowRight') saltar(5);
      else if (k === 'ArrowUp') volumen(0.05);
      else if (k === 'ArrowDown') volumen(-0.05);
      else if (k === 'm' || k === 'M') { m.muted = !m.muted; avisar(m.muted ? 'Silenciado' : 'Sonido activado'); }
      else if ((k === 'f' || k === 'F') && !esAudio) pantalla();
      else if ((k === 'i' || k === 'I') && !esAudio) pip();
      else if (k === '>' ) velocidad(VELOCIDADES[Math.min(VELOCIDADES.length - 1, VELOCIDADES.indexOf(m.playbackRate) + 1)] || 1);
      else if (k === '<') velocidad(VELOCIDADES[Math.max(0, VELOCIDADES.indexOf(m.playbackRate) - 1)] || 1);
      else if ((k === '.' || k === ',') && m.paused) m.currentTime = Math.max(0, m.currentTime + (k === '.' ? 1 / 30 : -1 / 30));
      else if (/^[0-9]$/.test(k)) m.currentTime = total() * (+k / 10);
      else if (k === 'Home') m.currentTime = 0;
      else if (k === 'End') m.currentTime = Math.max(0, total() - 0.1);
      else return false;
      e.preventDefault();
      mostrar();
      return true;
    }
    raiz.addEventListener('keydown', (e) => { if (tecla(e)) e.stopPropagation(); });

    // ── eventos del medio ──
    const ev = {
      play: () => { raiz.classList.remove('detenido'); boton('play', 'pause', 'Pausar (k)'); mostrar(); },
      pause: () => { raiz.classList.add('detenido'); boton('play', 'play', 'Reproducir (k)'); mostrar(); raiz.classList.remove('oculto'); },
      ended: () => { boton('play', 'rotate-ccw', 'Volver a ver'); raiz.classList.remove('oculto'); if (clave) guardar(clave, 0); },
      timeupdate: () => { pintarTiempo(); if (clave && m.currentTime > 5 && Math.floor(m.currentTime) % 3 === 0) guardar(clave, total() - m.currentTime > 15 ? m.currentTime : 0); },
      progress: pintarTiempo,
      durationchange: pintarTiempo,
      loadedmetadata: () => {
        pintarTiempo();
        const pos = clave ? guardado(clave, 0) : 0;
        if (pos > 10 && pos < total() - 15) { m.currentTime = pos; avisar('Continúa desde ' + duracion(pos)); }
      },
      waiting: () => raiz.classList.add('esperando'),
      seeking: () => raiz.classList.add('esperando'),
      canplay: () => raiz.classList.remove('esperando'),
      playing: () => raiz.classList.remove('esperando'),
      seeked: () => raiz.classList.remove('esperando'),
      volumechange: () => { pintarVolumen(); guardar('jzp:volumen', m.volume); guardar('jzp:mudo', m.muted); },
      error: () => {
        // Si falló la versión por pedacitos, se pasa sola al archivo completo: no se muestra error todavía.
        if (!m.error || (pedacitos && !pedacitos.final())) return;
        raiz.classList.remove('esperando');
        const a = q('.jzp-aviso');
        a.innerHTML = 'No se pudo reproducir este archivo.' + (o.descarga ? ' <a class="underline" href="' + esc(o.descarga) + '">Descargarlo</a>' : '');
        a.style.pointerEvents = 'auto';
        a.classList.add('ver');
      },
    };
    Object.entries(ev).forEach(([k, f]) => m.addEventListener(k, f));
    const alCambiarPantalla = () => boton('pantalla', document.fullscreenElement ? 'minimize' : 'maximize', document.fullscreenElement ? 'Salir de pantalla completa (f)' : 'Pantalla completa (f)');
    document.addEventListener('fullscreenchange', alCambiarPantalla);
    if ('mediaSession' in navigator) {
      try {
        navigator.mediaSession.metadata = new MediaMetadata({ title: o.titulo || '', artist: o.artista || 'Driver', artwork: o.poster ? [{ src: o.poster, sizes: '640x360' }] : [] });
        navigator.mediaSession.setActionHandler('seekbackward', () => saltar(-10));
        navigator.mediaSession.setActionHandler('seekforward', () => saltar(10));
      } catch (e) { /* no compatible */ }
    }
    pintarVolumen();
    // Si el navegador no deja empezar solo (pasa en el celular), queda el botón grande para tocar.
    const quieto = () => { raiz.classList.remove('esperando'); if (m.paused) raiz.classList.add('detenido'); };
    if (o.autoplay) m.play().catch(quieto);
    else setTimeout(quieto, 400);

    return {
      elemento: raiz, medio: m, tecla,
      enfocar() { raiz.focus({ preventScroll: true }); },
      destruir() {
        destruido = true;
        if (clave && m.currentTime > 5) guardar(clave, total() - m.currentTime > 15 ? m.currentTime : 0);
        m.pause(); if (pedacitos) pedacitos.destruir(); m.removeAttribute('src'); m.load();
        document.removeEventListener('fullscreenchange', alCambiarPantalla);
        if (document.pictureInPictureElement === m) document.exitPictureInPicture().catch(() => {});
        raiz.remove();
      },
    };
  }

  window.Drv.Reproductor = Reproductor;
})();
