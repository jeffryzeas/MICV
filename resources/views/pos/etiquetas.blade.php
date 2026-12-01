<x-layout titulo="Etiquetas de productos" activo="pos-etiquetas">
    @include('pos._barra')
    <x-module-menu :items="[['url'=>route('pos.productos'),'label'=>'Volver a productos','icon'=>'arrow-left']]">
        <x-ui.button icon="printer" onclick="window.print()">Imprimir esta página</x-ui.button>
    </x-module-menu>
    <x-ui.panel title="Preparar etiquetas" icon="scan-barcode">
        <form method="GET" class="grid gap-4 sm:grid-cols-4 items-end print:hidden">
            <input type="hidden" name="cyber" value="{{ $cyberPos->id }}">
            <x-ui.field label="Buscar producto o código" for="q"><input class="campo" id="q" name="q" value="{{ request('q') }}" maxlength="100" placeholder="Nombre o código exacto"></x-ui.field>
            <x-ui.field label="Copias por artículo" for="copias"><input class="campo" type="number" id="copias" name="copias" min="1" max="20" value="{{ $copias }}"></x-ui.field>
            <x-ui.field label="Precio en la etiqueta" for="precio"><select class="campo" id="precio" name="precio"><option value="1" @selected($conPrecio)>Mostrar precio</option><option value="0" @selected(!$conPrecio)>Solo nombre y código</option></select></x-ui.field>
            <x-ui.button type="submit" icon="search">Preparar</x-ui.button>
        </form>
        <p class="text-sm text-gray-500 mt-3 print:hidden">Se imprimen los artículos de esta página. Papel A4, escala 100 %. Los códigos conservan exactamente su valor para el lector de caja.</p>
    </x-ui.panel>
    <div class="pos-etiquetas">
        @forelse($productos as $p)
            @if(isset($barcodes[$p->id]))
                @for($i=0;$i<$copias;$i++)
                <section class="pos-etiqueta {{ strlen($p->codigo)>24?'pos-etiqueta-larga':'' }}"><small>{{ $cfg->nombre_comercial ?: $cyberPos->nombre }}</small><strong>{{ $p->nombre }}</strong><div class="barras" role="img" aria-label="Código de barras {{ $p->codigo }}">{!! $barcodes[$p->id] !!}</div><span class="font-mono">{{ $p->codigo }}</span>@if($conPrecio)<b>{{ $cfg->dinero($p->precio) }}</b>@endif</section>
                @endfor
            @else
                <p class="text-sm text-amber-700 print:hidden">{{ $p->nombre }}: el código debe contener de 1 a 48 caracteres ASCII imprimibles para generar CODE128. Edítelo en Productos.</p>
            @endif
        @empty<p class="p-6 text-gray-500">No hay productos activos con código. Asigne un código en el formulario de producto.</p>@endforelse
    </div>
    <div class="mt-4 print:hidden">{{ $productos->links() }}</div>
    @push('scripts')<style>
    .pos-etiquetas{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:12px;margin-top:20px}.pos-etiqueta{background:white;border:1px solid #d1d5db;padding:12px;display:flex;align-items:center;flex-direction:column;gap:4px;break-inside:avoid;overflow:hidden;color:#111}.pos-etiqueta strong{text-align:center;font-size:13px}.pos-etiqueta small{font-size:10px}.pos-etiqueta span{font-size:11px}.pos-etiqueta .barras{max-width:100%;overflow:hidden}.pos-etiqueta svg{max-width:100%;height:42px}
    @media print{@page{size:A4;margin:10mm}.pos-etiquetas{grid-template-columns:repeat(3,1fr);gap:4mm}.pos-etiqueta-larga{grid-column:span 2}.pos-etiqueta{min-height:31mm;padding:3mm}.module-toolbar,.panel:has(form){display:none!important}}
    </style>@endpush
</x-layout>
