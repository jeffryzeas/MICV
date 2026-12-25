@php
    use App\Models\Iglesia\Bien;
    $din = fn ($n) => \App\Services\Iglesia\Hoja::dinero($n, $b->moneda);
@endphp
<x-iglesia.pagina :titulo="$b->nombre" activo="igl-inventario" :volver="route('iglesia.inventario.index')" volver-a="Inventario">
    <x-slot name="acciones"><x-ui.button :href="route('iglesia.inventario.create')" variant="secondary" icon="plus">Registrar otro</x-ui.button><x-ui.button :href="route('iglesia.inventario.edit', $b)" icon="pencil">Editar</x-ui.button></x-slot>
    @if($b->baja_en)<p class="rounded-xl bg-red-50 p-4 text-sm font-semibold text-red-800 dark:bg-red-950 dark:text-red-200">Dado de baja el {{ $b->baja_en->format('d/m/Y') }}: {{ $b->baja_motivo }}</p>@endif
    <div class="ig-cols par">
        <div><div class="ig-bien"><div class="im">@if($b->foto)<a href="{{ route('iglesia.inventario.foto', $b) }}" target="_blank" class="block size-full"><img src="{{ route('iglesia.inventario.foto', $b) }}?v={{ $b->updated_at?->timestamp }}" alt="{{ $b->nombre }}"></a>@else<x-icono name="package" />@endif</div></div></div>
        <div>
            <x-iglesia.caja :t="$b->codigo" icono="tag"><dl class="igl-datos">@foreach(['Tipo' => Bien::CATEGORIAS[$b->categoria] ?? null, 'Cantidad' => $b->cantidad, 'Estado' => Bien::ESTADOS[$b->estado] ?? null, 'Marca o modelo' => $b->marca, 'Número de serie' => $b->serie, 'Pertenece a' => \App\Support\Iglesia::nombreDe($b), 'Lugar' => $b->ubicacion, 'A cargo de' => $b->responsable?->nombreCompleto(), 'Lo usa' => $b->directiva?->nombre, 'Origen' => (Bien::ORIGENES[$b->origen] ?? '').($b->donante ? ' por '.$b->donante : ''), 'Desde' => $b->adquirido_en?->format('d/m/Y'), 'Valor de cada uno' => $b->valor !== null ? $din($b->valor) : null, 'Valor total' => $b->valor !== null && $b->cantidad > 1 ? $din($b->valor * $b->cantidad) : null, 'Notas' => $b->notas] as $k => $v)@if($v)<div><dt>{{ $k }}</dt><dd>{{ $v }}</dd></div>@endif @endforeach</dl>
                @if($b->movimiento && \App\Support\Iglesia::puede('igl_finanzas'))<a class="mt-4 inline-block text-sm font-semibold text-azul-800 underline" href="{{ route('iglesia.finanzas.show', $b->movimiento) }}">Ver {{ $b->movimiento->esMaterial() ? 'la donación' : 'la compra' }} {{ $b->movimiento->numero }}</a>@endif</x-iglesia.caja>
            @if($b->baja_en)<form method="POST" action="{{ route('iglesia.inventario.baja', $b) }}">@csrf<x-ui.button type="submit" variant="secondary" icon="undo-2" class="w-full">Volver al inventario</x-ui.button></form>
            @else<form method="POST" action="{{ route('iglesia.inventario.baja', $b) }}" data-motivo="¿Por qué se da de baja?" data-boton="Dar de baja">@csrf<input type="hidden" name="motivo"><x-ui.button type="submit" variant="danger" icon="package-x" class="w-full">Dar de baja</x-ui.button></form>@endif
        </div>
    </div>
</x-iglesia.pagina>
