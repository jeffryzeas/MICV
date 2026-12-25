@php($B = \App\Models\Iglesia\Bien::class)
<x-iglesia.pagina :titulo="$b->exists ? 'Editar '.$b->nombre : 'Registrar bien'" activo="igl-inventario" :volver="$b->exists ? route('iglesia.inventario.show', $b) : route('iglesia.inventario.index')">
    <form method="POST" enctype="multipart/form-data" action="{{ $b->exists ? route('iglesia.inventario.update', $b) : route('iglesia.inventario.store') }}" class="ig-form">@csrf @if($b->exists) @method('PUT') @endif @if($b->movimiento_id)<input type="hidden" name="movimiento_id" value="{{ $b->movimiento_id }}">@endif
        <x-iglesia.seccion t="El bien" icono="armchair" nota="Al guardarlo recibe su código para la etiqueta.">
            <div class="w2"><x-iglesia.foto :m="$b" ruta="iglesia.inventario.foto" t="Foto" icono="package" /></div>
            <x-iglesia.f n="nombre" t="Nombre" :v="$b->nombre" req class="w2" placeholder="Ej: Consola de sonido de 12 canales" />
            <x-iglesia.f n="categoria" t="Tipo" :v="$b->categoria" req vacio="Elija" :op="$B::CATEGORIAS" /><x-iglesia.f n="cantidad" t="Cantidad" tipo="number" min="1" inputmode="numeric" :v="$b->cantidad" req />
            <x-iglesia.f n="estado" t="Estado" :v="$b->estado" :op="$B::ESTADOS" /><x-iglesia.f n="marca" t="Marca o modelo" :v="$b->marca" placeholder="Ej: Yamaha MG12" />
            <x-iglesia.f n="serie" t="Número de serie" :v="$b->serie" placeholder="Ej: SN-123456" class="w2" />
        </x-iglesia.seccion>
        <x-iglesia.seccion t="Dónde está" icono="map-pin">
            <x-iglesia.campo-select :v="$b->campo_id" /><x-iglesia.f n="ubicacion" t="Lugar" :v="$b->ubicacion" placeholder="Ej: bodega del templo" />
            <x-iglesia.persona n="responsable_id" t="A cargo de" :m="$b->responsable" /><x-iglesia.f n="directiva_id" t="Lo usa" :v="$b->directiva_id" vacio="Toda la iglesia" :op="$directivas->pluck('nombre', 'id')->all()" />
        </x-iglesia.seccion>
        <x-iglesia.seccion t="Cómo llegó" icono="receipt-text">
            <x-iglesia.f n="origen" t="Origen" :v="$b->origen ?: 'compra'" :op="$B::ORIGENES" /><x-iglesia.f n="adquirido_en" t="Desde cuándo" tipo="date" :v="$b->adquirido_en" max="{{ now()->toDateString() }}" />
            <div class="w2" data-si="origen=donacion"><x-iglesia.f n="donante" t="Quién lo donó" :v="$b->donante" placeholder="Ej: familia Torres" /></div>
            <x-iglesia.f n="valor" t="Valor de cada uno" tipo="number" min="0" step="0.01" inputmode="decimal" :v="$b->valor" placeholder="Ej: 8500.00" /><x-iglesia.f n="moneda" t="Moneda" :v="$b->moneda" :op="collect(\App\Support\PosPaises::PAISES)->whereIn(0, array_unique([$b->moneda, 'NIO', 'CRC', 'USD']))->mapWithKeys(fn ($x) => [$x[0] => $x[0].' '.$x[1]])->all()" />
            <x-iglesia.f n="notas" t="Notas" tipo="textarea" filas="2" :v="$b->notas" class="w2" placeholder="Ej: garantía hasta marzo" />
        </x-iglesia.seccion>
        <div class="ig-pie"><x-ui.button :href="$b->exists ? route('iglesia.inventario.show', $b) : route('iglesia.inventario.index')" variant="secondary">Cancelar</x-ui.button><x-ui.button type="submit" icon="save">Guardar</x-ui.button></div>
    </form>
</x-iglesia.pagina>
