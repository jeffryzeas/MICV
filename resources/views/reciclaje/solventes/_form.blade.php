@if ($errors->any())<div class="mb-4 rounded-lg bg-red-50 border border-red-200 text-red-700 px-4 py-3 text-sm"><ul class="list-disc pl-5">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
<div class="grid md:grid-cols-2 gap-4">
    <div>
        <label class="block text-sm font-medium text-gray-700 mb-1">Código del estañón</label>
        @if($solvente->exists)
            <input type="text" value="{{ $solvente->codigo ?: 'Se asignará automáticamente' }}" readonly class="w-full rounded-lg border-gray-200 bg-gray-50 text-gray-700 font-mono font-semibold cursor-not-allowed">
        @else
            <div class="w-full rounded-lg border border-gray-200 bg-gray-50 px-3 py-2.5 text-sm text-gray-600">
                <span class="font-semibold text-azul-800">Automático al guardar</span>
                <span class="text-gray-400 ml-1">· formato EST-000001</span>
            </div>
        @endif
    </div>
    <div><label class="block text-sm font-medium text-gray-700 mb-1">Nombre / etiqueta <span class="text-red-500">*</span></label><input type="text" name="nombre" value="{{ old('nombre', $solvente->nombre) }}" required placeholder="Ej. THINNER GTM" class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600"></div>
    <div><label class="block text-sm font-medium text-gray-700 mb-1">Tipo</label>
        <select name="tipo" class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600">
            @foreach (\App\Models\Reciclaje\Solvente::tipos() as $k => $v)<option value="{{ $k }}" @selected(old('tipo', $solvente->tipo) === $k)>{{ $v }}</option>@endforeach
        </select>
    </div>
    <div><label class="block text-sm font-medium text-gray-700 mb-1">Responsable principal</label>
        <select name="responsable" class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600">
            <option value="">— Elegí —</option>
            @foreach ($personal as $per)<option value="{{ $per->nombre }}" @selected(old('responsable', $solvente->responsable) === $per->nombre)>{{ $per->nombre }}</option>@endforeach
        </select>
    </div>
    <div><label class="block text-sm font-medium text-gray-700 mb-1">Propósito</label>
        <select name="proposito" class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600">
            @foreach (\App\Models\Reciclaje\Solvente::propositos() as $k => $v)<option value="{{ $k }}" @selected(old('proposito', $solvente->proposito) === $k)>{{ $v }}</option>@endforeach
        </select>
    </div>
    <div><label class="block text-sm font-medium text-gray-700 mb-1">Galones totales</label><input type="number" step="0.01" name="galones_total" value="{{ old('galones_total', $solvente->galones_total) }}" placeholder="55" class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600"></div>
    <div><label class="block text-sm font-medium text-gray-700 mb-1">Rinde por cubeta (lavado)</label><input type="number" step="0.01" name="rinde_por_cubeta" value="{{ old('rinde_por_cubeta', $solvente->rinde_por_cubeta) }}" placeholder="Thinner 30 · Varsol 100" class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600"><p class="text-[11px] text-gray-400 mt-1">Cuántos estañones se lavan con una cubeta. Si lo dejás vacío usa 30 (thinner) o 100 (varsol).</p></div>
    <div><label class="block text-sm font-medium text-gray-700 mb-1">Fecha de inicio</label><input type="date" name="fecha_inicio" value="{{ old('fecha_inicio', optional($solvente->fecha_inicio)->format('Y-m-d')) }}" class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600"></div>
</div>
<div class="flex justify-end gap-3 mt-6">
    <a href="{{ route('reciclaje.solventes.index') }}" class="px-4 py-2 text-gray-600 hover:text-gray-800">Cancelar</a>
    <button class="inline-flex items-center gap-2 px-6 py-2.5 bg-azul-800 hover:bg-oro-500 text-white rounded-lg font-semibold"><i data-lucide="save" class="size-4"></i> Guardar</button>
</div>
