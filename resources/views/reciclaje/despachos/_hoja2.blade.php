@php
    $verif = old('verificacion', $despacho->verificacion ?? []);
    $firmantesReciclaje = $firmantesReciclaje ?? collect();
@endphp

<div class="rounded-xl border-2 border-oro-500/40 bg-oro-500/5 p-4 mb-6">
    <h3 class="flex items-center gap-2 text-sm font-bold uppercase text-azul-800 mb-3"><i data-lucide="package-check" class="size-4"></i> Cantidad entregada</h3>
    <div class="grid md:grid-cols-2 gap-4">
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Cantidad</label>
            <input type="number" min="0" step="1" name="cantidad" value="{{ old('cantidad', $despacho->ordenTrabajo->cantidad ?? '') }}" placeholder="Ej. 20" class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600">
        </div>
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Comentario</label>
            <input type="text" name="cantidad_comentario" value="{{ old('cantidad_comentario', $despacho->ordenTrabajo->cantidad_comentario ?? '') }}" placeholder="Ej. tambores entregados, 2 con observación" maxlength="255" class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600">
        </div>
    </div>
    <p class="text-xs text-gray-500 mt-2">El número y el comentario se guardan por separado. El comentario se imprime exactamente como lo escribas; no se agrega “unidades” automáticamente.</p>
</div>

<h3 class="flex items-center gap-2 text-sm font-bold uppercase text-azul-800 border-b pb-2 mb-3"><i data-lucide="clipboard-check" class="size-4"></i> Verificación de calidad</h3>
<div class="overflow-x-auto border rounded-lg mb-6">
    <table class="min-w-full text-sm">
        <thead class="bg-azul-50 text-azul-800"><tr><th class="px-3 py-2 text-left">Requisito</th><th class="px-3 py-2 w-16">Sí</th><th class="px-3 py-2 w-16">No</th><th class="px-3 py-2 text-left">Observaciones</th></tr></thead>
        <tbody class="divide-y divide-gray-100">
            @foreach (\App\Models\Reciclaje\Despacho::listaRequisitos() as $i => $req)
                @php $v = $verif[$i] ?? []; $marca = $v['si'] ?? null; @endphp
                <tr><td class="px-3 py-2 text-gray-700">{{ $req }}</td><td class="px-3 py-2 text-center"><input type="radio" name="verificacion[{{ $i }}][si]" value="1" @checked($marca === '1' || $marca === 1) class="text-azul-600"></td><td class="px-3 py-2 text-center"><input type="radio" name="verificacion[{{ $i }}][si]" value="0" @checked($marca === '0' || $marca === 0) class="text-azul-600"></td><td class="px-2 py-1"><input type="text" name="verificacion[{{ $i }}][obs]" value="{{ $v['obs'] ?? '' }}" class="w-full rounded border-gray-300 text-sm"></td></tr>
            @endforeach
        </tbody>
    </table>
</div>

@php $docCertActual = old('doc_certificado', $despacho->doc_certificado); @endphp
<div class="mb-6">
    <div class="text-sm font-medium text-gray-700 mb-2">Certificado de Reacondicionamiento (CRI) entregado</div>
    <div class="flex flex-wrap gap-4">
        <label class="inline-flex items-center gap-2"><input type="radio" name="doc_certificado" value="1" @checked($docCertActual === '1' || $docCertActual === 1 || $docCertActual === true) class="text-azul-600 focus:ring-azul-600"><span class="text-sm text-gray-700">Sí</span></label>
        <label class="inline-flex items-center gap-2"><input type="radio" name="doc_certificado" value="0" @checked($docCertActual === '0' || $docCertActual === 0 || $docCertActual === false) class="text-azul-600 focus:ring-azul-600"><span class="text-sm text-gray-700">No</span></label>
    </div>
    <p class="text-[11px] text-gray-400 mt-1">Sin selección: el PDF deja Sí y No vacíos.</p>
</div>

