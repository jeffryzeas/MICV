@php
    use App\Models\Libros\Libro;
    use App\Services\Libros\Kdp;
    $caps = $libro->capitulos;
    $palabras = $caps->sum('palabras');
    $estim = max(Kdp::MIN_PAGINAS, 12 + (int) ceil($palabras / 330) + $caps->count());
    $ocupado = $libro->estado === 'armando' || $caps->contains('estado', 'generando');
    $info = $libro->archivos['info'] ?? null;
    $insignia = ['vacio' => ['Vacío', 'bg-gray-100 text-gray-600'], 'generando' => ['La IA escribe…', 'bg-violet-100 text-violet-700'], 'listo' => ['Listo', 'bg-emerald-50 text-emerald-700'], 'error' => ['Error', 'bg-red-50 text-red-700']];
    $card = 'rounded-2xl bg-white p-4 shadow-sm ring-1 ring-gray-900/5 sm:p-5';
    $copiar = fn ($etq, $valor, $ayuda = null) => ['e' => $etq, 'v' => $valor, 'a' => $ayuda];
    $ficha = [
        $copiar('Idioma', $libro->idioma === 'en' ? 'Inglés' : 'Español'),
        $copiar('Título del libro', $libro->titulo, 'Revise la ortografía: no se puede cambiar después de publicar.'),
        $copiar('Subtítulo', $libro->subtitulo),
        $copiar('Serie', $libro->serie),
        $copiar('Número de edición', $libro->edicion),
        $copiar('Autor · Nombre', $libro->autor_nombre),
        $copiar('Autor · Apellidos', $libro->autor_apellidos),
        $copiar('Descripción', $libro->descripcion, 'Pegue en el cuadro de descripción (acepta negrita y listas).'),
        $copiar('Palabras clave (una por casilla)', implode("\n", $libro->palabras_clave ?? [])),
        $copiar('Categorías (búsquelas en «Elegir categorías»)', implode("\n", $libro->categorias ?? [])),
    ];
