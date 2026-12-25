<x-iglesia.pagina titulo="Asignar cargo" activo="igl-directivas" :volver="route('iglesia.directivas.index')" volver-a="Directivas y cargos">
    <form method="POST" action="{{ route('iglesia.cargos.store') }}" class="ig-form">@csrf
        <x-iglesia.seccion t="El cargo" icono="user-check" nota="Queda en el historial del miembro con sus fechas.">
            <div class="w2"><x-iglesia.persona n="miembro_id" t="Miembro" req /></div>
            <x-iglesia.f n="cargo" t="Cargo" req list="igl-cargos" autocomplete="off" placeholder="Ej: Diácono" /><datalist id="igl-cargos">@foreach(\App\Support\Iglesia::CARGOS as $c)<option value="{{ $c }}">@endforeach</datalist>
            <x-iglesia.f n="desde" t="Desde" tipo="date" :v="now()" max="{{ now()->toDateString() }}" />
            <div class="w2"><x-iglesia.campo-select t="Sirve en" /></div>
        </x-iglesia.seccion>
        <div class="ig-pie"><x-ui.button :href="route('iglesia.directivas.index')" variant="secondary">Cancelar</x-ui.button><x-ui.button type="submit" icon="save">Asignar cargo</x-ui.button></div>
    </form>
</x-iglesia.pagina>
