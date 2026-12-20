{{-- Tarjeta de una persona que cumple años --}}
<div class="flex items-start gap-3 rounded-xl border {{ $destacar ? 'border-pink-200 bg-white' : 'border-gray-200' }} p-3">
    <div class="grid size-12 shrink-0 place-items-center rounded-xl {{ $p['dias'] === 0 ? 'bg-pink-500 text-white' : 'bg-azul-50 text-azul-800' }}">
        <div class="text-center leading-none"><div class="text-lg font-bold">{{ $p['proximo']->format('d') }}</div><div class="text-[10px] uppercase">{{ $p['proximo']->locale('es')->isoFormat('MMM') }}</div></div>
    </div>
    <div class="min-w-0 flex-1">
        <div class="flex flex-wrap items-center gap-x-2">
            <span class="font-semibold text-gray-900">{{ $p['nombre'] }}</span>
            <span class="text-xs text-gray-400">cumple {{ $p['cumple'] }}</span>
        </div>
        <div class="truncate text-xs text-gray-500">{{ $p['tipo'] === 'personal' ? 'Personal' : 'Cliente' }} · {{ $p['detalle'] }}</div>
        <div class="text-xs {{ $p['dias'] === 0 ? 'font-semibold text-pink-600' : 'text-gray-500' }}">
            {{ $p['dias'] === 0 ? '¡Hoy!' : ($p['dias'] === 1 ? 'Mañana' : 'En '.$p['dias'].' días') }}
            @if($p['telefono']) · {{ $p['telefono'] }} @else · <span class="text-amber-600">sin teléfono</span> @endif
        </div>
        <div class="mt-2 flex flex-wrap gap-2">
            @if($p['felicitado'])
                <span class="inline-flex items-center gap-1 rounded-lg bg-emerald-50 px-2.5 py-1.5 text-xs font-semibold text-emerald-700"><i data-lucide="check" class="size-3.5"></i> Ya felicitado</span>
            @elseif($p['dias'] === 0 && $p['telefono'])
                <form method="POST" action="{{ route('reciclaje.cumpleanos.felicitar') }}" data-confirm="¿Enviar la felicitación por WhatsApp a {{ $p['nombre'] }}?">@csrf
                    <input type="hidden" name="tipo" value="{{ $p['tipo'] }}"><input type="hidden" name="id" value="{{ $p['id'] }}">
                    <button class="inline-flex items-center gap-1.5 rounded-lg bg-emerald-600 px-2.5 py-1.5 text-xs font-semibold text-white hover:bg-emerald-700"><i data-lucide="send" class="size-3.5"></i> Felicitar por WhatsApp</button>
                </form>
            @endif
            <button type="button" data-copiar-cumple="{{ $p['texto'] }}" class="inline-flex items-center gap-1.5 rounded-lg border border-gray-300 px-2.5 py-1.5 text-xs font-semibold text-gray-700 hover:bg-gray-50"><i data-lucide="copy" class="size-3.5"></i> Copiar SMS</button>
        </div>
    </div>
</div>
