<x-reciclaje.pagina titulo="Llenar Orden de Trabajo" activo="rec-ordenes">
    <x-slot name="header">
        <div class="flex items-center justify-between flex-wrap gap-3">
            <div class="flex items-center gap-2">
                <i data-lucide="clipboard-pen" class="size-5 text-azul-800"></i>
                <h2 class="text-xl font-bold text-azul-950">Llenar Orden {{ $orden->numero }}</h2>
            </div>
            <span class="px-3 py-1 rounded-full text-xs font-bold {{ $orden->estado === 'finalizada' ? 'bg-emerald-100 text-emerald-700' : ($orden->estado === 'archivada' ? 'bg-gray-200 text-gray-600' : 'bg-amber-100 text-amber-700') }}">
                Estado: {{ strtoupper($orden->estado) }}
            </span>
        </div>
        <p class="text-gray-500 text-sm mt-1">Puedes guardar avances todas las veces que necesites. <strong>Guardar cambios no finaliza la Orden</strong>; solo el botón Finalizar proceso cambia el estado.</p>
    </x-slot>
    <div class="max-w-5xl mx-auto space-y-4">
        @if(session('ok'))<div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-700">{{ session('ok') }}</div>@endif
        @if($errors->has('finalizar'))<div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">{{ $errors->first('finalizar') }}</div>@endif
        <div class="bg-white rounded-xl shadow p-6">
            <form action="{{ route('reciclaje.ordenes.update', $orden) }}" method="POST">
                @csrf @method('PUT')
                @include('reciclaje.ordenes._form')
            </form>
        </div>
        @if($orden->estado === 'pendiente')
            <div class="bg-white rounded-xl shadow p-5 border border-emerald-200 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <div class="font-bold text-azul-950">Finalizar proceso</div>
                    <p class="text-sm text-gray-500 mt-1">Hazlo únicamente cuando terminaste de llenar la Orden. Después quedará como <strong>Finalizada</strong>.</p>
                </div>
                <form action="{{ route('reciclaje.ordenes.finalizar', $orden) }}" method="POST" data-confirm="¿Finalizar esta Orden de Trabajo? Guardar cambios por sí solo no la finaliza.">
                    @csrf
                    <button class="inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-semibold whitespace-nowrap"><i data-lucide="check-circle-2" class="size-4"></i> Finalizar proceso</button>
                </form>
            </div>
        @endif
    </div>
</x-reciclaje.pagina>
