{{--
    Fila de movimiento de pichinga con edición en línea.
    Parámetros: $m, $volver, $columnas, $mostrarFecha, $mostrarTipo, $mostrarOperacion (opcional), $personal
--}}
@php $mostrarOperacion = $mostrarOperacion ?? false; @endphp
<tbody x-data="{ editar: false }" class="border-b border-gray-100 last:border-0">
    <tr x-show="!editar" class="hover:bg-gray-50/60">
        @if($mostrarFecha)<td class="py-2.5 pr-3 whitespace-nowrap text-gray-600">{{ optional($m->fecha)->format('d/m/Y') }}</td>@endif
        @if($mostrarTipo)<td class="py-2.5 pr-3 font-medium text-gray-900">{{ $m->tipo }}</td>@endif
        @if($mostrarOperacion)
            <td class="py-2.5 pr-3">@if(!$m->cuenta)<span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-azul-50 text-azul-800">Informativo</span>@elseif($m->movimiento==='lavada')<span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700">Entrada</span>@else<span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-amber-50 text-amber-700">Salida</span>@endif</td>
        @endif
        <td class="py-2.5 pr-3 text-center font-bold {{ !$m->cuenta ? 'text-gray-800' : ($m->movimiento==='lavada' ? 'text-emerald-700' : 'text-amber-700') }}">{{ $m->cuenta ? ($m->movimiento==='lavada' ? '+' : '-') : '' }}{{ $m->cantidad }}</td>
        <td class="py-2.5 pr-3">{{ $m->responsable ?: '—' }}</td>
        <td class="py-2.5 pr-3 text-gray-500">{{ $m->nota ?: '—' }}</td>
        <td class="py-2.5 text-right whitespace-nowrap">
            <div class="inline-flex items-center gap-3">
                <button type="button" @click="editar=true" class="inline-flex items-center gap-1 text-xs font-semibold text-azul-800 hover:text-oro-700"><i data-lucide="pencil" class="size-3.5"></i> Editar</button>
                @if(\App\Support\Reciclaje::esJefe())
                    <form action="{{ route('reciclaje.pichingas.destroy', $m) }}" method="POST" data-confirm="¿Eliminar este movimiento? El inventario se recalcula.">@csrf @method('DELETE')<input type="hidden" name="volver" value="{{ $volver }}"><button class="inline-flex items-center gap-1 text-xs font-semibold text-red-500 hover:text-red-700"><i data-lucide="trash-2" class="size-3.5"></i> Eliminar</button></form>
                @endif
            </div>
        </td>
    </tr>
    <tr x-show="editar" x-cloak class="{{ !$m->cuenta ? 'bg-azul-50/60' : ($m->movimiento==='lavada' ? 'bg-emerald-50/60' : 'bg-amber-50/60') }}">
        <td colspan="{{ $columnas }}" class="p-3">
            <form action="{{ route('reciclaje.pichingas.update', $m) }}" method="POST" class="grid md:grid-cols-6 gap-3 items-end">
                @csrf @method('PUT')
                <input type="hidden" name="volver" value="{{ $volver }}">
                <div><label class="block text-xs font-medium text-gray-500 mb-1">Fecha</label><input type="date" name="fecha" value="{{ optional($m->fecha)->format('Y-m-d') }}" required class="w-full rounded-lg border-gray-300 text-sm"></div>
                <div><label class="block text-xs font-medium text-gray-500 mb-1">Cantidad</label><input type="number" name="cantidad" min="1" step="1" value="{{ $m->cantidad }}" required class="w-full rounded-lg border-gray-300 text-sm"></div>
                @if(!$m->cuenta)
                    <div class="md:col-span-2"><label class="block text-xs font-medium text-gray-500 mb-1">Descripción</label><input type="text" name="tipo" value="{{ $m->tipo }}" required maxlength="255" class="w-full rounded-lg border-gray-300 text-sm"></div>
                @else
                    <div class="md:col-span-2"><label class="block text-xs font-medium text-gray-500 mb-1">Tipo / operación</label><div class="rounded-lg border border-gray-200 bg-white px-3 py-2 text-sm text-gray-600">{{ $m->tipo }} · {{ $m->movimiento==='lavada' ? 'Entrada' : 'Salida' }}</div></div>
                @endif
                <div><label class="block text-xs font-medium text-gray-500 mb-1">Responsable</label><select name="responsable" @if($m->cuenta) required @endif class="w-full rounded-lg border-gray-300 text-sm"><option value="">—</option>@if($m->responsable && ! $personal->contains('nombre', $m->responsable))<option value="{{ $m->responsable }}" selected>{{ $m->responsable }}</option>@endif @foreach($personal as $per)<option value="{{ $per->nombre }}" @selected($m->responsable===$per->nombre)>{{ $per->nombre }}</option>@endforeach</select></div>
                <div><label class="block text-xs font-medium text-gray-500 mb-1">Nota</label><input type="text" name="nota" value="{{ $m->nota }}" maxlength="255" class="w-full rounded-lg border-gray-300 text-sm"></div>
                <div class="md:col-span-6 flex justify-end gap-2">
                    <button type="button" @click="editar=false" class="px-3 py-2 text-xs font-semibold text-gray-500 hover:text-gray-700">Cancelar</button>
                    <button class="inline-flex items-center gap-1.5 bg-azul-800 hover:bg-oro-500 text-white text-xs font-semibold px-4 py-2 rounded-lg"><i data-lucide="check" class="size-3.5"></i> Guardar cambios</button>
                </div>
            </form>
        </td>
    </tr>
</tbody>
