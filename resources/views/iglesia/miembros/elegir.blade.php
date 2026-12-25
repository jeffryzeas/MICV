<x-iglesia.pagina titulo="¿A quién va a registrar?" activo="igl-miembros" :volver="route('iglesia.miembros.index')" volver-a="Miembros">
    <div class="ig-opciones">
        @foreach($como as $k => [$t, $ic, $nota])
            <a href="{{ route('iglesia.miembros.create', array_filter(['como' => $k, 'campo' => request('campo')])) }}" class="ig-op"><x-icono :name="$ic" /><span><b>{{ $t }}</b><small>{{ $nota }}</small></span></a>
        @endforeach
        @if(\App\Support\Iglesia::puede('igl_ninos'))
            <a href="{{ route('iglesia.ninos.create') }}" class="ig-op"><x-icono name="baby" /><span><b>Niño o niña</b><small>Con sus papás, su clase y sus cuidados. Pasa a miembro cuando crezca.</small></span></a>
        @endif
        @if(\App\Support\Iglesia::puede('igl_campos'))
            <a href="{{ route('iglesia.campos.create') }}" class="ig-op"><x-icono name="map-pinned" /><span><b>Obrero de un campo</b><small>Se registra al crear el campo y queda como su pastor.</small></span></a>
        @endif
    </div>
</x-iglesia.pagina>
