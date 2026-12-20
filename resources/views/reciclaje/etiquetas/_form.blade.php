@if ($errors->any())
    <div class="mb-4 bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-lg">
        <ul class="list-disc list-inside text-sm">
            @foreach ($errors->all() as $e) <li>{{ $e }}</li> @endforeach
        </ul>
    </div>
@endif

<div class="mb-6 rounded-xl border border-azul-100 bg-azul-50/50 p-4">
    <div class="flex items-start gap-3">
        <i data-lucide="lock" class="size-5 text-azul-700 mt-0.5"></i>
        <div>
            <h3 class="font-semibold text-azul-950">Datos vinculados protegidos</h3>
            <p class="text-xs text-gray-500 mt-1">La información de la etiqueta proviene del proceso relacionado y no se modifica desde este módulo. Aquí únicamente se registra el calibre.</p>
        </div>
    </div>
</div>

<div class="grid md:grid-cols-2 gap-4 mb-6">
    <div>
        <div class="text-xs font-semibold uppercase tracking-wide text-gray-400 mb-1">Orden de Trabajo</div>
        <div class="min-h-[42px] rounded-lg border border-gray-200 bg-gray-50 px-3 py-2 text-sm font-medium text-gray-700">
            {{ $etiqueta->codigo_ot ?: ($etiqueta->ordenTrabajo?->numero ?: '—') }}
        </div>
    </div>
    <div>
        <div class="text-xs font-semibold uppercase tracking-wide text-gray-400 mb-1">Fecha de entrega</div>
        <div class="min-h-[42px] rounded-lg border border-gray-200 bg-gray-50 px-3 py-2 text-sm font-medium text-gray-700">
            {{ optional($etiqueta->fecha_entrega)->format('d/m/Y') ?: '—' }}
        </div>
    </div>
    <div>
        <div class="text-xs font-semibold uppercase tracking-wide text-gray-400 mb-1">Proveedor</div>
        <div class="min-h-[42px] rounded-lg border border-gray-200 bg-gray-50 px-3 py-2 text-sm font-medium text-gray-700">
            {{ $etiqueta->proveedor ?: '—' }}
        </div>
    </div>
    <div>
        <div class="text-xs font-semibold uppercase tracking-wide text-gray-400 mb-1">Empresa</div>
        <div class="min-h-[42px] rounded-lg border border-gray-200 bg-gray-50 px-3 py-2 text-sm font-medium text-gray-700">
            {{ $etiqueta->empresa ?: '—' }}
        </div>
    </div>
    <div class="md:col-span-2">
        <div class="text-xs font-semibold uppercase tracking-wide text-gray-400 mb-1">N.º de Lote</div>
        <div class="min-h-[42px] rounded-lg border border-gray-200 bg-gray-50 px-3 py-2 text-sm font-medium text-gray-700">
            {{ $etiqueta->numero_lote ?: '—' }}
        </div>
    </div>
</div>

<div class="rounded-xl border-2 border-oro-500/40 bg-oro-500/5 p-5 mb-6">
    <label class="block text-sm font-bold text-azul-950 mb-2">Calibre (mm)</label>
    <div class="relative max-w-sm">
        <span class="absolute left-3 top-2.5 text-sm font-bold text-gray-400">BV-</span>
        <input
            type="number"
            step="0.1"
            min="0.1"
            max="999"
            name="calibre_mm"
            value="{{ old('calibre_mm', $etiqueta->calibreMm()) }}"
            placeholder="1.8"
            required
            autofocus
            class="w-full rounded-lg border-gray-300 pl-11 pr-12 focus:border-azul-600 focus:ring-azul-600 text-lg font-semibold"
        >
        <span class="absolute right-3 top-2.5 text-sm font-semibold text-gray-400">mm</span>
    </div>
    <p class="text-xs text-gray-500 mt-2">Ejemplo: escriba <strong>1.8</strong> y la etiqueta guardará <strong>BV-1.8mm</strong>.</p>
    @if($etiqueta->calibre)
        <p class="text-xs text-gray-500 mt-1">Calibre actual: <strong class="text-azul-800">{{ $etiqueta->calibre }}</strong></p>
    @endif
</div>

<div class="flex justify-end gap-3">
    <a href="{{ route('reciclaje.etiquetas.show', $etiqueta) }}" class="px-4 py-2 text-gray-600 hover:text-gray-800">Cancelar</a>
    <button class="inline-flex items-center gap-2 px-6 py-2.5 bg-azul-800 hover:bg-oro-500 text-white rounded-lg font-semibold">
        <i data-lucide="save" class="size-4"></i> Guardar calibre
    </button>
</div>
