@php
    $config = \App\Models\Configuracion::actualSegura();
    $marca = $config?->nombre_negocio ?? 'Mi CV';
    $pri = $config?->color_primario ?? '#0B3C74';
    $logo = ($config && \App\Support\Archivos::existe($config->logo)) ? route('marca.logo') : null;
    $item = $enlace->item;
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="referrer" content="no-referrer">
<meta name="robots" content="noindex, nofollow">
<meta name="csrf-token" content="{{ csrf_token() }}">
<link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
<title>{{ $item->nombre }} · {{ $marca }}</title>
<meta name="theme-color" content="{{ $pri }}">
@include('partials.head-app')
<link rel="stylesheet" href="{{ asset('css/tema.css') }}?v={{ @filemtime(public_path('css/tema.css')) }}">
</head>
<body class="min-h-screen bg-gray-100">
<header class="sticky top-0 z-30 flex items-center gap-3 px-4 py-3 text-white shadow" style="background-color:{{ $pri }}">
    @if($logo)<img src="{{ $logo }}" alt="" class="size-9 rounded-lg bg-white object-contain p-0.5">@else<span class="inline-flex size-9 items-center justify-center rounded-lg bg-white/15"><x-icono name="hard-drive" class="size-5" /></span>@endif
    <div class="min-w-0 flex-1">
        <p class="text-xs text-white/70">{{ $marca }} · compartido con usted</p>
        <h1 class="truncate text-base font-bold" id="pubTitulo">{{ $item->nombre }}</h1>
    </div>
    @if($arranque['descargar'])
        <a class="btn border-white/30 bg-white text-azul-950 hover:bg-white/90" id="pubDescargarTodo" href="{{ $item->esCarpeta() ? route('driver.publico.zip', $enlace->token) : route('driver.publico.archivo', [$enlace->token, $item->uuid, 'descargar']) }}">
            <x-icono name="download" /><span class="hidden sm:inline">{{ $item->esCarpeta() ? 'Descargar todo (ZIP)' : 'Descargar' }}</span>
        </a>
    @endif
</header>

<main class="mx-auto w-full max-w-6xl p-3 sm:p-6" id="pub" data-arranque='@json($arranque)'>
    @if($arranque['agotado'])
        <div class="mb-4 rounded-xl bg-amber-50 p-3 text-sm text-amber-900 ring-1 ring-amber-600/20">Este enlace llegó al máximo de descargas: solo se puede ver la vista previa.</div>
    @endif
    @if($item->esCarpeta())
        <nav class="drv-migas mb-3 text-base" id="pubMigas" aria-label="Ubicación"></nav>
        <div id="pubLista" class="drv-archivos" aria-live="polite"></div>
    @else
        <div id="pubArchivo" class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-gray-900/5"></div>
    @endif
    <p class="mt-6 text-center text-xs text-gray-500">
        @if($enlace->vence_en)Disponible hasta el {{ $enlace->vence_en->timezone(config('app.timezone'))->format('d/m/Y') }} · @endif
        Compartido de forma privada con {{ $marca }}.
    </p>
</main>

@include('driver._iconos')
<script src="{{ asset('js/driver/comun.js') }}?v={{ filemtime(public_path('js/driver/comun.js')) }}"></script>
<script src="{{ asset('js/hls-video.js') }}?v={{ filemtime(public_path('js/hls-video.js')) }}" data-hls="{{ asset('vendor/hls.min.js') }}?v=1.7.4"></script>
<script src="{{ asset('js/driver/reproductor.js') }}?v={{ filemtime(public_path('js/driver/reproductor.js')) }}"></script>
<script src="{{ asset('js/driver/visor.js') }}?v={{ filemtime(public_path('js/driver/visor.js')) }}"></script>
<script src="{{ asset('js/driver/publico.js') }}?v={{ filemtime(public_path('js/driver/publico.js')) }}"></script>
</body>
</html>
