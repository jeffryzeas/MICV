<x-layout titulo="WhatsApp" activo="whatsapp">
<div class="gestion wab-pagina">
    @include('whatsapp._nav')
    @php
        $datos = [
            'api' => url('whatsapp/api'),
            'base' => url('whatsapp'),
            'abrir' => $abrir,
            'accion' => $accion,
            'conectada' => $cuenta->conectada(),
            'plantillas' => $plantillas->map(fn ($p) => ['id' => $p->id, 'nombre' => $p->nombre, 'idioma' => $p->idioma, 'encabezado' => $p->encabezado, 'encabezado_texto' => $p->encabezado_texto, 'cuerpo' => $p->cuerpo, 'pie' => $p->pie, 'n' => $p->cantidadVariables(), 'variables' => (object) ($p->variables ?? []), 'categoria' => $p->categoria])->values(),
            'variables' => $variables,
            'disenos' => collect($disenos)->map(fn ($d, $k) => is_array($d) ? ($d['nombre'] ?? $d[0] ?? $k) : $d),
            'aviso' => $aviso,
            'saludo' => $saludo,
            'etapas' => $etapas,
            'etiquetas' => $etiquetas,
            'respuestas' => $respuestas,
            'clientes' => route('whatsapp.api.clientes'),
            'ofrecer' => url('whatsapp/clientes'),
            'plantillasUrl' => route('whatsapp.plantillas'),
        ];
    @endphp
    <template id="wabIconos">@foreach(['pin', 'pin-off', 'archive', 'archive-restore', 'briefcase', 'mail', 'phone', 'id-card', 'file-text', 'contact', 'link-2', 'x', 'refresh-cw', 'sticky-note', 'tag', 'user-plus', 'external-link', 'message-circle', 'pencil', 'trash-2', 'zap', 'check', 'clock'] as $i)<span data-i="{{ $i }}"><x-icono :name="$i" class="size-4"/></span>@endforeach</template>
    <script>window.WAB = {!! json_encode($datos, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_UNESCAPED_UNICODE) !!};</script>

    <div class="wab" id="wab" data-vista="lista">
        <aside class="wab-lado">
            <div class="wab-lado-top">
                <div class="wab-buscar"><x-icono name="search" class="size-4"/><input id="wabBuscar" type="search" placeholder="Buscar cliente o número" aria-label="Buscar conversación"></div>
                <button type="button" id="wabNuevoBtn" class="wab-icono-btn" title="Nuevo chat" aria-label="Nuevo chat"><x-icono name="message-square-plus" class="size-5"/></button>
            </div>
            <form id="wabNuevo" class="wab-nuevo" hidden>
                <select name="codigo" class="campo !w-24 !py-1.5 text-sm" aria-label="Código de país">
                    @foreach(['+506' => '🇨🇷 +506', '+505' => '🇳🇮 +505', '+504' => '🇭🇳 +504', '+503' => '🇸🇻 +503', '+502' => '🇬🇹 +502', '+507' => '🇵🇦 +507', '+1' => '🇺🇸 +1', '+34' => '🇪🇸 +34', '+52' => '🇲🇽 +52'] as $k => $t)<option value="{{ $k }}">{{ $t }}</option>@endforeach
                </select>
                <input name="numero" inputmode="tel" required class="campo !py-1.5 text-sm" placeholder="Número">
                <button class="btn btn-pri !py-1.5">Abrir</button>
            </form>
            <div class="wab-filtros" role="toolbar" aria-label="Filtrar conversaciones">
                <button type="button" class="wab-filtro activo" data-filtro="todos">Todos</button>
                <button type="button" class="wab-filtro" data-filtro="no_leidos">No leídos</button>
                <button type="button" class="wab-filtro" data-filtro="esperando" title="Se les preguntó si quieren su CV o tarjeta">Esperan «Sí»</button>
                <select id="wabFiltroEtapa" class="wab-filtro-sel" aria-label="Filtrar por etapa"><option value="">Etapa</option>@foreach($etapas as $k => $t)<option value="{{ $k }}">{{ $t }}</option>@endforeach</select>
                <select id="wabFiltroEtq" class="wab-filtro-sel" aria-label="Filtrar por etiqueta"><option value="">Etiqueta</option></select>
                <button type="button" class="wab-filtro" data-filtro="archivados"><x-icono name="archive" class="inline size-3.5"/> Archivados</button>
            </div>
            <ul id="wabLista" class="wab-lista" aria-label="Conversaciones"></ul>
        </aside>

        <section class="wab-chat" id="wabChat" aria-label="Conversación">
            <div class="wab-vacio" id="wabVacio">
                <x-icono name="messages-square" class="size-14 text-gray-300"/>
                <p class="mt-3 font-semibold text-gray-600">Elija una conversación</p>
                <p class="mt-1 max-w-sm text-center text-sm text-gray-500">Aquí aparecen las respuestas de sus clientes. Para escribirle a alguien nuevo, toque <b>Nuevo chat</b> o el botón WhatsApp en la ficha del cliente.</p>
            </div>
            <header class="wab-cab" id="wabCab" hidden>
                <button type="button" class="wab-icono-btn wab-solo-movil" id="wabAtras" aria-label="Volver a la lista"><x-icono name="arrow-left" class="size-5"/></button>
                <button type="button" class="wab-cab-info flex items-center gap-3" id="wabCabInfo" title="Ver datos del contacto">
                    <span class="wab-avatar" id="wabCabAvatar"></span>
                    <span class="min-w-0 flex-1">
                        <span class="wab-cab-nombre block" id="wabCabNombre"></span>
                        <span class="wab-cab-sub block" id="wabCabSub"></span>
                    </span>
                </button>
                <span class="wab-ventana" id="wabVentana"></span>
                <a id="wabFicha" class="wab-icono-btn" title="Ver ficha del cliente" aria-label="Ver ficha del cliente" hidden><x-icono name="id-card" class="size-5"/></a>
                <button type="button" class="wab-icono-btn" id="wabPanelBtn" title="Datos del contacto (CRM)" aria-label="Datos del contacto"><x-icono name="panel-right" class="size-5"/></button>
                <details class="wab-menu">
                    <summary class="wab-icono-btn" aria-label="Más opciones"><x-icono name="ellipsis-vertical" class="size-5"/></summary>
                    <div class="wab-menu-lista">
                        <button type="button" id="wabFijar"></button>
                        <button type="button" id="wabArchivar"></button>
                        <button type="button" id="wabNoLeido">Marcar como no leído</button>
                        <button type="button" id="wabRapidasBtn2">Respuestas rápidas…</button>
                        <button type="button" id="wabBaja"></button>
                    </div>
                </details>
            </header>
            <div class="wab-mensajes" id="wabMensajes" hidden aria-live="polite"></div>

            <footer class="wab-redactar relative" id="wabRedactar" hidden>
                <div class="wab-rapidas" id="wabRapidas" hidden role="listbox" aria-label="Respuestas rápidas"></div>
                <div class="wab-aviso" id="wabAviso" hidden></div>
                <div class="wab-adjunto" id="wabAdjunto" hidden>
                    <x-icono name="paperclip" class="size-4 shrink-0"/><span class="min-w-0 flex-1 truncate" id="wabAdjuntoNombre"></span>
                    <button type="button" class="wab-icono-btn" id="wabAdjuntoQuitar" aria-label="Quitar archivo"><x-icono name="x" class="size-4"/></button>
                </div>
                <div class="wab-programar" id="wabProgramar" hidden>
                    <x-icono name="calendar-clock" class="size-4 shrink-0 text-oro-500"/>
                    <label class="text-sm">Enviar el <input type="datetime-local" id="wabCuando" class="campo !inline-block !w-auto !py-1 text-sm"></label>
                    <button type="button" class="wab-icono-btn ml-auto" id="wabProgramarQuitar" aria-label="Enviar ahora"><x-icono name="x" class="size-4"/></button>
                </div>
                <div class="wab-fila">
                    <button type="button" class="wab-icono-btn" id="wabAdjuntar" title="Adjuntar archivo" aria-label="Adjuntar archivo"><x-icono name="paperclip" class="size-5"/></button>
                    <input type="file" id="wabArchivo" hidden accept="application/pdf,image/jpeg,image/png,image/webp,.doc,.docx,.xls,.xlsx,audio/mpeg,audio/ogg,video/mp4">
                    <button type="button" class="wab-icono-btn" id="wabPlantillaBtn" title="Usar plantilla" aria-label="Usar plantilla"><x-icono name="layout-template" class="size-5"/></button>
                    <button type="button" class="wab-icono-btn" id="wabCvBtn" title="Enviar el CV" aria-label="Enviar el CV" hidden><x-icono name="file-text" class="size-5"/></button>
                    <button type="button" class="wab-icono-btn" id="wabTarjetaBtn" title="Enviar la tarjeta de presentación" aria-label="Enviar la tarjeta" hidden><x-icono name="contact" class="size-5"/></button>
                    <button type="button" class="wab-icono-btn" id="wabRapidasBtn" title="Respuestas rápidas (escriba /)" aria-label="Respuestas rápidas"><x-icono name="zap" class="size-5"/></button>
                    <button type="button" class="wab-icono-btn" id="wabRelojBtn" title="Programar" aria-label="Programar el envío"><x-icono name="clock" class="size-5"/></button>
                    <textarea id="wabTexto" rows="1" maxlength="4096" placeholder="Escriba un mensaje" aria-label="Mensaje"></textarea>
                    <button type="button" class="wab-enviar" id="wabEnviar" aria-label="Enviar"><x-icono name="send-horizontal" class="size-5"/></button>
                </div>
            </footer>
        </section>

        {{-- Panel del contacto (CRM) --}}
        <aside class="wab-ficha" id="wabPanel" hidden aria-label="Datos del contacto">
            <header class="wab-ficha-cab">
                <button type="button" class="wab-icono-btn" id="wabPanelCerrar" aria-label="Cerrar"><x-icono name="x" class="size-5"/></button>
                <h2 class="font-semibold text-azul-950">Datos del contacto</h2>
            </header>
            <div id="wabPanelCuerpo"></div>
        </aside>
    </div>

    {{-- Panel: plantilla --}}
    <dialog class="wab-dialogo" id="wabDlgPlantilla" aria-labelledby="wabDlgPlantillaT">
        <form method="dialog" class="wab-dialogo-cuerpo" id="wabFormPlantilla">
            <header><h2 id="wabDlgPlantillaT">Enviar con plantilla</h2><button value="cancelar" class="wab-icono-btn" aria-label="Cerrar"><x-icono name="x" class="size-5"/></button></header>
            <label class="grid gap-1 text-sm"><span class="font-semibold text-gray-700">Plantilla aprobada</span><select id="wabPlSel" class="campo"></select></label>
            <div id="wabPlCampos" class="grid gap-2"></div>
            <label class="grid gap-1 text-sm" id="wabPlArchivoL" hidden><span class="font-semibold text-gray-700" id="wabPlArchivoT">Archivo del encabezado</span><input type="file" id="wabPlArchivo" class="campo" accept="application/pdf,image/jpeg,image/png"></label>
            <label class="flex items-center gap-2 text-sm" id="wabPlCvL" hidden><input type="checkbox" id="wabPlCv" class="accent-azul-800"> Adjuntar el CV del cliente como documento</label>
            <div class="wab-telefono"><div class="wab-burbuja-ejemplo" id="wabPlVista"></div></div>
            <p class="text-xs text-gray-500" id="wabPlNota"></p>
            <footer><button value="cancelar" class="btn btn-sec">Cancelar</button><button type="button" id="wabPlEnviar" class="btn btn-pri"><x-icono name="send" class="size-4"/>Enviar</button></footer>
        </form>
    </dialog>

    {{-- Panel: CV o tarjeta --}}
    <dialog class="wab-dialogo" id="wabDlgCv" aria-labelledby="wabDlgCvT">
        <form method="dialog" class="wab-dialogo-cuerpo">
            <header><h2 id="wabDlgCvT">Enviar el CV por WhatsApp</h2><button value="cancelar" class="wab-icono-btn" aria-label="Cerrar"><x-icono name="x" class="size-5"/></button></header>
            <div class="grid gap-3 sm:grid-cols-2" id="wabCvOpciones">
                <label class="grid gap-1 text-sm"><span class="font-semibold text-gray-700">Diseño</span><select id="wabCvDiseno" class="campo"></select></label>
                <label class="grid gap-1 text-sm"><span class="font-semibold text-gray-700">Idioma</span><select id="wabCvIdioma" class="campo"><option value="es">Español</option><option value="en">Inglés</option></select></label>
            </div>
            <label class="flex items-center gap-2 text-sm" id="wabTjHojaL"><input type="checkbox" id="wabTjHoja" class="accent-azul-800"> Mandar también la hoja para imprimir (10 tarjetas en PDF)</label>
            <div class="wab-info-envio" id="wabCvInfo"></div>
            <div id="wabCvAbierta" class="grid gap-1 text-sm"><span class="font-semibold text-gray-700">Mensaje con el documento</span><textarea id="wabCvTexto" rows="2" maxlength="1024" class="campo"></textarea></div>
            <label class="flex items-center gap-2 text-sm" id="wabCvPreguntarL"><input type="checkbox" id="wabCvPreguntar" class="accent-azul-800"> Preguntarle antes «¿Desea recibirlo?» (aunque haya escrito hoy)</label>
            <div id="wabCvCerrada" hidden>
                <p class="mb-2 rounded-lg bg-amber-50 p-3 text-sm text-amber-900">Sin la plantilla «Documento listo», el CV se manda dentro de una plantilla aprobada <b>con documento</b> en el encabezado.</p>
                <label class="grid gap-1 text-sm"><span class="font-semibold text-gray-700">Plantilla</span><select id="wabCvPlantilla" class="campo"></select></label>
                <div id="wabCvCampos" class="mt-2 grid gap-2"></div>
            </div>
            <footer><button value="cancelar" class="btn btn-sec">Cancelar</button><button type="button" id="wabCvEnviar" class="btn btn-pri"><x-icono name="send" class="size-4"/><span>Enviar</span></button></footer>
        </form>
    </dialog>

    {{-- Panel: respuestas rápidas --}}
    <dialog class="wab-dialogo" id="wabDlgRapidas" aria-labelledby="wabDlgRapidasT">
        <form method="dialog" class="wab-dialogo-cuerpo">
            <header><h2 id="wabDlgRapidasT">Respuestas rápidas</h2><button value="cancelar" class="wab-icono-btn" aria-label="Cerrar"><x-icono name="x" class="size-5"/></button></header>
            <p class="text-sm text-gray-500">En el chat escriba <b>/</b> y el atajo (por ejemplo <code>/precios</code>) para pegar el texto. Puede usar <code>{nombre}</code> para el primer nombre del contacto.</p>
            <ul id="wabRapLista" class="grid gap-2"></ul>
            <div class="grid gap-2 rounded-xl border border-gray-200 p-3">
                <input type="hidden" id="wabRapId">
                <label class="grid gap-1 text-sm"><span class="font-semibold text-gray-700">Atajo</span><input id="wabRapAtajo" maxlength="30" class="campo" placeholder="precios"></label>
                <label class="grid gap-1 text-sm"><span class="font-semibold text-gray-700">Texto</span><textarea id="wabRapTexto" rows="3" maxlength="4096" class="campo" placeholder="Hola {nombre}, el CV profesional cuesta…"></textarea></label>
                <div class="flex justify-end gap-2"><button type="button" class="btn btn-sec" id="wabRapLimpiar">Nueva</button><button type="button" class="btn btn-pri" id="wabRapGuardar"><x-icono name="check" class="size-4"/>Guardar</button></div>
            </div>
            <footer><button value="cancelar" class="btn btn-sec">Cerrar</button></footer>
        </form>
    </dialog>
</div>
@push('scripts')
<script src="{{ asset('js/whatsapp.js') }}?v={{ filemtime(public_path('js/whatsapp.js')) }}" defer></script>
@endpush
</x-layout>
