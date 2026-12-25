@php
    $fija = \App\Support\Iglesia::directivaFija();
    $cuotas = $x->exists ? $x->obligados->pluck('pivot.cuota', 'id') : collect();
    $quien = collect(old('quien', $cuotas->keys()->all()))->map(fn ($v) => (int) $v)->flip();
@endphp
<x-iglesia.pagina :titulo="$x->exists ? 'Editar recaudo' : 'Nuevo recaudo'" activo="igl-recaudos" :volver="$x->exists ? route('iglesia.recaudos.show', $x) : route('iglesia.recaudos.index')">
    <form method="POST" action="{{ $x->exists ? route('iglesia.recaudos.update', $x) : route('iglesia.recaudos.store') }}" class="ig-form" data-cuotas>@csrf @if($x->exists) @method('PUT') @endif
        <x-iglesia.seccion t="Para qué" icono="piggy-bank" nota="El dinero de un recaudo queda aparte: no se mezcla con el fondo de la iglesia.">
            <x-iglesia.f n="nombre" t="Nombre" :v="$x->nombre" req placeholder="Ej: Piano para el templo" class="w2" />
            <x-iglesia.f n="meta" t="Meta" tipo="number" min="0.01" step="0.01" inputmode="decimal" :v="$x->meta" req placeholder="Ej: 35000" />
            @if($x->exists)<div><p class="label-campo">Moneda</p><p class="ig-dicho"><b>{{ $x->moneda }}</b></p></div>@else<x-iglesia.f n="moneda" t="Moneda" :v="$x->moneda" :op="collect(\App\Support\PosPaises::PAISES)->whereIn(0, array_unique([$x->moneda, 'NIO', 'CRC', 'USD']))->mapWithKeys(fn ($y) => [$y[0] => $y[0].' '.$y[1]])->all()" />@endif
            <x-iglesia.f n="desde" t="Desde" tipo="date" :v="$x->desde" req /><x-iglesia.f n="hasta" t="Hasta (opcional)" tipo="date" :v="$x->hasta" />
            @unless($x->exists || $fija)<x-iglesia.campo-select t="Iglesia" />@if($directivas->isNotEmpty())<x-iglesia.f n="directiva_id" t="Lo organiza" :v="request('directiva')" vacio="La iglesia" :op="$directivas->pluck('nombre', 'id')->all()" />@endif @endunless
            <x-iglesia.f n="motivo" t="Detalle" tipo="textarea" filas="2" :v="$x->motivo" class="w2" placeholder="Ej: piano eléctrico de 88 teclas, ya cotizado" />
        </x-iglesia.seccion>
        <x-iglesia.seccion t="Quiénes tienen cuota" icono="users-round" nota="La meta se reparte pareja entre los marcados. Escriba otra cantidad a quien le toque distinto. Los demás también pueden aportar.">
            <div class="w2 flex flex-wrap gap-2"><button type="button" class="btn btn-sec" data-marcar="todos">Todos</button>@if(!$fija)<button type="button" class="btn btn-sec" data-marcar="activo">Solo activos</button>@foreach($directivas as $d)@if($d->integrantes->isNotEmpty())<button type="button" class="btn btn-sec" data-marcar="{{ $d->integrantes->pluck('id')->implode(',') }}">{{ $d->nombre }}</button>@endif @endforeach @endif<button type="button" class="btn btn-sec" data-marcar="nadie">Nadie</button></div>
            <p class="w2 ig-dicho"><x-icono name="calculator" /><b data-resumen></b></p>
            <div class="w2 max-h-[30rem] overflow-y-auto rounded-xl border border-gray-200 dark:border-gray-700">@forelse($miembros as $m)<div class="ig-fila" data-m="{{ $m->id }}" data-estado="{{ $m->estado }}"><label class="flex min-w-0 flex-1 cursor-pointer items-center gap-3"><input type="checkbox" class="casilla !h-5 !w-5" name="quien[]" value="{{ $m->id }}" @checked($quien->has($m->id))><x-iglesia.avatar :m="$m" class="size-9 text-xs" /><span class="ig-t"><b>{{ $m->nombreCompleto() }}</b><small>{{ $m->estadoLegible() }} · {{ \App\Support\Iglesia::nombreDe($m) }}</small></span></label><input type="number" name="cuota[{{ $m->id }}]" min="0" step="0.01" inputmode="decimal" class="campo !w-28 text-right" value="{{ old('cuota.'.$m->id, $cuotas[$m->id] ?? '') }}" aria-label="Cuota de {{ $m->nombreCompleto() }}"></div>@empty<p class="p-5 text-sm text-gray-500">No hay miembros para elegir.</p>@endforelse</div>
        </x-iglesia.seccion>
        <div class="ig-pie"><x-ui.button :href="$x->exists ? route('iglesia.recaudos.show', $x) : route('iglesia.recaudos.index')" variant="secondary">Cancelar</x-ui.button><x-ui.button type="submit" icon="save">Guardar recaudo</x-ui.button></div>
    </form>
</x-iglesia.pagina>
