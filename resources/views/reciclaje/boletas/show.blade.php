<x-reciclaje.pagina titulo="Boleta {{ $boleta->numero }}" activo="rec-boletas">
    <x-slot name="header">
        <div class="flex items-center justify-between flex-wrap gap-3">
            <div class="flex items-center gap-2"><i data-lucide="file-text" class="size-5 text-azul-800"></i><h2 class="text-xl font-bold text-azul-950">Boleta {{ $boleta->numero }}</h2></div>
            <div class="flex items-center gap-2">
                <a href="{{ route('reciclaje.boletas.pdf', $boleta) }}" target="_blank" rel="noopener" class="inline-flex items-center gap-2 border border-gray-300 hover:bg-gray-50 text-sm font-semibold px-4 py-2 rounded-lg"><i data-lucide="download" class="size-4"></i> Descargar PDF</a>
                <a href="{{ route('reciclaje.boletas.edit', $boleta) }}" class="inline-flex items-center gap-2 bg-azul-800 hover:bg-oro-500 text-white text-sm font-semibold px-4 py-2 rounded-lg"><i data-lucide="pencil" class="size-4"></i> Editar</a>
                <a href="{{ route('reciclaje.boletas.index') }}" class="inline-flex items-center gap-2 border border-gray-300 hover:bg-gray-50 text-sm px-4 py-2 rounded-lg"><i data-lucide="arrow-left" class="size-4"></i> Volver</a>
            </div>
        </div>
    </x-slot>
    <div class="space-y-4">
        <div class="bg-white rounded-xl shadow p-4 overflow-x-auto">@include('reciclaje.boletas._documento')</div>
        @if($boleta->observaciones)
            <div class="bg-white rounded-xl shadow p-5 text-sm"><div class="text-xs uppercase text-gray-400 font-semibold mb-1">Observaciones</div><div>{{ $boleta->observaciones }}</div></div>
        @endif
    </div>
</x-reciclaje.pagina>
