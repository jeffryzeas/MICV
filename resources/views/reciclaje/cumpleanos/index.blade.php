<x-reciclaje.pagina titulo="Cumpleaños" activo="rec-cumpleanos">
    @php
        [$waListo, $waMotivo] = $whatsapp;
        $meses = ['', 'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
    @endphp
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <div class="flex items-center gap-2"><i data-lucide="cake" class="size-5 text-pink-500"></i><h2 class="text-xl font-bold text-azul-950">Cumpleaños</h2></div>
                <p class="mt-1 text-sm text-gray-500">Personal y contactos de clientes. Felicite por WhatsApp con un toque o copie el texto para mandarlo como SMS.</p>
            </div>
            <span class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-semibold {{ $perfil->cumple_activo ? 'bg-pink-100 text-pink-800' : 'bg-gray-100 text-gray-600' }}">
                <i data-lucide="{{ $perfil->cumple_activo ? 'party-popper' : 'bell-off' }}" class="size-3.5"></i>
                {{ $perfil->cumple_activo ? 'Felicitación automática a las '.$perfil->cumple_hora : 'Felicitación automática apagada' }}
            </span>
        </div>
    </x-slot>

    <div class="grid gap-4 sm:grid-cols-3">
        <div class="rounded-xl bg-white p-5 shadow"><div class="text-xs font-semibold uppercase text-gray-400">Hoy</div><div class="mt-1 text-2xl font-bold text-pink-600">{{ $deHoy->count() }}</div></div>
        <div class="rounded-xl bg-white p-5 shadow"><div class="text-xs font-semibold uppercase text-gray-400">Próximos 30 días</div><div class="mt-1 text-2xl font-bold text-azul-950">{{ $proximos->count() }}</div></div>
        <div class="rounded-xl bg-white p-5 shadow"><div class="text-xs font-semibold uppercase text-gray-400">Personas con fecha</div><div class="mt-1 text-2xl font-bold text-azul-950">{{ $personas->count() }}</div>
            @if($sinFecha)<a href="{{ route('reciclaje.personal.index') }}" class="mt-1 block text-xs text-amber-700 hover:underline">{{ $sinFecha }} del personal sin fecha de nacimiento</a>@endif</div>
    </div>

    <div class="flex flex-wrap items-center gap-3 rounded-xl border px-4 py-3 text-sm {{ $waListo ? 'border-emerald-200 bg-emerald-50 text-emerald-900' : 'border-amber-200 bg-amber-50 text-amber-900' }}">
        <i data-lucide="{{ $waListo ? 'circle-check' : 'triangle-alert' }}" class="size-5 shrink-0"></i>
        <div class="flex-1"><b>WhatsApp:</b> {{ $waMotivo }} @unless($waListo)<span class="block text-xs opacity-80">Mientras tanto use «Copiar» para mandar la felicitación como SMS.</span>@endunless</div>
        @if(!$waListo && auth()->user()->esAdmin())
            <form method="POST" action="{{ route('reciclaje.avisos.plantillas') }}">@csrf<button class="inline-flex items-center gap-2 rounded-lg bg-emerald-600 px-3 py-2 text-xs font-semibold text-white hover:bg-emerald-700"><i data-lucide="sparkles" class="size-4"></i> Crear plantillas en Meta</button></form>
        @endif
    </div>

    @php
        $tarjeta = function ($p, $destacar = false) {
            return view('reciclaje.cumpleanos._persona', ['p' => $p, 'destacar' => $destacar])->render();
        };
    @endphp

    @if($deHoy->isNotEmpty())
        <div class="rounded-xl border-2 border-pink-200 bg-gradient-to-br from-pink-50 to-amber-50 p-5 shadow dark:from-transparent dark:to-transparent">
            <h3 class="mb-3 flex items-center gap-2 text-sm font-bold uppercase text-pink-700"><i data-lucide="party-popper" class="size-4"></i> ¡Hoy cumplen años!</h3>
            <div class="grid gap-3 md:grid-cols-2">@foreach($deHoy as $p){!! $tarjeta($p, true) !!}@endforeach</div>
        </div>
    @endif

    <div class="grid gap-5 lg:grid-cols-3">
        <div class="space-y-4 lg:col-span-2">
            <div class="rounded-xl bg-white p-5 shadow">
                <h3 class="mb-3 flex items-center gap-2 text-sm font-bold uppercase text-azul-800"><i data-lucide="calendar-days" class="size-4"></i> Próximos 30 días</h3>
                @if($proximos->isEmpty())
                    <p class="py-6 text-center text-sm text-gray-400">Nadie cumple años en los próximos 30 días.</p>
                @else
                    <div class="grid gap-3 md:grid-cols-2">@foreach($proximos as $p){!! $tarjeta($p) !!}@endforeach</div>
                @endif
            </div>
            <div class="rounded-xl bg-white p-5 shadow">
                <h3 class="mb-3 flex items-center gap-2 text-sm font-bold uppercase text-azul-800"><i data-lucide="calendar-range" class="size-4"></i> Todo el año</h3>
                <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                    @for($m = 1; $m <= 12; $m++)
                        @php $lista = ($porMes[$m] ?? collect())->sortBy(fn ($p) => $p['fecha']->format('d')); @endphp
                        <div class="rounded-lg border {{ $m === $hoy->month ? 'border-pink-300 bg-pink-50/50' : 'border-gray-200' }} p-3">
                            <div class="mb-1.5 flex items-center justify-between text-xs font-bold uppercase {{ $m === $hoy->month ? 'text-pink-700' : 'text-azul-800' }}">{{ $meses[$m] }}<span class="font-normal text-gray-400">{{ $lista->count() }}</span></div>
                            @forelse($lista as $p)
                                <div class="flex justify-between gap-2 text-sm"><span class="truncate text-gray-800">{{ $p['nombre'] }}</span><span class="shrink-0 tabular-nums text-gray-500">{{ $p['fecha']->format('d') }}</span></div>
                            @empty
                                <div class="text-xs text-gray-300">—</div>
                            @endforelse
                        </div>
                    @endfor
                </div>
            </div>
        </div>

        <div class="space-y-4">
            <form method="POST" action="{{ route('reciclaje.cumpleanos.guardar') }}" class="space-y-4 rounded-xl bg-white p-5 shadow">
                @csrf @method('PUT')
                <h3 class="flex items-center gap-2 border-b pb-2 text-sm font-bold uppercase text-azul-800"><i data-lucide="settings-2" class="size-4"></i> Felicitación</h3>
                <label class="flex items-start gap-3 rounded-lg border border-gray-200 p-3">
                    <input type="checkbox" name="cumple_activo" value="1" class="mt-0.5" @checked($perfil->cumple_activo)>
                    <span><b class="text-sm text-gray-900">Felicitar solo por WhatsApp</b><span class="block text-xs text-gray-500">El día del cumpleaños, a la hora elegida, una vez por año.</span></span>
                </label>
                <div><label class="mb-1 block text-xs font-medium text-gray-500">Hora</label><input type="time" name="cumple_hora" value="{{ $perfil->cumple_hora }}" class="w-full" required></div>
                <label class="flex items-center gap-2 text-sm text-gray-700"><input type="checkbox" name="cumple_avisar_jefe" value="1" @checked($perfil->cumple_avisar_jefe)> Mostrar los cumpleaños del día en el panel y el PDF del día</label>
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-500">Texto para SMS / copiar</label>
                    <textarea name="cumple_mensaje" rows="5" maxlength="700" class="w-full text-sm" placeholder="{{ str_replace('\n', "\n", \App\Models\Reciclaje\PerfilNegocio::CUMPLE_MENSAJE) }}">{{ $perfil->cumple_mensaje }}</textarea>
                    <p class="mt-1 text-xs text-gray-400">Use <code>{nombre}</code> y <code>{negocio}</code>. Por WhatsApp sale la plantilla aprobada por Meta (Meta no deja cambiar el texto sin aprobarlo de nuevo).</p>
                </div>
                <div class="flex justify-end"><button class="inline-flex items-center gap-2 rounded-lg bg-oro-500 px-5 py-2.5 text-sm font-semibold text-white hover:bg-oro-700"><i data-lucide="save" class="size-4"></i> Guardar</button></div>
            </form>

            <div class="rounded-xl bg-white p-5 shadow">
                <h3 class="mb-3 flex items-center gap-2 text-sm font-bold uppercase text-azul-800"><i data-lucide="history" class="size-4"></i> Felicitaciones enviadas</h3>
                @forelse($avisos as $a)
                    <div class="flex items-start justify-between gap-2 border-b py-2 text-sm last:border-0">
                        <div class="min-w-0"><div class="truncate font-semibold text-gray-900">{{ $a->nombre }}</div><div class="text-xs text-gray-400">{{ $a->created_at->format('d/m/Y H:i') }} · {{ $a->usuario?->name ?? 'Automático' }}</div>
                            @if($a->estado === 'fallido')<div class="text-xs text-red-600">{{ $a->detalle }}</div>@endif</div>
                        <x-reciclaje.badge :color="$a->estado === 'enviado' ? 'green' : ($a->estado === 'fallido' ? 'red' : 'amber')">{{ ['enviado' => 'Enviada', 'fallido' => 'No salió', 'pendiente' => 'Pendiente'][$a->estado] ?? $a->estado }}</x-reciclaje.badge>
                    </div>
                @empty
                    <p class="py-4 text-center text-sm text-gray-400">Todavía no hay felicitaciones.</p>
                @endforelse
            </div>
        </div>
    </div>

    @push('scripts')
        <script>
            document.addEventListener('click', function (e) {
                const b = e.target.closest('[data-copiar-cumple]');
                if (!b) return;
                navigator.clipboard.writeText(b.dataset.copiarCumple).then(function () {
                    const t = b.innerHTML; b.textContent = '¡Copiado!'; setTimeout(function () { b.innerHTML = t; if (window.lucide) lucide.createIcons(); }, 1500);
                });
            });
        </script>
    @endpush
</x-reciclaje.pagina>
