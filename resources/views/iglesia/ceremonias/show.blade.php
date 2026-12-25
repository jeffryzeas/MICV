@php
    use App\Support\Iglesia;
    [$nom, $ic] = $c::TIPOS[$c->tipo];
    $f = fn ($x) => $x?->format('d/m/Y');
    $cert = $c->documentos->whereNull('anulado_en')->first();
    $col = ['bautismo' => '#1f6fa8', 'presentacion' => '#8a6512', 'matrimonio' => '#9b3b6a'][$c->tipo];
    $personas = array_filter([[$c->miembro, false], [$c->miembro2, false], [$c->nino, true]], fn ($x) => $x[0]);
@endphp
<x-iglesia.pagina :titulo="$nom.' '.$c->numero" activo="igl-ceremonias" :volver="route('iglesia.ceremonias.index', ['tipo' => $c->tipo])">
    <x-slot name="acciones"><x-ui.button :href="route('iglesia.ceremonias.edit', $c)" variant="secondary" icon="pencil">Editar</x-ui.button>@if(Iglesia::puede('igl_documentos') && !$c->fecha->isFuture())<x-ui.button :href="$cert ? route('iglesia.documentos.show', $cert) : route('iglesia.documentos.create', ['tipo' => 'cert_'.$c->tipo, 'ceremonia_id' => $c->id])" icon="award">{{ $cert ? 'Ver certificado' : 'Hacer certificado' }}</x-ui.button>@endif</x-slot>
    <section class="ig-ficha"><span class="ig-ic !size-16 !rounded-2xl" style="--c:{{ $col }}"><x-icono :name="$ic" class="!size-8" /></span><div class="ig-n"><h2>{{ $c->titular() }}</h2><p>{{ ucfirst($c->fecha->locale('es')->translatedFormat('l j \d\e F \d\e Y')) }}{{ $c->lugar ? ' · '.$c->lugar : '' }}</p><div class="ig-chips"><span class="igl-estado {{ $c->fecha->isFuture() ? 'igl-e-catecumeno' : 'igl-e-activo' }}">{{ $c->fecha->isFuture() ? 'Programado' : 'Realizado' }}</span><span class="igl-estado">{{ Iglesia::nombreDe($c) }}</span></div></div></section>
    <div class="ig-cols">
        <div><x-iglesia.caja t="Registro" icono="book-open"><dl class="igl-datos">@foreach(['Número' => $c->numero, ($c->tipo === 'matrimonio' ? 'Documento del esposo' : 'Documento') => $c->documento, 'Documento de la esposa' => $c->documento2, 'Nacimiento' => $f($c->nacimiento), 'Mamá' => $c->madre, 'Papá' => $c->padre, 'Ministro' => $c->ministro, ($c->tipo === 'presentacion' ? 'Padrinos o testigos' : 'Testigos') => implode(', ', $c->testigos ?? []), 'Matrimonio civil' => $c->acta_civil, 'Libro y folio' => trim(($c->libro ? 'Libro '.$c->libro : '').($c->folio ? ' folio '.$c->folio : '')), 'Notas' => $c->notas] as $k => $v)@if($v)<div><dt>{{ $k }}</dt><dd>{{ $v }}</dd></div>@endif @endforeach</dl></x-iglesia.caja></div>
        <div>
            @if($personas)<x-iglesia.caja t="En el sistema" icono="users" lista>@foreach($personas as [$x, $nino])<a class="ig-fila" href="{{ $nino ? (Iglesia::puede('igl_ninos') ? route('iglesia.ninos.show', $x) : '#') : (Iglesia::puede('igl_miembros') && !$x->trashed() ? route('iglesia.miembros.show', $x) : '#') }}"><x-iglesia.avatar :m="$x" :nino="$nino" class="size-12 text-sm" /><span class="ig-t"><b>{{ $x->nombreCompleto() }}</b><small>{{ $x->codigo }}</small></span></a>@endforeach</x-iglesia.caja>@endif
            @if($c->documentos->isNotEmpty())<x-iglesia.caja t="Certificados" icono="award" lista>@foreach($c->documentos as $d)<a class="ig-fila" href="{{ Iglesia::puede('igl_documentos') ? route('iglesia.documentos.show', $d) : '#' }}"><span class="ig-t"><b>{{ $d->numero }}</b><small>{{ $f($d->fecha) }}{{ $d->anulado_en ? ' · Anulado' : '' }}</small></span></a>@endforeach</x-iglesia.caja>@endif
            @if(Iglesia::esJefe())<form method="POST" action="{{ route('iglesia.ceremonias.destroy', $c) }}" data-pregunta="¿Borrar el registro {{ $c->numero }}?">@csrf @method('DELETE')<x-ui.button type="submit" variant="danger" icon="trash-2" class="w-full">Borrar registro</x-ui.button></form>@endif
        </div>
    </div>
</x-iglesia.pagina>
