<x-layout titulo="Tierra en vivo · NASA" activo="nasa">
<div class="nasa" data-nasa="tierra" data-api="{{ url('nasa/api') }}" data-base="{{ url('nasa') }}">
    @include('nasa._marco', ['titulo' => 'Tierra en vivo', 'subtitulo' => 'Imágenes satelitales de cualquier día (Earthdata GIBS), eventos naturales activos y el planeta completo desde el espacio.'])
    <script type="application/json" id="tierra-capas">{!! json_encode($capas, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
    <script type="application/json" id="tierra-categorias">{!! json_encode($categorias, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
    <div class="grid gap-4 xl:grid-cols-[minmax(0,1fr)_340px]">
        <section class="nasa-panel">
            <div class="nasa-barra">
                <label class="min-w-[220px] flex-1">Capa satelital
                    <select id="tierra-capa" class="nasa-campo w-full">@foreach($capas as $c)<option value="{{ $c['clave'] }}">{{ $c['nombre'] }}</option>@endforeach</select>
                </label>
                <button type="button" id="tierra-dia-ant" class="nasa-btn" aria-label="Día anterior"><x-icono name="chevron-left" class="size-4"/></button>
                <label>Día<input type="date" id="tierra-fecha" class="nasa-campo" min="2000-03-01"></label>
                <button type="button" id="tierra-dia-sig" class="nasa-btn" aria-label="Día siguiente"><x-icono name="chevron-right" class="size-4"/></button>
                <label>Opacidad<input type="range" id="tierra-opacidad" min="0.2" max="1" step="0.05" value="1" class="accent-oro-500"></label>
            </div>
            <p id="tierra-capa-desc" class="nasa-sub mb-3"></p>
            <div id="tierra-mapa" class="nasa-mapa"></div>
            <p class="nasa-sub mt-2 text-xs">Las fotos de hoy se completan durante el día; si ve franjas negras, pruebe el día anterior.</p>
        </section>
        <aside class="nasa-panel flex max-h-[760px] flex-col">
            <h2><x-icono name="triangle-alert" class="size-5"/>Eventos naturales <span id="tierra-eventos-total" class="nasa-chip ml-auto"></span></h2>
            <select id="tierra-cat" class="nasa-campo mb-3 w-full" aria-label="Categoría">
                <option value="">Todas las categorías</option>
                @foreach($categorias as $k => [$n])<option value="{{ $k }}">{{ $n }}</option>@endforeach
            </select>
            <div id="tierra-resumen" class="mb-3"></div>
            <div id="tierra-eventos" class="nasa-lista min-h-0 flex-1 overflow-y-auto pr-1"></div>
        </aside>
    </div>
    <section class="nasa-panel mt-4">
        <div class="mb-3 flex flex-wrap items-end justify-between gap-3">
            <div><h2 class="!mb-1"><x-icono name="earth" class="size-5"/>La Tierra completa (EPIC)</h2><p class="nasa-sub">Fotos del planeta entero tomadas por la cámara EPIC del satélite DSCOVR, a 1,5 millones de km.</p></div>
            <div class="nasa-barra !mb-0">
                <label>Tipo<select id="epic-tipo" class="nasa-campo"><option value="natural">Color natural</option><option value="enhanced">Color realzado</option></select></label>
                <label>Fecha<select id="epic-fecha" class="nasa-campo"><option value="">Las más recientes</option></select></label>
            </div>
        </div>
        <div id="epic" class="grid gap-3"></div>
    </section>
</div>
@include('nasa._js', ['leaflet' => true])
<link rel="stylesheet" href="{{ asset('vendor/leaflet/leaflet.css') }}">
</x-layout>
