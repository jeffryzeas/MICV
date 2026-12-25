@props(['req' => true])
@php($m = new \App\Models\Iglesia\Miembro(['pais' => 'NI', 'telefono_codigo' => '+505']))
<x-iglesia.seccion t="El obrero" icono="user-check" nota="Es el pastor de este campo. Queda registrado en la membresía del campo; no hace falta buscarlo antes.">
    @unless($req)<p class="w2 text-sm text-gray-500">Si todavía no hay obrero, deje esta parte vacía y regístrelo después.</p>@endunless
    <x-iglesia.documento :m="$m" existente />
    <div class="w2 ig-campos" data-si-nuevo><x-iglesia.nombre :m="$m" :req="$req" /><x-iglesia.sexo :req="$req" />
        <x-iglesia.f n="obrero_telefono" t="Teléfono" tipo="tel" placeholder="Ej: 8888 1234" /><x-iglesia.f n="estado_civil" t="Estado civil" vacio="Elija" :op="array_combine(\App\Support\Iglesia::ESTADO_CIVIL, \App\Support\Iglesia::ESTADO_CIVIL)" />
        <x-iglesia.f n="obrero_direccion" t="Dirección" class="w2" placeholder="Ej: comunidad El Rosario, contiguo a la escuela" />
        <div class="w2"><x-iglesia.foto :m="$m" /></div></div>
</x-iglesia.seccion>
