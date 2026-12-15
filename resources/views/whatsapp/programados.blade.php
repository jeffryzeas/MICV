<x-layout titulo="WhatsApp · Programados" activo="whatsapp">
<div class="gestion wab-pagina">
    @include('whatsapp._nav')
    <x-ui.panel title="Programados ({{ $mensajes->count() }})" icon="calendar-clock" description="Se envían solos a la hora indicada (el servidor revisa cada minuto).">
        @forelse($mensajes as $m)
            <div class="wab-fila-lista">
                <x-icono name="clock" class="size-5 shrink-0 text-oro-500"/>
                <div class="min-w-0 flex-1">
                    <p class="font-semibold text-azul-950">{{ $m->contacto->nombre() }} <span class="font-normal text-gray-500">· {{ $m->contacto->numeroBonito() }}</span></p>
                    <p class="truncate text-sm text-gray-600">@if($m->plantilla)<span class="wab-badge">{{ $m->plantilla->nombre }}</span> @endif{{ \Illuminate\Support\Str::limit($m->cuerpo ?: $m->archivo_nombre, 140) }}</p>
                    <p class="text-xs text-gray-500">{{ $m->programado_para->locale('es')->isoFormat('dddd D [de] MMMM, h:mm a') }} · {{ $m->programado_para->diffForHumans() }}@if($m->usuario) · por {{ $m->usuario->name }}@endif</p>
                </div>
                <a href="{{ route('whatsapp.index', ['contacto' => $m->contacto_id]) }}" class="btn btn-sec">Ver chat</a>
                <form method="POST" action="{{ route('whatsapp.mensajes.cancelar', $m) }}" data-confirmar="¿Cancelar este envío programado?">@csrf<button class="btn btn-sec !text-red-700">Cancelar</button></form>
            </div>
        @empty
            <p class="py-6 text-center text-sm text-gray-500">No hay mensajes programados. En una conversación, toque el reloj antes de enviar.</p>
        @endforelse
    </x-ui.panel>

    @if($fallidos->isNotEmpty())
    <x-ui.panel title="No se pudieron enviar (últimos 7 días)" icon="circle-alert" class="mt-6">
        @foreach($fallidos as $m)
            <div class="wab-fila-lista">
                <x-icono name="circle-alert" class="size-5 shrink-0 text-red-500"/>
                <div class="min-w-0 flex-1">
                    <p class="font-semibold text-azul-950">{{ $m->contacto->nombre() }}</p>
                    <p class="truncate text-sm text-gray-600">{{ \Illuminate\Support\Str::limit($m->cuerpo ?: $m->archivo_nombre, 140) }}</p>
                    <p class="text-xs text-red-700">{{ $m->error }}</p>
                </div>
                <a href="{{ route('whatsapp.index', ['contacto' => $m->contacto_id]) }}" class="btn btn-sec">Ver chat</a>
                <form method="POST" action="{{ route('whatsapp.mensajes.reintentar', $m) }}">@csrf<button class="btn btn-sec">Reintentar</button></form>
            </div>
        @endforeach
    </x-ui.panel>
    @endif
</div>
</x-layout>
