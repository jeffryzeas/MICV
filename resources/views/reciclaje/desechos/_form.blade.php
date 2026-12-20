@if ($errors->any())<div class="mb-4 rounded-lg bg-red-50 border border-red-200 text-red-700 px-4 py-3 text-sm"><ul class="list-disc pl-5">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
@php
    $personaSeleccionada = old('quien_saco', $desecho->quien_saco);
    $personaEsHistorica = $personaSeleccionada && !$personal->contains('nombre', $personaSeleccionada);
@endphp
<div class="grid md:grid-cols-2 gap-4">
    <div><label class="block text-sm font-medium text-gray-700 mb-1">Fecha <span class="text-red-500">*</span></label><input type="date" name="fecha" value="{{ old('fecha', optional($desecho->fecha)->format('Y-m-d')) }}" required class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600"></div>
    <div><label class="block text-sm font-medium text-gray-700 mb-1">Peso (kg)</label><input type="number" min="0.01" max="99999999.99" step="0.01" name="peso" value="{{ old('peso', $desecho->peso) }}" placeholder="Ej. 40" class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600"></div>
    <div><label class="block text-sm font-medium text-gray-700 mb-1">Origen</label><input type="text" maxlength="255" name="origen" value="{{ old('origen', $desecho->origen) }}" placeholder="Ej. Lavado de resina" class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600"></div>
    <div><label class="block text-sm font-medium text-gray-700 mb-1">Tipo de estañón</label><input type="text" maxlength="255" name="tipo_estanon" value="{{ old('tipo_estanon', $desecho->tipo_estanon) }}" placeholder="Ej. Metálico 200L" class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600"></div>
    <div><label class="block text-sm font-medium text-gray-700 mb-1">Tipo de residuo <span class="text-red-500">*</span></label><input type="text" maxlength="255" name="tipo_residuo" value="{{ old('tipo_residuo', $desecho->tipo_residuo) }}" required placeholder="Ej. Pintura seca" class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600"></div>
    <div><label class="block text-sm font-medium text-gray-700 mb-1">Quién lo sacó</label>
        <select name="quien_saco" class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600"><option value="">—</option>@if($personaEsHistorica)<option value="{{ $personaSeleccionada }}" selected>{{ $personaSeleccionada }} (histórico)</option>@endif @foreach ($personal as $per)<option value="{{ $per->nombre }}" @selected($personaSeleccionada === $per->nombre)>{{ $per->nombre }}</option>@endforeach</select>
    </div>
    <div class="md:col-span-2"><label class="block text-sm font-medium text-gray-700 mb-1">Nota</label><input type="text" maxlength="255" name="nota" value="{{ old('nota', $desecho->nota) }}" class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600"></div>
</div>
<div class="flex justify-end gap-3 mt-6">
    <a href="{{ route('reciclaje.desechos.index') }}" class="px-4 py-2 text-gray-600 hover:text-gray-800">Cancelar</a>
    <button class="inline-flex items-center gap-2 px-6 py-2.5 bg-azul-800 hover:bg-oro-500 text-white rounded-lg font-semibold"><i data-lucide="save" class="size-4"></i> Guardar</button>
</div>
