@extends('catalogo._base')
@section('titulo', $negocio.' · Catálogo')
@section('contenido')
    {{-- Buscador y categorías: siempre a mano --}}
    <div class="sticky top-0 z-20 -mx-3 bg-[#f4f6fa]/90 px-3 pb-3 pt-3 backdrop-blur-md sm:-mx-4 sm:px-4">
        <form method="GET" class="relative -mt-9 sm:-mt-10" role="search">
            @if($cat)<input type="hidden" name="cat" value="{{ $cat }}">@endif
            <x-icono name="search" class="pointer-events-none absolute left-4 top-1/2 size-5 -translate-y-1/2 text-gray-400" />
            <input type="search" name="q" value="{{ $q }}" maxlength="80" placeholder="¿Qué está buscando?" aria-label="Buscar producto" class="w-full rounded-2xl border-0 bg-white py-4 pl-12 pr-4 text-base shadow-xl shadow-gray-900/10 ring-1 ring-gray-200 focus:ring-2 focus:ring-[color:var(--pri)]">
        </form>
        @if($categorias->isNotEmpty())
            <nav class="sin-barra mt-3 flex gap-2 overflow-x-auto" aria-label="Categorías">
                <a href="{{ route('catalogo.ver', [$slug, 'q' => $q ?: null]) }}" class="shrink-0 rounded-full px-4 py-2 text-sm font-bold {{ !$cat ? 'btn-pri shadow' : 'bg-white text-gray-700 ring-1 ring-gray-200' }}">Todo</a>
                @foreach($categorias as $c)
                    <a href="{{ route('catalogo.ver', [$slug, 'cat' => $c->id, 'q' => $q ?: null]) }}" class="shrink-0 rounded-full px-4 py-2 text-sm font-bold {{ $cat === $c->id ? 'btn-pri shadow' : 'bg-white text-gray-700 ring-1 ring-gray-200' }}">{{ $c->nombre }}</a>
                @endforeach
            </nav>
        @endif
    </div>

    {{-- Destacados (favoritos) arriba, solo sin filtros --}}
    @if($destacados->isNotEmpty())
        <section class="mt-3">
            <div class="mb-2 flex items-end justify-between"><h2 class="text-lg font-black">★ Destacados</h2><span class="text-xs text-gray-400">Deslice →</span></div>
            <div class="sin-barra -mx-3 flex snap-x gap-3 overflow-x-auto px-3 pb-2 sm:-mx-4 sm:px-4">
                @foreach($destacados as $p)
                    <div class="w-[46%] shrink-0 snap-start sm:w-56">@include('catalogo._tarjeta', ['ancho' => 'h-full'])</div>
                @endforeach
            </div>
        </section>
    @endif

    <div class="mt-4 flex items-end justify-between">
        <h2 class="text-lg font-black">{{ $q !== '' ? 'Resultados' : ($cat ? $categorias->firstWhere('id', $cat)?->nombre : 'Todos los productos') }}</h2>
        <span class="text-xs font-semibold text-gray-400">{{ $productos->total() }} {{ $productos->total() === 1 ? 'producto' : 'productos' }}</span>
    </div>
    @if($q !== '' || $cat)<p class="text-sm text-gray-500">@if($q !== '')Para «{{ $q }}» · @endif<a href="{{ route('catalogo.ver', $slug) }}" class="font-semibold t-pri underline">Ver todo</a></p>@endif

    <div class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-3 sm:gap-4 lg:grid-cols-4">
        @forelse($productos as $p)
            @include('catalogo._tarjeta')
        @empty
            <div class="col-span-full rounded-[22px] bg-white p-10 text-center ring-1 ring-gray-900/5">
                <span class="mx-auto grid size-16 place-items-center rounded-2xl bg-claro t-pri"><x-icono name="package-search" class="size-8" /></span>
                <p class="mt-3 font-semibold text-gray-700">{{ $q !== '' ? 'No encontramos «'.$q.'».' : 'Pronto tendremos productos aquí.' }}</p>
                @if($wa)<a href="https://wa.me/{{ $wa }}?text={{ rawurlencode('Hola, ¿tienen '.($q ?: 'productos').'?') }}" target="_blank" rel="noopener" class="btn-wa mt-4 inline-flex items-center gap-2 rounded-full px-5 py-2.5 text-sm font-bold"><x-icono name="message-circle" class="size-4" /> Preguntar por WhatsApp</a>@endif
            </div>
        @endforelse
    </div>

    @if($productos->hasPages())
        <div class="mt-8">{{ $productos->onEachSide(1)->links() }}</div>
    @endif
@endsection
