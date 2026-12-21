@php
    $cant = fn ($n) => rtrim(rtrim(number_format((float) $n, 2, '.', ','), '0'), '.');
    $u = auth()->user();
    $tipos = ['venta' => 'Venta', 'compra' => 'Compra', 'ajuste' => 'Ajuste', 'devolucion' => 'Devolución', 'conteo' => 'Conteo', 'inicial' => 'Inventario inicial', 'anulacion' => 'Venta anulada'];
@endphp
<x-layout :titulo="$p->nombre" activo="pos-productos">
    @include('pos._barra')
    <script src="{{ asset('js/compartir-imagen.js') }}?v={{ filemtime(public_path('js/compartir-imagen.js')) }}" defer></script>

    <div class="mb-5 grid gap-5 lg:grid-cols-[minmax(0,320px)_minmax(0,1fr)]">
        {{-- Foto y datos clave --}}
        <div class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-gray-900/5">
            @php $fotos = $p->fotosUrls(); @endphp
            <div class="grid aspect-square place-items-center overflow-hidden rounded-xl bg-gray-50">
                @if($fotos)<img id="fotoGrande" src="{{ $fotos[0] }}" alt="{{ $p->nombre }}" class="h-full w-full object-contain">@else<x-icono name="package" class="size-20 text-gray-300"/>@endif
            </div>
            @if(count($fotos) > 1)
                <div class="mt-2 flex gap-2 overflow-x-auto pb-1">
                    @foreach($fotos as $fotoUrl)<button type="button" onclick="document.getElementById('fotoGrande').src=this.dataset.src;this.parentNode.querySelectorAll('button').forEach(b=>b.classList.remove('ring-azul-800','ring-2'));this.classList.add('ring-azul-800','ring-2')" data-src="{{ $fotoUrl }}" class="size-14 shrink-0 overflow-hidden rounded-lg ring-1 ring-gray-200 {{ $loop->first ? 'ring-2 ring-azul-800' : '' }}"><img src="{{ $fotoUrl }}" alt="Foto {{ $loop->iteration }}" loading="lazy" class="h-full w-full object-cover"></button>@endforeach
                </div>
            @endif
            @if($p->codigo)
                <div class="mt-3 text-center">@if($barras)<div class="mx-auto flex h-14 justify-center [&_svg]:h-full [&_svg]:max-w-full">{!! $barras !!}</div>@endif<p class="font-mono text-base tracking-widest text-gray-700"><span class="font-sans text-xs font-bold tracking-normal text-gray-400">SKU </span>{{ $p->codigo }}</p></div>
            @endif
            {{-- Imagen HD para publicar: foto, precio, código y cómo pedir (WhatsApp/correo de Configuración). --}}
            <div class="mt-4 grid grid-cols-2 gap-2">
                <button type="button" data-compartir-imagen="{{ route('pos.productos.ficha.imagen', $p) }}" data-archivo="Ficha_{{ \Illuminate\Support\Str::slug($p->nombre) }}.png" data-titulo="{{ $p->nombre }}" data-texto="{{ $p->nombre }} · {{ $cfg->dinero($p->precio) }}" class="col-span-2 inline-flex items-center justify-center gap-2 rounded-xl bg-[#25D366] py-3 text-sm font-bold text-white hover:bg-[#1ebe5b]"><x-icono name="message-circle" class="size-5" /> Compartir por WhatsApp</button>
                <button type="button" data-descargar-imagen="{{ route('pos.productos.ficha.imagen', [$p, 'descargar' => 1]) }}" data-archivo="Ficha_{{ \Illuminate\Support\Str::slug($p->nombre) }}.png" class="btn btn-sec"><x-icono name="image-down" class="size-4" /> Descargar HD</button>
                <a href="{{ route('pos.productos.ficha.imagen', $p) }}" target="_blank" rel="noopener" class="btn btn-sec"><x-icono name="eye" class="size-4" /> Ver imagen</a>
            </div>
            @if(!$cfg->whatsapp && !$cfg->telefono && !$cfg->correo && $u->tienePermiso('pos.config'))
                <p class="mt-2 rounded-lg bg-amber-50 p-2 text-xs text-amber-800">La imagen no lleva cómo pedir. Ponga su WhatsApp o correo en <a class="font-semibold underline" href="{{ route('pos.config') }}">Configuración</a>.</p>
            @endif
            <div class="mt-3 flex flex-wrap justify-center gap-2">
                @if($u->tienePermiso('pos.productos.editar'))<x-ui.button :href="route('pos.productos.editar', $p)" variant="secondary" icon="pencil">Editar</x-ui.button>@endif
                @if($p->tipo === 'producto')<x-ui.button :href="route('pos.productos.kardex', $p)" variant="secondary" icon="history">Movimientos</x-ui.button>@endif
                @if($p->codigo)<x-ui.button :href="route('pos.etiquetas', ['q' => $p->codigo])" variant="secondary" icon="tag">Etiqueta</x-ui.button>@endif
            </div>
        </div>

        <div class="space-y-5 min-w-0">
            <div class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-gray-900/5">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h2 class="text-2xl font-bold text-azul-950 break-words">{{ $p->nombre }}</h2>
                        <p class="text-sm text-gray-500">{{ $p->tipo === 'servicio' ? 'Servicio' : 'Producto' }}@if($p->categoria) · {{ $p->categoria->nombre }}@endif @if($p->proveedor) · Proveedor: {{ $p->proveedor->nombre }}@endif @if(!$p->activo) · <span class="font-semibold text-red-600">Inactivo</span>@endif</p>
                    </div>
                    <div class="text-right"><p class="text-xs font-semibold uppercase text-gray-500">Precio</p><p class="text-4xl font-black tabular-nums text-azul-950">{{ $cfg->dinero($p->precio) }}</p></div>
                </div>
                <div class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
                    <div class="rounded-xl bg-gray-50 p-3"><p class="text-xs text-gray-500">Costo</p><p @class(['text-lg font-bold tabular-nums', 'text-amber-600' => (float) $p->costo <= 0])>{{ (float) $p->costo > 0 ? $cfg->dinero($p->costo) : 'Sin costo' }}</p></div>
                    <div class="rounded-xl bg-emerald-50 p-3"><p class="text-xs text-emerald-700">Gana por unidad</p><p class="text-lg font-bold tabular-nums text-emerald-800">{{ $cfg->dinero($ganancia) }}</p></div>
                    <div class="rounded-xl bg-gray-50 p-3"><p class="text-xs text-gray-500">Margen</p><p class="text-lg font-bold tabular-nums">{{ $margen !== null ? $cant(round($margen, 1)).' %' : '—' }}</p></div>
                    <div class="rounded-xl bg-gray-50 p-3"><p class="text-xs text-gray-500">Existencias</p><p @class(['text-lg font-bold tabular-nums', 'text-red-600' => $p->stockBajo()])>{{ $p->controla_stock ? $cant($p->stock).' '.$p->unidad : 'No se controla' }}</p>@if($p->controla_stock)<p class="text-[11px] text-gray-500">Mínimo: {{ $cant($p->stock_minimo) }}</p>@endif</div>
                </div>
                @if((float) $p->costo <= 0)<p class="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800">Este producto no tiene costo: la ganancia se ve más alta de lo real. Póngale el costo en «Editar».</p>@endif
            </div>

            @if($p->controla_stock)
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    <div class="stat-card"><p class="text-sm text-gray-500">Lo que hay vale (al costo)</p><strong class="mt-1 block text-2xl font-bold tabular-nums text-azul-950">{{ $cfg->dinero($valor['costo']) }}</strong></div>
                    <div class="stat-card"><p class="text-sm text-gray-500">Vendido todo (a precio)</p><strong class="mt-1 block text-2xl font-bold tabular-nums text-azul-950">{{ $cfg->dinero($valor['venta']) }}</strong></div>
                    <div class="stat-card"><p class="text-sm text-gray-500">Ganancia de lo que hay</p><strong class="mt-1 block text-2xl font-bold tabular-nums text-emerald-700">{{ $cfg->dinero($valor['ganancia']) }}</strong></div>
                </div>
            @endif

            <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                <div class="stat-card"><p class="text-sm text-gray-500">Vendidas (30 días)</p><strong class="mt-1 block text-xl font-bold tabular-nums text-azul-950">{{ $cant($ventas['mes_cant']) }}</strong><p class="text-xs text-gray-500">{{ $cfg->dinero($ventas['mes_total']) }}</p></div>
                <div class="stat-card"><p class="text-sm text-gray-500">Vendidas (siempre)</p><strong class="mt-1 block text-xl font-bold tabular-nums text-azul-950">{{ $cant($ventas['cant']) }}</strong><p class="text-xs text-gray-500">{{ $cfg->dinero($ventas['total']) }}</p></div>
                <div class="stat-card col-span-2"><p class="text-sm text-gray-500">Última venta</p><strong class="mt-1 block text-xl font-bold text-azul-950">{{ $ventas['ultima'] ? \Illuminate\Support\Carbon::parse($ventas['ultima'])->format('d/m/Y h:i a') : 'Todavía no se ha vendido' }}</strong></div>
            </div>

            @if($movs->isNotEmpty())
                <div class="panel">
                    <h3 class="mb-3 flex items-center gap-2 font-bold text-azul-950"><x-icono name="history" class="size-5"/>Últimos movimientos</h3>
                    <ul class="divide-y divide-gray-100 text-sm">
                        @foreach($movs as $m)
                            <li class="flex items-center justify-between gap-3 py-2">
                                <span class="min-w-0">{{ $m->created_at?->format('d/m/Y h:i a') }} · {{ $tipos[$m->tipo] ?? ucfirst((string) $m->tipo) }}@if($m->referencia) <span class="text-gray-400">· {{ $m->referencia }}</span>@endif</span>
                                <span class="shrink-0 tabular-nums"><b @class(['text-emerald-700' => $m->cantidad > 0, 'text-red-600' => $m->cantidad < 0])>{{ $m->cantidad > 0 ? '+' : '' }}{{ $cant($m->cantidad) }}</b> <span class="text-xs text-gray-400">→ {{ $cant($m->stock_despues) }}</span></span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </div>
    </div>
</x-layout>