@endphp
<x-layout :titulo="$libro->titulo" activo="libros">
    @component('libros._cabecera', ['titulo' => $libro->titulo, 'sub' => $libro->autor().' · '.(Libro::TIPOS[$libro->tipo] ?? '').' · '.$caps->count().' capítulos · '.number_format($palabras).' palabras'])
        @slot('acciones')
            <a href="{{ route('libros.editar', $libro) }}" class="inline-flex items-center gap-2 rounded-xl bg-white/10 px-4 py-2.5 text-sm font-semibold ring-1 ring-white/20 hover:bg-white/20"><x-icono name="pencil" class="size-4" /> Datos y portada</a>
            <form method="POST" action="{{ route('libros.armar', $libro) }}">@csrf<button class="inline-flex items-center gap-2 rounded-xl bg-[#e8c26a] px-4 py-2.5 text-sm font-bold text-[#1b1240] hover:brightness-105 disabled:opacity-60" @disabled($ocupado)><x-icono name="package-check" class="size-4" /> Armar archivos</button></form>
        @endslot
    @endcomponent

    @if(session('titulo_sugerido') && session('titulo_sugerido') !== $libro->titulo)
        <div class="mb-5 rounded-2xl border border-amber-300 bg-amber-50 p-4 shadow-sm">
            <p class="flex items-center gap-2 font-bold text-amber-900"><x-icono name="spell-check" class="size-5" /> Revise la ortografía del título antes de armar</p>
            <p class="mt-2 text-sm text-amber-900">Usted escribió: <span class="font-semibold line-through decoration-red-400">{{ $libro->titulo }}</span></p>
            <p class="text-sm text-amber-900">La IA sugiere: <span class="font-bold text-emerald-700">{{ session('titulo_sugerido') }}</span></p>
            <p class="mt-1 text-xs text-amber-800">Corríjalo antes de subirlo a Amazon: después de publicado, el título de la tapa blanda ya no se puede cambiar.</p>
            <div class="mt-3 flex flex-wrap gap-2">
                <form method="POST" action="{{ route('libros.titulo.corregir', $libro) }}">@csrf
                    <input type="hidden" name="titulo" value="{{ session('titulo_sugerido') }}">
                    <button class="rounded-xl bg-emerald-600 px-4 py-2 text-sm font-bold text-white hover:bg-emerald-700">Usar la corrección</button>
                </form>
                <a href="{{ route('libros.editar', $libro) }}" class="rounded-xl bg-white px-4 py-2 text-sm font-semibold text-gray-700 ring-1 ring-gray-300 hover:bg-gray-50">Corregirlo yo</a>
                <form method="POST" action="{{ route('libros.titulo.bien', $libro) }}">@csrf
                    <button class="rounded-xl px-4 py-2 text-sm font-semibold text-amber-900 hover:bg-amber-100">Está bien así</button>
                </form>
            </div>
        </div>
    @endif
    <div class="grid gap-5 lg:grid-cols-[minmax(0,1fr)_380px]">
        {{-- Capítulos --}}
        <div class="min-w-0 space-y-4">
            <section class="{{ $card }}">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="text-lg font-bold text-azul-950">Capítulos</h2>
                    <div class="flex flex-wrap gap-2">
                        <button type="button" class="btn btn-sec" data-abrir="dlgPegar"><x-icono name="clipboard-paste" class="size-4" /> Pegar texto</button>
                        <button type="button" class="btn btn-sec" data-abrir="dlgNuevo"><x-icono name="plus" class="size-4" /> Agregar</button>
                    </div>
                </div>

                {{-- IA --}}
                <div class="mt-4 rounded-xl bg-gradient-to-r from-violet-50 to-amber-50 p-3 ring-1 ring-violet-100">
                    @if($gemini)
                        <div class="flex flex-wrap items-center gap-2">
                            <x-icono name="sparkles" class="size-5 text-violet-600" />
                            @if($caps->whereNotNull('contenido')->where('contenido', '!=', '')->isEmpty())
                                <form method="POST" action="{{ route('libros.indice-ia', $libro) }}" class="flex flex-wrap items-center gap-2">@csrf
                                    <span class="text-sm font-semibold text-gray-700">Índice con IA de</span>
                                    <select name="capitulos" class="campo !w-auto !py-1.5">@foreach([6, 8, 10, 12, 15, 20] as $n)<option @selected($n === 10)>{{ $n }}</option>@endforeach</select>
                                    <span class="text-sm font-semibold text-gray-700">capítulos</span>
                                    <button class="btn bg-violet-600 text-white hover:bg-violet-700" data-cargando="La IA está pensando el índice…">Proponer</button>
                                </form>
                            @endif
                            @if($caps->contains(fn ($c) => blank($c->contenido)))
                                <form method="POST" action="{{ route('libros.escribir-todo', $libro) }}">@csrf<button class="btn bg-violet-600 text-white hover:bg-violet-700" @disabled($ocupado)>Escribir todo con IA</button></form>
                            @endif
                            <span class="text-xs text-gray-500">La IA escribe un borrador: léalo y ajústelo con su voz antes de publicar.</span>
                        </div>
                    @else
                        <p class="text-sm text-gray-700"><x-icono name="sparkles" class="inline size-4 text-violet-600" /> Para que la IA proponga el índice y escriba, <a href="{{ route('libros.gemini') }}" class="font-semibold text-violet-700 underline">conecte Gemini</a> (gratis). O pegue texto de otra IA.</p>
                    @endif
                </div>

                <ol class="mt-4 space-y-2" id="listaCaps">
                    @forelse($caps as $c)
                        <li class="rounded-xl ring-1 ring-gray-200" data-cap="{{ $c->id }}">
                            <details @if($loop->first && blank($c->contenido) && $caps->count() === 1) open @endif>
                                <summary class="flex cursor-pointer list-none items-center gap-3 p-3">
                                    <span class="grid size-8 shrink-0 place-items-center rounded-lg bg-azul-50 text-sm font-bold text-azul-800">{{ $loop->iteration }}</span>
                                    <span class="min-w-0 flex-1"><b class="block truncate text-gray-900">{{ $c->titulo }}</b>
                                        <span class="text-xs text-gray-500"><span data-palabras>{{ number_format($c->palabras) }}</span> palabras @if($c->ia)· escrito con IA @endif</span></span>
                                    <span data-estado class="shrink-0 rounded-full px-2.5 py-1 text-[11px] font-bold {{ $insignia[$c->estado][1] ?? '' }}">{{ $insignia[$c->estado][0] ?? $c->estado }}</span>
                                </summary>
                                <div class="border-t border-gray-100 p-3">
                                    @if($c->error)<p data-error class="mb-2 rounded-lg bg-amber-50 p-2 text-xs text-amber-800">{{ $c->error }}</p>@endif
                                    <form method="POST" action="{{ route('libros.capitulos.actualizar', [$libro, $c]) }}" class="space-y-3">@csrf @method('PUT')
                                        <label class="label-campo">Título<input name="titulo" required maxlength="200" value="{{ $c->titulo }}" class="campo mt-1"></label>
                                        <label class="label-campo">De qué trata <span class="font-normal normal-case text-gray-400">(guía para la IA)</span><textarea name="resumen" rows="2" maxlength="1000" class="campo mt-1">{{ $c->resumen }}</textarea></label>
                                        <label class="label-campo">Texto
                                            <textarea name="contenido" rows="14" class="campo mt-1 font-serif text-[15px] leading-relaxed" placeholder="Escriba o pegue aquí. Use una línea en blanco entre párrafos. «## » al inicio de una línea = subtítulo; **texto** = negrita; > = cita.">{{ $c->contenido }}</textarea></label>
                                        <div class="flex flex-wrap items-center gap-2">
                                            <x-ui.button type="submit" icon="save">Guardar</x-ui.button>
                                            @if($gemini)<button type="submit" form="ia{{ $c->id }}" class="btn btn-sec" @disabled($c->estado === 'generando')><x-icono name="sparkles" class="size-4 text-violet-600" /> {{ blank($c->contenido) ? 'Escribir con IA' : 'Reescribir con IA' }}</button>@endif
                                            <span class="flex-1"></span>
                                            <button type="submit" form="sub{{ $c->id }}" class="btn btn-sec" title="Subir" @disabled($loop->first)>↑</button>
                                            <button type="submit" form="baj{{ $c->id }}" class="btn btn-sec" title="Bajar" @disabled($loop->last)>↓</button>
                                            <button type="submit" form="del{{ $c->id }}" class="btn btn-sec !text-red-600" data-confirmar="¿Eliminar el capítulo «{{ $c->titulo }}»?">Eliminar</button>
                                        </div>
                                    </form>
                                    <form id="ia{{ $c->id }}" method="POST" action="{{ route('libros.capitulos.ia', [$libro, $c]) }}" @if(filled($c->contenido)) data-confirmar="La IA reemplazará el texto actual de este capítulo. ¿Seguir?" @endif>@csrf</form>
                                    <form id="sub{{ $c->id }}" method="POST" action="{{ route('libros.capitulos.mover', [$libro, $c]) }}">@csrf<input type="hidden" name="dir" value="arriba"></form>
                                    <form id="baj{{ $c->id }}" method="POST" action="{{ route('libros.capitulos.mover', [$libro, $c]) }}">@csrf<input type="hidden" name="dir" value="abajo"></form>
                                    <form id="del{{ $c->id }}" method="POST" action="{{ route('libros.capitulos.eliminar', [$libro, $c]) }}">@csrf @method('DELETE')</form>
                                </div>
                            </details>
                        </li>
                    @empty
                        <li class="rounded-xl border-2 border-dashed border-gray-200 p-8 text-center text-sm text-gray-500">
                            Todavía no hay capítulos. {{ $gemini ? 'Pida el índice a la IA, ' : '' }}pegue su texto o agregue el primero.
                        </li>
                    @endforelse
                </ol>
            </section>
        </div>

        {{-- Lado derecho --}}
        <aside class="space-y-4">
            <section class="{{ $card }}" id="archivos">
                <h2 class="mb-3 flex items-center gap-2 font-bold text-azul-950"><x-icono name="package" class="size-5 text-oro-500" /> Archivos para Amazon</h2>
                @if($libro->estado === 'armando')
                    <p class="flex items-center gap-2 rounded-xl bg-amber-50 p-3 text-sm text-amber-800"><span class="size-4 animate-spin rounded-full border-2 border-amber-500 border-t-transparent"></span> Armando el libro… la pantalla se actualiza sola.</p>
                @elseif($libro->estado === 'error')
                    <p class="rounded-xl bg-red-50 p-3 text-sm text-red-700">{{ $libro->error }}</p>
                @elseif($libro->armado_en && $libro->updated_at && $libro->updated_at->gt($libro->armado_en->copy()->addSeconds(5)))
                    <p class="mb-3 rounded-xl bg-amber-50 p-3 text-xs font-semibold text-amber-800">Cambió datos del libro después de armarlo (por ejemplo el ISBN). Toque «Armar archivos» para que se apliquen.</p>
                @elseif($libro->error)
                    <p class="mb-3 rounded-xl bg-amber-50 p-3 text-xs text-amber-800">{{ $libro->error }}</p>
                @endif
                @if($libro->archivo('lectura'))
                    <a href="{{ route('libros.descargar', [$libro, 'lectura']) }}" class="mb-3 flex items-center gap-3 rounded-xl bg-gradient-to-r from-[#2b1d63] to-[#1b1240] p-3 text-white shadow hover:brightness-110">
                        <span class="grid size-10 place-items-center rounded-xl bg-white/15"><x-icono name="book-open-check" class="size-5 text-[#e8c26a]" /></span>
                        <span class="min-w-0 flex-1"><b class="block text-sm">Libro completo (PDF para leer)</b><span class="text-xs text-white/75">Portada a color + todo el libro + contraportada. Solo para usted; no se sube a Amazon.</span></span>
                        <x-icono name="download" class="size-4 text-white/70" />
                    </a>
                    <p class="mb-2 text-[11px] font-bold uppercase tracking-wide text-gray-400">Para subir a Amazon</p>
                @endif
                @if($libro->archivo('interior'))
                    <div class="grid gap-2">
                        @foreach(['interior' => ['file-text', 'Interior (PDF)', 'Contenido del libro impreso'], 'portada' => ['book-image', 'Portada completa (PDF)', 'Contraportada + lomo + portada'], 'epub' => ['tablet-smartphone', 'eBook Kindle (EPUB)', 'Manuscrito del eBook'], 'portada_jpg' => ['image', 'Portada del eBook (JPG)', '1600 px de ancho']] as $k => [$ic, $t, $d])
                            <a href="{{ route('libros.descargar', [$libro, $k]) }}" class="flex items-center gap-3 rounded-xl p-3 ring-1 ring-gray-200 hover:bg-gray-50">
                                <span class="grid size-10 place-items-center rounded-xl bg-azul-50 text-azul-800"><x-icono :name="$ic" class="size-5" /></span>
                                <span class="min-w-0 flex-1"><b class="block text-sm">{{ $t }}</b><span class="text-xs text-gray-500">{{ $d }}</span></span>
                                <x-icono name="download" class="size-4 text-gray-400" />
                            </a>
                        @endforeach
                    </div>
                    @if($info)
                        <dl class="mt-3 grid grid-cols-2 gap-2 text-xs">
                            <div class="rounded-lg bg-gray-50 p-2"><dt class="text-gray-500">Páginas</dt><dd class="text-base font-bold">{{ $libro->paginas }}</dd></div>
                            <div class="rounded-lg bg-gray-50 p-2"><dt class="text-gray-500">Ancho del lomo</dt><dd class="text-base font-bold">{{ number_format($info['lomo'] * 25.4, 1) }} mm</dd></div>
                            <div class="col-span-2 rounded-lg bg-gray-50 p-2"><dt class="text-gray-500">En Amazon elija</dt><dd class="font-semibold">{{ Kdp::tamano($libro->tamano)['etiqueta'] }} · tinta negra y papel {{ $libro->papel }} · sin sangrado · tapa mate o brillante</dd></div>
                        </dl>
                        <p class="mt-2 text-xs text-gray-400">Armado {{ $libro->armado_en?->diffForHumans() }}.</p>
                    @endif
                @elseif($libro->estado !== 'armando')
                    <p class="text-sm text-gray-500">Cuando tenga los capítulos, toque <b>Armar archivos</b>. Se crean el PDF del interior ({{ Kdp::tamano($libro->tamano)['etiqueta'] }}), la portada con lomo, el EPUB y la portada del eBook.</p>
                @endif
                <p class="mt-3 text-xs text-gray-500">Estimado: ~{{ $estim }} páginas.</p>
            </section>

            <section class="{{ $card }}">
                <div class="mb-2 flex items-center justify-between"><h2 class="font-bold text-azul-950">Portada</h2><a href="{{ route('libros.editar', $libro) }}" class="text-sm font-semibold text-azul-800">Cambiar</a></div>
                @php $t = Kdp::tamano($libro->tamano); @endphp
                <iframe src="{{ route('libros.vista-portada', $libro) }}" title="Vista previa de la portada" loading="lazy" width="240" height="{{ (int) round(240 * $t['alto'] / $t['ancho']) }}" class="mx-auto block rounded-lg shadow-xl ring-1 ring-gray-200" style="border:0" scrolling="no"></iframe>
                <p class="mt-2 text-center text-xs text-gray-500">{{ \App\Models\Libros\Libro::PLANTILLAS_PORTADA[$libro->portada_plantilla] ?? '' }}</p>
            </section>

            <section class="{{ $card }}" id="amazon">
                <div class="mb-2 flex items-center justify-between gap-2">
                    <h2 class="font-bold text-azul-950">Datos para llenar Amazon</h2>
                    @if($gemini)<form method="POST" action="{{ route('libros.ficha-ia', $libro) }}">@csrf<button class="btn btn-sec !py-1.5 text-xs" data-cargando="La IA está escribiendo la descripción…"><x-icono name="sparkles" class="size-4 text-violet-600" /> Llenar con IA</button></form>@endif
                </div>
                <p class="mb-3 text-xs text-gray-500">Copie cada dato en el formulario de KDP, en el mismo orden.</p>
                <div class="space-y-2">
                    @foreach($ficha as $f)
                        <div class="rounded-xl bg-gray-50 p-2.5">
                            <div class="flex items-center justify-between gap-2"><span class="text-[11px] font-bold uppercase tracking-wide text-gray-500">{{ $f['e'] }}</span>
                                @if(filled($f['v']))<button type="button" class="text-xs font-semibold text-azul-800" data-copiar="{{ $f['v'] }}">Copiar</button>@endif</div>
                            <p class="mt-0.5 line-clamp-3 whitespace-pre-line text-sm {{ filled($f['v']) ? 'text-gray-900' : 'text-gray-400' }}">{{ filled($f['v']) ? strip_tags($f['v']) : '—' }}</p>
                            @if($f['a'])<p class="mt-0.5 text-[11px] text-gray-500">{{ $f['a'] }}</p>@endif
                        </div>
                    @endforeach
                </div>
                <div class="mt-3 space-y-1.5 rounded-xl bg-azul-50/60 p-3 text-xs text-azul-950">
                    <p><b>Derechos de publicación:</b> «Tengo los derechos de autor…».</p>
                    <p><b>Contenido sexual explícito:</b> No · <b>Edad de lectura:</b> en blanco (salvo infantil).</p>
                    <p><b>Tienda principal:</b> Amazon.com.</p>
                    <p><b>Contenido generado por IA:</b> {{ $libro->ia_texto || $caps->contains('ia', true) ? 'Sí, texto generado con IA (Amazon lo pide; es privado y no se muestra en la tienda).' : 'Si usó IA para escribir el texto, márquelo en Amazon (pestaña Contenido).' }}</p>
                </div>
            </section>

            <form method="POST" action="{{ route('libros.eliminar', $libro) }}" class="text-center">@csrf @method('DELETE')
                <button class="text-xs font-semibold text-red-600 hover:underline" data-confirmar="¿Eliminar el libro «{{ $libro->titulo }}» con todos sus capítulos y archivos?">Eliminar libro</button></form>
        </aside>
    </div>

    {{-- Pegar texto --}}
    <dialog id="dlgPegar" class="w-full max-w-2xl rounded-2xl p-0 backdrop:bg-black/50">
        <form method="POST" action="{{ route('libros.pegar', $libro) }}" class="space-y-3 p-5">@csrf
            <h3 class="text-lg font-bold text-azul-950">Pegar texto</h3>
            <p class="text-sm text-gray-600">Pegue el libro completo o una parte (de ChatGPT, Claude, Word…). El sistema separa los capítulos donde encuentre líneas como <b>«Capítulo 1: …»</b>, <b>«# Título»</b> o <b>«## Título»</b>.</p>
            <textarea name="texto" rows="14" required class="campo font-serif" placeholder="Capítulo 1: El misterio más antiguo&#10;&#10;Desde siempre, la humanidad se ha preguntado…&#10;&#10;Capítulo 2: Ríos, puentes y jardines&#10;&#10;…"></textarea>
            <div class="flex flex-wrap gap-4 text-sm">
                <label class="flex items-center gap-2"><input type="radio" name="modo" value="agregar" checked> Agregar al final</label>
                <label class="flex items-center gap-2 text-red-700"><input type="radio" name="modo" value="reemplazar"> Reemplazar todos los capítulos</label>
            </div>
            <div class="flex justify-end gap-2"><button type="button" class="btn btn-sec" data-cerrar>Cancelar</button><x-ui.button type="submit" icon="clipboard-paste">Separar y agregar</x-ui.button></div>
        </form>
    </dialog>
    <dialog id="dlgNuevo" class="w-full max-w-lg rounded-2xl p-0 backdrop:bg-black/50">
        <form method="POST" action="{{ route('libros.capitulos.guardar', $libro) }}" class="space-y-3 p-5">@csrf
            <h3 class="text-lg font-bold text-azul-950">Agregar capítulo</h3>
            <label class="label-campo">Título<input name="titulo" required maxlength="200" class="campo mt-1" placeholder="Ej: Testimonios desde el umbral"></label>
            <label class="label-campo">De qué trata <span class="font-normal normal-case text-gray-400">(opcional)</span><textarea name="resumen" rows="3" maxlength="1000" class="campo mt-1" placeholder="Ej: Relatos de personas que estuvieron cerca de morir y lo que describen."></textarea></label>
            <div class="flex justify-end gap-2"><button type="button" class="btn btn-sec" data-cerrar>Cancelar</button><x-ui.button type="submit" icon="plus">Agregar</x-ui.button></div>
        </form>
    </dialog>

    @push('scripts')
    <script>
    (() => {
        document.querySelectorAll('[data-abrir]').forEach(b => b.addEventListener('click', () => document.getElementById(b.dataset.abrir).showModal()));
        document.querySelectorAll('dialog [data-cerrar]').forEach(b => b.addEventListener('click', () => b.closest('dialog').close()));
        document.querySelectorAll('[data-copiar]').forEach(b => b.addEventListener('click', async () => {
            try { await navigator.clipboard.writeText(b.dataset.copiar); } catch (e) { const t = document.createElement('textarea'); t.value = b.dataset.copiar; document.body.appendChild(t); t.select(); document.execCommand('copy'); t.remove(); }
            const o = b.textContent; b.textContent = '¡Copiado!'; setTimeout(() => b.textContent = o, 1500);
        }));
        document.addEventListener('submit', e => {
            const f = e.target, btn = e.submitter, msg = (btn && btn.dataset.confirmar) || f.dataset.confirmar;
            if (msg && !confirm(msg)) { e.preventDefault(); return; }
            const carga = btn?.dataset.cargando; if (carga) window.jzMostrarCargando?.(carga);
        });
        // Mientras la IA escribe o se arma el libro, se consulta el estado y se recarga al cambiar.
        @if($ocupado)
        const firma = d => d.estado + '|' + d.capitulos.map(c => c.estado).join(',');
        let antes = null;
        const revisar = async () => {
            try {
                const d = await (await fetch(@json(route('libros.estado', $libro)), { headers: { Accept: 'application/json' } })).json();
                const f = firma(d); if (antes === null) antes = f; else if (f !== antes) return location.reload();
                d.capitulos.forEach(c => { const li = document.querySelector('[data-cap="' + c.id + '"]'); if (li && c.error) { const p = li.querySelector('[data-error]'); if (p) p.textContent = c.error; } });
            } catch (e) {}
            setTimeout(revisar, 5000);
        };
        revisar();
        @endif
    })();
    </script>
    @endpush
</x-layout>
