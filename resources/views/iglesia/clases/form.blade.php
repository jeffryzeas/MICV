<x-iglesia.pagina :titulo="$c->exists ? 'Editar '.$c->nombre : 'Nueva clase'" activo="igl-clases" :volver="route('iglesia.clases.index')" volver-a="Clases">
    <form method="POST" action="{{ $c->exists ? route('iglesia.clases.update', $c) : route('iglesia.clases.store') }}" class="ig-form">@csrf @if($c->exists) @method('PUT') @endif
        <x-iglesia.seccion t="La clase" icono="school" nota="Con las edades, cada niño nuevo se acomoda en su clase.">
            <x-iglesia.f n="nombre" t="Nombre" :v="$c->nombre" req placeholder="Ej: Corderitos" /><x-iglesia.f n="horario" t="Horario" :v="$c->horario" placeholder="Ej: domingos 9 am" />
            <x-iglesia.f n="edad_desde" t="Desde (años)" tipo="number" min="0" max="17" inputmode="numeric" :v="$c->edad_desde" placeholder="Ej: 4" /><x-iglesia.f n="edad_hasta" t="Hasta (años)" tipo="number" min="0" max="17" inputmode="numeric" :v="$c->edad_hasta" placeholder="Ej: 6" />
            <div class="w2"><x-iglesia.campo-select :v="$c->campo_id" /></div>
        </x-iglesia.seccion>
        <x-iglesia.seccion t="Maestro" icono="user" nota="Si tiene usuario, entra desde su teléfono y ve solo a los niños de sus clases.">
            @if(\App\Support\Iglesia::puede('igl_miembros'))<x-iglesia.persona n="maestro_id" t="Maestro o maestra" :m="$c->maestro" />@endif
            <x-iglesia.f n="maestro_user_id" t="Su usuario" :v="$c->maestro_user_id" vacio="No entra al sistema" :op="$usuarios->pluck('name', 'id')->all()" />
        </x-iglesia.seccion>
        @if($c->exists)<x-interruptor name="activa" :marcado="$c->activa" texto="Clase activa" />@endif
        <div class="ig-pie"><x-ui.button :href="route('iglesia.clases.index')" variant="secondary">Cancelar</x-ui.button><x-ui.button type="submit" icon="save">Guardar clase</x-ui.button></div>
    </form>
</x-iglesia.pagina>
