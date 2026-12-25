@php
    use App\Support\Iglesia;
    $T = \App\Models\Iglesia\Ceremonia::TIPOS;
    $tipo = request('tipo');
@endphp
<x-iglesia.pagina titulo="Bautismos y ceremonias" activo="igl-ceremonias">
    <div class="ig-acciones">
        @foreach($T as $k => [$t, $ic])<a class="ig-accion" href="{{ route('iglesia.ceremonias.create', ['tipo' => $k]) }}"><span class="ig-ic" style="--c:{{ ['bautismo' => '#1f6fa8', 'presentacion' => '#8a6512', 'matrimonio' => '#9b3b6a'][$k] }}"><x-icono :name="$ic" /></span>Registrar {{ mb_strtolower($t) }}</a>@endforeach
        <a class="ig-accion" href="{{ route('iglesia.ceremonias.grupo') }}"><span class="ig-ic" style="--c:#1f6fa8"><x-icono name="users-round" /></span>Bautizar a varios el mismo día</a>
    </div>
    <nav class="igl-tabs"><a href="{{ route('iglesia.ceremonias.index', request()->except(['tipo', 'page'])) }}" @if(!$tipo) aria-current="page" @endif>Todos <b>{{ $cuenta->sum() }}</b></a>@foreach(['bautismo' => 'Bautismos', 'presentacion' => 'Presentaciones de niños', 'matrimonio' => 'Matrimonios'] as $k => $t)<a href="{{ route('iglesia.ceremonias.index', ['tipo' => $k] + request()->except(['tipo', 'page'])) }}" @if($tipo === $k) aria-current="page" @endif>{{ $t }} <b>{{ $cuenta[$k] ?? 0 }}</b></a>@endforeach</nav>
    <x-iglesia.filtros ej="Buscar por nombre o número de registro" :oculto="['tipo']"><x-iglesia.f n="anio" t="Año" :v="request('anio')" vacio="Todos" :op="$anios->mapWithKeys(fn ($a) => [$a => $a])->all()" /><x-iglesia.campo-select filtro /></x-iglesia.filtros>
    <section class="ig-caja">
        @forelse($lista as $c)
            @php($v = $c->documentos->whereNull('anulado_en')->first())
            <a class="ig-fila" href="{{ route('iglesia.ceremonias.show', $c) }}"><span class="ig-ic" style="--c:{{ ['bautismo' => '#1f6fa8', 'presentacion' => '#8a6512', 'matrimonio' => '#9b3b6a'][$c->tipo] }}"><x-icono :name="$T[$c->tipo][1]" /></span>
                <span class="ig-t"><b>{{ $c->titular() }}</b><small>{{ $T[$c->tipo][0] }}{{ $c->lugar ? ' · '.$c->lugar : '' }}</small><small>{{ $c->numero }} · {{ Iglesia::nombreDe($c) }}</small></span>
                <span class="ig-d"><b>{{ $c->fecha->format('d/m/Y') }}</b>{{ $c->fecha->isFuture() ? 'Programado' : ($v ? 'Con certificado' : 'Sin certificado') }}</span></a>
        @empty<x-iglesia.vacio icono="droplets" t="Todavía no hay registros" nota="Es el libro de la iglesia: cada registro lleva su número, y de él sale el certificado." />@endforelse
    </section>
    {{ $lista->links() }}
</x-iglesia.pagina>
