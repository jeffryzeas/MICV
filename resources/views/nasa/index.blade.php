<x-layout titulo="NASA" activo="nasa">
<div class="nasa" data-nasa="index" data-api="{{ url('nasa/api') }}" data-base="{{ url('nasa') }}">
    @include('nasa._marco')
    <div id="nasa-hero" class="mb-6"><div class="nasa-esqueleto h-[420px]"></div></div>
    <h2 class="nasa-h2"><x-icono name="satellite" class="size-5"/>Explore</h2>
    @php
        $rutas = ['apod' => 'nasa.apod', 'asteroides' => 'nasa.asteroides', 'tierra' => 'nasa.tierra', 'clima' => 'nasa.clima', 'biblioteca' => 'nasa.biblioteca', 'exoplanetas' => 'nasa.exoplanetas'];
        $dato = ['asteroides' => 'asteroides', 'tierra' => 'eventos', 'clima' => 'clima', 'exoplanetas' => 'exoplanetas'];
    @endphp
    <div class="nasa-modulos">
        @foreach($secciones as $k => [$t, $d, $ic])
            <a href="{{ route($rutas[$k]) }}" class="nasa-modulo">
                <span class="nasa-modulo-ic"><x-icono :name="$ic" class="size-6"/></span>
                <h3>{{ $t }}</h3>
                <p>{{ $d }}</p>
                @if(isset($dato[$k]))<span class="nasa-modulo-dato" data-dato="{{ $dato[$k] }}">Cargando datos en vivo…</span>
                @else<span class="nasa-modulo-dato">Abrir →</span>@endif
            </a>
        @endforeach
    </div>
    <p class="nasa-sub mt-6 text-center text-xs">Datos: NASA (science.nasa.gov, api.nasa.gov, Earthdata GIBS, EPIC, EONET, DONKI, images.nasa.gov), JPL y NASA Exoplanet Archive. Este sistema no está afiliado a la NASA.</p>
</div>
@include('nasa._js')
</x-layout>
