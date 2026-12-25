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
      caja.append(f); f.querySelector('input').focus();
    }
  });

  // Preguntas antes de borrar, cerrar o anular
  document.addEventListener('submit', async (e) => {
    const f = e.target, b = e.submitter;
    const texto = (b && b.dataset.seguro) || f.dataset.pregunta, motivo = f.dataset.motivo;
    if ((!texto && !motivo) || f.dataset.listo === '1') return;
    e.preventDefault(); e.stopImmediatePropagation();
    const r = await Swal.fire(Object.assign({ showCancelButton: true, cancelButtonText: 'Cancelar', confirmButtonColor: '#0B3C74' },
      motivo ? { title: motivo, input: 'text', inputAttributes: { maxlength: 255 }, confirmButtonText: 'Anular', inputValidator: (v) => (v.trim() ? undefined : 'Escriba el motivo') } : { text: texto, icon: 'question', confirmButtonText: 'Sí' }));
    if (!r.isConfirmed) return;
    if (motivo) f.querySelector('[name=motivo]').value = r.value.trim();
    f.dataset.listo = '1';
    if (b && b.name) f.requestSubmit(b); else f.requestSubmit();
  }, true);

  // Buscador de miembros
  document.querySelectorAll('[data-persona]').forEach((c) => {
    const id = c.querySelector('[data-id]'), t = c.querySelector('input[type=text]'), l = c.querySelector('[data-lista]'), n = c.querySelector('[data-nota]'), x = c.querySelector('[data-quitar]');
    let turno = 0, activo = -1;
    const cerrar = () => { l.hidden = true; t.setAttribute('aria-expanded', 'false'); activo = -1; };
    const poner = (p) => {
      id.value = p ? p.id : ''; if (p) t.value = p.nombre;
      n.textContent = p ? 'Miembro ' + p.nota : n.dataset.vacia || ''; n.className = 'mt-1.5 text-xs ' + (p ? 'text-emerald-700' : 'text-gray-500'); x.hidden = !p; cerrar();
      if (c.dataset.libre === undefined) t.setCustomValidity(p || !t.value ? '' : 'Elija a la persona de la lista.');
      id.dispatchEvent(new Event('change', { bubbles: true }));
    };
    const buscar = espera(async () => {
      const q = t.value.trim(), yo = ++turno;
      if (q.length < 2) return cerrar();
      const r = await fetch(c.dataset.persona + '?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' } }).then((r) => r.json()).catch(() => []);
      if (yo !== turno || !Array.isArray(r)) return;
      l.innerHTML = r.map((p, i) => '<button type="button" data-i="' + i + '"><b>' + esc(p.nombre) + '</b><small>' + esc(p.nota) + '</small></button>').join('') || '<p>' + (c.dataset.libre !== undefined ? 'No es miembro: se guardará el nombre como lo escribió.' : 'No aparece ningún miembro con ese nombre.') + '</p>';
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
  });

  // Foto: vista previa
  document.querySelectorAll('[data-foto-elegir]').forEach((i) => i.addEventListener('change', () => {
    if (!i.files[0]) return;
    const im = new Image(); im.src = URL.createObjectURL(i.files[0]); im.className = 'size-full object-cover';
    i.closest('[data-foto-campo]').querySelector('[data-foto-vista]').replaceChildren(im);
  }));

  // Documento en tiempo real: las mismas reglas de Mi CV
  const num = document.querySelector('[data-doc-numero]'), D = window.IGL_DOC;
  if (num && D) {
    const pais = document.querySelector('[data-doc-pais]'), tipo = document.querySelector('[data-doc-tipo]'), caja = document.querySelector('[data-doc-estado]'), nac = document.querySelector('[data-doc-nacimiento]') || document.querySelector('[name=fecha_nacimiento]');
    const cual = () => num.dataset.docFijo || tipo.value;
    let turno = 0;
    const revisar = async () => {
      const yo = ++turno;
      if (!num.value.trim()) { caja.className = 'live-status'; return; }
      const r = await fetch(D.url, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf }, body: JSON.stringify({ tipo_documento: cual(), numero_documento: num.value }) }).then((r) => (r.ok ? r.json() : null)).catch(() => null);
      if (yo !== turno) return;
      if (!r || r.vacio) { caja.className = 'live-status show err'; caja.textContent = 'No se pudo comprobar el documento ahora. Se revisará al guardar.'; return; }
      const v = r.cedula || r.cr || {}; let clase = v.valida ? 'ok' : 'err', html;
      if (r.cedula) html = v.valida ? '<b>Cédula válida</b> · ' + esc([v.municipio, v.departamento].filter(Boolean).join(' / ')) + (v.edad != null ? ' · ' + v.edad + ' años' : '') : '<b>Cédula inválida</b>: ' + esc((v.errores || []).join(' · '));
      else html = v.valida ? '<b>Número válido</b>' + (v.resumen ? ' · ' + esc(v.resumen) : '') : '<b>Número inválido</b>: ' + esc((v.errores || []).join(' · '));
      if (v.valida && nac && v.fecha_nacimiento) nac.value = v.fecha_nacimiento;
      const c = r.cliente;
      if (v.valida && r.existe && num.dataset.sinExiste === undefined && String(c && c.id) !== num.dataset.ignorar) {
        clase = 'warn'; html += '<br><b>Ya está en Mi CV</b>' + (c ? ': ' + esc(c.nombre_completo) : '') + '. Al guardar se enlaza con su ficha; no se duplica.';
        if (c) ['primer_nombre', 'segundo_nombre', 'primer_apellido', 'segundo_apellido', 'telefono', 'correo', 'direccion'].forEach((k) => { const i = document.querySelector('[name=' + k + ']'); if (i && !i.value && c[k]) i.value = c[k]; });
      }
      caja.className = 'live-status show ' + clase; caja.innerHTML = html;
    };
    const luego = espera(revisar, 400);
    num.addEventListener('input', luego);
    if (tipo) {
      const ayuda = () => { const a = document.querySelector('[data-doc-ayuda]'); if (a) a.textContent = D.ayuda[tipo.value] || ''; };
      tipo.addEventListener('change', () => { ayuda(); luego(); });
      pais.addEventListener('change', () => { const d = D.paises[pais.value].documentos; tipo.innerHTML = Object.keys(d).map((k) => '<option value="' + k + '">' + esc(d[k]) + '</option>').join(''); ayuda(); luego(); });
      ayuda();
    }
    if (num.value) revisar();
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
