<x-reciclaje.pagina :titulo="'Editar etiqueta'" activo="rec-etiquetas">
    <x-slot name="header">
        <div class="flex items-center justify-between gap-3">
            <div>
                <h2 class="font-bold text-xl text-azul-950 leading-tight">Calibre de Etiqueta</h2>
                <p class="text-xs text-gray-500 mt-1">{{ $etiqueta->numero_lote ?: 'Etiqueta #'.$etiqueta->id }}</p>
            </div>
            <a href="{{ route('reciclaje.etiquetas.show', $etiqueta) }}" class="inline-flex items-center gap-2 border border-gray-300 hover:bg-gray-50 text-sm px-4 py-2 rounded-lg"><i data-lucide="arrow-left" class="size-4"></i> Volver</a>
        </div>
    </x-slot>
    <div class="py-8"><div class="max-w-3xl mx-auto sm:px-6 lg:px-8"><div class="bg-white rounded-xl shadow-sm p-6">
        <form action="{{ route('reciclaje.etiquetas.update', $etiqueta) }}" method="POST">@csrf @method('PUT') @include('reciclaje.etiquetas._form')</form>
    </div></div></div>
</x-reciclaje.pagina>
