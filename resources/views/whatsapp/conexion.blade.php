<x-layout titulo="WhatsApp · Conexión" activo="whatsapp">
<div class="gestion wab-pagina">
    @include('whatsapp._nav')
    @php
        $calidad = ['GREEN' => ['Alta', 'ok'], 'YELLOW' => ['Media', 'aviso'], 'RED' => ['Baja', 'error']][$cuenta->calidad ?? ''] ?? [$cuenta->calidad ?: 'Sin dato', ''];
        $tier = ['TIER_50' => '50 clientes nuevos al día', 'TIER_250' => '250 clientes nuevos al día', 'TIER_1K' => '1 000 clientes nuevos al día', 'TIER_2K' => '2 000 clientes nuevos al día', 'TIER_10K' => '10 000 clientes nuevos al día', 'TIER_100K' => '100 000 clientes nuevos al día', 'TIER_UNLIMITED' => 'Sin límite'][$cuenta->limite_mensajes ?? ''] ?? ($cuenta->limite_mensajes ?: 'Sin dato');
        $appLista = $cuenta->puedeVincularConMeta();
    @endphp

    @if($cuenta->conectada() && !$cuenta->app_secret)
        <section class="mb-4 rounded-xl border border-amber-300 bg-amber-50 p-4">
            <h3 class="flex items-center gap-2 font-bold text-amber-900"><x-icono name="shield-alert" class="size-5"/> Falta la clave secreta de la app</h3>
            <p class="mt-1 text-sm text-amber-900">Sin ella no se puede comprobar que los mensajes que entran vienen de verdad de Meta. Cópiela en Meta: <b>Configuración de la app → Básica → Clave secreta</b>.</p>
            <form method="POST" action="{{ route('whatsapp.conexion.app') }}" class="mt-3 flex flex-wrap items-end gap-3">@csrf
                <input type="hidden" name="version" value="{{ $cuenta->version ?: 'v26.0' }}"><input type="hidden" name="config_id" value="{{ $cuenta->config_id }}">
                <label class="grid gap-1 text-sm"><span class="font-semibold text-gray-700">ID de la app</span><input name="app_id" value="{{ old('app_id', $cuenta->app_id) }}" required inputmode="numeric" class="campo font-mono"></label>
                <label class="grid gap-1 text-sm"><span class="font-semibold text-gray-700">Clave secreta</span><input type="password" name="app_secret" required autocomplete="off" class="campo font-mono"></label>
                <button class="btn btn-pri">Guardar</button>
            </form>
            @if($errors->hasAny(['app_id', 'app_secret']))<p class="mt-2 text-sm text-red-600">{{ $errors->first() }}</p>@endif
        </section>
    @endif
    @if($cuenta->conectada())
        <section class="wab-hero ok">
            <div class="wab-hero-ic"><x-icono name="circle-check" class="size-8"/></div>
            <div class="min-w-0 flex-1">
                <p class="wab-hero-sub">WhatsApp vinculado con la API oficial de Meta{{ $cuenta->coexistencia ? ' · coexistencia con su celular' : ($cuenta->metodo === 'meta' ? ' (registro integrado)' : '') }}</p>
                <h2 class="wab-hero-num">{{ $cuenta->numero ?: $cuenta->phone_number_id }}</h2>
                <p class="wab-hero-sub">{{ $cuenta->nombre_verificado ?: 'Nombre visible pendiente' }} · desde {{ $cuenta->conectado_en?->format('d/m/Y') }}</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <form method="POST" action="{{ route('whatsapp.conexion.refrescar') }}">@csrf<button class="btn btn-sec"><x-icono name="refresh-cw" class="size-4"/>Actualizar</button></form>
                <a href="{{ route('whatsapp.index') }}" class="btn btn-pri"><x-icono name="messages-square" class="size-4"/>Ir a conversaciones</a>
            </div>
        </section>

        <div class="wab-kpis">
            <div class="wab-kpi"><small>Calidad del número</small><strong class="{{ $calidad[1] }}">{{ $calidad[0] }}</strong><span>Baja si muchos clientes bloquean o reportan</span></div>
            <div class="wab-kpi"><small>Límite de Meta</small><strong>{{ $tier }}</strong><span>Conversaciones que el negocio puede iniciar</span></div>
            <div class="wab-kpi"><small>Hoy</small><strong>{{ $stats['hoy'] }} enviados · {{ $stats['recibidos_hoy'] }} recibidos</strong><span>{{ $stats['plantillas_hoy'] }} con plantilla (de su tope de {{ $cuenta->limite_diario }})</span></div>
            <div class="wab-kpi"><small>Llave de acceso</small><strong>{{ $cuenta->token_vence ? 'Vence '.$cuenta->token_vence->diffForHumans() : 'Permanente' }}</strong><span>{{ $cuenta->token_vence && $cuenta->token_vence->lt(now()->addDays(10)) ? 'Vuelva a vincular antes de que venza' : 'Guardada cifrada' }}</span></div>
        </div>

        @if($cuenta->ultimo_error)
            <div class="mb-4 flex items-start gap-3 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800"><x-icono name="circle-alert" class="size-5 shrink-0"/><span>{{ $cuenta->ultimo_error }}</span></div>
        @endif

        @if($cuenta->coexistencia)
            <x-ui.panel title="Coexistencia con su celular" icon="smartphone" description="El número sigue funcionando en la app WhatsApp Business de su celular y también aquí. Lo que escriba desde el celular aparece en las conversaciones del sistema." class="mb-4">
                <div class="grid gap-3 sm:grid-cols-2">
                    <div class="wab-kpi"><small>Contactos del celular</small><strong>{{ $cuenta->contactos_sync_en ? 'Pedidos '.$cuenta->contactos_sync_en->diffForHumans() : 'Sin traer' }}</strong><span>Se usa el nombre con que los guardó</span></div>
                    <div class="wab-kpi"><small>Historial de chats</small>
                        <strong>{{ $cuenta->historial_estado ?: ($cuenta->historial_sync_en ? 'Pedido' : 'Sin traer') }}</strong>
                        @if($cuenta->historial_progreso !== null)<span class="mt-2 block h-2 overflow-hidden rounded-full bg-gray-100"><span class="block h-full rounded-full bg-emerald-500" style="width: {{ $cuenta->historial_progreso }}%"></span></span>@endif
                        <span>En el celular, WhatsApp Business le pregunta si quiere compartirlo</span></div>
                </div>
                @if($cuenta->puedeSincronizar())
                    <form method="POST" action="{{ route('whatsapp.conexion.sincronizar') }}" class="mt-3">@csrf<button class="btn btn-pri"><x-icono name="refresh-cw" class="size-4"/>Traer contactos e historial del celular</button>
                        <small class="ml-2 text-gray-500">Meta lo permite una vez, hasta {{ $cuenta->conectado_en->copy()->addDay()->format('d/m h:i a') }}.</small></form>
                @endif
                <details class="wab-ayuda mt-3">
                    <summary>Qué tener en cuenta</summary>
                    <ul class="mt-2 list-disc space-y-1 pl-5">
                        <li>Abra WhatsApp Business en el celular al menos <b>cada 14 días</b>: si no, Meta desconecta el número del sistema.</li>
                        <li>Lo que manda desde el celular sigue siendo <b>gratis</b>; lo que sale del sistema sigue las tarifas de Meta.</li>
                        <li>Con la conexión activa no funcionan: mensajes temporales, ver una vez, ubicación en tiempo real, listas de difusión (quedan de solo lectura), llamadas desde la app y grupos en el sistema.</li>
                        <li>No desinstale WhatsApp Business del celular: eso desconecta la cuenta.</li>
                    </ul>
                </details>
            </x-ui.panel>
        @endif

        <div class="grid gap-4 lg:grid-cols-2">
            <x-ui.panel title="Recepción de mensajes (webhook)" icon="webhook" description="Para ver las respuestas de los clientes, Meta debe avisarle a este sistema.">
                @if($cuenta->webhook_recibido_en)
                    <p class="mb-3 flex items-center gap-2 text-sm text-emerald-700"><x-icono name="circle-check" class="size-4"/>Funcionando: último aviso de Meta {{ $cuenta->webhook_recibido_en->diffForHumans() }}.</p>
                @else
                    <p class="mb-3 flex items-center gap-2 text-sm text-amber-700"><x-icono name="info" class="size-4"/>Todavía no ha llegado ningún aviso de Meta. Escríbale al número desde otro teléfono para probar.</p>
                @endif
                @include('whatsapp._webhook')
            </x-ui.panel>

            <x-ui.panel title="Probar el envío" icon="send" description="Manda una plantilla suya aprobada que no pida datos (sin una, usa «hello_world», que solo sale desde números de prueba de Meta).">
                <form method="POST" action="{{ route('whatsapp.conexion.probar') }}" class="flex flex-wrap items-end gap-2">@csrf
                    <label class="grid gap-1 text-sm"><span class="font-semibold text-gray-700">Código</span><input name="codigo" value="+506" class="campo w-24"></label>
                    <label class="grid flex-1 gap-1 text-sm"><span class="font-semibold text-gray-700">Su número personal</span><input name="numero" inputmode="tel" required class="campo" placeholder="8888 8888"></label>
                    <button class="btn btn-pri"><x-icono name="send" class="size-4"/>Enviar prueba</button>
                </form>
                @error('numero')<p class="mt-2 text-sm text-red-600">{{ $message }}</p>@enderror

                <form method="POST" action="{{ route('whatsapp.conexion.limite') }}" class="mt-5 flex flex-wrap items-end gap-2 border-t border-gray-100 pt-4">@csrf
                    <label class="grid flex-1 gap-1 text-sm"><span class="font-semibold text-gray-700">Tope diario de plantillas (protección)</span>
                        <input type="number" name="limite_diario" min="1" max="100000" value="{{ $cuenta->limite_diario }}" class="campo">
                        <small class="text-gray-500">Cada plantilla puede tener costo en Meta. Las respuestas dentro de las 24 h son gratis.</small></label>
                    <button class="btn btn-sec">Guardar</button>
                </form>

            </x-ui.panel>
        </div>

        <details class="mt-4 rounded-xl border border-gray-200 bg-white p-4 text-sm">
            <summary class="cursor-pointer font-semibold text-gray-700">Datos técnicos y desvincular</summary>
            <dl class="mt-3 grid gap-2 sm:grid-cols-2">
                <div><dt class="text-gray-500">ID del número</dt><dd class="font-mono">{{ $cuenta->phone_number_id }}</dd></div>
                <div><dt class="text-gray-500">ID de la cuenta de WhatsApp Business</dt><dd class="font-mono">{{ $cuenta->waba_id }}</dd></div>
                <div><dt class="text-gray-500">ID de la app</dt><dd class="font-mono">{{ $cuenta->app_id ?: '—' }}</dd></div>
                <div><dt class="text-gray-500">Versión de la API</dt><dd class="font-mono">{{ $cuenta->version }}</dd></div>
            </dl>
            <form method="POST" action="{{ route('whatsapp.conexion.desconectar') }}" class="mt-4" data-confirmar="¿Desvincular WhatsApp?" data-detalle="El sistema deja de enviar y recibir mensajes. Las conversaciones guardadas se conservan." data-peligro>@csrf
                <button class="btn btn-sec !text-red-700"><x-icono name="unplug" class="size-4"/>Desvincular</button>
            </form>
        </details>
    @else
        <section class="wab-hero">
            <div class="wab-hero-ic"><x-icono name="message-circle" class="size-8"/></div>
            <div class="min-w-0 flex-1">
                <h2 class="text-xl font-bold text-azul-950">Vincule el WhatsApp del negocio</h2>
                <p class="mt-1 text-sm text-gray-600">Con la API oficial de Meta: sin riesgo de bloqueo por usar el sistema, con plantillas aprobadas, estados de entrega y respuestas de los clientes aquí mismo.</p>
            </div>
        </section>

        <ol class="wab-pasos">
            <li @class(['hecho' => $appLista])>
                <div class="wab-paso-num">1</div>
                <div class="min-w-0 flex-1">
                    <h3>Datos de su app de Meta <span class="text-sm font-normal text-gray-500">(una sola vez)</span></h3>
                    <details class="wab-ayuda" @if(!$cuenta->app_id) open @endif>
                        <summary>¿Dónde los consigo? (5 minutos)</summary>
                        <ol>
                            <li>Entre a <a href="https://developers.facebook.com/apps/" target="_blank" rel="noopener">developers.facebook.com/apps <x-icono name="external-link" class="inline size-3"/></a> con la cuenta de Facebook que administra su negocio y toque <b>Crear app</b> → caso de uso <b>«Conectarse con clientes por WhatsApp»</b> → elija su portafolio comercial.</li>
                            <li>En <b>Configuración de la app → Básica</b> copie el <b>ID de la app</b> y la <b>Clave secreta</b>. En «Dominios de la app» agregue <code>{{ $dominio }}</code>.</li>
                            <li>Agregue el producto <b>Inicio de sesión con Facebook para empresas</b> → <b>Configuraciones</b> → <b>Crear configuración</b> → variante <b>«Registro insertado de WhatsApp»</b> (permisos <i>whatsapp_business_management</i> y <i>whatsapp_business_messaging</i>). Copie el <b>ID de configuración</b>.</li>
                            <li>En esa misma sección, en «Configuración del cliente OAuth», active <b>Inicio de sesión con el SDK de JavaScript</b> y agregue <code>https://{{ $dominio }}/</code> en «Dominios permitidos».</li>
                        </ol>
                        <p class="mt-2 text-xs text-gray-500">El «registro insertado» de Meta pide que la app sea <b>proveedor de tecnología</b> (se activa gratis en el panel de la app, con su empresa verificada). Si prefiere no hacerlo, use la <b>conexión manual</b> de abajo.</p>
                    </details>
                    <form method="POST" action="{{ route('whatsapp.conexion.app') }}" class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">@csrf
                        <label class="grid gap-1 text-sm"><span class="font-semibold text-gray-700">ID de la app</span><input name="app_id" value="{{ old('app_id', $cuenta->app_id) }}" inputmode="numeric" class="campo font-mono" required></label>
                        <label class="grid gap-1 text-sm"><span class="font-semibold text-gray-700">Clave secreta</span><input type="password" name="app_secret" autocomplete="off" class="campo font-mono" placeholder="{{ $cuenta->app_secret ? '•••••••• guardada' : '32 letras y números' }}"></label>
                        <label class="grid gap-1 text-sm"><span class="font-semibold text-gray-700">ID de configuración</span><input name="config_id" value="{{ old('config_id', $cuenta->config_id) }}" inputmode="numeric" class="campo font-mono"></label>
                        <label class="grid gap-1 text-sm"><span class="font-semibold text-gray-700">Versión de la API</span><input name="version" value="{{ old('version', $cuenta->version) }}" class="campo font-mono"></label>
                        <div class="sm:col-span-2 lg:col-span-4"><button class="btn btn-sec"><x-icono name="key-round" class="size-4"/>Guardar datos de la app</button></div>
                    </form>
                    @if($errors->hasAny(['app_id', 'app_secret', 'config_id', 'version']))<p class="mt-2 text-sm text-red-600">{{ $errors->first() }}</p>@endif
                </div>
            </li>
            <li @class(['bloqueado' => !$appLista])>
                <div class="wab-paso-num">2</div>
                <div class="min-w-0 flex-1">
                    <h3>Vincular con Meta</h3>
                    <div class="mt-2 grid gap-2 sm:grid-cols-2" role="radiogroup" aria-label="Tipo de vinculación">
                        <label class="wab-opcion"><input type="radio" name="waModo" value="coexistencia" checked>
                            <span><b>Ya uso WhatsApp Business en mi celular</b> <span class="wab-badge ok">Recomendado</span>
                            <small>Coexistencia: el número sigue en el celular y también en el sistema. Meta le pedirá confirmar desde la app WhatsApp Business del celular.</small></span></label>
                        <label class="wab-opcion"><input type="radio" name="waModo" value="nuevo">
                            <span><b>Usar un número nuevo</b>
                            <small>Un número que no esté en ninguna app de WhatsApp. Se verifica con un código por SMS o llamada.</small></span></label>
                    </div>
                    <p class="mt-2 text-xs text-gray-500">Para la coexistencia, el celular necesita la <b>app WhatsApp Business</b> (no la de WhatsApp normal) actualizada.</p>
                    @unless($publico)<p class="mt-2 text-sm text-amber-700">Meta solo permite esto desde una dirección con <b>https</b>. Úselo en el sistema publicado ({{ config('app.url') }}).</p>@endunless
                    <button type="button" id="waVincular" class="wab-boton-meta mt-3" @disabled(!$appLista)>
                        <svg viewBox="0 0 24 24" class="size-5" aria-hidden="true"><path fill="currentColor" d="M12 2a10 10 0 0 0-8.64 15.03L2 22l5.1-1.33A10 10 0 1 0 12 2Zm5.2 14.06c-.22.62-1.28 1.2-1.77 1.25-.47.05-.9.22-3.06-.64-2.58-1.02-4.22-3.65-4.35-3.82-.13-.17-1.04-1.38-1.04-2.64 0-1.25.66-1.87.9-2.13.22-.25.5-.31.66-.31h.47c.15 0 .36-.06.56.43.22.5.73 1.74.79 1.87.06.13.1.28.02.45-.08.17-.13.28-.25.43l-.37.44c-.13.13-.26.27-.11.52.15.26.66 1.09 1.42 1.76.98.87 1.8 1.14 2.06 1.27.25.13.4.11.55-.06.15-.17.64-.74.81-1 .17-.25.34-.21.57-.13.23.09 1.47.7 1.72.82.25.13.42.19.48.3.06.1.06.62-.16 1.22Z"/></svg>
                        Vincular con Meta
                    </button>
                    <p id="waVincularEstado" class="mt-2 text-sm text-gray-600" aria-live="polite"></p>
                </div>
            </li>
            <li>
                <div class="wab-paso-num">3</div>
                <div class="min-w-0 flex-1">
                    <h3>Recepción de mensajes</h3>
                    <p class="text-sm text-gray-600">Al vincular, el sistema le pide a Meta que le avise de las respuestas. Si lo configura a mano en la app de Meta (WhatsApp → Configuración → Webhook), use estos datos:</p>
                    <div class="mt-3">@include('whatsapp._webhook')</div>
                </div>
            </li>
        </ol>

        <details class="mt-4 rounded-xl border border-gray-200 bg-white p-4" @if($errors->has('token')) open @endif>
            <summary class="cursor-pointer font-semibold text-azul-950">Conexión manual (con una llave permanente)</summary>
            <p class="mt-2 text-sm text-gray-600">En <b>business.facebook.com → Configuración del negocio → Usuarios del sistema</b> cree un usuario administrador, asígnele la app y su cuenta de WhatsApp y genere una llave <b>sin vencimiento</b> con los permisos <i>whatsapp_business_messaging</i> y <i>whatsapp_business_management</i>. Los ID están en la app de Meta → WhatsApp → Configuración de la API.</p>
            <form method="POST" action="{{ route('whatsapp.conexion.manual') }}" class="mt-3 grid gap-3 sm:grid-cols-2">@csrf
                <label class="grid gap-1 text-sm"><span class="font-semibold text-gray-700">ID del número de teléfono</span><input name="phone_number_id" value="{{ old('phone_number_id') }}" inputmode="numeric" required class="campo font-mono"></label>
                <label class="grid gap-1 text-sm"><span class="font-semibold text-gray-700">ID de la cuenta de WhatsApp Business</span><input name="waba_id" value="{{ old('waba_id') }}" inputmode="numeric" required class="campo font-mono"></label>
                <label class="grid gap-1 text-sm sm:col-span-2"><span class="font-semibold text-gray-700">Llave de acceso permanente</span><input type="password" name="token" autocomplete="off" required class="campo font-mono"></label>
                @error('token')<p class="text-sm text-red-600 sm:col-span-2">{{ $message }}</p>@enderror
                <div class="sm:col-span-2"><button class="btn btn-pri"><x-icono name="plug-zap" class="size-4"/>Vincular</button></div>
            </form>
        </details>
    @endif

    <p class="mt-6 text-xs text-gray-500">Costos de Meta: responder dentro de las 24 h siguientes al último mensaje del cliente es gratis. Escribir primero (o fuera de esas 24 h) se hace con una plantilla aprobada, y Meta cobra cada una según el país y el tipo (servicio o promoción). El pago se configura en el Administrador de WhatsApp de Meta.</p>
