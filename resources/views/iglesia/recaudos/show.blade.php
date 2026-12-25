@php
    use App\Services\Iglesia\Hoja;
    use App\Support\Iglesia;
    $din = fn ($n) => Hoja::dinero($n, $x->moneda);
    $abierto = !$x->cerrado_en;
@endphp
<x-iglesia.pagina :titulo="$x->nombre" activo="igl-recaudos" :volver="route('iglesia.recaudos.index')" volver-a="Recaudos">
    <x-slot name="acciones"><x-ui.button :href="route('iglesia.recaudos.show', [$x, 'formato' => 'pdf'])" target="_blank" variant="secondary" icon="file-down">PDF</x-ui.button>@if($abierto)<x-ui.button :href="route('iglesia.recaudos.edit', $x)" variant="secondary" icon="pencil">Editar</x-ui.button>@endif</x-slot>
    @if(session('recibo') && Iglesia::puede('igl_finanzas'))<p class="ig-dicho"><x-icono name="receipt-text" /><span class="flex-1">El recibo está listo.</span><a class="btn btn-sec" target="_blank" href="{{ route('iglesia.finanzas.recibo', session('recibo')) }}">Imprimir</a></p>@endif
    <section class="ig-caja"><div class="ig-cuerpo">
        <x-iglesia.recaudo :x="$x" :dado="$total" />
        @if($x->motivo)<p class="mt-3 text-sm">{{ $x->motivo }}</p>@endif
        <p class="mt-1 text-sm text-gray-500">{{ $x->directiva ? 'Lo organiza '.$x->directiva->nombre.' · ' : '' }}{{ Iglesia::nombreDe($x) }}</p></div></section>
    <div class="ig-kpis"><div class="ig-kpi fuerte"><span>Recaudado</span><b>{{ $din($total) }}</b></div><div class="ig-kpi"><span>Falta</span><b>{{ $din(max(0, $x->meta - $total)) }}</b></div><div class="ig-kpi"><span>Ya cumplieron</span><b>{{ $filas->where('falta', 0)->count() }} de {{ $filas->count() }}</b></div>@if($gastado)<div class="ig-kpi"><span>Gastado</span><b>{{ $din($gastado) }}</b></div>@endif</div>
    <div class="ig-cols">
        <div>
            <x-iglesia.caja t="Quiénes tienen cuota" icono="users-round" lista>
                @forelse($filas as $f)
                    <div class="ig-fila flex-wrap"><x-iglesia.avatar :m="$f->m" class="size-11 text-xs" /><span class="ig-t basis-40"><b>{{ $f->m->nombreCompleto() }}</b><small>Cuota {{ $din($f->cuota) }} · dio {{ $din($f->dado) }}</small></span>
                        @if($f->falta <= 0)<span class="igl-estado igl-e-activo">Cumplió</span>
                        @elseif($abierto)<form method="POST" action="{{ route('iglesia.recaudos.aportar', $x) }}" class="flex w-full items-center gap-2 sm:w-auto">@csrf<input type="hidden" name="miembro_id" value="{{ $f->m->id }}"><input type="hidden" name="fecha" value="{{ now()->toDateString() }}"><input type="number" name="monto" min="0.01" step="0.01" inputmode="decimal" value="{{ $f->falta }}" class="campo min-w-0 flex-1 text-right sm:!w-28 sm:flex-none" aria-label="Aporte de {{ $f->m->nombreCompleto() }}"><button class="btn btn-pri">Anotar</button></form>
                        @else<span class="ig-d">Faltó<b>{{ $din($f->falta) }}</b></span>@endif</div>
                @empty<p class="ig-cuerpo text-sm text-gray-500">Nadie tiene cuota. Los aportes son voluntarios.</p>@endforelse
            </x-iglesia.caja>
            <x-iglesia.caja t="Aportes" icono="hand-coins" lista>@forelse($aportes as $a)@if(Iglesia::puede('igl_finanzas'))<x-iglesia.mov :m="$a" />@else<div class="ig-fila"><span class="ig-t"><b>{{ $a->quien() }}</b><small>{{ $a->numero }} · {{ $a->fecha->format('d/m/Y') }}</small></span><span class="ig-d"><b>{{ $din($a->monto) }}</b></span></div>@endif @empty<x-iglesia.vacio icono="hand-coins" t="Todavía no hay aportes" />@endforelse</x-iglesia.caja>
        </div>
        <div>
            @if($abierto)
                <x-iglesia.caja t="Otro aporte" icono="plus" nota="De alguien sin cuota o de una actividad."><form method="POST" action="{{ route('iglesia.recaudos.aportar', $x) }}" class="space-y-4">@csrf<x-iglesia.persona n="miembro_id" t="De quién" libre="nombre" ej="Ej: venta de nacatamales" /><x-iglesia.f n="monto" t="Monto" tipo="number" min="0.01" step="0.01" inputmode="decimal" req placeholder="Ej: 200.00" /><x-iglesia.f n="fecha" t="Fecha" tipo="date" :v="now()" req max="{{ now()->toDateString() }}" /><x-iglesia.f n="metodo" t="Forma" :op="\App\Models\Iglesia\Movimiento::METODOS" /><x-ui.button type="submit" icon="save" class="w-full">Anotar aporte</x-ui.button></form></x-iglesia.caja>
                @if(Iglesia::puede('igl_finanzas'))<x-ui.button :href="route('iglesia.finanzas.create', ['clase' => 'gastos', 'recaudo' => $x->id])" variant="secondary" icon="shopping-cart" class="w-full">Registrar la compra</x-ui.button>@endif
                <form method="POST" action="{{ route('iglesia.recaudos.cerrar', $x) }}" data-pregunta="¿Cerrar este recaudo? Ya no recibirá aportes, y si sobró dinero pasará al fondo {{ $x->directiva_id ? 'de la directiva' : 'de la iglesia' }}.">@csrf<x-ui.button type="submit" variant="secondary" icon="lock" class="w-full">Cerrar recaudo</x-ui.button></form>
                @if($aportes->isEmpty() && Iglesia::esJefe())<form method="POST" action="{{ route('iglesia.recaudos.destroy', $x) }}" data-pregunta="¿Borrar este recaudo?">@csrf @method('DELETE')<button class="text-sm font-semibold text-red-700 dark:text-red-300">Borrar recaudo</button></form>@endif
            @else<p class="ig-dicho"><x-icono name="lock" /><span>Cerrado el {{ $x->cerrado_en->format('d/m/Y') }}.</span></p>@endif
        </div>
    </div>
</x-iglesia.pagina>
