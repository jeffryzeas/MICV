<x-layout titulo="WhatsApp · Plantillas" activo="whatsapp">
<div class="gestion wab-pagina">
    @include('whatsapp._nav')
    <header class="page-heading">
        <div><p class="text-sm text-gray-500">Para escribirle primero a un cliente (o después de 24 h sin que él escriba), WhatsApp exige una plantilla aprobada por Meta. Las variables <code>@{{1}}</code>, <code>@{{2}}</code>… se llenan con los datos del cliente.</p></div>
        @if($cuenta->conectada())
        <div class="gestion-actions">
            <form method="POST" action="{{ route('whatsapp.plantillas.sincronizar') }}">@csrf<button class="btn btn-sec"><x-icono name="refresh-cw" class="size-4"/>Traer de Meta</button></form>
            @if($plantillas->contains(fn ($p) => $p->enviable()))<button type="button" class="btn btn-pri" data-enviar=""><x-icono name="send" class="size-4"/>Enviar una plantilla</button>@endif
        </div>
        @endif
    </header>

    @if($cuenta->conectada())
    @php
        $sistema = [
            'saludo' => ['Inicio de conversación', 'message-circle-heart', 'Usted escribe lo que quiera en el chat. Al cliente le llega primero «Hola Ana, buenas tardes. Mi CV tiene un mensaje para usted» con el botón «Ver mensaje»; al tocarlo recibe el suyo. El saludo cambia solo según la hora.'],
            'aviso' => ['Documento listo (CV y tarjeta)', 'file-check-2', 'Le pregunta al cliente «¿Desea recibirlo ahora?» con los botones Sí / No. Al tocar Sí, el sistema le envía el CV o la tarjeta solo.'],
            'codigo' => ['Código de acceso', 'key-round', 'Manda el código de 6 dígitos con el botón «Copiar código» para verificar el número de WhatsApp al crear la cuenta.'],
            'rec_resumen' => ['Reciclaje: mensajes del día (REI)', 'recycle', 'Aviso con el botón «Ver mensajes». Al tocarlo, el jefe recibe los mensajes de «Mensajes / SMS» (reporte diario y «Enviar por API»).'],
            'cumple' => ['Feliz cumpleaños', 'cake', 'Felicitación a las personas de los CV desde el módulo Cumpleaños (a mano o automática).'],
        ];
    @endphp
    <section class="mb-6 rounded-xl border border-emerald-200 bg-emerald-50/60 p-4">
        <h2 class="mb-1 flex items-center gap-2 font-semibold text-azul-950"><x-icono name="sparkles" class="size-5 text-emerald-600"/>Plantillas del sistema</h2>
        <p class="mb-3 text-sm text-gray-600">El sistema las usa solo. Créelas una vez; Meta las revisa (normalmente en minutos).</p>
        <div class="grid gap-3 md:grid-cols-2">
            @foreach($sistema as $cual => [$titulo, $icono, $desc])
                @php $sp = $plantillas->firstWhere('nombre', \App\Models\WhatsApp\Plantilla::SISTEMA[$cual]); @endphp
                <article class="flex gap-3 rounded-lg bg-white p-3 shadow-sm">
                    <span class="grid size-10 shrink-0 place-items-center rounded-full bg-emerald-100 text-emerald-700"><x-icono :name="$icono" class="size-5"/></span>
                    <div class="min-w-0 flex-1">
                        <p class="flex flex-wrap items-center gap-2 font-semibold text-azul-950">{{ $titulo }}
                            @if($sp)<span class="wab-badge {{ ['APPROVED' => 'ok', 'PENDING' => 'aviso', 'REJECTED' => 'error'][$sp->estado] ?? '' }}">{{ \App\Models\WhatsApp\Plantilla::ESTADOS[$sp->estado] ?? $sp->estado }}</span>@endif
                        </p>
                        <p class="text-xs text-gray-500">{{ $desc }}</p>
                        @if($sp?->motivo)<p class="mt-1 text-xs text-red-700">Motivo de Meta: {{ $sp->motivo }}</p>@endif
                        @if(!$sp || in_array($sp->estado, ['REJECTED', 'DISABLED'], true))
                            <form method="POST" action="{{ route('whatsapp.plantillas.sistema', $cual) }}" class="mt-2">@csrf
                                <button class="btn btn-pri !py-1.5 text-sm"><x-icono name="plus" class="size-4"/>{{ $sp ? 'Volver a crear' : 'Crear en Meta' }}</button></form>
                        @endif
                    </div>
                </article>
            @endforeach
        </div>
    </section>

    @php $faltan = collect($sugeridas)->reject(fn ($s) => $plantillas->contains(fn ($p) => $p->nombre === $s['datos']['nombre'] && !in_array($p->estado, ['REJECTED', 'DISABLED'], true))); @endphp
    <section class="mb-6 rounded-xl border border-gray-200 bg-white p-4" id="sugeridas">
        <div class="mb-3 flex flex-wrap items-center gap-3">
            <div class="min-w-0 flex-1"><h2 class="flex items-center gap-2 font-semibold text-azul-950"><x-icono name="wand-sparkles" class="size-5 text-oro-500"/>Plantillas listas para revisión</h2>
                <p class="text-sm text-gray-600">Ya están redactadas. Mándelas a Meta y úselas cuando las apruebe.</p></div>
            @if($faltan->count() > 1)<form method="POST" action="{{ route('whatsapp.plantillas.sugerida', 'todas') }}">@csrf<button class="btn btn-pri"><x-icono name="send" class="size-4"/>Enviar las {{ $faltan->count() }} a revisión</button></form>@endif
        </div>
        <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
            @foreach($sugeridas as $clave => $s)
                @php $sp = $plantillas->firstWhere('nombre', $s['datos']['nombre']); @endphp
                <details class="rounded-lg border border-gray-200 p-3">
                    <summary class="flex cursor-pointer list-none items-start gap-3">
                        <x-icono :name="$s['icono']" class="mt-0.5 size-5 shrink-0 text-azul-800"/>
                        <span class="min-w-0 flex-1"><b class="flex flex-wrap items-center gap-2 text-sm text-azul-950">{{ $s['titulo'] }}
                            @if($sp)<span class="wab-badge {{ ['APPROVED' => 'ok', 'PENDING' => 'aviso', 'REJECTED' => 'error'][$sp->estado] ?? '' }}">{{ \App\Models\WhatsApp\Plantilla::ESTADOS[$sp->estado] ?? $sp->estado }}</span>@elseif($s['datos']['categoria'] === 'MARKETING')<span class="wab-badge">Promoción</span>@endif</b>
                            <span class="block text-xs text-gray-500">{{ $s['para'] }}</span></span>
                        <x-icono name="chevron-down" class="size-4 shrink-0 text-gray-400"/>
                    </summary>
                    <div class="wab-burbuja-ejemplo mt-3 text-sm">{{ preg_replace_callback('/\{\{(\d+)\}\}/', fn ($m) => $s['datos']['ejemplos'][(int) $m[1]] ?? '…', $s['datos']['cuerpo']) }}
                        @if($s['datos']['pie'])<small class="mt-1 block text-gray-500">{{ $s['datos']['pie'] }}</small>@endif
                        @if($s['datos']['respuestas'])<div class="mt-2 grid gap-1">@foreach($s['datos']['respuestas'] as $b)<span class="wab-boton-ejemplo">{{ $b }}</span>@endforeach</div>@endif
                    </div>
                    @if($faltan->has($clave))<form method="POST" action="{{ route('whatsapp.plantillas.sugerida', $clave) }}" class="mt-3">@csrf<button class="btn btn-sec !py-1.5 text-sm"><x-icono name="send" class="size-4"/>Enviar a revisión</button></form>@endif
                </details>
            @endforeach
        </div>
    </section>
    @endif

    <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
        <section>
            <h2 class="mb-3 flex items-center gap-2 font-semibold text-azul-950"><x-icono name="layout-template" class="size-5"/>Sus plantillas ({{ $plantillas->count() }})</h2>
            @forelse($plantillas as $p)
                @php
                    $color = ['APPROVED' => 'ok', 'PENDING' => 'aviso', 'IN_APPEAL' => 'aviso', 'REJECTED' => 'error', 'PAUSED' => 'error', 'DISABLED' => 'error'][$p->estado] ?? '';
                    $n = $p->cantidadVariables();
                @endphp
                <article class="wab-plantilla">
                    <header class="flex flex-wrap items-center gap-2">
                        <strong class="font-mono text-sm text-azul-950">{{ $p->nombre }}</strong>
                        <span class="wab-badge {{ $color }}">{{ \App\Models\WhatsApp\Plantilla::ESTADOS[$p->estado] ?? $p->estado }}</span>
                        <span class="wab-badge">{{ $p->categoria === 'MARKETING' ? 'Promoción' : ($p->categoria === 'UTILITY' ? 'Servicio' : $p->categoria) }}</span>
                        <span class="wab-badge">{{ $p->idioma }}</span>
                        @if(in_array($p->encabezado, ['DOCUMENT', 'IMAGE']))<span class="wab-badge info"><x-icono name="paperclip" class="size-3"/>{{ $p->encabezado === 'DOCUMENT' ? 'Con documento' : 'Con imagen' }}</span>@endif
                        @if($p->esDelSistema())<span class="wab-badge info">Del sistema</span>@endif
                        @if($p->deEjemplo())<span class="wab-badge" title="Meta solo deja enviarla desde los números de prueba, no desde su número real.">Ejemplo de Meta · solo prueba</span>@endif
                        @if($p->enviable() && $cuenta->conectada())<button type="button" class="btn btn-pri !py-1 text-sm ml-auto" data-enviar="{{ $p->id }}"><x-icono name="send" class="size-4"/>Enviar</button>@endif
                        <form method="POST" action="{{ route('whatsapp.plantillas.destroy', $p) }}" class="{{ $p->enviable() && $cuenta->conectada() ? '' : 'ml-auto' }}" data-confirmar="¿Borrar la plantilla «{{ $p->nombre }}»?" data-detalle="También se borra en Meta. El mismo nombre no se puede volver a usar por 30 días." data-peligro>@csrf @method('DELETE')
                            <button class="wab-icono-btn" title="Borrar" aria-label="Borrar plantilla"><x-icono name="trash-2" class="size-4"/></button></form>
                    </header>
                    <div class="wab-burbuja-ejemplo">
                        @if($p->encabezado === 'TEXT' && $p->encabezado_texto)<strong class="block">{{ $p->encabezado_texto }}</strong>@endif
                        {!! preg_replace('/\{\{(\d+)\}\}/', '<mark>&#123;&#123;$1&#125;&#125;</mark>', nl2br(e($p->cuerpo))) !!}
                        @if($p->pie)<small class="mt-1 block text-gray-500">{{ $p->pie }}</small>@endif
                        @if($p->botones)<div class="mt-2 grid gap-1">@foreach($p->botones as $b)<span class="wab-boton-ejemplo">{{ $b['text'] ?? '' }}</span>@endforeach</div>@endif
                    </div>
                    @if($p->motivo)<p class="mt-2 text-xs text-red-700">Motivo de Meta: {{ $p->motivo }}</p>@endif
                    @if($n && !in_array($p->estado, ['REJECTED', 'DISABLED']) && !$p->esDelSistema())
                        <form method="POST" action="{{ route('whatsapp.plantillas.variables', $p) }}" class="mt-3 grid gap-2 sm:grid-cols-2">@csrf
                            @for($i = 1; $i <= $n; $i++)
                                <label class="grid gap-1 text-xs"><span class="font-semibold text-gray-600">&#123;&#123;{{ $i }}&#125;&#125; se llena con</span>
                                    <select name="variables[{{ $i }}]" class="campo !py-1.5 text-sm">
                                        @foreach($variables as $k => $t)<option value="{{ $k }}" @selected(($p->variables[$i] ?? 'libre') === $k)>{{ $t }}</option>@endforeach
                                    </select></label>
                            @endfor
                            <div class="sm:col-span-2"><button class="btn btn-sec !py-1.5 text-sm">Guardar datos automáticos</button></div>
                        </form>
                    @endif
                </article>
            @empty
                <div class="rounded-xl border border-dashed border-gray-300 p-8 text-center text-sm text-gray-500">
                    @if($cuenta->conectada())Todavía no hay plantillas. Toque «Traer de Meta» o cree una a la derecha.@else Vincule WhatsApp para crear y usar plantillas.@endif
                </div>
            @endforelse
        </section>

        <section>
            <x-ui.panel title="Nueva plantilla" icon="plus" description="Meta la revisa (suele tardar minutos). Escriba como le hablaría a un cliente; sin mayúsculas sostenidas ni enlaces acortados.">
                <div class="mb-4 flex flex-wrap gap-2 text-xs">
                    <span class="self-center font-semibold text-gray-500">Ideas:</span>
                    <button type="button" class="wab-chip" data-ejemplo="cv">CV listo (con PDF)</button>
                    <button type="button" class="wab-chip" data-ejemplo="recordatorio">Recordatorio</button>
                    <button type="button" class="wab-chip" data-ejemplo="seguimiento">Seguimiento</button>
                    <button type="button" class="wab-chip" data-ejemplo="promo">Promoción</button>
                </div>
                <form method="POST" action="{{ route('whatsapp.plantillas.store') }}" enctype="multipart/form-data" id="wabNueva" class="grid gap-3">@csrf
                    <div class="grid gap-3 sm:grid-cols-3">
                        <label class="grid gap-1 text-sm sm:col-span-3"><span class="font-semibold text-gray-700">Nombre interno</span><input name="nombre" value="{{ old('nombre') }}" required maxlength="120" pattern="[a-z0-9_]+" class="campo font-mono" placeholder="cv_listo"><small class="text-gray-500">Minúsculas, números y guion bajo.</small></label>
                        <label class="grid gap-1 text-sm"><span class="font-semibold text-gray-700">Tipo</span><select name="categoria" class="campo"><option value="UTILITY" @selected(old('categoria') === 'UTILITY')>Servicio</option><option value="MARKETING" @selected(old('categoria') === 'MARKETING')>Promoción</option></select></label>
                        <label class="grid gap-1 text-sm"><span class="font-semibold text-gray-700">Idioma</span><select name="idioma" class="campo">@foreach($idiomas as $k => $t)<option value="{{ $k }}" @selected(old('idioma', 'es') === $k)>{{ $t }}</option>@endforeach</select></label>
                        <label class="grid gap-1 text-sm"><span class="font-semibold text-gray-700">Encabezado</span>
                            <select name="encabezado" id="wabEnc" class="campo">
                                @foreach(['NONE' => 'Ninguno', 'TEXT' => 'Texto', 'DOCUMENT' => 'Documento (PDF)', 'IMAGE' => 'Imagen'] as $k => $t)<option value="{{ $k }}" @selected(old('encabezado', 'NONE') === $k)>{{ $t }}</option>@endforeach
                            </select></label>
                    </div>
                    <label class="grid gap-1 text-sm" data-enc="TEXT" hidden><span class="font-semibold text-gray-700">Texto del encabezado</span><input name="encabezado_texto" value="{{ old('encabezado_texto') }}" maxlength="60" class="campo"></label>
                    <label class="grid gap-1 text-sm" data-enc="DOCUMENT IMAGE" hidden><span class="font-semibold text-gray-700">Archivo de ejemplo para Meta</span><input type="file" name="ejemplo_archivo" accept=".pdf,.jpg,.jpeg,.png" class="campo"><small class="text-gray-500">Solo para la revisión. Al enviar, va el archivo real (por ejemplo el CV del cliente).</small></label>
                    <label class="grid gap-1 text-sm"><span class="flex items-center justify-between"><span class="font-semibold text-gray-700">Mensaje</span><button type="button" id="wabVar" class="wab-chip">+ Variable</button></span>
                        <textarea name="cuerpo" id="wabCuerpo" rows="5" maxlength="1024" required class="campo" placeholder="Hola @{{1}}, su currículum ya está listo…">{{ old('cuerpo') }}</textarea></label>
                    <div id="wabVariables" class="grid gap-2"></div>
                    <label class="grid gap-1 text-sm"><span class="font-semibold text-gray-700">Pie (opcional)</span><input name="pie" value="{{ old('pie') }}" maxlength="60" class="campo" placeholder="Responda BAJA para no recibir más mensajes"></label>
                    <div class="grid gap-2 sm:grid-cols-3">
                        @for($i = 0; $i < 3; $i++)<input name="respuestas[]" value="{{ old('respuestas.'.$i) }}" maxlength="25" class="campo text-sm" placeholder="Respuesta rápida {{ $i + 1 }}">@endfor
                    </div>
                    <div class="grid gap-2 sm:grid-cols-[1fr_2fr]">
                        <input name="boton_url_texto" value="{{ old('boton_url_texto') }}" maxlength="25" class="campo text-sm" placeholder="Botón con enlace">
                        <input name="boton_url" value="{{ old('boton_url') }}" type="url" class="campo text-sm" placeholder="https://…">
                    </div>
                    <div class="wab-telefono" aria-label="Vista previa"><div class="wab-burbuja-ejemplo" id="wabVista"></div></div>
                    @if($errors->any())<p class="text-sm text-red-600">{{ $errors->first() }}</p>@endif
                    <button class="btn btn-pri" @disabled(!$cuenta->conectada())><x-icono name="send" class="size-4"/>Enviar a Meta para aprobar</button>
                </form>
            </x-ui.panel>
        </section>
    </div>
