@php
    use App\Support\Iglesia;
    $campos = Iglesia::campos();
    $q = request()->query();
@endphp
<x-iglesia.pagina titulo="Miembros" activo="igl-miembros">
    <x-slot name="acciones">
        <x-ui.button :href="route('iglesia.miembros.exportar', $q)" variant="secondary" icon="file-down" target="_blank">PDF</x-ui.button>
        <x-ui.button :href="route('iglesia.miembros.exportar', ['formato' => 'excel'] + $q)" variant="secondary" icon="file-spreadsheet">Excel</x-ui.button>
        <x-ui.button :href="route('iglesia.miembros.elegir')" icon="user-plus">Registrar</x-ui.button>
    </x-slot>

    @if($campos->isNotEmpty())
        {{-- Una membresía por iglesia: la madre y cada campo --}}
        <div class="ig-kpis">
            @foreach(collect(['' => ['Todas las iglesias', $porIglesia->sum()], '0' => [Iglesia::perfil()->nombreIglesia(), $porIglesia[0] ?? 0]])->union($campos->mapWithKeys(fn ($c) => [$c->id => [$c->nombre, $porIglesia[$c->id] ?? 0]])) as $id => [$t, $n])
                <a class="ig-kpi {{ (string) request('campo') === (string) $id ? 'fuerte' : '' }}" href="{{ route('iglesia.miembros.index', array_filter(['campo' => $id, 'estado' => request('estado')], fn ($x) => $x !== null && $x !== '')) }}"><span>{{ $t }}</span><b>{{ $n }}</b></a>
            @endforeach
        </div>
    @endif

    <nav class="igl-tabs" aria-label="Estado">
        <a href="{{ route('iglesia.miembros.index', request()->except(['estado', 'page'])) }}" @if(!request('estado')) aria-current="page" @endif>Todos <b>{{ $cuenta->sum() }}</b></a>
        @foreach(Iglesia::ESTADOS as $k => $t)
            @if(($cuenta[$k] ?? 0) || in_array($k, ['activo', 'pasivo', 'catecumeno', 'amigo']))<a href="{{ route('iglesia.miembros.index', ['estado' => $k] + request()->except(['estado', 'page'])) }}" @if(request('estado') === $k) aria-current="page" @endif>{{ $t === 'Activo' ? 'Activos' : $t.'s' }} <b>{{ $cuenta[$k] ?? 0 }}</b></a>@endif
        @endforeach
        <a href="{{ route('iglesia.miembros.movimientos') }}">Reconciliados y descarriados</a>
    </nav>

    <x-iglesia.filtros ej="Buscar por nombre, cédula, código o teléfono" :oculto="['estado', 'campo']" :limpiar="route('iglesia.miembros.index', array_filter(request()->only(['estado', 'campo'])))">
        <x-iglesia.f n="sexo" t="Sexo" :v="request('sexo')" vacio="Todos" :op="['M' => 'Hombres', 'F' => 'Mujeres']" />
        <x-iglesia.f n="edad" t="Edad" :v="request('edad')" vacio="Todas" :op="['joven' => 'Hasta 29 años', 'adulto' => '30 a 59 años', 'mayor' => '60 años o más']" />
        <x-iglesia.f n="civil" t="Estado civil" :v="request('civil')" vacio="Todos" :op="array_combine(Iglesia::ESTADO_CIVIL, Iglesia::ESTADO_CIVIL)" />
        <x-iglesia.f n="bautizado" t="Bautismo en agua" :v="request('bautizado')" vacio="Todos" :op="['si' => 'Bautizados', 'no' => 'Sin bautizar']" />
        <x-iglesia.f n="espiritu" t="Espíritu Santo" :v="request('espiritu')" vacio="Todos" :op="['si' => 'Recibido', 'no' => 'Todavía no']" />
        @if($cargos->isNotEmpty())<x-iglesia.f n="cargo" t="Cargo" :v="request('cargo')" vacio="Todos" :op="$cargos->mapWithKeys(fn ($c) => [$c => $c])->all()" />@endif
        <x-iglesia.f n="orden" t="Ordenar por" :v="request('orden')" vacio="Nombre" :op="['reciente' => 'Últimos registrados', 'edad' => 'Edad']" />
    </x-iglesia.filtros>

    @if($miembros->isEmpty())
        <section class="ig-caja">@if(request()->hasAny(['q', 'estado', 'campo', 'bautizado', 'espiritu', 'sexo', 'edad', 'civil', 'cargo']))<x-iglesia.vacio icono="search-x" t="Nadie cumple con esos filtros" />@else<x-iglesia.vacio icono="users-round" t="Todavía no hay miembros" nota="Registre a la primera persona de la congregación." :enlace="route('iglesia.miembros.elegir')" boton="Registrar" />@endif</section>
    @else
        <p class="text-sm text-gray-500">{{ $miembros->total() }} {{ $miembros->total() === 1 ? 'persona' : 'personas' }}</p>
        <div class="ig-gente">
            @foreach($miembros as $m)
                <a href="{{ route('iglesia.miembros.show', $m) }}" class="ig-persona">
                    <x-iglesia.avatar :m="$m" />
                    <span class="min-w-0 flex-1">
                        <b>{{ $m->nombreCompleto() }}</b>
                        <small>{{ Iglesia::nombreDe($m) }}</small>
                        <small>{{ $m->codigo }}{{ $m->edad() !== null ? ' · '.$m->edad().' años' : '' }}{{ $m->telefono ? ' · '.$m->telefono : '' }}</small>
                        <span class="ig-chips"><x-iglesia.estado :e="$m->estado" />@if($c = $m->cargosVigentes())<span class="igl-estado">{{ $c }}</span>@endif @if($m->bautizado_en)<x-icono name="droplets" class="size-4 text-sky-600" title="Bautizado en agua" />@endif @if($m->espiritu_santo)<x-icono name="flame" class="size-4 text-orange-600" title="Bautismo del Espíritu Santo" />@endif</span>
                    </span>
                </a>
            @endforeach
        </div>
        {{ $miembros->links() }}
    @endif
</x-iglesia.pagina>
