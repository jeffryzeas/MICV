@php
    use App\Support\Iglesia;
    $f = fn ($x) => $x ? $x->format('d/m/Y') : null;
    $ve = fn ($x) => Iglesia::puede($x);
    $tel = preg_replace('/\D/', '', (string) $n->telefono);
@endphp
<x-iglesia.pagina :titulo="$n->nombreCompleto()" activo="igl-ninos" :volver="route('iglesia.ninos.index')" volver-a="Niños">
    <x-slot name="acciones"><x-ui.button :href="route('iglesia.ninos.pdf', $n)" target="_blank" variant="secondary" icon="file-down">Ficha en PDF</x-ui.button><x-ui.button :href="route('iglesia.ninos.edit', $n)" icon="pencil">Editar</x-ui.button></x-slot>
    <section class="ig-ficha">
        <x-iglesia.foto-ficha :m="$n" nino />
        <div class="ig-n">
            <h2>{{ $n->nombreCompleto() }}</h2>
            <p>{{ $n->edad() !== null ? $n->edad().' años · ' : '' }}{{ Iglesia::nombreDe($n) }} · {{ $n->codigo }}</p>
            <div class="ig-chips"><span class="igl-estado igl-e-catecumeno">{{ $n->clase?->nombre ?? 'Sin clase' }}</span>@if($n->clase?->maestro)<span class="igl-estado">{{ $n->clase->maestro->g('Maestro', 'Maestra') }}: {{ $n->clase->maestro->nombreCompleto() }}</span>@endif @unless($n->activo)<span class="igl-estado igl-e-pasivo">Ya no asiste</span>@endunless</div>
            <div class="ig-atajos">
                @if($tel)<a class="btn btn-sec" href="tel:{{ $tel }}"><x-icono name="phone" class="size-4" />Llamar a {{ explode(' ', (string) $n->responsable)[0] }}</a>@endif
                @if($ve('igl_ceremonias') && !$n->presentado_en)<a class="btn btn-sec" href="{{ route('iglesia.ceremonias.create', ['tipo' => 'presentacion', 'nino' => $n->id]) }}"><x-icono name="baby" class="size-4" />Presentarlo al Señor</a>@endif
                @if($ve('igl_miembros') && $n->miembro_id)<a class="btn btn-sec" href="{{ route('iglesia.miembros.show', $n->miembro_id) }}"><x-icono name="user-check" class="size-4" />Ya es miembro</a>
                @elseif($ve('igl_miembros') && $n->edad() >= 12)<a class="btn btn-sec" href="{{ route('iglesia.miembros.create', ['nino' => $n->id]) }}"><x-icono name="user-check" class="size-4" />Pasar a membresía</a>@endif
            </div>
        </div>
    </section>
    @if($n->salud)<p class="flex items-start gap-3 rounded-xl bg-red-50 p-4 text-sm font-semibold text-red-800 dark:bg-red-950 dark:text-red-200"><x-icono name="heart-pulse" class="size-5 shrink-0" /><span>{{ $n->salud }}</span></p>@endif
    <div class="ig-pasos">
        <div class="ig-paso {{ $n->presentado_en ? 'si' : '' }}"><x-icono name="baby" />Presentado al Señor<b>{{ $f($n->presentado_en) ?? 'Todavía no' }}</b></div>
        <div class="ig-paso {{ $n->acepto_en ? 'si' : '' }}"><x-icono name="heart" />Aceptó a Cristo<b>{{ $f($n->acepto_en) ?? 'Todavía no' }}</b></div>
        <div class="ig-paso {{ $domingos[1] && $domingos[0] / $domingos[1] >= .5 ? 'si' : '' }}"><x-icono name="calendar-check" />Domingos (6 meses)<b>{{ $domingos[1] ? $domingos[0].' de '.$domingos[1] : 'Sin lista' }}</b></div>
        <div class="ig-paso {{ $asis['total'] && $asis['si'] / $asis['total'] >= .5 ? 'si' : '' }}"><x-icono name="school" />En su clase<b>{{ $asis['total'] ? $asis['si'].' de '.$asis['total'] : 'Sin lista' }}</b></div>
        <div class="ig-paso {{ $asis['biblia'] ? 'si' : '' }}"><x-icono name="book-open" />Biblia y versículo<b>{{ $asis['biblia'] }} y {{ $asis['versiculo'] }} veces</b></div>
    </div>
    <div class="ig-cols">
        <div>
            <x-iglesia.caja t="Datos" icono="user"><dl class="igl-datos">@foreach(['Fecha de nacimiento' => $f($n->fecha_nacimiento), 'Lugar de nacimiento' => $n->lugar_nacimiento, 'Certificado de nacimiento' => $n->codigo_nacimiento ?: 'Sin código. Se identifica con '.$n->codigo, 'Responsable' => trim($n->responsable.($n->parentesco ? ' ('.mb_strtolower($n->parentesco).')' : '')), 'Teléfono' => $n->telefono, 'También puede retirarlo' => $n->retiran, 'Dirección' => $n->direccion, 'Notas' => $n->notas] as $k => $v)@if($v)<div><dt>{{ $k }}</dt><dd>{{ $v }}</dd></div>@endif @endforeach</dl></x-iglesia.caja>
            @if($n->madre || $n->padre)
                <x-iglesia.caja t="Papás" icono="users" lista>@foreach([['Mamá', $n->madreMiembro, $n->madre], ['Papá', $n->padreMiembro, $n->padre]] as [$t, $m, $nom])@if($m)<a class="ig-fila" href="{{ $ve('igl_miembros') ? route('iglesia.miembros.show', $m) : '#' }}"><x-iglesia.avatar :m="$m" class="size-11 text-sm" /><span class="ig-t"><b>{{ $m->nombreCompleto() }}</b><small>{{ $t }} · {{ $m->estadoLegible() }}</small></span></a>@elseif($nom)<div class="ig-fila"><span class="ig-ic" style="--c:#6b7280"><x-icono name="user-round" /></span><span class="ig-t"><b>{{ $nom }}</b><small>{{ $t }}</small></span></div>@endif @endforeach</x-iglesia.caja>
            @endif
            <x-iglesia.caja t="Seguimiento" icono="history"><ol class="igl-linea">@forelse($n->seguimientos as $s)<li><span class="igl-punto"><x-icono name="message-square" class="size-4" /></span><div class="min-w-0"><b>{{ $s::TIPOS[$s->tipo] ?? '' }}</b> <time class="text-xs text-gray-500">{{ $f($s->fecha) }}</time><p class="whitespace-pre-line text-sm">{{ $s->detalle }}</p><small class="text-gray-500">{{ $s->autor?->name }}</small></div></li>@empty<li class="text-sm text-gray-500">Todavía no hay seguimiento.</li>@endforelse</ol></x-iglesia.caja>
        </div>
        <div>
            <x-iglesia.caja t="Anotar seguimiento" icono="pen-line"><form method="POST" action="{{ route('iglesia.ninos.seguimiento', $n) }}" class="space-y-4">@csrf<x-iglesia.f n="tipo" t="Tipo" :op="\App\Models\Iglesia\Seguimiento::TIPOS" /><x-iglesia.f n="fecha" t="Fecha" tipo="date" :v="now()" req max="{{ now()->toDateString() }}" /><x-iglesia.f n="detalle" t="Detalle" tipo="textarea" req placeholder="Ej: se visitó a la familia, la mamá pidió oración" /><x-ui.button type="submit" icon="save" class="w-full">Guardar</x-ui.button></form></x-iglesia.caja>
            @if($ultimas->isNotEmpty())<x-iglesia.caja t="Últimas clases" icono="clipboard-check">@foreach($ultimas as $a)<div class="flex justify-between border-b border-gray-100 py-2 text-sm last:border-0 dark:border-gray-700"><span>{{ $f($a->fecha) }}</span><b class="{{ $a->presente ? 'text-emerald-700 dark:text-emerald-300' : 'text-red-700 dark:text-red-300' }}">{{ $a->presente ? 'Vino' : 'Faltó' }}</b></div>@endforeach</x-iglesia.caja>@endif
            @if(Iglesia::esJefe())<form method="POST" action="{{ route('iglesia.ninos.destroy', $n) }}" data-pregunta="¿Borrar la ficha de {{ $n->nombreCompleto() }} con su asistencia y seguimiento?">@csrf @method('DELETE')<x-ui.button type="submit" variant="danger" icon="trash-2" class="w-full">Borrar ficha</x-ui.button></form>@endif
        </div>
    </div>
</x-iglesia.pagina>
