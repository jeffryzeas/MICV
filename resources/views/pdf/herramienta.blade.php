<x-layout :titulo="$h['titulo'].' · Herramientas PDF'" activo="pdf">
    @php
        $ext = '.'.implode(',.', $h['extensiones']);
        $tipos = ['pdf' => 'PDF', 'imagen' => 'imágenes (JPG, PNG, WEBP…)', 'office' => 'Word, Excel, PowerPoint o texto'][$h['acepta']];
    @endphp
    <div class="page-heading">
        <div class="flex min-w-0 items-center gap-3">
            <span class="pdf-icono pdf-c-{{ $h['color'] }}"><x-icono :name="$h['icono']" /></span>
            <div class="min-w-0">
                <a href="{{ route('pdf.index') }}" class="inline-flex items-center gap-1 text-xs font-semibold text-azul-800 hover:underline"><x-icono name="arrow-left" class="size-3.5" />Herramientas PDF</a>
                <h1 class="text-xl font-bold text-azul-950 dark:text-gray-100">{{ $h['titulo'] }}</h1>
                <p class="text-sm text-gray-500">{{ $h['descripcion'] }}</p>
            </div>
        </div>
    </div>

    <div id="pdfApp" class="grid gap-5 lg:grid-cols-[minmax(0,1fr)_340px]"
         data-herramienta="{{ $h['clave'] }}"
         data-acepta="{{ implode(',', $h['extensiones']) }}"
         data-familia="{{ $h['acepta'] }}"
         data-multiple="{{ $h['multiple'] ? 1 : 0 }}"
         data-minimo="{{ $h['minimo'] }}"
         data-max-mb="{{ $maxMb }}"
         data-crear="{{ route('pdf.crear') }}"
         data-base="{{ url('herramientas-pdf/trabajos') }}">
        <div class="min-w-0">
            <div class="pdf-zona" id="pdfZona">
                <input type="file" id="pdfEntrada" accept="{{ $ext }}" @if($h['multiple']) multiple @endif aria-label="Elegir {{ $h['multiple'] ? 'archivos' : 'archivo' }}">
                <span class="pdf-icono pdf-c-{{ $h['color'] }} size-16 rounded-2xl"><x-icono name="cloud-upload" class="!size-8" /></span>
                <strong>Arrastre {{ $h['multiple'] ? 'sus archivos' : 'su archivo' }} aquí</strong>
                <span>o toque para elegir · {{ $tipos }} · hasta {{ $maxMb }} MB {{ $h['multiple'] ? 'cada uno' : '' }}</span>
                @if($h['acepta'] === 'imagen')<span class="mt-2 text-xs">También puede pegar una captura con Ctrl + V.</span>@endif
            </div>
            <div id="pdfAyudaOrden" class="mt-4 hidden items-center gap-2 text-sm text-gray-500"><x-icono name="grip-vertical" class="size-4" />Arrastre las tarjetas para cambiar el orden.</div>
            <div id="pdfLista" class="pdf-lista" aria-live="polite"></div>
        </div>

        <aside class="min-w-0 space-y-4 lg:sticky lg:top-4 lg:self-start">
            <x-ui.panel title="Opciones" icon="sliders-horizontal">
                <form id="pdfOpciones" class="space-y-4" onsubmit="return false">
                    @switch($h['clave'])
                        @case('pdf-a-word')
                            <x-ui.field label="Páginas" for="op-paginas" hint="Vacío = todas. Ej.: 1-3,5">
                                <input class="campo" id="op-paginas" name="paginas" placeholder="Todas">
                            </x-ui.field>
                            <p class="text-xs text-gray-500">Funciona con PDF que tienen texto. Si es un escaneo (foto), el texto no se puede extraer.</p>
                            @break
                        @case('word-a-pdf')
                            <label class="pdf-opcion"><input type="checkbox" name="unir" value="1" class="casilla"><span><b>Unir todo en un solo PDF</b><small>Si sube varios documentos. Si no, recibe un ZIP con un PDF por archivo.</small></span></label>
                            @break
                        @case('imagen-a-pdf')
                            <fieldset><legend class="label-campo">Tamaño de página</legend>
                                <div class="grid grid-cols-2 gap-2">
                                    @foreach(['original' => ['Como la foto', 'Sin bordes, calidad original'], 'carta' => ['Carta', '21,6 × 27,9 cm'], 'a4' => ['A4', '21 × 29,7 cm'], 'oficio' => ['Oficio', '21,6 × 35,6 cm']] as $v => [$t, $d])
                                        <label class="pdf-opcion"><input type="radio" name="tamano" value="{{ $v }}" class="casilla" @checked($v === 'original')><span><b>{{ $t }}</b><small>{{ $d }}</small></span></label>
                                    @endforeach
                                </div>
                            </fieldset>
                            <x-ui.field label="Orientación" for="op-orientacion">
                                <select class="campo" id="op-orientacion" name="orientacion"><option value="auto">Automática (según la foto)</option><option value="vertical">Vertical</option><option value="horizontal">Horizontal</option></select>
                            </x-ui.field>
                            <x-ui.field label="Margen" for="op-margen">
                                <select class="campo" id="op-margen" name="margen"><option value="0">Sin margen</option><option value="5">Pequeño (5 mm)</option><option value="10">Normal (10 mm)</option><option value="20">Grande (20 mm)</option></select>
                            </x-ui.field>
                            <p class="flex gap-2 text-xs text-gray-500"><x-icono name="sparkles" class="size-4 shrink-0 text-amber-500" />Las fotos JPG y PNG entran sin recomprimir: el PDF conserva toda su calidad.</p>
                            @break
                        @case('pdf-a-imagen')
                            <fieldset><legend class="label-campo">Formato</legend>
                                <div class="grid grid-cols-2 gap-2">
                                    <label class="pdf-opcion"><input type="radio" name="formato" value="jpg" class="casilla" checked><span><b>JPG</b><small>Más liviano</small></span></label>
                                    <label class="pdf-opcion"><input type="radio" name="formato" value="png" class="casilla"><span><b>PNG</b><small>Sin pérdida</small></span></label>
                                </div>
                            </fieldset>
                            <fieldset><legend class="label-campo">Resolución</legend>
                                <div class="grid gap-2">
                                    @foreach([150 => ['Pantalla', '150 ppp · para ver o compartir'], 300 => ['Impresión (HD)', '300 ppp · recomendada'], 600 => ['Máxima', '600 ppp · archivos grandes']] as $v => [$t, $d])
                                        <label class="pdf-opcion"><input type="radio" name="dpi" value="{{ $v }}" class="casilla" @checked($v === 300)><span><b>{{ $t }}</b><small>{{ $d }}</small></span></label>
                                    @endforeach
                                </div>
                            </fieldset>
                            <x-ui.field label="Páginas" for="op-paginas" hint="Vacío = todas. Varias páginas se entregan en un ZIP.">
                                <input class="campo" id="op-paginas" name="paginas" placeholder="Todas">
                            </x-ui.field>
                            @break
                        @case('unir')
                            <p class="text-sm text-gray-600">Suba dos o más PDF y ordénelos arrastrando las tarjetas. Se unen de izquierda a derecha.</p>
                            @break
                        @case('dividir')
                            <label class="pdf-opcion"><input type="radio" name="modo" value="cada" class="casilla" checked><span><b>Cada cierta cantidad de páginas</b><small>Ej.: cada 1 = una página por archivo</small></span></label>
                            <x-ui.field label="Páginas por parte" for="op-cada"><input class="campo" type="number" id="op-cada" name="cada" value="1" min="1" max="500"></x-ui.field>
                            <label class="pdf-opcion"><input type="radio" name="modo" value="rangos" class="casilla"><span><b>Por rangos</b><small>Cada rango separado por coma es un archivo</small></span></label>
                            <x-ui.field label="Rangos" for="op-rangos" hint="Ej.: 1-3,4-6,7"><input class="campo" id="op-rangos" name="rangos" placeholder="1-3,4-6"></x-ui.field>
                            @break
                        @case('comprimir')
                            @foreach(['baja' => ['Suave', 'Casi sin pérdida visible'], 'media' => ['Recomendada', 'Buen equilibrio de peso y calidad'], 'alta' => ['Máxima', 'El menor peso posible']] as $v => [$t, $d])
                                <label class="pdf-opcion"><input type="radio" name="nivel" value="{{ $v }}" class="casilla" @checked($v === 'media')><span><b>{{ $t }}</b><small>{{ $d }}</small></span></label>
                            @endforeach
                            @break
                        @case('marca-agua')
                            <x-ui.field label="Texto" for="op-texto"><input class="campo" id="op-texto" name="texto" maxlength="120" value="CONFIDENCIAL" required></x-ui.field>
                            <div class="grid grid-cols-2 gap-3">
                                <x-ui.field label="Estilo" for="op-estilo"><select class="campo" id="op-estilo" name="estilo"><option value="diagonal">Diagonal</option><option value="horizontal">Horizontal</option></select></x-ui.field>
                                <x-ui.field label="Color" for="op-color"><input class="campo h-[42px] p-1" type="color" id="op-color" name="color" value="#9ca3af"></x-ui.field>
                            </div>
                            <x-ui.field label="Transparencia" for="op-opacidad"><input class="w-full accent-azul-800" type="range" id="op-opacidad" name="opacidad" min="0.05" max="1" step="0.05" value="0.25"></x-ui.field>
                            <x-ui.field label="Páginas" for="op-paginas" hint="Vacío = todas"><input class="campo" id="op-paginas" name="paginas" placeholder="Todas"></x-ui.field>
                            @break
                        @case('numerar')
                            <x-ui.field label="Posición" for="op-posicion">
                                <select class="campo" id="op-posicion" name="posicion">
                                    @foreach(['abajo-centro' => 'Abajo al centro', 'abajo-derecha' => 'Abajo a la derecha', 'abajo-izquierda' => 'Abajo a la izquierda', 'arriba-centro' => 'Arriba al centro', 'arriba-derecha' => 'Arriba a la derecha', 'arriba-izquierda' => 'Arriba a la izquierda'] as $v => $t)<option value="{{ $v }}">{{ $t }}</option>@endforeach
                                </select>
                            </x-ui.field>
                            <x-ui.field label="Formato" for="op-formato">
                                <select class="campo" id="op-formato" name="formato"><option value="{n}">1, 2, 3…</option><option value="Página {n}">Página 1</option><option value="{n} de {total}">1 de 5</option><option value="Página {n} de {total}">Página 1 de 5</option></select>
                            </x-ui.field>
                            <div class="grid grid-cols-2 gap-3">
                                <x-ui.field label="Empezar en" for="op-inicio"><input class="campo" type="number" id="op-inicio" name="inicio" value="1" min="0"></x-ui.field>
                                <x-ui.field label="Tamaño" for="op-tamano"><input class="campo" type="number" id="op-tamano" name="tamano" value="11" min="6" max="48"></x-ui.field>
                            </div>
                            <x-ui.field label="Páginas" for="op-paginas" hint="Vacío = todas. Ej.: 2- para no numerar la portada"><input class="campo" id="op-paginas" name="paginas" placeholder="Todas"></x-ui.field>
                            @break
                        @case('proteger')
                            <x-ui.field label="Contraseña nueva" for="op-clave"><input class="campo" type="password" id="op-clave" name="nueva_clave" minlength="4" autocomplete="new-password" required></x-ui.field>
                            <x-ui.field label="Repita la contraseña" for="op-clave2"><input class="campo" type="password" id="op-clave2" data-repetir="nueva_clave" autocomplete="new-password" required></x-ui.field>
                            <fieldset class="space-y-2"><legend class="label-campo">Quien abra el PDF podrá…</legend>
                                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="permitir_imprimir" value="1" class="casilla" checked>Imprimir</label>
                                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="permitir_copiar" value="1" class="casilla">Copiar texto</label>
                                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="permitir_editar" value="1" class="casilla">Editar y rellenar</label>
                            </fieldset>
                            <p class="text-xs text-gray-500">Cifrado AES de 256 bits. Guarde la contraseña: no se puede recuperar.</p>
                            @break
                        @case('desproteger')
                            <x-ui.field label="Contraseña actual del PDF" for="op-clave"><input class="campo" type="password" id="op-clave" name="clave" autocomplete="off" required></x-ui.field>
                            <p class="text-xs text-gray-500">Solo para documentos propios o de los que tiene autorización.</p>
                            @break
                    @endswitch
                </form>
                <div id="pdfError" class="mt-4 hidden rounded-lg bg-red-50 p-3 text-sm text-red-800 ring-1 ring-red-600/20 dark:bg-red-950 dark:text-red-200" role="alert"></div>
                <div id="pdfTrabajando" class="mt-4 hidden" aria-live="polite">
                    <div class="mb-2 flex items-center justify-between text-sm font-semibold text-azul-800"><span id="pdfEstado">Procesando…</span><span id="pdfPorcentaje"></span></div>
                    <div class="pdf-progreso indeterminado"><i></i></div>
                </div>
                <button type="button" id="pdfProcesar" class="btn btn-pri mt-4 w-full text-base" disabled>
                    <x-icono :name="$h['icono']" />{{ ['pdf-a-word' => 'Convertir a Word', 'word-a-pdf' => 'Convertir a PDF', 'imagen-a-pdf' => 'Crear PDF', 'pdf-a-imagen' => 'Convertir a imágenes', 'unir' => 'Unir PDF', 'dividir' => 'Dividir PDF', 'comprimir' => 'Comprimir PDF', 'marca-agua' => 'Poner marca de agua', 'numerar' => 'Numerar páginas', 'proteger' => 'Proteger PDF', 'desproteger' => 'Quitar contraseña'][$h['clave']] ?? 'Procesar' }}
                </button>
            </x-ui.panel>

            <div id="pdfResultado" class="pdf-resultado hidden" tabindex="-1"></div>

            @if($otras->isNotEmpty())
                <div class="rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-900/5 dark:bg-gray-800">
                    <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-gray-500">También le puede servir</p>
                    @foreach($otras as $o)
                        <a href="{{ route('pdf.herramienta', $o['clave']) }}" class="flex items-center gap-3 rounded-lg p-2 text-sm font-semibold text-gray-700 no-underline hover:bg-gray-50 dark:text-gray-200 dark:hover:bg-gray-700">
                            <span class="pdf-icono pdf-c-{{ $o['color'] }} size-8 rounded-lg"><x-icono :name="$o['icono']" class="!size-4" /></span>{{ $o['titulo'] }}
                        </a>
                    @endforeach
                </div>
            @endif
        </aside>
    </div>
    <noscript><div class="mt-4 rounded-lg bg-red-50 p-3 text-sm text-red-800">Las herramientas PDF necesitan JavaScript activado.</div></noscript>

    @include('pdf._iconos')
    @push('scripts')
        <script src="{{ asset('js/pdf-comun.js') }}?v={{ filemtime(public_path('js/pdf-comun.js')) }}"></script>
        <script src="{{ asset('js/pdf-herramientas.js') }}?v={{ filemtime(public_path('js/pdf-herramientas.js')) }}"></script>
    @endpush
</x-layout>
