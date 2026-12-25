{{-- Selector de diseño del CV: tira rápida + galería con vista previa. Lo comparten el perfil, los envíos a empresas y Telegram. --}}
@php
    use App\Services\CvDatos as D;
    $disenoSeleccionado = is_string($disenoSeleccionado ?? null) && array_key_exists($disenoSeleccionado, D::DISENOS) ? $disenoSeleccionado : 'esencial';
    $totalDisenos = count(D::DISENOS);
    $mini = fn (string $k) => asset('images/cv/mini/'.$k.'.webp').'?v='.@filemtime(public_path('images/cv/mini/'.$k.'.webp'));
    $filtrosCv = ['todos' => 'Todos', 'recomendados' => 'Recomendados', 'nuevos' => 'Nuevos', 'foto' => 'Con foto', 'sencillos' => 'Sencillos', 'color' => 'Con color', 'ats' => 'ATS'];
@endphp
<div class="cvs" data-cvs>
    <div class="mb-2 flex items-center justify-between gap-2"><p class="label-campo !mb-0">Diseño del currículum</p><span class="truncate text-sm font-semibold text-azul-800" id="cv-selected-name" aria-live="polite"></span></div>
    {{-- Elegir en un toque --}}
    <div class="cvs-tira" role="group" aria-label="Diseños recomendados">
        @foreach(D::RECOMENDADOS as $k)
            <button type="button" data-rapido="{{ $k }}" title="{{ D::DISENOS[$k] }}"><img src="{{ $mini($k) }}" alt="" width="408" height="528" loading="lazy"><span>{{ D::DISENOS[$k] }}</span></button>
        @endforeach
    </div>
    <button type="button" id="cv-open-gallery" class="btn btn-pri mt-2 w-full" aria-haspopup="dialog" aria-controls="cv-gallery"><x-icono name="layout-template" class="size-5"/>Ver los {{ $totalDisenos }} diseños</button>
    <p id="cv-ats-note" hidden class="mt-2 rounded-lg border border-blue-200 bg-blue-50 p-3 text-xs text-blue-900">ATS utiliza una columna, texto seleccionable y títulos claros, sin foto ni gráficos. Puede ocupar más de una página para conservar la legibilidad.</p>

    <dialog id="cv-gallery" class="cvs-dialogo" aria-labelledby="cv-gallery-title">
        <header class="cvs-cab">
            <div class="flex items-center gap-3">
                <h3 id="cv-gallery-title" class="min-w-0 flex-1 truncate text-lg font-bold text-azul-950">Elija su diseño</h3>
                <label class="cvs-buscar"><x-icono name="search" class="size-4 shrink-0 text-gray-400"/><input id="cv-design-search" type="search" placeholder="Buscar" aria-label="Buscar diseño" autocomplete="off"></label>
                <button type="button" id="cv-close-gallery" class="cvs-cerrar" aria-label="Cerrar galería"><x-icono name="x" class="size-5"/></button>
            </div>
            <div class="cvs-filtros" role="group" aria-label="Filtrar diseños">
                @foreach($filtrosCv as $f => $t)<button type="button" data-filter="{{ $f }}" aria-pressed="{{ $f === 'todos' ? 'true' : 'false' }}">{{ $t }} <small>{{ $f === 'todos' ? $totalDisenos : count(array_filter(array_keys(D::DISENOS), fn ($k) => in_array($f, D::filtros($k), true))) }}</small></button>@endforeach
            </div>
        </header>
        <div class="cvs-cuerpo">
            <div id="cv-gallery-list" class="cvs-lista" tabindex="0" aria-label="Diseños">
                <div class="cvs-rejilla">
                    @foreach(D::DISENOS as $k => $t)
                        <div class="jz-diseno cv-choice" data-clave="{{ $k }}" data-title="{{ $t }}" data-description="{{ D::DESCRIPCION[$k] }}" data-filtros="{{ implode(' ', D::filtros($k)) }}" data-paleta="{{ D::PALETAS_NUEVAS[$k] ?? '' }}" data-grande="{{ asset('images/cv/'.$k.'.png') }}">
                            <input type="radio" name="diseno" value="{{ $k }}" class="sr-only" tabindex="-1" aria-hidden="true" @checked($disenoSeleccionado === $k)>
                            <button type="button" data-ver aria-label="Ver el diseño {{ $t }}">
                                <span class="cvs-img"><img loading="lazy" src="{{ $mini($k) }}" alt="" width="408" height="528">@if(in_array($k, D::NUEVOS, true))<em>Nuevo</em>@endif<b data-selected hidden><x-icono name="check" class="size-3.5"/>En uso</b></span>
                                <strong>{{ $t }}</strong>
                            </button>
                        </div>
                    @endforeach
                </div>
                <p id="cv-no-results" hidden class="py-12 text-center text-sm text-gray-500">No encontramos diseños con esa búsqueda.</p>
            </div>
            <aside class="cvs-previa" id="cv-previa" aria-label="Vista previa del diseño">
                <div class="cvs-hoja" id="cv-previa-hoja"><img id="cv-previa-img" alt="Vista previa del diseño"><iframe id="cv-previa-marco" title="Su CV con este diseño" tabindex="-1" hidden></iframe><span class="cvs-cargando" id="cv-previa-cargando" hidden></span></div>
                <div class="cvs-pie">
                    <div class="flex items-center gap-2">
                        <button type="button" class="cvs-flecha" data-paso="-1" aria-label="Diseño anterior"><x-icono name="chevron-left" class="size-5"/></button>
                        <div class="min-w-0 flex-1 text-center"><strong id="cv-previa-nombre" class="block truncate text-base text-azul-950" aria-live="polite"></strong><small id="cv-previa-texto" class="block text-xs leading-snug text-gray-500"></small></div>
                        <button type="button" class="cvs-flecha" data-paso="1" aria-label="Diseño siguiente"><x-icono name="chevron-right" class="size-5"/></button>
                    </div>
                    <div class="cvs-colores" id="cv-previa-colores" role="group" aria-label="Color" hidden></div>
                    <div class="flex gap-2"><button type="button" class="btn btn-sec cvs-volver" id="cv-previa-volver">Volver</button><button type="button" class="btn btn-pri flex-1" id="cv-usar"><x-icono name="check" class="size-5"/><span>Usar este diseño</span></button></div>
                </div>
            </aside>
        </div>
    </dialog>
</div>
