/* Mi CV — Driver: página pública de un enlace compartido. */
(function () {
  'use strict';
  const raiz = document.getElementById('pub');
  if (!raiz || !window.Drv) return;
  const D = window.Drv;
  const { ico, esc, peso, iconoDe, NOMBRE_CLASE, api } = D;
  const A = JSON.parse(raiz.dataset.arranque);
  const visor = D.Visor();
  const opciones = () => ({
    acciones: (it) => (it.descarga ? [{ id: 'descargar', icono: 'download', texto: 'Descargar' }] : []),
    accion: (a, it) => { if (a === 'descargar') location.href = it.descarga; },
  });

  // ── un archivo ──
  const caja = document.getElementById('pubArchivo');
  if (caja) {
    const it = A.raiz;
    const pie = '<div class="flex flex-wrap items-center gap-3 border-t border-gray-100 px-5 py-4">' + iconoDe(it, 'size-6') +
      '<div class="min-w-0 flex-1"><b class="block truncate text-gray-900">' + esc(it.nombre) + '</b><small class="text-gray-500">' + esc(NOMBRE_CLASE[it.clase] || 'Archivo') + ' · ' + peso(it.tamano) + '</small></div>' +
      (['imagen', 'pdf', 'office', 'texto'].includes(it.clase) ? '<button type="button" class="btn btn-sec" data-ver>' + ico('eye') + 'Vista previa</button>' : '') +
      (it.descarga ? '<a class="btn btn-pri" href="' + esc(it.descarga) + '">' + ico('download') + 'Descargar</a>' : '') + '</div>';
    if (['video', 'audio'].includes(it.clase) && it.medio) {
      caja.innerHTML = '<div class="flex items-center justify-center bg-black" style="height:min(72vh,calc(100vw * 9 / 16))" data-escena></div>' + pie;
      const r = D.Reproductor(caja.querySelector('[data-escena]'), { src: it.medio, hls: it.hls, audio: it.clase === 'audio', poster: it.mini, sprite: it.sprite, titulo: it.nombre, duracion: it.meta && it.meta.duracion, recordar: 'pub-' + it.id, descarga: it.descarga });
      r.enfocar();
    } else {
      const imagen = it.clase === 'imagen' ? (it.previa || it.ver) : it.mini;
      caja.innerHTML = '<button type="button" class="flex w-full items-center justify-center bg-gray-50" style="min-height:40vh" data-ver aria-label="Abrir vista previa">' +
        (imagen ? '<img alt="' + esc(it.nombre) + '" src="' + esc(imagen) + '" class="max-h-[70vh] max-w-full object-contain' + (['pdf', 'office'].includes(it.clase) ? ' my-6 bg-white shadow-xl' : '') + '">' : '<span class="py-16">' + iconoDe(it, 'size-24') + '</span>') + '</button>' + pie;
    }
    caja.querySelectorAll('[data-ver]').forEach((b) => (b.onclick = () => visor.abrir([it], 0, opciones())));
    return;
  }

  // ── una carpeta ──
  const lista = document.getElementById('pubLista'), migas = document.getElementById('pubMigas');
  let datos = { items: [] };
  async function cargar(carpeta, empujar) {
    lista.innerHTML = '<div class="col-span-full py-16 text-center"><span class="inline-block size-10 animate-spin rounded-full border-4 border-gray-200 border-t-azul-800"></span></div>';
    try {
      datos = await api(A.base + '/lista' + (carpeta ? '?carpeta=' + carpeta : ''));
      if (empujar) history.pushState({ c: carpeta }, '', A.base + (carpeta ? '?c=' + carpeta : ''));
      pintar();
    } catch (e) { lista.innerHTML = '<p class="col-span-full py-10 text-center text-sm text-red-700">' + esc(e.message) + '</p>'; }
  }
  function pintar() {
    migas.innerHTML = datos.ruta.map((c, k) => (k ? ico('chevron-right') : '') + '<button type="button" data-c="' + c.id + '">' + esc(c.nombre) + '</button>').join('');
    document.getElementById('pubTitulo').textContent = datos.carpeta.nombre;
    const dl = document.getElementById('pubDescargarTodo');
    if (dl) dl.href = A.base + '/zip' + (datos.ruta.length > 1 ? '?carpeta=' + datos.carpeta.id : '');
    const orden = datos.items.slice().sort((a, b) => (a.tipo !== b.tipo ? (a.tipo === 'carpeta' ? -1 : 1) : a.nombre.localeCompare(b.nombre, 'es', { numeric: true })));
    lista.innerHTML = orden.length ? orden.map((i) => i.tipo === 'carpeta'
      ? '<button type="button" class="drv-carpeta text-left" data-c="' + i.id + '">' + iconoDe(i) + '<span>' + esc(i.nombre) + '</span></button>'
      : '<button type="button" class="drv-tarjeta text-left" data-a="' + i.id + '"><div class="drv-nombre">' + iconoDe(i) + '<span>' + esc(i.nombre) + '</span></div>' +
        '<div class="drv-mini' + (['pdf', 'office'].includes(i.clase) ? ' doc' : '') + '">' + (i.mini ? '<img alt="" loading="lazy" src="' + esc(i.mini) + '">' : iconoDe(i, 'drv-ico-grande')) +
        (i.clase === 'video' && i.mini ? '<span class="drv-play">' + ico('play', 'size-5') + '</span>' : '') + (i.meta && i.meta.duracion ? '<span class="drv-dur">' + D.duracion(i.meta.duracion) + '</span>' : '') + '</div></button>').join('')
      : '<div class="drv-vacio col-span-full">' + ico('folder-open') + '<h3>Carpeta vacía</h3></div>';
  }
  document.addEventListener('click', (e) => {
    const c = e.target.closest('[data-c]');
    if (c && (lista.contains(c) || migas.contains(c))) return cargar(c.dataset.c === A.raiz.id ? null : c.dataset.c, true);
    const a = e.target.closest('[data-a]');
    if (a) { const archivos = datos.items.filter((x) => x.tipo === 'archivo').sort((x, y) => x.nombre.localeCompare(y.nombre, 'es', { numeric: true })); visor.abrir(archivos, archivos.findIndex((x) => x.id === a.dataset.a), opciones()); }
  });
  window.addEventListener('popstate', (e) => cargar((e.state && e.state.c) || null, false));
  cargar(new URLSearchParams(location.search).get('c'), false);
})();
