<x-layout titulo="Exoplanetas · NASA" activo="nasa">
<div class="nasa" data-nasa="exoplanetas" data-api="{{ url('nasa/api') }}" data-base="{{ url('nasa') }}">
    @include('nasa._marco', ['titulo' => 'Exoplanetas', 'subtitulo' => 'Planetas confirmados alrededor de otras estrellas (NASA Exoplanet Archive).'])
    <div id="exo-resumen" class="mb-6"></div>
    <section class="nasa-panel">
        <h2><x-icono name="telescope" class="size-5"/>Explorar planetas</h2>
        <form id="exo-form" class="nasa-barra">
            <label class="min-w-[200px] flex-1">Nombre, estrella o telescopio<input type="search" name="q" class="nasa-campo w-full" maxlength="60" placeholder="Ej.: TRAPPIST, Kepler, TESS"></label>
            <label>Método<select name="metodo" class="nasa-campo"><option value="">Todos</option>@foreach($metodos as $k => $n)<option value="{{ $k }}">{{ $n }}</option>@endforeach</select></label>
            <label>Ordenar<select name="orden" class="nasa-campo">@foreach($ordenes as $k => $n)<option value="{{ $k }}">{{ $n }}</option>@endforeach</select></label>
            <label class="!flex !flex-row items-center gap-2 self-center normal-case tracking-normal"><input type="checkbox" name="habitables" value="1" class="accent-oro-500">Solo zona habitable</label>
            <button class="nasa-btn pri">Buscar</button>
        </form>
        <div id="exo-lista"></div>
        <div id="exo-pie" class="mt-3"></div>
    </section>
</div>
@include('nasa._js')
</x-layout>
