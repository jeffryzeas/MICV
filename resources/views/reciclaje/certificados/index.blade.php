<x-reciclaje.pagina titulo="Certificados" activo="rec-certificados">
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <div class="flex items-center gap-2"><i data-lucide="award" class="size-5 text-azul-800"></i><h2 class="text-xl font-bold text-azul-950">Certificados</h2></div>
        </div>
    </x-slot>
    <div class="bg-white rounded-xl shadow p-6">
        <form method="GET" class="flex flex-wrap items-center gap-2 mb-4">
            <div class="relative flex-1 min-w-[200px]">
                <i data-lucide="search" class="absolute left-3 top-2.5 size-4 text-gray-400"></i>
                <input type="text" name="q" value="{{ request('q') }}" placeholder="Buscar por consecutivo, código, cliente o lote..." class="w-full rounded-lg border-gray-300 pl-9 text-sm focus:border-azul-600 focus:ring-azul-600">
            </div>
            
            <button class="inline-flex items-center gap-2 bg-azul-800 hover:bg-oro-500 text-white text-sm font-semibold px-4 py-2 rounded-lg"><i data-lucide="search" class="size-4"></i> Buscar</button>
            @if(request('q') || request('estado'))<a href="{{ route('reciclaje.certificados.index') }}" class="text-sm text-gray-500 hover:text-gray-700">Limpiar</a>@endif
        </form>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead><tr class="text-left text-xs uppercase text-gray-500 border-b">
                    <th class="py-2 pr-3">Consecutivo</th><th class="py-2 pr-3">Cliente</th><th class="py-2 pr-3">Lote</th>
                    <th class="py-2 pr-3">Cant.</th><th class="py-2 pr-3">Estado</th><th class="py-2">Acciones</th>
                </tr></thead>
                <tbody>
                @forelse ($certificados as $c)
                    <tr class="border-b last:border-0">
                        <td class="py-2.5 pr-3 font-mono text-xs">{{ $c->consecutivo }}</td>
                        <td class="py-2.5 pr-3">{{ $c->cliente ?? '—' }}</td>
                        <td class="py-2.5 pr-3 font-mono text-xs text-gray-500">{{ $c->lote ?? '—' }}</td>
                        <td class="py-2.5 pr-3 text-center">{{ $c->cantidad ?? '—' }}</td>
                        <td class="py-2.5 pr-3"><span class="px-2 py-0.5 rounded-full text-xs font-semibold {{ $c->estado === 'emitido' ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700' }}">{{ $c->estado === 'emitido' ? 'Finalizado' : 'Pendiente' }}</span></td>
                        <td class="py-2.5">
                            <div class="flex items-center gap-3">
                                <a href="{{ route('reciclaje.certificados.show', $c) }}" class="inline-flex items-center gap-1 text-xs font-semibold text-azul-800 hover:text-oro-700"><i data-lucide="eye" class="size-3.5"></i> Ver</a>
                                <a href="{{ route('reciclaje.pdf.certificado', $c) }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1 text-xs font-semibold text-gray-500 hover:text-azul-800"><i data-lucide="printer" class="size-3.5"></i> PDF</a>
                                @if(\App\Support\Reciclaje::esJefe())<form action="{{ route('reciclaje.certificados.destroy', $c) }}" method="POST" data-confirm="¿Eliminar?">@csrf @method('DELETE')<button class="inline-flex items-center text-xs font-semibold text-red-500 hover:text-red-700"><i data-lucide="trash-2" class="size-3.5"></i></button></form>@endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-8 text-center text-gray-400">No hay certificados todavía.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $certificados->links() }}</div>
    </div>
</x-reciclaje.pagina>
