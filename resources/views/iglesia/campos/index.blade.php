<x-iglesia.pagina titulo="Campos" activo="igl-campos" nota="Iglesias que se administran bajo la iglesia madre, cada una con su obrero y su membresía.">
    <x-slot name="acciones"><x-ui.button :href="route('iglesia.campos.create')" icon="plus">Nuevo campo</x-ui.button></x-slot>
    <div class="ig-gente">
        @forelse($campos as $c)
            <a href="{{ route('iglesia.campos.show', $c) }}" class="ig-caja block {{ $c->activo ? '' : 'opacity-60' }}">
                <span class="ig-fila"><span class="ig-ic"><x-icono name="map-pinned" /></span><span class="ig-t"><b>{{ $c->nombre }}{{ $c->activo ? '' : ' (inactivo)' }}</b><small>{{ $c->lugar() ?: 'Sin dirección' }}</small></span></span>
                <span class="ig-fila">@if($c->obrero)<x-iglesia.avatar :m="$c->obrero" class="size-11 text-xs" /><span class="ig-t"><b>{{ $c->obrero->nombreCompleto() }}</b><small>{{ $c->obrero->g('Obrero', 'Obrera') }}{{ $c->obrero->telefono ? ' · '.$c->obrero->telefono : '' }}</small></span>@else<span class="ig-t"><small>Sin obrero todavía</small></span>@endif</span>
                <span class="grid grid-cols-3 gap-2 p-4 text-center">@foreach([['Activos', $c->activos], ['Directivas', $c->directivas_count], ['Usuarios', $c->usuarios->count()]] as [$t, $n])<span><b class="block text-lg">{{ $n }}</b><small class="text-gray-500">{{ $t }}</small></span>@endforeach</span>
            </a>
        @empty<section class="ig-caja col-span-full"><x-iglesia.vacio icono="map-pinned" t="Todavía no hay campos" nota="Al crear uno se registra también a su obrero." :enlace="route('iglesia.campos.create')" boton="Crear el primero" /></section>@endforelse
    </div>
</x-iglesia.pagina>
