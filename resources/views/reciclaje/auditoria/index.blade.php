<x-reciclaje.pagina titulo="Auditoría" activo="rec-auditoria">
    <x-slot name="header"><div class="flex items-center gap-2"><i data-lucide="history" class="size-5 text-azul-800"></i><h2 class="text-xl font-bold text-azul-950">Auditoría / Bitácora</h2></div></x-slot>

    <div class="bg-white rounded-xl shadow p-6">
        <form method="GET" class="flex flex-wrap items-end gap-3 mb-4">
            <div>
                <label class="block text-xs font-medium text-gray-500 mb-1">Usuario</label>
                <input type="text" name="usuario" value="{{ request('usuario') }}" class="rounded-lg border-gray-300 text-sm focus:border-azul-600 focus:ring-azul-600">
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-500 mb-1">Módulo</label>
                <select name="modulo" class="rounded-lg border-gray-300 text-sm focus:border-azul-600 focus:ring-azul-600">
                    <option value="">Todos</option>
                    @foreach ($modulos as $m)<option value="{{ $m }}" @selected(request('modulo') === $m)>{{ $m }}</option>@endforeach
                </select>
            </div>
            <button class="inline-flex items-center gap-2 bg-azul-800 hover:bg-oro-500 text-white text-sm font-semibold px-4 py-2 rounded-lg"><i data-lucide="filter" class="size-4"></i> Filtrar</button>
            @if(request()->hasAny(['usuario','modulo']))<a href="{{ route('reciclaje.auditoria.index') }}" class="text-sm text-gray-500 hover:text-gray-700">Limpiar</a>@endif
        </form>

        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead><tr class="text-left text-xs uppercase text-gray-500 border-b"><th class="py-2 pr-3">Fecha/Hora</th><th class="py-2 pr-3">Usuario</th><th class="py-2 pr-3">Acción</th><th class="py-2 pr-3">Módulo</th><th class="py-2 pr-3">Referencia</th><th class="py-2">IP</th></tr></thead>
                <tbody>
                @forelse ($registros as $r)
                    <tr class="border-b last:border-0">
                        <td class="py-2 pr-3 text-gray-500 whitespace-nowrap">{{ $r->created_at?->format('d/m/Y h:i A') }}</td>
                        <td class="py-2 pr-3 font-mono text-xs">{{ $r->usuario ?? '—' }}</td>
                        <td class="py-2 pr-3">{{ ucfirst($r->accion) }}</td>
                        <td class="py-2 pr-3">{{ $r->modulo ?? '—' }}</td>
                        <td class="py-2 pr-3 font-mono text-xs text-gray-500">{{ $r->referencia ?? '—' }}</td>
                        <td class="py-2 text-xs text-gray-400">{{ $r->ip ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-8 text-center text-gray-400">Sin movimientos registrados.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $registros->links() }}</div>
    </div>
</x-reciclaje.pagina>
