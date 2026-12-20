<x-reciclaje.pagina titulo="Etiquetas" activo="rec-etiquetas">
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <div class="flex items-center gap-2"><i data-lucide="tag" class="size-5 text-azul-800"></i><h2 class="text-xl font-bold text-azul-950">Etiquetas de Lote</h2></div>
        </div>
    </x-slot>
    <div class="bg-white rounded-xl shadow p-6">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead><tr class="text-left text-xs uppercase text-gray-500 border-b">
                    <th class="py-2 pr-3">N.° Lote</th><th class="py-2 pr-3">OT</th><th class="py-2 pr-3">Calibre</th>
                    <th class="py-2 pr-3">Fecha</th><th class="py-2">Acciones</th>
                </tr></thead>
                <tbody>
                @forelse ($etiquetas as $e)
                    <tr class="border-b last:border-0">
                        <td class="py-2.5 pr-3 font-mono text-xs">{{ $e->numero_lote ?? '—' }}</td>
                        <td class="py-2.5 pr-3 font-mono text-xs">{{ $e->codigo_ot ?? ($e->ordenTrabajo->numero ?? '—') }}</td>
                        <td class="py-2.5 pr-3 font-bold text-azul-950">{{ $e->calibre ?? '—' }}</td>
                        <td class="py-2.5 pr-3 text-gray-500">{{ optional($e->fecha_entrega)->format('d/m/Y') }}</td>
                        <td class="py-2.5">
                            <div class="flex items-center gap-3">
                                <a href="{{ route('reciclaje.etiquetas.show', $e) }}" class="inline-flex items-center gap-1 text-xs font-semibold text-azul-800 hover:text-oro-700"><i data-lucide="eye" class="size-3.5"></i> Ver</a>
                                <a href="{{ route('reciclaje.etiquetas.edit', $e) }}" class="inline-flex items-center gap-1 text-xs font-semibold text-gray-500 hover:text-azul-800"><i data-lucide="pencil" class="size-3.5"></i> Calibre</a>
                                <a href="{{ route('reciclaje.pdf.etiqueta', $e) }}" target="_blank" class="inline-flex items-center gap-1 text-xs font-semibold text-gray-500 hover:text-azul-800"><i data-lucide="printer" class="size-3.5"></i> PDF</a>
                                @if(\App\Support\Reciclaje::esJefe())<form action="{{ route('reciclaje.etiquetas.destroy', $e) }}" method="POST" data-confirm="¿Eliminar?">@csrf @method('DELETE')<button class="inline-flex items-center text-xs font-semibold text-red-500 hover:text-red-700"><i data-lucide="trash-2" class="size-3.5"></i></button></form>@endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="py-8 text-center text-gray-400">No hay etiquetas todavía.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $etiquetas->links() }}</div>
    </div>
</x-reciclaje.pagina>