<h3 class="flex items-center gap-2 text-sm font-bold uppercase text-azul-800 border-b pb-2 mb-3"><i data-lucide="pen-tool" class="size-4"></i> Firmas del despacho</h3>
<div class="grid md:grid-cols-3 gap-4 mb-6">
    <div>
        <label class="block text-sm font-medium text-gray-700 mb-1">Reciclaje Envases (Gerente)</label>
        <select name="firma_reciclaje" class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600">
            <option value="">— Sin seleccionar —</option>
            @if($despacho->firma_reciclaje && !$firmantesReciclaje->contains('nombre',$despacho->firma_reciclaje))<option value="{{ $despacho->firma_reciclaje }}" selected>{{ $despacho->firma_reciclaje }} · histórico</option>@endif
            @foreach($firmantesReciclaje as $p)<option value="{{ $p->nombre }}" @selected(old('firma_reciclaje',$despacho->firma_reciclaje)===$p->nombre)>{{ $p->nombre }} · {{ $p->cargosTexto() }}</option>@endforeach
        </select>
        <p class="text-[11px] text-gray-400 mt-1">Personal activo con cargo Gerente General. Puede predefinirse en Configuración de Firmas.</p>
    </div>
    <div>
        <label class="block text-sm font-medium text-gray-700 mb-1">Cliente (recibe)</label>
        <div class="rounded-lg border border-gray-200 bg-gray-50 px-3 py-2 text-sm">{{ $despacho->firma_cliente ?: '—' }}</div>
        <p class="text-[11px] text-gray-400 mt-1">Se toma de la persona autorizada seleccionada en el Cliente.</p>
    </div>
    <div>
        <label class="block text-sm font-medium text-gray-700 mb-1">Chofer</label>
        <div class="rounded-lg border border-gray-200 bg-gray-50 px-3 py-2 text-sm">{{ $despacho->firma_chofer ?: '—' }}</div>
        <p class="text-[11px] text-gray-400 mt-1">Se toma del Transporte seleccionado.</p>
    </div>
</div>

<h3 class="flex items-center gap-2 text-sm font-bold uppercase text-azul-800 border-b pb-2 mb-3"><i data-lucide="flag" class="size-4"></i> Estado del despacho</h3>
<div class="flex flex-wrap gap-3 mb-6">
    @php $estAct = old('estado', $despacho->estado); @endphp
    <label class="cursor-pointer"><input type="radio" name="estado" value="parcial" class="peer sr-only" @checked($estAct === 'parcial')><span class="inline-flex items-center gap-2 px-4 py-2.5 rounded-lg border-2 border-gray-200 text-gray-600 peer-checked:border-amber-400 peer-checked:bg-amber-50 peer-checked:text-amber-700 font-semibold"><i data-lucide="truck" class="size-4"></i> En ruta (parcial)</span></label>
    <label class="cursor-pointer"><input type="radio" name="estado" value="completo" class="peer sr-only" @checked($estAct === 'completo')><span class="inline-flex items-center gap-2 px-4 py-2.5 rounded-lg border-2 border-gray-200 text-gray-600 peer-checked:border-emerald-500 peer-checked:bg-emerald-50 peer-checked:text-emerald-700 font-semibold"><i data-lucide="check-circle-2" class="size-4"></i> Terminado (completo)</span></label>
</div>
<p class="text-xs text-gray-500 mb-6">Al marcar <strong>Terminado</strong>, el Certificado queda emitido con la cantidad y comentario ingresados. La Orden de Trabajo se finaliza por separado desde su propio botón <strong>Finalizar proceso</strong>.</p>

<div class="flex justify-end gap-3"><a href="{{ route('reciclaje.despachos.show', $despacho) }}" class="px-4 py-2 text-gray-600 hover:text-gray-800">Cancelar</a><button class="inline-flex items-center gap-2 px-6 py-2.5 bg-azul-800 hover:bg-oro-500 text-white rounded-lg font-semibold"><i data-lucide="save" class="size-4"></i> Guardar</button></div>
