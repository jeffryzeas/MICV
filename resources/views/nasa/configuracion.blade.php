<x-layout titulo="Configuración · NASA" activo="nasa">
<div class="nasa" data-nasa="configuracion" data-api="{{ url('nasa/api') }}" data-base="{{ url('nasa') }}">
    @include('nasa._marco', ['titulo' => 'Configuración del módulo NASA', 'subtitulo' => 'Llave de la API, límites de consultas, estado de cada servicio y quién puede usar el módulo.'])
    @php
        $totales = [];
        $porDia = [];
        foreach ($uso as $dia => $srv) {
            $porDia[$dia] = array_sum(array_map(fn ($x) => $x[0], $srv));
            foreach ($srv as $s => [$c, $e]) {
                $totales[$s] = [($totales[$s][0] ?? 0) + $c, ($totales[$s][1] ?? 0) + $e];
            }
        }
        $maxDia = max(1, ...array_values($porDia));
        $hoy = $uso[now()->format('Y-m-d')] ?? [];
        $hoyLlave = ($hoy['neows'][0] ?? 0) + ($hoy['donki'][0] ?? 0);
        $limiteDia = $demo ? 50 : null;
        $porcentaje = $limite && $limite['limite'] > 0 ? round($limite['quedan'] / $limite['limite'] * 100) : null;
    @endphp

    <div class="nasa-kpis mb-4">
        <div class="nasa-kpi {{ $demo ? 'oro' : 'cian' }}"><small>Llave en uso</small><strong>{{ $demo ? 'DEMO_KEY' : 'Propia' }}</strong><span>{{ $demo ? '30 por hora y 50 por día' : 'Hasta 1 000 consultas por hora' }}</span></div>
        <div class="nasa-kpi {{ $porcentaje !== null && $porcentaje < 15 ? 'rojo' : 'cian' }}"><small>Quedan esta hora</small><strong>{{ $limite ? number_format($limite['quedan']).' / '.number_format($limite['limite']) : 'Sin dato' }}</strong><span>{{ $limite ? 'Informado '.\Illuminate\Support\Carbon::parse($limite['cuando'])->diffForHumans() : 'Use «Probar llave» para consultarlo' }}</span></div>
        <div class="nasa-kpi"><small>Consultas con llave hoy</small><strong>{{ number_format($hoyLlave) }}{{ $limiteDia ? ' / '.$limiteDia : '' }}</strong><span>Asteroides y clima espacial (api.nasa.gov)</span></div>
        <div class="nasa-kpi oro"><small>Consultas en 7 días</small><strong>{{ number_format(array_sum($porDia)) }}</strong><span>Las respuestas se guardan en caché para ahorrar consultas</span></div>
    </div>
    @if($porcentaje !== null)
        <div class="mb-6 h-2.5 overflow-hidden rounded-full bg-white/10" role="meter" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $porcentaje }}" aria-label="Consultas restantes esta hora">
            <div class="h-full rounded-full {{ $porcentaje < 15 ? 'bg-red-400' : ($porcentaje < 40 ? 'bg-oro-500' : 'bg-emerald-400') }}" style="width: {{ $porcentaje }}%"></div>
        </div>
    @endif

    <div class="grid gap-4 xl:grid-cols-2">
        <section class="nasa-panel">
            <h2><x-icono name="key-round" class="size-5"/>Llave de api.nasa.gov</h2>
            <p class="nasa-sub mb-4">Es gratis: regístrese en <a href="https://api.nasa.gov/" target="_blank" rel="noopener" class="font-semibold text-oro-500 underline">api.nasa.gov</a> y le llega al correo. Solo la usan Asteroides (NeoWs) y Clima espacial (DONKI); el resto de servicios no necesita llave. Se guarda cifrada.</p>
            <form method="POST" action="{{ route('nasa.configuracion.guardar') }}" class="grid gap-4">
                @csrf
                <label class="grid gap-1 text-sm">
                    <span class="font-semibold text-white">Nueva llave</span>
                    <input type="password" name="nasa_api_key" class="nasa-campo font-mono" autocomplete="off" spellcheck="false" maxlength="80" placeholder="{{ $tieneLlave ? '•••••••••••• (guardada — deje vacío para conservarla)' : ($llaveEnv ? 'Usando NASA_API_KEY del archivo .env' : 'Pegue aquí su llave') }}">
                </label>
                @if($tieneLlave)
                    <label class="flex items-center gap-2 text-sm text-slate-300"><input type="checkbox" name="quitar_llave" value="1" class="accent-oro-500">Quitar la llave guardada y volver a {{ $llaveEnv ? 'la del .env' : 'DEMO_KEY' }}</label>
                @endif
                <h3 class="mt-2 flex items-center gap-2 font-semibold text-white"><x-icono name="shield-check" class="size-4 text-oro-500"/>¿Quién puede usar el módulo?</h3>
                <p class="nasa-sub -mt-2">Usted siempre tiene acceso.</p>
                <label class="nasa-item cursor-pointer"><input type="checkbox" name="nasa_negocios" value="1" class="mt-1 accent-oro-500" @checked($conf->nasa_negocios)><span><b class="text-white">Negocios (cybers)</b><small class="nasa-sub block">Los encargados lo usan; su personal necesita además el permiso «Módulo NASA».</small></span></label>
                <label class="nasa-item cursor-pointer"><input type="checkbox" name="nasa_clientes" value="1" class="mt-1 accent-oro-500" @checked($conf->nasa_clientes)><span><b class="text-white">Clientes</b><small class="nasa-sub block">Aparece en el menú de todos los clientes registrados.</small></span></label>
                <button class="nasa-btn pri w-fit"><x-icono name="save" class="size-4"/>Guardar</button>
            </form>
            <div class="mt-4 flex flex-wrap gap-2 border-t border-white/10 pt-4">
                <form method="POST" action="{{ route('nasa.configuracion.probar') }}">@csrf<button class="nasa-btn"><x-icono name="zap" class="size-4"/>Probar llave y ver límite</button></form>
                <form method="POST" action="{{ route('nasa.configuracion.vaciar') }}">@csrf<button class="nasa-btn"><x-icono name="refresh-cw" class="size-4"/>Traer datos nuevos (vaciar caché)</button></form>
            </div>
        </section>

        <section class="nasa-panel">
            <h2><x-icono name="activity" class="size-5"/>Estado de los servicios</h2>
            <div class="nasa-lista">
                @foreach($servicios as $k => [$nombre, $conLlave])
                    @php
                        $e = $estado[$k] ?? null;
                    @endphp
                    <div class="nasa-item items-center">
                        <span class="nasa-punto !mt-0 {{ $e === null ? 'bg-slate-500' : ($e['ok'] ? 'bg-emerald-400' : 'bg-red-400') }}"></span>
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-semibold text-white">{{ $nombre }}</p>
                            <p class="nasa-sub truncate text-xs">{{ $e === null ? 'Aún no se ha consultado' : $e['nota'].' · '.\Illuminate\Support\Carbon::parse($e['cuando'])->diffForHumans() }}</p>
                        </div>
                        @if($conLlave)<span class="nasa-etq oro">Usa llave</span>@endif
                        <span class="nasa-etq gris tabular-nums" title="Consultas / errores en 7 días">{{ number_format($totales[$k][0] ?? 0) }}@if(($totales[$k][1] ?? 0) > 0) · <span class="text-red-300">{{ $totales[$k][1] }} err.</span>@endif</span>
                    </div>
                @endforeach
            </div>
        </section>
    </div>

    <section class="nasa-panel mt-4">
        <h2><x-icono name="gauge" class="size-5"/>Consultas a la NASA, últimos 7 días</h2>
        <div class="grid h-44 grid-cols-7 items-end gap-2">
            @foreach($porDia as $dia => $n)
                <div class="flex h-full flex-col items-center justify-end gap-1" title="{{ $n }} consultas">
                    <span class="text-xs font-semibold tabular-nums text-white">{{ $n }}</span>
                    <span class="w-full max-w-[56px] rounded-t-lg bg-gradient-to-t from-oro-500/60 to-oro-500" style="height: {{ max($n > 0 ? 4 : 1, $n / $maxDia * 100) }}%"></span>
                    <span class="text-[11px] text-slate-400">{{ \Illuminate\Support\Carbon::parse($dia)->locale('es')->isoFormat('ddd D') }}</span>
                </div>
            @endforeach
        </div>
        <p class="nasa-sub mt-3 text-xs">Cuenta solo las consultas que salieron a la NASA (lo que se sirvió desde la caché no gasta límite). Si un servicio falla, el módulo muestra la última copia guardada (hasta 10 días).</p>
    </section>
</div>
</x-layout>
