@php
    $perfil = fn ($u) => \App\Http\Controllers\ChatPerfilController::datos($u)['nombre'];
    $zona = config('app.timezone');
@endphp
<x-layout titulo="Supervisión de mensajes" activo="supervision">
    <div class="mb-5 flex items-start gap-2 rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800">
        <x-icono name="shield-check" class="mt-0.5 size-5 shrink-0" />
        <p>Acceso exclusivo del administrador, en modo lectura. Cada consulta y descarga queda en la auditoría. No se puede escribir en nombre de los participantes.</p>
    </div>

    @isset($chat)
        <div class="page-heading">
            <h2 class="page-title">{{ $perfil($chat->uno) }} / {{ $perfil($chat->dos) }}</h2>
            <x-ui.button :href="route('admin.chat.supervision')" variant="secondary" icon="arrow-left">Volver a conversaciones</x-ui.button>
        </div>
        <div class="space-y-3">
            @forelse($mensajes->reverse() as $m)
                <article class="panel">
                    <div class="flex flex-wrap items-baseline justify-between gap-2">
                        <strong class="text-azul-950">{{ $perfil($m->usuario) }}</strong>
                        <small class="text-xs text-gray-500">{{ $m->created_at->timezone($zona)->format('d/m/Y h:i a') }}@if($m->editado_en) · Editado @endif</small>
                    </div>
                    <p @class(['mt-2 whitespace-pre-wrap break-words text-sm', 'italic text-gray-400' => $m->eliminado_en])>{{ $m->eliminado_en ? 'Mensaje eliminado para todos' : $m->texto }}</p>
                    @if($m->archivo && !$m->eliminado_en)
                        <x-ui.button :href="route('admin.chat.supervision.archivo', $m)" variant="secondary" icon="download" class="mt-3">{{ $m->nombre }}</x-ui.button>
                    @endif
                </article>
            @empty
                <p class="panel text-center text-gray-500">Esta conversación no tiene mensajes.</p>
            @endforelse
        </div>
        <div class="mt-4">{{ $mensajes->links() }}</div>
    @else
        <form class="toolbar">
            <label class="min-w-[260px] flex-1">Buscar
                <input class="campo" name="q" value="{{ request('q') }}" placeholder="Participante o negocio">
            </label>
            <x-ui.button type="submit" variant="secondary" icon="search">Buscar</x-ui.button>
        </form>
        <div class="table-wrap">
            <table class="tabla">
                <thead><tr><th>Conversación</th><th>Negocio</th><th>Último movimiento</th><th></th></tr></thead>
                <tbody>
                @forelse($chats as $c)
                    <tr>
                        <td class="font-semibold text-azul-950">{{ $perfil($c->uno) }} / {{ $perfil($c->dos) }}</td>
                        <td>{{ collect([$c->uno->cyber?->nombre, $c->dos->cyber?->nombre])->filter()->unique()->join(' · ') ?: '—' }}</td>
                        <td>{{ $c->updated_at->timezone($zona)->format('d/m/Y h:i a') }}</td>
                        <td class="text-right"><a class="text-sm font-semibold text-azul-800 hover:underline" href="{{ route('admin.chat.supervision.ver', $c) }}">Leer</a></td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="py-10 text-center text-gray-500">No hay conversaciones{{ request('q') ? ' con esa búsqueda' : '' }}.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $chats->links() }}</div>
    @endisset
</x-layout>