</div>

@if(!$cuenta->conectada() && $appLista)
@php
    $cfgMeta = ['app' => $cuenta->app_id, 'config' => $cuenta->config_id, 'version' => $cuenta->version, 'url' => route('whatsapp.conexion.completar')];
@endphp
@push('scripts')
<script>
(() => {
    const boton = document.getElementById('waVincular'), estado = document.getElementById('waVincularEstado');
    const cfg = {!! json_encode($cfgMeta, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES) !!};
    let sesion = null, codigo = null, enviado = false;
    const coexistencia = () => document.querySelector('input[name=waModo]:checked')?.value === 'coexistencia';
    const decir = (t, error) => { estado.textContent = t; estado.className = 'mt-2 text-sm ' + (error ? 'text-red-600' : 'text-gray-600'); };

    window.fbAsyncInit = () => FB.init({ appId: cfg.app, autoLogAppEvents: true, xfbml: false, version: cfg.version });
    const s = document.createElement('script');
    s.src = 'https://connect.facebook.net/es_LA/sdk.js'; s.async = true; s.defer = true; s.crossOrigin = 'anonymous';
    s.onerror = () => decir('No se pudo cargar el inicio de sesión de Meta. Revise la conexión o un bloqueador de anuncios.', true);
    document.head.append(s);

    // La ventana de Meta avisa qué número y cuenta se eligieron.
    window.addEventListener('message', (e) => {
        if (!String(e.origin).endsWith('facebook.com')) return;
        let d = e.data;
        if (typeof d === 'string') { try { d = JSON.parse(d); } catch { return; } }
        if (!d || d.type !== 'WA_EMBEDDED_SIGNUP') return;
        if (String(d.event).startsWith('FINISH')) { sesion = Object.assign({}, d.data || {}, { coexistencia: d.event === 'FINISH_WHATSAPP_BUSINESS_APP_ONBOARDING' || coexistencia() }); terminar(); }
        else if (d.event === 'CANCEL') decir(d.data?.error_message ? 'Meta: ' + d.data.error_message + (d.data.error_code ? ' (código ' + d.data.error_code + ')' : '') : 'Se cerró la ventana sin terminar (paso: ' + (d.data?.current_step || '?') + ').', true);
    });

    async function terminar() {
        if (enviado || !codigo) return;
        sesion ??= { coexistencia: coexistencia() }; // sin aviso de la ventana: el sistema averigua la cuenta con la llave
        enviado = true;
        decir('Terminando la vinculación con Meta…');
        try {
            const r = await fetch(cfg.url, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content }, body: JSON.stringify({ code: codigo, waba_id: sesion.waba_id || null, phone_number_id: sesion.phone_number_id || null, business_id: sesion.business_id || null, coexistencia: !!sesion.coexistencia }) });
            const j = await r.json().catch(() => ({}));
            if (!r.ok) throw new Error(j.message || 'No se pudo completar.');
            decir('¡Listo! ' + (j.numero || '') + ' quedó vinculado.' + (sesion.coexistencia ? ' Ahora acepte en el celular compartir el historial de chats.' : ''));
            location.reload();
        } catch (err) { enviado = false; decir(err.message, true); }
    }

    boton?.addEventListener('click', () => {
        if (!window.FB) return decir('Todavía se está cargando Meta… intente en un segundo.', true);
        sesion = null; codigo = null; enviado = false;
        decir('Complete los pasos en la ventana de Meta hasta el final…');
        FB.login((resp) => {
            if (resp.authResponse?.code) {
                codigo = resp.authResponse.code;
                // Se esperan unos segundos el aviso con la cuenta y el número; si no llega, el sistema
                // los averigua con la llave (el código de Meta dura solo 30 segundos).
                if (sesion) terminar(); else { decir('Terminando la vinculación con Meta…'); setTimeout(terminar, 3000); }
            } else if (!sesion) decir('No se completó el inicio de sesión con Meta.', true);
        }, { config_id: cfg.config, response_type: 'code', override_default_response_type: true,
            extras: Object.assign({ setup: {}, sessionInfoVersion: '3' }, coexistencia() ? { featureType: 'whatsapp_business_app_onboarding' } : {}) });
    });
})();
</script>
@endpush
@endif
</x-layout>
