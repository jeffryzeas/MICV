<x-iglesia.pagina :titulo="($c->obrero ? 'Cambiar obrero de ' : 'Registrar obrero de ').$c->nombre" activo="igl-campos" :volver="route('iglesia.campos.show', $c)">
    @if($c->obrero)<p class="ig-dicho"><x-icono name="user-check" /><span>Ahora es {{ $c->obrero->nombreCompleto() }}. Al guardar, su cargo termina y queda en su historial.</span></p>@endif
    <form method="POST" enctype="multipart/form-data" action="{{ route('iglesia.campos.obrero.guardar', $c) }}" class="ig-form">@csrf
        <x-iglesia.obrero />
        <div class="ig-pie"><x-ui.button :href="route('iglesia.campos.show', $c)" variant="secondary">Cancelar</x-ui.button><x-ui.button type="submit" icon="save">Guardar obrero</x-ui.button></div>
    </form>
</x-iglesia.pagina>
