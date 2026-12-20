@if ($errors->any())<div class="mb-4 rounded-lg bg-red-50 border border-red-200 text-red-700 px-4 py-3 text-sm"><ul class="list-disc pl-5">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
<div class="grid md:grid-cols-2 gap-4">
    <div><label class="block text-sm font-medium text-gray-700 mb-1">Transportista <span class="text-red-500">*</span></label><input type="text" name="transportista" value="{{ old('transportista', $transporte->transportista) }}" required placeholder="Ej. Juan Diego Valverde" class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600"></div>
    <div><label class="block text-sm font-medium text-gray-700 mb-1">Conductor</label><input type="text" name="conductor" value="{{ old('conductor', $transporte->conductor) }}" placeholder="Ej. Juan Diego Valverde" class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600"></div>
    <div><label class="block text-sm font-medium text-gray-700 mb-1">Placa del vehículo</label><input type="text" name="placa" value="{{ old('placa', $transporte->placa) }}" placeholder="Ej. CI58449" class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600"></div>
    <div><label class="block text-sm font-medium text-gray-700 mb-1">Vehículo (opcional)</label><input type="text" name="vehiculo" value="{{ old('vehiculo', $transporte->vehiculo) }}" placeholder="Ej. Camión Isuzu" class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600"></div>
    <div><label class="inline-flex items-center gap-2 mt-2"><input type="checkbox" name="activo" value="1" @checked(old('activo', $transporte->activo ?? true)) class="rounded text-azul-600 focus:ring-azul-600"><span class="text-sm text-gray-700">Activo</span></label></div>
</div>
<div class="flex justify-end gap-3 mt-6">
    <a href="{{ route('reciclaje.transportes.index') }}" class="px-4 py-2 text-gray-600 hover:text-gray-800">Cancelar</a>
    <button class="inline-flex items-center gap-2 px-6 py-2.5 bg-azul-800 hover:bg-oro-500 text-white rounded-lg font-semibold"><i data-lucide="save" class="size-4"></i> Guardar</button>
</div>
