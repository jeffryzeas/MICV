/* Mi CV — Herramientas PDF: pantalla de cada herramienta (subir, ordenar, procesar, descargar). */
(function () {
  'use strict';
  const app = document.getElementById('pdfApp');
  if (!app || !window.JzPdf) return;
  const { ico, esc, peso, api, subir, extension } = window.JzPdf;

  const cfg = {
    herramienta: app.dataset.herramienta,
    acepta: app.dataset.acepta.split(','),
    familia: app.dataset.familia,
    multiple: app.dataset.multiple === '1',
    minimo: parseInt(app.dataset.minimo, 10) || 1,
    maxMb: parseInt(app.dataset.maxMb, 10) || 25,
    crear: app.dataset.crear,
    base: app.dataset.base,
  };
  const $ = (id) => document.getElementById(id);
  const zona = $('pdfZona'), entrada = $('pdfEntrada'), lista = $('pdfLista'), boton = $('pdfProcesar');
  const caja = { error: $('pdfError'), trabajando: $('pdfTrabajando'), estado: $('pdfEstado'), porcentaje: $('pdfPorcentaje'), resultado: $('pdfResultado') };

  let trabajo = null, creando = null, ocupado = false;
  const archivos = []; // {clave, archivo(File), id, nombre, tamano, paginas, estado: subiendo|listo|error, el}

  // ───────── trabajo ─────────
  function asegurarTrabajo() {
    if (trabajo) return Promise.resolve(trabajo);
    if (!creando) creando = api(cfg.crear, { method: 'POST' }).then((r) => (trabajo = r.trabajo)).finally(() => (creando = null));
    return creando;
  }
  const url = (resto) => cfg.base + '/' + trabajo + resto;

  // ───────── agregar archivos ─────────
  function agregar(lista_) {
    ocultarError();
    let nuevos = Array.from(lista_ || []);
    if (!nuevos.length) return;
    if (!cfg.multiple) {
      nuevos = nuevos.slice(0, 1);
      archivos.slice().forEach(quitar);
    }
    nuevos.forEach(function (f) {
      const ext = extension(f.name) || (f.type === 'image/png' ? 'png' : '');
      if (!cfg.acepta.includes(ext)) return mostrarError('«' + f.name + '» no es un tipo de archivo compatible con esta herramienta.');
      if (f.size > cfg.maxMb * 1048576) return mostrarError('«' + f.name + '» pesa ' + peso(f.size) + '; el máximo es ' + cfg.maxMb + ' MB.');
      const item = { clave: Math.random().toString(36).slice(2), archivo: f, nombre: f.name || 'captura.png', tamano: f.size, estado: 'subiendo', progreso: 0 };
      archivos.push(item);
      item.el = tarjeta(item);
      lista.appendChild(item.el);
      enviar(item);
    });
    pintarEstado();
  }

  async function enviar(item) {
    try {
      await asegurarTrabajo();
      const r = await subir(url('/archivos'), item.archivo, cfg.familia === 'pdf' ? { vista: 'primera' } : {}, function (p) {
        item.progreso = p;
        const barra = item.el.querySelector('.pdf-cargando i');
        if (barra) barra.style.width = Math.round(p * 100) + '%';
      });
      if (!archivos.includes(item)) { // la quitaron mientras subía
        api(url('/archivos/' + r.archivo.id), { method: 'DELETE' }).catch(() => {});
        return;
      }
      Object.assign(item, { id: r.archivo.id, estado: 'listo', paginas: r.archivo.paginas });
    } catch (e) {
      item.estado = 'error';
      item.error = e.message;
    }
    actualizarTarjeta(item);
    pintarEstado();
  }

  // ───────── tarjetas ─────────
  function iconoArchivo(item) {
    const ext = extension(item.nombre);
    const nombre = ext === 'pdf' ? 'file-text' : /xls|ods/.test(ext) ? 'file-spreadsheet' : /ppt|odp/.test(ext) ? 'presentation' : cfg.familia === 'imagen' ? 'image' : 'file-type';
    return '<span class="flex flex-col items-center gap-2 text-gray-400">' + ico(nombre, 'size-12') + '<b class="rounded bg-white px-2 py-0.5 text-xs uppercase text-gray-600 shadow-sm">' + esc(ext || 'archivo') + '</b></span>';
  }

  function tarjeta(item) {
    const el = document.createElement('div');
    el.className = 'pdf-archivo';
    el.dataset.clave = item.clave;
    const vista = cfg.familia === 'imagen' ? '<img alt="" src="' + URL.createObjectURL(item.archivo) + '">' : iconoArchivo(item);
    el.innerHTML =
      '<div class="pdf-miniatura">' + vista + '</div>' +
      (cfg.multiple ? '<span class="pdf-orden"></span>' : '') +
      '<button type="button" class="pdf-quitar" aria-label="Quitar ' + esc(item.nombre) + '" title="Quitar">' + ico('x') + '</button>' +
      '<div class="pdf-pie"><div class="min-w-0 flex-1"><b title="' + esc(item.nombre) + '">' + esc(item.nombre) + '</b><small class="pdf-detalle">' + peso(item.tamano) + ' · subiendo…</small></div>' +
      (cfg.multiple ? '<span class="flex shrink-0 gap-0.5"><button type="button" class="pdf-mover rounded p-1 text-gray-400 hover:bg-gray-100 hover:text-azul-800" data-dir="-1" aria-label="Mover antes">' + ico('arrow-left') + '</button><button type="button" class="pdf-mover rounded p-1 text-gray-400 hover:bg-gray-100 hover:text-azul-800" data-dir="1" aria-label="Mover después">' + ico('arrow-right') + '</button></span>' : '') +
      '</div><div class="pdf-cargando"><i style="width:2%"></i></div>';
    el.querySelector('.pdf-quitar').addEventListener('click', () => quitar(item));
    el.querySelectorAll('.pdf-mover').forEach((b) => b.addEventListener('click', () => mover(item, parseInt(b.dataset.dir, 10))));
    if (cfg.multiple) arrastrable(el);
    return el;
  }

  function actualizarTarjeta(item) {
    const el = item.el;
    const det = el.querySelector('.pdf-detalle');
    const carga = el.querySelector('.pdf-cargando');
    if (carga) carga.remove();
    if (item.estado === 'error') {
      el.classList.add('ring-2', 'ring-red-500');
      det.innerHTML = '<span class="text-red-700 dark:text-red-300">' + esc(item.error) + '</span>';
      return;
    }
    const pags = item.paginas && item.paginas.total;
    det.textContent = peso(item.tamano) + (pags ? ' · ' + pags + (pags === 1 ? ' página' : ' páginas') : '') + (item.paginas && item.paginas.protegido ? ' · con contraseña' : '');
    if (item.paginas && item.paginas.protegido) el.querySelector('.pdf-miniatura').innerHTML = '<span class="flex flex-col items-center gap-2 text-amber-600">' + ico('lock', 'size-12') + '<b class="text-xs">Protegido</b></span>';
    const primera = item.paginas && item.paginas.lista && item.paginas.lista[0];
    if (primera) el.querySelector('.pdf-miniatura').innerHTML = '<img alt="Primera página de ' + esc(item.nombre) + '" src="' + esc(primera.url) + '">';
  }

  function quitar(item) {
    const i = archivos.indexOf(item);
    if (i < 0) return;
    archivos.splice(i, 1);
    item.el.remove();
    const img = item.el.querySelector('img[src^="blob:"]');
    if (img) URL.revokeObjectURL(img.src);
    if (item.id && trabajo) api(url('/archivos/' + item.id), { method: 'DELETE' }).catch(() => {});
    pintarEstado();
  }

  function mover(item, dir) {
    const i = archivos.indexOf(item), j = i + dir;
    if (j < 0 || j >= archivos.length) return;
    archivos.splice(i, 1);
    archivos.splice(j, 0, item);
    reordenarDom();
  }

  function reordenarDom() {
    archivos.forEach((a) => lista.appendChild(a.el));
    pintarEstado();
  }

  // Arrastrar para ordenar (escritorio). En celular se usan las flechas.
  let arrastrado = null;
  function arrastrable(el) {
    el.draggable = true;
    el.addEventListener('dragstart', (e) => { arrastrado = el; el.classList.add('opacity-50'); e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', el.dataset.clave); });
    el.addEventListener('dragend', () => { el.classList.remove('opacity-50'); lista.querySelectorAll('.soltar').forEach((x) => x.classList.remove('soltar')); arrastrado = null; });
    el.addEventListener('dragover', (e) => { if (!arrastrado || arrastrado === el) return; e.preventDefault(); el.classList.add('soltar'); });
    el.addEventListener('dragleave', () => el.classList.remove('soltar'));
    el.addEventListener('drop', (e) => {
      if (!arrastrado || arrastrado === el) return;
      e.preventDefault(); e.stopPropagation();
      el.classList.remove('soltar');
      const de = archivos.findIndex((a) => a.el === arrastrado), a = archivos.findIndex((x) => x.el === el);
      const [item] = archivos.splice(de, 1);
      archivos.splice(a, 0, item);
      reordenarDom();
    });
  }

  // ───────── estado general ─────────
  function pintarEstado() {
    archivos.forEach((a, i) => { const o = a.el.querySelector('.pdf-orden'); if (o) o.textContent = i + 1; });
    const listos = archivos.filter((a) => a.estado === 'listo').length;
    const subiendo = archivos.some((a) => a.estado === 'subiendo');
    boton.disabled = ocupado || subiendo || listos < cfg.minimo;
    $('pdfAyudaOrden').classList.toggle('hidden', !(cfg.multiple && archivos.length > 1));
    $('pdfAyudaOrden').classList.toggle('flex', cfg.multiple && archivos.length > 1);
    boton.title = subiendo ? 'Espere a que terminen de subir los archivos' : listos < cfg.minimo ? 'Suba ' + (cfg.minimo > 1 ? 'al menos ' + cfg.minimo + ' archivos' : 'un archivo') : '';
    zona.classList.toggle('min-h-[220px]', archivos.length === 0);
    zona.classList.toggle('min-h-[120px]', archivos.length > 0);
  }

  function mostrarError(t) { caja.error.textContent = t; caja.error.classList.remove('hidden'); }
  function ocultarError() { caja.error.classList.add('hidden'); }

  function opciones() {
    const form = $('pdfOpciones'), o = {};
    form.querySelectorAll('input[name],select[name],textarea[name]').forEach(function (c) {
      if (c.type === 'radio') { if (c.checked) o[c.name] = c.value; return; }
      if (c.type === 'checkbox') { o[c.name] = c.checked; return; }
      o[c.name] = c.value;
    });
    return o;
  }

  function validarOpciones() {
    const form = $('pdfOpciones');
    const rep = form.querySelector('[data-repetir]');
    if (rep) {
      const otra = form.querySelector('[name="' + rep.dataset.repetir + '"]');
      rep.setCustomValidity(otra && otra.value !== rep.value ? 'Las contraseñas no coinciden.' : '');
    }
    if (!form.checkValidity()) { form.reportValidity(); return false; }
    return true;
  }

  // ───────── procesar ─────────
  boton.addEventListener('click', async function () {
    ocultarError();
    if (!validarOpciones()) return;
    ocupado = true; pintarEstado();
    caja.resultado.classList.add('hidden');
    caja.trabajando.classList.remove('hidden');
    caja.estado.textContent = cfg.herramienta === 'word-a-pdf' || cfg.herramienta === 'pdf-a-word' ? 'Convirtiendo… puede tardar unos segundos' : 'Procesando…';
    try {
      const r = await api(url('/procesar'), { method: 'POST', json: { herramienta: cfg.herramienta, archivos: archivos.filter((a) => a.estado === 'listo').map((a) => a.id), opciones: opciones() } });
      mostrarResultado(r);
    } catch (e) {
      mostrarError(e.message);
    } finally {
      ocupado = false;
      caja.trabajando.classList.add('hidden');
      pintarEstado();
    }
  });

  function mostrarResultado(r) {
    const a = r.archivos || [];
    if (!a.length) return mostrarError('El proceso terminó sin archivos de resultado.');
    let extra = '';
    if (r.antes && r.despues) {
      const ahorro = Math.max(0, Math.round((1 - r.despues / r.antes) * 100));
      extra = ahorro > 0
        ? '<p class="mt-2 text-sm text-gray-600 dark:text-gray-300">De <b>' + peso(r.antes) + '</b> a <b>' + peso(r.despues) + '</b> · <span class="font-bold text-emerald-700 dark:text-emerald-300">' + ahorro + '% menos</span></p>'
        : '<p class="mt-2 text-sm text-gray-600 dark:text-gray-300">Este PDF ya estaba optimizado: no se pudo reducir más.</p>';
    } else if (r.partes) {
      extra = '<p class="mt-2 text-sm text-gray-600 dark:text-gray-300">' + r.partes + ' archivos dentro de un ZIP.</p>';
    } else if (r.paginas) {
      extra = '<p class="mt-2 text-sm text-gray-600 dark:text-gray-300">' + r.paginas + (r.paginas === 1 ? ' página' : ' páginas') + '.</p>';
    }
    const principal = a[0];
    const zip = /\.zip$/i.test(principal.nombre);
    caja.resultado.innerHTML =
      '<span class="pdf-ok">' + ico('circle-check', 'size-8') + '</span>' +
      '<h2 class="mt-3 text-lg font-bold text-azul-950 dark:text-gray-100">¡Listo!</h2>' +
      '<p class="mt-1 break-all text-sm text-gray-500">' + ico(zip ? 'file-archive' : 'file-text', 'inline size-4 align-[-2px]') + ' ' + esc(principal.nombre) + ' · ' + peso(principal.tamano) + '</p>' + extra +
      '<a class="btn btn-pri mt-4 w-full text-base" href="' + esc(principal.url) + '" download>' + ico('download') + 'Descargar</a>' +
      '<div class="mt-2 grid grid-cols-2 gap-2">' +
      (principal.pdf ? '<a class="btn btn-sec" href="' + esc(principal.ver) + '" target="_blank" rel="noopener">' + ico('eye') + 'Ver</a>' : '') +
      (principal.editar ? '<button type="button" class="btn btn-sec" id="pdfAlEditor">' + ico('file-pen-line') + 'Editar</button>' : '') +
      '</div>' +
      '<button type="button" class="mt-3 inline-flex items-center gap-1.5 text-sm font-semibold text-azul-800 hover:underline dark:text-blue-200" id="pdfOtro">' + ico('refresh-cw') + 'Procesar otro archivo</button>';
    caja.resultado.classList.remove('hidden');
    caja.resultado.focus({ preventScroll: true });
    caja.resultado.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    const ed = $('pdfAlEditor');
    if (ed) ed.addEventListener('click', async function () {
      ed.disabled = true;
      try { const s = await api(principal.editar, { method: 'POST' }); window.location.href = s.url; } catch (e) { mostrarError(e.message); ed.disabled = false; }
    });
    $('pdfOtro').addEventListener('click', function () {
      archivos.slice().forEach(quitar);
      caja.resultado.classList.add('hidden');
      entrada.value = '';
      zona.scrollIntoView({ behavior: 'smooth', block: 'center' });
    });
  }

  // ───────── entrada de archivos ─────────
  entrada.addEventListener('change', () => { agregar(entrada.files); entrada.value = ''; });
  ['dragenter', 'dragover'].forEach((ev) => zona.addEventListener(ev, (e) => { if (arrastrado) return; e.preventDefault(); zona.classList.add('arrastrando'); }));
  ['dragleave', 'drop'].forEach((ev) => zona.addEventListener(ev, () => zona.classList.remove('arrastrando')));
  zona.addEventListener('drop', (e) => { if (arrastrado) return; e.preventDefault(); agregar(e.dataTransfer.files); });
  // Soltar en cualquier parte de la página también funciona.
  document.addEventListener('dragover', (e) => { if (!arrastrado && e.dataTransfer && Array.from(e.dataTransfer.types || []).includes('Files')) e.preventDefault(); });
  document.addEventListener('drop', (e) => { if (!arrastrado && e.dataTransfer && e.dataTransfer.files.length && !zona.contains(e.target)) { e.preventDefault(); agregar(e.dataTransfer.files); } });
  document.addEventListener('paste', function (e) {
    if (cfg.familia !== 'imagen' || /input|textarea/i.test((e.target || {}).tagName || '')) return;
    const fotos = Array.from(e.clipboardData ? e.clipboardData.files : []).filter((f) => /^image\//.test(f.type));
    if (fotos.length) { e.preventDefault(); agregar(fotos.map((f, i) => new File([f], 'captura-' + (archivos.length + i + 1) + '.' + (f.type.split('/')[1] || 'png'), { type: f.type }))); }
  });
  window.addEventListener('beforeunload', (e) => { if (archivos.some((a) => a.estado === 'subiendo') || ocupado) { e.preventDefault(); e.returnValue = ''; } });
  pintarEstado();
})();
