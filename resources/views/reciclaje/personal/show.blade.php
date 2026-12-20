<x-reciclaje.pagina titulo="{{ $persona->nombre }}" activo="rec-personal">
    <x-slot name="header">
        <div class="flex items-center justify-between flex-wrap gap-3">
            <div class="flex items-center gap-3">
                <div class="size-10 rounded-xl bg-azul-50 text-azul-800 flex items-center justify-center"><i data-lucide="user-round" class="size-5"></i></div>
                <div>
                    <div class="flex items-center gap-2 flex-wrap">
                        <h2 class="text-xl font-bold text-azul-950">{{ $persona->nombre }}</h2>
                        <span class="px-2 py-0.5 rounded-full text-xs font-semibold {{ $persona->activo ? 'bg-emerald-50 text-emerald-700' : 'bg-gray-100 text-gray-500' }}">{{ $persona->activo ? 'Activo' : 'Inactivo' }}</span>
                    </div>
                    <p class="text-xs text-gray-500 mt-0.5">{{ $persona->cargosTexto() }}</p>
                </div>
            </div>
            <div class="flex items-center gap-2">
                <a href="{{ route('reciclaje.personal.edit', $persona) }}" class="inline-flex items-center gap-2 bg-azul-800 hover:bg-oro-500 text-white text-sm font-semibold px-4 py-2 rounded-lg"><i data-lucide="pencil" class="size-4"></i> Editar</a>
                <a href="{{ route('reciclaje.personal.index') }}" class="inline-flex items-center gap-2 border border-gray-300 hover:bg-gray-50 text-sm px-4 py-2 rounded-lg"><i data-lucide="arrow-left" class="size-4"></i> Volver</a>
            </div>
        </div>
    </x-slot>

    <div class="max-w-6xl mx-auto space-y-5">
        <div class="grid lg:grid-cols-[1.1fr_1.9fr] gap-5">
            <div class="bg-white rounded-xl shadow p-6">
                <h3 class="text-sm font-bold uppercase text-azul-800 mb-4">Datos del personal</h3>
                <dl class="space-y-4 text-sm">
                    <div><dt class="text-xs uppercase text-gray-400 font-semibold">Nombre</dt><dd class="font-medium text-gray-800 mt-0.5">{{ $persona->nombre }}</dd></div>
                    <div><dt class="text-xs uppercase text-gray-400 font-semibold">Cargos</dt><dd class="font-medium text-gray-800 mt-0.5">{{ $persona->cargosTexto() }}</dd></div>
                    <div><dt class="text-xs uppercase text-gray-400 font-semibold">Cédula</dt><dd class="font-mono text-gray-800 mt-0.5">{{ $persona->cedula ?: '—' }}</dd></div>
                    <div><dt class="text-xs uppercase text-gray-400 font-semibold">Teléfono</dt><dd class="text-gray-800 mt-0.5">{{ $persona->telefono ?: '—' }}</dd></div>
                    <div><dt class="text-xs uppercase text-gray-400 font-semibold">Correo</dt><dd class="text-gray-800 mt-0.5 break-all">{{ $persona->email ?: '—' }}</dd></div>
                    <div><dt class="text-xs uppercase text-gray-400 font-semibold">Registrado</dt><dd class="text-gray-800 mt-0.5">{{ optional($persona->created_at)->format('d/m/Y H:i') ?: '—' }}</dd></div>
                </dl>

                @if(\App\Support\Reciclaje::esJefe())
                    <div class="border-t mt-5 pt-5">
                        <form action="{{ route('reciclaje.personal.destroy', $persona) }}" method="POST" data-confirm="¿Eliminar este registro? Si tiene historial, el sistema lo conservará como inactivo.">
                            @csrf @method('DELETE')
                            <button class="inline-flex items-center gap-2 text-sm font-semibold text-red-600 hover:text-red-700"><i data-lucide="trash-2" class="size-4"></i> {{ $totalUsos > 0 ? 'Desactivar / proteger historial' : 'Eliminar registro' }}</button>
                        </form>
                    </div>
                @endif
            </div>

            <div class="space-y-5">
                <div class="bg-white rounded-xl shadow p-6">
                    <div class="flex items-center justify-between gap-3 mb-4">
                        <h3 class="text-sm font-bold uppercase text-azul-800">Uso dentro del sistema</h3>
                        <span class="text-xs text-gray-500">{{ $totalUsos }} referencia(s)</span>
                    </div>
                    <div class="grid sm:grid-cols-3 gap-3">
                        @php
                            $tarjetasUso = [
                                ['Boletas', $usos['boletas'], 'file-text'],
                                ['Informe Estañones', $usos['informes'], 'clipboard-check'],
                                ['Despachos', $usos['despachos'], 'truck'],
                                ['Órdenes', $usos['ordenes'], 'clipboard-list'],
                                ['Solventes', $usos['solventes'], 'fuel'],
                                ['Pintura', $usos['pintura'], 'paint-bucket'],
                                ['Insumos', $usos['insumos'], 'package-2'],
                                ['Desechos', $usos['desechos'], 'trash-2'],
                                ['Pichingas', $usos['pichingas'], 'washing-machine'],
                            ];
                        @endphp
                        @foreach($tarjetasUso as [$titulo,$cantidad,$icono])
                            <div class="border rounded-lg p-3 flex items-center gap-3">
                                <div class="size-9 rounded-lg bg-azul-50 text-azul-800 flex items-center justify-center shrink-0"><i data-lucide="{{ $icono }}" class="size-4"></i></div>
                                <div><div class="text-xs text-gray-500">{{ $titulo }}</div><div class="font-bold text-azul-950">{{ $cantidad }}</div></div>
                            </div>
                        @endforeach
                    </div>
                    @if($totalUsos > 0)
                        <div class="mt-4 rounded-lg bg-amber-50 border border-amber-100 text-amber-800 px-4 py-3 text-xs">
                            Este registro tiene trazabilidad histórica. El sistema evita borrarlo definitivamente para no perder referencias de documentos anteriores.
                        </div>
                    @endif
                </div>

                <div class="bg-white rounded-xl shadow p-6">
                    <h3 class="text-sm font-bold uppercase text-azul-800 mb-4">Actividad reciente</h3>
                    <div class="divide-y">
                        @forelse($actividad as $a)
                            <div class="py-3 first:pt-0 last:pb-0 flex items-start justify-between gap-4">
                                <div class="min-w-0">
                                    <div class="flex items-center gap-2 flex-wrap"><span class="text-xs font-semibold text-azul-800">{{ $a['modulo'] }}</span><span class="text-xs text-gray-400">{{ optional($a['fecha'])->format('d/m/Y') ?: '—' }}</span></div>
                                    <div class="text-sm text-gray-700 mt-0.5 truncate">{{ $a['detalle'] }}</div>
                                </div>
                                @if($a['url'])<a href="{{ $a['url'] }}" class="text-xs font-semibold text-azul-800 hover:text-oro-700 shrink-0">Ver</a>@endif
                            </div>
                        @empty
                            <div class="py-8 text-center text-gray-400 text-sm">Esta persona todavía no tiene movimientos relacionados.</div>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>
    </div>
</x-reciclaje.pagina>
