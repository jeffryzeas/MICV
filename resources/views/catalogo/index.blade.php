@extends('catalogo._base')
@section('titulo', $negocio.' · Catálogo')
@php $agotado = fn ($p) => $p->tipo === 'producto' && $p->controla_stock && (float) $p->stock <= 0; @endphp
@section('contenido')
    {{-- Buscador y categorías (siempre a mano) --}}
    <div class="sticky top-0 z-20 -mx-3 bg-[#f5f7fb]/95 px-3 pb-2 pt-3 backdrop-blur sm:-mx-4 sm:px-4">
        <form method="GET" class="relative">
            @if($cat)<input type="hidden" name="cat" value="{{ $cat }}">@endif
            <x-icono name="search" class="pointer-events-none absolute left-4 top-1/2 size-5 -translate-y-1/2 text-gray-400" />
            <input type="search" name="q" value="{{ $q }}" maxlength="80" placeholder="Buscar producto…" aria-label="Buscar producto" class="w-full rounded-2xl border-0 bg-white py-3.5 pl-12 pr-4 text-base shadow-sm ring-1 ring-gray-200 focus:ring-2 focus:ring-[var(--pri)]">
        </form>
        @if($categorias->isNotEmpty())
            <nav class="chips mt-2 flex gap-2 overflow-x-auto" aria-label="Categorías">
                <a href="{{ route('catalogo.ver', [$slug, 'q' => $q ?: null]) }}" class="shrink-0 rounded-full px-4 py-2 text-sm font-semibold {{ !$cat ? 'btn-pri' : 'bg-white text-gray-700 ring-1 ring-gray-200' }}">Todo</a>
                @foreach($categorias as $c)
                    <a href="{{ route('catalogo.ver', [$slug, 'cat' => $c->id, 'q' => $q ?: null]) }}" class="shrink-0 rounded-full px-4 py-2 text-sm font-semibold {{ $cat === $c->id ? 'btn-pri' : 'bg-white text-gray-700 ring-1 ring-gray-200' }}">{{ $c->nombre }}</a>
                @endforeach
            </nav>
        @endif
    </div>

    @if($q !== '' || $cat)
        <p class="mt-2 text-sm text-gray-500">{{ $productos->total() }} resultado(s)@if($q !== '') para «{{ $q }}»@endif · <a href="{{ route('catalogo.ver', $slug) }}" class="font-semibold t-pri underline">Ver todo</a></p>
    @endif

    <div class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
        @forelse($productos as $p)
            @php $fotos = \App\Http\Controllers\CatalogoPublicoController::fotos($p, $slug); $sin = $agotado($p); @endphp
            <article class="group flex flex-col overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-gray-200/70">
                <a href="{{ route('catalogo.producto', [$slug, $p->id]) }}" class="foto-fondo relative block aspect-square overflow-hidden">
                    @if($fotos)<img src="{{ $fotos[0] }}" alt="{{ $p->nombre }}" loading="lazy" class="h-full w-full object-cover transition duration-300 group-hover:scale-105">
                    @else<span class="absolute inset-0 grid place-items-center"><span class="grid size-20 place-items-center rounded-full c-pri text-3xl font-extrabold">{{ mb_strtoupper(mb_substr($p->nombre, 0, 1)) }}</span></span>@endif
                    @if($p->fotos_count > 0)<span class="absolute bottom-2 left-2 inline-flex items-center gap-1 rounded-full bg-black/55 px-2 py-0.5 text-[11px] font-semibold text-white"><x-icono name="images" class="size-3" /> {{ $p->fotos_count + 1 }}</span>@endif
                    @if($sin)<span class="absolute left-2 top-2 rounded-full bg-gray-900/80 px-2.5 py-1 text-[11px] font-bold text-white">Agotado</span>
                    @elseif($p->favorito)<span class="absolute left-2 top-2 rounded-full c-acc px-2.5 py-1 text-[11px] font-bold text-white">★ Destacado</span>@endif
                    <span data-en-pedido="{{ $p->id }}" hidden class="absolute right-2 top-2 grid size-7 place-items-center rounded-full bg-emerald-600 text-xs font-bold text-white shadow"></span>
                </a>
                <div class="flex flex-1 flex-col p-3">
                    <a href="{{ route('catalogo.producto', [$slug, $p->id]) }}" class="line-clamp-2 text-sm font-semibold leading-snug text-gray-900">{{ $p->nombre }}</a>
                    @if($cfg->catalogo_existencias && $p->tipo === 'producto' && $p->controla_stock && !$sin)<p class="mt-0.5 text-[11px] text-gray-500">Quedan {{ rtrim(rtrim(number_format((float) $p->stock, 2, '.', ''), '0'), '.') }}</p>@endif
                    <div class="mt-auto flex items-end justify-between gap-2 pt-2">
                        <b class="text-lg font-extrabold leading-none t-pri tabular-nums">{{ $cfg->dinero($p->precio) }}</b>
                        @unless($sin)
                            <button type="button" data-agregar="{{ json_encode(['id' => $p->id, 'n' => $p->nombre, 'p' => (float) $p->precio, 'f' => $fotos[0] ?? '']) }}" class="btn-pri grid size-10 shrink-0 place-items-center rounded-full shadow transition" aria-label="Agregar {{ $p->nombre }} al pedido"><x-icono name="plus" class="size-5" /></button>
                        @endunless
                    </div>
                </div>
            </article>
        @empty
            <div class="col-span-full rounded-2xl bg-white p-10 text-center text-gray-500 ring-1 ring-gray-200">
                <x-icono name="package-search" class="mx-auto size-10 text-gray-300" />
                <p class="mt-2">{{ $q !== '' ? 'No encontramos «'.$q.'».' : 'Pronto tendremos productos aquí.' }}</p>
                @if($wa)<a href="https://wa.me/{{ $wa }}?text={{ rawurlencode('Hola, ¿tienen '.($q ?: 'productos').'?') }}" target="_blank" rel="noopener" class="btn-wa mt-4 inline-flex items-center gap-2 rounded-full px-5 py-2.5 text-sm font-bold"><x-icono name="message-circle" class="size-4" /> Preguntar por WhatsApp</a>@endif
            </div>
        @endforelse
    </div>

    @if($productos->hasPages())
        <div class="mt-6">{{ $productos->onEachSide(1)->links() }}</div>
    @endif
@endsection
