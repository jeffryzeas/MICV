/* Notas privadas: tarjetas, lista de tareas, colores, recordatorios, archivo y papelera. */
(function () {
  const raiz = document.getElementById('notas');
  if (!raiz) return;
  const $ = (id) => document.getElementById(id);
  const url = raiz.dataset.url;
  let notas = window.NOTAS || [];
  let vista = 'activas', etiqueta = '', editando = null;

  const esc = (t) => { const d = document.createElement('div'); d.textContent = t == null ? '' : t; return d.innerHTML.replace(/"/g, '&quot;'); };
  const icono = (n) => '<i data-lucide="' + n + '" class="size-4"></i>';
  const de = {
    activas: (n) => !n.borrada && !n.archivada,
    recordatorios: (n) => !n.borrada && !!n.recordar,
    archivadas: (n) => !n.borrada && n.archivada,
    papelera: (n) => n.borrada,
  };
  const vacio = {
    activas: 'Todavía no tiene notas. Toque «Nueva nota» para escribir la primera.',
    recordatorios: 'No tiene recordatorios. Al escribir una nota puede elegir la fecha y la hora.',
    archivadas: 'No hay notas archivadas.',
    papelera: 'La papelera está vacía. Lo que borre queda aquí 30 días.',
  };

  async function pedir(metodo, ruta, datos) {
    const r = await fetch(url + ruta, {
      method: metodo, credentials: 'same-origin', body: datos ? JSON.stringify(datos) : undefined,
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
    });
    const j = await r.json().catch(() => ({}));
    if (!r.ok) throw new Error((j.errors && Object.values(j.errors)[0][0]) || j.message || 'No se pudo guardar. Revise la conexión e intente de nuevo.');
    return j;
  }
  const aviso = (t) => (window.Swal ? Swal.fire({ icon: 'error', text: t, confirmButtonColor: '#0B3C74' }) : alert(t));
  function poner(n, id) {
    notas = notas.filter((x) => x.id !== (n ? n.id : id));
    if (n) notas.unshift(n);
    notas.sort((a, b) => b.fijada - a.fijada);
    pintar();
  }

  function tarjeta(n) {
    const hechas = n.lista.filter((i) => i.ok).length;
    const boton = (a, ic, t) => '<button type="button" data-a="' + a + '" title="' + t + '" aria-label="' + t + '">' + icono(ic) + '</button>';
    return '<article class="nota nota-c-' + n.color + (n.vencido ? ' vencida' : '') + '" data-id="' + n.id + '">' +
      (n.fijada && !n.borrada ? '<span class="nota-pin" title="Fijada">' + icono('pin') + '</span>' : '') +
      '<div class="nota-cuerpo"' + (n.borrada ? '' : ' data-a="abrir" tabindex="0" role="button" aria-label="Abrir nota"') + '>' +
      (n.titulo ? '<h3>' + esc(n.titulo) + '</h3>' : '') + (n.texto ? '<p>' + esc(n.texto) + '</p>' : '') + '</div>' +
      (n.lista.length ? '<ul>' + n.lista.slice(0, 8).map((i, k) => '<li class="' + (i.ok ? 'ok' : '') + '"><label><input type="checkbox" data-hecho="' + k + '"' + (i.ok ? ' checked' : '') + (n.borrada ? ' disabled' : '') + '><span>' + esc(i.t) + '</span></label></li>').join('') + '</ul>' +
        '<small>' + hechas + ' de ' + n.lista.length + ' hechas' + (n.lista.length > 8 ? ' · ' + (n.lista.length - 8) + ' más' : '') + '</small>' : '') +
      '<div class="nota-pie">' + (n.recordar ? '<span class="nota-chip">' + icono('bell') + esc(n.cuando) + '</span>' : '') + (n.etiqueta ? '<span class="nota-chip">' + esc(n.etiqueta) + '</span>' : '') + '</div>' +
      '<div class="nota-acciones">' + (n.borrada ? boton('restaurar', 'undo-2', 'Restaurar') + boton('borrar', 'trash-2', 'Borrar para siempre')
        : (n.vencido ? '<button type="button" class="nota-visto" data-a="visto">Listo</button>' : '') + boton('fijar', n.fijada ? 'pin-off' : 'pin', n.fijada ? 'Quitar de arriba' : 'Fijar arriba') + boton('archivar', n.archivada ? 'archive-restore' : 'archive', n.archivada ? 'Sacar del archivo' : 'Archivar') +
          boton('copiar', 'copy', 'Copiar') + '<a href="' + url + '/' + n.id + '/pdf" target="_blank" rel="noopener" title="PDF" aria-label="PDF">' + icono('file-down') + '</a>' + boton('borrar', 'trash-2', 'Borrar')) + '</div></article>';
  }

  function pintar() {
    const q = $('nota-buscar').value.trim().toLowerCase();
    const etqs = [...new Set(notas.filter(de.activas).map((n) => n.etiqueta).filter(Boolean))].sort();
    if (etiqueta && !etqs.includes(etiqueta)) etiqueta = '';
    const lista = notas.filter(de[vista]).filter((n) => !etiqueta || vista !== 'activas' || n.etiqueta === etiqueta)
      .filter((n) => !q || (n.titulo + ' ' + n.texto + ' ' + n.etiqueta + ' ' + n.lista.map((i) => i.t).join(' ')).toLowerCase().includes(q));
    $('nota-lista').innerHTML = lista.map(tarjeta).join('');
    $('nota-vacia').hidden = lista.length > 0;
    $('nota-vacia').textContent = q ? 'Ninguna nota tiene «' + q + '».' : vacio[vista];
    $('nota-etiquetas').innerHTML = vista === 'activas' ? etqs.map((e) => '<button type="button" class="nota-filtro" aria-pressed="' + (e === etiqueta) + '" data-etq="' + esc(e) + '">' + esc(e) + '</button>').join('') : '';
    $('nota-etiquetas-lista').innerHTML = etqs.map((e) => '<option value="' + esc(e) + '">').join('');
    raiz.querySelectorAll('[data-n]').forEach((b) => { const c = b.dataset.n === 'recordatorios' ? notas.filter((n) => !n.borrada && n.vencido).length : notas.filter(de[b.dataset.n]).length; b.textContent = c || ''; });
    if (window.lucide) lucide.createIcons();
  }

  function item(i) {
    const d = document.createElement('div');
    d.className = 'nota-item';
    d.innerHTML = '<input type="checkbox" class="casilla" aria-label="Hecha"><input class="campo" maxlength="500" aria-label="Tarea"><button type="button" aria-label="Quitar tarea">' + icono('x') + '</button>';
    d.children[0].checked = !!i.ok; d.children[1].value = i.t || '';
    d.children[2].onclick = () => d.remove();
    d.children[1].onkeydown = (e) => { if (e.key === 'Enter') { e.preventDefault(); item({}).children[1].focus(); } };
    $('nota-items').append(d);
    if (window.lucide) lucide.createIcons();
    return d;
  }
  function abrir(n) {
    editando = n ? n.id : null;
    $('nota-titulo').value = n ? n.titulo : ''; $('nota-texto').value = n ? n.texto : '';
    $('nota-recordar').value = (n && n.recordar) || ''; $('nota-etiqueta').value = n ? n.etiqueta : etiqueta;
    $('nota-fijada').checked = !!(n && n.fijada); $('nota-error').hidden = true; $('nota-items').innerHTML = '';
    (n ? n.lista : []).forEach(item);
    document.querySelector('#nota-form [name=color][value=' + (n ? n.color : 'blanco') + ']').checked = true;
    $('nota-dialogo').showModal();
    if (!n) $('nota-titulo').focus();
  }

  $('nota-nueva').onclick = () => abrir(null);
  $('nota-cancelar').onclick = () => $('nota-dialogo').close();
  $('nota-item-mas').onclick = () => item({}).children[1].focus();
  $('nota-buscar').oninput = pintar;
  $('nota-form').onsubmit = async (e) => {
    e.preventDefault();
    const b = $('nota-guardar'); b.disabled = true;
    try {
      const datos = { titulo: $('nota-titulo').value, texto: $('nota-texto').value, recordar: $('nota-recordar').value || null, etiqueta: $('nota-etiqueta').value.trim() || null,
        fijada: $('nota-fijada').checked, color: document.querySelector('#nota-form [name=color]:checked').value,
        lista: [...$('nota-items').children].map((d) => ({ t: d.children[1].value, ok: d.children[0].checked })) };
      const r = await pedir(editando ? 'PUT' : 'POST', editando ? '/' + editando : '', datos);
      $('nota-dialogo').close(); poner(r.nota);
    } catch (x) { $('nota-error').textContent = x.message; $('nota-error').hidden = false; } finally { b.disabled = false; }
  };
  raiz.addEventListener('click', async (e) => {
    const v = e.target.closest('[data-vista]');
    if (v) { vista = v.dataset.vista; raiz.querySelectorAll('[data-vista]').forEach((x) => x.setAttribute('aria-selected', x === v)); return pintar(); }
    const q = e.target.closest('[data-etq]');
    if (q) { etiqueta = etiqueta === q.dataset.etq ? '' : q.dataset.etq; return pintar(); }
    const a = e.target.closest('[data-a]'), c = e.target.closest('.nota');
    if (!a || !c) return;
    const n = notas.find((x) => x.id === +c.dataset.id), id = '/' + n.id;
    try {
      if (a.dataset.a === 'abrir') abrir(n);
      if (a.dataset.a === 'fijar') poner((await pedir('PATCH', id, { fijada: !n.fijada })).nota);
      if (a.dataset.a === 'archivar') poner((await pedir('PATCH', id, { archivada: !n.archivada })).nota);
      if (a.dataset.a === 'visto') poner((await pedir('PATCH', id, { visto: true })).nota);
      if (a.dataset.a === 'restaurar') poner((await pedir('POST', id + '/restaurar')).nota);
      if (a.dataset.a === 'copiar') { await navigator.clipboard.writeText([n.titulo, n.texto, ...n.lista.map((i) => (i.ok ? '✓ ' : '• ') + i.t)].filter(Boolean).join('\n')); a.innerHTML = icono('check'); if (window.lucide) lucide.createIcons(); }
      if (a.dataset.a === 'borrar') {
        if (n.borrada && !(await Swal.fire({ title: '¿Borrar para siempre?', text: 'Esta nota no se podrá recuperar.', icon: 'warning', showCancelButton: true, confirmButtonColor: '#c0392b', confirmButtonText: 'Borrar', cancelButtonText: 'Cancelar' })).isConfirmed) return;
        poner((await pedir('DELETE', id)).nota, n.id);
      }
    } catch (x) { aviso(x.message); }
  });
  raiz.addEventListener('keydown', (e) => { if (e.key === 'Enter' && e.target.matches('[data-a=abrir]')) e.target.click(); });
  raiz.addEventListener('change', async (e) => {
    if (e.target.dataset.hecho === undefined) return;
    const n = notas.find((x) => x.id === +e.target.closest('.nota').dataset.id);
    try { const r = await pedir('PATCH', '/' + n.id, { hecho: +e.target.dataset.hecho }); Object.assign(n, r.nota); pintar(); } catch (x) { e.target.checked = !e.target.checked; aviso(x.message); }
  });
  pintar();
})();
