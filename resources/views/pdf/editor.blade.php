<x-layout :titulo="$h['titulo'].' · Herramientas PDF'" activo="pdf">
    <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
        <div class="flex min-w-0 items-center gap-3">
            <span class="pdf-icono pdf-c-{{ $h['color'] }}"><x-icono :name="$h['icono']" /></span>
            <div class="min-w-0">
                <a href="{{ route('pdf.index') }}" class="inline-flex items-center gap-1 text-xs font-semibold text-azul-800 hover:underline dark:text-blue-200"><x-icono name="arrow-left" class="size-3.5" />Herramientas PDF</a>
                <h1 class="text-xl font-bold text-azul-950 dark:text-gray-100">{{ $h['titulo'] }}</h1>
            </div>
        </div>
        <label class="hidden min-w-[220px] items-center gap-2 text-sm sm:flex" id="edNombreCaja">
            <span class="label-campo mb-0">Nombre</span>
            <input class="campo py-2" id="edNombre" maxlength="80" placeholder="documento">
            <span class="text-gray-400">.pdf</span>
        </label>
    </div>

    <div id="pdfEditor" class="pdf-editor"
         data-modo="{{ $modo }}"
         data-trabajo="{{ $trabajo }}"
         data-max-mb="{{ $maxMb }}"
         data-crear="{{ route('pdf.crear') }}"
         data-base="{{ url('herramientas-pdf/trabajos') }}"
         data-driver='@json($driver)'>

        {{-- Barra principal --}}
        <div class="pdf-barra" role="toolbar" aria-label="Herramientas del editor">
            <div class="pdf-pestanas" role="tablist">
                <button type="button" role="tab" id="tabPaginas" aria-selected="false" aria-controls="vistaPaginas"><x-icono name="layout-grid" class="size-4" />Páginas</button>
                <button type="button" role="tab" id="tabEditar" aria-selected="true" aria-controls="vistaEditar"><x-icono name="pen-line" class="size-4" />Escribir y firmar</button>
            </div>
            <span class="pdf-sep"></span>

            <div class="flex flex-wrap items-center gap-1" data-solo="paginas">
                <label class="pdf-herr cursor-pointer" title="Agregar otro PDF al final"><x-icono name="file-plus-2" /><span class="hidden lg:inline">Agregar PDF</span><input type="file" id="edAgregar" accept=".pdf" multiple class="sr-only" aria-label="Agregar PDF"></label>
                <button type="button" class="pdf-herr" id="edSelTodo" title="Seleccionar todas"><x-icono name="square-check" /><span class="hidden lg:inline">Todas</span></button>
                <button type="button" class="pdf-herr" id="edGirarIzq" title="Girar a la izquierda (seleccionadas o todas)"><x-icono name="rotate-ccw" /></button>
                <button type="button" class="pdf-herr" id="edGirarDer" title="Girar a la derecha (seleccionadas o todas)"><x-icono name="rotate-cw" /></button>
                <button type="button" class="pdf-herr" id="edDuplicar" title="Duplicar seleccionadas" disabled><x-icono name="copy" /></button>
                <button type="button" class="pdf-herr text-red-700 dark:text-red-300" id="edEliminar" title="Eliminar seleccionadas" disabled><x-icono name="trash-2" /><span class="hidden lg:inline">Eliminar</span></button>
            </div>

            <div class="flex flex-wrap items-center gap-1" data-solo="editar">
                <button type="button" class="pdf-herr" data-herr="mover" aria-pressed="true" title="Seleccionar y mover (V)"><x-icono name="mouse-pointer-2" /></button>
                <button type="button" class="pdf-herr" data-herr="texto" aria-pressed="false" title="Escribir texto (T)"><x-icono name="type" /><span class="hidden xl:inline">Texto</span></button>
                <button type="button" class="pdf-herr" id="edFirma" title="Firmar"><x-icono name="signature" /><span class="hidden xl:inline">Firma</span></button>
                <label class="pdf-herr cursor-pointer" title="Poner una imagen o logo"><x-icono name="image" /><span class="hidden xl:inline">Imagen</span><input type="file" id="edImagen" accept="image/png,image/jpeg,image/webp" class="sr-only" aria-label="Poner imagen"></label>
                <button type="button" class="pdf-herr" data-herr="tapar" aria-pressed="false" title="Tapar con blanco (borrar texto)"><x-icono name="eraser" /><span class="hidden xl:inline">Tapar</span></button>
                <button type="button" class="pdf-herr" data-herr="resaltar" aria-pressed="false" title="Resaltar"><x-icono name="highlighter" /></button>
                <button type="button" class="pdf-herr" data-herr="rect" aria-pressed="false" title="Recuadro"><x-icono name="square" /></button>
                <span class="pdf-sep"></span>
                <button type="button" class="pdf-herr" id="edAlejar" title="Alejar"><x-icono name="zoom-out" /></button>
                <button type="button" class="pdf-herr min-w-[56px] text-xs" id="edAjustar" title="Ajustar al ancho">100%</button>
                <button type="button" class="pdf-herr" id="edAcercar" title="Acercar"><x-icono name="zoom-in" /></button>
            </div>

            <span class="ml-auto"></span>
            <button type="button" class="pdf-herr" id="edDeshacer" title="Deshacer (Ctrl+Z)" disabled><x-icono name="undo-2" /></button>
            <button type="button" class="pdf-herr" id="edRehacer" title="Rehacer (Ctrl+Y)" disabled><x-icono name="redo-2" /></button>
        </div>

        {{-- Propiedades del texto / elemento --}}
        <div class="pdf-props hidden" id="edProps" data-solo="editar">
            <span class="text-xs font-semibold uppercase tracking-wide text-gray-500" id="edPropsTitulo">Texto</span>
            <span class="text-sm text-gray-500" id="edPropsVacio">Elija <b>Texto</b> para escribir, o toque algo de la hoja para cambiarlo.</span>
            <select class="campo" id="pFuente" aria-label="Letra" data-p="texto">
                <option value="helv">Helvetica (Arial)</option><option value="helv-negrita">Helvetica negrita</option>
                <option value="tiro">Times</option><option value="tiro-negrita">Times negrita</option><option value="cour">Courier</option>
            </select>
            <input class="campo w-20" type="number" id="pTamano" min="4" max="120" step="1" value="14" aria-label="Tamaño de letra" title="Tamaño" data-p="texto">
            <select class="campo" id="pAlinear" aria-label="Alineación" data-p="texto"><option value="izquierda">Izquierda</option><option value="centro">Centro</option><option value="derecha">Derecha</option></select>
            <input class="campo h-[38px] w-12 p-1" type="color" id="pColor" value="#111827" aria-label="Color" title="Color" data-p="color">
            <span class="ml-auto"></span>
            <button type="button" class="btn btn-sec min-h-[36px] py-1.5" id="pTodas" data-p="imagen" title="Copiar a todas las páginas (ej.: firma o sello en cada hoja)"><x-icono name="copy" />En todas las páginas</button>
            <button type="button" class="btn btn-sec min-h-[36px] py-1.5 text-red-700" id="pBorrar"><x-icono name="trash-2" />Quitar</button>
        </div>

        <div class="pdf-cuerpo">
            {{-- Sin documento --}}
            <div class="pdf-vacio" id="edVacio">
                <div class="pdf-zona w-full max-w-2xl" id="edZona">
                    <input type="file" id="edEntrada" accept=".pdf" multiple aria-label="Elegir PDF">
                    <span class="pdf-icono pdf-c-{{ $h['color'] }} size-16 rounded-2xl"><x-icono name="cloud-upload" class="!size-8" /></span>
                    <strong>Arrastre su PDF aquí</strong>
                    <span>o toque para elegir · puede subir varios y se juntan · hasta {{ $maxMb }} MB cada uno</span>
                </div>
                <div id="edCargando" class="mt-6 hidden w-full max-w-md text-center" aria-live="polite">
                    <p class="mb-2 text-sm font-semibold text-azul-800 dark:text-blue-200" id="edCargandoTexto">Preparando páginas…</p>
                    <div class="pdf-progreso"><i style="width:5%"></i></div>
                </div>
            </div>

            {{-- Vista de páginas --}}
            <div class="pdf-mesa hidden" id="vistaPaginas" role="tabpanel" aria-labelledby="tabPaginas">
                <p class="mb-4 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-gray-500"><span class="pdf-ayuda-raton inline-flex items-center gap-1.5"><x-icono name="move" class="size-4" />Arrastre para ordenar</span><span class="pdf-solo-tactil items-center gap-1.5"><x-icono name="arrow-left-right" class="size-4" />Use las flechas para ordenar</span><span class="inline-flex items-center gap-1.5"><x-icono name="mouse-pointer-click" class="size-4" />Toque para seleccionar<span class="pdf-ayuda-raton">&nbsp;(Mayús = varias)</span></span></p>
                <div class="pdf-paginas" id="edPaginas"></div>
            </div>

            {{-- Vista de edición --}}
            <nav class="pdf-lado hidden" id="edLado" aria-label="Páginas"></nav>
            <div class="pdf-mesa hidden" id="vistaEditar" role="tabpanel" aria-labelledby="tabEditar">
                <div class="mb-3 flex items-center justify-center gap-2 text-sm md:hidden">
                    <button type="button" class="btn btn-sec min-h-[36px] px-3 py-1" id="edAnterior" aria-label="Página anterior"><x-icono name="chevron-left" /></button>
                    <span id="edPagTexto" class="font-semibold text-gray-600 dark:text-gray-300"></span>
                    <button type="button" class="btn btn-sec min-h-[36px] px-3 py-1" id="edSiguiente" aria-label="Página siguiente"><x-icono name="chevron-right" /></button>
                </div>
                <div class="pdf-hoja" id="edHoja"><img alt="" id="edHojaImg"><div class="pdf-capa" id="edCapa"></div></div>
                <p class="mt-3 text-center text-xs text-gray-500" id="edAyuda">Elija una herramienta arriba. Doble clic en un texto para cambiarlo.</p>
            </div>
        </div>

        <div class="pdf-pie-editor">
            <p class="text-sm text-gray-500" id="edResumen">Sin documento</p>
            <div class="flex flex-wrap items-center gap-2">
                <span id="edGuardando" class="hidden items-center gap-2 text-sm font-semibold text-azul-800 dark:text-blue-200"><span class="inline-block size-4 animate-spin rounded-full border-2 border-current border-r-transparent"></span>Creando PDF…</span>
                <button type="button" class="btn btn-pri text-base" id="edGuardar" disabled><x-icono name="download" />Descargar PDF</button>
            </div>
        </div>
    </div>

    {{-- Firma --}}
    <div class="pdf-modal hidden" id="modalFirma" role="dialog" aria-modal="true" aria-labelledby="firmaTitulo">
        <div>
            <div class="mb-4 flex items-center justify-between">
                <h2 id="firmaTitulo" class="flex items-center gap-2 text-lg font-bold text-azul-950 dark:text-gray-100"><x-icono name="signature" class="size-5" />Su firma</h2>
                <button type="button" class="pdf-herr" data-cerrar aria-label="Cerrar"><x-icono name="x" /></button>
            </div>
            <div class="pdf-pestanas mb-4 w-full" role="tablist">
                <button type="button" role="tab" class="flex-1 justify-center" data-ftab="dibujar" aria-selected="true"><x-icono name="pen-line" class="size-4" />Dibujar</button>
                <button type="button" role="tab" class="flex-1 justify-center" data-ftab="escribir" aria-selected="false"><x-icono name="keyboard" class="size-4" />Escribir</button>
                <button type="button" role="tab" class="flex-1 justify-center" data-ftab="subir" aria-selected="false"><x-icono name="upload" class="size-4" />Subir</button>
            </div>
            <div data-fpanel="dibujar">
                <canvas class="pdf-firma-lienzo" id="firmaLienzo" aria-label="Dibuje su firma con el dedo o el mouse"></canvas>
                <div class="mt-2 flex items-center justify-between text-sm">
                    <span class="flex items-center gap-2">@foreach(['#0b1f4d' => 'Azul oscuro', '#111827' => 'Negro', '#1d4ed8' => 'Azul'] as $c => $n)<button type="button" class="size-7 rounded-full ring-2 ring-offset-2 ring-transparent aria-pressed:ring-azul-800" style="background:{{ $c }}" data-fcolor="{{ $c }}" aria-label="Tinta {{ $n }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}"></button>@endforeach</span>
                    <button type="button" class="font-semibold text-azul-800 hover:underline dark:text-blue-200" id="firmaLimpiar">Borrar y repetir</button>
                </div>
            </div>
            <div data-fpanel="escribir" class="hidden space-y-3">
                <input class="campo" id="firmaTexto" maxlength="60" placeholder="Escriba su nombre" aria-label="Nombre para la firma">
                <div class="grid gap-2" id="firmaEstilos"></div>
            </div>
            <div data-fpanel="subir" class="hidden">
                <label class="pdf-zona min-h-[160px]"><input type="file" id="firmaArchivo" accept="image/png,image/jpeg,image/webp" aria-label="Subir imagen de la firma"><x-icono name="image-up" class="size-8 text-azul-800" /><strong>Suba una foto de su firma o sello</strong><span>PNG con fondo transparente queda mejor</span></label>
                <img id="firmaVista" alt="Vista previa de la firma" class="mx-auto mt-3 hidden max-h-28">
            </div>
            <label class="mt-4 flex items-center gap-2 text-sm"><input type="checkbox" class="casilla" id="firmaTodas">Poner en todas las páginas</label>
            <div class="mt-5 flex justify-end gap-2">
                <button type="button" class="btn btn-sec" data-cerrar>Cancelar</button>
                <button type="button" class="btn btn-pri" id="firmaUsar"><x-icono name="check" />Usar firma</button>
            </div>
        </div>
    </div>

    {{-- Resultado --}}
    <div class="pdf-modal hidden" id="modalListo" role="dialog" aria-modal="true" aria-labelledby="listoTitulo">
        <div class="text-center">
            <span class="pdf-ok mx-auto inline-flex size-14 items-center justify-center rounded-full bg-emerald-50 text-emerald-600"><x-icono name="circle-check" class="size-8" /></span>
            <h2 id="listoTitulo" class="mt-3 text-lg font-bold text-azul-950 dark:text-gray-100">¡Su PDF está listo!</h2>
            <p class="mt-1 break-all text-sm text-gray-500" id="listoNombre"></p>
            <a class="btn btn-pri mt-5 w-full text-base" id="listoDescargar" download><x-icono name="download" />Descargar</a>
            @if($driver)
                <div class="mt-4 rounded-xl bg-blue-50 p-3 text-left text-sm dark:bg-blue-950">
                    <p class="mb-2 flex items-center gap-2 font-semibold text-azul-950 dark:text-blue-100"><x-icono name="hard-drive" class="size-4" />Guardar en Driver</p>
                    <div class="grid gap-2 sm:grid-cols-2">
                        <button type="button" class="btn btn-sec" data-driver-guardar="version" title="Reemplaza «{{ $driver['nombre'] }}»; la versión anterior queda en el historial"><x-icono name="history" />Como nueva versión</button>
                        <button type="button" class="btn btn-sec" data-driver-guardar="copia"><x-icono name="file-plus-2" />Como archivo nuevo</button>
                    </div>
                </div>
            @endif
            <div class="mt-2 grid grid-cols-2 gap-2">
                <a class="btn btn-sec" id="listoVer" target="_blank" rel="noopener"><x-icono name="eye" />Ver</a>
                <button type="button" class="btn btn-sec" data-cerrar><x-icono name="pen-line" />Seguir editando</button>
            </div>
        </div>
    </div>

    <noscript><div class="mt-4 rounded-lg bg-red-50 p-3 text-sm text-red-800">El editor necesita JavaScript activado.</div></noscript>
    @include('pdf._iconos')
    @push('scripts')
        <script src="{{ asset('js/pdf-comun.js') }}?v={{ filemtime(public_path('js/pdf-comun.js')) }}"></script>
        <script src="{{ asset('js/pdf-editor.js') }}?v={{ filemtime(public_path('js/pdf-editor.js')) }}"></script>
    @endpush
</x-layout>
