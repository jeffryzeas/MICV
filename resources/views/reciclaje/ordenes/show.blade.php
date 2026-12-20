<x-reciclaje.pagina :titulo="'Orden '.($orden->numero ?? '')" activo="rec-ordenes">
    <x-slot name="header">
        <div class="flex items-center justify-between flex-wrap gap-3">
            <div class="flex items-center gap-3">
                <h2 class="font-bold text-xl text-azul-950 leading-tight">Orden {{ $orden->numero }}</h2>
                <span class="px-3 py-1 rounded-full text-xs font-bold {{ $orden->estado === 'finalizada' ? 'bg-emerald-100 text-emerald-700' : ($orden->estado === 'archivada' ? 'bg-gray-200 text-gray-600' : 'bg-amber-100 text-amber-700') }}">
                    {{ strtoupper($orden->estado) }}
                </span>
            </div>
            <div class="space-x-2">
                <a href="{{ route('reciclaje.pdf.orden', $orden) }}" target="_blank" rel="noopener" class="inline-flex items-center gap-2 px-4 py-2 bg-azul-800 hover:bg-oro-500 text-white rounded-lg text-sm font-semibold"><i data-lucide="printer" class="size-4"></i> Imprimir PDF</a>
                @if($orden->estado === 'pendiente')<form action="{{ route('reciclaje.ordenes.finalizar', $orden) }}" method="POST" data-confirm="¿Finalizar esta Orden de Trabajo?" class="inline">@csrf<button class="inline-flex items-center gap-2 bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-semibold px-4 py-2 rounded-lg"><i data-lucide="check-circle-2" class="size-4"></i> Finalizar proceso</button></form>@endif
                <a href="{{ route('reciclaje.ordenes.edit', $orden) }}" class="inline-flex items-center gap-2 px-4 py-2 border border-gray-300 hover:bg-gray-50 rounded-lg text-sm"><i data-lucide="clipboard-pen" class="size-4"></i> Llenar</a>
                <a href="{{ route('reciclaje.ordenes.index') }}" class="px-4 py-2 bg-white border border-gray-300 rounded-lg hover:bg-gray-50 text-sm">Volver</a>
            </div>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-5xl mx-auto sm:px-6 lg:px-8 space-y-6">
            @if (session('ok'))
                <div class="bg-green-50 border border-green-200 text-green-800 px-4 py-3 rounded-lg">{{ session('ok') }}</div>
            @endif
            @if($errors->has('finalizar'))
                <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-lg">{{ $errors->first('finalizar') }}</div>
            @endif

            <!-- General + Lote -->
            <div class="bg-white rounded-xl shadow-sm p-6">
                <div class="flex items-center gap-3 mb-4">
                    <x-reciclaje.badge :color="$orden->estado === 'finalizada' ? 'green' : ($orden->estado === 'archivada' ? 'gray' : 'blue')">{{ ucfirst($orden->estado) }}</x-reciclaje.badge>
                    <x-reciclaje.badge :color="$orden->prioridad === 'alta' ? 'red' : ($orden->prioridad === 'media' ? 'amber' : 'gray')">Prioridad {{ ucfirst($orden->prioridad) }}</x-reciclaje.badge>
                </div>
                <dl class="grid md:grid-cols-3 gap-4 text-sm">
                    <div><dt class="text-gray-500">Cliente</dt><dd class="font-medium">{{ $orden->cliente }}</dd></div>
                    <div><dt class="text-gray-500">Contacto</dt><dd class="font-medium">{{ $orden->contacto ?? '—' }}</dd></div>
                    <div><dt class="text-gray-500">Orden de Compra</dt><dd class="font-medium">{{ $orden->orden_compra ?? '—' }}</dd></div>
                    <div><dt class="text-gray-500">Fecha</dt><dd class="font-medium">{{ optional($orden->fecha)->format('d/m/Y') }}</dd></div>
                    <div><dt class="text-gray-500">Responsable</dt><dd class="font-medium">{{ $orden->responsable ?? '—' }}</dd></div>
                    <div><dt class="text-gray-500">Supervisor</dt><dd class="font-medium">{{ $orden->supervisor ?? '—' }}</dd></div>
                    <div><dt class="text-gray-500">Código de Lote</dt><dd class="font-medium">{{ $orden->codigo_lote ?? '—' }}</dd></div>
                    <div><dt class="text-gray-500">Tipo de Envase</dt><dd class="font-medium">{{ ucfirst($orden->tipo_envase) }}</dd></div>
                    <div><dt class="text-gray-500">Capacidad</dt><dd class="font-medium">{{ $orden->capacidad ?? '—' }}</dd></div>
                    <div><dt class="text-gray-500">Cant. procedencia</dt><dd class="font-medium">{{ $orden->cant_procedencia ?? '—' }}</dd>@if($orden->cant_procedencia_comentario)<div class="text-xs text-gray-500 mt-0.5">{{ $orden->cant_procedencia_comentario }}</div>@endif</div>
                    <div><dt class="text-gray-500">Cant. para procesar</dt><dd class="font-medium">{{ $orden->cant_procesar ?? '—' }}</dd>@if($orden->cant_procesar_comentario)<div class="text-xs text-gray-500 mt-0.5">{{ $orden->cant_procesar_comentario }}</div>@endif</div>
                    <div><dt class="text-gray-500">Cantidad entregada</dt><dd class="font-medium">{{ $orden->cantidad ?? '—' }}</dd>@if($orden->cantidad_comentario)<div class="text-xs text-gray-500 mt-0.5">{{ $orden->cantidad_comentario }}</div>@endif</div>
                </dl>
            </div>

            <!-- Servicios / EPP -->
            <div class="grid md:grid-cols-2 gap-6">
                <div class="bg-white rounded-xl shadow-sm p-6">
                    <h3 class="text-sm font-semibold text-blue-800 uppercase mb-3">Servicios Solicitados</h3>
                    <div class="flex flex-wrap gap-2">
                        @forelse ($orden->servicios ?? [] as $s)
                            <x-reciclaje.badge color="blue">{{ $s }}</x-reciclaje.badge>
                        @empty <span class="text-gray-400 text-sm">Ninguno</span> @endforelse
                    </div>
                </div>
                <div class="bg-white rounded-xl shadow-sm p-6">
                    <h3 class="text-sm font-semibold text-blue-800 uppercase mb-3">EPP</h3>
                    <div class="flex flex-wrap gap-2">
                        @forelse ($orden->epp ?? [] as $e)
                            <x-reciclaje.badge color="green">{{ $e }}</x-reciclaje.badge>
                        @empty <span class="text-gray-400 text-sm">Ninguno</span> @endforelse
                    </div>
                </div>
            </div>

            <!-- Parámetros -->
            <div class="bg-white rounded-xl shadow-sm p-6">
                <h3 class="text-sm font-semibold text-blue-800 uppercase mb-3">Parámetros del Proceso</h3>
                <dl class="grid md:grid-cols-3 gap-4 text-sm">
                    <div><dt class="text-gray-500">Hora inicio</dt><dd class="font-medium">{{ $orden->hora_inicio ?? '—' }}</dd></div>
                    <div><dt class="text-gray-500">Hora fin</dt><dd class="font-medium">{{ $orden->hora_fin ?? '—' }}</dd></div>
                    <div><dt class="text-gray-500">Presión de aire</dt><dd class="font-medium">{{ $orden->presion_aire ?? '—' }}</dd></div>
                    <div><dt class="text-gray-500">Pintura</dt><dd class="font-medium">{{ $orden->pintura ?? '—' }}</dd></div>
                    <div><dt class="text-gray-500">Thinner</dt><dd class="font-medium">{{ $orden->thinner ?? '—' }}</dd></div>
                </dl>
            </div>

            <!-- Documentos vinculados (cascada) -->
            <div class="bg-white rounded-xl shadow-sm p-6">
                <h3 class="text-sm font-semibold text-blue-800 uppercase mb-4">Documentos vinculados</h3>
                <div class="grid md:grid-cols-3 gap-4">
                    <div class="border rounded-lg p-4">
                        <p class="text-xs text-gray-500 mb-2 font-semibold">DESPACHOS</p>
                        @forelse ($orden->despachos as $d)
                            <a href="{{ route('reciclaje.despachos.show', $d) }}" class="block text-blue-600 hover:underline text-sm">{{ $d->numero }} <x-reciclaje.badge :color="$d->estado === 'completo' ? 'green' : 'amber'">{{ $d->estado }}</x-reciclaje.badge></a>
                        @empty <span class="text-gray-400 text-sm">—</span> @endforelse
                    </div>
                    <div class="border rounded-lg p-4">
                        <p class="text-xs text-gray-500 mb-2 font-semibold">CERTIFICADOS</p>
                        @forelse ($orden->certificados as $c)
                            <a href="{{ route('reciclaje.certificados.show', $c) }}" class="block text-blue-600 hover:underline text-sm">{{ $c->consecutivo }} <x-reciclaje.badge :color="$c->estado === 'emitido' ? 'green' : 'amber'">{{ $c->estado }}</x-reciclaje.badge></a>
                        @empty <span class="text-gray-400 text-sm">—</span> @endforelse
                    </div>
                    <div class="border rounded-lg p-4">
                        <p class="text-xs text-gray-500 mb-2 font-semibold">ETIQUETAS</p>
                        @forelse ($orden->etiquetas as $et)
                            <a href="{{ route('reciclaje.etiquetas.show', $et) }}" class="block text-blue-600 hover:underline text-sm">{{ $et->numero_lote ?? 'Etiqueta #'.$et->id }}</a>
                        @empty <span class="text-gray-400 text-sm">—</span> @endforelse
                    </div>
                </div>
            </div>

            <!-- Aprobaciones -->
            <div class="bg-white rounded-xl shadow-sm p-6">
                <h3 class="text-sm font-semibold text-blue-800 uppercase mb-4">Aprobaciones</h3>
                <div class="grid md:grid-cols-3 gap-4 text-sm">
                    <div><dt class="text-gray-500">Elaboró</dt><dd class="font-medium">{{ $orden->elaboro ?? '—' }}</dd></div>
                    <div><dt class="text-gray-500">Revisó</dt><dd class="font-medium">{{ $orden->reviso ?? '—' }}</dd></div>
                    <div><dt class="text-gray-500">Aprobó</dt><dd class="font-medium">{{ $orden->aprobo ?? '—' }}</dd></div>
                </div>
            </div>
        </div>
    </div>
</x-reciclaje.pagina>
