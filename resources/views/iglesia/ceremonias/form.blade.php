@php([$nom] = \App\Models\Iglesia\Ceremonia::TIPOS[$c->tipo])
<x-iglesia.pagina :titulo="($c->exists ? 'Editar · ' : 'Registrar · ').$nom" activo="igl-ceremonias" :nota="$c->numero">
    <x-slot name="acciones"><x-ui.button :href="route('iglesia.ceremonias.index', ['tipo' => $c->tipo])" variant="secondary" icon="arrow-left">Volver</x-ui.button></x-slot>
    <form method="POST" action="{{ $c->exists ? route('iglesia.ceremonias.update', $c) : route('iglesia.ceremonias.store') }}" class="space-y-5">@csrf @if($c->exists) @method('PUT') @else<input type="hidden" name="tipo" value="{{ $c->tipo }}">@endif
        <x-ui.panel title="Quién" icon="user"><div class="grid gap-4 sm:grid-cols-2">
            @if($c->tipo === 'matrimonio')
                <x-iglesia.persona n="miembro_id" t="Esposo" libre="nombre" :m="$c->miembro" :valor-libre="$c->nombre" req /><x-iglesia.f n="documento" t="Documento del esposo" :v="$c->documento" />
                <x-iglesia.persona n="miembro2_id" t="Esposa" libre="nombre2" :m="$c->miembro2" :valor-libre="$c->nombre2" req /><x-iglesia.f n="documento2" t="Documento de la esposa" :v="$c->documento2" />
                <x-iglesia.f n="acta_civil" t="Matrimonio civil" :v="$c->acta_civil" class="sm:col-span-2" placeholder="Ej: acta 123, tomo 4, Registro Civil de Estelí, 10/05/2026" nota="El certificado de la iglesia es religioso: no reemplaza al acta del registro civil." />
            @elseif($c->tipo === 'bautismo')
                <x-iglesia.persona n="miembro_id" t="Bautizado" libre="nombre" :m="$c->miembro" :valor-libre="$c->nombre" req nota="Si es miembro, el bautismo se anota en su historial y deja de ser catecúmeno." /><x-iglesia.f n="documento" t="Documento" :v="$c->documento" /><x-iglesia.f n="nacimiento" t="Fecha de nacimiento" tipo="date" :v="$c->nacimiento" />
            @else
                <input type="hidden" name="nino_id" value="{{ old('nino_id', $c->nino_id) }}"><x-iglesia.f n="nombre" t="Nombre completo del niño" :v="$c->nombre" req /><x-iglesia.f n="documento" t="Código del certificado de nacimiento" :v="$c->documento" /><x-iglesia.f n="nacimiento" t="Fecha de nacimiento" tipo="date" :v="$c->nacimiento" /><span class="hidden sm:block"></span><x-iglesia.f n="padre" t="Padre" :v="$c->padre" /><x-iglesia.f n="madre" t="Madre" :v="$c->madre" />
            @endif</div></x-ui.panel>
        <x-ui.panel title="Ceremonia" icon="calendar"><div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3"><x-iglesia.f n="fecha" t="Fecha" tipo="date" :v="$c->fecha" req nota="Con fecha futura queda programado." /><x-iglesia.f n="lugar" t="Lugar" :v="$c->lugar" :placeholder="$c->tipo === 'bautismo' ? 'Ej: río Estelí' : 'Ej: templo central'" /><x-iglesia.f n="ministro" t="Ministro" :v="$c->ministro" /><x-iglesia.f n="libro" t="Libro" :v="$c->libro" /><x-iglesia.f n="folio" t="Folio" :v="$c->folio" /><x-iglesia.campo-select :v="$c->campo_id" />
            @for($i = 0; $i < 2; $i++)<x-iglesia.f :n="'testigos['.$i.']'" :t="($c->tipo === 'presentacion' ? 'Padrino o testigo ' : 'Testigo ').($i + 1)" :v="$c->testigos[$i] ?? null" />@endfor<x-iglesia.f n="notas" t="Notas" tipo="textarea" :v="$c->notas" class="sm:col-span-2 lg:col-span-3" /></div></x-ui.panel>
        <div class="flex justify-end"><x-ui.button type="submit" icon="save">Guardar</x-ui.button></div></form>
</x-iglesia.pagina>
