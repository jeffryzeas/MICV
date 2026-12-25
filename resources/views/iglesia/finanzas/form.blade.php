@php
    use App\Models\Iglesia\Movimiento;
    use App\Support\Iglesia;
    $tipo = request('tipo') && isset($tipos[request('tipo')]) ? request('tipo') : array_key_first($tipos);
    $sale = in_array($clase, ['gastos', 'entregas'], true);
    $mat = $clase === 'materiales';
    $fija = Iglesia::directivaFija();
    $monedas = collect(\App\Support\PosPaises::PAISES)->whereIn(0, array_unique([$p->moneda, 'NIO', 'CRC', 'USD']))->mapWithKeys(fn ($x) => [$x[0] => $x[0].' '.$x[1]])->all();
    $iconos = ['diezmo' => 'landmark', 'ofrenda' => 'hand-coins', 'ofrenda_especial' => 'gift', 'donacion' => 'heart-handshake', 'venta' => 'store', 'colaboracion' => 'handshake', 'primicia' => 'wheat', 'pro_templo' => 'church', 'misiones' => 'globe', 'actividad' => 'calendar', 'otro' => 'circle-plus', 'saldo_inicial' => 'wallet', 'entrega_pastor' => 'user-check', 'presbiterio' => 'landmark'];
@endphp
<x-iglesia.pagina :titulo="$def[1]" activo="igl-finanzas" :volver="route('iglesia.finanzas.lista', $clase)">
    <form method="POST" enctype="multipart/form-data" action="{{ route('iglesia.finanzas.store') }}" class="ig-form" @if($sale) data-dinero='@json($saldos)' data-campo="{{ (int) Iglesia::campoFijo() }}" @elseif($mat) data-dinero="{}" @endif>@csrf
        @if(count($tipos) > 1)
            <x-iglesia.seccion t="Qué es" :icono="$def[2]" :nota="$clase === 'ingresos' ? 'El diezmo va directo al fondo del pastor. Lo demás queda para la iglesia o para la directiva que elija.' : 'Lo que sale de los diezmos o de las ofrendas.'">
                <div class="w2 ig-opciones" style="grid-template-columns:repeat(auto-fit,minmax(9.5rem,1fr))">@foreach($tipos as $k => $t)<label class="ig-op"><input type="radio" name="tipo" value="{{ $k }}" @checked(old('tipo', $tipo) === $k)><x-icono :name="$iconos[$k] ?? 'circle-dot'" /><b>{{ $t }}</b></label>@endforeach</div>
                @error('tipo')<p class="w2 text-xs font-semibold text-red-700">{{ $message }}</p>@enderror
            </x-iglesia.seccion>
        @else<input type="hidden" name="tipo" value="{{ $tipo }}">@endif

        @if($clase === 'gastos' || $mat)
            <x-iglesia.seccion :t="$mat ? 'Qué donaron' : 'Qué se compró'" :icono="$def[2]" :nota="$mat ? 'Cosas, no dinero: sillas, cemento, comida, un instrumento. No suma al fondo, y después puede pasarlo al inventario.' : 'Si escribe los precios, el total se calcula solo. Para pagos simples, como la luz, basta con el concepto y el monto.'">
                <x-iglesia.f n="concepto" t="Concepto" class="w2" :placeholder="$mat ? 'Ej: sillas para el templo' : 'Ej: recibo de luz de diciembre'" />
                @if(!$mat)<x-iglesia.f n="categoria" t="En qué se gastó" v="otro" :op="Movimiento::CATEGORIAS" class="w2" />@endif
                <div class="w2 min-w-0"><p class="label-campo">Detalle (opcional)</p><div data-filas>
                    @foreach(array_values(old('detalle', [[]])) as $k => $x)<div class="ig-renglon tres" data-fila><x-iglesia.f :n="'detalle['.$k.'][d]'" t="Artículo" :v="$x['d'] ?? null" placeholder="Ej: silla plástica" /><x-iglesia.f :n="'detalle['.$k.'][c]'" t="Cantidad" tipo="number" min="0" step="any" inputmode="decimal" :v="$x['c'] ?? null" placeholder="1" /><x-iglesia.f :n="'detalle['.$k.'][p]'" :t="$mat ? 'Valor c/u' : 'Precio c/u'" tipo="number" min="0" step="0.01" inputmode="decimal" :v="$x['p'] ?? null" placeholder="0.00" /><button type="button" data-quitar-fila aria-label="Quitar renglón"><x-icono name="x" class="size-4" /></button></div>@endforeach
                </div><button type="button" class="btn btn-sec mt-3" data-otra-fila><x-icono name="plus" class="size-4" />Otro artículo</button></div>
            </x-iglesia.seccion>
        @endif

        <x-iglesia.seccion t="{{ $mat ? 'Valor y fecha' : 'Monto y fecha' }}" icono="banknote">
            <x-iglesia.f n="monto" :t="$mat ? 'Valor aproximado (opcional)' : 'Monto'" tipo="number" step="0.01" min="0" inputmode="decimal" :req="!$mat" placeholder="Ej: 500.00" />
            <x-iglesia.f n="moneda" t="Moneda" :v="$p->moneda" :op="$monedas" />
            <x-iglesia.f n="fecha" t="Fecha" tipo="date" :v="request('fecha', now()->toDateString())" req max="{{ now()->toDateString() }}" />
            @unless($mat)<x-iglesia.f n="metodo" t="Forma" :op="Movimiento::METODOS" /><x-iglesia.f n="referencia" :t="$clase === 'gastos' ? 'Número de factura' : 'Referencia'" :placeholder="$clase === 'gastos' ? 'Ej: 004512' : 'Ej: número de transferencia'" class="w2" />@endunless
        </x-iglesia.seccion>

        <x-iglesia.seccion :t="$sale ? 'A quién y de qué fondo' : 'De quién y para dónde'" icono="user">
            @if($clase === 'ingresos' || $mat)
                <div class="w2"><x-iglesia.persona n="miembro_id" :t="$mat ? 'Quién lo donó' : 'De quién'" libre="nombre" :m="$m" ej="Ej: Ana Torres" :nota="$mat ? 'Vacío: anónimo.' : 'Vacío: ofrenda de toda la congregación.'" /></div>
                <x-iglesia.campo-select t="Iglesia" :v="request('campo')" />
                @if($directivas->isNotEmpty())<div @if(!$mat && !$fija) data-si="tipo={{ collect($tipos)->except(['diezmo'])->keys()->implode('|') }}" @endif>@if($fija)<p class="label-campo">Es para</p><p class="ig-dicho"><x-icono name="network" /><b>{{ $directivas->first()->nombre }}</b></p>@else<x-iglesia.f n="directiva_id" t="Es para" :v="request('directiva')" vacio="El fondo de la iglesia" :op="$directivas->pluck('nombre', 'id')->all()" />@endif</div>@endif
                @if(!$mat && !$fija)<div data-si="tipo=saldo_inicial"><x-iglesia.f n="fondo" t="El saldo es de" :op="['iglesia' => 'El fondo de la iglesia', 'pastor' => 'Los diezmos']" nota="El dinero que ya había antes de usar el sistema." /></div>@endif
                @unless($mat)<x-iglesia.f n="concepto" t="Concepto" class="w2" placeholder="Ej: culto de domingo" />@endunless
            @elseif($clase === 'gastos')
                <x-iglesia.f n="nombre" t="Pagado a" placeholder="Ej: Ferretería El Martillo" class="w2" />
                <x-iglesia.campo-select t="Iglesia" :v="request('campo')" />
                <div class="min-w-0"><label class="label-campo" for="sale_de">Sale de</label><select id="sale_de" name="sale_de" class="campo">@unless($fija)<option value="iglesia">Fondo de la iglesia</option>@endunless @foreach($directivas as $d)<option value="d{{ $d->id }}" data-campo="{{ (int) $d->campo_id }}" @selected(old('sale_de', request('directiva') ? 'd'.request('directiva') : '') === 'd'.$d->id)>Fondo de {{ $d->nombre }}</option>@endforeach @foreach($recaudos as $x)<option value="r{{ $x->id }}" data-campo="{{ (int) $x->campo_id }}" @selected(old('sale_de', request('recaudo') ? 'r'.request('recaudo') : '') === 'r'.$x->id)>Recaudo: {{ $x->nombre }}</option>@endforeach</select></div>
                <p class="w2 ig-dicho" data-saldo><x-icono name="wallet" /><span></span></p>
                <div class="w2"><x-iglesia.foto :m="new Movimiento" nombre="comprobante" t="Foto de la factura (opcional)" icono="receipt-text" /></div>
            @else
                <x-iglesia.campo-select t="Iglesia" :v="request('campo')" />
                <div data-si="tipo=presbiterio"><x-iglesia.f n="fondo" t="Sale de" :op="['pastor' => 'Los diezmos', 'iglesia' => 'Las ofrendas (fondo de la iglesia)']" /></div>
                <x-iglesia.f n="nombre" t="Recibe" class="w2" :placeholder="'Ej: '.($p->pastor_nombre ?: 'nombre del pastor')" :nota="'Vacío: '.($p->pastor_nombre ?: 'el pastor registrado').' si es entrega de diezmo; '.($p->presbiterio ?: 'el presbiterio').' si es envío.'" />
                <x-iglesia.f n="concepto" t="Concepto" class="w2" placeholder="Ej: diezmos de diciembre" />
                <p class="w2 ig-dicho" data-saldo><x-icono name="wallet" /><span></span></p>
            @endif
        </x-iglesia.seccion>
        <div class="ig-pie">@if($clase === 'ingresos')<x-ui.button type="submit" name="otro" value="1" variant="secondary" icon="plus">Guardar y anotar otro</x-ui.button>@endif<x-ui.button type="submit" icon="save">Guardar</x-ui.button></div>
    </form>
</x-iglesia.pagina>
