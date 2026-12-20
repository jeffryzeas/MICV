<x-reciclaje.pagina titulo="Despacho" activo="rec-despachos">
    <x-slot name="header">
        <div class="flex items-center justify-between flex-wrap gap-3">
            <div class="flex items-center gap-2">
                <h2 class="text-xl font-bold text-azul-950">Despacho {{ $despacho->numero }}</h2>
                <span class="px-3 py-1 rounded-full text-xs font-bold {{ $despacho->estado === 'completo' ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700' }}">{{ $despacho->estado === 'completo' ? 'TERMINADO' : 'EN RUTA' }}</span>
            </div>
            <div class="flex items-center gap-2">
                <a href="{{ route('reciclaje.pdf.despacho', $despacho) }}" target="_blank" rel="noopener" class="inline-flex items-center gap-2 bg-azul-800 hover:bg-oro-500 text-white text-sm font-semibold px-4 py-2 rounded-lg"><i data-lucide="printer" class="size-4"></i> Imprimir PDF</a>
                <a href="{{ route('reciclaje.despachos.llenar', $despacho) }}" class="inline-flex items-center gap-2 bg-oro-500 hover:bg-oro-700 text-white text-sm font-semibold px-4 py-2 rounded-lg"><i data-lucide="clipboard-pen" class="size-4"></i> Llenar</a>
                <a href="{{ route('reciclaje.despachos.edit', $despacho) }}" class="inline-flex items-center gap-2 border border-gray-300 hover:bg-gray-50 text-sm font-semibold px-4 py-2 rounded-lg"><i data-lucide="pencil" class="size-4"></i> Editar</a>
                <a href="{{ route('reciclaje.despachos.index') }}" class="inline-flex items-center gap-2 border border-gray-300 hover:bg-gray-50 text-sm px-4 py-2 rounded-lg"><i data-lucide="arrow-left" class="size-4"></i> Volver</a>
            </div>
        </div>
    </x-slot>

    <div class="max-w-4xl mx-auto space-y-6">
        {{-- Expediente generado --}}
        <div class="bg-white rounded-xl shadow p-6">
            <h3 class="flex items-center gap-2 text-sm font-bold uppercase text-azul-800 mb-4"><i data-lucide="layers" class="size-4"></i> Expediente generado por este despacho</h3>
            <div class="grid md:grid-cols-4 gap-4 text-sm">
                <div class="bg-azul-50 border border-azul-100 rounded-lg p-3">
                    <div class="text-[11px] uppercase text-azul-800 font-bold">N.° Viaje</div>
                    <div class="font-mono text-azul-950">{{ $despacho->numero_viaje ?? '—' }}</div>
                </div>
                <a href="{{ $despacho->ordenTrabajo ? route('reciclaje.ordenes.show', $despacho->ordenTrabajo) : '#' }}" class="bg-white border rounded-lg p-3 hover:shadow">
                    <div class="text-[11px] uppercase text-gray-500 font-bold flex items-center gap-1"><i data-lucide="clipboard-list" class="size-3.5"></i> Orden</div>
                    <div class="font-mono text-azul-800">{{ $despacho->ordenTrabajo->numero ?? '—' }}</div>
                </a>
                @php $cert = $despacho->ordenTrabajo?->certificados?->first(); $etq = $despacho->ordenTrabajo?->etiquetas?->first(); @endphp
                <a href="{{ $cert ? route('reciclaje.certificados.show', $cert) : '#' }}" class="bg-white border rounded-lg p-3 hover:shadow">
                    <div class="text-[11px] uppercase text-gray-500 font-bold flex items-center gap-1"><i data-lucide="award" class="size-3.5"></i> Certificado</div>
                    <div class="font-mono text-azul-800">{{ $cert->consecutivo ?? '—' }}</div>
                </a>
                <a href="{{ $etq ? route('reciclaje.etiquetas.show', $etq) : '#' }}" class="bg-white border rounded-lg p-3 hover:shadow">
                    <div class="text-[11px] uppercase text-gray-500 font-bold flex items-center gap-1"><i data-lucide="tag" class="size-3.5"></i> Etiqueta</div>
                    <div class="font-mono text-azul-800">{{ $etq->numero_lote ?? '—' }}</div>
                </a>
            </div>
        </div>

        <div class="bg-white rounded-xl shadow p-6">
            <div class="mb-4"><span class="px-2 py-0.5 rounded-full text-xs font-semibold {{ $despacho->estado === 'completo' ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700' }}">{{ ucfirst($despacho->estado) }}</span></div>
            <dl class="grid md:grid-cols-3 gap-4 text-sm">
                <div><dt class="text-gray-500">Cliente</dt><dd class="font-medium">{{ $despacho->cliente ?? '—' }}</dd></div>
                <div><dt class="text-gray-500">Factura</dt><dd class="font-medium">{{ $despacho->factura ?? '—' }}</dd></div>
                <div><dt class="text-gray-500">Fecha</dt><dd class="font-medium">{{ optional($despacho->fecha)->format('d/m/Y') }}</dd></div>
                <div><dt class="text-gray-500">Teléfono</dt><dd class="font-medium">{{ $despacho->telefono ?? '—' }}</dd></div>
                <div class="md:col-span-2"><dt class="text-gray-500">Dirección de entrega</dt><dd class="font-medium">{{ $despacho->direccion_entrega ?? '—' }}</dd></div>
                <div><dt class="text-gray-500 flex items-center gap-1"><i data-lucide="truck" class="size-3.5"></i> Transportista</dt><dd class="font-medium">{{ $despacho->transportista ?? '—' }}</dd></div>
                <div><dt class="text-gray-500 flex items-center gap-1"><i data-lucide="user" class="size-3.5"></i> Chofer</dt><dd class="font-medium">{{ $despacho->conductor ?? '—' }}</dd></div>
                <div><dt class="text-gray-500">Placa</dt><dd class="font-medium">{{ $despacho->placa ?? '—' }}</dd></div>
            </dl>
        </div>
    </div>
</x-reciclaje.pagina>
