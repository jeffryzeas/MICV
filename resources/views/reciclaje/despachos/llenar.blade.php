<x-reciclaje.pagina titulo="Llenar Despacho" activo="rec-despachos">
    <x-slot name="header">
        <div class="flex items-center justify-between flex-wrap gap-3">
            <div class="flex items-center gap-2">
                <i data-lucide="clipboard-pen" class="size-5 text-azul-800"></i>
                <h2 class="text-xl font-bold text-azul-950">Llenar Despacho {{ $despacho->numero }}</h2>
            </div>
            <div class="flex items-center gap-2">
                <span class="px-3 py-1 rounded-full text-xs font-bold {{ $despacho->estado === 'completo' ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700' }}">{{ strtoupper($despacho->estado) }}</span>
                <a href="{{ route('reciclaje.despachos.edit', $despacho) }}" class="inline-flex items-center gap-2 border border-gray-300 hover:bg-gray-50 text-sm font-semibold px-3 py-2 rounded-lg"><i data-lucide="pencil" class="size-4"></i> Editar todo</a>
            </div>
        </div>
        <p class="text-gray-500 text-sm mt-1">Aquí solo se completa la <strong>hoja 2</strong>. Los datos de arriba son de vista; para cambiarlos usá <strong>Editar todo</strong>.</p>
    </x-slot>

    <div class="max-w-5xl mx-auto space-y-6">
        {{-- HOJA 1 en modo vista (sin acceso a cambiar) --}}
        <div class="bg-white rounded-xl shadow p-6">
            <div class="flex items-center gap-2 mb-4"><i data-lucide="eye" class="size-4 text-gray-400"></i><h3 class="text-sm font-bold uppercase text-gray-500">Datos del despacho (vista)</h3></div>
            <dl class="grid md:grid-cols-3 gap-4 text-sm">
                <div><dt class="text-gray-400">N.° Viaje</dt><dd class="font-medium">{{ $despacho->numero_viaje }}</dd></div>
                <div><dt class="text-gray-400">Fecha</dt><dd class="font-medium">{{ optional($despacho->fecha)->format('d/m/Y') }}</dd></div>
                <div><dt class="text-gray-400">Factura</dt><dd class="font-medium">{{ $despacho->factura ?? '—' }}</dd></div>
                <div><dt class="text-gray-400">Orden de compra</dt><dd class="font-medium">{{ $despacho->orden_compra ?? '—' }}</dd></div>
                <div><dt class="text-gray-400">Orden de Trabajo</dt><dd class="font-mono text-xs">{{ $despacho->ordenTrabajo->numero ?? '—' }}</dd></div>
                <div><dt class="text-gray-400">Lote</dt><dd class="font-mono text-xs">{{ $despacho->ordenTrabajo->codigo_lote ?? '—' }}</dd></div>
                <div><dt class="text-gray-400">Cliente</dt><dd class="font-medium">{{ $despacho->cliente ?? '—' }}</dd></div>
                <div><dt class="text-gray-400">Contacto</dt><dd class="font-medium">{{ $despacho->contacto ?? '—' }}</dd></div>
                <div><dt class="text-gray-400">Teléfono</dt><dd class="font-medium">{{ $despacho->telefono ?? '—' }}</dd></div>
                <div class="md:col-span-2"><dt class="text-gray-400">Dirección de entrega</dt><dd class="font-medium">{{ $despacho->direccion_entrega ?? '—' }}</dd></div>
                <div><dt class="text-gray-400">Transportista</dt><dd class="font-medium">{{ $despacho->transportista ?? '—' }}</dd></div>
                <div><dt class="text-gray-400">Chofer</dt><dd class="font-medium">{{ $despacho->conductor ?? '—' }}</dd></div>
            </dl>
        </div>

        {{-- HOJA 2 editable --}}
        <div class="bg-white rounded-xl shadow p-6">
            <form action="{{ route('reciclaje.despachos.update', $despacho) }}" method="POST">
                @csrf @method('PUT')
                {{-- La hora de salida solo se pide al llenar --}}
                <div class="grid md:grid-cols-3 gap-4 mb-6">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Hora de salida</label>
                        <input type="time" name="hora_salida" value="{{ old('hora_salida', $despacho->hora_salida) }}" class="w-full rounded-lg border-gray-300 focus:border-azul-600 focus:ring-azul-600">
                    </div>
                </div>
                @include('reciclaje.despachos._hoja2')
            </form>
        </div>
    </div>
</x-reciclaje.pagina>
