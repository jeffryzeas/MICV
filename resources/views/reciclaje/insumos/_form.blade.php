@if ($errors->any())<div class="mb-4 rounded-lg bg-red-50 border border-red-200 text-red-700 px-4 py-3 text-sm"><ul class="list-disc pl-5">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
<div class="grid md:grid-cols-2 gap-4">
    <div><label class="block text-sm font-medium text-gray-700 mb-1">Código</label><input type="text" name="codigo" value="{{ old('codigo', $insumo->codigo) }}" placeholder="Ej. TRAP-01 (lo ponés vos)" class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600"></div>
    <div><label class="block text-sm font-medium text-gray-700 mb-1">Nombre <span class="text-red-500">*</span></label><input type="text" name="nombre" value="{{ old('nombre', $insumo->nombre) }}" required placeholder="Ej. Trapos, Fibra roja..." class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600"></div>
    <div><label class="block text-sm font-medium text-gray-700 mb-1">Categoría</label>
        <select name="categoria" class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600">@foreach (\App\Models\Reciclaje\Insumo::categorias() as $k => $v)<option value="{{ $k }}" @selected(old('categoria', $insumo->categoria) === $k)>{{ $v }}</option>@endforeach</select>
    </div>
    <div><label class="block text-sm font-medium text-gray-700 mb-1">Unidad</label>
        <select name="unidad" class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600">@foreach (\App\Models\Reciclaje\Insumo::unidades() as $k => $v)<option value="{{ $k }}" @selected(old('unidad', $insumo->unidad) === $k)>{{ $v }}</option>@endforeach</select>
    </div>
    <div><label class="block text-sm font-medium text-gray-700 mb-1">Avisar cuando baje de</label><input type="number" step="0.01" name="alerta_minima" value="{{ old('alerta_minima', $insumo->alerta_minima) }}" placeholder="Ej. 5" class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600"></div>
    @if(!$insumo->exists)
    <div><label class="block text-sm font-medium text-gray-700 mb-1">Cantidad inicial (entrada)</label><input type="number" step="0.01" name="cantidad_inicial" value="{{ old('cantidad_inicial', 0) }}" placeholder="Ej. 40" class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600"></div>
    @endif
</div>
<div class="flex justify-end gap-3 mt-6">
    <a href="{{ route('reciclaje.insumos.index') }}" class="px-4 py-2 text-gray-600 hover:text-gray-800">Cancelar</a>
    <button class="inline-flex items-center gap-2 px-6 py-2.5 bg-azul-800 hover:bg-oro-500 text-white rounded-lg font-semibold"><i data-lucide="save" class="size-4"></i> Guardar</button>
</div>
