<x-layout titulo="Clima espacial · NASA" activo="nasa">
<div class="nasa" data-nasa="clima" data-api="{{ url('nasa/api') }}" data-base="{{ url('nasa') }}">
    @include('nasa._marco', ['titulo' => 'Clima espacial', 'subtitulo' => 'Llamaradas del Sol, tormentas geomagnéticas y avisos oficiales (DONKI, NASA).'])
    <div id="clima-resumen" class="mb-6"></div>
    <section class="nasa-panel">
        <h2><x-icono name="sun" class="size-5"/>Registro de eventos</h2>
        <div class="mb-3 flex flex-wrap gap-2">
            @foreach($tipos as $k => $n)<button type="button" @class(['nasa-btn chico', 'activo' => $loop->first]) data-clima="{{ $k }}">{{ $n }}</button>@endforeach
        </div>
        <div class="nasa-barra">
            <label>Desde<input type="date" id="clima-desde" class="nasa-campo" min="2010-01-01"></label>
            <label>Hasta<input type="date" id="clima-hasta" class="nasa-campo" min="2010-01-01"></label>
            <button type="button" id="clima-ir" class="nasa-btn pri">Consultar</button>
        </div>
        <div id="clima-lista"></div>
    </section>
</div>
@include('nasa._js')
</x-layout>
