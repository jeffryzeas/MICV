/* Mi CV — Driver: explorador de archivos. */
(function () {
  'use strict';
  const raiz = document.getElementById('driver');
  if (!raiz || !window.Drv) return;
  const D = window.Drv;
  const { ico, esc, peso, fecha, iconoDe, NOMBRE_CLASE, api, aviso, dialogo } = D;
  const A = JSON.parse(raiz.dataset.arranque);
  const $ = (id) => document.getElementById(id);
  const API = A.base + '/api';
  let ultimoPuntero = 'mouse'; // se decide por el puntero de cada toque (dedo o mouse), no por el dispositivo
  document.addEventListener('pointerdown', (e) => { ultimoPuntero = e.pointerType || 'mouse'; }, true);
  const guardado = (k, d) => { try { const v = localStorage.getItem(k); return v === null ? d : JSON.parse(v); } catch (e) { return d; } };
  const guardar = (k, v) => { try { localStorage.setItem(k, JSON.stringify(v)); } catch (e) { /* */ } };

  const S = {
    vista: A.dueno ? 'unidad' : 'compartido', carpeta: null, datos: { items: [], ruta: [], rol: null },
    sel: new Set(), ancla: null, modo: guardado('drv:modo', 'cuadros'), orden: guardado('drv:orden', { campo: 'nombre', sentido: 1 }),
    info: guardado('drv:info', false) && window.innerWidth >= 1280, cargando: false, portapapeles: null, busqueda: '',
  };
  const visor = D.Visor();

  // ───────────── navegación ─────────────
  function url() {
    const p = new URLSearchParams();
    if (S.vista === 'carpeta') p.set('c', S.carpeta);
    else if (S.vista === 'buscar') p.set('q', S.busqueda);
    else if (S.vista !== (A.dueno ? 'unidad' : 'compartido')) p.set('v', S.vista);
    return location.pathname + (p.toString() ? '?' + p : '');
  }
  function ir(vista, carpeta, empujar = true) {
    S.vista = vista; S.carpeta = carpeta || null; S.sel.clear(); S.ancla = null;
    if (vista !== 'buscar') { $('drvBuscar').value = ''; S.busqueda = ''; }
    if (empujar) history.pushState({ v: vista, c: carpeta, q: S.busqueda }, '', url());
    cargar();
  }
  window.addEventListener('popstate', (e) => {
    const s = e.state || desdeUrl();
    S.busqueda = s.q || '';
    $('drvBuscar').value = S.busqueda;
    ir(s.v || (A.dueno ? 'unidad' : 'compartido'), s.c, false);
  });
  function desdeUrl() {
    const p = new URLSearchParams(location.search);
    if (p.get('c')) return { v: 'carpeta', c: p.get('c') };
    if (p.get('q')) return { v: 'buscar', q: p.get('q') };
    if (p.get('v')) return { v: p.get('v') };
    return { v: A.dueno ? 'unidad' : 'compartido' };
  }

  let pedido = 0;
  async function cargar(silencioso) {
    const yo = ++pedido;
    if (!silencioso) { S.cargando = true; $('drvZona').setAttribute('aria-busy', 'true'); }
    pintarNav();
    try {
      if (S.vista === 'enlaces') { const r = await api(API + '/enlaces'); if (yo === pedido) pintarEnlaces(r.enlaces); return; }
      if (S.vista === 'actividad') { const r = await api(API + '/actividad'); if (yo === pedido) pintarActividad(r.eventos); return; }
      const p = new URLSearchParams();
      if (S.vista === 'carpeta') p.set('carpeta', S.carpeta); else p.set('vista', S.vista);
      if (S.vista === 'buscar') { p.set('q', S.busqueda); if ($('drvClase').value) p.set('clase', $('drvClase').value); }
      const r = await api(API + '/lista?' + p);
      if (yo !== pedido) return;
      S.datos = r;
      if (r.espacio) pintarEspacio(r.espacio);
      const ids = new Set(r.items.map((i) => i.id));
      S.sel = new Set([...S.sel].filter((i) => ids.has(i)));
      pintar();
      vigilarProcesando();
    } catch (e) {
      if (yo !== pedido) return;
      $('drvZona').innerHTML = '<div class="drv-vacio">' + ico('circle-alert') + '<h3>No se pudo abrir</h3><p>' + esc(e.message) + '</p><button type="button" class="btn btn-sec mt-4" data-ir-inicio>' + ico('hard-drive') + 'Volver al inicio</button></div>';
      $('drvZona').querySelector('[data-ir-inicio]').onclick = () => ir(A.dueno ? 'unidad' : 'compartido');
      $('drvMigas').innerHTML = '';
    } finally {
      if (yo === pedido) { S.cargando = false; $('drvZona').setAttribute('aria-busy', 'false'); }
    }
  }

  // Videos y documentos que se están preparando: se actualizan solos.
  let vigiaT = null;
  function vigilarProcesando() {
    clearTimeout(vigiaT);
    if (S.datos.items.some((i) => i.vista === 'pendiente' || i.vista === 'procesando')) vigiaT = setTimeout(() => (document.hidden || hayModal() || menuAbierto ? vigilarProcesando() : cargar(true)), 4000);
  }
  const hayModal = () => !!document.querySelector('.drv-modal') || visor.abierto();

  // ───────────── barra lateral ─────────────
  const TITULOS = { unidad: 'Mi unidad', compartido: A.dueno ? 'Compartidos por mí' : 'Compartido conmigo', recientes: 'Recientes', favoritos: 'Favoritos', papelera: 'Papelera', enlaces: 'Enlaces públicos', actividad: 'Actividad', buscar: 'Resultados de búsqueda' };
  function pintarNav() {
    const activa = S.vista === 'carpeta' ? (A.dueno ? 'unidad' : 'compartido') : S.vista;
    document.querySelectorAll('#drvNav [data-vista]').forEach((b) => {
      const si = b.dataset.vista === activa;
      b.setAttribute('aria-current', si);
      if (si && window.innerWidth < 1024) { const n = $('drvLado'); n.scrollLeft = Math.max(0, b.offsetLeft - (n.clientWidth - b.offsetWidth) / 2); }
    });
    document.title = (S.vista === 'carpeta' && S.datos.carpeta ? S.datos.carpeta.nombre : TITULOS[S.vista] || 'Driver') + ' · Driver';
  }
  $('drvNav').addEventListener('click', (e) => { const b = e.target.closest('[data-vista]'); if (b) ir(b.dataset.vista); });
  function pintarEspacio(e) {
    const caja = $('drvEspacio');
    if (!caja) return;
    const total = e.usado + e.libre;
    caja.querySelector('i').style.width = Math.max(1, Math.min(100, total ? (e.usado / total) * 100 : 0)) + '%';
    caja.querySelector('[data-texto]').textContent = peso(e.usado) + ' usados · ' + peso(e.libre) + ' disponibles';
  }
  // El Driver ocupa justo lo que queda de pantalla: sus herramientas no se pierden al bajar y nada se monta sobre el menú del sistema.
  function medir() { raiz.style.setProperty('--drv-top', Math.round(raiz.getBoundingClientRect().top + window.scrollY) + 'px'); }
  medir();
  window.addEventListener('resize', medir);
  window.addEventListener('load', medir);

  // ───────────── permisos en la vista actual ─────────────
  const puedeCrear = () => (S.vista === 'unidad' && A.dueno) || (S.vista === 'carpeta' && ['dueno', 'editar'].includes(S.datos.rol));
  const carpetaActual = () => (S.vista === 'carpeta' ? S.carpeta : null);
  const editable = (it) => ['dueno', 'editar'].includes(it.rol);
  const items = () => S.datos.items || [];
  const buscarItem = (id) => items().find((i) => i.id === id);
  const seleccionados = () => items().filter((i) => S.sel.has(i.id));

  // ───────────── pintar ─────────────
  function ordenados() {
    const { campo, sentido } = S.orden;
    const val = (i) => campo === 'modificado' ? i.modificado || '' : campo === 'tamano' ? i.tamano || 0 : campo === 'tipo' ? (i.clase || '') + (i.ext || '') : i.nombre.toLowerCase();
    return items().slice().sort((a, b) => {
      if (a.tipo !== b.tipo) return a.tipo === 'carpeta' ? -1 : 1;
      const x = val(a), y = val(b);
      return (x < y ? -1 : x > y ? 1 : a.nombre.localeCompare(b.nombre, 'es', { numeric: true })) * sentido;
    });
  }

  function pintarMigas() {
    const m = $('drvMigas');
    const sep = ico('chevron-right');
    if (S.vista === 'carpeta') {
      const base = '<button type="button" data-migas="' + (A.dueno ? 'unidad' : 'compartido') + '">' + esc(A.dueno ? 'Mi unidad' : 'Compartido conmigo') + '</button>';
      m.innerHTML = base + (S.datos.ruta || []).map((c) => sep + '<button type="button" data-migas-c="' + c.id + '" title="' + esc(c.nombre) + '">' + esc(c.nombre) + '</button>').join('');
    } else {
      m.innerHTML = '<button type="button" disabled>' + esc(S.vista === 'buscar' ? 'Resultados para «' + S.busqueda + '»' : TITULOS[S.vista]) + '</button>';
    }
$('drvNuevoArriba').classList.toggle('hidden', !puedeCrear());
    $('drvNuevoArriba').classList.toggle('lg:hidden', A.dueno);
    if (S.vista === 'carpeta' && S.datos.carpeta) m.insertAdjacentHTML('beforeend', '<button type="button" class="drv-mas ml-1" data-menu-carpeta aria-label="Opciones de la carpeta">' + ico('chevron-down') + '</button>');
  }
  $('drvNuevoArriba').onclick = (e) => menuNuevo(e.currentTarget);
  $('drvMigas').addEventListener('click', (e) => {
    const b = e.target.closest('button');
    if (!b) return;
    if (b.dataset.migas) ir(b.dataset.migas);
    else if (b.dataset.migasC) ir('carpeta', b.dataset.migasC);
    else if (b.hasAttribute('data-menu-carpeta')) menuContextual([S.datos.carpeta], b.getBoundingClientRect(), true);
  });

  function marcas(i) {
    let h = '';
    if (i.compartido) h += '<span title="Compartido">' + ico('users') + '</span>';
    if (i.favorito) h += '<span title="Favorito" class="text-amber-500">' + ico('star') + '</span>';
    return h ? '<span class="drv-marcas">' + h + '</span>' : '';
  }

  function miniatura(i) {
    if (i.mini) {
      const doc = ['pdf', 'office'].includes(i.clase);
      return '<div class="drv-mini' + (doc ? ' doc' : '') + '"><img alt="" loading="lazy" src="' + esc(i.mini) + '">' +
        (i.clase === 'video' ? '<span class="drv-play">' + ico('play', 'size-5') + '</span>' : '') +
        (i.meta && i.meta.duracion && ['video', 'audio'].includes(i.clase) ? '<span class="drv-dur">' + D.duracion(i.meta.duracion) + '</span>' : '') +
        (i.vista === 'procesando' && i.clase === 'video' ? '<span class="drv-proceso">Preparando ' + (i.meta && i.meta.progreso ? i.meta.progreso + ' %' : '…') + '</span>' : '') + '</div>';
    }
    return '<div class="drv-mini">' + iconoDe(i, 'drv-ico-grande') + (['pendiente', 'procesando'].includes(i.vista) ? '<span class="drv-proceso">Preparando vista previa…</span>' : '') + '</div>';
  }

  function pintar() {
    pintarMigas();
    pintarNav();
    const zona = $('drvZona');
    $('drvOrden').classList.toggle('hidden', ['enlaces', 'actividad'].includes(S.vista));
    $('drvOrdenar').value = S.orden.campo;
    $('drvSentido').innerHTML = ico(S.orden.sentido > 0 ? 'arrow-up' : 'arrow-down');
    $('drvModos').classList.toggle('hidden', ['enlaces', 'actividad'].includes(S.vista));
    $('drvModos').querySelectorAll('[data-modo]').forEach((b) => b.setAttribute('aria-pressed', S.modo === b.dataset.modo));
    const lista = ordenados();
    let html = '';
    if (S.vista === 'papelera' && lista.length) html += '<div class="mb-3 flex flex-wrap items-center justify-between gap-3 rounded-xl bg-gray-100 px-4 py-3 text-sm text-gray-600 dark:bg-gray-900 dark:text-gray-300"><span>Lo que está en la papelera se borra para siempre a los 30 días.</span><button type="button" class="btn btn-sec min-h-[36px] py-1.5 text-red-700" data-vaciar>' + ico('trash') + 'Vaciar papelera</button></div>';
    if (!lista.length) html += vacio();
    else if (S.modo === 'lista') html += tabla(lista);
    else {
      const carpetas = lista.filter((i) => i.tipo === 'carpeta'), archivos = lista.filter((i) => i.tipo === 'archivo');
      if (carpetas.length) html += '<h2 class="drv-seccion">Carpetas</h2><div class="drv-carpetas" role="listbox" aria-multiselectable="true" aria-label="Carpetas">' + carpetas.map(tarjetaCarpeta).join('') + '</div>';
      if (archivos.length && S.modo === 'galeria') {
        // Por fecha se separa por mes, como la galería del celular.
        const porMes = S.orden.campo === 'modificado', grupos = [];
        archivos.forEach((i) => {
          const t = porMes && i.modificado ? mes(i.modificado) : 'Archivos (' + archivos.length + ')';
          if (!grupos.length || grupos[grupos.length - 1][0] !== t) grupos.push([t, []]);
          grupos[grupos.length - 1][1].push(i);
        });
        html += grupos.map(([t, l]) => '<h2 class="drv-seccion">' + esc(t) + '</h2><div class="drv-galeria" role="listbox" aria-multiselectable="true" aria-label="' + esc(t) + '">' + l.map(foto).join('') + '</div>').join('');
      } else if (archivos.length) html += '<h2 class="drv-seccion">Archivos (' + archivos.length + ')</h2><div class="drv-archivos" role="listbox" aria-multiselectable="true" aria-label="Archivos">' + archivos.map(tarjetaArchivo).join('') + '</div>';
    }
    zona.innerHTML = html;
    const v = zona.querySelector('[data-vaciar]');
    if (v) v.onclick = vaciarPapelera;
    zona.querySelectorAll('[data-vacio-subir]').forEach((b) => (b.onclick = () => $('drvArchivos').click()));
    zona.querySelectorAll('[data-vacio-carpeta]').forEach((b) => (b.onclick = nuevaCarpeta));
    pintarSeleccion();
    if (S.info) pintarInfo();
  }

  const mes = (iso) => { const t = new Date(iso).toLocaleDateString('es-CR', { month: 'long', year: 'numeric' }); return t.charAt(0).toUpperCase() + t.slice(1); };
  const casilla = (i) => '<button type="button" class="drv-casilla" data-marcar tabindex="-1" aria-label="Marcar ' + esc(i.nombre) + '">' + ico('check') + '</button>';
  function foto(i) {
    return '<div ' + atributos(i).replace('%c', 'drv-foto') + ' title="' + esc(i.nombre) + '">' + casilla(i) + miniatura(i) + '<div class="drv-foto-pie"><span>' + esc(i.nombre) + '</span>' +
      '<button type="button" class="drv-mas" data-mas aria-label="Opciones de ' + esc(i.nombre) + '">' + ico('ellipsis-vertical') + '</button></div></div>';
  }
  function atributos(i) {
    return 'class="drv-item ' + (S.portapapeles && S.portapapeles.cortar && S.portapapeles.ids.includes(i.id) ? 'cortado ' : '') + '%c" data-id="' + i.id + '" role="option" tabindex="0" aria-selected="' + S.sel.has(i.id) + '" aria-label="' + esc(i.nombre) + '"' + (editable(i) && S.vista !== 'papelera' ? ' draggable="true"' : '');
  }
  function tarjetaCarpeta(i) {
    return '<div ' + atributos(i).replace('%c', 'drv-carpeta') + '>' + casilla(i) + iconoDe(i) + '<span title="' + esc(i.nombre) + '">' + esc(i.nombre) + '</span>' + marcas(i) +
      '<button type="button" class="drv-mas" data-mas aria-label="Opciones de ' + esc(i.nombre) + '">' + ico('ellipsis-vertical') + '</button></div>';
  }
  function tarjetaArchivo(i) {
    return '<div ' + atributos(i).replace('%c', 'drv-tarjeta') + '><div class="drv-nombre">' + iconoDe(i) + '<span title="' + esc(i.nombre) + '">' + esc(i.nombre) + '</span>' + marcas(i) +
      '<button type="button" class="drv-mas" data-mas aria-label="Opciones de ' + esc(i.nombre) + '">' + ico('ellipsis-vertical') + '</button></div>' + miniatura(i) + casilla(i) + '</div>';
  }
  function tabla(lista) {
    const col = (c, t) => '<th scope="col"><button type="button" data-ordenar="' + c + '">' + t + (S.orden.campo === c ? ico(S.orden.sentido > 0 ? 'arrow-up' : 'arrow-down', 'size-3.5') : '') + '</button></th>';
    return '<table class="drv-tabla"><thead><tr>' + col('nombre', 'Nombre') + '<th class="hidden md:table-cell">' + (S.vista === 'papelera' ? 'Eliminado' : '') + '</th>' + col('modificado', 'Modificado') + col('tamano', 'Tamaño') + '<th><span class="sr-only">Acciones</span></th></tr></thead><tbody>' +
      lista.map((i) => '<tr ' + atributos(i).replace('%c', '') + '><td class="drv-celda-nombre"><div>' + casilla(i) + iconoDe(i) + '<span title="' + esc(i.nombre) + '">' + esc(i.nombre) + '</span>' + marcas(i) + '</div></td>' +
        '<td class="hidden md:table-cell">' + (S.vista === 'papelera' ? fecha(i.eliminado) : esc(NOMBRE_CLASE[i.tipo === 'carpeta' ? 'carpeta' : i.clase] || '')) + '</td>' +
        '<td class="whitespace-nowrap">' + fecha(i.modificado) + '</td><td class="whitespace-nowrap">' + (i.tipo === 'carpeta' ? '—' : peso(i.tamano)) + '</td>' +
        '<td class="w-10 text-right"><button type="button" class="drv-mas" data-mas aria-label="Opciones de ' + esc(i.nombre) + '">' + ico('ellipsis-vertical') + '</button></td></tr>').join('') + '</tbody></table>';
  }
  function vacio() {
    const t = {
      unidad: ['hard-drive', 'Su unidad está vacía', 'Arrastre archivos o carpetas aquí, o use el botón «Nuevo».'],
      carpeta: ['folder-open', 'Esta carpeta está vacía', puedeCrear() ? 'Arrastre archivos aquí para subirlos.' : 'Todavía no hay archivos.'],
      compartido: ['users', A.dueno ? 'Todavía no compartió nada' : 'Nadie le ha compartido archivos', A.dueno ? 'Use «Compartir» en un archivo o carpeta para dar acceso a clientes o negocios.' : 'Cuando el administrador le comparta algo, aparecerá aquí.'],
      recientes: ['clock', 'Nada reciente', 'Los archivos que abra o cambie aparecerán aquí.'],
      favoritos: ['star', 'Sin favoritos', 'Marque con estrella lo que usa seguido para tenerlo a mano.'],
      papelera: ['trash-2', 'La papelera está vacía', 'Lo que elimine queda aquí 30 días antes de borrarse para siempre.'],
      buscar: ['files', 'Sin resultados', 'Pruebe con otra palabra o quite el filtro de tipo.'],
    }[S.vista] || ['folder', 'Vacío', ''];
    return '<div class="drv-vacio">' + ico(t[0]) + '<h3>' + esc(t[1]) + '</h3><p>' + esc(t[2]) + '</p>' +
      (puedeCrear() ? '<div class="mt-5 flex flex-wrap justify-center gap-2"><button type="button" class="btn btn-pri" data-vacio-subir>' + ico('upload') + 'Subir archivos</button><button type="button" class="btn btn-sec" data-vacio-carpeta>' + ico('folder-plus') + 'Carpeta nueva</button></div>' : '') + '</div>';
  }

  // ───────────── selección ─────────────
  function pintarSeleccion() {
    document.querySelectorAll('#drvZona .drv-item').forEach((el) => el.setAttribute('aria-selected', S.sel.has(el.dataset.id)));
    const caja = $('drvSeleccionCaja'), sel = seleccionados();
    caja.classList.toggle('hidden', !sel.length);
    zona.classList.toggle('marcando', !!sel.length);
    if (!sel.length) { if (S.info) pintarInfo(); return; }
    const todosEditables = sel.every(editable), papelera = S.vista === 'papelera', todosDescarga = sel.every((i) => i.descargar);
    const b = (id, icono, texto, extra) => '<button type="button" class="drv-icono-btn ' + (extra || '') + '" data-sel="' + id + '" title="' + texto + '" aria-label="' + texto + '">' + ico(icono) + '</button>';
    $('drvSeleccion').innerHTML = b('limpiar', 'x', 'Quitar selección') + '<span class="mx-2">' + sel.length + (sel.length === 1 ? ' seleccionado' : ' seleccionados') + '</span>' +
      (sel.length < items().length ? '<button type="button" class="drv-todos" data-sel="todos">' + ico('list-checks') + 'Todos (' + items().length + ')</button>' : '') +
      (papelera ? b('restaurar', 'rotate-ccw', 'Restaurar') + b('eliminar', 'trash', 'Eliminar para siempre', 'text-red-700') :
        (A.dueno && sel.length === 1 ? b('compartir', 'share-2', 'Compartir') : '') +
        (todosDescarga ? b('descargar', 'download', 'Descargar') : '') +
        (todosEditables ? b('mover', 'folder-input', 'Mover') : '') +
        (todosEditables ? b('papelera', 'trash-2', 'Mover a la papelera') : '') +
        b('mas', 'ellipsis-vertical', 'Más acciones'));
    if (S.info) pintarInfo();
  }
  $('drvSeleccion').addEventListener('click', (e) => {
    const b = e.target.closest('[data-sel]');
    if (!b) return;
    const sel = seleccionados();
    ({ limpiar: () => { S.sel.clear(); pintarSeleccion(); }, todos: () => { S.sel = new Set(items().map((i) => i.id)); pintarSeleccion(); }, compartir: () => dialogoCompartir(sel[0]), descargar: () => descargar(sel), mover: () => dialogoMover(sel), papelera: () => aPapelera(sel),
      restaurar: () => restaurar(sel), eliminar: () => eliminarDefinitivo(sel), mas: () => menuContextual(sel, b.getBoundingClientRect()) })[b.dataset.sel]();
  });

  function seleccionar(id, e) {
    const lista = ordenados().map((i) => i.id);
    if (e && e.shiftKey && S.ancla) {
      const a = lista.indexOf(S.ancla), z = lista.indexOf(id);
      if (!(e.ctrlKey || e.metaKey)) S.sel.clear();
      lista.slice(Math.min(a, z), Math.max(a, z) + 1).forEach((x) => S.sel.add(x));
    } else if (e && (e.ctrlKey || e.metaKey)) {
      S.sel.has(id) ? S.sel.delete(id) : S.sel.add(id);
      S.ancla = id;
    } else {
      S.sel = new Set([id]);
      S.ancla = id;
    }
    pintarSeleccion();
  }

  // ───────────── abrir ─────────────
  function abrir(it) {
    if (it.tipo === 'carpeta') {
      if (S.vista === 'papelera') return aviso('Restaure la carpeta para abrirla.');
      return ir('carpeta', it.id);
    }
    if (S.vista === 'papelera') return aviso('Restaure el archivo para verlo.');
    const lista = ordenados();
    visor.abrir(lista, lista.findIndex((x) => x.id === it.id), opcionesVisor());
  }
  function opcionesVisor() {
    return {
      acciones: (it) => [
        ...(it.descarga ? [{ id: 'descargar', icono: 'download', texto: 'Descargar' }] : []),
        ...(A.dueno ? [{ id: 'compartir', icono: 'share-2', texto: 'Compartir' }] : []),
        ...(A.pdf && it.clase === 'pdf' && it.descarga ? [{ id: 'pdf', icono: 'file-pen-line', texto: 'Editar o firmar con Herramientas PDF' }] : []),
        { id: 'info', icono: 'info', texto: 'Detalles' },
      ],
      accion: (a, it, v) => {
        if (a === 'descargar') location.href = it.descarga;
        if (a === 'compartir') dialogoCompartir(it);
        if (a === 'pdf') abrirConPdf(it);
        if (a === 'info') { v.cerrar(); S.sel = new Set([it.id]); S.info = true; guardar('drv:info', true); pintarSeleccion(); pintarInfo(); }
      },
      estado: async (it) => api(API + '/items/' + it.id + '/estado'),
      alCerrar: (it) => {
        if (it) { if (ultimoPuntero !== 'touch') { S.sel = new Set([it.id]); pintarSeleccion(); } const el = document.querySelector('.drv-item[data-id="' + it.id + '"]'); if (el) el.scrollIntoView({ block: 'nearest' }); }
        history.replaceState(history.state, '', url());
      },
      alMostrar: (it) => history.replaceState(history.state, '', A.base + '?f=' + it.id),
    };
  }

  // ───────────── eventos de la zona ─────────────
  const zona = $('drvZona');
  let toque = null;
  zona.addEventListener('click', (e) => {
    const orden = e.target.closest('[data-ordenar]');
    if (orden) { cambiarOrden(orden.dataset.ordenar); return; }
    const el = e.target.closest('.drv-item');
    if (!el) { if (!e.target.closest('button,a')) { S.sel.clear(); pintarSeleccion(); } return; }
    const it = buscarItem(el.dataset.id);
    if (e.target.closest('[data-marcar]')) return seleccionar(it.id, e.shiftKey ? { shiftKey: true, ctrlKey: true } : { ctrlKey: true });
    if (e.target.closest('[data-mas]')) {
      if (!S.sel.has(it.id)) seleccionar(it.id);
      return menuContextual(seleccionados(), e.target.closest('[data-mas]').getBoundingClientRect());
    }
    if (ultimoPuntero === 'touch' && !S.sel.size && !(e.ctrlKey || e.shiftKey)) return abrir(it); // con el dedo, un toque abre
    seleccionar(it.id, e);
  });
  zona.addEventListener('dblclick', (e) => { const el = e.target.closest('.drv-item'); if (el && !e.target.closest('[data-mas],[data-marcar]')) abrir(buscarItem(el.dataset.id)); });
  zona.addEventListener('contextmenu', (e) => {
    const el = e.target.closest('.drv-item');
    e.preventDefault();
    if (ultimoPuntero === 'touch') return; // mantener presionado marca; el menú está en los tres puntitos
    if (!el) { if (puedeCrear()) menuNuevo(null, { left: e.clientX, top: e.clientY, bottom: e.clientY, right: e.clientX }); return; }
    if (!S.sel.has(el.dataset.id)) seleccionar(el.dataset.id);
    menuContextual(seleccionados(), { left: e.clientX, top: e.clientY, bottom: e.clientY, right: e.clientX });
  });
  // Mantener presionado en el celular = seleccionar.
  zona.addEventListener('touchstart', (e) => {
    const el = e.target.closest('.drv-item');
    if (!el || e.target.closest('[data-mas],[data-marcar]')) return;
    toque = setTimeout(() => { toque = 'largo'; S.sel.has(el.dataset.id) ? S.sel.delete(el.dataset.id) : S.sel.add(el.dataset.id); pintarSeleccion(); if (navigator.vibrate) navigator.vibrate(15); }, 480);
  }, { passive: true });
  let toqueQuieto = true; // si el dedo se movió, era para bajar la lista, no para marcar
  zona.addEventListener('touchstart', () => { toqueQuieto = true; }, { passive: true });
  zona.addEventListener('touchmove', () => { toqueQuieto = false; if (toque !== 'largo') clearTimeout(toque); }, { passive: true });
  zona.addEventListener('touchend', (e) => {
    if (toque === 'largo') { e.preventDefault(); toque = null; return; }
    clearTimeout(toque); toque = null;
    const el = e.target.closest('.drv-item');
    if (el && S.sel.size && !e.target.closest('[data-mas],[data-marcar]') && toqueQuieto) { e.preventDefault(); S.sel.has(el.dataset.id) ? S.sel.delete(el.dataset.id) : S.sel.add(el.dataset.id); pintarSeleccion(); }
  });

  function cambiarOrden(campo) {
    S.orden = S.orden.campo === campo ? { campo, sentido: -S.orden.sentido } : { campo, sentido: campo === 'modificado' || campo === 'tamano' ? -1 : 1 };
    guardar('drv:orden', S.orden);
    pintar();
  }
  $('drvOrdenar').onchange = (e) => { S.orden = { campo: e.target.value, sentido: ['modificado', 'tamano'].includes(e.target.value) ? -1 : 1 }; guardar('drv:orden', S.orden); pintar(); };
  $('drvSentido').onclick = () => { S.orden.sentido *= -1; guardar('drv:orden', S.orden); pintar(); };
  $('drvModos').onclick = (e) => { const b = e.target.closest('[data-modo]'); if (!b) return; S.modo = b.dataset.modo; guardar('drv:modo', S.modo); pintar(); };
  $('drvVerInfo').onclick = () => { S.info = !S.info; guardar('drv:info', S.info); pintarInfo(); };

  // Búsqueda
  let buscarT;
  $('drvBuscar').addEventListener('input', () => {
    clearTimeout(buscarT);
    buscarT = setTimeout(() => {
      const q = $('drvBuscar').value.trim();
      if (!q) { if (S.vista === 'buscar') history.back(); return; }
      S.busqueda = q;
      if (S.vista === 'buscar') { history.replaceState({ v: 'buscar', q }, '', url()); cargar(); } else ir('buscar');
    }, 280);
  });
  $('drvClase').onchange = () => { if (S.vista === 'buscar') cargar(); else if ($('drvBuscar').value.trim()) $('drvBuscar').dispatchEvent(new Event('input')); };

  // ───────────── teclado ─────────────
  document.addEventListener('keydown', (e) => {
    if (hayModal() || document.querySelector('.drv-menu') || /input|textarea|select/i.test(e.target.tagName)) return;
    const sel = seleccionados(), mod = e.ctrlKey || e.metaKey;
    if (e.key === '/' ) { e.preventDefault(); $('drvBuscar').focus(); }
    else if (mod && e.key.toLowerCase() === 'a') { e.preventDefault(); S.sel = new Set(items().map((i) => i.id)); pintarSeleccion(); }
    else if (e.key === 'Escape') { S.sel.clear(); pintarSeleccion(); }
    else if (e.key === 'Enter' && sel.length === 1) { e.preventDefault(); abrir(sel[0]); }
    else if ((e.key === 'Delete' || e.key === 'Backspace') && sel.length) { e.preventDefault(); S.vista === 'papelera' ? eliminarDefinitivo(sel) : sel.every(editable) && aPapelera(sel); }
    else if (e.key === 'F2' && sel.length === 1 && editable(sel[0])) { e.preventDefault(); renombrar(sel[0]); }
    else if (mod && (e.key.toLowerCase() === 'c' || e.key.toLowerCase() === 'x') && sel.length && S.vista !== 'papelera') {
      const cortar = e.key.toLowerCase() === 'x';
      if (cortar && !sel.every(editable)) return;
      S.portapapeles = { ids: sel.map((i) => i.id), cortar };
      aviso((cortar ? 'Cortado: ' : 'Copiado: ') + sel.length + ' elemento(s). Abra otra carpeta y pegue con Ctrl+V.');
      pintar();
    } else if (mod && e.key.toLowerCase() === 'v' && S.portapapeles && puedeCrear()) { e.preventDefault(); pegar(); }
    else if (e.key.startsWith('Arrow') && items().length) { e.preventDefault(); moverFoco(e); }
    else if (e.key === 'i' && !mod) { S.info = !S.info; guardar('drv:info', S.info); pintarInfo(); }
  });
  function moverFoco(e) {
    const els = [...zona.querySelectorAll('.drv-item')];
    const actual = els.indexOf(document.activeElement.closest && document.activeElement.closest('.drv-item'));
    let n = actual < 0 ? 0 : actual;
    if (S.modo === 'lista' || e.key === 'ArrowUp' || e.key === 'ArrowDown') {
      const cols = S.modo === 'lista' ? 1 : Math.max(1, Math.round(zona.clientWidth / (els[n] ? els[n].offsetWidth + 12 : 200)));
      if (e.key === 'ArrowDown') n += S.modo === 'lista' ? 1 : cols;
      if (e.key === 'ArrowUp') n -= S.modo === 'lista' ? 1 : cols;
    }
    if (e.key === 'ArrowRight') n++;
    if (e.key === 'ArrowLeft') n--;
    n = Math.max(0, Math.min(els.length - 1, n));
    els[n].focus();
    if (!e.ctrlKey) seleccionar(els[n].dataset.id, e.shiftKey ? e : null);
  }
  async function pegar() {
    const p = S.portapapeles;
    try {
      if (p.cortar) { await api(API + '/mover', { method: 'POST', json: { items: p.ids, destino: carpetaActual() } }); S.portapapeles = null; aviso('Movido aquí.'); }
      else { await api(API + '/copiar', { method: 'POST', json: { items: p.ids, destino: carpetaActual() } }); aviso('Copia creada.'); }
      cargar(true);
    } catch (e) { aviso(e.message, 'error'); }
  }

  // ───────────── menús ─────────────
  let menuAbierto = null;
  function cerrarMenu() { document.querySelectorAll('.drv-menu-fondo').forEach((f) => f.remove()); if (menuAbierto) { menuAbierto.remove(); menuAbierto = null; } }
  document.addEventListener('mousedown', (e) => { if (menuAbierto && !menuAbierto.contains(e.target)) cerrarMenu(); });
  document.addEventListener('keydown', (e) => {
    if (!menuAbierto) return;
    const bs = [...menuAbierto.querySelectorAll('button')], i = bs.indexOf(document.activeElement);
    if (e.key === 'Escape') { e.preventDefault(); cerrarMenu(); }
    if (e.key === 'ArrowDown') { e.preventDefault(); bs[(i + 1) % bs.length].focus(); }
    if (e.key === 'ArrowUp') { e.preventDefault(); bs[(i - 1 + bs.length) % bs.length].focus(); }
  }, true);
  window.addEventListener('resize', cerrarMenu);
  zona.addEventListener('scroll', cerrarMenu, { passive: true });
  window.addEventListener('scroll', () => { if (!esCelular()) cerrarMenu(); }, { passive: true });
  function esCelular() { return window.innerWidth < 640; }

  function mostrarMenu(opciones, r) {
    cerrarMenu();
    const m = document.createElement('div');
    m.className = 'drv-menu';
    m.setAttribute('role', 'menu');
    m.innerHTML = opciones.map((o) => (o === '-' ? '<hr>' : '<button type="button" role="menuitem" class="' + (o.peligro ? 'peligro' : '') + '" data-o="' + o.id + '">' + ico(o.icono) + '<span>' + esc(o.texto) + '</span>' + (o.atajo ? '<kbd>' + o.atajo + '</kbd>' : '') + '</button>')).join('').replace(/^<hr>|<hr>$/g, '');
    if (esCelular()) { // en el celular sale desde abajo, con botones grandes para el dedo
      const f = document.createElement('div');
      f.className = 'drv-menu-fondo';
      document.body.appendChild(f);
      m.classList.add('hoja');
      document.body.appendChild(m);
    } else {
      document.body.appendChild(m);
      // Siempre dentro del área de trabajo: ni sobre la barra de arriba ni sobre el menú del sistema.
      const barra = document.querySelector('.app-topbar'), lado = document.getElementById('appSidebar');
      const arriba = Math.max(8, barra ? barra.getBoundingClientRect().bottom + 6 : 8);
      const izquierda = Math.max(8, lado ? lado.getBoundingClientRect().right + 8 : 8);
      m.style.maxHeight = innerHeight - arriba - 8 + 'px';
      const ancho = m.offsetWidth, alto = m.offsetHeight;
      let x = r.left, y = r.bottom + 4;
      if (x + ancho > innerWidth - 8) x = (r.right || r.left) - ancho;
      if (y + alto > innerHeight - 8) y = innerHeight - 8 - alto;
      m.style.left = Math.max(izquierda, Math.min(x, innerWidth - 8 - ancho)) + 'px'; m.style.top = Math.max(arriba, y) + 'px';
    }
    m.addEventListener('click', (e) => { const b = e.target.closest('[data-o]'); if (!b) return; const o = opciones.find((x) => x.id === b.dataset.o); cerrarMenu(); o.hacer(); });
    menuAbierto = m;
    const primero = m.querySelector('button');
    if (primero) primero.focus();
  }

  function menuNuevo(boton, r) {
    mostrarMenu([
      { id: 'carpeta', icono: 'folder-plus', texto: 'Carpeta nueva', hacer: nuevaCarpeta },
      '-',
      { id: 'fotos', icono: 'images', texto: 'Subir fotos y videos', hacer: () => $('drvFotos').click() },
      { id: 'archivos', icono: 'file-up', texto: 'Subir archivos', hacer: () => $('drvArchivos').click() },
      { id: 'carpetaSubir', icono: 'folder-up', texto: 'Subir carpeta', hacer: () => $('drvCarpetaSubir').click() },
    ], r || boton.getBoundingClientRect());
  }
  if ($('drvNuevo')) $('drvNuevo').onclick = (e) => { if (!puedeCrear()) ir('unidad'); menuNuevo(e.currentTarget); };

  function menuContextual(sel, r, esCarpetaActual) {
    if (!sel.length) return;
    const uno = sel.length === 1 ? sel[0] : null;
    const todosEd = sel.every(editable), todosDesc = sel.every((i) => i.descargar);
    const o = [];
    if (S.vista === 'papelera') {
      o.push({ id: 'restaurar', icono: 'rotate-ccw', texto: 'Restaurar', hacer: () => restaurar(sel) });
      o.push({ id: 'eliminar', icono: 'trash', texto: 'Eliminar para siempre', peligro: true, hacer: () => eliminarDefinitivo(sel) });
      return mostrarMenu(o, r);
    }
    if (uno && !esCarpetaActual) o.push({ id: 'abrir', icono: uno.tipo === 'carpeta' ? 'folder-open' : 'eye', texto: uno.tipo === 'carpeta' ? 'Abrir' : 'Vista previa', atajo: 'Enter', hacer: () => abrir(uno) });
    if (uno && A.pdf && uno.clase === 'pdf' && uno.descarga) o.push({ id: 'pdf', icono: 'file-pen-line', texto: 'Editar o firmar (Herramientas PDF)', hacer: () => abrirConPdf(uno) });
    if (uno && ['office', 'imagen'].includes(uno.clase) && uno.descarga && (A.dueno || S.datos.rol === 'editar')) o.push({ id: 'convertir', icono: 'file-output', texto: 'Convertir a PDF', hacer: () => convertirPdf(uno) });
    if (todosDesc) o.push({ id: 'descargar', icono: 'download', texto: 'Descargar' + (sel.length > 1 || sel[0].tipo === 'carpeta' ? ' (ZIP)' : ''), hacer: () => descargar(sel) });
    o.push('-');
    if (A.dueno && uno) {
      o.push({ id: 'compartir', icono: 'share-2', texto: 'Compartir', hacer: () => dialogoCompartir(uno) });
      o.push({ id: 'enlace', icono: 'link', texto: 'Copiar enlace público', hacer: () => enlaceRapido(uno) });
      o.push('-');
    }
    if (uno && todosEd) o.push({ id: 'renombrar', icono: 'pencil', texto: 'Cambiar nombre', atajo: 'F2', hacer: () => renombrar(uno) });
    if (uno && uno.tipo === 'carpeta' && todosEd) o.push({ id: 'color', icono: 'palette', texto: 'Color de la carpeta', hacer: () => elegirColor(uno) });
    if (todosEd && !esCarpetaActual) o.push({ id: 'mover', icono: 'folder-input', texto: 'Mover a…', hacer: () => dialogoMover(sel) });
    if (todosDesc && (A.dueno || S.datos.rol === 'editar') && !esCarpetaActual) o.push({ id: 'copia', icono: 'copy', texto: 'Hacer una copia', hacer: () => copiarAqui(sel) });
    if (A.dueno) o.push({ id: 'fav', icono: sel.every((i) => i.favorito) ? 'star-off' : 'star', texto: sel.every((i) => i.favorito) ? 'Quitar de favoritos' : 'Agregar a favoritos', hacer: () => favorito(sel, !sel.every((i) => i.favorito)) });
    if (uno && uno.tipo === 'archivo' && todosEd) o.push({ id: 'version', icono: 'history', texto: 'Subir nueva versión', hacer: () => nuevaVersion(uno) });
    if (uno) o.push({ id: 'info', icono: 'info', texto: 'Detalles y actividad', atajo: 'i', hacer: () => { S.sel = new Set([uno.id]); S.info = true; guardar('drv:info', true); pintarSeleccion(); pintarInfo(); } });
    if (todosEd) { o.push('-'); o.push({ id: 'papelera', icono: 'trash-2', texto: 'Mover a la papelera', atajo: 'Supr', peligro: true, hacer: () => aPapelera(sel, esCarpetaActual) }); }
    mostrarMenu(o, r);
  }

  // ───────────── acciones ─────────────
  async function nuevaCarpeta() {
    const d = await dialogo({ titulo: 'Carpeta nueva', html: '<input class="campo" name="nombre" value="Carpeta sin nombre" maxlength="200" required aria-label="Nombre de la carpeta" data-seleccionar>', aceptar: 'Crear' });
    if (!d) return;
    try { const r = await api(API + '/carpetas', { method: 'POST', json: { nombre: d.nombre, carpeta: carpetaActual() } }); await cargar(true); S.sel = new Set([r.item.id]); pintarSeleccion(); }
    catch (e) { aviso(e.message, 'error'); }
  }

  async function renombrar(it) {
    const d = await dialogo({ titulo: 'Cambiar nombre', html: '<input class="campo" name="nombre" value="' + esc(it.nombre) + '" maxlength="200" required aria-label="Nombre nuevo" data-seleccionar>', aceptar: 'Guardar' });
    if (!d || d.nombre.trim() === it.nombre) return;
    try { await api(API + '/items/' + it.id, { method: 'PATCH', json: { nombre: d.nombre } }); await cargar(true); aviso('Nombre cambiado.'); }
    catch (e) { aviso(e.message, 'error'); }
  }

  async function elegirColor(it) {
    const colores = [['', 'Normal'], ['azul', 'Azul'], ['verde', 'Verde'], ['oro', 'Dorado'], ['rojo', 'Rojo'], ['morado', 'Morado'], ['rosa', 'Rosa'], ['cian', 'Celeste'], ['gris', 'Gris']];
    const d = await dialogo({ titulo: 'Color de «' + it.nombre + '»', aceptar: 'Aplicar', html: '<div class="grid grid-cols-3 gap-2">' + colores.map(([c, n]) =>
      '<label class="pdf-opcion items-center"><input type="radio" name="color" value="' + c + '" class="casilla"' + ((it.color || '') === c ? ' checked' : '') + '>' + ico('folder', 'size-6 ' + (c ? 'drv-c-' + c : 'drv-k-carpeta')) + '<b>' + n + '</b></label>').join('') + '</div>' });
    if (!d) return;
    try { await api(API + '/items/' + it.id, { method: 'PATCH', json: { color: d.color || null } }); cargar(true); } catch (e) { aviso(e.message, 'error'); }
  }

  async function favorito(sel, valor) {
    try { await Promise.all(sel.map((i) => api(API + '/items/' + i.id, { method: 'PATCH', json: { favorito: valor } }))); cargar(true); aviso(valor ? 'Agregado a favoritos.' : 'Quitado de favoritos.'); }
    catch (e) { aviso(e.message, 'error'); }
  }

  async function aPapelera(sel, esCarpetaActual) {
    const ids = sel.map((i) => i.id);
    try {
      await api(API + '/papelera', { method: 'POST', json: { items: ids } });
      S.sel.clear();
      aviso((sel.length === 1 ? '«' + sel[0].nombre + '»' : sel.length + ' elementos') + ' a la papelera.', null, A.dueno ? { texto: 'Deshacer', hacer: async () => { await api(API + '/restaurar', { method: 'POST', json: { items: ids } }); cargar(true); } } : null);
      if (esCarpetaActual) { const r = S.datos.ruta || []; r.length > 1 ? ir('carpeta', r[r.length - 2].id) : ir(A.dueno ? 'unidad' : 'compartido'); } else cargar(true);
    } catch (e) { aviso(e.message, 'error'); }
  }
  async function restaurar(sel) {
    try { await api(API + '/restaurar', { method: 'POST', json: { items: sel.map((i) => i.id) } }); S.sel.clear(); cargar(true); aviso('Restaurado.'); }
    catch (e) { aviso(e.message, 'error'); }
  }
  async function eliminarDefinitivo(sel) {
    const ok = await dialogo({ titulo: '¿Eliminar para siempre?', html: '<p class="text-sm text-gray-600">' + (sel.length === 1 ? '«' + esc(sel[0].nombre) + '»' : sel.length + ' elementos') + ' se borrarán definitivamente, con todas sus versiones y enlaces. No se puede deshacer.</p>', aceptar: 'Eliminar para siempre', peligro: true });
    if (!ok) return;
    try { await api(API + '/eliminar', { method: 'POST', json: { items: sel.map((i) => i.id) } }); S.sel.clear(); cargar(true); aviso('Eliminado para siempre.'); }
    catch (e) { aviso(e.message, 'error'); }
  }
  async function vaciarPapelera() {
    const ok = await dialogo({ titulo: '¿Vaciar la papelera?', html: '<p class="text-sm text-gray-600">Todo lo que está en la papelera se borrará para siempre.</p>', aceptar: 'Vaciar papelera', peligro: true });
    if (!ok) return;
    try { const r = await api(API + '/vaciar', { method: 'POST' }); cargar(true); aviso('Papelera vacía (' + r.eliminados + ').'); } catch (e) { aviso(e.message, 'error'); }
  }

  function descargar(sel) {
    if (sel.length === 1 && sel[0].tipo === 'archivo') { location.href = sel[0].descarga; return; }
    D.postDescarga(A.base + '/zip', { items: sel.map((i) => i.id) });
    aviso('Preparando el ZIP… la descarga empieza en un momento.');
  }

  async function copiarAqui(sel) {
    try { await api(API + '/copiar', { method: 'POST', json: { items: sel.map((i) => i.id), destino: carpetaActual() } }); cargar(true); aviso('Copia creada.'); }
    catch (e) { aviso(e.message, 'error'); }
  }

  async function abrirConPdf(it) {
    try { const r = await api(API + '/items/' + it.id + '/abrir-pdf', { method: 'POST' }); location.href = r.url; } catch (e) { aviso(e.message, 'error'); }
  }
  async function convertirPdf(it) {
    aviso('Convirtiendo «' + it.nombre + '» a PDF…');
    try { const r = await api(API + '/items/' + it.id + '/convertir-pdf', { method: 'POST' }); await cargar(true); S.sel = new Set([r.item.id]); pintarSeleccion(); aviso('Listo: ' + r.item.nombre); }
    catch (e) { aviso(e.message, 'error'); }
  }

  function nuevaVersion(it) {
    const inp = $('drvVersion');
    inp.onchange = () => { if (inp.files[0]) subidas.agregar([{ archivo: inp.files[0], reemplazar: it.id }]); inp.value = ''; };
    inp.click();
  }

  // ───────────── mover (selector de carpetas) ─────────────
  async function dialogoMover(sel) {
    let actual = null, ruta = [];
    const html = '<p class="mb-3 text-sm text-gray-600">Mover ' + (sel.length === 1 ? '«' + esc(sel[0].nombre) + '»' : sel.length + ' elementos') + ' a:</p><div class="mb-2 flex flex-wrap items-center gap-1 text-sm font-semibold" data-ruta></div><div class="drv-arbol" data-arbol></div>';
    await dialogo({
      titulo: 'Mover', html, aceptar: 'Mover aquí',
      alAbrir: (form) => {
        const arbol = form.querySelector('[data-arbol]'), migas = form.querySelector('[data-ruta]');
        async function abrirC(id) {
          arbol.innerHTML = '<p class="p-3 text-sm text-gray-500">Cargando…</p>';
          try {
            const r = await api(API + '/lista?' + (id ? 'carpeta=' + id : 'vista=' + (A.dueno ? 'unidad' : 'compartido')));
            actual = id; ruta = r.ruta || [];
            migas.innerHTML = '<button type="button" class="rounded px-1 hover:bg-gray-100" data-c="">' + (A.dueno ? 'Mi unidad' : 'Compartido conmigo') + '</button>' + ruta.map((c) => ico('chevron-right', 'size-3.5 text-gray-400') + '<button type="button" class="rounded px-1 hover:bg-gray-100" data-c="' + c.id + '">' + esc(c.nombre) + '</button>').join('');
            const carpetas = r.items.filter((i) => i.tipo === 'carpeta' && !sel.some((s) => s.id === i.id) && editable(i));
            arbol.innerHTML = carpetas.length ? carpetas.map((c) => '<button type="button" data-c="' + c.id + '">' + iconoDe(c, 'size-5') + '<span class="flex-1 truncate">' + esc(c.nombre) + '</span>' + ico('chevron-right', 'size-4 text-gray-400') + '</button>').join('') : '<p class="p-3 text-sm text-gray-500">No hay subcarpetas aquí.</p>';
            form.querySelector('[type=submit]').disabled = !A.dueno && !id;
          } catch (e) { arbol.innerHTML = '<p class="p-3 text-sm text-red-700">' + esc(e.message) + '</p>'; }
        }
        form.addEventListener('click', (e) => { const b = e.target.closest('[data-c]'); if (b) { e.preventDefault(); abrirC(b.dataset.c || null); } });
        abrirC(null);
      },
      validar: async () => {
        try {
          const r = await api(API + '/mover', { method: 'POST', json: { items: sel.map((i) => i.id), destino: actual } });
          if (r.errores && r.errores.length) aviso(r.errores[0], 'error'); else aviso('Movido a «' + (ruta.length ? ruta[ruta.length - 1].nombre : 'Mi unidad') + '».');
          S.sel.clear(); cargar(true);
        } catch (e) { aviso(e.message, 'error'); return false; }
      },
    });
  }

  // ───────────── compartir ─────────────
  async function dialogoCompartir(it) {
    let det;
    try { det = await api(API + '/items/' + it.id); } catch (e) { return aviso(e.message, 'error'); }
    const elegidos = [];
    const html =
      '<div class="relative"><label class="label-campo" for="drvPersona">Agregar personas o negocios</label>' +
      '<div class="campo flex min-h-[44px] flex-wrap items-center gap-1.5 py-1.5" data-chips><input id="drvPersona" class="min-w-[10rem] flex-1 border-0 bg-transparent p-1 text-sm focus:outline-none focus:ring-0" placeholder="Nombre, usuario, correo o negocio" autocomplete="off"></div>' +
      '<div class="drv-sugerencias hidden" data-sug role="listbox"></div></div>' +
      '<div class="mt-3 hidden flex-wrap items-end gap-3" data-opciones>' +
      '<label class="text-sm"><span class="label-campo">Permiso</span><select class="campo w-auto" name="rol"><option value="ver">Puede ver</option><option value="editar">Puede editar</option></select></label>' +
      '<label class="text-sm"><span class="label-campo">Vence (opcional)</span><input type="date" class="campo w-auto" name="vence_en" min="' + new Date(Date.now() + 864e5).toISOString().slice(0, 10) + '"></label>' +
      '<label class="flex items-center gap-2 pb-2.5 text-sm"><input type="checkbox" class="casilla" name="descargar" value="1" checked>Puede descargar</label>' +
      '<label class="flex items-center gap-2 pb-2.5 text-sm"><input type="checkbox" class="casilla" name="avisar" value="1" checked>Avisar por chat</label>' +
      '<button type="button" class="btn btn-pri ml-auto" data-compartir>' + ico('share-2') + 'Compartir</button></div>' +
      '<h3 class="mb-2 mt-6 text-sm font-bold text-gray-800">Personas con acceso</h3><div data-permisos></div>' +
      '<h3 class="mb-2 mt-6 flex items-center justify-between text-sm font-bold text-gray-800">Enlaces públicos <button type="button" class="btn btn-sec min-h-[34px] py-1 text-xs" data-nuevo-enlace>' + ico('link') + 'Crear enlace</button></h3><div class="space-y-2" data-enlaces></div>';
    await dialogo({
      titulo: 'Compartir «' + it.nombre + '»', html, aceptar: 'Listo', cancelar: null,
      alAbrir: (form) => {
        const inp = form.querySelector('#drvPersona'), sug = form.querySelector('[data-sug]'), chips = form.querySelector('[data-chips]');
        let resultados = [], marcado = 0, t;
        const pintarChips = () => {
          chips.querySelectorAll('.drv-chip').forEach((c) => c.remove());
          elegidos.forEach((p, k) => inp.insertAdjacentHTML('beforebegin', '<span class="drv-chip">' + ico(p.tipo === 'negocio' ? 'building-2' : 'user', 'size-3.5') + esc(p.nombre) + '<button type="button" data-quitar="' + k + '" aria-label="Quitar ' + esc(p.nombre) + '">' + ico('x', 'size-3.5') + '</button></span>'));
          form.querySelector('[data-opciones]').classList.toggle('hidden', !elegidos.length);
          form.querySelector('[data-opciones]').classList.toggle('flex', !!elegidos.length);
        };
        const pintarSug = () => {
          sug.classList.toggle('hidden', !resultados.length);
          sug.innerHTML = resultados.map((p, k) => '<button type="button" role="option" aria-selected="' + (k === marcado) + '" data-k="' + k + '"><span class="drv-avatar' + (p.tipo === 'negocio' ? ' negocio' : '') + '">' + (p.tipo === 'negocio' ? ico('building-2', 'size-4') : esc(p.nombre.slice(0, 1))) + '</span><span class="min-w-0"><b class="block truncate">' + esc(p.nombre) + '</b><small class="block truncate text-xs text-gray-500">' + esc(p.detalle || p.email || '') + '</small></span></button>').join('');
        };
        const elegir = (p) => { if (!elegidos.some((x) => x.tipo === p.tipo && x.id === p.id)) elegidos.push(p); inp.value = ''; resultados = []; pintarSug(); pintarChips(); inp.focus(); };
        inp.addEventListener('input', () => { clearTimeout(t); t = setTimeout(async () => { const q = inp.value.trim(); if (!q) { resultados = []; return pintarSug(); } try { resultados = (await api(API + '/personas?q=' + encodeURIComponent(q))).resultados; marcado = 0; pintarSug(); } catch (e) { /* */ } }, 200); });
        inp.addEventListener('keydown', (e) => {
          if (e.key === 'ArrowDown' && resultados.length) { e.preventDefault(); marcado = (marcado + 1) % resultados.length; pintarSug(); }
          if (e.key === 'ArrowUp' && resultados.length) { e.preventDefault(); marcado = (marcado - 1 + resultados.length) % resultados.length; pintarSug(); }
          if (e.key === 'Enter') { e.preventDefault(); if (resultados[marcado]) elegir(resultados[marcado]); }
          if (e.key === 'Backspace' && !inp.value && elegidos.length) { elegidos.pop(); pintarChips(); }
        });
        sug.addEventListener('mousedown', (e) => { const b = e.target.closest('[data-k]'); if (b) { e.preventDefault(); elegir(resultados[+b.dataset.k]); } });
        chips.addEventListener('click', (e) => { const b = e.target.closest('[data-quitar]'); if (b) { elegidos.splice(+b.dataset.quitar, 1); pintarChips(); } else inp.focus(); });
        form.querySelector('[data-compartir]').onclick = async () => {
          const f = new FormData(form);
          try {
            const r = await api(API + '/items/' + it.id + '/compartir', { method: 'POST', json: { personas: elegidos.map((p) => ({ tipo: p.tipo, id: p.id })), rol: f.get('rol'), descargar: f.get('descargar') === '1', avisar: f.get('avisar') === '1', vence_en: f.get('vence_en') || null } });
            det.permisos = r.permisos; elegidos.length = 0; pintarChips(); pintarPermisos();
            aviso('Compartido' + (r.avisados ? ' y avisado por chat a ' + r.avisados + (r.avisados === 1 ? ' persona.' : ' personas.') : '.'));
            cargar(true);
          } catch (e) { aviso(e.message, 'error'); }
        };
        const pintarPermisos = () => {
          const caja = form.querySelector('[data-permisos]');
          caja.innerHTML = '<div class="drv-persona"><span class="drv-avatar">' + ico('shield-check', 'size-4') + '</span><span class="flex-1"><b>Administración</b><small class="block text-xs text-gray-500">Propietario</small></span></div>' +
            (det.heredados || []).map((h) => '<div class="drv-persona opacity-75"><span class="drv-avatar">' + esc(h.quien.slice(0, 1)) + '</span><span class="min-w-0 flex-1"><b class="block truncate">' + esc(h.quien) + '</b><small class="block text-xs text-gray-500">Por la carpeta «' + esc(h.desde) + '» · ' + (h.rol === 'editar' ? 'puede editar' : 'puede ver') + '</small></span></div>').join('') +
            (det.permisos || []).map((p) => '<div class="drv-persona" data-p="' + p.id + '"><span class="drv-avatar' + (p.tipo === 'negocio' ? ' negocio' : '') + '">' + (p.tipo === 'negocio' ? ico('building-2', 'size-4') : esc((p.nombre || '?').slice(0, 1))) + '</span>' +
              '<span class="min-w-0 flex-1"><b class="block truncate">' + esc(p.nombre) + '</b><small class="block truncate text-xs ' + (p.vencido ? 'text-red-600' : 'text-gray-500') + '">' + esc(p.detalle || '') + (p.vence_en ? ' · ' + (p.vencido ? 'venció ' : 'vence ') + fecha(p.vence_en) : '') + (p.descargar ? '' : ' · sin descarga') + '</small></span>' +
              '<select class="campo w-auto py-1 text-xs" data-rol aria-label="Permiso de ' + esc(p.nombre) + '"><option value="ver"' + (p.rol === 'ver' ? ' selected' : '') + '>Puede ver</option><option value="editar"' + (p.rol === 'editar' ? ' selected' : '') + '>Puede editar</option><option value="quitar">Quitar acceso</option></select></div>').join('');
        };
        form.querySelector('[data-permisos]').addEventListener('change', async (e) => {
          const s = e.target.closest('[data-rol]'); if (!s) return;
          const id = s.closest('[data-p]').dataset.p;
          try {
            if (s.value === 'quitar') { await api(API + '/permisos/' + id, { method: 'DELETE' }); det.permisos = det.permisos.filter((p) => p.id != id); aviso('Acceso quitado.'); }
            else { await api(API + '/permisos/' + id, { method: 'PATCH', json: { rol: s.value } }); det.permisos.find((p) => p.id == id).rol = s.value; aviso('Permiso actualizado.'); }
            pintarPermisos(); cargar(true);
          } catch (x) { aviso(x.message, 'error'); }
        });
        const pintarEnlacesD = () => {
          const caja = form.querySelector('[data-enlaces]');
          caja.innerHTML = (det.enlaces || []).length ? det.enlaces.map((e) => tarjetaEnlace(e)).join('') : '<p class="text-sm text-gray-500">Sin enlaces. Cree uno para compartir con alguien que no tiene cuenta.</p>';
        };
        form.querySelector('[data-enlaces]').addEventListener('click', (e) => accionEnlace(e, det.enlaces, () => pintarEnlacesD()));
        form.querySelector('[data-nuevo-enlace]').onclick = async () => { const nuevo = await dialogoEnlace(it); if (nuevo) { det.enlaces = [nuevo].concat(det.enlaces || []); pintarEnlacesD(); cargar(true); } };
        pintarPermisos(); pintarEnlacesD();
      },
    });
  }

  function tarjetaEnlace(e) {
    const etiquetas = [];
    if (e.problema) etiquetas.push('<span class="rounded bg-red-50 px-1.5 text-red-700">' + esc(e.problema) + '</span>');
    if (e.clave) etiquetas.push(ico('lock', 'size-3.5 inline') + ' Con contraseña');
    if (e.vence_en && !e.problema) etiquetas.push('Vence ' + fecha(e.vence_en));
    if (!e.descargar) etiquetas.push('Sin descarga');
    if (e.max_descargas) etiquetas.push(e.descargas + '/' + e.max_descargas + ' descargas');
    return '<div class="drv-enlace" data-e="' + e.id + '"><div class="mb-2 flex items-center gap-2"><b class="flex-1 truncate">' + esc(e.etiqueta || 'Enlace público') + '</b>' +
      '<span class="text-xs text-gray-500">' + ico('eye', 'size-3.5 inline') + ' ' + e.visitas + ' · ' + ico('download', 'size-3.5 inline') + ' ' + e.descargas + '</span></div>' +
      '<div class="flex gap-2"><input readonly value="' + esc(e.url) + '" aria-label="Dirección del enlace"><button type="button" class="btn btn-sec min-h-[36px] shrink-0 py-1" data-ea="copiar">' + ico('copy') + 'Copiar</button></div>' +
      '<div class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-gray-500">' + etiquetas.join('<span>·</span>') +
      '<span class="ml-auto flex gap-1"><button type="button" class="drv-mas" data-ea="editar" aria-label="Editar enlace">' + ico('pencil') + '</button><button type="button" class="drv-mas text-red-700" data-ea="borrar" aria-label="Eliminar enlace">' + ico('trash-2') + '</button></span></div></div>';
  }
  async function accionEnlace(ev, lista, repintar) {
    const b = ev.target.closest('[data-ea]'); if (!b) return;
    ev.preventDefault();
    const caja = b.closest('[data-e]'), e = lista.find((x) => x.id == caja.dataset.e);
    if (b.dataset.ea === 'copiar') { await D.copiar(e.url); aviso('Enlace copiado.'); }
    if (b.dataset.ea === 'editar') { const n = await dialogoEnlace(null, e); if (n) { Object.assign(e, n); repintar(); } }
    if (b.dataset.ea === 'borrar') {
      const ok = await dialogo({ titulo: '¿Eliminar el enlace?', html: '<p class="text-sm text-gray-600">Quien tenga la dirección ya no podrá abrirla.</p>', aceptar: 'Eliminar', peligro: true });
      if (!ok) return;
      try { await api(API + '/enlaces/' + e.id, { method: 'DELETE' }); lista.splice(lista.indexOf(e), 1); repintar(); aviso('Enlace eliminado.'); cargar(true); } catch (x) { aviso(x.message, 'error'); }
    }
  }
  async function dialogoEnlace(it, e) {
    const v = e || { descargar: true, activo: true };
    const venceLocal = v.vence_en ? new Date(v.vence_en).toISOString().slice(0, 10) : '';
    let resultado = null;
    await dialogo({
      titulo: e ? 'Editar enlace' : 'Crear enlace público', aceptar: e ? 'Guardar' : 'Crear enlace',
      html: '<div class="space-y-4">' +
        '<label class="block"><span class="label-campo">Nombre del enlace (solo lo ve usted)</span><input class="campo" name="etiqueta" maxlength="120" value="' + esc(v.etiqueta || '') + '" placeholder="Ej.: Para el contador"></label>' +
        '<label class="block"><span class="label-campo">Contraseña ' + (v.clave ? '(tiene una; escriba otra para cambiarla)' : '(opcional)') + '</span><input class="campo" type="password" name="clave" minlength="4" maxlength="100" autocomplete="new-password"></label>' +
        (v.clave ? '<label class="flex items-center gap-2 text-sm"><input type="checkbox" class="casilla" name="quitar_clave" value="1">Quitar la contraseña</label>' : '') +
        '<div class="grid gap-3 sm:grid-cols-2"><label class="block"><span class="label-campo">Vence (opcional)</span><input class="campo" type="date" name="vence_en" value="' + venceLocal + '"></label>' +
        '<label class="block"><span class="label-campo">Máximo de descargas</span><input class="campo" type="number" name="max_descargas" min="1" value="' + (v.max_descargas || '') + '" placeholder="Sin límite"></label></div>' +
        '<label class="pdf-opcion"><input type="checkbox" class="casilla" name="descargar" value="1"' + (v.descargar ? ' checked' : '') + '><span><b>Permitir descargar</b><small>Si lo desmarca, solo podrán ver la vista previa.</small></span></label>' +
        (e ? '<label class="pdf-opcion"><input type="checkbox" class="casilla" name="activo" value="1"' + (v.activo ? ' checked' : '') + '><span><b>Enlace activo</b><small>Desactívelo para pausarlo sin borrarlo.</small></span></label>' : '') + '</div>',
      validar: async (d) => {
        const datos = { etiqueta: d.etiqueta || null, clave: d.clave || null, quitar_clave: d.quitar_clave === '1', vence_en: d.vence_en || null, descargar: d.descargar === '1', max_descargas: d.max_descargas ? +d.max_descargas : null, activo: e ? d.activo === '1' : true };
        try {
          const r = e ? await api(API + '/enlaces/' + e.id, { method: 'PATCH', json: datos }) : await api(API + '/items/' + it.id + '/enlaces', { method: 'POST', json: datos });
          resultado = r.enlace;
          if (!e) { await D.copiar(r.enlace.url).catch(() => {}); aviso('Enlace creado y copiado.'); } else aviso('Enlace actualizado.');
        } catch (x) { aviso(x.message, 'error'); return false; }
      },
    });
    return resultado;
  }
  async function enlaceRapido(it) {
    try {
      const det = await api(API + '/items/' + it.id);
      const usable = (det.enlaces || []).find((e) => !e.problema && !e.clave);
      if (usable) { await D.copiar(usable.url); return aviso('Enlace copiado: cualquiera con la dirección puede verlo.', null, { texto: 'Opciones', hacer: () => dialogoCompartir(it) }); }
      const r = await api(API + '/items/' + it.id + '/enlaces', { method: 'POST', json: { descargar: true } });
      await D.copiar(r.enlace.url);
      aviso('Enlace público creado y copiado.', null, { texto: 'Opciones', hacer: () => dialogoCompartir(it) });
      cargar(true);
    } catch (e) { aviso(e.message, 'error'); }
  }

  // ───────────── vistas especiales ─────────────
  function pintarEnlaces(lista) {
    S.datos = { items: [], ruta: [], rol: null };
    pintarMigas(); pintarNav();
    $('drvSeleccionCaja').classList.add('hidden');
    $('drvOrden').classList.add('hidden');
    zona.innerHTML = lista.length ? '<p class="mb-4 text-sm text-gray-500">Todos los enlaces públicos que ha creado, con sus visitas y descargas.</p><div class="grid gap-3 xl:grid-cols-2">' + lista.map((e) =>
      '<div><button type="button" class="mb-1 flex max-w-full items-center gap-2 text-sm font-semibold text-gray-700 hover:underline dark:text-gray-200" data-ir="' + e.item.id + '" data-tipo="' + e.item.tipo + '">' + iconoDe(e.item) + '<span class="truncate">' + esc(e.item.nombre) + '</span></button>' + tarjetaEnlace(e) + '</div>').join('') + '</div>'
      : '<div class="drv-vacio">' + ico('link') + '<h3>Sin enlaces públicos</h3><p>Use «Copiar enlace público» en el menú de un archivo para compartirlo con quien no tiene cuenta.</p></div>';
    zona.onclick = null;
    zona.querySelectorAll('[data-ir]').forEach((b) => (b.onclick = () => (b.dataset.tipo === 'carpeta' ? ir('carpeta', b.dataset.ir) : abrirPorId(b.dataset.ir))));
    zona.querySelectorAll('.drv-enlace').forEach((c) => c.addEventListener('click', (ev) => accionEnlace(ev, lista, () => pintarEnlaces(lista))));
  }
  const ACCIONES = { subir: 'subió', version: 'nueva versión', renombrar: 'cambió el nombre', mover: 'movió', papelera: 'envió a la papelera', restaurar: 'restauró', compartir: 'compartió', enlace: 'enlace', descargar: 'descargó', crear: 'creó', enlace_visita: 'abrió el enlace', enlace_descarga: 'descargó por enlace' };
  function linea(e) {
    return '<div class="drv-evento"><b>' + esc(e.quien) + '</b> ' + esc(ACCIONES[e.accion] || e.accion) + (e.item ? ' <button type="button" class="font-semibold text-azul-800 hover:underline dark:text-blue-200" data-ir="' + e.item.id + '" data-tipo="' + e.item.tipo + '">' + esc(e.item.nombre) + '</button>' : '') +
      (e.detalle ? '<span class="text-gray-500"> · ' + esc(e.detalle) + '</span>' : '') + '<small title="' + esc(fecha(e.fecha, true)) + '">' + esc(fecha(e.fecha, true)) + (e.ip && e.accion.startsWith('enlace_') ? ' · IP ' + esc(e.ip) : '') + '</small></div>';
  }
  function pintarActividad(ev) {
    S.datos = { items: [], ruta: [], rol: null };
    pintarMigas(); pintarNav();
    $('drvSeleccionCaja').classList.add('hidden');
    zona.innerHTML = ev.length ? '<div class="mx-auto max-w-3xl pt-2">' + ev.map(linea).join('') + '</div>' : '<div class="drv-vacio">' + ico('history') + '<h3>Sin actividad todavía</h3></div>';
    zona.querySelectorAll('[data-ir]').forEach((b) => (b.onclick = () => (b.dataset.tipo === 'carpeta' ? ir('carpeta', b.dataset.ir) : abrirPorId(b.dataset.ir))));
  }
  async function abrirPorId(id) {
    try { const d = await api(API + '/items/' + id); visor.abrir([d.item], 0, opcionesVisor()); } catch (e) { aviso(e.message, 'error'); }
  }

  // ───────────── panel de detalles ─────────────
  let infoPedido = 0;
  async function pintarInfo() {
    const panel = $('drvInfo');
    $('drvVerInfo').setAttribute('aria-pressed', S.info);
    panel.classList.toggle('cerrada', !S.info);
    panel.classList.toggle('flotante', S.info && window.innerWidth < 1280);
    raiz.classList.toggle('con-info', S.info);
    if (!S.info) return;
    const sel = seleccionados();
    const it = sel.length === 1 ? sel[0] : (!sel.length && S.vista === 'carpeta' ? S.datos.carpeta : null);
    const cabeza = (t) => '<header><h3>' + t + '</h3><button type="button" class="drv-icono-btn" data-cerrar-info aria-label="Cerrar detalles">' + ico('x') + '</button></header>';
    if (!it) {
      panel.innerHTML = cabeza(sel.length ? sel.length + ' elementos' : esc(TITULOS[S.vista] || 'Detalles')) + '<div class="drv-vacio py-10">' + ico(sel.length ? 'files' : 'info') + '<p>' + (sel.length ? 'Tamaño total: ' + peso(sel.reduce((s, i) => s + (i.tamano || 0), 0)) : 'Seleccione un archivo o carpeta para ver sus detalles.') + '</p></div>';
      panel.querySelector('[data-cerrar-info]').onclick = () => { S.info = false; guardar('drv:info', false); pintarInfo(); };
      return;
    }
    const yo = ++infoPedido;
    panel.innerHTML = cabeza(iconoDe(it, 'size-5 inline mr-1') + esc(it.nombre)) + '<div class="p-6 text-center"><span class="inline-block size-8 animate-spin rounded-full border-4 border-gray-200 border-t-azul-800"></span></div>';
    panel.querySelector('[data-cerrar-info]').onclick = () => { S.info = false; guardar('drv:info', false); pintarInfo(); };
    let d;
    try { d = await api(API + '/items/' + it.id); } catch (e) { if (yo === infoPedido) panel.querySelector('.p-6').textContent = e.message; return; }
    if (yo !== infoPedido) return;
    const i = d.item, m = i.meta || {};
    const prop = [['Tipo', i.tipo === 'carpeta' ? 'Carpeta' : (NOMBRE_CLASE[i.clase] || 'Archivo') + (i.ext ? ' (.' + i.ext + ')' : '')]];
    if (i.tipo === 'archivo') prop.push(['Tamaño', peso(i.tamano)]);
    if (d.contenido) prop.push(['Contenido', d.contenido.archivos + ' archivos, ' + d.contenido.carpetas + ' carpetas · ' + peso(d.contenido.tamano)]);
    if (m.ancho && m.alto) prop.push(['Dimensiones', m.ancho + ' × ' + m.alto + ' px']);
    if (m.duracion) prop.push(['Duración', D.duracion(m.duracion)]);
    if (m.paginas) prop.push(['Páginas', m.paginas]);
    prop.push(['Ubicación', (d.ruta.length ? d.ruta.map((c) => c.nombre).join(' / ') : (A.dueno ? 'Mi unidad' : 'Compartido conmigo'))]);
    if (d.creado_por) prop.push(['Creado por', d.creado_por]);
    prop.push(['Modificado', fecha(i.modificado, true)], ['Creado', fecha(i.creado, true)]);
    const acceso = A.dueno ? '<div class="drv-bloque"><h4>Quién tiene acceso <button type="button" class="text-xs font-semibold normal-case text-azul-800 hover:underline dark:text-blue-200" data-gestionar>Administrar</button></h4>' +
      ((d.permisos || []).length || (d.heredados || []).length ? '<div class="flex -space-x-2">' + [...(d.permisos || []).map((p) => [p.nombre, p.tipo]), ...(d.heredados || []).map((h) => [h.quien, ''])].slice(0, 8).map(([n, t]) => '<span class="drv-avatar ring-2 ring-white' + (t === 'negocio' ? ' negocio' : '') + '" title="' + esc(n) + '">' + esc((n || '?').slice(0, 1)) + '</span>').join('') + '</div>' : '<p class="text-sm text-gray-500">Solo usted.</p>') +
      ((d.enlaces || []).filter((e) => !e.problema).length ? '<p class="mt-2 flex items-center gap-1.5 text-sm text-gray-600">' + ico('globe') + 'Con enlace público (' + d.enlaces.filter((e) => !e.problema).length + ')</p>' : '') + '</div>' : '';
    const versiones = d.versiones && d.versiones.length ? '<div class="drv-bloque"><h4>Versiones' + (editable(i) ? ' <button type="button" class="text-xs font-semibold normal-case text-azul-800 hover:underline dark:text-blue-200" data-subir-version>Subir nueva</button>' : '') + '</h4>' +
      d.versiones.map((v) => '<div class="flex items-center gap-2 py-1.5 text-sm"><span class="inline-flex size-7 shrink-0 items-center justify-center rounded-full ' + (v.actual ? 'bg-azul-800 text-white' : 'bg-gray-100 text-gray-600') + ' text-xs font-bold">' + v.numero + '</span><span class="min-w-0 flex-1"><b class="block">' + (v.actual ? 'Actual' : 'Versión ' + v.numero) + ' · ' + peso(v.tamano) + '</b><small class="block truncate text-xs text-gray-500">' + esc(fecha(v.fecha, true)) + (v.autor ? ' · ' + esc(v.autor) : '') + (v.nota ? ' · ' + esc(v.nota) : '') + '</small></span>' +
        (v.descarga ? '<a class="drv-mas" href="' + esc(v.descarga) + '" aria-label="Descargar versión ' + v.numero + '">' + ico('download') + '</a>' : '') +
        (!v.actual && editable(i) ? '<button type="button" class="drv-mas" data-restaurar-v="' + v.id + '" aria-label="Volver a la versión ' + v.numero + '" title="Volver a esta versión">' + ico('rotate-ccw') + '</button>' : '') +
        (!v.actual && A.dueno ? '<button type="button" class="drv-mas text-red-700" data-borrar-v="' + v.id + '" aria-label="Eliminar versión ' + v.numero + '">' + ico('trash-2') + '</button>' : '') + '</div>').join('') + '</div>' : '';
    panel.innerHTML = cabeza(iconoDe(i, 'size-5 inline mr-1') + esc(i.nombre)) +
      (A.dueno ? '<div class="drv-pestanas" role="tablist"><button type="button" role="tab" aria-selected="true" data-tab="det">Detalles</button><button type="button" role="tab" aria-selected="false" data-tab="act">Actividad</button></div>' : '') +
      '<div data-panel="det">' + (i.mini ? '<div class="p-4 pb-0"><div class="drv-mini-info"><img alt="" src="' + esc(i.mini) + '"></div></div>' : '') + acceso +
      '<div class="drv-bloque"><h4>Propiedades</h4><dl>' + prop.map(([k, v]) => '<dt>' + esc(k) + '</dt><dd>' + esc(v) + '</dd>').join('') + '</dl></div>' + versiones +
      '<div class="drv-bloque"><h4>Descripción</h4>' + (editable(i) ? '<textarea class="campo text-sm" rows="3" maxlength="2000" data-descripcion placeholder="Agregue una nota…" aria-label="Descripción">' + esc(d.descripcion || '') + '</textarea>' : '<p class="text-sm text-gray-600">' + esc(d.descripcion || 'Sin descripción.') + '</p>') + '</div></div>' +
      (A.dueno ? '<div data-panel="act" class="hidden p-4">' + ((d.eventos || []).length ? d.eventos.map(linea).join('') : '<p class="text-sm text-gray-500">Sin actividad.</p>') + '</div>' : '');
    panel.querySelector('[data-cerrar-info]').onclick = () => { S.info = false; guardar('drv:info', false); pintarInfo(); };
    panel.querySelectorAll('[data-tab]').forEach((b) => (b.onclick = () => { panel.querySelectorAll('[data-tab]').forEach((x) => x.setAttribute('aria-selected', x === b)); panel.querySelectorAll('[data-panel]').forEach((p) => p.classList.toggle('hidden', p.dataset.panel !== b.dataset.tab)); }));
    const g = panel.querySelector('[data-gestionar]'); if (g) g.onclick = () => dialogoCompartir(i);
    const sv = panel.querySelector('[data-subir-version]'); if (sv) sv.onclick = () => nuevaVersion(i);
    panel.querySelectorAll('[data-restaurar-v]').forEach((b) => (b.onclick = async () => { try { await api(API + '/items/' + i.id + '/versiones/' + b.dataset.restaurarV + '/restaurar', { method: 'POST' }); aviso('Se volvió a esa versión (quedó como la actual).'); cargar(true); } catch (e) { aviso(e.message, 'error'); } }));
    panel.querySelectorAll('[data-borrar-v]').forEach((b) => (b.onclick = async () => { const ok = await dialogo({ titulo: '¿Eliminar esta versión?', html: '<p class="text-sm text-gray-600">Se libera su espacio. La versión actual no cambia.</p>', aceptar: 'Eliminar', peligro: true }); if (!ok) return; try { await api(API + '/items/' + i.id + '/versiones/' + b.dataset.borrarV, { method: 'DELETE' }); pintarInfo(); } catch (e) { aviso(e.message, 'error'); } }));
    const ds = panel.querySelector('[data-descripcion]');
    if (ds) ds.onchange = async () => { try { await api(API + '/items/' + i.id, { method: 'PATCH', json: { descripcion: ds.value } }); aviso('Descripción guardada.'); } catch (e) { aviso(e.message, 'error'); } };
    panel.querySelectorAll('[data-ir]').forEach((b) => (b.onclick = () => (b.dataset.tipo === 'carpeta' ? ir('carpeta', b.dataset.ir) : abrirPorId(b.dataset.ir))));
  }

  // ───────────── arrastrar para mover ─────────────
  let arrastrados = null;
  zona.addEventListener('dragstart', (e) => {
    const el = e.target.closest('.drv-item');
    if (!el) return;
    if (!S.sel.has(el.dataset.id)) seleccionar(el.dataset.id);
    arrastrados = seleccionados().filter(editable).map((i) => i.id);
    e.dataTransfer.effectAllowed = 'move';
    e.dataTransfer.setData('application/x-driver', JSON.stringify(arrastrados));
    const g = document.createElement('div');
    g.textContent = arrastrados.length === 1 ? buscarItem(arrastrados[0]).nombre : arrastrados.length + ' elementos';
    g.style.cssText = 'position:fixed;top:-100px;padding:8px 14px;border-radius:10px;background:#0b3c74;color:#fff;font:600 13px system-ui';
    document.body.appendChild(g);
    e.dataTransfer.setDragImage(g, 10, 10);
    setTimeout(() => g.remove(), 0);
  });
  zona.addEventListener('dragend', () => { arrastrados = null; document.querySelectorAll('.destino').forEach((x) => x.classList.remove('destino')); });
  function destinoBajo(e) {
    const el = e.target.closest('.drv-item, [data-migas-c], [data-migas]');
    if (!el) return null;
    if (el.dataset.migasC) return { id: el.dataset.migasC, el };
    if (el.dataset.migas) return A.dueno && el.dataset.migas === 'unidad' ? { id: null, el } : null;
    const it = buscarItem(el.dataset.id);
    return it && it.tipo === 'carpeta' && editable(it) && !(arrastrados || []).includes(it.id) ? { id: it.id, el } : null;
  }
  [zona, $('drvMigas')].forEach((cont) => {
    cont.addEventListener('dragover', (e) => {
      const archivosExternos = e.dataTransfer && Array.from(e.dataTransfer.types).includes('Files');
      document.querySelectorAll('.destino').forEach((x) => x.classList.remove('destino'));
      const d = destinoBajo(e);
      if (arrastrados && d) { e.preventDefault(); e.dataTransfer.dropEffect = 'move'; d.el.classList.add('destino'); return; }
      if (archivosExternos && (puedeCrear() || d)) { e.preventDefault(); if (d) d.el.classList.add('destino'); else zona.classList.add('soltando'); }
    });
    cont.addEventListener('dragleave', (e) => { if (!cont.contains(e.relatedTarget)) { zona.classList.remove('soltando'); document.querySelectorAll('.destino').forEach((x) => x.classList.remove('destino')); } });
    cont.addEventListener('drop', async (e) => {
      zona.classList.remove('soltando');
      document.querySelectorAll('.destino').forEach((x) => x.classList.remove('destino'));
      const d = destinoBajo(e);
      if (arrastrados) {
        e.preventDefault();
        if (!d) return;
        const ids = arrastrados;
        try { const r = await api(API + '/mover', { method: 'POST', json: { items: ids, destino: d.id } }); if (r.errores && r.errores.length) aviso(r.errores[0], 'error'); else aviso('Movido.'); S.sel.clear(); cargar(true); } catch (x) { aviso(x.message, 'error'); }
        return;
      }
      if (e.dataTransfer && e.dataTransfer.files.length) {
        e.preventDefault();
        const lista = await leerSoltados(e.dataTransfer);
        subidas.agregar(lista.map((x) => Object.assign(x, { carpeta: d ? d.id : carpetaActual() })));
      }
    });
  });
  /** Lee archivos y carpetas soltados (con su ruta, para recrear las carpetas). */
  async function leerSoltados(dt) {
    const entradas = Array.from(dt.items || []).map((i) => i.webkitGetAsEntry && i.webkitGetAsEntry()).filter(Boolean);
    if (!entradas.length) return Array.from(dt.files).map((f) => ({ archivo: f }));
    const out = [];
    async function leer(ent, ruta) {
      if (ent.isFile) { const f = await new Promise((ok, mal) => ent.file(ok, mal)); out.push({ archivo: f, ruta: ruta ? ruta + '/' + f.name : null }); return; }
      const lector = ent.createReader();
      let lote;
      do { lote = await new Promise((ok, mal) => lector.readEntries(ok, mal)); for (const h of lote) await leer(h, (ruta ? ruta + '/' : '') + ent.name); } while (lote.length);
    }
    for (const ent of entradas) await leer(ent, '');
    return out;
  }

  // ───────────── subidas por partes ─────────────
  const subidas = (function () {
    const cola = [];
    let panel = null, activas = 0, minimizado = false, politica = null, recargarT = null;
    const MAX = 3;

    function agregar(lista) {
      if (!lista.length) return;
      politica = null;
      lista.forEach((x) => cola.push({ id: Math.random().toString(36).slice(2), archivo: x.archivo, ruta: x.ruta || null, carpeta: x.carpeta !== undefined ? x.carpeta : carpetaActual(), reemplazar: x.reemplazar || null, estado: 'espera', enviado: 0, inicio: 0 }));
      minimizado = false;
      pintarPanel();
      siguiente();
    }

    function siguiente() {
      while (activas < MAX) {
        const t = cola.find((x) => x.estado === 'espera');
        if (!t) break;
        activas++;
        t.estado = 'subiendo';
        subir(t).finally(() => { activas--; pintarPanel(); siguiente(); });
      }
      pintarPanel();
    }

    async function subir(t) {
      const f = t.archivo;
      try {
        let ini;
        const cuerpo = { nombre: f.name, tamano: f.size, carpeta: t.carpeta, ruta: t.ruta, reemplazar: t.reemplazar };
        try { ini = await api(API + '/subidas', { method: 'POST', json: cuerpo }); }
        catch (e) {
          if (e.status !== 409) throw e;
          const decision = await preguntarConflicto(f.name);
          if (!decision || t.estado === 'cancelada') { t.estado = 'cancelada'; return; }
          if (decision === 'omitir') { t.estado = 'omitida'; return; }
          ini = await api(API + '/subidas', { method: 'POST', json: Object.assign(cuerpo, { conflicto: decision }) });
        }
        t.subida = ini.subida;
        // Tamaño de cada parte: el que indica el servidor, o uno menor si antes un proxy/Nginx rechazó partes grandes (413).
        const MINIMO = 256 * 1024;
        let trozo = Math.max(MINIMO, Math.min(ini.trozo, guardado('drv:trozo', ini.trozo)));
        let pos = 0, k = 0;
        t.inicio = Date.now();
        while (pos < f.size) {
          if (t.estado === 'cancelada') throw new Error('cancelada');
          const fin = Math.min(f.size, pos + trozo);
          let intento = 0;
          try {
            for (;;) {
              try { await enviarTrozo(t, k, f.slice(pos, fin), pos); break; }
              catch (e) {
                if (t.estado === 'cancelada' || e.status === 413) throw e;
                if (e.status === 409 && e.datos && typeof e.datos.recibido === 'number') { throw Object.assign(new Error('resync'), { resync: e.datos }); }
                if (++intento > 5 || (e.status && e.status < 500 && e.status !== 429)) throw e;
                t.reintento = intento; pintarPanel();
                await new Promise((r) => setTimeout(r, Math.min(15000, 1000 * 2 ** intento)));
              }
            }
          } catch (e) {
            if (e.status === 413 && trozo > MINIMO) {
              trozo = Math.max(MINIMO, Math.floor(trozo / 2)); // el servidor no acepta partes tan grandes: probar más chicas
              guardar('drv:trozo', trozo);
              t.enviado = pos; pintarFila(t);
              continue;
            }
            if (e.status === 413) throw new Error('El servidor rechaza incluso partes de 256 KB (error 413). Revise client_max_body_size en Nginx.');
            if (e.resync) { pos = e.resync.recibido; k = e.resync.trozos; continue; } // el servidor ya tenía parte del archivo
            throw e;
          }
          t.reintento = 0;
          pos = fin;
          k++;
        }
        const r = await api(API + '/subidas/' + t.subida + '/terminar', { method: 'POST' });
        t.estado = 'lista'; t.enviado = f.size; t.item = r.item;
        programarRecarga();
      } catch (e) {
        if (t.estado !== 'cancelada') { t.estado = 'error'; t.error = e.message; }
        if (t.subida) api(API + '/subidas/' + t.subida, { method: 'DELETE' }).catch(() => {});
      }
    }

    function enviarTrozo(t, indice, parte, base) {
      return new Promise((ok, mal) => {
        const fd = new FormData();
        fd.append('indice', indice);
        fd.append('trozo', parte, 'trozo');
        const x = new XMLHttpRequest();
        t.xhr = x;
        x.open('POST', API + '/subidas/' + t.subida + '/trozo');
        x.setRequestHeader('X-CSRF-TOKEN', D.token());
        x.setRequestHeader('Accept', 'application/json');
        x.upload.onprogress = (e) => { if (e.lengthComputable) { t.enviado = base + e.loaded; pintarFila(t); } };
        x.onload = () => {
          if (x.status >= 200 && x.status < 300) return ok();
          const err = new Error('Error ' + x.status);
          err.status = x.status;
          try { err.datos = JSON.parse(x.responseText); err.message = err.datos.message || err.message; } catch (e) { /* */ }
          mal(err);
        };
        x.onerror = () => mal(new Error('Se perdió la conexión. Reintentando…'));
        x.onabort = () => mal(new Error('cancelada'));
        x.send(fd);
      });
    }

    // Suben varios a la vez: las preguntas van de una en una, para que no se abran ventanas encimadas.
    let turno = Promise.resolve();
    function preguntarConflicto(nombre) {
      const r = turno.then(() => politica || preguntar(nombre));
      turno = r.catch(() => {});
      return r;
    }
    async function preguntar(nombre) {
      const d = await dialogo({
        titulo: 'Ya existe «' + nombre + '»', aceptar: 'Continuar',
        html: '<p class="mb-3 text-sm text-gray-600">Hay un archivo con el mismo nombre en esta carpeta.</p>' +
          '<label class="pdf-opcion mb-2"><input type="radio" class="casilla" name="d" value="version" checked><span><b>Reemplazar (guardar como nueva versión)</b><small>La versión anterior queda en el historial del archivo.</small></span></label>' +
          '<label class="pdf-opcion"><input type="radio" class="casilla" name="d" value="copia"><span><b>Conservar ambos</b><small>Se guarda como «' + esc(nombre.replace(/(\.[^.]+)?$/, ' (2)$1')) + '».</small></span></label>' +
          '<label class="pdf-opcion mt-2"><input type="radio" class="casilla" name="d" value="omitir"><span><b>Omitir (no subirlo)</b><small>Se queda el que ya está. Útil si vuelve a subir las mismas fotos.</small></span></label>' +
          '<label class="mt-3 flex items-center gap-2 text-sm"><input type="checkbox" class="casilla" name="todos" value="1">Hacer lo mismo con los demás repetidos</label>',
      });
      if (!d) return null;
      if (d.todos) politica = d.d;
      return d.d;
    }

    function programarRecarga() { clearTimeout(recargarT); recargarT = setTimeout(() => cargar(true), 500); }

    function velocidad(t) {
      const seg = (Date.now() - t.inicio) / 1000;
      if (seg < 1.5 || !t.enviado) return '';
      const bps = t.enviado / seg, resta = (t.archivo.size - t.enviado) / bps;
      return ' · ' + peso(bps) + '/s · ' + (resta < 60 ? 'menos de 1 min' : Math.ceil(resta / 60) + ' min');
    }

    function textoFila(t) {
      if (t.estado === 'lista') return '<span class="drv-sub-ok">Listo</span> · ' + peso(t.archivo.size);
      if (t.estado === 'error') return '<span class="drv-sub-error">' + esc(t.error || 'Error') + '</span>';
      if (t.estado === 'cancelada') return 'Cancelada';
      if (t.estado === 'omitida') return 'Ya existía: se omitió';
      if (t.estado === 'espera') return 'En espera · ' + peso(t.archivo.size);
      if (t.reintento) return 'Reintentando (' + t.reintento + ')…';
      return peso(t.enviado) + ' de ' + peso(t.archivo.size) + velocidad(t);
    }
    function pintarFila(t) {
      const li = panel && panel.querySelector('[data-t="' + t.id + '"]');
      if (!li) return;
      li.querySelector('small').innerHTML = textoFila(t);
      const b = li.querySelector('.drv-sub-barra i');
      if (b) b.style.width = (t.archivo.size ? (t.enviado / t.archivo.size) * 100 : 100) + '%';
      const g = panel.querySelector('[data-general]');
      if (g) g.style.width = avanceGeneral() + '%';
    }
    function avanceGeneral() {
      let total = 0, va = 0;
      cola.forEach((t) => { const z = Math.max(1, t.archivo.size); total += z; va += ['espera', 'subiendo'].includes(t.estado) ? Math.min(z, t.enviado) : z; });
      return total ? (va / total) * 100 : 0;
    }
    /** Primero lo que está subiendo y lo que falló; con cientos de fotos no se dibuja la lista entera. */
    const PESO = { subiendo: 0, error: 1, espera: 2, lista: 3, omitida: 4, cancelada: 5 }, FILAS = 60;
    function filas() { return cola.slice().sort((a, b) => PESO[a.estado] - PESO[b.estado]).slice(0, FILAS); }

    let pintarT = null;
    function pintarPanel() { if (!pintarT) pintarT = requestAnimationFrame(() => { pintarT = null; dibujarPanel(); }); }
    async function cerrarPanel() {
      const faltan = cola.filter((t) => ['espera', 'subiendo'].includes(t.estado));
      if (faltan.length) {
        const ok = await dialogo({ titulo: '¿Cancelar las subidas?', html: '<p class="text-sm text-gray-600">Todavía faltan ' + faltan.length + (faltan.length === 1 ? ' archivo' : ' archivos') + '. Lo que ya subió se queda guardado.</p>', aceptar: 'Cancelar subidas', cancelar: 'Seguir subiendo', peligro: true });
        if (!ok) return;
        faltan.filter((t) => ['espera', 'subiendo'].includes(t.estado)).forEach(cancelar);
      }
      cola.length = 0; pintarPanel();
    }
    function dibujarPanel() {
      if (!cola.length) { if (panel) { panel.remove(); panel = null; } return; }
      if (!panel) {
        panel = document.createElement('section');
        panel.className = 'drv-subidas';
        panel.setAttribute('aria-label', 'Subidas');
        document.body.appendChild(panel);
        panel.addEventListener('click', (e) => {
          const b = e.target.closest('[data-s]');
          if (!b) return;
          if (b.dataset.s === 'min') { minimizado = !minimizado; pintarPanel(); }
          if (b.dataset.s === 'cerrar') cerrarPanel();
          if (b.dataset.s === 'cancelar') cancelar(cola.find((t) => t.id === b.dataset.id));
          if (b.dataset.s === 'reintentar') { const t = cola.find((x) => x.id === b.dataset.id); Object.assign(t, { estado: 'espera', enviado: 0, error: null, subida: null }); siguiente(); }
          if (b.dataset.s === 'reintentar-todo') { cola.filter((t) => t.estado === 'error').forEach((t) => Object.assign(t, { estado: 'espera', enviado: 0, error: null, subida: null })); siguiente(); }
          if (b.dataset.s === 'ver') { const t = cola.find((x) => x.id === b.dataset.id); if (t.item) (t.carpeta ? ir('carpeta', t.carpeta) : ir('unidad')); }
        });
      }
      const pendientes = cola.filter((t) => ['espera', 'subiendo'].includes(t.estado)).length, listos = cola.filter((t) => t.estado === 'lista').length, errores = cola.filter((t) => t.estado === 'error').length, omitidas = cola.filter((t) => t.estado === 'omitida').length;
      const titulo = pendientes ? 'Subiendo ' + (cola.length - pendientes + 1) + ' de ' + cola.length : listos + (listos === 1 ? ' subida completa' : ' subidas completas') + (omitidas ? ' · ' + omitidas + ' omitidas' : '') + (errores ? ' · ' + errores + ' con error' : '');
      panel.innerHTML = '<header>' + (pendientes ? '<span class="inline-block size-4 animate-spin rounded-full border-2 border-white/30 border-t-white"></span>' : ico(errores ? 'circle-alert' : 'circle-check', 'size-5')) +
        '<span class="flex-1" aria-live="polite">' + titulo + '</span><button type="button" data-s="min" aria-label="' + (minimizado ? 'Mostrar' : 'Minimizar') + '">' + ico(minimizado ? 'chevron-left' : 'chevron-down') + '</button><button type="button" data-s="cerrar" aria-label="Cerrar">' + ico('x') + '</button></header>' +
        (pendientes ? '<div class="drv-sub-general"><i data-general style="width:' + avanceGeneral() + '%"></i></div>' : '') +
        (errores > 1 && !pendientes ? '<button type="button" class="drv-sub-todo" data-s="reintentar-todo">' + ico('refresh-cw') + 'Reintentar los ' + errores + ' que fallaron</button>' : '') +
        (minimizado ? '' : '<ul>' + filas().map((t) => '<li data-t="' + t.id + '">' + iconoDe({ tipo: 'archivo', clase: claseDe(t.archivo.name), ext: (t.archivo.name.split('.').pop() || '').toLowerCase() }, 'size-6') +
          '<div class="min-w-0 flex-1"><span class="drv-sub-nombre" title="' + esc(t.ruta || t.archivo.name) + '">' + esc(t.archivo.name) + '</span><small>' + textoFila(t) + '</small>' +
          (t.estado === 'subiendo' ? '<div class="drv-sub-barra"><i style="width:' + (t.archivo.size ? (t.enviado / t.archivo.size) * 100 : 0) + '%"></i></div>' : '') + '</div>' +
          (['espera', 'subiendo'].includes(t.estado) ? '<button type="button" class="drv-mas" data-s="cancelar" data-id="' + t.id + '" aria-label="Cancelar">' + ico('x') + '</button>' : '') +
          (t.estado === 'error' ? '<button type="button" class="drv-mas" data-s="reintentar" data-id="' + t.id + '" aria-label="Reintentar">' + ico('refresh-cw') + '</button>' : '') +
          (t.estado === 'lista' ? '<span class="drv-sub-ok">' + ico('circle-check', 'size-5') + '</span>' : '') + '</li>').join('') + (cola.length > FILAS ? '<li class="justify-center text-xs text-gray-500">y ' + (cola.length - FILAS) + ' más</li>' : '') + '</ul>');
    }
    function cancelar(t) { if (!t) return; const antes = t.estado; t.estado = 'cancelada'; if (t.xhr) t.xhr.abort(); if (antes === 'espera') pintarPanel(); }
    const CLASES = { imagen: /^(jpe?g|png|webp|gif|bmp|tiff?|heic|heif|avif|svg)$/, video: /^(mp4|m4v|mov|webm|mkv|avi|wmv|flv|3gp|mpe?g|ts|mts)$/, audio: /^(mp3|m4a|aac|wav|ogg|opus|flac|wma|amr)$/, pdf: /^pdf$/, office: /^(docx?|odt|rtf|xlsx?|ods|csv|pptx?|odp)$/, comprimido: /^(zip|rar|7z|tar|gz)$/ };
    function claseDe(n) { const e = (n.split('.').pop() || '').toLowerCase(); for (const k in CLASES) if (CLASES[k].test(e)) return k; return 'otro'; }
    window.addEventListener('beforeunload', (e) => { if (cola.some((t) => ['espera', 'subiendo'].includes(t.estado))) { e.preventDefault(); e.returnValue = ''; } });
    return { agregar };
  })();

  $('drvFotos').onchange = (e) => { subidas.agregar(Array.from(e.target.files).map((f) => ({ archivo: f }))); e.target.value = ''; };
  $('drvArchivos').onchange = (e) => { subidas.agregar(Array.from(e.target.files).map((f) => ({ archivo: f }))); e.target.value = ''; };
  $('drvCarpetaSubir').onchange = (e) => { subidas.agregar(Array.from(e.target.files).map((f) => ({ archivo: f, ruta: f.webkitRelativePath || null }))); e.target.value = ''; };
  // Pegar fotos o capturas con Ctrl+V.
  document.addEventListener('paste', (e) => {
    if (/input|textarea/i.test((e.target || {}).tagName || '') || !puedeCrear() || hayModal()) return;
    const f = Array.from(e.clipboardData ? e.clipboardData.files : []);
    if (f.length) { e.preventDefault(); subidas.agregar(f.map((x) => ({ archivo: x.name && x.name !== 'image.png' ? x : new File([x], 'Captura ' + new Date().toLocaleString('es-CR').replace(/[/:]/g, '-') + '.png', { type: x.type }) }))); }
  });

  // ───────────── inicio ─────────────
  const inicial = desdeUrl();
  S.vista = inicial.v; S.carpeta = inicial.c || null; S.busqueda = inicial.q || '';
  $('drvBuscar').value = S.busqueda;
  if (A.carpeta) { S.vista = 'carpeta'; S.carpeta = A.carpeta; }
  (async function () {
    // Enlace directo a un archivo (?f=): se abre en su carpeta, para poder pasar al siguiente y volver.
    if (A.archivo) {
      try {
        const d = await api(API + '/items/' + A.archivo);
        if (d.ruta.length) { S.vista = 'carpeta'; S.carpeta = d.ruta[d.ruta.length - 1].id; }
      } catch (e) { aviso(e.message, 'error'); }
    }
    history.replaceState({ v: S.vista, c: S.carpeta, q: S.busqueda }, '', url());
    await cargar();
    if (A.archivo) {
      const lista = ordenados(), k = lista.findIndex((x) => x.id === A.archivo);
      if (k >= 0) visor.abrir(lista, k, opcionesVisor()); else abrirPorId(A.archivo);
    }
  })();
})();
