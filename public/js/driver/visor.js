/* Mi CV — Visor del Driver: fotos (con zoom), video, audio, PDF y documentos por páginas, texto y CSV. */
(function () {
  'use strict';
  const { ico, esc, peso, iconoDe, NOMBRE_CLASE, api } = window.Drv;

  function Visor() {
    let el = null, lista = [], idx = 0, op = {}, reproductor = null, sondeo = null, observador = null, zoom = 1, pan = { x: 0, y: 0 }, previo = null;

    function abrir(items, indice, opciones) {
      lista = items.filter((i) => i.tipo === 'archivo');
      idx = Math.max(0, lista.findIndex((i) => i.id === items[indice].id));
      op = opciones || {};
      previo = document.activeElement;
      if (!el) construir();
      document.body.style.overflow = 'hidden';
      el.hidden = false;
      mostrar();
    }

    function construir() {
      el = document.createElement('div');
      el.className = 'drv-visor';
      el.setAttribute('role', 'dialog');
      el.setAttribute('aria-modal', 'true');
      el.innerHTML =
        '<header><button type="button" class="drv-v-btn" data-v="cerrar" aria-label="Cerrar (Esc)">' + ico('x') + '</button>' +
        '<span data-v="icono" class="shrink-0"></span><h2 data-v="nombre"></h2><span data-v="contador" class="hidden text-xs text-white/60 sm:inline"></span>' +
        '<span data-v="nav-movil" class="flex items-center"><button type="button" class="drv-v-btn" data-v="anterior" aria-label="Anterior">' + ico('chevron-left') + '</button><button type="button" class="drv-v-btn" data-v="siguiente" aria-label="Siguiente">' + ico('chevron-right') + '</button></span>' +
        '<span data-v="acciones" class="flex items-center gap-0.5"></span></header>' +
        '<div class="drv-v-escena" data-v="escena"></div>' +
        '<button type="button" class="drv-v-nav" style="left:12px" data-v="anterior" aria-label="Anterior">' + ico('chevron-left') + '</button>' +
        '<button type="button" class="drv-v-nav" style="right:12px" data-v="siguiente" aria-label="Siguiente">' + ico('chevron-right') + '</button>';
      document.body.appendChild(el);
      el.addEventListener('click', (e) => {
        const b = e.target.closest('[data-v]');
        if (!b) return;
        if (b.dataset.v === 'cerrar') cerrar();
        if (b.dataset.v === 'anterior') ir(-1);
        if (b.dataset.v === 'siguiente') ir(1);
      });
      el.querySelector('[data-v="acciones"]').addEventListener('click', (e) => {
        const b = e.target.closest('[data-accion]');
        if (b && op.accion) op.accion(b.dataset.accion, lista[idx], { cerrar, refrescar: () => mostrar() });
      });
      document.addEventListener('keydown', teclado, true);
      // Deslizar para pasar de archivo en el celular (si no hay zoom).
      let x0 = null;
      el.addEventListener('touchstart', (e) => { x0 = e.touches.length === 1 && zoom === 1 && !e.target.closest('.jzp,.drv-v-doc,.drv-v-texto') ? e.touches[0].clientX : null; }, { passive: true });
      el.addEventListener('touchend', (e) => { if (x0 === null) return; const dx = e.changedTouches[0].clientX - x0; if (Math.abs(dx) > 70) ir(dx < 0 ? 1 : -1); x0 = null; });
    }

    function teclado(e) {
      if (!el || el.hidden || document.querySelector('.drv-modal')) return;
      if (e.key === 'Escape') { if (document.fullscreenElement) return; e.preventDefault(); e.stopPropagation(); return cerrar(); }
      if (reproductor && reproductor.tecla(e)) { e.stopPropagation(); return; }
      if (/input|textarea|select/i.test(e.target.tagName)) return;
      if (e.key === 'ArrowLeft') { e.preventDefault(); e.stopPropagation(); ir(-1); }
      else if (e.key === 'ArrowRight') { e.preventDefault(); e.stopPropagation(); ir(1); }
      else if ((e.key === '+' || e.key === '=') && lista[idx].clase === 'imagen') { e.preventDefault(); ponerZoom(zoom * 1.25); }
      else if (e.key === '-' && lista[idx].clase === 'imagen') { e.preventDefault(); ponerZoom(zoom / 1.25); }
    }

    function ir(d) { const n = idx + d; if (n < 0 || n >= lista.length) return; idx = n; mostrar(); }

    function limpiar() {
      if (reproductor) { reproductor.destruir(); reproductor = null; }
      clearTimeout(sondeo); sondeo = null;
      if (observador) { observador.disconnect(); observador = null; }
      zoom = 1; pan = { x: 0, y: 0 };
    }

    function cerrar() {
      limpiar();
      el.hidden = true;
      document.body.style.overflow = '';
      if (op.alCerrar) op.alCerrar(lista[idx]);
      if (previo && previo.focus) previo.focus();
    }

    function mostrar() {
      limpiar();
      const it = lista[idx];
      el.querySelector('[data-v="nombre"]').textContent = it.nombre;
      el.querySelector('[data-v="icono"]').innerHTML = iconoDe(it, 'size-5');
      el.querySelector('[data-v="contador"]').textContent = lista.length > 1 ? (idx + 1) + ' de ' + lista.length : '';
      el.querySelectorAll('[data-v="anterior"]').forEach((b) => (b.hidden = idx === 0));
      el.querySelectorAll('[data-v="siguiente"]').forEach((b) => (b.hidden = idx >= lista.length - 1));
      el.querySelector('[data-v="acciones"]').innerHTML = (op.acciones ? op.acciones(it) : [])
        .map((a) => '<button type="button" class="drv-v-btn" data-accion="' + a.id + '" title="' + esc(a.texto) + '" aria-label="' + esc(a.texto) + '">' + ico(a.icono) + '</button>').join('');
      const esc_ = el.querySelector('[data-v="escena"]');
      esc_.innerHTML = '';
      if (op.alMostrar) op.alMostrar(it);
      ({ imagen, video: medio, audio: medio, pdf: paginas, office: paginas, texto })[it.clase]
        ? ({ imagen, video: medio, audio: medio, pdf: paginas, office: paginas, texto })[it.clase](it, esc_)
        : tarjeta(it, esc_);
      el.querySelector('[data-v="cerrar"]').focus({ preventScroll: true });
    }

    // ── tipos ──
    function tarjeta(it, esc_, mensaje, conProgreso) {
      esc_.innerHTML = '<div class="drv-v-tarjeta">' + iconoDe(it) + '<p class="text-lg font-bold">' + esc(it.nombre) + '</p>' +
        '<p class="mt-1 text-sm text-white/60">' + esc(NOMBRE_CLASE[it.clase] || 'Archivo') + ' · ' + peso(it.tamano) + '</p>' +
        (mensaje ? '<p class="mt-4 max-w-sm text-sm text-white/80">' + esc(mensaje) + '</p>' : (it.clase === 'otro' || it.clase === 'comprimido' ? '<p class="mt-4 max-w-sm text-sm text-white/70">Este tipo de archivo no tiene vista previa.</p>' : '')) +
        (conProgreso ? '<div class="pdf-progreso mt-4 w-64 bg-white/15' + (conProgreso === true ? ' indeterminado' : '') + '"><i style="width:' + (conProgreso === true ? 33 : conProgreso) + '%"></i></div>' : '') +
        (it.descarga ? '<a class="btn btn-pri mt-6" href="' + esc(it.descarga) + '">' + ico('download') + 'Descargar</a>' : '') + '</div>';
    }

    /** Mientras se prepara la vista previa, se consulta el estado cada pocos segundos. */
    function esperar(it, esc_, texto) {
      const pct = it.meta && it.meta.progreso;
      tarjeta(it, esc_, texto + (pct ? ' ' + pct + ' %' : ''), pct ? pct : true);
      if (!op.estado) return;
      sondeo = setTimeout(async () => {
        try {
          const nuevo = await op.estado(it);
          const i = lista.findIndex((x) => x.id === it.id);
          if (i >= 0) lista[i] = nuevo;
          if (i === idx) mostrar();
        } catch (e) { /* se reintenta al volver a abrir */ }
      }, 3000);
    }

    function imagen(it, esc_) {
      if (it.vista === 'pendiente' || it.vista === 'procesando') return esperar(it, esc_, 'Preparando la vista previa…');
      const src = it.previa || (it.meta && it.meta.animada ? it.ver : null) || (/^(jpg|jpeg|png|gif|webp|svg|bmp|avif)$/.test(it.ext) ? it.ver : it.previa);
      if (!src) return tarjeta(it, esc_, 'No se pudo generar la vista previa de esta imagen.');
      esc_.innerHTML = '<img class="drv-v-img" alt="' + esc(it.nombre) + '" draggable="false" src="' + esc(src) + '">' +
        '<div class="drv-v-zoom"><button type="button" class="drv-v-btn size-9" data-z="-" aria-label="Alejar">' + ico('zoom-out') + '</button><span data-z="pct" class="w-12 text-center tabular-nums">100%</span><button type="button" class="drv-v-btn size-9" data-z="+" aria-label="Acercar">' + ico('zoom-in') + '</button></div>';
      const img = esc_.querySelector('img');
      img.onerror = () => { if (img.src !== it.ver && it.ver && /^(jpg|jpeg|png|gif|webp)$/.test(it.ext)) img.src = it.ver; else tarjeta(it, esc_, 'No se pudo mostrar la imagen.'); };
      esc_.querySelector('.drv-v-zoom').addEventListener('click', (e) => { const b = e.target.closest('[data-z]'); if (b && b.dataset.z !== 'pct') ponerZoom(zoom * (b.dataset.z === '+' ? 1.5 : 1 / 1.5)); });
      img.addEventListener('dblclick', () => ponerZoom(zoom > 1 ? 1 : 2.5));
      esc_.addEventListener('wheel', (e) => { if (!e.ctrlKey && Math.abs(e.deltaY) < 4) return; e.preventDefault(); ponerZoom(zoom * (e.deltaY < 0 ? 1.15 : 1 / 1.15)); }, { passive: false });
      let arr = null;
      img.addEventListener('pointerdown', (e) => { if (zoom <= 1) return; arr = { x: e.clientX - pan.x, y: e.clientY - pan.y }; img.setPointerCapture(e.pointerId); img.style.cursor = 'grabbing'; });
      img.addEventListener('pointermove', (e) => { if (!arr) return; pan = { x: e.clientX - arr.x, y: e.clientY - arr.y }; aplicarZoom(); });
      img.addEventListener('pointerup', () => { arr = null; img.style.cursor = zoom > 1 ? 'grab' : ''; });
      // Pellizcar para acercar en el celular.
      let d0 = null, z0 = 1;
      esc_.addEventListener('touchstart', (e) => { if (e.touches.length === 2) { d0 = Math.hypot(e.touches[0].clientX - e.touches[1].clientX, e.touches[0].clientY - e.touches[1].clientY); z0 = zoom; } }, { passive: true });
      esc_.addEventListener('touchmove', (e) => { if (e.touches.length === 2 && d0) { e.preventDefault(); ponerZoom(z0 * Math.hypot(e.touches[0].clientX - e.touches[1].clientX, e.touches[0].clientY - e.touches[1].clientY) / d0); } }, { passive: false });
      esc_.addEventListener('touchend', () => { d0 = null; });
    }
    function ponerZoom(z) { zoom = Math.max(1, Math.min(8, z)); if (zoom === 1) pan = { x: 0, y: 0 }; aplicarZoom(); }
    function aplicarZoom() {
      const img = el.querySelector('.drv-v-img');
      if (!img) return;
      img.style.transform = 'translate(' + pan.x + 'px,' + pan.y + 'px) scale(' + zoom + ')';
      img.style.cursor = zoom > 1 ? 'grab' : '';
      const p = el.querySelector('[data-z="pct"]');
      if (p) p.textContent = Math.round(zoom * 100) + '%';
    }

    function medio(it, esc_) {
      if (it.medio) {
        const audio = it.clase === 'audio' || (it.meta && !it.meta.ancho && it.clase !== 'video');
        reproductor = window.Drv.Reproductor(esc_, {
          src: it.medio, hls: it.hls, audio, poster: it.mini, sprite: it.sprite, titulo: it.nombre, duracion: it.meta && it.meta.duracion,
          tituloAudio: it.meta && it.meta.titulo, artista: it.meta && it.meta.artista, recordar: it.id, descarga: it.descarga, autoplay: true,
        });
        reproductor.enfocar();
        return;
      }
      if (it.vista === 'error') return tarjeta(it, esc_, (it.meta && it.meta.error) || 'No se pudo preparar este archivo para verlo aquí.');
      if (it.vista === 'no') return tarjeta(it, esc_);
      esperar(it, esc_, it.clase === 'video' ? 'Preparando el video para verlo aquí…' : 'Preparando el audio…');
    }

    function paginas(it, esc_) {
      const m = it.meta || {};
      if (m.protegido) return tarjeta(it, esc_, 'Este PDF tiene contraseña: descárguelo para abrirlo.');
      if (it.vista === 'error') return tarjeta(it, esc_, m.error || 'No se pudo preparar la vista previa.');
      if (!m.paginas) return it.vista === 'no' ? tarjeta(it, esc_) : esperar(it, esc_, it.clase === 'office' ? 'Preparando la vista previa del documento…' : 'Preparando las páginas…');
      const cont = document.createElement('div');
      cont.className = 'drv-v-doc';
      cont.tabIndex = 0;
      const ancho = Math.min(2400, Math.ceil(Math.min(esc_.clientWidth - 32, 896) * (window.devicePixelRatio || 1) / 200) * 200);
      const tam = m.tamanos || [];
      for (let n = 0; n < m.paginas; n++) {
        const t = tam[n] || tam[0] || [612, 792];
        const ph = document.createElement('div');
        ph.className = 'drv-v-hueco';
        ph.style.aspectRatio = t[0] + ' / ' + t[1];
        ph.dataset.n = n;
        cont.appendChild(ph);
      }
      esc_.appendChild(cont);
      const indicador = document.createElement('div');
      indicador.className = 'drv-v-zoom';
      indicador.innerHTML = '<span class="px-2 tabular-nums" data-pag>Página 1 de ' + m.paginas + '</span>';
      esc_.appendChild(indicador);
      observador = new IntersectionObserver((entradas) => entradas.forEach((en) => {
        if (!en.isIntersecting) return;
        const ph = en.target;
        if (ph.tagName === 'DIV') {
          const img = new Image();
          img.alt = 'Página ' + (+ph.dataset.n + 1);
          img.dataset.n = ph.dataset.n;
          img.style.aspectRatio = ph.style.aspectRatio;
          img.onload = () => ph.replaceWith(img);
          img.onerror = () => { ph.classList.remove('animate-pulse'); ph.innerHTML = '<p class="p-6 text-center text-sm text-gray-400">No se pudo cargar esta página.</p>'; };
          img.src = it.pagina.replace('__N__', ph.dataset.n).replace('__A__', ancho);
          observador.unobserve(ph);
        }
      }), { root: cont, rootMargin: '600px 0px' });
      // Página actual: la que ocupa el tercio superior de la pantalla.
      let marco = 0;
      cont.addEventListener('scroll', () => {
        cancelAnimationFrame(marco);
        marco = requestAnimationFrame(() => {
          const linea = cont.getBoundingClientRect().top + cont.clientHeight / 3;
          let n = 0;
          cont.querySelectorAll('[data-n]').forEach((x) => { if (x.getBoundingClientRect().top <= linea) n = +x.dataset.n; });
          indicador.querySelector('[data-pag]').textContent = 'Página ' + (n + 1) + ' de ' + m.paginas;
        });
      }, { passive: true });
      cont.querySelectorAll('.drv-v-hueco').forEach((p) => observador.observe(p));
      cont.focus({ preventScroll: true });
    }

    async function texto(it, esc_) {
      esc_.innerHTML = '<div class="drv-v-doc flex justify-center"><span class="mt-20 inline-block size-10 animate-spin rounded-full border-4 border-white/20 border-t-white"></span></div>';
      try {
        const r = await api(it.texto);
        if (lista[idx] !== it) return;
        let html;
        if (it.ext === 'csv') {
          const filas = r.texto.split(/\r?\n/).filter(Boolean).slice(0, 1000).map((f) => parsearCsv(f));
          html = '<div class="drv-v-doc"><div class="mx-auto max-w-6xl overflow-auto rounded-xl bg-white text-sm text-gray-800"><table class="min-w-full border-collapse">' +
            filas.map((f, i) => '<tr class="' + (i === 0 ? 'sticky top-0 bg-gray-100 font-semibold' : 'odd:bg-gray-50') + '">' + f.map((c) => '<td class="whitespace-nowrap border border-gray-200 px-3 py-1.5">' + esc(c) + '</td>').join('') + '</tr>').join('') + '</table></div></div>';
        } else {
          html = '<div class="drv-v-doc flex justify-center"><pre class="drv-v-texto">' + esc(r.texto) + '</pre></div>';
        }
        esc_.innerHTML = html + (r.cortado ? '<p class="absolute bottom-3 left-1/2 -translate-x-1/2 rounded-full bg-black/70 px-4 py-1.5 text-xs">Se muestra el inicio del archivo. Descárguelo para verlo completo.</p>' : '');
      } catch (e) { tarjeta(it, esc_, e.message); }
    }
    function parsearCsv(linea) {
      const sep = (linea.match(/;/g) || []).length > (linea.match(/,/g) || []).length ? ';' : ',';
      const out = []; let c = '', q = false;
      for (let i = 0; i < linea.length; i++) {
        const ch = linea[i];
        if (q) { if (ch === '"' && linea[i + 1] === '"') { c += '"'; i++; } else if (ch === '"') q = false; else c += ch; }
        else if (ch === '"') q = true; else if (ch === sep) { out.push(c); c = ''; } else c += ch;
      }
      out.push(c);
      return out;
    }

    return { abrir, cerrar, abierto: () => el && !el.hidden, actual: () => lista[idx], actualizar(item) { const i = lista.findIndex((x) => x.id === item.id); if (i >= 0) { lista[i] = item; if (i === idx && el && !el.hidden) mostrar(); } } };
  }

  window.Drv.Visor = Visor;
})();
