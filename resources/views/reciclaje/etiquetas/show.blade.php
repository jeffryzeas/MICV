<x-reciclaje.pagina :titulo="'Etiqueta '.($etiqueta->numero_lote ?? '')" activo="rec-etiquetas">
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <h2 class="font-bold text-xl text-azul-950 leading-tight">Etiqueta {{ $etiqueta->numero_lote }}</h2>
            <div class="space-x-2">
                <a href="{{ route('reciclaje.pdf.etiqueta', $etiqueta) }}" target="_blank" class="inline-flex items-center gap-2 px-4 py-2 bg-azul-800 hover:bg-oro-500 text-white rounded-lg text-sm font-semibold"><i data-lucide="printer" class="size-4"></i> Imprimir PDF</a>
                <a href="{{ route('reciclaje.etiquetas.edit', $etiqueta) }}" class="inline-flex items-center gap-2 px-4 py-2 border border-gray-300 hover:bg-gray-50 rounded-lg text-sm"><i data-lucide="clipboard-pen" class="size-4"></i> Agregar / cambiar calibre</a>
                <a href="{{ route('reciclaje.etiquetas.index') }}" class="px-4 py-2 bg-white border border-gray-300 rounded-lg hover:bg-gray-50 text-sm">Volver</a>
            </div>
        </div>
    </x-slot>
    <div class="py-8"><div class="max-w-md mx-auto sm:px-6 lg:px-8">
        <!-- Vista tipo etiqueta autoadhesiva -->
        <div class="bg-white border-2 border-gray-800 rounded p-5 shadow-sm">
            <p class="text-sm"><span class="font-semibold">Fecha Entrega:</span> {{ optional($etiqueta->fecha_entrega)->format('d-m-y') }}</p>
            <p class="text-sm mt-2"><span class="font-semibold">Proveedor:</span> {{ $etiqueta->proveedor }}</p>
            <p class="text-sm font-semibold">{{ $etiqueta->empresa }}</p>
            <p class="text-sm font-bold mt-1">{{ $etiqueta->codigo_ot ?? ($etiqueta->ordenTrabajo->numero ?? '') }}</p>
            <p class="text-4xl font-extrabold my-3 tracking-tight">{{ $etiqueta->calibre ?? '' }}</p>
            <p class="text-sm"><span class="font-semibold">N.º de Lote:</span> {{ $etiqueta->numero_lote }}</p>
        </div>
    </div></div>
</x-reciclaje.pagina>
