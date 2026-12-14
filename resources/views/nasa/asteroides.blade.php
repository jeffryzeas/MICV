<x-layout titulo="Asteroides y bólidos · NASA" activo="nasa">
<div class="nasa" data-nasa="asteroides" data-api="{{ url('nasa/api') }}" data-base="{{ url('nasa') }}">
    @include('nasa._marco', ['titulo' => 'Asteroides y bólidos', 'subtitulo' => 'Qué rocas espaciales pasan cerca de la Tierra, cuáles vigila la NASA y dónde cayeron bólidos.'])
    <div class="mb-4 flex flex-wrap gap-2" role="tablist">
        <button type="button" class="nasa-btn activo" data-ast="semana"><x-icono name="orbit" class="size-4"/>Esta semana</button>
        <button type="button" class="nasa-btn" data-ast="cercanos"><x-icono name="radar" class="size-4"/>Próximos acercamientos</button>
        <button type="button" class="nasa-btn" data-ast="riesgo"><x-icono name="shield-alert" class="size-4"/>Vigilancia de impactos</button>
        <button type="button" class="nasa-btn" data-ast="bolidos"><x-icono name="flame" class="size-4"/>Bólidos</button>
    </div>
    <div id="ast-contenido"></div>
</div>
@include('nasa._js', ['leaflet' => true])
<link rel="stylesheet" href="{{ asset('vendor/leaflet/leaflet.css') }}">
</x-layout>
