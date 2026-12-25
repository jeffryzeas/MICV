/* Selector de diseño del CV: tira rápida, galería con filtros y vista previa.
   En la página del cliente la vista previa es SU currículum con ese diseño; en los demás lugares, el ejemplo. */
(() => {
  'use strict';
  const dialogo = document.getElementById('cv-gallery');
  if (!dialogo) return;
  const $ = (id) => document.getElementById(id);
  const raiz = dialogo.closest('[data-cvs]');
  const fichas = [...dialogo.querySelectorAll('.cv-choice')];
  const lista = $('cv-gallery-list'), buscar = $('cv-design-search'), filtros = [...dialogo.querySelectorAll('[data-filter]')];
  const caja = document.getElementById('generar-cv'); // solo en la página del cliente: permite ver su CV real
  const marco = $('cv-previa-marco'), img = $('cv-previa-img'), hoja = $('cv-previa-hoja'), cargando = $('cv-previa-cargando'), colores = $('cv-previa-colores');
  const FIJOS = ['clasico', 'carta', 'ats']; // conservan sus propios colores
  let filtro = 'todos', viendo = null, paleta = null, paletaAMano = false, espera = null;

  const normal = (s) => String(s).normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
  const radio = (f) => f.querySelector('input[name=diseno]');
  const actual = () => fichas.find((f) => radio(f).checked) || null;
  const visibles = () => fichas.filter((f) => !f.hidden);
  const ficha = (k) => fichas.find((f) => f.dataset.clave === k);
  const radiosPaleta = () => [...(caja || raiz.closest('form') || document).querySelectorAll('input[type=radio][name=paleta]')];
  const paletaElegida = () => (radiosPaleta().find((r) => r.checked) || {}).value || '';
  const paletaDe = (f) => paleta || (!paletaAMano && f.dataset.paleta) || paletaElegida();

  function pintarElegido() {
    const a = actual();
    fichas.forEach((f) => { const si = f === a; f.classList.toggle('sel', si); f.querySelector('[data-selected]').hidden = !si; });
    $('cv-selected-name').textContent = a ? a.dataset.title : '';
    $('cv-ats-note').hidden = !a || a.dataset.clave !== 'ats';
    raiz.querySelectorAll('[data-rapido]').forEach((b) => b.setAttribute('aria-pressed', String(!!a && b.dataset.rapido === a.dataset.clave)));
  }
  function filtrar() {
    const t = normal(buscar.value.trim());
    fichas.forEach((f) => { f.hidden = !((filtro === 'todos' || f.dataset.filtros.split(' ').includes(filtro)) && (!t || normal(f.dataset.title + ' ' + f.dataset.description).includes(t))); });
    filtros.forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.filter === filtro)));
    $('cv-no-results').hidden = visibles().length > 0;
    lista.scrollTop = 0;
  }

  // ── vista previa
  function escalar() { marco.style.transform = 'scale(' + hoja.clientWidth / 816 + ') translate(-48px,-24px)'; /* sin el margen gris de la página */ }
  function cargarPrevia() {
    const f = viendo;
    if (!f) return;
    img.src = f.dataset.grande;
    img.hidden = false;
    marco.hidden = true;
    if (!caja || !caja.dataset.vista) return;
    cargando.hidden = false;
    clearTimeout(espera);
    espera = setTimeout(() => {
      const idioma = (caja.querySelector('input[name=idioma]:checked') || {}).value || 'es';
      const p = new URLSearchParams({ diseno: f.dataset.clave, idioma, foto: f.dataset.clave === 'ats' ? '0' : '1' });
      if (!FIJOS.includes(f.dataset.clave) && paletaDe(f)) p.set('paleta', paletaDe(f));
      marco.onload = () => { if (viendo !== f) return; escalar(); marco.hidden = false; img.hidden = true; cargando.hidden = true; };
      marco.src = caja.dataset.vista + '?' + p;
    }, 180);
  }
  function pintarColores() {
    const radios = radiosPaleta(), fijo = !viendo || FIJOS.includes(viendo.dataset.clave);
    colores.hidden = !radios.length || fijo;
    if (colores.hidden) return;
    const marcada = paletaDe(viendo);
    colores.replaceChildren(...radios.map((r) => {
      const muestra = r.parentElement.querySelector('span[style]'), b = document.createElement('button');
      b.type = 'button';
      b.style.background = muestra ? muestra.style.background : '#ccc';
      b.title = r.parentElement.title || r.value;
      b.setAttribute('aria-label', 'Color ' + b.title);
      b.setAttribute('aria-pressed', String(r.value === marcada));
      b.onclick = () => { paleta = r.value; pintarColores(); cargarPrevia(); };
      return b;
    }));
  }
  function centrar(f) { lista.scrollTop += f.getBoundingClientRect().top - lista.getBoundingClientRect().top - (lista.clientHeight - f.offsetHeight) / 2; }
  function ver(f, abrirHoja) {
    if (!f) return;
    viendo = f;
    fichas.forEach((x) => x.classList.toggle('viendo', x === f));
    $('cv-previa-nombre').textContent = f.dataset.title;
    $('cv-previa-texto').textContent = f.dataset.description;
    $('cv-usar').querySelector('span').textContent = f === actual() && !paleta ? 'Seguir con este' : 'Usar este diseño';
    if (abrirHoja) dialogo.classList.add('viendo-hoja'); // en el celular la vista previa ocupa la pantalla
    pintarColores();
    cargarPrevia();
  }
  function paso(d) {
    const v = visibles(), i = v.indexOf(viendo), n = v[(i + d + v.length) % v.length];
    if (!n) return;
    ver(n);
    centrar(n);
  }

  // ── aplicar
  function usar(f, pal) {
    if (!f) return;
    const color = pal || (!paletaAMano && f.dataset.paleta) || '';
    const r = radiosPaleta().find((x) => x.value === color);
    if (r && !FIJOS.includes(f.dataset.clave)) { r.disabled = false; r.checked = true; }
    if (pal) paletaAMano = true;
    const e = radio(f);
    e.checked = true;
    e.dispatchEvent(new Event('change', { bubbles: true }));
    pintarElegido();
  }

  $('cv-open-gallery').onclick = () => {
    paleta = null; filtro = 'todos'; buscar.value = '';
    filtrar();
    dialogo.classList.remove('viendo-hoja');
    dialogo.showModal();
    document.body.style.overflow = 'hidden';
    ver(actual() || fichas[0]);
    centrar(actual() || fichas[0]);
  };
  dialogo.addEventListener('close', () => { document.body.style.overflow = ''; marco.src = 'about:blank'; $('cv-open-gallery').focus({ preventScroll: true }); });
  dialogo.addEventListener('click', (e) => { if (e.target === dialogo) dialogo.close(); });
  dialogo.addEventListener('cancel', (e) => { if (dialogo.classList.contains('viendo-hoja') && matchMedia('(max-width:899px)').matches) { e.preventDefault(); dialogo.classList.remove('viendo-hoja'); } });
  dialogo.addEventListener('keydown', (e) => {
    if (e.key === 'Enter' && e.target === buscar) { e.preventDefault(); ver(visibles()[0]); }
    if (e.target !== buscar && (e.key === 'ArrowLeft' || e.key === 'ArrowRight')) { e.preventDefault(); paso(e.key === 'ArrowLeft' ? -1 : 1); }
  });
  $('cv-close-gallery').onclick = () => dialogo.close();
  $('cv-previa-volver').onclick = () => dialogo.classList.remove('viendo-hoja');
  $('cv-usar').onclick = () => { usar(viendo, paleta); dialogo.close(); };
  dialogo.querySelectorAll('[data-paso]').forEach((b) => (b.onclick = () => paso(+b.dataset.paso)));
  filtros.forEach((b) => (b.onclick = () => { filtro = b.dataset.filter; filtrar(); }));
  buscar.addEventListener('input', filtrar);
  fichas.forEach((f) => {
    const b = f.querySelector('[data-ver]');
    b.onclick = () => ver(f, true);
    b.ondblclick = () => { usar(f, paleta); dialogo.close(); };
  });
  raiz.querySelectorAll('[data-rapido]').forEach((b) => (b.onclick = () => usar(ficha(b.dataset.rapido))));
  radiosPaleta().forEach((r) => r.addEventListener('click', () => { paletaAMano = true; }));
  window.addEventListener('resize', escalar);
  pintarElegido();
})();
