<x-reciclaje.pagina :titulo="'Certificado '.($certificado->consecutivo ?? '')" activo="rec-certificados">
    <x-slot name="header">
        <div class="flex items-center justify-between flex-wrap gap-3">
            <div class="flex items-center gap-3">
                <h2 class="font-bold text-xl text-azul-950 leading-tight">Certificado {{ $certificado->consecutivo }}</h2>
                <span class="px-3 py-1 rounded-full text-xs font-bold {{ $certificado->estado === 'emitido' ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700' }}">{{ $certificado->estado === 'emitido' ? 'FINALIZADO' : 'PENDIENTE' }}</span>
            </div>
            <div class="space-x-2">
                <a href="{{ route('reciclaje.pdf.certificado', $certificado) }}" target="_blank" rel="noopener" class="inline-flex items-center gap-2 px-4 py-2 bg-azul-800 hover:bg-oro-500 text-white rounded-lg text-sm font-semibold"><i data-lucide="printer" class="size-4"></i> Imprimir PDF</a>
                <a href="{{ route('reciclaje.certificados.edit',$certificado) }}" class="inline-flex items-center gap-2 px-4 py-2 border border-gray-300 rounded-lg hover:bg-gray-50 text-sm font-semibold"><i data-lucide="pencil" class="size-4"></i> Editar certificado</a>
                <a href="{{ route('reciclaje.certificados.index') }}" class="px-4 py-2 bg-white border border-gray-300 rounded-lg hover:bg-gray-50 text-sm">Volver</a>
            </div>
        </div>
    </x-slot>
    <div class="py-8"><div class="max-w-3xl mx-auto sm:px-6 lg:px-8">
        <div class="bg-white rounded-xl shadow-sm p-8 border-t-4 border-blue-600">
            <div class="text-center mb-6">
                <h3 class="text-lg font-bold text-blue-900">CERTIFICADO DE REACONDICIONAMIENTO</h3>
                <p class="text-sm text-gray-500">{{ mb_strtoupper((string) ($perfil->nombre ?? '')) }}</p>
                <div class="mt-2"><x-reciclaje.badge :color="$certificado->estado === 'emitido' ? 'green' : 'amber'">{{ ucfirst($certificado->estado) }}</x-reciclaje.badge></div>
            </div>
            <dl class="grid md:grid-cols-2 gap-4 text-sm mb-6">
                <div><dt class="text-gray-500">Código</dt><dd class="font-medium font-mono">{{ $certificado->codigo ?? '—' }}</dd></div>
                <div><dt class="text-gray-500">Consecutivo</dt><dd class="font-medium font-mono">{{ $certificado->consecutivo }}</dd></div>
                <div><dt class="text-gray-500">Cliente</dt><dd class="font-medium">{{ $certificado->cliente ?? '—' }}</dd></div>
                <div><dt class="text-gray-500">Orden de Trabajo</dt><dd class="font-medium">{{ $certificado->ordenTrabajo->numero ?? '—' }}</dd></div>
                <div><dt class="text-gray-500">Lote</dt><dd class="font-medium">{{ $certificado->lote ?? '—' }}</dd></div>
                <div><dt class="text-gray-500">Fecha de entrega</dt><dd class="font-medium">{{ optional($certificado->fecha_entrega)->format('d/m/Y') }}</dd></div>
            </dl>
            <table class="min-w-full text-sm mb-6 border rounded">
                <thead class="bg-blue-50 text-blue-800"><tr><th class="px-3 py-2 text-left">Tipo</th><th class="px-3 py-2">Capacidad</th><th class="px-3 py-2">Cantidad</th></tr></thead>
                <tbody><tr><td class="px-3 py-2">{{ $certificado->tipo_envase }}</td><td class="px-3 py-2 text-center">{{ $certificado->capacidad }}</td><td class="px-3 py-2 text-center font-medium">{{ $certificado->cantidad ?? '—' }}@if($certificado->cantidad_comentario)<div class="text-xs text-gray-500 mt-0.5">{{ $certificado->cantidad_comentario }}</div>@endif</td></tr></tbody>
            </table>
            <p class="text-sm text-gray-600 italic mb-6">{{ $certificado->declaracion }}</p>
            <div class="grid md:grid-cols-3 gap-4 text-sm text-center pt-6 border-t">
                <div><div class="border-t border-gray-400 pt-1 mt-8">&nbsp;</div><span class="text-gray-500">Inspector de Calidad</span></div>
                <div><div class="border-t border-gray-400 pt-1 mt-8">&nbsp;</div><span class="text-gray-500">Gerente General</span></div>
                <div><div class="border-t border-gray-400 pt-1 mt-8">&nbsp;</div><span class="text-gray-500">Recibido por el Cliente</span></div>
            </div>
        </div>
    </div></div>
</x-reciclaje.pagina>
