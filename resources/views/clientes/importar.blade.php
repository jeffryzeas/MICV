<x-layout titulo="Importar CV (PDF o foto)" activo="clientes-importar">
<div class="gestion imp">
    <header class="page-heading">
        <div><p class="mt-1 text-sm text-gray-500">Suba los CV que ya tiene en PDF o en imagen (PNG, JPG). El sistema lee cada uno y registra al cliente con sus estudios, experiencia, idiomas, habilidades y referencias.</p></div>
        <div class="gestion-actions"><x-ui.button :href="route('clientes.index')" icon="list" variant="secondary">Lista de clientes</x-ui.button></div>
    </header>

    @if($faltanProgramas)
        <div class="mb-5 flex items-start gap-3 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
            <x-icono name="triangle-alert" class="mt-0.5 size-5 shrink-0" />
            <div><b>Falta instalar el lector de PDF e imágenes en el servidor</b> ({{ implode(', ', $faltanProgramas) }}).
                @if(auth()->user()->esAdmin()) En la carpeta del sistema ejecute: <code class="rounded bg-white/70 px-1">sudo bash bin/instalar-ocr.sh</code>@else Avise a la administración del sistema.@endif</div>
        </div>
    @endif

    <x-ui.panel class="mb-6">
        <label class="pdf-zona" id="impZona">
            <input type="file" id="impArchivos" multiple accept="application/pdf,image/png,image/jpeg,image/webp,.pdf,.png,.jpg,.jpeg,.webp" aria-label="Elegir CV en PDF o imagen">
            <x-icono name="file-up" class="size-10 text-azul-800" />
            <strong>Arrastre aquí los CV o toque para elegirlos</strong>
            <span>PDF (de Word, Canva o del sistema anterior), escaneados o fotos PNG/JPG · hasta 20 a la vez · 20 MB cada uno</span>
        </label>
        <ul class="imp-consejos">
            <li><x-icono name="sparkles" class="size-4" /><span>Si el CV trae nombre y cédula (y lo demás que pide el registro), el cliente queda <b>registrado solo</b>.</span></li>
            <li><x-icono name="clipboard-pen" class="size-4" /><span>Si falta algo obligatorio, queda <b>por revisar</b> con el formulario ya lleno: usted solo completa lo que falta.</span></li>
            <li><x-icono name="shield-check" class="size-4" /><span>Si la persona ya estaba registrada, <b>no se cambia nada</b> de su ficha.</span></li>
        </ul>
    </x-ui.panel>

    <section id="impProgreso" class="panel mb-6" hidden>
        <header class="mb-4 flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 pb-4">
            <h2 class="flex items-center gap-2 text-base font-semibold text-azul-950"><x-icono name="loader" class="size-5 text-azul-800" /><span id="impTitulo">Importando…</span></h2>
            <div class="imp-contadores" aria-live="polite">
                <span class="imp-chip ok"><b id="cCreados">0</b> registrados</span>
                <span class="imp-chip aviso"><b id="cRevisar">0</b> por revisar</span>
                <span class="imp-chip info"><b id="cExistian">0</b> ya existían</span>
                <span class="imp-chip error"><b id="cErrores">0</b> con error</span>
            </div>
        </header>
        <div class="mb-4 h-2 overflow-hidden rounded-full bg-gray-100"><div id="impBarra" class="h-full rounded-full bg-azul-800 transition-all" style="width:0%"></div></div>
        <ul id="impLista" class="imp-lista"></ul>
        <div id="impFin" class="mt-4 flex flex-wrap gap-2" hidden>
            <a href="{{ route('clientes.importar') }}" class="btn btn-pri"><x-icono name="refresh-cw" class="size-4" />Ver resultados</a>
        </div>
    </section>

    @if($pendientes->isNotEmpty())
    <x-ui.panel title="Por revisar ({{ $pendientes->count() }})" icon="clipboard-pen" description="A estos CV les falta algún dato obligatorio. Toque «Completar»: el formulario se abre con todo lo que se leyó." class="mb-6">
        <ul class="imp-lista">
            @foreach($pendientes as $p)
                <li class="imp-item">
                    <span class="imp-icono aviso">@if($p->foto)<img src="{{ route('clientes.importar.foto', $p->id) }}" alt="" class="size-full rounded-lg object-cover">@else<x-icono name="clipboard-pen" class="size-5" />@endif</span>
                    <div class="min-w-0 flex-1">
                        <p class="imp-nombre">{{ $p->nombre ?: 'Sin nombre' }}</p>
                        <p class="imp-sub">{{ $p->archivo }} · {{ $p->created_at->diffForHumans() }}@if($p->metodo === 'ocr') · leído de imagen @endif</p>
                        @if($p->faltan)<p class="imp-falta">{{ implode(' ', array_slice($p->faltan, 0, 4)) }}</p>@endif
                    </div>
                    <div class="imp-acciones">
                        <a href="{{ route('clientes.importar.completar', $p->id) }}" class="btn btn-pri"><x-icono name="pencil" class="size-4" />Completar</a>
                        <form method="POST" action="{{ route('clientes.importar.descartar', $p->id) }}" data-confirmar="¿Descartar este CV importado?" data-detalle="Se borran los datos leídos de {{ $p->archivo }}." data-peligro>@csrf @method('DELETE')<button class="btn btn-sec" title="Descartar" aria-label="Descartar"><x-icono name="trash-2" class="size-4" /></button></form>
                    </div>
                </li>
            @endforeach
        </ul>
    </x-ui.panel>
    @endif

    @if($recientes->isNotEmpty())
    <x-ui.panel title="Importados recientemente" icon="history">
        <ul class="imp-lista">
            @foreach($recientes as $p)
                <li class="imp-item">
                    <span @class(['imp-icono', 'ok' => $p->estado === 'creado', 'info' => $p->estado === 'existia'])><x-icono :name="$p->estado === 'existia' ? 'user-check' : 'check'" class="size-5" /></span>
                    <div class="min-w-0 flex-1">
                        <p class="imp-nombre">{{ $p->nombre ?: 'Sin nombre' }}</p>
                        <p class="imp-sub">{{ $p->estado === 'existia' ? 'Ya estaba registrado' : 'Registrado' }} · {{ $p->archivo }} · {{ $p->created_at->diffForHumans() }}</p>
                    </div>
                    @if($p->cliente && $p->cliente->esVisiblePara(auth()->user()))<div class="imp-acciones"><a href="{{ route('clientes.show', $p->cliente_id) }}" class="btn btn-sec"><x-icono name="eye" class="size-4" />Ver ficha</a></div>@endif
                </li>
            @endforeach
        </ul>
    </x-ui.panel>
    @endif
