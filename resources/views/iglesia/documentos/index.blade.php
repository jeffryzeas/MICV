@php
    $T = \App\Services\Iglesia\Emisor::TIPOS;
    $E = ['valido' => ['activo', 'Válido'], 'vencido' => ['pasivo', 'Vencido'], 'anulado' => ['fallecido', 'Anulado']];
@endphp
<x-iglesia.pagina titulo="Cartas y certificados" activo="igl-documentos" nota="Cada documento lleva un código QR para comprobar en línea que es auténtico.">
    @foreach(['Certificados' => true, 'Cartas' => false] as $t => $cert)
        <section><h3 class="mb-3 text-base font-bold">{{ $t }}</h3><div class="ig-acciones" style="grid-template-columns:repeat(auto-fit,minmax(min(14rem,100%),1fr))">@foreach($T as $k => $x)@if($x[3] === $cert)<a href="{{ route('iglesia.documentos.create', ['tipo' => $k]) }}" class="ig-accion"><span class="ig-ic" @if($cert) style="--c:#8a6512" @endif><x-icono :name="$x[1]" /></span>{{ str_replace(['Certificado de ', 'Carta de '], '', $x[0]) === $x[0] ? $x[0] : ucfirst(str_replace(['Certificado de ', 'Carta de '], '', $x[0])) }}</a>@endif @endforeach</div></section>
    @endforeach
    <h3 class="text-base font-bold">Documentos emitidos</h3>
    <x-iglesia.filtros ej="Buscar por nombre, número o código"><x-iglesia.f n="tipo" t="Tipo" :v="request('tipo')" vacio="Todos" :op="array_map(fn ($x) => $x[0], $T)" /><x-iglesia.campo-select filtro /></x-iglesia.filtros>
    <section class="ig-caja">@forelse($docs as $d)@php([$cl, $es] = $E[$d->situacion()])<a class="ig-fila" href="{{ route('iglesia.documentos.show', $d) }}"><span class="ig-ic" @if($T[$d->tipo][3]) style="--c:#8a6512" @endif><x-icono :name="$T[$d->tipo][1]" /></span><span class="ig-t"><b>{{ $d->titular }}</b><small>{{ $T[$d->tipo][0] }}</small><small>{{ $d->numero }}{{ $d->campo ? ' · '.$d->campo->nombre : '' }}</small></span><span class="ig-d"><b>{{ $d->fecha->format('d/m/Y') }}</b><span class="igl-estado igl-e-{{ $cl }}">{{ $es }}</span></span></a>@empty<x-iglesia.vacio icono="award" t="Todavía no se han emitido documentos" />@endforelse</section>
    {{ $docs->links() }}
</x-iglesia.pagina>
