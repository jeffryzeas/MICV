{{-- Tarjeta de una persona que cumple años --}}
<div class="flex items-start gap-3 rounded-xl border {{ $p->dias === 0 ? 'border-pink-200 bg-white dark:border-pink-900 dark:bg-gray-800' : 'border-gray-200 dark:border-gray-700' }} p-3">
    <div class="grid size-12 shrink-0 place-items-center rounded-xl {{ $p->dias === 0 ? 'bg-pink-500 text-white' : 'bg-azul-50 text-azul-800 dark:bg-gray-700 dark:text-blue-200' }}">
        <div class="text-center leading-none"><div class="text-lg font-bold">{{ $p->proximo->format('d') }}</div><div class="text-[10px] uppercase">{{ rtrim($p->proximo->locale('es')->isoFormat('MMM'), '.') }}</div></div>
    </div>
    <div class="min-w-0 flex-1">
        <div class="flex flex-wrap items-baseline gap-x-2">
            <a href="{{ route('clientes.show', $p->cliente) }}" class="font-semibold text-gray-900 hover:text-azul-800">{{ $p->nombre }}</a>
            <span class="text-xs text-gray-400">cumple {{ $p->cumple }}</span>
        </div>
        <div class="text-xs {{ $p->dias === 0 ? 'font-semibold text-pink-600 dark:text-pink-300' : 'text-gray-500' }}">
            {{ $p->dias === 0 ? '¡Hoy!' : ($p->dias === 1 ? 'Mañana' : 'En '.$p->dias.' días') }}
            · @if($p->telefono){{ $p->telefono }}@else<span class="text-amber-600">sin teléfono</span>@endif
        </div>
        <div class="mt-2 flex flex-wrap gap-2">
            @if($p->felicitado)
                <span class="inline-flex items-center gap-1 rounded-lg bg-emerald-50 px-2.5 py-1.5 text-xs font-semibold text-emerald-700"><x-icono name="check" class="size-3.5" /> Ya felicitado</span>
            @elseif($p->dias === 0 && $p->telefono && $esAdmin)
                <form method="POST" action="{{ route('cumpleanos.felicitar', $p->cliente) }}" data-confirmar="¿Enviar la felicitación por WhatsApp a {{ $p->nombre }}?">@csrf
                    <button class="inline-flex items-center gap-1.5 rounded-lg bg-emerald-600 px-2.5 py-1.5 text-xs font-semibold text-white hover:bg-emerald-700"><x-icono name="send" class="size-3.5" /> Felicitar por WhatsApp</button>
                </form>
            @endif
            <button type="button" data-copiar-cumple="{{ $p->texto }}" class="inline-flex items-center gap-1.5 rounded-lg border border-gray-300 bg-white dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200 px-2.5 py-1.5 text-xs font-semibold text-gray-700 hover:bg-gray-50"><x-icono name="copy" class="size-3.5" /> Copiar SMS</button>
        </div>
    </div>
</div>
