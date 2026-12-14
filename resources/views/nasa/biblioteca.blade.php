<x-layout titulo="Biblioteca de imágenes · NASA" activo="nasa">
<div class="nasa" data-nasa="biblioteca" data-api="{{ url('nasa/api') }}" data-base="{{ url('nasa') }}">
    @include('nasa._marco', ['titulo' => 'Biblioteca de imágenes y videos', 'subtitulo' => 'Más de 140 000 fotos, videos y audios oficiales de la NASA. Puede buscar en español.'])
    <section class="nasa-panel mb-4">
        <form id="bib-form" class="nasa-barra !mb-3">
            <label class="min-w-[240px] flex-[2]">Buscar<input type="search" name="q" class="nasa-campo w-full" maxlength="100" placeholder="Ej.: luna, Apolo 11, huracán, James Webb"></label>
            <label>Tipo<select name="tipo" class="nasa-campo"><option value="">Todo</option><option value="image">Imágenes</option><option value="video">Videos</option><option value="audio">Audio</option></select></label>
            <label>Desde (año)<input type="number" name="desde" class="nasa-campo w-28" min="1920" max="{{ date('Y') }}"></label>
            <label>Hasta (año)<input type="number" name="hasta" class="nasa-campo w-28" min="1920" max="{{ date('Y') }}"></label>
            <button class="nasa-btn pri"><x-icono name="search" class="size-4"/>Buscar</button>
        </form>
        <div class="flex flex-wrap gap-2">@foreach($sugerencias as $s)<button type="button" class="nasa-btn chico" data-sugerencia="{{ $s }}">{{ $s }}</button>@endforeach</div>
    </section>
    <p id="bib-info" class="nasa-sub mb-3"></p>
    <div id="bib-grid" class="nasa-galeria"></div>
    <div id="bib-pie" class="mt-4 flex justify-center"></div>
</div>
@include('nasa._js')
</x-layout>