</div>

@if($cuenta->conectada())
<dialog class="wab-dialogo !w-[min(720px,96vw)]" id="wabEnvio" aria-labelledby="wabEnvioT">
    <div class="wab-dialogo-cuerpo">
        <header><h2 id="wabEnvioT">Enviar plantilla por WhatsApp</h2><button type="button" class="wab-icono-btn" data-cerrar aria-label="Cerrar"><x-icono name="x" class="size-5"/></button></header>
        <div id="wabEnvioForm" class="grid gap-3">
            <label class="grid gap-1 text-sm"><span class="font-semibold text-gray-700">Plantilla</span><select id="weSel" class="campo"></select></label>
            <div class="grid gap-1 text-sm">
                <span class="font-semibold text-gray-700">Destinatarios <span id="weCuenta" class="font-normal text-gray-500"></span></span>
                <div id="weElegidos" class="flex flex-wrap gap-1.5"></div>
                <div class="relative">
                    <input id="weBuscar" type="search" class="campo" placeholder="Buscar cliente por nombre, profesión, teléfono o cédula" autocomplete="off" aria-label="Buscar cliente">
                    <ul id="weResultados" class="we-resultados" hidden></ul>
                </div>
                <div class="flex gap-2"><input id="weNumero" inputmode="tel" class="campo" placeholder="O escriba un número (ej.: 8888 8888 o +505 8888 8888)"><button type="button" id="weNumeroBtn" class="btn btn-sec">Agregar</button></div>
            </div>
            <div id="weCampos" class="grid gap-2"></div>
            <div id="weEncabezado" class="grid gap-2 text-sm" hidden>
                <span class="font-semibold text-gray-700" id="weEncT">Archivo del encabezado</span>
                <label class="flex items-center gap-2" id="weCvL"><input type="radio" name="weEnc" value="cv" checked class="accent-azul-800"> El CV de cada cliente en PDF
                    <select id="weDiseno" class="campo !w-auto !py-1 text-sm">@foreach($disenos as $k => $t)<option value="{{ $k }}" @selected($k === 'pro')>{{ $t }}</option>@endforeach</select></label>
                <label class="flex items-center gap-2"><input type="radio" name="weEnc" value="archivo" class="accent-azul-800"> El mismo archivo para todos</label>
                <input type="file" id="weArchivo" accept=".pdf,.jpg,.jpeg,.png" class="campo" hidden>
            </div>
            <label class="flex flex-wrap items-center gap-2 text-sm"><input type="checkbox" id="weProg" class="accent-azul-800"> Programar para
                <input type="datetime-local" id="weCuando" class="campo !w-auto !py-1 text-sm" disabled></label>
            <div class="wab-telefono"><p class="text-xs text-gray-500">Vista previa (primer destinatario)</p><div class="wab-burbuja-ejemplo" id="weVista"></div></div>
            <p class="text-xs text-gray-500">Más de 10 destinatarios: los primeros salen de una vez y el resto en cola, uno cada 3 segundos. Quien escribió «BAJA» se salta solo.</p>
        </div>
        <div id="weResultado" hidden></div>
        <footer><button type="button" class="btn btn-sec" data-cerrar>Cerrar</button><button type="button" id="weEnviar" class="btn btn-pri"><x-icono name="send" class="size-4"/><span>Enviar</span></button></footer>
    </div>
