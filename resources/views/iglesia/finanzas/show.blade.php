@php
    use App\Models\Iglesia\Movimiento;
    use App\Services\Iglesia\Hoja;
    use App\Support\Iglesia;
    $din = fn ($n) => Hoja::dinero($n, $m->moneda);
@endphp
<x-iglesia.pagina :titulo="(Movimiento::TIPOS[$m->tipo] ?? 'Movimiento').' '.$m->numero" activo="igl-finanzas" :volver="route('iglesia.finanzas.lista', $m->clase())">
    <x-slot name="acciones">@if($m->clase() === 'ingresos' && !$m->recaudo_id)<x-ui.button :href="route('iglesia.finanzas.create', ['clase' => 'ingresos', 'tipo' => $m->tipo])" variant="secondary" icon="plus">Anotar otro</x-ui.button>@endif<x-ui.button :href="route('iglesia.finanzas.recibo', $m)" target="_blank" icon="printer">Imprimir recibo</x-ui.button></x-slot>
    @if($m->anulado_en)<p class="rounded-xl bg-red-50 p-4 text-sm font-semibold text-red-800 dark:bg-red-950 dark:text-red-200">Anulado el {{ $m->anulado_en->format('d/m/Y') }}: {{ $m->motivo_anulacion }}</p>@endif
    <div class="ig-cols"><div>
        <section class="ig-caja {{ $m->anulado_en ? 'opacity-70' : '' }}">
            <div class="ig-cuerpo"><p class="text-sm text-gray-500">{{ $m->esMaterial() ? 'Donación material (no suma al fondo)' : ($m->salida ? 'Salió de: ' : 'Entró a: ').$m->fondoLegible() }}</p>
                <p class="text-3xl font-extrabold tabular-nums {{ $m->salida ? 'text-red-700 dark:text-red-300' : '' }}">{{ $m->esMaterial() ? ($m->monto > 0 ? 'Valor aproximado '.$din($m->monto) : 'Sin valor estimado') : $din($m->monto) }}</p></div>
            <div class="ig-cuerpo border-t border-gray-200 dark:border-gray-700"><dl class="igl-datos">
                @foreach([($m->salida ? 'Pagado a' : 'De') => $m->quien(), 'Fecha' => $m->fecha->format('d/m/Y'), 'Concepto' => $m->concepto, 'En qué' => Movimiento::CATEGORIAS[$m->categoria] ?? null, 'Forma' => $m->esMaterial() ? null : (Movimiento::METODOS[$m->metodo] ?? null), 'Referencia o factura' => $m->referencia, 'Iglesia' => Iglesia::nombreDe($m), 'Directiva' => $m->directiva?->nombre, 'Recaudo' => $m->recaudo?->nombre, 'Anotó' => $m->autor?->name.' · '.$m->created_at->timezone('America/Managua')->format('d/m/Y g:i a')] as $k => $v)@if($v)<div><dt>{{ $k }}</dt><dd>{{ $v }}</dd></div>@endif @endforeach
            </dl></div>
        </section>
        @if($m->detalle)
            <x-iglesia.caja t="Detalle" icono="list" lista>@foreach($m->detalle as $k => $x)<div class="ig-fila"><span class="ig-t"><b>{{ $x['d'] }}</b><small>{{ rtrim(rtrim(number_format($x['c'], 2), '0'), '.') }}{{ $x['p'] !== null ? ' × '.$din($x['p']) : '' }}</small></span>@if($x['p'] !== null)<span class="ig-d"><b>{{ $din($x['c'] * $x['p']) }}</b></span>@endif
                @if($bien !== null && !$m->anulado_en && in_array($m->tipo, ['gasto', 'material']))@if($b = $bien->firstWhere('nombre', $x['d']))<a class="btn btn-sec !min-h-0 !py-1.5 text-xs" href="{{ route('iglesia.inventario.show', $b) }}">{{ $b->codigo }}</a>@else<a class="btn btn-sec !min-h-0 !py-1.5 text-xs" href="{{ route('iglesia.inventario.create', ['movimiento' => $m->id, 'renglon' => $k]) }}">Al inventario</a>@endif @endif</div>@endforeach</x-iglesia.caja>
        @endif
    </div><div>
        @if($m->comprobante)<x-iglesia.caja t="Factura" icono="receipt-text"><a href="{{ route('iglesia.finanzas.comprobante', $m) }}" target="_blank"><img src="{{ route('iglesia.finanzas.comprobante', $m) }}" alt="Foto de la factura" class="max-h-[28rem] w-full rounded-lg object-contain"></a></x-iglesia.caja>@endif
        @if($bien !== null && !$m->detalle && !$m->anulado_en && in_array($m->tipo, ['gasto', 'material']))<x-iglesia.caja t="Inventario" icono="armchair">@forelse($bien as $b)<a class="block text-sm font-semibold text-azul-800 underline" href="{{ route('iglesia.inventario.show', $b) }}">{{ $b->codigo }} · {{ $b->nombre }}</a>@empty<p class="mb-3 text-sm text-gray-500">Si es un bien que se queda en la iglesia, páselo al inventario.</p><x-ui.button :href="route('iglesia.inventario.create', ['movimiento' => $m->id])" variant="secondary" icon="plus" class="w-full">Pasar al inventario</x-ui.button>@endforelse</x-iglesia.caja>@endif
        @if(!$m->anulado_en && $m->tipo !== 'traslado' && (Iglesia::esJefe() || $m->user_id === auth()->id()))<form method="POST" action="{{ route('iglesia.finanzas.anular', $m) }}" data-motivo="¿Por qué se anula {{ $m->numero }}?">@csrf<input type="hidden" name="motivo"><x-ui.button type="submit" variant="danger" icon="ban" class="w-full">Anular</x-ui.button></form>@endif
    </div></div>
</x-iglesia.pagina>
