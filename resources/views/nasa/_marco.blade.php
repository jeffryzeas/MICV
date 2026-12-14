{{-- Encabezado y navegación del módulo NASA (se incluye arriba de cada sección). --}}
@php
    $nav = ['index' => ['Inicio', 'rocket', 'nasa.index'], 'apod' => ['Foto del día', 'sparkles', 'nasa.apod'], 'asteroides' => ['Asteroides', 'orbit', 'nasa.asteroides'],
        'tierra' => ['Tierra en vivo', 'earth', 'nasa.tierra'], 'clima' => ['Clima espacial', 'sun', 'nasa.clima'], 'biblioteca' => ['Biblioteca', 'library', 'nasa.biblioteca'],
        'exoplanetas' => ['Exoplanetas', 'globe', 'nasa.exoplanetas'], 'favoritos' => ['Favoritos', 'star', 'nasa.favoritos']];
    if (auth()->user()->esAdmin()) $nav['configuracion'] = ['Configuración', 'settings-2', 'nasa.configuracion'];
@endphp
<div class="nasa-top">
    <div class="nasa-marca">
        <span class="nasa-logo"><x-icono name="rocket" class="size-6"/></span>
        <div><h1>{{ $titulo ?? 'Centro espacial NASA' }}</h1><p>{{ $subtitulo ?? 'Datos abiertos de la NASA y del JPL, en vivo y en español.' }}</p></div>
    </div>
    <div class="flex flex-wrap items-center gap-2">
        @if($limite)
            <span @class(['nasa-chip', 'aviso' => $limite['quedan'] < max(5, $limite['limite'] * 0.15), 'ok' => $limite['quedan'] >= max(5, $limite['limite'] * 0.15)]) title="Último dato informado por api.nasa.gov {{ \Illuminate\Support\Carbon::parse($limite['cuando'])->diffForHumans() }}">
                <x-icono name="gauge" class="size-3.5"/>{{ number_format($limite['quedan']) }} / {{ number_format($limite['limite']) }} consultas esta hora
            </span>
        @endif
        @if($demo)<span class="nasa-chip aviso" title="Llave de prueba compartida: 30 consultas por hora y 50 por día por servidor"><x-icono name="key-round" class="size-3.5"/>Llave de prueba</span>@endif
    </div>
</div>
<nav class="nasa-nav" aria-label="Secciones del módulo NASA">
    @foreach($nav as $k => [$t, $ic, $ruta])
        <a href="{{ route($ruta) }}" @class(['activo' => $seccion === $k]) @if($seccion === $k) aria-current="page" @endif><x-icono :name="$ic" class="size-4"/>{{ $t }}</a>
    @endforeach
</nav>
<template id="nasa-iconos">@foreach(['star', 'download', 'external-link', 'x', 'play', 'image', 'video', 'music', 'shield-alert', 'zap', 'languages', 'maximize', 'shuffle', 'chevron-left', 'chevron-right', 'map-pin', 'flame', 'cloud-lightning', 'mountain', 'snowflake', 'activity', 'waves', 'triangle-alert', 'sun-dim', 'wind', 'factory', 'cloud-snow', 'thermometer', 'droplets', 'orbit', 'globe', 'sparkles', 'share-2', 'info'] as $ic)<span data-i="{{ $ic }}"><x-icono :name="$ic" class="size-4"/></span>@endforeach</template>
