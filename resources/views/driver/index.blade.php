<x-layout titulo="Driver" activo="driver">
    <div id="driver" class="drv" data-arranque='@json($arranque)'>
        {{-- Barra lateral --}}
        <aside class="drv-lado" id="drvLado" aria-label="Secciones del Driver">
            @if($arranque['dueno'])
                <div class="relative hidden lg:block">
                    <button type="button" class="drv-nuevo" id="drvNuevo" aria-haspopup="menu"><x-icono name="plus" class="size-5" />Nuevo</button>
                </div>
            @endif
            <nav class="drv-secciones" id="drvNav">
                @if($arranque['dueno'])
                    <button type="button" class="drv-nav" data-vista="unidad"><x-icono name="hard-drive" />Mi unidad</button>
                    <button type="button" class="drv-nav" data-vista="compartido"><x-icono name="users" />Compartidos por mí</button>
                @else
                    <button type="button" class="drv-nav" data-vista="compartido"><x-icono name="users" />Compartido conmigo</button>
                @endif
                <button type="button" class="drv-nav" data-vista="recientes"><x-icono name="clock" />Recientes</button>
                @if($arranque['dueno'])
                    <button type="button" class="drv-nav" data-vista="favoritos"><x-icono name="star" />Favoritos</button>
                    <button type="button" class="drv-nav" data-vista="enlaces"><x-icono name="link" />Enlaces públicos</button>
                    <button type="button" class="drv-nav" data-vista="actividad"><x-icono name="history" />Actividad</button>
                    <button type="button" class="drv-nav" data-vista="papelera"><x-icono name="trash-2" />Papelera</button>
                @endif
            </nav>
            @if($arranque['dueno'])
                <div class="drv-espacio" id="drvEspacio" aria-live="polite">
                    <div class="flex items-center gap-2 font-semibold text-gray-700"><x-icono name="hard-drive" class="size-4" />Espacio</div>
                    <div class="drv-barra"><i style="width:0"></i></div>
                    <span data-texto>Calculando…</span>
                </div>
            @endif
        </aside>

        <div class="drv-principal">
            {{-- Cabecera --}}
            <div class="drv-cabeza">
                <label class="drv-buscar">
                    <x-icono name="search" class="size-5 shrink-0 text-gray-500" />
                    <input type="search" id="drvBuscar" placeholder="Buscar en Driver" aria-label="Buscar en Driver" autocomplete="off">
                    <select id="drvClase" class="hidden border-0 bg-transparent py-1 pr-7 text-xs font-semibold text-gray-600 focus:ring-0 sm:block" aria-label="Tipo de archivo">
                        <option value="">Todo</option><option value="imagen">Fotos</option><option value="video">Videos</option><option value="audio">Audio</option><option value="pdf">PDF</option><option value="office">Documentos</option><option value="comprimido">Comprimidos</option>
                    </select>
                </label>
                <button type="button" class="btn btn-pri hidden shrink-0" id="drvNuevoArriba" aria-haspopup="menu"><x-icono name="plus" />Nuevo</button>
                <button type="button" class="drv-icono-btn" id="drvVerInfo" aria-pressed="false" title="Detalles" aria-label="Ver detalles"><x-icono name="info" /></button>
            </div>
            <div class="drv-cabeza min-h-[57px] border-b-0 pb-0">
                <div class="drv-migas" id="drvMigas" aria-label="Ubicación"></div>
                <div class="drv-modos" id="drvModos" role="group" aria-label="Forma de ver">
                    <button type="button" id="drvModoGaleria" data-modo="galeria" aria-pressed="false" title="Galería de fotos" aria-label="Ver como galería de fotos"><x-icono name="images" /></button>
                    <button type="button" id="drvModoCuadros" data-modo="cuadros" aria-pressed="true" title="Cuadrícula" aria-label="Ver como cuadrícula"><x-icono name="layout-grid" /></button>
                    <button type="button" id="drvModoLista" data-modo="lista" aria-pressed="false" title="Lista" aria-label="Ver como lista"><x-icono name="list" /></button>
                </div>
                <div class="flex items-center gap-1" id="drvOrden">
                    <label class="sr-only" for="drvOrdenar">Ordenar por</label>
                    <select id="drvOrdenar" class="campo w-auto border-0 bg-transparent py-1.5 pr-8 text-sm font-semibold shadow-none">
                        <option value="nombre">Nombre</option><option value="modificado">Modificado</option><option value="tamano">Tamaño</option><option value="tipo">Tipo</option>
                    </select>
                    <button type="button" class="drv-icono-btn" id="drvSentido" title="Cambiar el sentido" aria-label="Cambiar el sentido del orden"><x-icono name="arrow-up" /></button>
                </div>
            </div>
            <div class="hidden px-3 pt-2 sm:px-5" id="drvSeleccionCaja">
                <div class="drv-seleccion" id="drvSeleccion" role="toolbar" aria-label="Acciones de la selección"></div>
            </div>

            <div class="drv-cuerpo">
                <section class="drv-zona" id="drvZona" tabindex="-1" aria-live="polite" aria-busy="true">
                    <div class="drv-vacio"><span class="inline-block size-10 animate-spin rounded-full border-4 border-gray-200 border-t-azul-800"></span></div>
                </section>
                <aside class="drv-info cerrada" id="drvInfo" aria-label="Detalles"></aside>
            </div>
        </div>

        <input type="file" id="drvArchivos" multiple class="sr-only" tabindex="-1" aria-hidden="true">
        <input type="file" id="drvFotos" accept="image/*,video/*" multiple class="sr-only" tabindex="-1" aria-hidden="true">
        <input type="file" id="drvCarpetaSubir" webkitdirectory multiple class="sr-only" tabindex="-1" aria-hidden="true">
        <input type="file" id="drvVersion" class="sr-only" tabindex="-1" aria-hidden="true">
    </div>

    @include('driver._iconos')
    @push('scripts')
        <script src="{{ asset('js/driver/comun.js') }}?v={{ filemtime(public_path('js/driver/comun.js')) }}"></script>
        <script src="{{ asset('js/hls-video.js') }}?v={{ filemtime(public_path('js/hls-video.js')) }}" data-hls="{{ asset('vendor/hls.min.js') }}?v=1.7.4"></script>
        <script src="{{ asset('js/driver/reproductor.js') }}?v={{ filemtime(public_path('js/driver/reproductor.js')) }}"></script>
        <script src="{{ asset('js/driver/visor.js') }}?v={{ filemtime(public_path('js/driver/visor.js')) }}"></script>
        <script src="{{ asset('js/driver/app.js') }}?v={{ filemtime(public_path('js/driver/app.js')) }}"></script>
    @endpush
</x-layout>
