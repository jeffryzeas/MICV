{{-- Tarjeta de producto del catálogo. $p, $slug, $cfg; $ancho opcional para el carrusel. --}}
@php
    $fotos = \App\Http\Controllers\CatalogoPublicoController::fotos($p, $slug);
    $sin = $p->tipo === 'producto' && $p->controla_stock && (float) $p->stock <= 0;
    $dato = json_encode(['id' => $p->id, 'n' => $p->nombre, 'p' => (float) $p->precio, 'f' => $fotos[0] ?? '']);
@endphp
<article class="tarjeta group flex flex-col overflow-hidden rounded-[22px] bg-white shadow-sm ring-1 ring-gray-900/5 {{ $ancho ?? '' }}">
    <a href="{{ route('catalogo.producto', [$slug, $p->id]) }}" class="foto-fondo relative block aspect-square overflow-hidden">
        @if($fotos)<img src="{{ $fotos[0] }}" alt="{{ $p->nombre }}" loading="lazy" class="h-full w-full object-cover transition duration-500 group-hover:scale-105 {{ $sin ? 'opacity-60 grayscale' : '' }}">
        @else<span class="absolute inset-0 grid place-items-center"><span class="grid size-20 place-items-center rounded-[26px] bg-pri text-3xl font-black text-white shadow-lg">{{ mb_strtoupper(mb_substr($p->nombre, 0, 1)) }}</span></span>@endif
        <span class="pointer-events-none absolute inset-x-0 bottom-0 h-16 bg-gradient-to-t from-black/25 to-transparent"></span>
        @if(($p->fotos_count ?? 0) > 0)<span class="absolute bottom-2 left-2 inline-flex items-center gap-1 rounded-full bg-black/50 px-2 py-0.5 text-[11px] font-semibold text-white backdrop-blur"><x-icono name="images" class="size-3" /> {{ $p->fotos_count + 1 }}</span>@endif
        @if($sin)<span class="absolute left-2 top-2 rounded-full bg-gray-900/85 px-2.5 py-1 text-[11px] font-bold text-white">Agotado</span>
        @elseif($p->favorito)<span class="absolute left-2 top-2 rounded-full bg-acc px-2.5 py-1 text-[11px] font-bold text-white shadow">★ Destacado</span>@endif
        <span data-en-pedido="{{ $p->id }}" hidden class="absolute right-2 top-2 grid size-7 place-items-center rounded-full bg-emerald-600 text-xs font-black text-white shadow-lg ring-2 ring-white"></span>
    </a>
    <div class="flex flex-1 flex-col p-3 sm:p-3.5">
        @if($p->categoria)<span class="text-[10px] font-bold uppercase tracking-wider text-gray-400">{{ $p->categoria->nombre }}</span>@endif
        <a href="{{ route('catalogo.producto', [$slug, $p->id]) }}" class="line-clamp-2 text-[15px] font-semibold leading-snug text-gray-900">{{ $p->nombre }}</a>
        @if($cfg->catalogo_existencias && $p->tipo === 'producto' && $p->controla_stock && !$sin)<p class="mt-0.5 text-[11px] font-medium text-emerald-700">Quedan {{ rtrim(rtrim(number_format((float) $p->stock, 2, '.', ''), '0'), '.') }}</p>@endif
        <p class="mt-auto pt-2 text-xl font-black leading-none tracking-tight t-pri tabular-nums">{{ $cfg->dinero($p->precio) }}</p>
        <div class="mt-3" data-control="{{ $p->id }}">
            @if($sin)
                <span class="block rounded-xl bg-gray-100 py-2.5 text-center text-sm font-semibold text-gray-400">Sin existencias</span>
            @else
                <button type="button" data-agregar="{{ $dato }}" class="btn-pri flex w-full items-center justify-center gap-1.5 rounded-xl py-2.5 text-sm font-bold" aria-label="Agregar {{ $p->nombre }} al pedido"><x-icono name="plus" class="size-4" /> Agregar</button>
                <div data-stepper hidden class="flex items-center justify-between rounded-xl bg-claro p-1 ring-1 ring-[color:var(--pri)]/20">
                    <button type="button" data-menos="{{ $p->id }}" class="grid size-9 place-items-center rounded-lg bg-white text-lg font-bold t-pri shadow-sm" aria-label="Menos">−</button>
                    <b class="tabular-nums t-pri"></b>
                    <button type="button" data-mas="{{ $p->id }}" class="btn-pri grid size-9 place-items-center rounded-lg text-lg font-bold" aria-label="Más">+</button>
                </div>
            @endif
        </div>
    </div>
</article>
