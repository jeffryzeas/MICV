@php
    [$nom, $ic] = \App\Models\Iglesia\Ceremonia::TIPOS[$c->tipo];
    $t2 = $c->tipo;
    $testigo = $t2 === 'presentacion' ? 'Padrino o testigo' : 'Testigo';
@endphp
<x-iglesia.pagina :titulo="($c->exists ? 'Editar ' : 'Registrar ').mb_strtolower($nom)" activo="igl-ceremonias" :nota="$c->numero" :volver="$c->exists ? route('iglesia.ceremonias.show', $c) : route('iglesia.ceremonias.index', ['tipo' => $t2])">
    <form method="POST" action="{{ $c->exists ? route('iglesia.ceremonias.update', $c) : route('iglesia.ceremonias.store') }}" class="ig-form">@csrf @if($c->exists) @method('PUT') @else<input type="hidden" name="tipo" value="{{ $t2 }}">@endif
        @if($t2 === 'matrimonio')
            <x-iglesia.seccion t="Los esposos" icono="gem" nota="Si son miembros, sus fichas quedan enlazadas y pasan a «Casado».">
                <x-iglesia.persona n="miembro_id" t="Esposo" libre="nombre" :m="$c->miembro" :valor-libre="$c->nombre" req ej="Ej: Pedro Ruiz" data-doc="documento" /><x-iglesia.f n="documento" t="Documento del esposo" :v="$c->documento" placeholder="Ej: 161-010190-0001A" />
                <x-iglesia.persona n="miembro2_id" t="Esposa" libre="nombre2" :m="$c->miembro2" :valor-libre="$c->nombre2" req ej="Ej: Ana Torres" data-doc="documento2" /><x-iglesia.f n="documento2" t="Documento de la esposa" :v="$c->documento2" placeholder="Ej: 161-020292-0002B" />
                <x-iglesia.f n="acta_civil" t="Matrimonio civil" :v="$c->acta_civil" class="w2" placeholder="Ej: acta 123, tomo 4, Registro Civil de Estelí, 10/05/2026" nota="El certificado de la iglesia es religioso: no reemplaza al acta del registro civil." />
            </x-iglesia.seccion>
        @elseif($t2 === 'bautismo')
            <x-iglesia.seccion t="Quién se bautiza" icono="droplets" nota="Si está registrado, el bautismo queda en su historial y pasa a miembro activo.">
                <div class="w2"><x-iglesia.persona n="miembro_id" t="Persona" libre="nombre" :m="$c->miembro" :valor-libre="$c->nombre" req ej="Ej: María López" data-doc="documento" /></div>
                <x-iglesia.f n="documento" t="Documento" :v="$c->documento" placeholder="Se llena solo si está registrado" /><x-iglesia.f n="nacimiento" t="Fecha de nacimiento" tipo="date" :v="$c->nacimiento" />
            </x-iglesia.seccion>
        @else
            <x-iglesia.seccion t="El niño" icono="baby" nota="Búsquelo entre los niños registrados y se llena todo. Si no está, escriba sus datos.">
                <div class="w2"><x-iglesia.persona n="nino_id" t="Nombre completo" libre="nombre" :m="$c->nino" :valor-libre="$c->nombre" req nino ej="Ej: Mateo José Rivas Soto" /></div>
                <x-iglesia.f n="documento" t="Código del certificado de nacimiento" :v="$c->documento" placeholder="Ej: 161-230826-0012A" /><x-iglesia.f n="nacimiento" t="Fecha de nacimiento" tipo="date" :v="$c->nacimiento" />
                <x-iglesia.f n="madre" t="Mamá" :v="$c->madre" placeholder="Ej: Ana Soto" /><x-iglesia.f n="padre" t="Papá" :v="$c->padre" placeholder="Ej: Luis Rivas" />
            </x-iglesia.seccion>
        @endif
        <x-iglesia.seccion t="La ceremonia" icono="calendar" nota="Con una fecha futura queda programada en el panel.">
            <x-iglesia.f n="fecha" t="Fecha" tipo="date" :v="$c->fecha" req /><x-iglesia.f n="ministro" t="Ministro que oficia" :v="$c->ministro" placeholder="Ej: Rev. Carlos Méndez" />
            <x-iglesia.f n="lugar" t="Lugar" :v="$c->lugar" class="w2" :placeholder="$t2 === 'bautismo' ? 'Ej: Río Estelí' : 'Ej: templo central'" />
            <x-iglesia.f n="testigos[0]" :t="$testigo.' 1'" :v="$c->testigos[0] ?? null" placeholder="Ej: Marta Zelaya" /><x-iglesia.f n="testigos[1]" :t="$testigo.' 2'" :v="$c->testigos[1] ?? null" placeholder="Ej: Josué Mejía" />
            <div class="w2"><x-iglesia.campo-select :v="$c->campo_id" t="Iglesia" /></div>
        </x-iglesia.seccion>
        <x-iglesia.seccion t="Libro de la iglesia" icono="book-open" nota="Solo si también lo anotan en un libro de papel.">
            <x-iglesia.f n="libro" t="Libro" :v="$c->libro" placeholder="Ej: 2" /><x-iglesia.f n="folio" t="Folio" :v="$c->folio" placeholder="Ej: 45" /><x-iglesia.f n="notas" t="Notas" tipo="textarea" filas="2" :v="$c->notas" class="w2" />
        </x-iglesia.seccion>
        <div class="ig-pie"><x-ui.button :href="$c->exists ? route('iglesia.ceremonias.show', $c) : route('iglesia.ceremonias.index')" variant="secondary">Cancelar</x-ui.button><x-ui.button type="submit" icon="save">Guardar</x-ui.button></div>
    </form>
</x-iglesia.pagina>
