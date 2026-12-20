@if ($errors->any())
    <div class="mb-4 rounded-lg bg-red-50 border border-red-200 text-red-700 px-4 py-3 text-sm">
        <ul class="list-disc pl-5">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
    </div>
@endif

{{-- Viaje y fecha SÍ se editan (actualizan el código); el resto se llena --}}
<div class="rounded-xl border-2 border-oro-500/40 bg-oro-500/5 p-4 mb-6">
    <h3 class="flex items-center gap-2 text-sm font-bold uppercase text-azul-800 mb-3"><i data-lucide="hash" class="size-4"></i> Datos que actualizan el código</h3>
    <div class="grid md:grid-cols-4 gap-4">
        <div class="bg-white border border-azul-100 rounded-lg px-3 py-2">
            <div class="text-[11px] uppercase text-azul-800 font-bold">N.° Registro</div>
            <div class="font-mono text-sm text-azul-950">{{ $despacho->numero }}</div>
        </div>
        <div>
            <label class="block text-[11px] uppercase text-azul-800 font-bold mb-1">N.° Viaje</label>
            <input type="number" name="numero_viaje" min="1" value="{{ old('numero_viaje', $despacho->numero_viaje) }}" class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600">
        </div>
        <div>
            <label class="block text-[11px] uppercase text-azul-800 font-bold mb-1">Fecha</label>
            <input type="date" name="fecha" value="{{ old('fecha', optional($despacho->fecha)->format('Y-m-d')) }}" class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600">
        </div>
        <div class="bg-white border border-azul-100 rounded-lg px-3 py-2">
            <div class="text-[11px] uppercase text-azul-800 font-bold">Lote (OT)</div>
            <div class="font-mono text-xs text-azul-950 truncate">{{ $despacho->ordenTrabajo->codigo_lote ?? '—' }}</div>
        </div>
    </div>
    <p class="text-[11px] text-gray-500 mt-2">Cambiar viaje o fecha reconstruye el código de lote en la OT, el Certificado y la Etiqueta.</p>
</div>

{{-- Datos generales --}}
<h3 class="flex items-center gap-2 text-sm font-bold uppercase text-azul-800 border-b pb-2 mb-3"><i data-lucide="info" class="size-4"></i> Datos de entrega</h3>
<div class="grid md:grid-cols-3 gap-4 mb-6">
    <div>
        <label class="block text-sm font-medium text-gray-700 mb-1">Hora de salida</label>
        <input type="time" name="hora_salida" value="{{ old('hora_salida', $despacho->hora_salida) }}" class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600">
    </div>
    <div>
        <label class="block text-sm font-medium text-gray-700 mb-1">Factura N.°</label>
        <input type="text" name="factura" value="{{ old('factura', $despacho->factura) }}" class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600">
    </div>
    <div>
        <label class="block text-sm font-medium text-gray-700 mb-1">Cliente</label>
        <input type="text" name="cliente" value="{{ old('cliente', $despacho->cliente) }}" class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600">
    </div>
    <div>
        <label class="block text-sm font-medium text-gray-700 mb-1">Teléfono</label>
        <input type="text" name="telefono" value="{{ old('telefono', $despacho->telefono) }}" class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600">
    </div>
    <div>
        <label class="block text-sm font-medium text-gray-700 mb-1">Dirección de entrega</label>
        <input type="text" name="direccion_entrega" value="{{ old('direccion_entrega', $despacho->direccion_entrega) }}" class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600">
    </div>
</div>

{{-- Transporte --}}
<h3 class="flex items-center gap-2 text-sm font-bold uppercase text-azul-800 border-b pb-2 mb-3"><i data-lucide="truck" class="size-4"></i> Transporte</h3>
<div class="grid md:grid-cols-3 gap-4 mb-6">
    <div>
        <label class="block text-sm font-medium text-gray-700 mb-1">Transportista</label>
        <input type="text" name="transportista" value="{{ old('transportista', $despacho->transportista) }}" class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600">
    </div>
    <div>
        <label class="block text-sm font-medium text-gray-700 mb-1">Chofer / Conductor</label>
        <input type="text" name="conductor" value="{{ old('conductor', $despacho->conductor) }}" class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600">
    </div>
    <div>
        <label class="block text-sm font-medium text-gray-700 mb-1">Placa del vehículo</label>
        <input type="text" name="placa" value="{{ old('placa', $despacho->placa) }}" class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600">
    </div>
</div>

