<x-layout titulo="Proveedores" activo="pos-proveedores">
@include('pos._barra')
<x-form-panel titulo="Proveedores registrados">
    <div class="flex flex-wrap items-end justify-between gap-4 mb-5">
        <form method="GET" class="flex gap-2"><input type="hidden" name="cyber" value="{{ $cyberPos->id }}"><input class="campo" name="q" placeholder="Buscar proveedor" value="{{ request('q') }}"><x-ui.button type="submit" variant="secondary">Buscar</x-ui.button></form>
        <x-ui.button :href="route('pos.proveedores.crear',['cyber'=>$cyberPos->id])" icon="plus">Registrar proveedor</x-ui.button>
    </div>
    <div class="gestion-table-scroll"><table class="gestion-table w-full" data-tarjetas><thead><tr><th>Nombre</th><th>Contacto</th><th>Teléfono y correo</th><th>Estado</th><th>Acciones</th></tr></thead><tbody>
    @forelse($proveedores as $pr)<tr><td>{{ $pr->nombre }}<p class="text-xs text-gray-500">{{ $pr->identificacion }}</p></td><td>{{ $pr->contacto }}</td><td>{{ $pr->telefono }}<p class="text-xs text-gray-500">{{ $pr->correo }}</p></td><td>{{ $pr->activo?'Activo':'Inactivo' }}</td><td><x-ui.button :href="route('pos.proveedores.editar',[$pr,'cyber'=>$cyberPos->id])" variant="secondary">Editar</x-ui.button></td></tr>@empty<tr><td colspan="5" class="p-6 text-center text-gray-500">No hay proveedores registrados.</td></tr>@endforelse
    </tbody></table></div>
</x-form-panel>
</x-layout>
