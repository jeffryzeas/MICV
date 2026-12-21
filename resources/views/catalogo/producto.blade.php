@extends('catalogo._base')
@php
    $fotos = \App\Http\Controllers\CatalogoPublicoController::fotos($p, $slug);
    $sin = $p->tipo === 'producto' && $p->controla_stock && (float) $p->stock <= 0;
@endphp
@section('titulo', $p->nombre.' · '.$negocio)
@section('descripcion', $cfg->dinero($p->precio).($p->descripcion ? ' · '.\Illuminate\Support\Str::limit($p->descripcion, 140) : ''))
@section('imagen', $fotos[0] ?? '')
@section('contenido')
    <a href="{{ route('catalogo.ver', $slug) }}" class="mt-4 inline-flex items-center gap-1 text-sm font-semibold t-pri"><x-icono name="arrow-left" class="size-4" /> Todos los productos</a>
    <div class="mt-3 grid gap-6 rounded-3xl bg-white p-3 shadow-sm ring-1 ring-gray-200/70 sm:p-5 lg:grid-cols-2">
        {{-- Galería: se desliza con el dedo --}}
        <div class="min-w-0">
            <div id="galeria" class="foto-fondo flex aspect-square snap-x snap-mandatory overflow-x-auto rounded-2xl chips">
                @forelse($fotos as $u)
                    <img src="{{ $u }}" alt="{{ $p->nombre }} · foto {{ $loop->iteration }}" @if(!$loop->first) loading="lazy" @endif class="h-full w-full shrink-0 snap-center object-contain">
                @empty
                    <span class="grid w-full place-items-center"><span class="grid size-32 place-items-center rounded-full c-pri text-5xl font-extrabold">{{ mb_strtoupper(mb_substr($p->nombre, 0, 1)) }}</span></span>
                @endforelse
            </div>
            @if(count($fotos) > 1)
                <div class="mt-2 flex gap-2 overflow-x-auto chips">
                    @foreach($fotos as $u)<button type="button" data-ir="{{ $loop->index }}" class="size-16 shrink-0 overflow-hidden rounded-xl ring-2 {{ $loop->first ? 'b-pri ring-[var(--pri)]' : 'ring-transparent' }}"><img src="{{ $u }}" alt="" loading="lazy" class="h-full w-full object-cover"></button>@endforeach
                </div>
            @endif
        </div>
        <div class="flex min-w-0 flex-col">
            @if($p->categoria)<span class="text-xs font-bold uppercase tracking-wider t-pri">{{ $p->categoria->nombre }}</span>@endif
            <h2 class="mt-1 text-2xl font-extrabold leading-tight sm:text-3xl">{{ $p->nombre }}</h2>
            <p class="mt-3 text-4xl font-extrabold t-pri tabular-nums">{{ $cfg->dinero($p->precio) }}@if($p->unidad && $p->unidad !== 'unidad')<span class="text-base font-semibold text-gray-500"> / {{ $p->unidad }}</span>@endif</p>
            <div class="mt-2 flex flex-wrap gap-2 text-xs">
                @if($sin)<span class="rounded-full bg-gray-900 px-3 py-1 font-bold text-white">Agotado</span>
                @else<span class="rounded-full bg-emerald-50 px-3 py-1 font-bold text-emerald-700">✓ Disponible @if($cfg->catalogo_existencias && $p->controla_stock) · quedan {{ rtrim(rtrim(number_format((float) $p->stock, 2, '.', ''), '0'), '.') }}@endif</span>@endif
                @if($p->codigo)<span class="rounded-full bg-gray-100 px-3 py-1 font-mono text-gray-600">SKU {{ $p->codigo }}</span>@endif
            </div>
            @if($p->descripcion)<p class="mt-4 whitespace-pre-line text-gray-700">{{ $p->descripcion }}</p>@endif

            <div class="mt-6 space-y-3 lg:mt-auto">
                @unless($sin)
                    <div class="flex items-center gap-3">
                        <label for="cantDetalle" class="text-sm font-semibold text-gray-600">Cantidad</label>
                        <div class="flex items-center rounded-full bg-gray-100">
                            <button type="button" onclick="const i=document.getElementById('cantDetalle');i.value=Math.max(1,+i.value-1)" class="grid size-11 place-items-center text-xl font-bold" aria-label="Menos">−</button>
                            <input id="cantDetalle" type="number" min="1" max="999" value="1" inputmode="numeric" class="w-14 border-0 bg-transparent text-center text-lg font-bold">
                            <button type="button" onclick="const i=document.getElementById('cantDetalle');i.value=Math.min(999,+i.value+1)" class="grid size-11 place-items-center text-xl font-bold" aria-label="Más">+</button>
                        </div>
                    </div>
                    <button type="button" data-agregar="{{ json_encode(['id' => $p->id, 'n' => $p->nombre, 'p' => (float) $p->precio, 'f' => $fotos[0] ?? '']) }}" class="btn-pri flex w-full items-center justify-center gap-2 rounded-2xl py-4 text-base font-bold shadow transition"><x-icono name="shopping-bag" class="size-5" /> Agregar al pedido</button>
                @endunless
                @if($wa)
                    <a href="https://wa.me/{{ $wa }}?text={{ rawurlencode('Hola '.$negocio.', me interesa: '.$p->nombre.($p->codigo ? ' (SKU '.$p->codigo.')' : '').' — '.route('catalogo.producto', [$slug, $p->id])) }}" target="_blank" rel="noopener" class="flex w-full items-center justify-center gap-2 rounded-2xl border-2 border-emerald-600 py-3.5 text-base font-bold text-emerald-700"><x-icono name="message-circle" class="size-5" /> Preguntar por WhatsApp</a>
                @endif
                <button type="button" id="compartirProd" class="flex w-full items-center justify-center gap-2 py-2 text-sm font-semibold text-gray-500"><x-icono name="share-2" class="size-4" /> Compartir este producto</button>
            </div>
        </div>
    </div>

    @if($otros->isNotEmpty())
        <h3 class="mb-3 mt-8 text-lg font-extrabold">También le puede interesar</h3>
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
            @foreach($otros as $o)
                @php $f = \App\Http\Controllers\CatalogoPublicoController::fotos($o, $slug); @endphp
                <a href="{{ route('catalogo.producto', [$slug, $o->id]) }}" class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-gray-200/70">
                    <span class="foto-fondo block aspect-square">@if($f)<img src="{{ $f[0] }}" alt="" loading="lazy" class="h-full w-full object-cover">@endif</span>
                    <span class="block p-3"><span class="line-clamp-2 text-sm font-semibold">{{ $o->nombre }}</span><b class="t-pri">{{ $cfg->dinero($o->precio) }}</b></span>
                </a>
            @endforeach
        </div>
    @endif
@endsection
@push('scripts')
<script>
(() => {
    const g = document.getElementById('galeria');
    document.querySelectorAll('[data-ir]').forEach(b => b.addEventListener('click', () => {
        g.scrollTo({ left: g.clientWidth * +b.dataset.ir, behavior: 'smooth' });
        document.querySelectorAll('[data-ir]').forEach(x => { x.classList.toggle('ring-[var(--pri)]', x === b); x.classList.toggle('ring-transparent', x !== b); });
    }));
    document.getElementById('compartirProd').addEventListener('click', async () => {
        const datos = { title: @json($p->nombre), text: @json($p->nombre.' · '.$cfg->dinero($p->precio)), url: location.href };
        if (navigator.share) { try { await navigator.share(datos); return; } catch (e) { if (e.name === 'AbortError') return; } }
        window.open('https://wa.me/?text=' + encodeURIComponent(datos.text + '\n' + datos.url), '_blank', 'noopener');
    });
})();
</script>
@endpush