</dialog>
@php
    $wePlantillas = $plantillas->filter(fn ($p) => $p->enviable())->map(fn ($p) => ['id' => $p->id, 'nombre' => $p->nombre, 'idioma' => $p->idioma, 'encabezado' => $p->encabezado, 'encabezado_texto' => $p->encabezado_texto, 'cuerpo' => $p->cuerpo, 'pie' => $p->pie, 'n' => $p->cantidadVariables(), 'variables' => (object) ($p->variables ?? []), 'categoria' => $p->categoria])->values();
    $weDatos = ['plantillas' => $wePlantillas, 'variables' => $variables, 'pre' => $preElegidos, 'buscar' => route('whatsapp.api.clientes'), 'enviar' => url('whatsapp/plantillas'), 'programados' => route('whatsapp.programados')];
@endphp
<script>window.WAB_ENVIO = {!! json_encode($weDatos, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!};</script>
@endif

@push('scripts')
<script src="{{ asset('js/whatsapp-envio.js') }}?v={{ filemtime(public_path('js/whatsapp-envio.js')) }}" defer></script>
<script>window.WAB_PLANTILLA = {!! json_encode(['vars' => $variables, 'viejas' => ['variables' => old('variables', []) ?: (object) [], 'ejemplos' => old('ejemplos', []) ?: (object) []]], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) !!};</script>
@verbatim
<script>
(() => {
    const f = document.getElementById('wabNueva'); if (!f) return;
    const cuerpo = document.getElementById('wabCuerpo'), caja = document.getElementById('wabVariables'), vista = document.getElementById('wabVista'), enc = document.getElementById('wabEnc');
    const VARS = window.WAB_PLANTILLA.vars;
    const viejas = window.WAB_PLANTILLA.viejas;
    const IDEAS = {
        cv: { nombre: 'cv_listo', categoria: 'UTILITY', encabezado: 'DOCUMENT', cuerpo: 'Hola {{1}}, su currículum ya está listo. Se lo adjuntamos en PDF para que lo revise. Si necesita algún cambio, responda a este mensaje.', pie: 'Responda BAJA para no recibir más mensajes', vars: { 1: 'primer_nombre' } },
        recordatorio: { nombre: 'recordatorio_cita', categoria: 'UTILITY', encabezado: 'NONE', cuerpo: 'Hola {{1}}, le recordamos su cita en {{2}} el {{3}}. Si no puede asistir, responda a este mensaje.', pie: '', vars: { 1: 'primer_nombre', 2: 'negocio', 3: 'libre' } },
        seguimiento: { nombre: 'seguimiento_cliente', categoria: 'UTILITY', encabezado: 'NONE', cuerpo: 'Hola {{1}}, le escribimos de {{2}} para saber si pudo enviar su currículum. ¿Le ayudamos con algo más?', pie: '', vars: { 1: 'primer_nombre', 2: 'negocio' } },
        promo: { nombre: 'promocion_mes', categoria: 'MARKETING', encabezado: 'NONE', cuerpo: 'Hola {{1}}, este mes en {{2}} le actualizamos el currículum con descuento. Responda SÍ para apartar su espacio.', pie: 'Responda BAJA para no recibir promociones', vars: { 1: 'primer_nombre', 2: 'negocio' } },
    };
    const esc = (s) => s.replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
    function filas() {
        const n = Math.max(0, ...[...cuerpo.value.matchAll(/\{\{(\d+)\}\}/g)].map(m => +m[1]));
        const antes = {}; caja.querySelectorAll('[data-i]').forEach(d => antes[d.dataset.i] = [d.querySelector('select').value, d.querySelector('input').value]);
        caja.replaceChildren();
        for (let i = 1; i <= n; i++) {
            const d = document.createElement('div'); d.dataset.i = i; d.className = 'grid grid-cols-[auto_1fr_1fr] items-center gap-2 text-sm';
            const et = document.createElement('code'); et.textContent = '{{' + i + '}}';
            const s = document.createElement('select'); s.name = `variables[${i}]`; s.className = 'campo !py-1.5 text-sm';
            for (const [k, t] of Object.entries(VARS)) { const o = new Option(t, k); s.append(o); }
            s.value = antes[i]?.[0] || viejas.variables[i] || (i === 1 ? 'primer_nombre' : 'libre');
            const e = document.createElement('input'); e.name = `ejemplos[${i}]`; e.required = true; e.maxLength = 200; e.className = 'campo !py-1.5 text-sm'; e.placeholder = 'Ejemplo para Meta';
            e.value = antes[i]?.[1] || viejas.ejemplos[i] || ({ primer_nombre: 'María', nombre_completo: 'María López', negocio: 'Mi CV', fecha: '15 de enero' }[s.value] || '');
            s.onchange = () => { if (!e.value) e.value = ({ primer_nombre: 'María', negocio: 'Mi CV' }[s.value] || ''); previa(); };
            e.oninput = previa;
            d.append(et, s, e); caja.append(d);
        }
        previa();
    }
    function previa() {
        let t = esc(cuerpo.value || 'Escriba el mensaje…').replace(/\n/g, '<br>');
        t = t.replace(/\{\{(\d+)\}\}/g, (m, i) => '<mark>' + esc(caja.querySelector(`[data-i="${i}"] input`)?.value || m) + '</mark>');
        const h = f.encabezado_texto.value && enc.value === 'TEXT' ? '<strong class="block">' + esc(f.encabezado_texto.value) + '</strong>' : (enc.value === 'DOCUMENT' ? '<span class="wab-doc-ejemplo">📄 CV_Maria_Lopez.pdf</span>' : enc.value === 'IMAGE' ? '<span class="wab-doc-ejemplo">🖼️ Imagen</span>' : '');
        const pie = f.pie.value ? '<small class="mt-1 block text-gray-500">' + esc(f.pie.value) + '</small>' : '';
        const botones = [...f.querySelectorAll('[name="respuestas[]"]'), f.boton_url_texto].map(x => x.value.trim()).filter(Boolean).map(b => '<span class="wab-boton-ejemplo">' + esc(b) + '</span>').join('');
        vista.innerHTML = h + t + pie + (botones ? '<div class="mt-2 grid gap-1">' + botones + '</div>' : '');
    }
    const verEnc = () => f.querySelectorAll('[data-enc]').forEach(x => x.hidden = !x.dataset.enc.split(' ').includes(enc.value));
    enc.onchange = () => { verEnc(); previa(); };
    cuerpo.addEventListener('input', filas);
    f.addEventListener('input', (e) => { if (e.target !== cuerpo) previa(); });
    document.getElementById('wabVar').onclick = () => {
        const n = Math.max(0, ...[...cuerpo.value.matchAll(/\{\{(\d+)\}\}/g)].map(m => +m[1])) + 1;
        const p = cuerpo.selectionStart ?? cuerpo.value.length;
        cuerpo.value = cuerpo.value.slice(0, p) + `{{${n}}}` + cuerpo.value.slice(p);
        cuerpo.focus(); filas();
    };
    document.querySelectorAll('[data-ejemplo]').forEach(b => b.onclick = () => {
        const x = IDEAS[b.dataset.ejemplo];
        f.nombre.value = x.nombre; f.categoria.value = x.categoria; enc.value = x.encabezado; cuerpo.value = x.cuerpo; f.pie.value = x.pie;
        verEnc(); caja.replaceChildren(); filas();
        Object.entries(x.vars).forEach(([i, v]) => { const d = caja.querySelector(`[data-i="${i}"]`); if (d) { d.querySelector('select').value = v; d.querySelector('input').value = { primer_nombre: 'María', negocio: 'Mi CV', libre: 'lunes 20 a las 3 p. m.' }[v] || ''; } });
        previa();
    });
    verEnc(); filas();
})();
</script>
@endverbatim
@endpush
</x-layout>
