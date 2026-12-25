@php($f = fn ($x) => $x ? $x->format('d/m/Y') : null)
@php($ve = fn ($x) => \App\Support\Iglesia::puede($x))
@php($jefe = \App\Support\Iglesia::esJefe())
<x-iglesia.pagina :titulo="$m->nombreCompleto()" activo="igl-miembros">
    <x-slot name="acciones">
        <x-ui.button :href="route('iglesia.miembros.index')" variant="secondary" icon="arrow-left">Miembros</x-ui.button>
        <x-ui.button :href="route('iglesia.miembros.ficha', $m)" target="_blank" variant="secondary" icon="file-down">Ficha en PDF</x-ui.button>
        <x-ui.button :href="route('iglesia.miembros.edit', $m)" icon="pencil">Editar</x-ui.button>
    </x-slot>
    <section class="panel flex flex-wrap items-center gap-5">
        <x-iglesia.avatar :m="$m" class="size-24 text-3xl" />
        <div class="min-w-0 flex-1"><div class="flex flex-wrap items-center gap-2"><x-iglesia.estado :e="$m->estado" /><span class="font-mono text-xs text-gray-500">{{ $m->codigo }}</span></div>
            <p class="mt-2 text-sm text-gray-600">{{ implode(' · ', array_filter([$m->campo ? 'Campo '.$m->campo->nombre : null, $m->edad() !== null ? $m->edad().' años' : null, $m->numero_documento ? $m->tipoDocumentoLegible().' '.$m->documentoFormateado() : null])) }}</p>
            @if($c = $m->cargosVigentes())<p class="mt-1 text-sm font-semibold text-azul-800">{{ $c }}</p>@endif
            @if($m->telefono)<p class="mt-1 text-sm"><a class="underline" href="tel:{{ preg_replace('/[^0-9+]/', '', $m->telefono_codigo.$m->telefono) }}">{{ $m->telefono_codigo }} {{ $m->telefono }}</a></p>@endif</div>
        <div class="flex w-full flex-wrap gap-2 sm:w-auto sm:max-w-xs">
            @if($ve('igl_documentos'))<details class="igl-mas"><summary class="btn btn-sec"><x-icono name="award" class="size-4" />Carta o certificado</summary><div>@foreach(\App\Services\Iglesia\Emisor::TIPOS as $k => $t)@if($t[2] === 'miembro')<a href="{{ route('iglesia.documentos.create', ['tipo' => $k, 'miembro_id' => $m->id]) }}">{{ $t[0] }}</a>@endif @endforeach</div></details>@endif
            @if($m->cliente_id && auth()->user()->tienePermiso('clientes.ver'))<x-ui.button :href="route('clientes.show', $m->cliente_id)" variant="secondary" icon="file-text">Ver en Mi CV</x-ui.button>
            @elseif(!$m->cliente_id && !$impide)<form method="POST" action="{{ route('iglesia.miembros.micv', $m) }}">@csrf<x-ui.button type="submit" variant="secondary" icon="file-text">Pasar a Mi CV</x-ui.button></form>@endif
        </div>
    </section>
    <div class="grid gap-5 xl:grid-cols-[1fr_24rem]">
        <div class="space-y-5">
            <x-ui.panel title="Datos" icon="user"><dl class="igl-datos">
                @foreach(['Nacimiento' => $f($m->fecha_nacimiento), 'Sexo' => $m->g('Masculino', 'Femenino'), 'Estado civil' => $m->estado_civil, 'Cónyuge' => $m->conyuge, 'Correo' => $m->correo, 'Profesión u oficio' => $m->profesion, 'Dirección' => implode(', ', array_filter([$m->direccion, $m->municipio, $m->departamento])), 'Aceptó a Cristo' => $f($m->fecha_conversion), 'Ingresó' => $f($m->fecha_ingreso), 'Viene de' => $m->procedencia, 'Bautismo en agua' => $m->bautizado_en ? $f($m->bautizado_en).($m->bautismo_lugar ? ' · '.$m->bautismo_lugar : '') : 'Todavía no', 'Bautismo del Espíritu Santo' => $m->espiritu_santo ? 'Sí'.($m->espiritu_santo_en ? ' · '.$f($m->espiritu_santo_en) : '') : 'Todavía no', 'Ministerio' => $m->ministerio] as $k => $v)@if($v)<div><dt>{{ $k }}</dt><dd>{{ $v }}</dd></div>@endif @endforeach</dl>
                @if($jefe && $m->notas)<p class="mt-4 whitespace-pre-line rounded-lg bg-amber-50 p-3 text-sm text-amber-900"><b>Notas pastorales</b><br>{{ $m->notas }}</p>@endif</x-ui.panel>
            <x-ui.panel title="Historial" icon="history">
                <ol class="igl-linea">@foreach($m->historial as $h)<li><span class="igl-punto"><x-icono :name="$h->icono()" class="size-4" /></span><div class="min-w-0 flex-1"><b>{{ $h->etiqueta() }}</b> <time class="text-xs text-gray-500">{{ $f($h->fecha) }}</time>@if($h->estado_antes && $h->estado_antes !== $h->estado_despues)<span class="ml-1 text-xs text-gray-500">{{ \App\Support\Iglesia::ESTADOS[$h->estado_antes] ?? '' }} → {{ \App\Support\Iglesia::ESTADOS[$h->estado_despues] ?? '' }}</span>@endif @if($h->detalle && ($h->tipo !== 'nota' || $jefe))<p class="whitespace-pre-line text-sm text-gray-600">{{ $h->detalle }}</p>@endif @if($h->autor)<small class="text-gray-500">{{ $h->autor->name }}</small>@endif</div>
                    @if($jefe)<form method="POST" action="{{ route('iglesia.miembros.hecho.borrar', [$m, $h->id]) }}" data-pregunta="¿Quitar este hecho del historial?">@csrf @method('DELETE')<button class="p-2 text-gray-500 hover:text-red-700" aria-label="Quitar del historial"><x-icono name="x" class="size-4" /></button></form>@endif</li>@endforeach</ol>
            </x-ui.panel>
        </div>
        <div class="space-y-5">
            <x-ui.panel title="Anotar en su historial" icon="pen-line"><form method="POST" action="{{ route('iglesia.miembros.hecho', $m) }}" class="space-y-4">@csrf
                <x-iglesia.f n="tipo" t="¿Qué pasó?" vacio="Elija" req :op="collect(\App\Support\Iglesia::HECHOS)->except(['campo', 'cargo', 'matrimonio', 'ingreso'])->map(fn ($x) => $x[0].($x[2] ? ' → '.mb_strtolower(\App\Support\Iglesia::ESTADOS[$x[2]]) : ''))->all()" />
                <x-iglesia.f n="fecha" t="Fecha" tipo="date" :v="now()" req max="{{ now()->toDateString() }}" /><x-iglesia.f n="detalle" t="Detalle" tipo="textarea" /><x-ui.button type="submit" icon="save" class="w-full">Guardar</x-ui.button></form></x-ui.panel>
            @if($m->cargos->isNotEmpty() || $m->directivas->isNotEmpty())<x-ui.panel title="Cargos y directivas" icon="network"><ul class="space-y-2 text-sm">@foreach($m->cargos as $c)<li><b>{{ $c->cargo }}</b>{{ $c->campo ? ' · '.$c->campo->nombre : '' }}<small class="block text-gray-500">{{ $f($c->desde) }}{{ $c->hasta ? ' al '.$f($c->hasta) : ' a la fecha' }}</small></li>@endforeach @foreach($m->directivas as $d)<li><b>{{ $d->pivot->cargo }}</b> · {{ $d->nombre }}</li>@endforeach</ul></x-ui.panel>@endif
            @if($aportes !== null)<x-ui.panel :title="'Aportes de '.now()->year" icon="hand-coins">@forelse($aportes as $a)<div class="flex justify-between border-b border-gray-100 py-2 text-sm last:border-0"><span>{{ \App\Models\Iglesia\Movimiento::TIPOS[$a->tipo] ?? $a->tipo }}</span><b>{{ \App\Services\Iglesia\Hoja::dinero($a->t, $a->moneda) }}</b></div>@empty<p class="text-sm text-gray-500">Sin aportes este año.</p>@endforelse
                <div class="mt-3 flex flex-wrap gap-2"><x-ui.button :href="route('iglesia.finanzas.exportar', ['miembro' => $m->id, 'desde' => now()->startOfYear()->toDateString(), 'hasta' => now()->toDateString()])" target="_blank" variant="secondary" icon="file-down">Constancia del año</x-ui.button></div></x-ui.panel>@endif
            @if($ve('igl_documentos') && $m->documentos->isNotEmpty())<x-ui.panel title="Documentos" icon="award">@foreach($m->documentos as $d)<a href="{{ route('iglesia.documentos.show', $d) }}" class="block border-b border-gray-100 py-2 text-sm last:border-0"><b>{{ \App\Services\Iglesia\Emisor::TIPOS[$d->tipo][0] }}</b><small class="block text-gray-500">{{ $d->numero }} · {{ $f($d->fecha) }}{{ $d->anulado_en ? ' · Anulado' : '' }}</small></a>@endforeach</x-ui.panel>@endif
            @if($jefe)<form method="POST" action="{{ route('iglesia.miembros.destroy', $m) }}" data-pregunta="¿Borrar la ficha de {{ $m->nombreCompleto() }}? Si solo dejó de llegar, es mejor pasarlo a pasivo.">@csrf @method('DELETE')<x-ui.button type="submit" variant="danger" icon="trash-2" class="w-full">Borrar ficha</x-ui.button></form>@endif
        </div>
    </div>
</x-iglesia.pagina>
