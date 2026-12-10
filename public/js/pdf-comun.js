/* Mi CV — Herramientas PDF: utilidades compartidas (herramientas y editor). */
(function () {
  'use strict';
  const token = () => (document.querySelector('meta[name="csrf-token"]') || {}).content || '';

  function ico(nombre, clases) {
    const t = document.getElementById('pdf-iconos');
    const svg = t && t.content.querySelector('[data-i="' + nombre + '"] svg');
    if (!svg) return '';
    const c = svg.cloneNode(true);
    c.setAttribute('class', 'jz-icon ' + (clases || 'size-4'));
    c.setAttribute('aria-hidden', 'true');
    return c.outerHTML;
  }

  function esc(t) {
    return String(t == null ? '' : t).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  }

  function peso(bytes) {
    if (!bytes && bytes !== 0) return '';
    if (bytes < 1024) return bytes + ' B';
    if (bytes < 1048576) return (bytes / 1024).toFixed(0) + ' KB';
    return (bytes / 1048576).toFixed(bytes < 10485760 ? 1 : 0).replace('.', ',') + ' MB';
  }

  async function mensajeDe(resp) {
    try {
      const j = await resp.json();
      if (j.message && j.errors) return Object.values(j.errors).flat()[0] || j.message;
      if (j.message) return j.message;
    } catch (e) { /* sin JSON */ }
    if (resp.status === 413) return 'El archivo pesa más de lo que permite el servidor.';
    if (resp.status === 419) return 'La sesión venció. Recargue la página.';
    if (resp.status === 429) return 'Demasiadas solicitudes seguidas. Espere un momento.';
    if (resp.status === 404) return 'El trabajo ya no existe: los archivos se borran a las pocas horas. Vuelva a subirlos.';
    return 'No se pudo completar la operación (error ' + resp.status + ').';
  }

  async function api(url, opciones) {
    const o = Object.assign({ method: 'GET' }, opciones || {});
    const cab = { 'X-CSRF-TOKEN': token(), Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
    if (o.json !== undefined) { cab['Content-Type'] = 'application/json'; o.body = JSON.stringify(o.json); delete o.json; }
    o.headers = Object.assign(cab, o.headers || {});
    o.credentials = 'same-origin';
    const r = await fetch(url, o);
    if (!r.ok) throw new Error(await mensajeDe(r));
    return r.json();
  }

  /** Sube un archivo con progreso real (XHR). */
  function subir(url, archivo, extra, alProgreso) {
    return new Promise(function (ok, mal) {
      const fd = new FormData();
      fd.append('archivo', archivo, archivo.name || 'imagen.png');
      Object.keys(extra || {}).forEach((k) => fd.append(k, extra[k]));
      const x = new XMLHttpRequest();
      x.open('POST', url);
      x.setRequestHeader('X-CSRF-TOKEN', token());
      x.setRequestHeader('Accept', 'application/json');
      x.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
      x.upload.onprogress = (e) => e.lengthComputable && alProgreso && alProgreso(e.loaded / e.total);
      x.onload = async function () {
        if (x.status >= 200 && x.status < 300) { try { ok(JSON.parse(x.responseText)); } catch (e) { mal(new Error('Respuesta no válida del servidor.')); } return; }
        mal(new Error(await mensajeDe(new Response(x.responseText, { status: x.status }))));
      };
      x.onerror = () => mal(new Error('Se perdió la conexión al subir el archivo.'));
      x.send(fd);
    });
  }

  function extension(nombre) {
    const m = /\.([a-z0-9]+)$/i.exec(nombre || '');
    return m ? m[1].toLowerCase() : '';
  }

  window.JzPdf = { ico, esc, peso, api, subir, extension, token };
})();
