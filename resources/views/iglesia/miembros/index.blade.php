<x-iglesia.pagina titulo="Miembros" activo="igl-miembros">
    <x-slot name="acciones">
        <x-ui.button :href="route('iglesia.miembros.exportar', request()->query())" variant="secondary" icon="file-down" target="_blank">Lista PDF</x-ui.button>
        <x-ui.button :href="route('iglesia.miembros.exportar', ['formato' => 'excel'] + request()->query())" variant="secondary" icon="file-spreadsheet">Excel</x-ui.button>
        <x-ui.button :href="route('iglesia.miembros.create')" icon="user-plus">Registrar miembro</x-ui.button>
    </x-slot>
    <nav class="igl-tabs" aria-label="Estado">
        <a href="{{ route('iglesia.miembros.index', request()->except(['estado', 'page'])) }}" @if(!request('estado')) aria-current="page" @endif>Todos <b>{{ $cuenta->sum() }}</b></a>
        @foreach(\App\Support\Iglesia::ESTADOS as $k => $t)@if(($cuenta[$k] ?? 0) || in_array($k, ['activo', 'pasivo', 'catecumeno']))<a href="{{ route('iglesia.miembros.index', ['estado' => $k] + request()->except(['estado', 'page'])) }}" @if(request('estado') === $k) aria-current="page" @endif>{{ $t }} <b>{{ $cuenta[$k] ?? 0 }}</b></a>@endif @endforeach
    </nav>
    <form method="GET" class="panel grid items-end gap-4 sm:grid-cols-2 lg:grid-cols-5">
        @if(request('estado'))<input type="hidden" name="estado" value="{{ request('estado') }}">@endif
        <x-iglesia.f n="q" t="Buscar" :v="request('q')" tipo="search" placeholder="Nombre, cédula o código" />
        <x-iglesia.campo-select filtro />
        <x-iglesia.f n="bautizado" t="Bautismo en agua" :v="request('bautizado')" vacio="Todos" :op="['si' => 'Bautizados', 'no' => 'Sin bautizar']" />
        <x-iglesia.f n="espiritu" t="Bautismo del Espíritu Santo" :v="request('espiritu')" vacio="Todos" :op="['si' => 'Recibido', 'no' => 'Todavía no']" />
        <x-ui.button type="submit" icon="search">Buscar</x-ui.button>
    </form>
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
        @forelse($miembros as $m)
            <a href="{{ route('iglesia.miembros.show', $m) }}" class="panel flex items-center gap-4 !p-4 transition hover:shadow-md">
                <x-iglesia.avatar :m="$m" class="size-14 text-lg" />
                <span class="min-w-0 flex-1"><b class="block truncate text-azul-950">{{ $m->nombreCompleto() }}</b><span class="block truncate text-xs text-gray-500">{{ $m->codigo }}{{ $m->campo ? ' · '.$m->campo->nombre : '' }}{{ $m->edad() !== null ? ' · '.$m->edad().' años' : '' }}</span>
                    <span class="mt-1.5 flex flex-wrap items-center gap-1.5"><x-iglesia.estado :e="$m->estado" />@if($c = $m->cargosVigentes())<span class="igl-estado">{{ $c }}</span>@endif @if($m->bautizado_en)<x-icono name="droplets" class="size-4 text-sky-600" title="Bautizado" />@endif @if($m->espiritu_santo)<x-icono name="flame" class="size-4 text-orange-600" title="Bautismo del Espíritu Santo" />@endif</span></span>
            </a>
        @empty<p class="panel col-span-full py-12 text-center text-sm text-gray-500">{{ request()->hasAny(['q', 'estado', 'campo', 'bautizado', 'espiritu']) ? 'Nadie cumple con esos filtros.' : 'Todavía no hay miembros. Registre al primero.' }}</p>@endforelse
    </div>
    {{ $miembros->links() }}
</x-iglesia.pagina>
