<x-reciclaje.pagina titulo="Reporte diario por WhatsApp" activo="rec-avisos">
    @php
        [$waListo, $waMotivo] = $whatsapp;
        $guardados = (array) $perfil->aviso_destinos;
        $elegidos = old('personal', array_values(array_filter(array_map(fn ($x) => (int) ($x['personal_id'] ?? 0), $guardados))));
        $destinos = old('destinos', array_values(array_filter($guardados, fn ($x) => empty($x['personal_id']))));
        while (count($destinos) < 2) { $destinos[] = ['nombre' => '', 'telefono' => '']; }
        $esHoy = $fecha->isSameDay($ahora);
    @endphp
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <div class="flex items-center gap-2"><i data-lucide="message-circle" class="size-5 text-emerald-600"></i><h2 class="text-xl font-bold text-azul-950">Reporte diario al jefe por WhatsApp</h2></div>
                <p class="mt-1 text-sm text-gray-500">Cada tarde le llegan al jefe, por WhatsApp, los mismos mensajes de «Mensajes / SMS» (solo texto, sin cambiarles nada).</p>
            </div>
            <span class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-semibold {{ $perfil->aviso_activo ? 'bg-emerald-100 text-emerald-800' : 'bg-gray-100 text-gray-600' }}">
                <i data-lucide="{{ $perfil->aviso_activo ? 'bell-ring' : 'bell-off' }}" class="size-3.5"></i>
                {{ $perfil->aviso_activo ? 'Envío diario a las '.$perfil->aviso_hora : 'Envío diario apagado' }}
            </span>
        </div>
    </x-slot>

    {{-- Estado de WhatsApp --}}
    <div class="flex flex-wrap items-center gap-3 rounded-xl border px-4 py-3 text-sm {{ $waListo ? 'border-emerald-200 bg-emerald-50 text-emerald-900' : 'border-amber-200 bg-amber-50 text-amber-900' }}">
        <i data-lucide="{{ $waListo ? 'circle-check' : 'triangle-alert' }}" class="size-5 shrink-0"></i>
        <div class="flex-1"><b>WhatsApp:</b> {{ $waMotivo }}
            @unless($waListo)<span class="block text-xs opacity-80">Mientras tanto, los mensajes salen igual si el jefe escribió al WhatsApp del sistema en las últimas 24 h; si no, cópielos desde «Mensajes / SMS».</span>@endunless
        </div>
        @if(!$waListo && auth()->user()->esAdmin())
            <form method="POST" action="{{ route('reciclaje.avisos.plantillas') }}">@csrf
                <button class="inline-flex items-center gap-2 rounded-lg bg-emerald-600 px-3 py-2 text-xs font-semibold text-white hover:bg-emerald-700"><i data-lucide="sparkles" class="size-4"></i> Crear plantillas en Meta</button>
            </form>
        @endif
    </div>

    <div class="grid gap-5 lg:grid-cols-5">
        {{-- Configuración --}}
        <form method="POST" action="{{ route('reciclaje.avisos.guardar') }}" class="space-y-4 rounded-xl bg-white p-5 shadow lg:col-span-2">
            @csrf @method('PUT')
            <h3 class="flex items-center gap-2 border-b pb-2 text-sm font-bold uppercase text-azul-800"><i data-lucide="settings-2" class="size-4"></i> Envío automático</h3>
            <label class="flex items-start gap-3 rounded-lg border border-gray-200 p-3">
                <input type="checkbox" name="aviso_activo" value="1" class="mt-0.5" @checked(old('aviso_activo', $perfil->aviso_activo))>
                <span><b class="text-sm text-gray-900">Enviar el reporte todos los días</b><span class="block text-xs text-gray-500">Sale solo, a la hora que elija (hora de {{ \App\Support\Pais::de(\App\Support\Reciclaje::negocio()?->pais ?: 'CR')['nombre'] }}).</span></span>
            </label>
            <div class="grid grid-cols-2 gap-3">
                <div><label class="mb-1 block text-xs font-medium text-gray-500">Hora de envío</label><input type="time" name="aviso_hora" value="{{ old('aviso_hora', $perfil->aviso_hora) }}" class="w-full" required></div>
                <label class="flex items-end gap-2 pb-2 text-xs text-gray-600"><input type="checkbox" name="aviso_sin_movimiento" value="1" @checked(old('aviso_sin_movimiento', $perfil->aviso_sin_movimiento))> Mandarlo aunque no haya movimientos</label>
            </div>
            <div>
                <p class="mb-2 text-xs font-medium text-gray-500">¿Qué mensajes van?</p>
                @php $incluir = old('incluir', $perfil->aviso_incluir ?: array_keys(\App\Services\Reciclaje\Avisos::INCLUIR)); @endphp
                <div class="space-y-1.5">
                    @foreach(\App\Services\Reciclaje\Avisos::INCLUIR as $clave => $etiqueta)
                        <label class="flex items-center gap-2 text-sm text-gray-700"><input type="checkbox" name="incluir[]" value="{{ $clave }}" @checked(in_array($clave, $incluir, true))> {{ $etiqueta }}</label>
                    @endforeach
                </div>
            </div>
            <div>
                <p class="mb-1 text-xs font-medium text-gray-500">¿Quién lo recibe? (el número se toma de «Personal y firmantes»)</p>
                <p class="mb-2 text-[11px] text-gray-400">Si no marca a nadie, lo recibe el Gerente General.</p>
                <div class="mb-3 space-y-1.5">
                    @forelse($personal as $p)
                        <label class="flex items-center gap-2 rounded-lg border border-gray-200 px-3 py-2 text-sm dark:border-gray-700">
                            <input type="checkbox" name="personal[]" value="{{ $p['personal_id'] }}" @checked(in_array($p['personal_id'], array_map('intval', $elegidos), true))>
                            <span class="min-w-0 flex-1"><b class="text-gray-900">{{ $p['nombre'] }}</b> @if($p['jefe'])<span class="ml-1 rounded bg-oro-100 px-1.5 text-[10px] font-bold uppercase text-oro-700">Jefe</span>@endif
                                <span class="block truncate text-xs text-gray-500">{{ $p['cargo'] }} · {{ $p['telefono'] }}</span></span>
                        </label>
                    @empty
                        <p class="rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800">Nadie del personal tiene teléfono. @if(\App\Support\Reciclaje::puede('rec_personal'))<a href="{{ route('reciclaje.personal.index') }}" class="font-semibold underline">Agréguelo en Personal</a>@endif</p>
                    @endforelse
                </div>
                <p class="mb-2 text-xs font-medium text-gray-500">Otro número (opcional, con código de país)</p>
                <div class="space-y-2">
                    @foreach(array_slice($destinos, 0, 3) as $i => $x)
                        <div class="grid grid-cols-[minmax(0,1fr)_minmax(0,1.2fr)] gap-2">
                            <input type="text" name="destinos[{{ $i }}][nombre]" value="{{ $x['nombre'] ?? '' }}" placeholder="Nombre (ej. Berny)" maxlength="80" class="w-full min-w-0">
                            <input type="tel" name="destinos[{{ $i }}][telefono]" value="{{ $x['telefono'] ?? '' }}" placeholder="+506 8888 8888" maxlength="30" inputmode="tel" class="w-full min-w-0">
                        </div>
                    @endforeach
                </div>
            </div>
            <div class="flex justify-end"><button class="inline-flex items-center gap-2 rounded-lg bg-oro-500 px-5 py-2.5 text-sm font-semibold text-white hover:bg-oro-700"><i data-lucide="save" class="size-4"></i> Guardar</button></div>
        </form>

        {{-- Vista previa --}}
        <div class="space-y-4 rounded-xl bg-white p-5 shadow lg:col-span-3">
            <div class="flex flex-wrap items-end justify-between gap-3 border-b pb-3">
                <h3 class="flex items-center gap-2 text-sm font-bold uppercase text-azul-800"><i data-lucide="eye" class="size-4"></i> Así le llega {{ $esHoy ? 'hoy' : 'ese día' }}</h3>
                <form method="GET" class="flex items-end gap-2"><div><label class="mb-1 block text-xs font-medium text-gray-500">Día</label><input type="date" name="fecha" value="{{ $fecha->format('Y-m-d') }}" max="{{ $ahora->format('Y-m-d') }}" onchange="this.form.submit()"></div></form>
            </div>
            {{-- Así se ven en WhatsApp: los mismos textos de «Mensajes / SMS» --}}
            <div class="max-h-[34rem] space-y-2 overflow-y-auto rounded-xl bg-[#efeae2] p-4 dark:bg-[#0b141a]">
                <div class="mx-auto w-fit rounded-md bg-white/80 px-3 py-1 text-[11px] text-gray-500 shadow-sm dark:bg-[#182229] dark:text-gray-400">Si el jefe no ha escrito en 24 h, primero le llega un aviso con el botón «Ver mensajes»</div>
                @forelse($textos as $t)
                    <div class="max-w-md rounded-lg rounded-tl-none bg-white px-3 py-2 shadow-sm dark:bg-[#202c33]">
                        <p class="whitespace-pre-line text-sm leading-relaxed text-gray-800 dark:text-gray-100">{!! preg_replace('/\*([^*\n]+)\*/', '<b>$1</b>', e($t)) !!}</p>
                    </div>
                @empty
                    <p class="py-6 text-center text-sm text-gray-500">No hay mensajes para este día.</p>
                @endforelse
            </div>
            @unless($datos['hay_movimiento'])
                <p class="rounded-lg bg-gray-50 px-3 py-2 text-xs text-gray-500"><i data-lucide="info" class="mr-1 inline size-3.5"></i> No hay movimientos ese día{{ $perfil->aviso_sin_movimiento ? '; igual se envía.' : ': el envío automático no manda nada.' }}</p>
            @endunless
            <p class="text-xs text-gray-500"><i data-lucide="users" class="mr-1 inline size-3.5"></i> Lo recibe: <b>{{ collect($reciben)->map(fn ($x) => ($x['nombre'] ?: 'Sin nombre').' ('.$x['telefono'].')')->implode(', ') ?: 'nadie todavía' }}</b></p>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('reciclaje.avisos.pdf', ['fecha' => $fecha->format('Y-m-d')]) }}" target="_blank" class="inline-flex items-center gap-2 rounded-lg border border-gray-300 px-4 py-2 text-sm font-semibold hover:bg-gray-50" title="Solo para usted: el PDF no se manda por WhatsApp"><i data-lucide="file-text" class="size-4"></i> PDF del día (interno)</a>
                <form method="POST" action="{{ route('reciclaje.avisos.enviar') }}" data-confirm="¿Enviar el reporte de este día por WhatsApp a {{ collect($reciben)->pluck('nombre')->filter()->implode(', ') ?: 'los números guardados' }}?">@csrf
                    <input type="hidden" name="fecha" value="{{ $fecha->format('Y-m-d') }}">
                    <button class="inline-flex items-center gap-2 rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700 disabled:opacity-50" @disabled(!$reciben || !$textos)><i data-lucide="send" class="size-4"></i> Enviar ahora</button>
                </form>
            </div>
        </div>
    </div>

    {{-- Bitácora --}}
    <div class="rounded-xl bg-white p-5 shadow">
        <h3 class="mb-3 flex items-center gap-2 text-sm font-bold uppercase text-azul-800"><i data-lucide="history" class="size-4"></i> Últimos envíos</h3>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead><tr class="border-b text-left text-xs uppercase text-gray-500"><th class="py-2 pr-3">Día del reporte</th><th class="py-2 pr-3">Para</th><th class="py-2 pr-3">Estado</th><th class="py-2 pr-3">Enviado</th><th class="py-2">Detalle</th></tr></thead>
                <tbody>
                @forelse($avisos as $a)
                    @php $estado = $a->mensaje?->estado ?? $a->estado; @endphp
                    <tr class="border-b last:border-0">
                        <td class="py-2.5 pr-3">{{ $a->fecha->format('d/m/Y') }}</td>
                        <td class="py-2.5 pr-3"><div class="font-semibold text-gray-900">{{ $a->nombre }}</div><div class="text-xs text-gray-400">{{ $a->telefono }}</div></td>
                        <td class="py-2.5 pr-3">
                            @php $estado = $a->estado === 'esperando' ? 'esperando' : $estado; @endphp
                            <x-reciclaje.badge :color="in_array($estado, ['enviado', 'entregado', 'leido']) ? 'green' : ($estado === 'fallido' ? 'red' : ($estado === 'vencido' ? 'gray' : 'amber'))">{{ ['enviado' => 'Enviado', 'entregado' => 'Entregado', 'leido' => 'Leído', 'fallido' => 'No se envió', 'pendiente' => 'Pendiente', 'esperando' => 'Esperando «Ver mensajes»', 'enviando' => 'Enviando', 'vencido' => 'Vencido'][$estado] ?? ucfirst($estado) }}</x-reciclaje.badge>
                        </td>
                        <td class="py-2.5 pr-3 text-xs text-gray-500">{{ $a->created_at->format('d/m H:i') }} · {{ $a->usuario?->name ?? 'Automático' }}</td>
                        <td class="py-2.5 text-xs text-gray-500">{{ $a->detalle ?: $a->mensaje?->error }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="py-6 text-center text-gray-400">Todavía no se ha enviado ningún reporte.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-reciclaje.pagina>
