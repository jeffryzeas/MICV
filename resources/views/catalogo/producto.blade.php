@extends('catalogo._base')
@php
    $fotos = \App\Http\Controllers\CatalogoPublicoController::fotos($p, $slug);
    $sin = $p->tipo === 'producto' && $p->controla_stock && (float) $p->stock <= 0;
    $dato = json_encode(['id' => $p->id, 'n' => $p->nombre, 'p' => (float) $p->precio, 'f' => $fotos[0] ?? '']);
@endphp
@section('titulo', $p->nombre.' · '.$negocio)
@section('descripcion', $cfg->dinero($p->precio).($p->descripcion ? ' · '.\Illuminate\Support\Str::limit($p->descripcion, 140) : ''))
@section('imagen', $fotos[0] ?? '')
@section('compacto', '1')
@section('contenido')
    <nav class="mt-4 flex items-center gap-1 text-sm text-gray-500" aria-label="Ruta">
        <a href="{{ route('catalogo.ver', $slug) }}" class="font-semibold t-pri">Catálogo</a>
        @if($p->categoria)<span>/</span><a href="{{ route('catalogo.ver', [$slug, 'cat' => $p->categoria_id]) }}" class="truncate hover:underline">{{ $p->categoria->nombre }}</a>@endif
    </nav>

    <div class="mt-3 grid gap-6 overflow-hidden rounded-[28px] bg-white p-3 shadow-sm ring-1 ring-gray-900/5 sm:p-6 lg:grid-cols-2 lg:gap-10">
        {{-- Galería: se desliza con el dedo --}}
        <div class="min-w-0">
            <div class="relative">
                <div id="galeria" class="foto-fondo sin-barra flex aspect-square snap-x snap-mandatory overflow-x-auto rounded-[22px]">
                    @forelse($fotos as $u)
                        <img src="{{ $u }}" alt="{{ $p->nombre }} · foto {{ $loop->iteration }}" @if(!$loop->first) loading="lazy" @endif class="h-full w-full shrink-0 snap-center object-contain">
                    @empty
                        <span class="grid w-full place-items-center"><span class="grid size-32 place-items-center rounded-[36px] bg-pri text-6xl font-black text-white shadow-xl">{{ mb_strtoupper(mb_substr($p->nombre, 0, 1)) }}</span></span>
                    @endforelse
                </div>
                @if(count($fotos) > 1)<span id="contador" class="absolute bottom-3 right-3 rounded-full bg-black/55 px-2.5 py-1 text-xs font-bold text-white backdrop-blur">1 / {{ count($fotos) }}</span>@endif
            </div>
            @if(count($fotos) > 1)
                <div class="sin-barra mt-3 flex gap-2 overflow-x-auto">
                    @foreach($fotos as $u)<button type="button" data-ir="{{ $loop->index }}" class="size-16 shrink-0 overflow-hidden rounded-2xl ring-2 transition {{ $loop->first ? 'ring-[color:var(--pri)]' : 'opacity-70 ring-transparent' }}"><img src="{{ $u }}" alt="" loading="lazy" class="h-full w-full object-cover"></button>@endforeach
                </div>
            @endif
        </div>

        <div class="flex min-w-0 flex-col px-1 pb-2 sm:px-0">
            <div class="flex flex-wrap gap-2 text-xs">
                @if($sin)<span class="rounded-full bg-gray-900 px-3 py-1 font-bold text-white">Agotado</span>
                @else<span class="rounded-full bg-emerald-50 px-3 py-1 font-bold text-emerald-700 ring-1 ring-emerald-100">✓ Disponible @if($cfg->catalogo_existencias && $p->controla_stock)· quedan {{ rtrim(rtrim(number_format((float) $p->stock, 2, '.', ''), '0'), '.') }}@endif</span>@endif
                @if($p->favorito)<span class="rounded-full bg-acc px-3 py-1 font-bold text-white">★ Destacado</span>@endif
            </div>
            <h2 class="mt-3 text-[28px] font-black leading-[1.1] tracking-tight sm:text-4xl">{{ $p->nombre }}</h2>
            <p class="mt-4 text-[40px] font-black leading-none tracking-tight t-pri tabular-nums">{{ $cfg->dinero($p->precio) }}@if($p->unidad && $p->unidad !== 'unidad')<span class="ml-1 text-base font-semibold text-gray-400">/ {{ $p->unidad }}</span>@endif</p>
            @if($p->codigo)<p class="mt-2 font-mono text-xs text-gray-400">SKU {{ $p->codigo }}</p>@endif
            @if($p->descripcion)<div class="mt-5 rounded-2xl bg-gray-50 p-4 text-[15px] leading-relaxed text-gray-700"><p class="whitespace-pre-line">{{ $p->descripcion }}</p></div>@endif

            <div class="mt-6 space-y-3 lg:mt-auto lg:pt-6">
                @unless($sin)
                    <div class="flex items-center gap-3">
                        <span class="text-sm font-semibold text-gray-600">Cantidad</span>
                        <div class="flex items-center rounded-2xl bg-gray-100 p-1">
                            <button type="button" data-cant="-1" class="grid size-11 place-items-center rounded-xl bg-white text-xl font-bold shadow-sm" aria-label="Menos">−</button>
                            <input id="cantDetalle" type="number" min="1" max="999" value="1" inputmode="numeric" aria-label="Cantidad" class="w-14 border-0 bg-transparent text-center text-lg font-black focus:ring-0">
                            <button type="button" data-cant="1" class="grid size-11 place-items-center rounded-xl bg-white text-xl font-bold shadow-sm" aria-label="Más">+</button>
                        </div>
                    </div>
                    <button type="button" data-agregar="{{ $dato }}" class="btn-pri flex w-full items-center justify-center gap-2 rounded-2xl py-4 text-base font-bold shadow-lg"><x-icono name="shopping-bag" class="size-5" /> Agregar al pedido</button>
                @endunless
                @if($wa)
                    <a href="https://wa.me/{{ $wa }}?text={{ rawurlencode('Hola '.$negocio.', me interesa: '.$p->nombre.($p->codigo ? ' (SKU '.$p->codigo.')' : '').' — '.route('catalogo.producto', [$slug, $p->id])) }}" target="_blank" rel="noopener" class="flex w-full items-center justify-center gap-2 rounded-2xl border-2 border-emerald-600 py-3.5 text-base font-bold text-emerald-700 hover:bg-emerald-50"><x-icono name="message-circle" class="size-5" /> Preguntar por WhatsApp</a>
                @endif
                <button type="button" id="compartirProd" class="flex w-full items-center justify-center gap-2 py-2 text-sm font-semibold text-gray-500 hover:text-gray-800"><x-icono name="share-2" class="size-4" /> Compartir este producto</button>
            </div>
        </div>
    </div>

    @if($otros->isNotEmpty())
        <h3 class="mb-3 mt-10 text-lg font-black">También le puede interesar</h3>
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-4 sm:gap-4">
            @foreach($otros as $otro)@include('catalogo._tarjeta', ['p' => $otro])@endforeach
        </div>
    @endif
