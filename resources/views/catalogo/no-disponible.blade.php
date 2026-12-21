<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>{{ $negocio ? $negocio.' · ' : '' }}Catálogo no disponible</title>
<link rel="stylesheet" href="{{ asset('css/tema.css') }}?v={{ @filemtime(public_path('css/tema.css')) }}">
</head>
<body class="grid min-h-screen place-items-center bg-gradient-to-br from-azul-950 via-azul-800 to-azul-950 p-4 font-sans">
<main class="w-full max-w-md rounded-3xl bg-white p-8 text-center shadow-2xl">
    <span class="mx-auto grid size-16 place-items-center rounded-2xl bg-amber-50 text-amber-600"><x-icono name="{{ $motivo === 'no_existe' ? 'search-x' : 'store' }}" class="size-8" /></span>
    @if($motivo === 'no_existe')
        <h1 class="mt-4 text-2xl font-extrabold text-azul-950">No encontramos este catálogo</h1>
        <p class="mt-2 text-gray-600">Revise que el enlace esté completo, tal como se lo enviaron.</p>
    @elseif($motivo === 'apagado')
        <h1 class="mt-4 text-2xl font-extrabold text-azul-950">{{ $negocio }}</h1>
        <p class="mt-2 text-gray-600">El catálogo está apagado por ahora. Escríbale directamente al negocio para hacer su pedido.</p>
    @else
        <h1 class="mt-4 text-2xl font-extrabold text-azul-950">Catálogo no disponible</h1>
        <p class="mt-2 text-gray-600">Este negocio no está atendiendo pedidos en línea en este momento.</p>
    @endif
    @if($esDueno)
        <div class="mt-6 rounded-2xl bg-azul-50 p-4 text-left text-sm text-azul-900">
            <b>Usted es el dueño de este catálogo.</b>
            {{ $motivo === 'apagado' ? 'Todavía no está publicado.' : 'El negocio está desactivado.' }}
            <a href="{{ route('pos.catalogo') }}" class="mt-3 flex items-center justify-center gap-2 rounded-xl bg-azul-800 px-4 py-3 font-bold text-white">Ir a publicarlo</a>
        </div>
    @endif
    <p class="mt-8 text-xs text-gray-400">Catálogo hecho con Mi CV</p>
</main>
</body>
</html>