</div>

@push('scripts')
<script>
(() => {
    const zona = document.getElementById('impZona'), input = document.getElementById('impArchivos');
    const lista = document.getElementById('impLista'), seccion = document.getElementById('impProgreso');
    const url = @json(route('clientes.importar.procesar')), csrf = document.querySelector('meta[name=csrf-token]')?.content;
    const permitidos = /\.(pdf|png|jpe?g|webp)$/i, MAX = 20, PESO = 20 * 1024 * 1024;
    const cont = { creado: 0, revisar: 0, existia: 0, error: 0 };
    let ocupado = false;
    const el = (tag, cls, txt) => { const e = document.createElement(tag); if (cls) e.className = cls; if (txt !== undefined) e.textContent = txt; return e; };
    const icono = (n) => { const i = document.createElement('i'); i.setAttribute('data-lucide', n); i.className = 'size-5'; return i; };
    const pintarIconos = () => window.lucide && lucide.createIcons();

    ['dragenter', 'dragover'].forEach(t => zona.addEventListener(t, e => { e.preventDefault(); zona.classList.add('arrastrando'); }));
    ['dragleave', 'drop'].forEach(t => zona.addEventListener(t, e => { e.preventDefault(); zona.classList.remove('arrastrando'); }));
    zona.addEventListener('drop', e => empezar([...e.dataTransfer.files]));
    input.addEventListener('change', () => { empezar([...input.files]); input.value = ''; });

    function contar() {
        document.getElementById('cCreados').textContent = cont.creado;
        document.getElementById('cRevisar').textContent = cont.revisar;
        document.getElementById('cExistian').textContent = cont.existia;
        document.getElementById('cErrores').textContent = cont.error;
    }

    async function empezar(archivos) {
        if (ocupado) { window.jzAlerta?.({ icon: 'info', title: 'Espere a que termine la importación actual.' }); return; }
        if (!archivos.length) return;
        if (archivos.length > MAX) { window.jzAlerta?.({ icon: 'warning', title: `Suba hasta ${MAX} CV a la vez.`, text: `Se tomarán los primeros ${MAX}.` }); archivos = archivos.slice(0, MAX); }
        ocupado = true;
        seccion.hidden = false;
        document.getElementById('impTitulo').textContent = 'Importando…';
        document.getElementById('impFin').hidden = true;
        seccion.scrollIntoView({ behavior: 'smooth', block: 'start' });
        const filas = archivos.map(f => {
            const li = el('li', 'imp-item');
            const ic = el('span', 'imp-icono'); ic.append(icono('clock'));
            const txt = el('div', 'min-w-0 flex-1');
            txt.append(el('p', 'imp-nombre', f.name), el('p', 'imp-sub', 'En espera'));
            const acc = el('div', 'imp-acciones');
            li.append(ic, txt, acc);
            lista.append(li);
            return { f, li, ic, txt, acc };
        });
        pintarIconos();
        let hechos = 0;
        for (const fila of filas) {
            await procesar(fila);
            hechos++;
            document.getElementById('impBarra').style.width = (hechos / filas.length * 100) + '%';
        }
        ocupado = false;
        document.getElementById('impTitulo').textContent = 'Importación terminada';
        document.getElementById('impFin').hidden = false;
    }

    function marcar(fila, clase, ic, sub, nombre, extra) {
        fila.ic.className = 'imp-icono ' + clase;
        fila.ic.replaceChildren(icono(ic));
        if (nombre) fila.txt.firstChild.textContent = nombre;
        fila.txt.children[1].textContent = sub;
        fila.txt.querySelector('.imp-falta')?.remove();
        if (extra) fila.txt.append(el('p', 'imp-falta', extra));
        pintarIconos();
    }

    async function procesar(fila) {
        const { f } = fila;
        if (!permitidos.test(f.name)) { cont.error++; contar(); return marcar(fila, 'error', 'x', 'Solo PDF o imágenes (PNG, JPG).'); }
        if (f.size > PESO) { cont.error++; contar(); return marcar(fila, 'error', 'x', 'Pesa más de 20 MB.'); }
        marcar(fila, 'trabajando', 'loader-circle', /\.pdf$/i.test(f.name) ? 'Leyendo el PDF…' : 'Leyendo la imagen (puede tardar unos segundos)…');
        fila.ic.querySelector('svg')?.classList.add('animate-spin');
        const fd = new FormData();
        fd.append('archivo', f);
        let j = {}, r;
        try {
            r = await fetch(url, { method: 'POST', body: fd, headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json' }, credentials: 'same-origin' });
            j = await r.json().catch(() => ({}));
        } catch { j = { message: 'Sin conexión. Intente de nuevo.' }; }
        if (!r || !r.ok || !j.ok) {
            cont.error++; contar();
            return marcar(fila, 'error', 'x', j.message || (j.errors && Object.values(j.errors)[0]?.[0]) || 'No se pudo leer este archivo.');
        }
        const ocr = j.metodo === 'ocr' ? ' · leído de imagen' : '';
        const boton = (txt, href, ic, pri) => { const a = el('a', 'btn ' + (pri ? 'btn-pri' : 'btn-sec')); a.href = href; a.append(icono(ic), el('span', '', txt)); fila.acc.replaceChildren(a); };
        if (j.estado === 'creado') {
            cont.creado++;
            marcar(fila, 'ok', 'check', 'Registrado' + ocr + ' · ' + f.name, j.nombre, (j.faltan || []).join(' '));
            if (j.url) boton('Ver ficha', j.url, 'eye');
        } else if (j.estado === 'existia') {
            cont.existia++;
            marcar(fila, 'info', 'user-check', 'Ya estaba registrado: no se cambió nada · ' + f.name, j.nombre, (j.faltan || []).join(' '));
            if (j.url) boton('Ver ficha', j.url, 'eye');
        } else {
            cont.revisar++;
            marcar(fila, 'aviso', 'clipboard-pen', 'Por revisar' + ocr + ' · ' + f.name, j.nombre || 'Sin nombre', (j.faltan || []).slice(0, 4).join(' '));
            if (j.url) boton('Completar', j.url, 'pencil', true);
        }
        contar();
        pintarIconos();
    }
})();
</script>
@endpush
</x-layout>
