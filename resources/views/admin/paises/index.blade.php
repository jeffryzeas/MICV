<x-layout titulo="Países y documentos" activo="paises">
<div class="gestion"><div class="page-heading"><p class="text-sm text-gray-500">Países disponibles para los documentos y currículums.</p><x-ui.button :href="route('admin.paises.create')" icon="plus">Registrar país</x-ui.button></div>
<x-form-panel titulo="Países registrados"><div class="gestion-table-scroll"><table class="gestion-table"><thead><tr><th>País</th><th>Código</th><th>Documentos</th><th>Estado</th><th>Personas</th><th>Acciones</th></tr></thead><tbody>
@foreach($paises as $cod=>$p)@continue($cod==='OT')<tr><td>{{ $p['nombre'] }}</td><td class="font-mono">{{ $cod }}</td><td>{{ implode(' · ',$p['documentos']) }}</td><td>{{ ($p['activo']??true)?'Activo':'Inactivo' }}</td><td>{{ $uso[$cod]??0 }}</td><td><x-ui.button :href="route('admin.paises.edit',$cod)" variant="secondary">Editar</x-ui.button></td></tr>@endforeach
</tbody></table></div></x-form-panel></div></x-layout>
