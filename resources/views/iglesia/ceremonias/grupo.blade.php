<x-iglesia.pagina titulo="Bautizar a varios" activo="igl-ceremonias" :volver="route('iglesia.ceremonias.index', ['tipo' => 'bautismo'])" nota="Cada persona queda con su propio registro y su historial al día.">
    <form method="POST" action="{{ route('iglesia.ceremonias.grupo.guardar') }}" class="ig-form">@csrf
        <x-iglesia.seccion t="El bautismo" icono="droplets"><x-iglesia.f n="fecha" t="Fecha" tipo="date" :v="now()" req /><x-iglesia.f n="ministro" t="Ministro que oficia" :v="$p->pastor_nombre" placeholder="Ej: Rev. Carlos Méndez" /><x-iglesia.f n="lugar" t="Lugar" placeholder="Ej: Río Estelí" /><x-iglesia.f n="libro" t="Libro (opcional)" placeholder="Ej: 2" /></x-iglesia.seccion>
        <section class="ig-caja"><header><h3><x-icono name="users-round" />Quiénes se bautizan</h3><p>Aparecen los que todavía no tienen bautismo registrado.</p></header>
            @error('quien')<p class="ig-cuerpo text-sm font-semibold text-red-700 dark:text-red-300">{{ $message }}</p>@enderror
            @forelse($personas as $m)<label class="ig-marca"><input type="checkbox" name="quien[]" value="{{ $m->id }}" @checked(in_array($m->id, array_map('intval', old('quien', []))))><x-iglesia.avatar :m="$m" class="size-11 text-xs" /><span class="ig-t"><b>{{ $m->nombreCompleto() }}</b><small>{{ $m->estadoLegible() }} · {{ \App\Support\Iglesia::nombreDe($m) }}</small></span><span class="ok"><x-icono name="check" /></span></label>@empty<x-iglesia.vacio icono="droplets" t="Todos ya están bautizados" />@endforelse</section>
        <div class="ig-pie"><x-ui.button :href="route('iglesia.ceremonias.index')" variant="secondary">Cancelar</x-ui.button><x-ui.button type="submit" icon="save">Registrar bautismos</x-ui.button></div>
    </form>
</x-iglesia.pagina>
