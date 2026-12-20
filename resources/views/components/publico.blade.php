@props(['titulo' => 'Mi CV', 'ancho' => 'max-w-sm', 'migas' => null])
@php
    $config = \App\Models\Configuracion::actualSegura();
    $nombre = $config?->nombre_negocio ?? 'Mi CV';
    $logo = ($config && \App\Support\Archivos::existe($config->logo)) ? route('marca.logo') : null;
    $pri = $config?->color_primario ?? '#0B3C74';
    $sec = $config?->color_secundario ?? '#C9971F';
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="referrer" content="no-referrer">
<meta name="robots" content="noindex, nofollow">
<link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
<title>{{ $titulo }} · {{ $nombre }}</title>
<meta name="theme-color" content="{{ $pri }}">
@include('partials.head-app')
<link rel="stylesheet" href="{{ asset('css/tema.css') }}?v={{ @filemtime(public_path('css/tema.css')) }}">
<script src="{{ asset('vendor/lucide.min.js') }}"></script>
<script src="{{ asset('js/etiquetas.js') }}?v={{ filemtime(public_path('js/etiquetas.js')) }}" defer></script>
@include('partials.iconos-js')
<style>@media(max-width:640px){input,select,textarea{font-size:16px!important;min-width:0}form{min-width:0}label{overflow-wrap:anywhere}button[type=submit]{min-height:44px}}</style>
</head>
<body class="min-h-screen flex flex-col items-center justify-center p-4" style="background-color:{{ $pri }};">
<div class="w-full {{ $ancho }}">
    <div class="flex flex-col items-center mb-7">
        @if($logo)
            <img src="{{ $logo }}" class="size-20 rounded-2xl object-contain bg-white p-1.5 mb-4" style="box-shadow:0 6px 18px rgba(0,0,0,.25);" alt="">
        @else
            <div class="size-20 rounded-2xl flex items-center justify-center font-bold text-3xl mb-4"
                 style="background-color:{{ $sec }}; color:{{ $pri }}; box-shadow:0 6px 18px rgba(0,0,0,.25);">
                {{ mb_strtoupper(mb_substr($nombre, 0, 1)) }}
            </div>
        @endif
        <h1 class="text-white text-2xl font-bold tracking-tight text-center">{{ $nombre }}</h1>
        @if($config?->eslogan)<p class="text-white/70 text-sm text-center mt-1">{{ $config->eslogan }}</p>@endif
        <div class="w-12 h-1 rounded-full mt-3" style="background-color:{{ $sec }};"></div>
    </div>

    @if(is_array($migas) && $migas)
        {{-- Ruta de navegación (con sesión iniciada), igual que en el resto del sistema --}}
        <nav aria-label="Ruta de navegación" class="jz-migas-publico flex flex-wrap items-center gap-1.5 text-sm text-white/70 mb-3">
            @foreach($migas as $k => [$etq, $url])
                @if($k > 0)<x-icono name="chevron-right" class="size-4 text-white/40" />@endif
                @if($url)<a href="{{ $url }}" class="inline-flex items-center gap-1 hover:text-white">@if($k === 0)<x-icono name="house" class="size-4" />@endif{{ $etq }}</a>
                @else<span class="text-white font-semibold" aria-current="page">{{ $etq }}</span>@endif
            @endforeach
        </nav>
    @endif
    <div class="bg-white rounded-2xl p-5 sm:p-8" style="box-shadow:0 10px 30px rgba(0,0,0,.28);">
        @if (session('aviso'))
            <div class="mb-4 rounded-lg bg-blue-50 border border-blue-200 text-blue-700 px-4 py-3 text-sm">{{ session('aviso') }}</div>
        @endif
        @if ($errors->any())
            <div class="mb-4 rounded-lg bg-red-50 border border-red-200 text-red-700 px-4 py-3 text-sm flex items-start gap-2">
                <x-icono name="alert-circle" class="size-4 mt-0.5 shrink-0" />
                <div>@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
            </div>
        @endif
        @if (session('mensaje'))
            <div class="mb-4 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-700 px-4 py-3 text-sm">{{ session('mensaje') }}</div>
        @endif
        {{ $slot }}
    </div>

    @include('partials.pie-legal', ['oscuro' => true])
</div>
<script>
// Ver / ocultar la contraseña y evitar el doble envío de los formularios.
document.querySelectorAll('input[type=password]').forEach(function (inp) {
    const icono = inp.parentElement.querySelector('[data-password-icon]');
    const caja = document.createElement('div'); caja.className = 'relative';
    inp.parentNode.insertBefore(caja, inp); caja.appendChild(inp); inp.classList.add('pr-11');
    if (icono) { caja.appendChild(icono); icono.style.top='50%'; icono.style.transform='translateY(-50%)'; icono.style.pointerEvents='none'; }
    const b = document.createElement('button'); b.type = 'button'; b.setAttribute('aria-label', 'Ver contraseña'); b.setAttribute('aria-pressed','false');
    b.className = 'absolute right-0 top-1/2 -translate-y-1/2 size-11 flex items-center justify-center text-gray-400 hover:text-gray-700';
    b.innerHTML = '<x-icono name="eye" class="size-4" />';
    b.addEventListener('click', function () { const ver = inp.type === 'password'; inp.type = ver ? 'text' : 'password'; b.setAttribute('aria-pressed',String(ver));b.setAttribute('aria-label',ver?'Ocultar contraseña':'Ver contraseña'); b.innerHTML = '<i data-lucide="' + (ver ? 'eye-off' : 'eye') + '" class="size-4"></i>'; lucide.createIcons(); });
    caja.appendChild(b);
});
document.querySelectorAll('form').forEach(function (f) {
    f.addEventListener('submit', function () {
        const b = f.querySelector('button[type=submit][data-cargando]');
        if (b && f.checkValidity()) { setTimeout(function () { b.disabled = true; b.textContent = b.dataset.cargando; }, 0); }
    });
});
lucide.createIcons();
</script>
@stack('scripts')
</body>
</html>
