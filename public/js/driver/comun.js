/* Mi CV — Driver: utilidades compartidas (panel y enlaces públicos). */
(function () {
  'use strict';
  const token = () => (document.querySelector('meta[name="csrf-token"]') || {}).content || '';

  function ico(nombre, clases) {
    const t = document.getElementById('drv-iconos');
    const svg = t && t.content.querySelector('[data-i="' + nombre + '"] svg');
    if (!svg) return '';
    const c = svg.cloneNode(true);
    c.setAttribute('class', 'jz-icon ' + (clases || 'size-4'));
    c.setAttribute('aria-hidden', 'true');
    return c.outerHTML;
  }

  const esc = (t) => String(t == null ? '' : t).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

  function peso(b) {
    if (b == null) return '';
    const u = ['B', 'KB', 'MB', 'GB', 'TB'];
    let i = 0;
    while (b >= 1024 && i < u.length - 1) { b /= 1024; i++; }
    return (i === 0 ? b : b.toFixed(b < 10 && i > 1 ? 1 : 0)).toString().replace('.', ',') + ' ' + u[i];
  }

  function duracion(s) {
    s = Math.max(0, Math.floor(s || 0));
    const h = Math.floor(s / 3600), m = Math.floor((s % 3600) / 60), x = s % 60;
    return (h ? h + ':' + String(m).padStart(2, '0') : m) + ':' + String(x).padStart(2, '0');
  }

  const fmtFecha = new Intl.DateTimeFormat('es-CR', { day: 'numeric', month: 'short', year: 'numeric' });
  const fmtHora = new Intl.DateTimeFormat('es-CR', { hour: 'numeric', minute: '2-digit' });
  function fecha(iso, completa) {
    if (!iso) return '';
    const d = new Date(iso), ahora = new Date();
    const seg = (ahora - d) / 1000;
    if (!completa) {
      if (seg < 60) return 'Hace un momento';
      if (seg < 3600) return 'Hace ' + Math.floor(seg / 60) + ' min';
      if (d.toDateString() === ahora.toDateString()) return fmtHora.format(d);
      const ayer = new Date(ahora); ayer.setDate(ahora.getDate() - 1);
      if (d.toDateString() === ayer.toDateString()) return 'Ayer';
    }
    return fmtFecha.format(d) + (completa ? ', ' + fmtHora.format(d) : '');
  }

  const ICONO_CLASE = { carpeta: 'folder', imagen: 'file-image', video: 'file-video', audio: 'file-audio', pdf: 'file-text', office: 'file-text', texto: 'file-code', comprimido: 'file-archive', otro: 'file' };
  function iconoDe(item, clases) {
    if (item.tipo === 'carpeta') return ico(item.compartido ? 'folder' : 'folder', 'drv-ico ' + (item.color ? 'drv-c-' + item.color : 'drv-k-carpeta') + ' ' + (clases || ''));
    let n = ICONO_CLASE[item.clase] || 'file';
    if (/^(xls|xlsx|ods|csv)$/.test(item.ext || '')) n = 'file-spreadsheet';
    if (/^(ppt|pptx|odp)$/.test(item.ext || '')) n = 'presentation';
    return ico(n, 'drv-ico drv-k-' + (item.clase || 'otro') + ' drv-k-' + (item.ext || 'x') + ' ' + (clases || ''));
  }
  const NOMBRE_CLASE = { carpeta: 'Carpeta', imagen: 'Imagen', video: 'Video', audio: 'Audio', pdf: 'PDF', office: 'Documento', texto: 'Texto', comprimido: 'Comprimido', otro: 'Archivo' };

  async function mensajeDe(r) {
    try { const j = await r.json(); if (j.errors) return Object.values(j.errors).flat()[0]; if (j.message) return j.message; } catch (e) { /* */ }
    if (r.status === 413) return 'El servidor rechazó el archivo por tamaño (error 413).';
    if (r.status === 419) return 'La sesión venció. Recargue la página.';
    if (r.status === 429) return 'Demasiadas solicitudes seguidas. Espere un momento.';
    if (r.status === 403) return 'No tiene permiso para hacer esto.';
    if (r.status === 404) return 'Ese archivo ya no existe.';
    return 'No se pudo completar (error ' + r.status + ').';
  }

  async function api(url, o) {
    o = Object.assign({ method: 'GET' }, o || {});
    const h = { 'X-CSRF-TOKEN': token(), Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
    if (o.json !== undefined) { h['Content-Type'] = 'application/json'; o.body = JSON.stringify(o.json); delete o.json; }
    o.headers = Object.assign(h, o.headers || {});
    o.credentials = 'same-origin';
    const r = await fetch(url, o);
    if (!r.ok) { const e = new Error(await mensajeDe(r)); e.status = r.status; try { e.datos = await r.clone().json(); } catch (x) { /* */ } throw e; }
    return r.status === 204 ? {} : r.json();
  }

  // Aviso breve abajo al centro (sin bloquear).
  let avisoT;
  function aviso(texto, tipo, accion) {
    let el = document.getElementById('drv-toast');
    if (!el) {
      el = document.createElement('div');
      el.id = 'drv-toast';
      el.setAttribute('role', 'status');
      el.style.cssText = 'position:fixed;left:50%;bottom:24px;transform:translateX(-50%);z-index:100;max-width:min(560px,calc(100vw - 32px));display:none;align-items:center;gap:14px;padding:12px 18px;border-radius:12px;background:#1f2937;color:#fff;font-size:14px;box-shadow:0 10px 30px rgba(0,0,0,.3)';
      document.body.appendChild(el);
    }
    el.style.background = tipo === 'error' ? '#991b1b' : '#1f2937';
    el.innerHTML = '<span>' + esc(texto) + '</span>' + (accion ? '<button type="button" style="font-weight:700;color:#fbbf24;white-space:nowrap">' + esc(accion.texto) + '</button>' : '');
    if (accion) el.querySelector('button').onclick = () => { el.style.display = 'none'; accion.hacer(); };
    el.style.display = 'flex';
    clearTimeout(avisoT);
    avisoT = setTimeout(() => (el.style.display = 'none'), accion ? 7000 : 4000);
  }

  /** Diálogo propio (no usa alert/confirm del navegador). Devuelve una promesa. */
  function dialogo({ titulo, html, aceptar = 'Aceptar', cancelar = 'Cancelar', peligro = false, alAbrir, validar }) {
    return new Promise(function (ok) {
      const m = document.createElement('div');
      m.className = 'drv-modal';
      m.setAttribute('role', 'dialog');
      m.setAttribute('aria-modal', 'true');
      m.innerHTML = '<div><h2>' + esc(titulo) + '</h2><form novalidate>' + (html || '') + '<div class="drv-acciones">' +
        (cancelar ? '<button type="button" class="btn btn-sec" data-no>' + esc(cancelar) + '</button>' : '') +
        '<button type="submit" class="btn ' + (peligro ? 'btn-danger' : 'btn-pri') + '">' + esc(aceptar) + '</button></div></form></div>';
      document.body.appendChild(m);
      const form = m.querySelector('form');
      const previo = document.activeElement;
      const cerrar = (v) => { m.remove(); document.removeEventListener('keydown', tecla, true); if (previo && previo.focus) previo.focus(); ok(v); };
      const tecla = (e) => { if (e.key === 'Escape') { e.stopPropagation(); cerrar(null); } };
      document.addEventListener('keydown', tecla, true);
      m.addEventListener('mousedown', (e) => { if (e.target === m) cerrar(null); });
      const no = m.querySelector('[data-no]');
      if (no) no.onclick = () => cerrar(null);
      form.onsubmit = async (e) => {
        e.preventDefault();
        if (!form.checkValidity()) { form.reportValidity(); return; }
        const datos = Object.fromEntries(new FormData(form).entries());
        if (validar) { const err = await validar(datos, form); if (err === false) return; }
        cerrar(datos);
      };
      if (alAbrir) alAbrir(form, cerrar);
      const primero = form.querySelector('input:not([type=hidden]),select,textarea') || form.querySelector('[type=submit]');
      setTimeout(() => { primero.focus(); if (primero.select && primero.dataset.seleccionar !== undefined) { const v = primero.value, p = v.lastIndexOf('.'); primero.setSelectionRange(0, p > 0 ? p : v.length); } }, 30);
    });
  }

  function copiar(texto) {
    if (navigator.clipboard && window.isSecureContext) return navigator.clipboard.writeText(texto);
    const t = document.createElement('textarea');
    t.value = texto; t.style.position = 'fixed'; t.style.opacity = '0';
    document.body.appendChild(t); t.select();
    try { document.execCommand('copy'); } finally { t.remove(); }
    return Promise.resolve();
  }

  /** Descarga por formulario POST (para el ZIP de varios elementos). */
  function postDescarga(url, campos) {
    const f = document.createElement('form');
    f.method = 'POST'; f.action = url; f.style.display = 'none';
    f.innerHTML = '<input type="hidden" name="_token" value="' + esc(token()) + '">' + Object.entries(campos).map(([k, v]) => [].concat(v).map((x) => '<input type="hidden" name="' + esc(Array.isArray(v) ? k + '[]' : k) + '" value="' + esc(x) + '">').join('')).join('');
    document.body.appendChild(f); f.submit(); setTimeout(() => f.remove(), 1000);
  }

  window.Drv = { ico, esc, peso, duracion, fecha, iconoDe, NOMBRE_CLASE, api, aviso, dialogo, copiar, postDescarga, token };
})();