@endsection
@push('scripts')
<script>
(() => {
    const g = document.getElementById('galeria'), cont = document.getElementById('contador'), minis = [...document.querySelectorAll('[data-ir]')];
    const marcar = i => { minis.forEach((x, k) => { x.classList.toggle('ring-[color:var(--pri)]', k === i); x.classList.toggle('ring-transparent', k !== i); x.classList.toggle('opacity-70', k !== i); }); if (cont) cont.textContent = (i + 1) + ' / ' + minis.length; };
    minis.forEach((b, i) => b.addEventListener('click', () => { g.scrollTo({ left: g.clientWidth * i, behavior: 'smooth' }); marcar(i); }));
    g?.addEventListener('scroll', () => { if (minis.length) marcar(Math.round(g.scrollLeft / g.clientWidth)); }, { passive: true });
    document.querySelectorAll('[data-cant]').forEach(b => b.addEventListener('click', () => { const i = document.getElementById('cantDetalle'); i.value = Math.min(999, Math.max(1, (+i.value || 1) + +b.dataset.cant)); }));
    document.getElementById('compartirProd').addEventListener('click', async () => {
        const d = { title: @json($p->nombre), text: @json($p->nombre.' · '.$cfg->dinero($p->precio)), url: location.href };
        if (navigator.share) { try { await navigator.share(d); return; } catch (e) { if (e.name === 'AbortError') return; } }
        window.open('https://wa.me/?text=' + encodeURIComponent(document.title + '\n' + location.href), '_blank', 'noopener');
    });
})();
</script>
@endpush