{{-- Verificación de calidad --}}
<h3 class="flex items-center gap-2 text-sm font-bold uppercase text-azul-800 border-b pb-2 mb-3"><i data-lucide="clipboard-check" class="size-4"></i> Verificación de calidad</h3>
<div class="overflow-x-auto border rounded-lg mb-6">
    <table class="min-w-full text-sm">
        <thead class="bg-azul-50 text-azul-800"><tr><th class="px-3 py-2 text-left">Requisito</th><th class="px-3 py-2 w-16">Sí</th><th class="px-3 py-2 w-16">No</th><th class="px-3 py-2 text-left">Observaciones</th></tr></thead>
        <tbody class="divide-y divide-gray-100">
            @foreach (\App\Models\Reciclaje\Despacho::listaRequisitos() as $i => $req)
                @php $v = $verif[$i] ?? []; $marca = $v['si'] ?? null; @endphp
                <tr>
                    <td class="px-3 py-2 text-gray-700">{{ $req }}</td>
                    <td class="px-3 py-2 text-center"><input type="radio" name="verificacion[{{ $i }}][si]" value="1" @checked($marca === '1' || $marca === 1) class="text-azul-600"></td>
                    <td class="px-3 py-2 text-center"><input type="radio" name="verificacion[{{ $i }}][si]" value="0" @checked($marca === '0' || $marca === 0) class="text-azul-600"></td>
                    <td class="px-2 py-1"><input type="text" name="verificacion[{{ $i }}][obs]" value="{{ $v['obs'] ?? '' }}" class="w-full rounded border-gray-300 text-sm"></td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>

@php $docCertActual = old('doc_certificado', $despacho->doc_certificado); @endphp
<div class="mb-6">
    <div class="text-sm font-medium text-gray-700 mb-2">Certificado de Reacondicionamiento (CRI) entregado</div>
    <div class="flex flex-wrap gap-4">
        <label class="inline-flex items-center gap-2">
            <input type="radio" name="doc_certificado" value="1" @checked($docCertActual === '1' || $docCertActual === 1 || $docCertActual === true) class="text-azul-600 focus:ring-azul-600">
            <span class="text-sm text-gray-700">Sí</span>
        </label>
        <label class="inline-flex items-center gap-2">
            <input type="radio" name="doc_certificado" value="0" @checked($docCertActual === '0' || $docCertActual === 0 || $docCertActual === false) class="text-azul-600 focus:ring-azul-600">
            <span class="text-sm text-gray-700">No</span>
        </label>
    </div>
    <p class="text-[11px] text-gray-400 mt-1">Si no selecciona ninguna opción, el PDF deja ambas casillas vacías.</p>
</div>

{{-- Firmas --}}
<h3 class="flex items-center gap-2 text-sm font-bold uppercase text-azul-800 border-b pb-2 mb-3"><i data-lucide="pen-tool" class="size-4"></i> Aprobaciones (firman)</h3>
<div class="grid md:grid-cols-3 gap-4 mb-6">
    <div>
        <label class="flex items-center gap-1.5 text-sm font-medium text-gray-700 mb-1"><i data-lucide="recycle" class="size-4 text-azul-600"></i> Reciclaje Envases</label>
        <input type="text" name="firma_reciclaje" value="{{ old('firma_reciclaje', $despacho->firma_reciclaje) }}" class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600">
    </div>
    <div>
        <label class="flex items-center gap-1.5 text-sm font-medium text-gray-700 mb-1"><i data-lucide="building-2" class="size-4 text-azul-600"></i> Cliente</label>
        <input type="text" name="firma_cliente" value="{{ old('firma_cliente', $despacho->firma_cliente) }}" class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600">
    </div>
    <div>
        <label class="flex items-center gap-1.5 text-sm font-medium text-gray-700 mb-1"><i data-lucide="truck" class="size-4 text-azul-600"></i> Chofer</label>
        <input type="text" name="firma_chofer" value="{{ old('firma_chofer', $despacho->firma_chofer) }}" class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600">
    </div>
</div>

<div class="mb-6">
    <label class="block text-sm font-medium text-gray-700 mb-1">Estado</label>
    <select name="estado" class="w-full md:w-64 rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600">
        <option value="parcial" @selected(old('estado', $despacho->estado) === 'parcial')>Parcial (en ruta)</option>
        <option value="completo" @selected(old('estado', $despacho->estado) === 'completo')>Completo (retornó firmado)</option>
    </select>
</div>

<div class="flex justify-end gap-3">
    <a href="{{ route('reciclaje.despachos.index') }}" class="px-4 py-2 text-gray-600 hover:text-gray-800">Cancelar</a>
    <button class="inline-flex items-center gap-2 px-6 py-2.5 bg-azul-800 hover:bg-oro-500 text-white rounded-lg font-semibold">
        <i data-lucide="save" class="size-4"></i> Guardar
    </button>
</div>
