<x-iglesia.pagina :titulo="'Pasar lista · '.$clase->nombre" activo="igl-ninos">
    <x-slot name="acciones"><x-ui.button :href="route('iglesia.ninos.index')" variant="secondary" icon="arrow-left">Volver</x-ui.button></x-slot>
    <form method="GET" class="panel flex flex-wrap items-end gap-4 !py-4"><x-iglesia.f n="fecha" t="Fecha de la clase" tipo="date" :v="$fecha" max="{{ now()->toDateString() }}" onchange="this.form.submit()" />@if($marcas->isNotEmpty())<p class="pb-2 text-sm text-emerald-700">Esta lista ya se guardó; puede corregirla.</p>@endif</form>
    <form method="POST" action="{{ route('iglesia.clases.asistencia.guardar', $clase) }}">@csrf<input type="hidden" name="fecha" value="{{ $fecha }}">
        <section class="gestion-surface">@forelse($ninos as $n)@php($a = $marcas[$n->id] ?? null)
            <div class="flex flex-wrap items-center gap-3 border-b border-gray-100 px-4 py-3 last:border-0"><x-iglesia.avatar :m="$n" nino class="size-11 text-sm" /><span class="min-w-0 flex-1 basis-40"><b class="block truncate text-sm">{{ $n->nombreCompleto() }}</b><small class="text-gray-500">{{ $n->edad() }} años</small></span>
                <span class="flex gap-2">@foreach(['presente' => ['Vino', 'check'], 'biblia' => ['Biblia', 'book-open'], 'versiculo' => ['Versículo', 'quote']] as $k => [$t, $ic])<label class="igl-marca"><input type="checkbox" name="a[{{ $n->id }}][]" value="{{ $k }}" @checked($a?->$k)><span><x-icono :name="$ic" class="size-4" />{{ $t }}</span></label>@endforeach</span></div>
        @empty<p class="p-10 text-center text-sm text-gray-500">Esta clase todavía no tiene niños.</p>@endforelse</section>
        @if($ninos->isNotEmpty())<div class="mt-4 flex justify-end"><x-ui.button type="submit" icon="save">Guardar lista</x-ui.button></div>@endif</form>
    @if($previas->isNotEmpty())<x-ui.panel title="Clases anteriores" icon="history"><div class="flex flex-wrap gap-2">@foreach($previas as $x)<a class="btn btn-sec" href="{{ route('iglesia.clases.asistencia', [$clase, 'fecha' => $x->fecha->toDateString()]) }}">{{ $x->fecha->format('d/m') }} · {{ $x->si }} de {{ $x->n }}</a>@endforeach</div></x-ui.panel>@endif
</x-iglesia.pagina>
