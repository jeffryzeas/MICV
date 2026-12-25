@php($q = request()->query())
<x-iglesia.pagina titulo="Niños" activo="igl-ninos">
    <x-slot name="acciones">
        <x-ui.button :href="route('iglesia.ninos.exportar', $q)" variant="secondary" icon="file-down" target="_blank">Lista PDF</x-ui.button>
        <x-ui.button :href="route('iglesia.ninos.exportar', ['formato' => 'excel'] + $q)" variant="secondary" icon="file-spreadsheet">Excel</x-ui.button>
        <x-ui.button :href="route('iglesia.ninos.create', array_filter(['clase' => request('clase')]))" icon="plus">Registrar niño</x-ui.button>
    </x-slot>
    <nav class="igl-tabs" aria-label="Clase">
        <a href="{{ route('iglesia.ninos.index', request()->except(['clase', 'page'])) }}" @if(!request()->filled('clase')) aria-current="page" @endif>Todos <b>{{ $total }}</b></a>
        @foreach($clases as $c)<a href="{{ route('iglesia.ninos.index', ['clase' => $c->id] + request()->except(['clase', 'page'])) }}" @if((string) request('clase') === (string) $c->id) aria-current="page" @endif>{{ $c->nombre }} <b>{{ $c->ninos_count }}</b></a>@endforeach
        @if(!\App\Support\Iglesia::soloSusClases() && $total > $clases->sum('ninos_count'))<a href="{{ route('iglesia.ninos.index', ['clase' => 0] + request()->except(['clase', 'page'])) }}" @if(request('clase') === '0') aria-current="page" @endif>Sin clase <b>{{ $total - $clases->sum('ninos_count') }}</b></a>@endif
    </nav>
    <x-iglesia.filtros ej="Buscar por nombre del niño, de la mamá o código" :oculto="['clase']">
        <x-iglesia.f n="edad" t="Edad" :v="request('edad')" vacio="Todas" :op="['0-3' => '0 a 3 años', '4-6' => '4 a 6 años', '7-9' => '7 a 9 años', '10-12' => '10 a 12 años', '13-17' => '13 a 17 años']" />
        <x-iglesia.f n="sexo" t="Niños o niñas" :v="request('sexo')" vacio="Todos" :op="['M' => 'Niños', 'F' => 'Niñas']" />
        <x-iglesia.f n="presentado" t="Presentado al Señor" :v="request('presentado')" vacio="Todos" :op="['si' => 'Sí', 'no' => 'Todavía no']" />
        <x-iglesia.campo-select filtro />
        <x-iglesia.f n="ver" t="Mostrar" :v="request('ver')" vacio="Los que asisten" :op="['inactivos' => 'Ya no asisten']" />
    </x-iglesia.filtros>
    @if($ninos->isEmpty())
        <section class="ig-caja"><x-iglesia.vacio icono="baby" :t="count(array_filter($q)) ? 'Ningún niño cumple con esos filtros' : 'Todavía no hay niños'" :nota="count(array_filter($q)) ? null : 'Registre al primero con los datos de sus papás.'" /></section>
    @else
        <div class="ig-gente">@foreach($ninos as $n)
            <a href="{{ route('iglesia.ninos.show', $n) }}" class="ig-persona"><x-iglesia.avatar :m="$n" nino /><span class="min-w-0 flex-1"><b>{{ $n->nombreCompleto() }}</b><small>{{ $n->edad() !== null ? $n->edad().' años · ' : '' }}{{ $n->clase?->nombre ?? 'Sin clase' }}</small><small>{{ \App\Support\Iglesia::nombreDe($n) }} · {{ $n->codigo }}</small>@if($n->responsable)<small>{{ $n->responsable }}{{ $n->telefono ? ' · '.$n->telefono : '' }}</small>@endif @if($n->salud)<span class="ig-chips"><span class="igl-estado !bg-red-100 !text-red-800">Cuidado de salud</span></span>@endif</span></a>
        @endforeach</div>
        {{ $ninos->links() }}
    @endif
</x-iglesia.pagina>
