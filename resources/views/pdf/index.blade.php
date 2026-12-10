<x-layout titulo="Herramientas PDF" activo="pdf">
    <section class="pdf-hero">
        <div class="absolute -right-10 -top-10 hidden size-56 rounded-full bg-white/5 sm:block" aria-hidden="true"></div>
        <div class="absolute -bottom-16 right-24 hidden size-40 rounded-full bg-oro-500/20 sm:block" aria-hidden="true"></div>
        <div class="relative">
            <span class="inline-flex items-center gap-1.5 rounded-full bg-white/15 px-3 py-1 text-xs font-semibold uppercase tracking-wide"><x-icono name="sparkles" class="size-3.5" />{{ count(\App\Support\HerramientasPdf::LISTA) }} herramientas</span>
            <h1 class="mt-3">Todo para sus PDF, en un solo lugar</h1>
            <p>Convierta, ordene, firme, comprima y proteja documentos sin instalar nada. Los archivos son privados y se borran solos a las {{ config('pdf.horas') }} horas.</p>
            <label class="pdf-buscar">
                <x-icono name="search" class="size-5 text-gray-400" />
                <input type="search" id="pdfBuscar" placeholder="¿Qué necesita hacer? Ej.: unir, firmar, Word…" aria-label="Buscar herramienta" autocomplete="off">
            </label>
        </div>
    </section>

    @if(!$instalado)
        <div class="pdf-aviso mb-6 flex items-start gap-3">
            <x-icono name="triangle-alert" class="mt-0.5 size-5 shrink-0" />
            <div><b>Falta instalar el motor PDF en el servidor.</b> @if($esAdmin) Ejecute <code class="rounded bg-white/60 px-1">sudo bash bin/instalar-pdf.sh</code> en la carpeta del sistema. @else Avise a la administración del sistema. @endif</div>
        </div>
    @endif

    @if($esAdmin)
        <x-ui.panel title="¿Quién puede usar las herramientas PDF?" icon="shield-check" description="Usted siempre tiene acceso. Habilítelas para negocios o clientes cuando quiera ofrecerlas." class="mb-8">
            <form method="POST" action="{{ route('pdf.acceso') }}" class="grid gap-3 sm:grid-cols-[1fr_1fr_auto] sm:items-stretch">
                @csrf
                <label class="pdf-opcion">
                    <input type="checkbox" name="pdf_negocios" value="1" class="casilla" @checked($conf->pdf_negocios)>
                    <span><b>Negocios (cybers)</b><small>Los encargados las usan; su personal necesita el permiso «Herramientas PDF».</small></span>
                </label>
                <label class="pdf-opcion">
                    <input type="checkbox" name="pdf_clientes" value="1" class="casilla" @checked($conf->pdf_clientes)>
                    <span><b>Clientes con cuenta</b><small>Aparecen en el menú de su panel de Mi CV.</small></span>
                </label>
                <button class="btn btn-pri self-center"><x-icono name="save" />Guardar acceso</button>
            </form>
        </x-ui.panel>
    @endif

    <div id="pdfSinResultados" class="hidden rounded-xl bg-white p-8 text-center text-sm text-gray-500 shadow-sm ring-1 ring-gray-900/5">
        <x-icono name="search-x" class="mx-auto mb-2 size-8 text-gray-300" />No encontramos esa herramienta. Pruebe con otra palabra.
    </div>

    @foreach(\App\Support\HerramientasPdf::GRUPOS as $clave => [$nombre, $descripcion])
        @continue(!isset($grupos[$clave]))
        <section class="pdf-grupo" data-grupo>
            <header><h2>{{ $nombre }}</h2><p class="hidden sm:block">{{ $descripcion }}</p></header>
            <div class="pdf-rejilla">
                @foreach($grupos[$clave] as $h)
                    <a href="{{ route('pdf.herramienta', $h['clave']) }}" class="pdf-tarjeta group" data-buscar="{{ \Illuminate\Support\Str::lower(\Illuminate\Support\Str::ascii($h['titulo'].' '.$h['descripcion'])) }}">
                        <span class="pdf-icono pdf-c-{{ $h['color'] }}"><x-icono :name="$h['icono']" /></span>
                        <x-icono name="arrow-right" class="pdf-ir" />
                        <h3>{{ $h['titulo'] }}</h3>
                        <p>{{ $h['descripcion'] }}</p>
                    </a>
                @endforeach
            </div>
        </section>
    @endforeach

    <p class="mt-2 flex items-start gap-2 text-xs text-gray-500"><x-icono name="info" class="mt-0.5 size-4 shrink-0" />Motor: PyMuPDF (AGPL-3.0), pdf2docx (GPL-3.0) y LibreOffice. El código del motor (resources/pdf) se distribuye con el sistema bajo AGPL-3.0.</p>

    @push('scripts')
    <script>
    (function () {
        const caja = document.getElementById('pdfBuscar');
        const normal = (t) => t.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
        caja.addEventListener('input', function () {
            const q = normal(caja.value.trim());
            let visibles = 0;
            document.querySelectorAll('[data-grupo]').forEach(function (g) {
                let n = 0;
                g.querySelectorAll('[data-buscar]').forEach(function (t) {
                    const ok = !q || q.split(/\s+/).every((p) => t.dataset.buscar.includes(p));
                    t.classList.toggle('hidden', !ok);
                    if (ok) n++;
                });
                g.classList.toggle('hidden', n === 0);
                visibles += n;
            });
            document.getElementById('pdfSinResultados').classList.toggle('hidden', visibles > 0);
        });
        caja.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') {
                const primera = document.querySelector('[data-buscar]:not(.hidden)');
                if (primera) { e.preventDefault(); primera.click(); }
            }
        });
    })();
    </script>
    @endpush
</x-layout>
