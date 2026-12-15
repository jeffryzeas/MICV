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
        ];
    @endphp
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
                <span class="wab-avatar" id="wabCabAvatar"></span>
                <div class="min-w-0 flex-1">
                    <p class="wab-cab-nombre" id="wabCabNombre"></p>
                    <p class="wab-cab-sub" id="wabCabSub"></p>
                </div>
                <span class="wab-ventana" id="wabVentana"></span>
                <a id="wabFicha" class="wab-icono-btn" title="Ver ficha del cliente" aria-label="Ver ficha del cliente" hidden><x-icono name="id-card" class="size-5"/></a>
                <details class="wab-menu">
                    <summary class="wab-icono-btn" aria-label="Más opciones"><x-icono name="ellipsis-vertical" class="size-5"/></summary>
                    <div class="wab-menu-lista"><button type="button" id="wabBaja"></button></div>
                </details>
            </header>
            <div class="wab-mensajes" id="wabMensajes" hidden aria-live="polite"></div>

            <footer class="wab-redactar" id="wabRedactar" hidden>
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
                    <button type="button" class="wab-icono-btn" id="wabRelojBtn" title="Programar" aria-label="Programar el envío"><x-icono name="clock" class="size-5"/></button>
                    <textarea id="wabTexto" rows="1" maxlength="4096" placeholder="Escriba un mensaje" aria-label="Mensaje"></textarea>
                    <button type="button" class="wab-enviar" id="wabEnviar" aria-label="Enviar"><x-icono name="send-horizontal" class="size-5"/></button>
                </div>
            </footer>
        </section>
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

    {{-- Panel: CV --}}
    <dialog class="wab-dialogo" id="wabDlgCv" aria-labelledby="wabDlgCvT">
        <form method="dialog" class="wab-dialogo-cuerpo">
            <header><h2 id="wabDlgCvT">Enviar el CV por WhatsApp</h2><button value="cancelar" class="wab-icono-btn" aria-label="Cerrar"><x-icono name="x" class="size-5"/></button></header>
            <div class="grid gap-3 sm:grid-cols-2">
                <label class="grid gap-1 text-sm"><span class="font-semibold text-gray-700">Diseño</span><select id="wabCvDiseno" class="campo"></select></label>
                <label class="grid gap-1 text-sm"><span class="font-semibold text-gray-700">Idioma</span><select id="wabCvIdioma" class="campo"><option value="es">Español</option><option value="en">Inglés</option></select></label>
            </div>
            <div id="wabCvAbierta" class="grid gap-1 text-sm"><span class="font-semibold text-gray-700">Mensaje con el PDF</span><textarea id="wabCvTexto" rows="2" maxlength="1024" class="campo"></textarea></div>
            <div id="wabCvCerrada" hidden>
                <p class="mb-2 rounded-lg bg-amber-50 p-3 text-sm text-amber-900">El cliente no ha escrito en las últimas 24 h: el CV se manda dentro de una plantilla aprobada <b>con documento</b> en el encabezado.</p>
                <label class="grid gap-1 text-sm"><span class="font-semibold text-gray-700">Plantilla</span><select id="wabCvPlantilla" class="campo"></select></label>
                <div id="wabCvCampos" class="mt-2 grid gap-2"></div>
            </div>
            <footer><button value="cancelar" class="btn btn-sec">Cancelar</button><button type="button" id="wabCvEnviar" class="btn btn-pri"><x-icono name="send" class="size-4"/>Generar y enviar</button></footer>
        </form>
    </dialog>
</div>
@push('scripts')
<script src="{{ asset('js/whatsapp.js') }}?v={{ filemtime(public_path('js/whatsapp.js')) }}" defer></script>
@endpush
</x-layout>
