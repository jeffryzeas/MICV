/* Módulos de iglesia: buscador de miembros, documento en tiempo real, diálogos y textos sugeridos. */
(function () {
  const csrf = document.querySelector('meta[name="csrf-token"]').content;
  const esc = (t) => { const d = document.createElement('div'); d.textContent = t == null ? '' : t; return d.innerHTML; };
  const espera = (f, ms) => { let t; return (...a) => { clearTimeout(t); t = setTimeout(() => f(...a), ms); }; };

  // Diálogos
  document.addEventListener('click', (e) => {
    const a = e.target.closest('[data-abrir]'), c = e.target.closest('[data-cerrar]');
    if (a) document.getElementById(a.dataset.abrir).showModal();
    if (c) c.closest('dialog').close();
    const k = e.target.closest('[data-copiar]');
    if (k) navigator.clipboard.writeText(k.dataset.copiar).then(() => { if (window.Swal) Swal.fire({ toast: true, position: 'top', icon: 'success', title: 'Copiado', timer: 1500, showConfirmButton: false }); });
    const o = e.target.closest('[data-otra-fila]');
    if (o) {
      const caja = o.parentElement.querySelector('[data-filas]'), n = Date.now();
      const f = caja.lastElementChild.cloneNode(true);
      f.querySelectorAll('input').forEach((i) => { i.name = i.name.replace(/\[\d+\]/, '[' + n + ']'); i.value = ''; i.id += 'x'; });
      f.querySelectorAll('label').forEach((l) => { l.htmlFor += 'x'; });
      caja.append(f); f.querySelectorAll('[data-persona]').forEach(persona); f.querySelector('input:not([type=hidden])').focus();
    }
    const q = e.target.closest('[data-quitar-fila]');
    if (q) {
      const f = q.closest('[data-fila]');
      if (f.parentElement.children.length > 1) f.remove(); else f.querySelectorAll('input').forEach((i) => { i.value = ''; });
      document.dispatchEvent(new Event('igl:filas'));
    }
  });

  // Preguntas antes de borrar, cerrar o anular
  document.addEventListener('submit', async (e) => {
    const f = e.target, b = e.submitter;
    const texto = (b && b.dataset.seguro) || f.dataset.pregunta, motivo = f.dataset.motivo;
    if ((!texto && !motivo) || f.dataset.listo === '1') return;
    e.preventDefault(); e.stopImmediatePropagation();
    const r = await Swal.fire(Object.assign({ showCancelButton: true, cancelButtonText: 'Cancelar', confirmButtonColor: '#0B3C74' },
      motivo ? { title: motivo, input: 'text', inputAttributes: { maxlength: 255 }, confirmButtonText: f.dataset.boton || 'Anular', inputValidator: (v) => (v.trim() ? undefined : 'Escriba el motivo') } : { text: texto, icon: 'question', confirmButtonText: 'Sí' }));
    if (!r.isConfirmed) return;
    if (motivo) f.querySelector('[name=motivo]').value = r.value.trim();
    f.dataset.listo = '1';
    if (b && b.name) f.requestSubmit(b); else f.requestSubmit();
  }, true);

  // Buscador de personas
  function persona(c) {
    const id = c.querySelector('[data-id]'), t = c.querySelector('input[type=text]'), l = c.querySelector('[data-lista]'), n = c.querySelector('[data-nota]'), x = c.querySelector('[data-quitar]');
    let turno = 0, activo = -1;
    const cerrar = () => { l.hidden = true; t.setAttribute('aria-expanded', 'false'); activo = -1; };
    const poner = (p) => {
      id.value = p ? p.id : ''; if (p) t.value = p.nombre;
      n.textContent = p ? 'Registrado: ' + p.nota : n.dataset.vacia || ''; n.className = 'mt-1.5 text-xs ' + (p ? 'text-emerald-700 dark:text-emerald-300' : 'text-gray-500'); x.hidden = !p; cerrar();
      if (c.dataset.libre === undefined) t.setCustomValidity(p || !t.value ? '' : 'Elija a la persona de la lista.');
      id.dispatchEvent(new Event('change', { bubbles: true }));
      if (p) c.dispatchEvent(new CustomEvent('igl:persona', { bubbles: true, detail: p }));
    };
    if (!id.value) { x.hidden = true; n.textContent = n.dataset.vacia || ''; n.className = 'mt-1.5 text-xs text-gray-500'; }
    const buscar = espera(async () => {
      const q = t.value.trim(), yo = ++turno;
      if (q.length < 2) return cerrar();
      const r = await fetch(c.dataset.persona + '?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' } }).then((r) => r.json()).catch(() => []);
      if (yo !== turno || !Array.isArray(r)) return;
      l.innerHTML = r.map((p, i) => '<button type="button" data-i="' + i + '"><b>' + esc(p.nombre) + '</b><small>' + esc(p.nota) + '</small></button>').join('') || '<p>' + (c.dataset.libre !== undefined ? 'No está registrado: se guardará el nombre como lo escribió.' : 'No aparece nadie con ese nombre.') + '</p>';
      l.hidden = false; t.setAttribute('aria-expanded', 'true');
      l.querySelectorAll('button').forEach((b) => { b.onmousedown = (e) => { e.preventDefault(); poner(r[+b.dataset.i]); }; });
    }, 220);
    t.addEventListener('input', () => { const v = t.value; if (id.value) { poner(null); t.value = v; } if (c.dataset.libre === undefined) t.setCustomValidity(v ? 'Elija a la persona de la lista.' : ''); buscar(); });
    t.addEventListener('keydown', (e) => {
      const b = [...l.querySelectorAll('button')]; if (l.hidden || !b.length) return;
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); activo = (activo + (e.key === 'ArrowDown' ? 1 : -1) + b.length) % b.length; b.forEach((y, i) => y.classList.toggle('activo', i === activo)); }
      if (e.key === 'Enter') { e.preventDefault(); b[Math.max(0, activo)].dispatchEvent(new MouseEvent('mousedown')); }
      if (e.key === 'Escape') cerrar();
    });
    t.addEventListener('blur', () => setTimeout(cerrar, 150));
    x.onclick = () => { t.value = ''; poner(null); t.focus(); };
  }
  document.querySelectorAll('[data-persona]').forEach(persona);
  // Al elegir a alguien se llena lo que ya se sabe de él, sin borrar lo escrito.
  document.addEventListener('igl:persona', (e) => {
    const p = e.detail, f = e.target.closest('form'); if (!f) return;
    for (const [k, v] of Object.entries(p.llenar || {})) { const i = f.querySelector('[name="' + k + '"]'); if (i && !i.value && v) i.value = v; }
    const d = e.target.dataset.doc && f.querySelector('[name="' + e.target.dataset.doc + '"]'); if (d && p.documento) d.value = p.documento;
  });

  // Fotos: cámara, galería o arrastrar. Se achican aquí para que suban rápido con datos del teléfono.
  async function achicar(f) {
    try {
      const b = await createImageBitmap(f, { imageOrientation: 'from-image' }), k = Math.min(1, 1600 / Math.max(b.width, b.height));
      if (k === 1 && f.size < 1.5e6) return f;
      const c = document.createElement('canvas'); c.width = Math.round(b.width * k); c.height = Math.round(b.height * k); c.getContext('2d').drawImage(b, 0, 0, c.width, c.height);
      const j = await new Promise((r) => c.toBlob(r, 'image/jpeg', 0.88));
      return j ? new File([j], 'foto.jpg', { type: 'image/jpeg' }) : f;
    } catch { return f; }
  }
  document.querySelectorAll('[data-foto-campo]').forEach((c) => {
    const final = c.querySelector('[data-foto-final]'), vista = c.querySelector('[data-foto-vista]');
    const usar = async (f) => {
      if (!f || !/^image\//.test(f.type || 'image/')) return;
      const d = new DataTransfer(); d.items.add(await achicar(f)); final.files = d.files;
      const q = c.querySelector('[name^=quitar_]'); if (q) q.checked = false;
      if (vista) { const im = new Image(); im.src = URL.createObjectURL(final.files[0]); im.alt = ''; vista.replaceChildren(im); }
      if (c.dataset.fotoEnviar !== undefined) { c.style.opacity = '.55'; c.requestSubmit(); }
    };
    c.querySelectorAll('[data-foto-elegir]').forEach((i) => i.addEventListener('change', () => { usar(i.files[0]); i.value = ''; }));
    ['dragover', 'dragleave', 'drop'].forEach((t) => c.addEventListener(t, (e) => { e.preventDefault(); c.classList.toggle('encima', t === 'dragover'); if (t === 'drop') usar(e.dataTransfer.files[0]); }));
  });

  // Documento en tiempo real: las mismas reglas de Mi CV, y llena lo que el documento ya dice
  document.querySelectorAll('[data-doc-numero]').forEach((num) => {
    const D = window.IGL_DOC, f = num.closest('form'), caja = (num.closest('[data-doc-caja]') || num.closest('div').parentElement).querySelector('[data-doc-estado]') || f.querySelector('[data-doc-estado]');
    const pais = f.querySelector('[data-doc-pais]'), tipo = f.querySelector('[data-doc-tipo]'), nace = [...f.querySelectorAll('[data-doc-nace]')].map((i) => i.closest('div'));
    const nac = f.querySelector('[name=fecha_nacimiento]'), lugar = f.querySelector('[name=lugar_nacimiento]'), sin = f.querySelector('[data-doc-sin]'), cajaNum = num.closest('[data-doc-caja]');
    const cual = () => num.dataset.docFijo || tipo.value;
    let turno = 0;
    // Con cédula no se pregunta cuándo ni dónde nació; sin documento, no se pide número.
    const mostrar = () => {
      if (!tipo) return;
      const t = tipo.value;
      nace.forEach((d) => { d.hidden = t === 'cedula'; });
      if (cajaNum) cajaNum.hidden = !t; if (sin) sin.hidden = !!t;
      if (!t) { num.value = ''; caja.className = 'live-status'; }
      const a = f.querySelector('[data-doc-ayuda]'); if (a) a.textContent = D.ayuda[t] || '';
    };
    const revisar = async () => {
      const yo = ++turno;
      if (!num.value.trim() || !cual()) { caja.className = 'live-status'; return; }
      const r = await fetch(D.url, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf }, body: JSON.stringify({ tipo_documento: cual(), numero_documento: num.value, ignorar: num.dataset.ignorar || 0 }) }).then((r) => (r.ok ? r.json() : null)).catch(() => null);
      if (yo !== turno) return;
      if (!r || r.vacio) { caja.className = 'live-status show err'; caja.textContent = 'No se pudo comprobar el documento ahora. Se revisará al guardar.'; return; }
      const v = r.cedula || r.cr || {}; let clase = v.valida ? 'ok' : 'err', html;
      const donde = [...new Set([v.municipio, v.departamento].filter(Boolean))].join(', ');
      const fecha = v.fecha_nacimiento ? v.fecha_nacimiento.split('-').reverse().join('/') : '';
      const anios = v.fecha_nacimiento ? Math.floor((Date.now() - new Date(v.fecha_nacimiento)) / 31557600000) : null;
      const nombre = r.cedula ? 'Cédula' : 'Número';
      if (v.valida) html = '<b>' + nombre + (r.cedula ? ' válida' : ' válido') + '</b>' + (fecha ? '<br>Nació el ' + esc(fecha) + (donde ? ' en ' + esc(donde) : '') + ' · ' + anios + ' años' : (v.resumen ? ' · ' + esc(v.resumen) : ''));
      else html = '<b>' + nombre + (r.cedula ? ' inválida' : ' inválido') + '</b>: ' + esc((v.errores || []).join(' · '));
      if (v.valida && nac && v.fecha_nacimiento && nac.value !== v.fecha_nacimiento) { nac.value = v.fecha_nacimiento; nac.dispatchEvent(new Event('change', { bubbles: true })); }
      if (v.valida && lugar && donde) lugar.value = donde;
      if (v.valida && r.numero_ui && document.activeElement !== num) num.value = r.numero_ui;
      if (r.iglesia) {
        clase = 'err'; html += '<br><b>Ya está registrado:</b> ' + esc(r.iglesia.nombre) + ' (' + esc(r.iglesia.codigo) + '), ' + esc(r.iglesia.estado.toLowerCase()) + ' de ' + esc(r.iglesia.en) + '.' + (r.iglesia.url ? ' <a class="underline" href="' + esc(r.iglesia.url) + '">Ver su ficha</a>' : '');
        if (num.dataset.usarExistente !== undefined) { clase = 'ok'; html += '<br>Al guardar se usará su ficha; no hace falta llenar lo demás.'; f.querySelectorAll('[data-si-nuevo] [required]').forEach((i) => { i.required = false; }); }
      } else if (v.valida && r.cliente) {
        const c = r.cliente, m = { primer_nombre: 0, segundo_nombre: 0, primer_apellido: 0, segundo_apellido: 0, telefono: 0, correo: 0, direccion: 0, obrero_telefono: 'telefono', obrero_direccion: 'direccion' };
        Object.keys(m).forEach((k) => { const i = f.querySelector('[name=' + k + ']'), val = c[m[k] || k]; if (i && !i.value && val) i.value = val; });
      }
      caja.className = 'live-status show ' + clase; caja.innerHTML = html;
    };
    const luego = espera(revisar, 400);
    num.addEventListener('input', () => { if (cual() === 'cedula') { const v = num.value.toUpperCase().replace(/[^0-9A-Z]/g, '').slice(0, 14), al = num.selectionStart === num.value.length; if (al) num.value = [v.slice(0, 3), v.slice(3, 9), v.slice(9)].filter(Boolean).join('-'); } luego(); });
    num.addEventListener('blur', luego);
    if (tipo) {
      tipo.addEventListener('change', () => { mostrar(); luego(); });
      pais.addEventListener('change', () => { const d = D.paises[pais.value].documentos; tipo.innerHTML = '<option value="">Sin documento</option>' + Object.keys(d).map((k) => '<option value="' + k + '">' + esc(d[k]) + '</option>').join(''); tipo.selectedIndex = 1; mostrar(); luego(); });
      mostrar();
    }
    if (num.value) revisar();
  });

  // Campos que solo aparecen según lo elegido: data-si="campo=valor1|valor2"
  document.querySelectorAll('form').forEach((f) => {
    const l = [...f.querySelectorAll('[data-si]')]; if (!l.length) return;
    const ver = () => l.forEach((x) => {
      const ok = x.dataset.si.split('&').every((r) => { const [n, vs] = r.split('='), i = f.elements[n]; const v = i ? (i instanceof RadioNodeList ? ([...i].some((z) => z.type === 'checkbox') ? ([...i].some((z) => z.type === 'checkbox' && z.checked) ? '1' : '') : i.value) : i.type === 'checkbox' ? (i.checked ? '1' : '') : i.value) : ''; return vs.split('|').some((z) => (z.endsWith('*') ? v.toLowerCase().startsWith(z.slice(0, -1)) : v === z)); });
      x.hidden = !ok; x.querySelectorAll('input,select,textarea').forEach((i) => { i.disabled = !ok; });
    });
    f.addEventListener('change', ver); ver();
  });

  // Filtros: se aplican al elegir; el texto, al dejar de escribir
  document.querySelectorAll('[data-auto]').forEach((f) => {
    const enviar = () => { [...f.elements].forEach((i) => { if (i.name && !i.value) i.disabled = true; }); f.requestSubmit(); };
    f.addEventListener('change', (e) => { if (e.target.name !== 'q') enviar(); });
  });

  // Estado que corresponde según lo que se marcó (se puede cambiar)
  const est = document.querySelector('[data-estado-sugerido]');
  if (est) {
    const f = est.closest('form'); let tocado = false;
    est.querySelectorAll('input').forEach((i) => i.addEventListener('change', (e) => { if (e.isTrusted) tocado = true; }));
    const v = (n) => { const i = f.elements[n]; return i ? i.value : ''; };
    f.addEventListener('change', (e) => {
      if (tocado || !['bautizado_en', 'estado_civil'].includes(e.target.name) || v('estado') === 'amigo') return;
      const q = v('bautizado_en') ? 'activo' : /^uni/i.test(v('estado_civil')) ? 'pasivo' : null, r = q && est.querySelector('[value=' + q + ']');
      if (r && !r.checked) { r.checked = true; est.querySelector('[data-porque]').textContent = q === 'activo' ? 'Se marcó «Activo» porque está bautizado.' : 'Se marcó «Pasivo» porque vive en unión libre.'; }
    });
  }

  // Clase que corresponde por la edad
  const cl = document.querySelector('[data-clase-edad]');
  if (cl) {
    const nac = cl.form.elements.fecha_nacimiento; let tocado = !!cl.value;
    cl.addEventListener('change', (e) => { if (e.isTrusted) tocado = true; });
    const poner = () => {
      if (tocado || !nac.value) return;
      const e = Math.floor((Date.now() - new Date(nac.value)) / 31557600000), campo = cl.form.elements.campo_id ? cl.form.elements.campo_id.value : null;
      const o = [...cl.options].find((x) => x.dataset.desde !== undefined && e >= +(x.dataset.desde || 0) && e <= +(x.dataset.hasta || 17) && (campo === null || x.dataset.campo === campo));
      cl.value = o ? o.value : '';
    };
    cl.form.addEventListener('change', poner); poner();
  }

  // Dinero: total de los renglones y cuánto hay en el fondo del que sale
  const din = document.querySelector('[data-dinero]');
  if (din) {
    const S = JSON.parse(din.dataset.dinero), v = (n) => { const i = din.elements[n]; return i && !i.disabled ? (i instanceof RadioNodeList ? i.value : i.value) : ''; }, monto = din.elements.monto, aviso = din.querySelector('[data-saldo]');
    const num = (n) => Number(n).toLocaleString('es-NI', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const calc = () => {
      let t = 0, hay = false;
      din.querySelectorAll('[data-fila]').forEach((f) => { const c = f.querySelector('[name$="[c]"]'), p = f.querySelector('[name$="[p]"]'); if (p && p.value) { hay = true; t += (+c.value || 1) * +p.value; } });
      if (hay && monto) { monto.value = t.toFixed(2); monto.readOnly = true; } else if (monto) monto.readOnly = false;
      if (!aviso) return;
      const tipo = v('tipo'), de = v('sale_de') || 'iglesia', rec = de.startsWith('r') ? de.slice(1) : '0', dir = de.startsWith('d') ? de.slice(1) : '0';
      const fondo = tipo === 'entrega_pastor' || (tipo === 'presbiterio' && v('fondo') === 'pastor') ? 'pastor' : rec !== '0' ? 'recaudo' : dir !== '0' ? 'directiva' : 'iglesia';
      const o = din.querySelector('[name=sale_de]') && din.querySelector('[name=sale_de]').selectedOptions[0], campo = o && de !== 'iglesia' ? o.dataset.campo || '0' : v('campo_id') || din.dataset.campo || '0';
      const s = S[[v('moneda'), fondo, campo, dir, rec].join('|')] || 0, mal = +monto.value > s;
      aviso.className = 'w2 ig-dicho' + (mal ? ' !bg-red-50 !text-red-800 dark:!bg-red-950 dark:!text-red-200' : '');
      aviso.querySelector('span').innerHTML = 'Hay <b>' + esc(v('moneda')) + ' ' + num(s) + '</b> en ese fondo.' + (mal ? ' No alcanza para este monto.' : +monto.value ? ' Quedarán ' + num(s - monto.value) + '.' : '');
    };
    din.addEventListener('input', calc); din.addEventListener('change', calc); document.addEventListener('igl:filas', calc); calc();
  }

  // Pasar lista: conteo en vivo, buscador y «marcar todos»
  const pl = document.querySelector('[data-pasar-lista]');
  if (pl) {
    const c = (q) => pl.querySelector(q), n = (x) => Math.max(0, parseInt(c('[name=' + x + ']').value, 10) || 0);
    const contar = () => { const p = pl.querySelectorAll('.ig-marca input:checked').length, vi = n('visitas'), am = n('amigos'); c('[data-c=p]').textContent = p; c('[data-c=v]').textContent = vi; c('[data-c=a]').textContent = am; c('[data-c=t]').textContent = p + vi + am; };
    pl.addEventListener('input', contar); contar();
    pl.querySelectorAll('[data-suma]').forEach((b) => { b.onclick = () => { const i = b.parentElement.querySelector('input'); i.value = Math.max(0, (+i.value || 0) + +b.dataset.suma); contar(); }; });
    const limpio = (t) => t.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
    c('[data-buscar]').oninput = (e) => { const q = limpio(e.target.value); pl.querySelectorAll('.ig-marca').forEach((m) => { m.hidden = !limpio(m.textContent).includes(q); }); };
    pl.querySelectorAll('[data-todos-de]').forEach((b) => { b.onclick = () => { const l = [...b.closest('section').querySelectorAll('.ig-marca:not([hidden]) input')], on = l.some((i) => !i.checked); l.forEach((i) => { i.checked = on; }); contar(); }; });
    let cambio = false; pl.addEventListener('change', () => { cambio = true; }); pl.addEventListener('submit', () => { cambio = false; });
    addEventListener('beforeunload', (e) => { if (cambio) e.preventDefault(); });
  }

  // Recaudo: quién tiene cuota y cuánto le toca a cada uno
  const re = document.querySelector('[data-cuotas]');
  if (re) {
    const filas = [...re.querySelectorAll('[data-m]')], meta = re.elements.meta;
    const calc = () => {
      const l = filas.filter((f) => f.querySelector('[type=checkbox]').checked), fijas = l.map((f) => +f.querySelector('[type=number]').value || 0), pareja = l.length ? Math.ceil((+meta.value || 0) / l.length * 100) / 100 : 0;
      filas.forEach((f) => { const i = f.querySelector('[type=number]'); i.disabled = !f.querySelector('[type=checkbox]').checked; i.placeholder = pareja ? pareja.toFixed(2) : ''; });
      re.querySelector('[data-resumen]').textContent = l.length ? l.length + (l.length === 1 ? ' persona' : ' personas') + ' con cuota · suman ' + fijas.reduce((a, x) => a + (x || pareja), 0).toLocaleString('es-NI', { minimumFractionDigits: 2 }) : 'Nadie tiene cuota: será un aporte voluntario.';
    };
    re.addEventListener('input', calc); re.addEventListener('change', calc);
    re.querySelectorAll('[data-marcar]').forEach((b) => { b.onclick = () => { const q = b.dataset.marcar.split(','); filas.forEach((f) => { f.querySelector('[type=checkbox]').checked = b.dataset.marcar === 'todos' || q.includes(f.dataset.m) || q.includes(f.dataset.estado); }); calc(); }; });
    calc();
  }

  // Texto sugerido de cartas y certificados (no pisa lo que la persona cambió)
  const f = document.querySelector('[data-redactar]');
  if (f) {
    const cuerpo = f.querySelector('[data-cuerpo]'); let sugerido = null, turno = 0;
    const pedir = async (forzar) => {
      const yo = ++turno;
      const r = await fetch(f.dataset.redactar, { method: 'POST', body: new FormData(f), headers: { Accept: 'application/json' } }).then((r) => (r.ok ? r.json() : null)).catch(() => null);
      if (yo !== turno || !r) return;
      if (forzar || !cuerpo.value.trim() || cuerpo.value === sugerido) cuerpo.value = r.texto;
      sugerido = r.texto;
    };
    const luego = espera(() => pedir(false), 350);
    ['input', 'change'].forEach((ev) => f.addEventListener(ev, (e) => { if (/^(miembro_id|ceremonia_id|directiva_id|motivo|cuando|donde|predicador)$/.test(e.target.name)) luego(); }));
    f.querySelector('[data-rehacer]').onclick = () => pedir(true);
    pedir(false);
  }
})();
