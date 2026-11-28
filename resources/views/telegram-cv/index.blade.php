<x-telegram-cv-shell titulo="CV y mensajes por Telegram">
    <p class="text-gray-500 mb-5">Consulte los mensajes, currículums y tarjetas enviados desde Telegram del sistema.</p>
    @unless($c->lista())
        <div class="mb-5 rounded-lg border border-amber-200 bg-amber-50 text-amber-800 p-4 text-sm">
            Telegram del sistema no está conectado.
            @if(auth()->user()->esAdmin())<a class="underline" href="{{ route('admin.telegram-cv.cuenta') }}">Conectar cuenta</a>@else La administración debe conectar la cuenta.@endif
        </div>
    @endunless
    <x-form-panel titulo="Historial de envíos" icono="history">
        <div class="flex flex-wrap items-center justify-between gap-3 mb-5">
            <span class="text-sm text-gray-500">{{ $envios->total() }} registros · {{ auth()->user()->esAdmin()?'Todos los usuarios':'Su historial' }}</span>
            <x-ui.button :href="route('admin.telegram-cv.crear')" icon="plus">Nuevo envío</x-ui.button>
        </div>
        <div class="overflow-x-auto border border-gray-200 rounded-lg" role="region" aria-label="Historial de Telegram" tabindex="0">
            <table class="w-full text-left text-sm">
                <thead class="bg-gray-50 border-b border-gray-200 text-xs uppercase text-gray-500">
                    <tr><th class="px-4 py-3" scope="col">Destinatario</th><th class="px-4 py-3" scope="col">Contenido</th><th class="px-4 py-3" scope="col">Estado</th><th class="px-4 py-3" scope="col">Preparado</th><th class="px-4 py-3" scope="col">Acciones</th></tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse($envios as $e)
                        <tr>
                            <td class="px-4 py-4 min-w-[180px]"><p class="font-semibold text-azul-950">{{ $e->destinatario }}</p><p class="text-xs text-gray-500 mt-1">{{ $e->telefono }}</p><p class="text-xs text-gray-500 mt-1">ID {{ $e->destinatario_id }}</p></td>
                            <td class="px-4 py-4 min-w-[180px]">{{ $e->tipo==='tarjeta'?'Tarjeta · '.$e->candidato:($e->tipo==='cv'?'CV · '.$e->candidato:'Mensaje de texto') }}</td>
                            <td class="px-4 py-4"><span class="post-status" data-estado="{{ $e->estado }}">{{ \App\Models\TelegramCvEnvio::ESTADOS[$e->estado]??$e->estado }}</span></td>
                            <td class="px-4 py-4 whitespace-nowrap text-gray-500">{{ $e->created_at->timezone('America/Costa_Rica')->format('d/m/Y h:i A') }}</td>
                            <td class="px-4 py-4"><x-ui.button :href="route('admin.telegram-cv.ver',$e)" variant="secondary" icon="eye">Ver envío</x-ui.button></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-4 py-10 text-center text-gray-500">No hay envíos preparados.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $envios->links() }}</div>
    </x-form-panel>
</x-telegram-cv-shell>
