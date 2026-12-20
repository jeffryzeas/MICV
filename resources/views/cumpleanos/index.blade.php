@php
    $card = 'rounded-xl bg-white shadow-sm ring-1 ring-gray-900/5';
    $meses = ['', 'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
    [$waListo, $waMotivo] = $whatsapp;
@endphp
<x-layout titulo="Cumpleaños" activo="cumpleanos">

    {{-- Encabezado --}}
    <section class="{{ $card }} p-5 mb-5">
        <div class="flex flex-col lg:flex-row lg:items-center gap-4 justify-between">
            <div>
                <h2 class="text-xl font-bold text-azul-950 flex items-center gap-2"><x-icono name="cake" class="size-5 text-pink-500" /> Cumpleaños</h2>
                <p class="text-sm text-gray-500 mt-1">De las personas de los CV, según la fecha de nacimiento de su ficha.
                    @if($esAdmin) Felicite por WhatsApp con un toque o copie el texto para mandarlo como SMS. @else Copie el texto para felicitarlas por SMS. @endif</p>
            </div>
            <form method="GET" class="flex gap-2 w-full lg:w-[360px]">
                @if($mes)<input type="hidden" name="mes" value="{{ $mes }}">@endif
                <input name="q" value="{{ $q }}" placeholder="Buscar persona o documento" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-azul-800 focus:outline-none">
                <button class="rounded-lg bg-azul-800 hover:bg-azul-950 px-4 text-white" aria-label="Buscar"><x-icono name="search" class="size-4" /></button>
            </form>
        </div>
    </section>

    {{-- Números --}}
    <div class="grid gap-4 grid-cols-2 lg:grid-cols-4 mb-5">
        <div class="{{ $card }} p-4"><div class="text-xs font-semibold uppercase text-gray-400">Hoy</div><div class="mt-1 text-2xl font-bold text-pink-600">{{ $deHoy->count() }}</div></div>
        <div class="{{ $card }} p-4"><div class="text-xs font-semibold uppercase text-gray-400">Próximos 30 días</div><div class="mt-1 text-2xl font-bold text-azul-950">{{ $proximos->count() }}</div></div>
        <div class="{{ $card }} p-4"><div class="text-xs font-semibold uppercase text-gray-400">Este mes</div><div class="mt-1 text-2xl font-bold text-azul-950">{{ ($porMes[$hoy->month] ?? collect())->count() }}</div></div>
        <div class="{{ $card }} p-4"><div class="text-xs font-semibold uppercase text-gray-400">Con fecha de nacimiento</div><div class="mt-1 text-2xl font-bold text-azul-950">{{ $personas->count() }}</div>
            @if($sinFecha)<div class="mt-0.5 text-xs text-amber-700">{{ $sinFecha }} {{ $sinFecha === 1 ? 'ficha' : 'fichas' }} sin fecha</div>@endif</div>
    </div>

    @if($esAdmin)
        <div class="mb-5 flex flex-wrap items-center gap-3 rounded-xl border px-4 py-3 text-sm {{ $waListo ? 'border-emerald-200 bg-emerald-50 text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-200' : 'border-amber-200 bg-amber-50 text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200' }}">
            <x-icono :name="$waListo ? 'circle-check' : 'triangle-alert'" class="size-5 shrink-0" />
            <div class="flex-1"><b>WhatsApp:</b> {{ $waMotivo }} @unless($waListo)<span class="block text-xs opacity-80">Mientras tanto use «Copiar SMS».</span>@endunless</div>
            @if(!$waListo && !\App\Models\WhatsApp\Plantilla::where('nombre', \App\Models\WhatsApp\Plantilla::SISTEMA['cumple'])->exists() && \App\Models\WhatsApp\Cuenta::actual()->conectada())
                <form method="POST" action="{{ route('whatsapp.plantillas.sistema', 'cumple') }}">@csrf<button class="inline-flex items-center gap-2 rounded-lg bg-emerald-600 px-3 py-2 text-xs font-semibold text-white hover:bg-emerald-700"><x-icono name="sparkles" class="size-4" /> Crear plantilla en Meta</button></form>
            @endif
        </div>
    @endif

    {{-- Hoy --}}
    @if($deHoy->isNotEmpty())
        <section class="mb-5 rounded-xl border-2 border-pink-200 bg-gradient-to-br from-pink-50 to-amber-50 p-5 shadow-sm dark:border-pink-900 dark:from-pink-950/40 dark:to-gray-800">
            <h3 class="mb-3 flex items-center gap-2 text-sm font-bold uppercase text-pink-700 dark:text-pink-300"><x-icono name="party-popper" class="size-4" /> ¡Hoy cumplen años!</h3>
            <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">@foreach($deHoy as $p)@include('cumpleanos._persona', ['p' => $p])@endforeach</div>
        </section>
    @endif

    <div class="grid gap-5 lg:grid-cols-3">
        <div class="space-y-5 lg:col-span-2">
            @if($mes)
                {{-- Un mes completo --}}
                <section class="{{ $card }} p-5">
                    <div class="mb-3 flex items-center justify-between gap-2">
                        <h3 class="flex items-center gap-2 text-sm font-bold uppercase text-azul-800"><x-icono name="calendar-days" class="size-4" /> {{ $meses[$mes] }}</h3>
                        <a href="{{ route('cumpleanos.index', array_filter(['q' => $q])) }}" class="text-xs font-semibold text-azul-800 hover:text-oro-700">← Volver</a>
                    </div>
                    @php $lista = $porMes[$mes] ?? collect(); @endphp
                    @forelse($lista as $p)
                        <div class="flex items-center gap-3 border-b border-gray-100 py-2 text-sm last:border-0">
                            <span class="w-8 shrink-0 text-center font-bold tabular-nums {{ $p->dias === 0 ? 'text-pink-600' : 'text-azul-800' }}">{{ $p->nacimiento->format('d') }}</span>
                            <a href="{{ route('clientes.show', $p->cliente) }}" class="min-w-0 flex-1 truncate text-gray-900 hover:text-azul-800">{{ $p->nombre }}</a>
                            <span class="shrink-0 text-xs text-gray-500">{{ $p->dias === 0 ? '¡Hoy!' : 'cumple '.$p->cumple }}</span>
                            <button type="button" data-copiar-cumple="{{ $p->texto }}" class="shrink-0 rounded-lg border border-gray-300 px-2 py-1 text-xs font-semibold text-gray-700 hover:bg-gray-50" title="Copiar SMS"><x-icono name="copy" class="size-3.5" /></button>
                        </div>
                    @empty
                        <p class="py-6 text-center text-sm text-gray-400">Nadie cumple años en {{ mb_strtolower($meses[$mes]) }}.</p>
                    @endforelse
                </section>
            @else
                <section class="{{ $card }} p-5">
                    <h3 class="mb-3 flex items-center gap-2 text-sm font-bold uppercase text-azul-800"><x-icono name="calendar-days" class="size-4" /> Próximos 30 días</h3>
                    @if($proximos->isEmpty())
                        <p class="py-6 text-center text-sm text-gray-400">Nadie cumple años en los próximos 30 días.</p>
                    @else
                        <div class="grid gap-3 md:grid-cols-2">@foreach($proximos->take(40) as $p)@include('cumpleanos._persona', ['p' => $p])@endforeach</div>
                        @if($proximos->count() > 40)<p class="mt-3 text-center text-xs text-gray-400">Y {{ $proximos->count() - 40 }} más. Vea el mes completo abajo.</p>@endif
                    @endif
                </section>
            @endif

            <section class="{{ $card }} p-5">
                <h3 class="mb-3 flex items-center gap-2 text-sm font-bold uppercase text-azul-800"><x-icono name="calendar-range" class="size-4" /> Todo el año</h3>
                <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                    @for($m = 1; $m <= 12; $m++)
                        @php $lista = $porMes[$m] ?? collect(); @endphp
                        <a href="{{ route('cumpleanos.index', array_filter(['mes' => $m, 'q' => $q])) }}" class="block rounded-lg border p-3 transition hover:border-azul-800 {{ $m === $hoy->month ? 'border-pink-300 bg-pink-50/50 dark:border-pink-800 dark:bg-pink-950/30' : 'border-gray-200 dark:border-gray-700' }} {{ $mes === $m ? 'ring-2 ring-azul-800' : '' }}">
                            <div class="mb-1.5 flex items-center justify-between text-xs font-bold uppercase {{ $m === $hoy->month ? 'text-pink-700 dark:text-pink-300' : 'text-azul-800' }}">{{ $meses[$m] }}<span class="font-normal text-gray-400">{{ $lista->count() }}</span></div>
                            @forelse($lista->take(5) as $p)
                                <div class="flex justify-between gap-2 text-sm"><span class="truncate text-gray-800 dark:text-gray-200">{{ $p->nombre }}</span><span class="shrink-0 tabular-nums text-gray-500">{{ $p->nacimiento->format('d') }}</span></div>
                            @empty
                                <div class="text-xs text-gray-300">—</div>
                            @endforelse
                            @if($lista->count() > 5)<div class="mt-1 text-xs font-semibold text-azul-800">Ver los {{ $lista->count() }} →</div>@endif
                        </a>
                    @endfor
                </div>
            </section>
        </div>

        <div class="space-y-5">
            @if($esAdmin)
                <form method="POST" action="{{ route('cumpleanos.guardar') }}" class="{{ $card }} space-y-4 p-5">
                    @csrf @method('PUT')
                    <h3 class="flex items-center gap-2 border-b pb-2 text-sm font-bold uppercase text-azul-800"><x-icono name="settings-2" class="size-4" /> Felicitación</h3>
                    <label class="flex items-start gap-3 rounded-lg border border-gray-200 p-3">
                        <input type="checkbox" name="cumple_activo" value="1" class="mt-0.5 rounded" @checked($conf->cumple_activo)>
                        <span><b class="text-sm text-gray-900">Felicitar solo por WhatsApp</b><span class="block text-xs text-gray-500">El día del cumpleaños, a la hora elegida (hora de Costa Rica), una vez por año, a todas las fichas activas con teléfono.</span></span>
                    </label>
                    <div><label class="mb-1 block text-xs font-medium text-gray-500">Hora</label><input type="time" name="cumple_hora" value="{{ $conf->cumple_hora ?: '08:00' }}" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-azul-800 focus:outline-none" required></div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-500">Texto para SMS / copiar</label>
                        <textarea name="cumple_mensaje" rows="5" maxlength="700" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-azul-800 focus:outline-none" placeholder="{{ \App\Services\Cumpleanos::MENSAJE }}">{{ $conf->cumple_mensaje }}</textarea>
                        <p class="mt-1 text-xs text-gray-400">Use <code>{nombre}</code>, <code>{nombre_completo}</code> y <code>{negocio}</code>. Por WhatsApp sale la plantilla aprobada por Meta (Meta no deja cambiar ese texto sin aprobarlo de nuevo).</p>
                    </div>
                    <div class="flex justify-end"><button class="inline-flex items-center gap-2 rounded-lg bg-oro-500 px-5 py-2.5 text-sm font-semibold text-white hover:bg-oro-700"><x-icono name="save" class="size-4" /> Guardar</button></div>
                </form>

                <section class="{{ $card }} p-5">
                    <h3 class="mb-3 flex items-center gap-2 text-sm font-bold uppercase text-azul-800"><x-icono name="history" class="size-4" /> Felicitaciones enviadas</h3>
                    @forelse($enviadas as $f)
                        <div class="flex items-start justify-between gap-2 border-b border-gray-100 py-2 text-sm last:border-0">
                            <div class="min-w-0"><div class="truncate font-semibold text-gray-900">{{ $f->cliente?->nombreCorto() ?? 'Ficha eliminada' }}</div>
                                <div class="text-xs text-gray-400">{{ $f->created_at->timezone('America/Costa_Rica')->format('d/m/Y h:i a') }} · {{ $f->usuario?->name ?? 'Automático' }}</div>
                                @if($f->estado === 'fallido')<div class="text-xs text-red-600">{{ $f->detalle }}</div>@endif</div>
                            <span class="shrink-0 rounded-full px-2 py-0.5 text-[11px] font-semibold {{ $f->estado === 'enviado' ? 'bg-emerald-50 text-emerald-700' : ($f->estado === 'fallido' ? 'bg-red-50 text-red-700' : 'bg-amber-50 text-amber-700') }}">{{ ['enviado' => 'Enviada', 'fallido' => 'No salió', 'pendiente' => 'Pendiente'][$f->estado] ?? $f->estado }}</span>
                        </div>
                    @empty
                        <p class="py-4 text-center text-sm text-gray-400">Todavía no hay felicitaciones.</p>
                    @endforelse
                </section>
            @else
                <section class="{{ $card }} p-5 text-sm text-gray-600">
                    <h3 class="mb-2 flex items-center gap-2 text-sm font-bold uppercase text-azul-800"><x-icono name="message-square-text" class="size-4" /> Felicitar por SMS</h3>
                    Toque «Copiar SMS» y péguelo en un mensaje al número de la persona. El texto ya lleva su nombre y el de su negocio.
                </section>
            @endif
        </div>
    </div>

    @push('scripts')
        <script>
            document.addEventListener('click', function (e) {
                const b = e.target.closest('[data-copiar-cumple]');
                if (!b) return;
                navigator.clipboard.writeText(b.dataset.copiarCumple).then(function () {
                    const t = b.innerHTML; b.textContent = '¡Copiado!'; setTimeout(function () { b.innerHTML = t; }, 1500);
                });
            });
        </script>
    @endpush
</x-layout>
