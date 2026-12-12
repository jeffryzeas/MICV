/* Mi CV — Editor visual de PDF: ordenar, girar, quitar páginas; escribir, firmar, tapar y resaltar. */
(function () {
  'use strict';
  const raiz = document.getElementById('pdfEditor');
  if (!raiz || !window.JzPdf) return;
  const { ico, esc, peso, api, subir } = window.JzPdf;
  const $ = (id) => document.getElementById(id);
  const cfg = { modo: raiz.dataset.modo, trabajo: raiz.dataset.trabajo || null, maxMb: +raiz.dataset.maxMb || 25, crear: raiz.dataset.crear, base: raiz.dataset.base };
  const FUENTES = { helv: 'Helvetica, Arial, sans-serif', 'helv-negrita': 'Helvetica, Arial, sans-serif', tiro: '"Times New Roman", Times, serif', 'tiro-negrita': '"Times New Roman", Times, serif', cour: '"Courier New", Courier, monospace' };
  const uid = () => Math.random().toString(36).slice(2, 10);

  // ───────── estado ─────────
  let trabajo = cfg.trabajo;
  const docs = [];        // {id, nombre}
  const recursos = {};    // clave -> dataURL (firmas e imágenes)
  let st = { paginas: [], elementos: [] }; // paginas: {u, doc, pagina, giro, w, h, url}; elementos: {u, pu, tipo, x,y,w,h,...}
  const historial = [], rehacer = [];
  let ultimo = null; // último PDF creado (para guardarlo en el Driver)
  const driver = JSON.parse(raiz.dataset.driver || 'null');
  document.querySelectorAll('[data-driver-guardar]').forEach((b) => b.addEventListener('click', async function () {
    if (!driver || !ultimo) return;
    b.disabled = true;
    try {
      const r = await api(driver.url, { method: 'POST', json: Object.assign({ modo: b.dataset.driverGuardar }, ultimo) });
      cambios = false;
      window.location.href = r.url;
    } catch (e) { aviso(e.message); b.disabled = false; }
  }));
  let colorTexto = '#111827'; // el color del texto se recuerda aparte del de los recuadros
  let vista = 'editar', actual = 0, zoom = 1, herramienta = 'mover', seleccion = new Set(), activo = null, editando = null, cambios = false, ultimoSel = null;
  const cache = {}; // alta resolución por página

  const url = (resto) => cfg.base + '/' + trabajo + resto;
  const copia = () => JSON.parse(JSON.stringify(st));
  function guardarHistorial() { historial.push(copia()); if (historial.length > 80) historial.shift(); rehacer.length = 0; cambios = true; botonesHistorial(); }
  function botonesHistorial() { $('edDeshacer').disabled = !historial.length; $('edRehacer').disabled = !rehacer.length; }
  function deshacer() { if (!historial.length) return; rehacer.push(copia()); st = historial.pop(); activo = null; editando = null; tras(); }
  function rehacerUno() { if (!rehacer.length) return; historial.push(copia()); st = rehacer.pop(); activo = null; editando = null; tras(); }
  function tras() { actual = Math.min(actual, Math.max(0, st.paginas.length - 1)); seleccion = new Set([...seleccion].filter((u) => st.paginas.some((p) => p.u === u))); botonesHistorial(); pintar(); }

  const pagActual = () => st.paginas[actual];
  // Tamaño visible de una página (puntos) con el giro del editor.
  const dims = (p) => (p.giro % 180 ? { w: p.h, h: p.w } : { w: p.w, h: p.h });

  // ───────── carga ─────────
  async function asegurarTrabajo() {
    if (!trabajo) { trabajo = (await api(cfg.crear, { method: 'POST' })).trabajo; history.replaceState(null, '', location.pathname + '?modo=' + cfg.modo + '&trabajo=' + trabajo); }
    return trabajo;
  }

  function agregarDoc(archivo) {
    const i = docs.push({ id: archivo.id, nombre: archivo.nombre }) - 1;
    (archivo.paginas ? archivo.paginas.lista : []).forEach((p) => st.paginas.push({ u: uid(), doc: i, pagina: p.pagina, giro: 0, w: p.ancho, h: p.alto, url: p.url }));
    if (!$('edNombre').value) $('edNombre').value = archivo.nombre.replace(/\.pdf$/i, '') + '-editado';
  }

  async function subirPdfs(lista) {
    const archivos = Array.from(lista || []).filter((f) => /\.pdf$/i.test(f.name));
    if (!archivos.length) return aviso('Elija archivos PDF.');
    const grande = archivos.find((f) => f.size > cfg.maxMb * 1048576);
    if (grande) return aviso('«' + grande.name + '» pesa ' + peso(grande.size) + '; el máximo es ' + cfg.maxMb + ' MB.');
    cargando(true, 'Subiendo…', 0.05);
    try {
      await asegurarTrabajo();
      if (st.paginas.length) guardarHistorial();
      for (let k = 0; k < archivos.length; k++) {
        const f = archivos[k];
        const r = await subir(url('/archivos'), f, { vista: 'todas' }, (p) => cargando(true, (archivos.length > 1 ? (k + 1) + ' de ' + archivos.length + ' · ' : '') + (p < 1 ? 'Subiendo ' + f.name + '…' : 'Preparando páginas…'), (k + p * 0.8) / archivos.length));
        if (r.archivo.paginas && r.archivo.paginas.protegido) { aviso('«' + f.name + '» tiene contraseña. Quítela primero con la herramienta «Quitar contraseña».'); continue; }
        agregarDoc(r.archivo);
      }
      cambios = true;
    } catch (e) {
      aviso(e.message);
    } finally {
      cargando(false);
      pintar();
    }
  }

  async function cargarTrabajo() {
    cargando(true, 'Abriendo documento…', 0.3);
    try {
      const r = await api(url(''));
      r.archivos.filter((a) => a.familia === 'pdf').forEach(agregarDoc);
    } catch (e) { aviso(e.message); trabajo = null; }
    cargando(false);
    pintar();
  }

  function cargando(si, texto, avance) {
    $('edCargando').classList.toggle('hidden', !si);
    $('edZona').classList.toggle('hidden', si);
    if (texto) $('edCargandoTexto').textContent = texto;
    if (avance != null) $('edCargando').querySelector('i').style.width = Math.max(5, Math.round(avance * 100)) + '%';
  }

  function aviso(texto, icono) {
    if (window.jzAlerta) window.jzAlerta({ icon: icono || 'error', title: icono === 'success' ? 'Listo' : 'No se pudo', text: texto });
    else window.alert(texto);
  }

  // ───────── pintado general ─────────
  let firmaOfrecida = false;
  function pintar() {
    const hay = st.paginas.length > 0;
    if (hay && cfg.modo === 'firmar' && !firmaOfrecida) { firmaOfrecida = true; setTimeout(abrirFirma, 250); }
    $('edVacio').classList.toggle('hidden', hay);
    $('edNombreCaja').classList.toggle('sm:flex', hay);
    $('vistaPaginas').classList.toggle('hidden', !hay || vista !== 'paginas');
    $('vistaEditar').classList.toggle('hidden', !hay || vista !== 'editar');
    $('edLado').classList.toggle('hidden', !hay || vista !== 'editar');
    $('tabPaginas').setAttribute('aria-selected', vista === 'paginas');
    $('tabEditar').setAttribute('aria-selected', vista === 'editar');
    raiz.querySelectorAll('[data-solo]').forEach((el) => el.classList.toggle('hidden', !hay || el.dataset.solo !== vista || (el.id === 'edProps' && !mostrarProps())));
    $('edGuardar').disabled = !hay;
    const n = st.paginas.length, m = st.elementos.length;
    $('edResumen').textContent = hay ? n + (n === 1 ? ' página' : ' páginas') + (m ? ' · ' + m + (m === 1 ? ' cambio sobre las hojas' : ' cambios sobre las hojas') : '') + (docs.length > 1 ? ' · ' + docs.length + ' PDF' : '') : 'Sin documento';
    if (!hay) return;
    if (vista === 'paginas') pintarPaginas(); else pintarEditor();
    botonesSeleccion();
  }

  // ───────── vista de páginas ─────────
  function pintarPaginas() {
    const cont = $('edPaginas');
    cont.innerHTML = '';
    st.paginas.forEach((p, i) => {
      const marcas = st.elementos.filter((e) => e.pu === p.u).length;
      const el = document.createElement('div');
      el.className = 'pdf-pag group' + (seleccion.has(p.u) ? ' seleccionada' : '');
      el.dataset.u = p.u;
      el.innerHTML =
        '<div class="pdf-lienzo-mini" role="button" tabindex="0" aria-pressed="' + seleccion.has(p.u) + '" aria-label="Página ' + (i + 1) + (seleccion.has(p.u) ? ', seleccionada' : '') + '"><img alt="" draggable="false" src="' + esc(p.url) + '" style="transform:rotate(' + p.giro + 'deg)' + (p.giro % 180 ? ';max-width:' + (100 * p.h / p.w).toFixed(1) + '%' : '') + '"></div>' +
        '<span class="pdf-num">' + (i + 1) + (docs.length > 1 ? ' <span class="font-normal text-gray-400">· ' + esc(docs[p.doc].nombre.replace(/\.pdf$/i, '').slice(0, 14)) + '</span>' : '') + (marcas ? ' ' + ico('pen-line', 'inline size-3 text-oro-600') : '') + '</span>' +
        (seleccion.has(p.u) ? '<span class="pdf-marca inline-flex size-6 items-center justify-center rounded-full bg-azul-800 text-white">' + ico('check', 'size-3.5') + '</span>' : '') +
        '<div class="pdf-acciones">' +
        '<button type="button" data-a="izq" class="pdf-solo-raton" title="Girar a la izquierda" aria-label="Girar página ' + (i + 1) + ' a la izquierda">' + ico('rotate-ccw') + '</button>' +
        '<button type="button" data-a="der" title="Girar a la derecha" aria-label="Girar página ' + (i + 1) + ' a la derecha">' + ico('rotate-cw') + '</button>' +
        '<button type="button" data-a="dup" class="pdf-solo-raton" title="Duplicar" aria-label="Duplicar página ' + (i + 1) + '">' + ico('copy') + '</button>' +
        '<button type="button" data-a="ant" class="pdf-solo-tactil" title="Mover antes" aria-label="Mover página ' + (i + 1) + ' antes">' + ico('arrow-left') + '</button>' +
        '<button type="button" data-a="sig" class="pdf-solo-tactil" title="Mover después" aria-label="Mover página ' + (i + 1) + ' después">' + ico('arrow-right') + '</button>' +
        '<button type="button" data-a="del" class="peligro" title="Eliminar" aria-label="Eliminar página ' + (i + 1) + '">' + ico('trash-2') + '</button>' +
        '</div>';
      cont.appendChild(el);
    });
  }

  $('edPaginas').addEventListener('click', function (e) {
    const card = e.target.closest('.pdf-pag');
    if (!card || arrastre.movido) return;
    const i = st.paginas.findIndex((p) => p.u === card.dataset.u);
    const b = e.target.closest('[data-a]');
    if (b) {
      e.stopPropagation();
      const a = b.dataset.a;
      if (a === 'izq' || a === 'der') return girar([st.paginas[i].u], a === 'der' ? 90 : -90);
      if (a === 'dup') return duplicar([st.paginas[i].u]);
      if (a === 'del') return eliminar([st.paginas[i].u]);
      if (a === 'ant' || a === 'sig') return moverPaginas([st.paginas[i].u], a === 'ant' ? i - 1 : i + 2);
      return;
    }
    const u = card.dataset.u;
    if (e.shiftKey && ultimoSel) {
      const a = st.paginas.findIndex((p) => p.u === ultimoSel), z = i;
      st.paginas.slice(Math.min(a, z), Math.max(a, z) + 1).forEach((p) => seleccion.add(p.u));
    } else if (seleccion.has(u)) seleccion.delete(u); else seleccion.add(u);
    ultimoSel = u;
    pintar();
  });
  $('edPaginas').addEventListener('dblclick', function (e) {
    const card = e.target.closest('.pdf-pag');
    if (!card || e.target.closest('[data-a]')) return;
    actual = st.paginas.findIndex((p) => p.u === card.dataset.u);
    cambiarVista('editar');
  });
  $('edPaginas').addEventListener('keydown', function (e) {
    if ((e.key === 'Enter' || e.key === ' ') && e.target.classList.contains('pdf-lienzo-mini')) { e.preventDefault(); e.target.click(); }
  });

  // Arrastrar para ordenar (mouse y lápiz; en pantallas táctiles se usan las flechas).
  const arrastre = { activo: false, movido: false };
  $('edPaginas').addEventListener('pointerdown', function (e) {
    const mini = e.target.closest('.pdf-lienzo-mini');
    if (!mini || e.pointerType === 'touch' || e.button !== 0) return;
    const card = mini.closest('.pdf-pag');
    Object.assign(arrastre, { activo: true, movido: false, x: e.clientX, y: e.clientY, u: card.dataset.u, card, destino: null, fantasma: null });
  });
  window.addEventListener('pointermove', function (e) {
    if (!arrastre.activo) return;
    if (!arrastre.movido) {
      if (Math.hypot(e.clientX - arrastre.x, e.clientY - arrastre.y) < 8) return;
      arrastre.movido = true;
      const g = arrastre.card.cloneNode(true);
      g.style.cssText = 'position:fixed;pointer-events:none;z-index:60;width:' + arrastre.card.offsetWidth + 'px;opacity:.85;transform:rotate(3deg);box-shadow:0 12px 30px rgba(0,0,0,.25)';
      document.body.appendChild(g);
      arrastre.fantasma = g;
      const grupo = seleccion.has(arrastre.u) ? [...seleccion] : [arrastre.u];
      document.querySelectorAll('.pdf-pag').forEach((c) => grupo.includes(c.dataset.u) && c.classList.add('arrastrada'));
      if (grupo.length > 1) g.insertAdjacentHTML('beforeend', '<span class="absolute -right-2 -top-2 inline-flex size-7 items-center justify-center rounded-full bg-oro-500 text-sm font-bold text-white">' + grupo.length + '</span>');
    }
    arrastre.fantasma.style.left = e.clientX - arrastre.card.offsetWidth / 2 + 'px';
    arrastre.fantasma.style.top = e.clientY - 40 + 'px';
    document.querySelectorAll('.soltar-antes,.soltar-despues').forEach((c) => c.classList.remove('soltar-antes', 'soltar-despues'));
    const bajo = document.elementFromPoint(e.clientX, e.clientY);
    const card = bajo && bajo.closest('.pdf-pag');
    if (card) {
      const r = card.getBoundingClientRect(), despues = e.clientX > r.left + r.width / 2;
      card.classList.add(despues ? 'soltar-despues' : 'soltar-antes');
      arrastre.destino = st.paginas.findIndex((p) => p.u === card.dataset.u) + (despues ? 1 : 0);
    }
    const mesa = $('vistaPaginas'), rm = mesa.getBoundingClientRect();
    if (e.clientY > rm.bottom - 60) mesa.scrollTop += 14; else if (e.clientY < rm.top + 60) mesa.scrollTop -= 14;
  });
  window.addEventListener('pointerup', function () {
    if (!arrastre.activo) return;
    arrastre.activo = false;
    if (arrastre.fantasma) arrastre.fantasma.remove();
    document.querySelectorAll('.arrastrada,.soltar-antes,.soltar-despues').forEach((c) => c.classList.remove('arrastrada', 'soltar-antes', 'soltar-despues'));
    if (arrastre.movido && arrastre.destino != null) moverPaginas(seleccion.has(arrastre.u) ? [...seleccion] : [arrastre.u], arrastre.destino);
    setTimeout(() => (arrastre.movido = false), 0);
  });

  function moverPaginas(us, destino) {
    destino = Math.max(0, Math.min(st.paginas.length, destino));
    const mover = st.paginas.filter((p) => us.includes(p.u));
    const antes = st.paginas.slice(0, destino).filter((p) => us.includes(p.u)).length;
    const resto = st.paginas.filter((p) => !us.includes(p.u));
    const nuevo = resto.slice(0, destino - antes).concat(mover, resto.slice(destino - antes));
    if (nuevo.every((p, i) => p === st.paginas[i])) return;
    guardarHistorial();
    st.paginas = nuevo;
    pintar();
  }

  function objetivo() { return seleccion.size ? st.paginas.filter((p) => seleccion.has(p.u)).map((p) => p.u) : st.paginas.map((p) => p.u); }

  function girar(us, grados) {
    guardarHistorial();
    st.paginas.forEach((p) => {
      if (!us.includes(p.u)) return;
      p.giro = (p.giro + grados + 360) % 360;
      // Las marcas de esa hoja giran con ella (el texto sigue derecho).
      st.elementos.forEach((e) => {
        if (e.pu !== p.u) return;
        const { x, y, w, h } = e;
        if (grados === 90) Object.assign(e, { x: 1 - y - h, y: x, w: h, h: w });
        else Object.assign(e, { x: y, y: 1 - x - w, w: h, h: w });
      });
    });
    pintar();
  }

  function duplicar(us) {
    guardarHistorial();
    const nuevas = [];
    st.paginas.forEach((p) => {
      nuevas.push(p);
      if (us.includes(p.u)) {
        const c = Object.assign({}, p, { u: uid() });
        nuevas.push(c);
        st.elementos.filter((e) => e.pu === p.u).forEach((e) => st.elementos.push(Object.assign({}, e, { u: uid(), pu: c.u })));
      }
    });
    st.paginas = nuevas;
    pintar();
  }

  async function eliminar(us) {
    if (us.length >= st.paginas.length) return aviso('El documento debe conservar al menos una página.');
    if (us.length > 1 && window.jzAlerta) {
      const r = await window.jzAlerta({ icon: 'warning', title: '¿Eliminar ' + us.length + ' páginas?', text: 'Puede deshacerlo con Ctrl+Z antes de descargar.', showCancelButton: true, confirmButtonText: 'Eliminar' });
      if (!r.isConfirmed) return;
    }
    guardarHistorial();
    st.paginas = st.paginas.filter((p) => !us.includes(p.u));
    st.elementos = st.elementos.filter((e) => !us.includes(e.pu));
    us.forEach((u) => seleccion.delete(u));
    pintar();
  }

  function botonesSeleccion() {
    $('edDuplicar').disabled = !seleccion.size;
    $('edEliminar').disabled = !seleccion.size;
    $('edSelTodo').querySelector('span') && ($('edSelTodo').querySelector('span').textContent = seleccion.size === st.paginas.length && st.paginas.length ? 'Ninguna' : 'Todas');
    $('edGirarIzq').title = 'Girar a la izquierda (' + (seleccion.size ? seleccion.size + ' seleccionadas' : 'todas') + ')';
    $('edGirarDer').title = 'Girar a la derecha (' + (seleccion.size ? seleccion.size + ' seleccionadas' : 'todas') + ')';
  }

  $('edSelTodo').addEventListener('click', () => { seleccion = seleccion.size === st.paginas.length ? new Set() : new Set(st.paginas.map((p) => p.u)); pintar(); });
  $('edGirarIzq').addEventListener('click', () => girar(objetivo(), -90));
  $('edGirarDer').addEventListener('click', () => girar(objetivo(), 90));
  $('edDuplicar').addEventListener('click', () => duplicar([...seleccion]));
  $('edEliminar').addEventListener('click', () => eliminar([...seleccion]));
  $('edAgregar').addEventListener('change', (e) => { subirPdfs(e.target.files); e.target.value = ''; });

  // ───────── vista de edición ─────────
  function escala() { const p = pagActual(); return anchoHoja() / dims(p).w; }
  function anchoHoja() {
    const p = pagActual(), d = dims(p);
    const mesa = $('vistaEditar');
    const disponible = Math.max(260, mesa.clientWidth - 48);
    const alto = Math.max(320, window.innerHeight - 260);
    const ajustado = Math.min(disponible, 1100, alto * d.w / d.h * 1.6);
    return Math.round(ajustado * zoom);
  }

  function pintarEditor() {
    const p = pagActual();
    if (!p) return;
    // Lado: miniaturas
    const lado = $('edLado');
    if (lado.dataset.firma !== firmaLado()) {
      lado.innerHTML = st.paginas.map((q, i) => '<button type="button" data-i="' + i + '"><img alt="" src="' + esc(q.url) + '" style="transform:rotate(' + q.giro + 'deg)"><span>' + (i + 1) + '</span></button>').join('');
      lado.dataset.firma = firmaLado();
    }
    lado.querySelectorAll('button').forEach((b, i) => b.setAttribute('aria-current', i === actual));
    const sel = lado.querySelector('[aria-current=true]');
    if (sel) sel.scrollIntoView({ block: 'nearest' });
    $('edPagTexto').textContent = 'Página ' + (actual + 1) + ' de ' + st.paginas.length;
    $('edAnterior').disabled = actual === 0;
    $('edSiguiente').disabled = actual === st.paginas.length - 1;
    // Hoja
    const d = dims(p), W = anchoHoja(), H = Math.round(W * d.h / d.w);
    const hoja = $('edHoja'), img = $('edHojaImg');
    hoja.style.width = W + 'px';
    hoja.style.height = H + 'px';
    const iw = p.giro % 180 ? H : W, ih = p.giro % 180 ? W : H;
    img.style.width = iw + 'px';
    img.style.height = ih + 'px';
    img.style.transform = 'translate(-50%,-50%) rotate(' + p.giro + 'deg)';
    const clave = docs[p.doc].id + ':' + p.pagina;
    const quiere = Math.min(2000, Math.ceil(iw * (window.devicePixelRatio || 1) / 200) * 200);
    if (img.dataset.clave !== clave) { img.src = p.url; img.dataset.clave = clave; }
    const c = cache[clave];
    if (c && c.ancho >= quiere * 0.9) { if (img.src !== c.url) img.src = c.url; }
    else if (!c || !c.pidiendo) {
      cache[clave] = Object.assign(c || {}, { pidiendo: true });
      api(url('/archivos/' + docs[p.doc].id + '/pagina/' + p.pagina + '?ancho=' + quiere)).then((r) => {
        cache[clave] = { url: r.url, ancho: quiere };
        const pre = new Image();
        pre.onload = () => { if (img.dataset.clave === clave) img.src = r.url; };
        pre.src = r.url;
      }).catch(() => { cache[clave] = c || null; });
    }
    $('edAjustar').textContent = Math.round(zoom * 100) + '%';
    $('edCapa').classList.toggle('creando', herramienta !== 'mover');
    pintarElementos();
    pintarProps();
  }
  const firmaLado = () => st.paginas.map((q) => q.u + q.giro).join('|');

  $('edLado').addEventListener('click', (e) => { const b = e.target.closest('[data-i]'); if (b) irA(+b.dataset.i); });
  $('edAnterior').addEventListener('click', () => irA(actual - 1));
  $('edSiguiente').addEventListener('click', () => irA(actual + 1));
  function irA(i) { if (i < 0 || i >= st.paginas.length) return; terminarEdicion(); activo = null; actual = i; pintar(); $('vistaEditar').scrollTop = 0; }

  function pintarElementos() {
    const capa = $('edCapa'), p = pagActual(), d = dims(p), W = anchoHoja(), H = Math.round(W * d.h / d.w), k = W / d.w;
    const presentes = new Set();
    st.elementos.filter((e) => e.pu === p.u).forEach((e) => {
      presentes.add(e.u);
      let el = capa.querySelector('[data-u="' + e.u + '"]');
      if (!el) { el = crearNodo(e); capa.appendChild(el); }
      el.style.left = e.x * W + 'px';
      el.style.top = e.y * H + 'px';
      el.style.width = e.w * W + 'px';
      el.style.height = e.h * H + 'px';
      el.classList.toggle('activo', activo === e.u);
      if (e.tipo === 'texto') {
        const ta = el.querySelector('textarea');
        if (document.activeElement !== ta) ta.value = e.texto || '';
        Object.assign(ta.style, { fontFamily: FUENTES[e.fuente] || FUENTES.helv, fontWeight: /negrita/.test(e.fuente) ? '700' : '400', fontSize: e.tamano * k + 'px', color: e.color, textAlign: { centro: 'center', derecha: 'right' }[e.alinear] || 'left' });
        ta.readOnly = editando !== e.u;
        el.style.cursor = editando === e.u ? 'text' : '';
      } else if (e.tipo === 'tapar') {
        el.style.background = e.color || '#ffffff';
        el.style.boxShadow = '0 0 0 1px rgba(0,0,0,.08)';
      } else if (e.tipo === 'resaltar') {
        el.style.background = hexA(e.color || '#ffeb3b', 0.38);
      } else if (e.tipo === 'rect') {
        el.style.border = Math.max(1, (e.grosor || 2) * k) + 'px solid ' + (e.color || '#dc2626');
      }
    });
    capa.querySelectorAll('.pdf-el').forEach((el) => { if (!presentes.has(el.dataset.u)) el.remove(); });
  }

  function hexA(hex, a) { const n = parseInt(hex.replace('#', ''), 16); return 'rgba(' + (n >> 16 & 255) + ',' + (n >> 8 & 255) + ',' + (n & 255) + ',' + a + ')'; }

  function crearNodo(e) {
    const el = document.createElement('div');
    el.className = 'pdf-el';
    el.dataset.u = e.u;
    if (e.tipo === 'texto') el.innerHTML = '<textarea class="pdf-txt" rows="1" spellcheck="true" aria-label="Texto"></textarea>';
    else if (e.tipo === 'imagen' || e.tipo === 'firma') el.innerHTML = '<img alt="" src="' + recursos[e.recurso] + '">';
    el.insertAdjacentHTML('beforeend', '<span class="pdf-tirador" data-tirador></span><button type="button" class="pdf-borrar-el" data-borrar aria-label="Quitar">' + ico('x', 'size-3.5') + '</button>');
    if (e.tipo === 'texto') {
      const ta = el.querySelector('textarea');
      ta.addEventListener('input', () => { const x = buscar(e.u); if (!x) return; x.texto = ta.value; ajustarAlto(x, ta); cambios = true; });
      ta.addEventListener('blur', () => setTimeout(() => { if (editando === e.u && document.activeElement !== ta) terminarEdicion(); }, 0));
      ta.addEventListener('keydown', (ev) => { if (ev.key === 'Escape') { ev.preventDefault(); terminarEdicion(); } });
    }
    return el;
  }

  function ajustarAlto(e, ta) {
    const p = pagActual(), H = anchoHoja() * dims(p).h / dims(p).w;
    ta.style.height = 'auto';
    const alto = (ta.scrollHeight + 2) / H;
    ta.style.height = '';
    if (Math.abs(alto - e.h) > 0.002) { e.h = Math.min(1 - e.y, Math.max(alto, (e.tamano * 1.25 + 4) / dims(p).h)); pintarElementos(); }
  }

  const buscar = (u) => st.elementos.find((e) => e.u === u);

  function terminarEdicion() {
    if (!editando) return;
    const e = buscar(editando);
    editando = null;
    if (e && e.tipo === 'texto' && !(e.texto || '').trim()) { st.elementos = st.elementos.filter((x) => x !== e); activo = null; }
    if (vista === 'editar' && st.paginas.length) { pintarElementos(); pintarProps(); }
    pintar();
  }

  // Interacción en la hoja: crear, mover y cambiar tamaño.
  let gesto = null;
  $('edCapa').addEventListener('pointerdown', function (ev) {
    if (ev.button !== 0) return;
    const capa = this, r = capa.getBoundingClientRect();
    const fx = (ev.clientX - r.left) / r.width, fy = (ev.clientY - r.top) / r.height;
    const nodo = ev.target.closest('.pdf-el');
    if (ev.target.closest('[data-borrar]')) { ev.preventDefault(); return quitarElemento(nodo.dataset.u); }
    if (nodo) {
      const e = buscar(nodo.dataset.u);
      if (editando === e.u && !ev.target.closest('[data-tirador]')) return; // escribiendo: dejar el cursor
      ev.preventDefault();
      if (editando && editando !== e.u) terminarEdicion();
      activo = e.u;
      gesto = { tipo: ev.target.closest('[data-tirador]') ? 'tamano' : 'mover', e, x0: fx, y0: fy, orig: Object.assign({}, e), r, guardado: false, id: ev.pointerId };
      capa.setPointerCapture(ev.pointerId);
      pintarElementos(); pintarProps(); pintar();
      return;
    }
    if (editando) { terminarEdicion(); }
    if (herramienta === 'mover') { activo = null; pintarElementos(); pintar(); return; }
    ev.preventDefault();
    const p = pagActual(), d = dims(p);
    if (herramienta === 'texto') {
      guardarHistorial();
      const tam = +$('pTamano').value || 14;
      const e = { u: uid(), pu: p.u, tipo: 'texto', x: Math.min(fx, 0.9), y: Math.max(0, Math.min(fy - (tam * 0.6) / d.h, 0.95)), w: Math.min(0.45, 1 - fx), h: (tam * 1.25 + 4) / d.h, texto: '', tamano: tam, fuente: $('pFuente').value, color: colorTexto, alinear: $('pAlinear').value };
      e.w = Math.max(e.w, 0.08);
      st.elementos.push(e);
      activo = e.u; editando = e.u;
      pintar();
      const ta = capa.querySelector('[data-u="' + e.u + '"] textarea');
      if (ta) setTimeout(() => ta.focus(), 0);
      return;
    }
    // Recuadros: tapar, resaltar, rect
    guardarHistorial();
    const e = { u: uid(), pu: p.u, tipo: herramienta, x: fx, y: fy, w: 0.001, h: 0.001, color: herramienta === 'tapar' ? '#ffffff' : herramienta === 'resaltar' ? '#ffeb3b' : '#dc2626', grosor: 2 };
    st.elementos.push(e);
    activo = e.u;
    gesto = { tipo: 'dibujar', e, x0: fx, y0: fy, r, guardado: true, id: ev.pointerId };
    capa.setPointerCapture(ev.pointerId);
    pintar();
  });
  $('edCapa').addEventListener('pointermove', function (ev) {
    if (!gesto || ev.pointerId !== gesto.id) return;
    const r = gesto.r, fx = Math.max(0, Math.min(1, (ev.clientX - r.left) / r.width)), fy = Math.max(0, Math.min(1, (ev.clientY - r.top) / r.height));
    const e = gesto.e, o = gesto.orig;
    if (!gesto.guardado && (Math.abs(fx - gesto.x0) > 0.002 || Math.abs(fy - gesto.y0) > 0.002)) { guardarHistorial(); gesto.guardado = true; }
    if (gesto.tipo === 'mover') {
      e.x = Math.max(0, Math.min(1 - e.w, o.x + fx - gesto.x0));
      e.y = Math.max(0, Math.min(1 - e.h, o.y + fy - gesto.y0));
    } else if (gesto.tipo === 'tamano') {
      let w = Math.max(0.02, Math.min(1 - o.x, o.w + fx - gesto.x0));
      let h = Math.max(0.01, Math.min(1 - o.y, o.h + fy - gesto.y0));
      if (e.tipo === 'imagen' || e.tipo === 'firma') { const proporcion = o.h / o.w; h = w * proporcion; if (o.y + h > 1) { h = 1 - o.y; w = h / proporcion; } }
      e.w = w;
      if (e.tipo !== 'texto') e.h = h;
    } else {
      e.x = Math.min(fx, gesto.x0); e.y = Math.min(fy, gesto.y0);
      e.w = Math.abs(fx - gesto.x0); e.h = Math.abs(fy - gesto.y0);
    }
    pintarElementos();
    if (e.tipo === 'texto' && gesto.tipo === 'tamano') { const ta = $('edCapa').querySelector('[data-u="' + e.u + '"] textarea'); if (ta) ajustarAlto(e, ta); }
  });
  function soltar(ev) {
    if (!gesto || ev.pointerId !== gesto.id) return;
    const e = gesto.e;
    if (gesto.tipo === 'dibujar' && (e.w < 0.01 || e.h < 0.006)) { // clic sin arrastrar: tamaño estándar
      e.w = e.tipo === 'resaltar' ? 0.3 : 0.25; e.h = e.tipo === 'resaltar' ? 0.025 : 0.05;
      e.x = Math.min(e.x, 1 - e.w); e.y = Math.min(e.y, 1 - e.h);
    }
    gesto = null;
    pintar();
  }
  $('edCapa').addEventListener('pointerup', soltar);
  $('edCapa').addEventListener('pointercancel', soltar);
  $('edCapa').addEventListener('dblclick', function (ev) {
    const nodo = ev.target.closest('.pdf-el');
    if (!nodo) return;
    const e = buscar(nodo.dataset.u);
    if (e.tipo !== 'texto') return;
    activo = e.u; editando = e.u;
    pintarElementos();
    const ta = nodo.querySelector('textarea');
    ta.readOnly = false; ta.focus();
    ta.setSelectionRange(ta.value.length, ta.value.length);
  });

  function quitarElemento(u) {
    guardarHistorial();
    st.elementos = st.elementos.filter((e) => e.u !== u);
    if (activo === u) activo = null;
    if (editando === u) editando = null;
    pintar();
  }

  // ───────── herramientas y propiedades ─────────
  function elegirHerramienta(h) {
    herramienta = h;
    raiz.querySelectorAll('[data-herr]').forEach((b) => b.setAttribute('aria-pressed', b.dataset.herr === h));
    const ayudas = { mover: 'Toque un elemento para moverlo; arrastre la esquina para cambiar el tamaño. Doble clic en un texto para cambiarlo.', texto: 'Toque donde quiere escribir.', tapar: 'Arrastre sobre lo que quiere borrar: queda tapado con blanco.', resaltar: 'Arrastre sobre el texto que quiere resaltar.', rect: 'Arrastre para dibujar un recuadro.' };
    $('edAyuda').textContent = ayudas[h] || '';
    if (st.paginas.length && vista === 'editar') { $('edCapa').classList.toggle('creando', h !== 'mover'); pintarProps(); pintar(); }
  }
  raiz.querySelectorAll('[data-herr]').forEach((b) => b.addEventListener('click', () => elegirHerramienta(b.dataset.herr)));

  function mostrarProps() { return vista === 'editar'; }
  function pintarProps() {
    const e = activo && buscar(activo);
    const tipo = e ? e.tipo : herramienta === 'texto' ? 'texto' : null;
    $('edProps').classList.toggle('hidden', vista !== 'editar' || !st.paginas.length);
    $('edPropsVacio').classList.toggle('hidden', !!tipo);
    $('edPropsTitulo').classList.toggle('hidden', !tipo);
    if (!tipo) { $('edProps').querySelectorAll('[data-p],#pBorrar').forEach((c) => c.classList.add('hidden')); return; }
    $('edPropsTitulo').textContent = { texto: 'Texto', firma: 'Firma', imagen: 'Imagen', tapar: 'Tapar', resaltar: 'Resaltado', rect: 'Recuadro' }[tipo];
    $('edProps').querySelectorAll('[data-p]').forEach((c) => {
      const p = c.dataset.p;
      const ver = p === 'texto' ? tipo === 'texto' : p === 'color' ? ['texto', 'tapar', 'resaltar', 'rect'].includes(tipo) : p === 'imagen' ? ['firma', 'imagen'].includes(tipo) : true;
      c.classList.toggle('hidden', !ver);
    });
    $('pBorrar').classList.toggle('hidden', !e);
    if (e) {
      if (e.tipo === 'texto') { $('pFuente').value = e.fuente; $('pTamano').value = Math.round(e.tamano); $('pAlinear').value = e.alinear || 'izquierda'; }
      if (e.color) $('pColor').value = e.color;
    } else if (tipo === 'texto') {
      $('pColor').value = colorTexto;
    }
  }
  function cambiarProp(clave, valor) {
    const e = activo && buscar(activo);
    if (!e) return;
    guardarHistorial();
    e[clave] = valor;
    pintarElementos();
    if (e.tipo === 'texto') { const ta = $('edCapa').querySelector('[data-u="' + e.u + '"] textarea'); if (ta) ajustarAlto(e, ta); }
  }
  $('pFuente').addEventListener('change', (ev) => cambiarProp('fuente', ev.target.value));
  $('pTamano').addEventListener('change', (ev) => cambiarProp('tamano', Math.max(4, Math.min(120, +ev.target.value || 14))));
  $('pAlinear').addEventListener('change', (ev) => cambiarProp('alinear', ev.target.value));
  $('pColor').addEventListener('change', function (ev) {
    const e = activo && buscar(activo);
    if (!e || e.tipo === 'texto') colorTexto = ev.target.value;
    cambiarProp('color', ev.target.value);
  });
  $('pBorrar').addEventListener('click', () => activo && quitarElemento(activo));
  $('pTodas').addEventListener('click', function () {
    const e = activo && buscar(activo);
    if (!e) return;
    guardarHistorial();
    let n = 0;
    st.paginas.forEach((p) => { if (p.u !== e.pu) { st.elementos.push(Object.assign({}, e, { u: uid(), pu: p.u })); n++; } });
    pintar();
    aviso('Se copió en ' + n + (n === 1 ? ' página más.' : ' páginas más.'), 'success');
  });

  // Imagen o logo
  $('edImagen').addEventListener('change', async function (ev) {
    const f = ev.target.files[0];
    ev.target.value = '';
    if (!f) return;
    try { colocarImagen(await leerImagen(f), 'imagen', false); } catch (e) { aviso(e.message); }
  });

  function leerImagen(f, maximo) {
    return new Promise(function (ok, mal) {
      if (!/^image\/(png|jpeg|webp)$/.test(f.type)) return mal(new Error('Use una imagen PNG, JPG o WEBP.'));
      if (f.size > 15 * 1048576) return mal(new Error('La imagen pesa demasiado (máximo 15 MB).'));
      const img = new Image();
      img.onload = function () {
        const max = maximo || 1800, k = Math.min(1, max / Math.max(img.width, img.height));
        const c = document.createElement('canvas');
        c.width = Math.round(img.width * k); c.height = Math.round(img.height * k);
        c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
        URL.revokeObjectURL(img.src);
        const png = c.toDataURL('image/png');
        const datos = png.length > 3500000 || f.type === 'image/jpeg' ? c.toDataURL('image/jpeg', 0.9) : png;
        ok({ datos, w: c.width, h: c.height });
      };
      img.onerror = () => mal(new Error('No se pudo leer la imagen.'));
      img.src = URL.createObjectURL(f);
    });
  }

  function colocarImagen(info, tipo, todas) {
    const clave = 'r' + uid();
    recursos[clave] = info.datos;
    guardarHistorial();
    const p = pagActual(), d = dims(p);
    const w = tipo === 'firma' ? 0.32 : 0.35, h = Math.min(0.5, w * d.w * info.h / info.w / d.h);
    const base = { tipo, recurso: clave, w, h, x: tipo === 'firma' ? 0.58 : (1 - w) / 2, y: tipo === 'firma' ? Math.max(0, 0.86 - h) : (1 - h) / 2 };
    const destinos = todas ? st.paginas : [p];
    let primero = null;
    destinos.forEach((q) => { const e = Object.assign({ u: uid(), pu: q.u }, base); st.elementos.push(e); if (q === p) primero = e; });
    activo = primero.u;
    elegirHerramienta('mover');
    pintar();
  }

  // ───────── firma ─────────
  const modalFirma = $('modalFirma'), lienzo = $('firmaLienzo');
  let fTab = 'dibujar', tinta = '#0b1f4d', trazos = [], subida = null, estiloFirma = 0;
  const ESTILOS = ['"Brush Script MT","Segoe Script","Lucida Handwriting",cursive', '"Segoe Script","Lucida Handwriting","Apple Chancery",cursive', 'Georgia,"Times New Roman",serif'];
  function abrirFirma() {
    if (!st.paginas.length) return;
    modalFirma.classList.remove('hidden');
    tabFirma(fTab);
    setTimeout(prepararLienzo, 30);
  }
  function cerrarModal(m) { m.classList.add('hidden'); }
  raiz.ownerDocument.querySelectorAll('.pdf-modal').forEach((m) => {
    m.addEventListener('click', (ev) => { if (ev.target === m || ev.target.closest('[data-cerrar]')) cerrarModal(m); });
  });
  function tabFirma(t) {
    fTab = t;
    modalFirma.querySelectorAll('[data-ftab]').forEach((b) => b.setAttribute('aria-selected', b.dataset.ftab === t));
    modalFirma.querySelectorAll('[data-fpanel]').forEach((p) => p.classList.toggle('hidden', p.dataset.fpanel !== t));
    if (t === 'escribir') { pintarEstilos(); setTimeout(() => $('firmaTexto').focus(), 0); }
    if (t === 'dibujar') setTimeout(prepararLienzo, 0);
  }
  modalFirma.querySelectorAll('[data-ftab]').forEach((b) => b.addEventListener('click', () => tabFirma(b.dataset.ftab)));
  modalFirma.querySelectorAll('[data-fcolor]').forEach((b) => b.addEventListener('click', () => {
    tinta = b.dataset.fcolor;
    modalFirma.querySelectorAll('[data-fcolor]').forEach((x) => x.setAttribute('aria-pressed', x === b));
    redibujar(); pintarEstilos();
  }));
  function prepararLienzo() {
    const r = lienzo.getBoundingClientRect(), dpr = window.devicePixelRatio || 1;
    if (!r.width) return;
    lienzo.width = Math.round(r.width * dpr); lienzo.height = Math.round(r.height * dpr);
    redibujar();
  }
  function redibujar() {
    const c = lienzo.getContext('2d'), dpr = window.devicePixelRatio || 1;
    c.setTransform(dpr, 0, 0, dpr, 0, 0);
    c.clearRect(0, 0, lienzo.width, lienzo.height);
    c.strokeStyle = tinta; c.lineCap = 'round'; c.lineJoin = 'round';
    trazos.forEach((t) => {
      for (let i = 1; i < t.length; i++) {
        const a = t[i - 1], b = t[i];
        c.lineWidth = Math.max(1.2, 3.2 - Math.min(2, Math.hypot(b.x - a.x, b.y - a.y) / 8)); // trazo más fino si va rápido
        c.beginPath(); c.moveTo(a.x, a.y); c.lineTo(b.x, b.y); c.stroke();
      }
      if (t.length === 1) { c.beginPath(); c.arc(t[0].x, t[0].y, 1.6, 0, Math.PI * 2); c.fillStyle = tinta; c.fill(); }
    });
    if (!trazos.length) { c.fillStyle = '#9ca3af'; c.font = '14px system-ui, sans-serif'; c.textAlign = 'center'; c.fillText('Firme aquí con el dedo o el mouse', lienzo.width / dpr / 2, lienzo.height / dpr / 2); }
  }
  let dibujando = false;
  lienzo.addEventListener('pointerdown', (e) => { dibujando = true; lienzo.setPointerCapture(e.pointerId); const r = lienzo.getBoundingClientRect(); trazos.push([{ x: e.clientX - r.left, y: e.clientY - r.top }]); redibujar(); });
  lienzo.addEventListener('pointermove', (e) => { if (!dibujando) return; const r = lienzo.getBoundingClientRect(); trazos[trazos.length - 1].push({ x: e.clientX - r.left, y: e.clientY - r.top }); redibujar(); });
  ['pointerup', 'pointercancel'].forEach((t) => lienzo.addEventListener(t, () => (dibujando = false)));
  $('firmaLimpiar').addEventListener('click', () => { trazos = []; redibujar(); });

  function pintarEstilos() {
    const t = $('firmaTexto').value.trim() || 'Su nombre';
    $('firmaEstilos').innerHTML = ESTILOS.map((f, i) => '<button type="button" class="pdf-firma-tipo' + (i === estiloFirma ? ' ring-2 ring-azul-800' : '') + '" data-estilo="' + i + '" style="font-family:' + esc(f) + ';color:' + tinta + (i === 2 ? ';font-style:italic' : '') + '" aria-pressed="' + (i === estiloFirma) + '">' + esc(t) + '</button>').join('');
  }
  $('firmaTexto').addEventListener('input', pintarEstilos);
  $('firmaEstilos').addEventListener('click', (e) => { const b = e.target.closest('[data-estilo]'); if (b) { estiloFirma = +b.dataset.estilo; pintarEstilos(); } });
  $('firmaArchivo').addEventListener('change', async function (ev) {
    const f = ev.target.files[0];
    if (!f) return;
    try { subida = await leerImagen(f, 1200); $('firmaVista').src = subida.datos; $('firmaVista').classList.remove('hidden'); } catch (e) { aviso(e.message); }
  });

  function recortar(c) { // quita el espacio vacío alrededor de la firma
    const x = c.getContext('2d'), d = x.getImageData(0, 0, c.width, c.height).data;
    let a = c.width, b = c.height, z = 0, w = 0;
    for (let y = 0; y < c.height; y++) for (let i = 0; i < c.width; i++) if (d[(y * c.width + i) * 4 + 3] > 10) { a = Math.min(a, i); b = Math.min(b, y); z = Math.max(z, i); w = Math.max(w, y); }
    if (z <= a || w <= b) return null;
    const m = 6, s = document.createElement('canvas');
    s.width = z - a + m * 2; s.height = w - b + m * 2;
    s.getContext('2d').drawImage(c, a - m, b - m, s.width, s.height, 0, 0, s.width, s.height);
    return { datos: s.toDataURL('image/png'), w: s.width, h: s.height };
  }

  $('firmaUsar').addEventListener('click', function () {
    let info = null;
    if (fTab === 'dibujar') {
      if (!trazos.length) return aviso('Dibuje su firma primero.');
      const t = trazos; trazos = []; // dibujar sin el texto de ayuda
      const c = document.createElement('canvas'), dpr = window.devicePixelRatio || 1;
      c.width = lienzo.width; c.height = lienzo.height;
      const x = c.getContext('2d'); x.setTransform(dpr, 0, 0, dpr, 0, 0); x.strokeStyle = tinta; x.lineCap = 'round'; x.lineJoin = 'round';
      t.forEach((tr) => { for (let i = 1; i < tr.length; i++) { const a = tr[i - 1], b = tr[i]; x.lineWidth = Math.max(1.2, 3.2 - Math.min(2, Math.hypot(b.x - a.x, b.y - a.y) / 8)); x.beginPath(); x.moveTo(a.x, a.y); x.lineTo(b.x, b.y); x.stroke(); } });
      trazos = t;
      info = recortar(c);
    } else if (fTab === 'escribir') {
      const t = $('firmaTexto').value.trim();
      if (!t) return aviso('Escriba su nombre.');
      const c = document.createElement('canvas'); c.width = 1400; c.height = 360;
      const x = c.getContext('2d'); x.fillStyle = tinta; x.textBaseline = 'middle';
      x.font = (estiloFirma === 2 ? 'italic ' : '') + '150px ' + ESTILOS[estiloFirma];
      const ancho = x.measureText(t).width;
      if (ancho > c.width - 40) x.font = (estiloFirma === 2 ? 'italic ' : '') + Math.floor(150 * (c.width - 40) / ancho) + 'px ' + ESTILOS[estiloFirma];
      x.fillText(t, 20, c.height / 2);
      info = recortar(c);
    } else {
      if (!subida) return aviso('Suba la imagen de su firma.');
      info = subida;
    }
    if (!info) return aviso('La firma está vacía.');
    cerrarModal(modalFirma);
    colocarImagen(info, 'firma', $('firmaTodas').checked);
  });
  $('edFirma').addEventListener('click', abrirFirma);

  // ───────── zoom, pestañas, teclado ─────────
  $('edAcercar').addEventListener('click', () => { zoom = Math.min(3, zoom * 1.25); pintar(); });
  $('edAlejar').addEventListener('click', () => { zoom = Math.max(0.4, zoom / 1.25); pintar(); });
  $('edAjustar').addEventListener('click', () => { zoom = 1; pintar(); });
  function cambiarVista(v) { terminarEdicion(); vista = v; activo = null; pintar(); }
  $('tabPaginas').addEventListener('click', () => cambiarVista('paginas'));
  $('tabEditar').addEventListener('click', () => { if (seleccion.size === 1) actual = st.paginas.findIndex((p) => seleccion.has(p.u)); cambiarVista('editar'); });
  $('edDeshacer').addEventListener('click', deshacer);
  $('edRehacer').addEventListener('click', rehacerUno);
  let redimension;
  window.addEventListener('resize', () => { clearTimeout(redimension); redimension = setTimeout(() => st.paginas.length && pintar(), 120); });

  document.addEventListener('keydown', function (e) {
    const escribiendo = /input|textarea|select/i.test(e.target.tagName) && !e.target.readOnly;
    if ((e.ctrlKey || e.metaKey) && !escribiendo) {
      if (e.key.toLowerCase() === 'z' && !e.shiftKey) { e.preventDefault(); return deshacer(); }
      if (e.key.toLowerCase() === 'y' || (e.key.toLowerCase() === 'z' && e.shiftKey)) { e.preventDefault(); return rehacerUno(); }
    }
    if (escribiendo || !st.paginas.length || !modalFirma.classList.contains('hidden')) return;
    if (vista === 'editar') {
      const el = activo && buscar(activo);
      if ((e.key === 'Delete' || e.key === 'Backspace') && el) { e.preventDefault(); return quitarElemento(el.u); }
      if (e.key === 'Escape') { activo = null; elegirHerramienta('mover'); return; }
      if (el && e.key.startsWith('Arrow')) {
        e.preventDefault();
        const paso = e.shiftKey ? 0.02 : 0.002;
        if (!e.repeat) guardarHistorial();
        if (e.key === 'ArrowLeft') el.x = Math.max(0, el.x - paso);
        if (e.key === 'ArrowRight') el.x = Math.min(1 - el.w, el.x + paso);
        if (e.key === 'ArrowUp') el.y = Math.max(0, el.y - paso);
        if (e.key === 'ArrowDown') el.y = Math.min(1 - el.h, el.y + paso);
        return pintarElementos();
      }
      if (e.key === 'PageDown') return irA(actual + 1);
      if (e.key === 'PageUp') return irA(actual - 1);
      if (e.key.toLowerCase() === 't') return elegirHerramienta('texto');
      if (e.key.toLowerCase() === 'v') return elegirHerramienta('mover');
    } else {
      if ((e.key === 'Delete' || e.key === 'Backspace') && seleccion.size) { e.preventDefault(); return eliminar([...seleccion]); }
      if (e.key === 'Escape') { seleccion.clear(); pintar(); }
      if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'a') { e.preventDefault(); seleccion = new Set(st.paginas.map((p) => p.u)); pintar(); }
    }
  });

  // ───────── guardar ─────────
  $('edGuardar').addEventListener('click', async function () {
    terminarEdicion();
    const boton = this;
    boton.disabled = true;
    $('edGuardando').classList.replace('hidden', 'inline-flex');
    try {
      const indice = {};
      st.paginas.forEach((p, i) => (indice[p.u] = i));
      const usados = new Set();
      const elementos = st.elementos.filter((e) => indice[e.pu] !== undefined && !(e.tipo === 'texto' && !(e.texto || '').trim())).map((e) => {
        const out = { pagina: indice[e.pu], tipo: e.tipo, x: e.x, y: e.y, w: e.w, h: e.h };
        if (e.tipo === 'texto') Object.assign(out, { texto: e.texto, tamano: e.tamano, fuente: e.fuente, color: e.color, alinear: e.alinear });
        if (e.recurso) { out.recurso = e.recurso; usados.add(e.recurso); }
        if (['tapar', 'resaltar', 'rect'].includes(e.tipo)) Object.assign(out, { color: e.color, grosor: e.grosor });
        return out;
      });
      const rec = {};
      usados.forEach((k) => (rec[k] = recursos[k]));
      const r = await api(url('/procesar'), {
        method: 'POST',
        json: {
          herramienta: 'editor', nombre: $('edNombre').value.trim(),
          archivos: docs.map((d) => d.id),
          paginas: st.paginas.map((p) => ({ archivo: p.doc, pagina: p.pagina, giro: p.giro })),
          elementos, recursos: rec,
        },
      });
      const a = r.archivos[0];
      $('listoNombre').textContent = a.nombre + ' · ' + peso(a.tamano) + (r.paginas ? ' · ' + r.paginas + (r.paginas === 1 ? ' página' : ' páginas') : '');
      $('listoDescargar').href = a.url;
      ultimo = { trabajo, corrida: a.corrida, archivo: a.nombre };
      $('listoVer').href = a.ver;
      $('modalListo').classList.remove('hidden');
      $('listoDescargar').focus();
      cambios = false;
    } catch (e) {
      aviso(e.message);
    } finally {
      boton.disabled = !st.paginas.length;
      $('edGuardando').classList.replace('inline-flex', 'hidden');
    }
  });

  // ───────── entrada inicial ─────────
  const zona = $('edZona');
  $('edEntrada').addEventListener('change', (e) => { subirPdfs(e.target.files); e.target.value = ''; });
  ['dragenter', 'dragover'].forEach((t) => raiz.addEventListener(t, (e) => { if (e.dataTransfer && Array.from(e.dataTransfer.types).includes('Files')) { e.preventDefault(); zona.classList.add('arrastrando'); } }));
  ['dragleave', 'drop'].forEach((t) => raiz.addEventListener(t, () => zona.classList.remove('arrastrando')));
  raiz.addEventListener('drop', (e) => { if (e.dataTransfer && e.dataTransfer.files.length) { e.preventDefault(); subirPdfs(e.dataTransfer.files); } });
  window.addEventListener('beforeunload', (e) => { if (cambios && st.paginas.length) { e.preventDefault(); e.returnValue = ''; } });

  vista = cfg.modo === 'paginas' ? 'paginas' : 'editar';
  elegirHerramienta('mover');
  if (trabajo) cargarTrabajo(); else pintar();
})();
