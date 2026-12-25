@php
$cfg = $config;
$color = $cfg?->color_primario ?? '#0B3C74';
if (!preg_match('/^#[0-9a-f]{6}$/i', $color)) { $color = '#0B3C74'; }
$logo = ($cfg && \App\Support\Archivos::existe($cfg->logo)) ? route('marca.logo') : null;
$marca = $cfg?->nombre_negocio ?: 'Mi CV';
$yo = auth()->user();
$iniciales = collect(preg_split('/\s+/', trim((string) $yo->name)))->filter()->take(2)->map(fn ($x) => mb_strtoupper(mb_substr($x, 0, 1)))->implode('');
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
    'notas' => route('notas.guardar'),
    'marca' => $marca,
    'yo' => $iniciales ?: 'YO',
];
$iconos = ['pin', 'pin-off', 'archive', 'archive-restore', 'briefcase', 'mail', 'phone', 'id-card', 'file-text', 'contact', 'link-2', 'x', 'refresh-cw', 'sticky-note', 'tag', 'user-plus', 'user-round', 'external-link', 'message-circle', 'pencil', 'trash-2', 'zap', 'check', 'clock', 'circle-alert', 'sun', 'moon', 'camera', 'video', 'mic', 'headphones', 'map-pin', 'smartphone', 'reply', 'download', 'play', 'pause', 'plus', 'smile', 'copy', 'chevron-down', 'chevron-left', 'chevron-right', 'send-horizontal'];
$v = fn ($f) => asset($f).'?v='.filemtime(public_path($f));
@endphp
<!doctype html><html lang="es" style="--brand:{{ $color }}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover,interactive-widget=resizes-content"><meta name="csrf-token" content="{{ csrf_token() }}"><meta name="theme-color" content="{{ $color }}"><title>WhatsApp · {{ $marca }}</title><link rel="icon" href="{{ asset('favicon.svg') }}">
<link rel="stylesheet" href="{{ $v('css/tema.css') }}"><link rel="stylesheet" href="{{ $v('css/chat-jz.css') }}"><link rel="stylesheet" href="{{ $v('css/whatsapp-jz.css') }}">
<script>try{const p=localStorage.getItem('jz-tema');document.documentElement.dataset.theme=(p?p==='oscuro':matchMedia('(prefers-color-scheme: dark)').matches)?'dark':'light'}catch(e){document.documentElement.dataset.theme='light'}</script></head>
<body class="wa-body">
<script>window.WAB = {!! json_encode($datos, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_UNESCAPED_UNICODE) !!};</script>
<template id="wabIconos">@foreach($iconos as $i)<span data-i="{{ $i }}"><x-icono :name="$i"/></span>@endforeach</template>
<div class="wa wabx" id="wab" data-view="list">

{{-- Barra angosta: secciones del módulo --}}
<nav class="wa-rail" aria-label="WhatsApp">
  <div class="wa-rail-top">
    <a class="wa-rail-btn activo" href="{{ route('whatsapp.index') }}" title="Conversaciones" aria-label="Conversaciones" aria-current="page"><x-icono name="messages-square"/><span class="wa-rail-badge" id="wabRailTotal" hidden></span></a>
    <a class="wa-rail-btn" href="{{ route('whatsapp.programados') }}" title="Programados" aria-label="Programados"><x-icono name="calendar-clock"/></a>
    <a class="wa-rail-btn" href="{{ route('whatsapp.plantillas') }}" title="Plantillas" aria-label="Plantillas"><x-icono name="layout-template"/></a>
    <a class="wa-rail-btn" href="{{ route('whatsapp.conexion') }}" title="Conexión" aria-label="Conexión"><x-icono name="plug-zap"/><span class="wab-punto-rail {{ $cuenta->conectada() ? 'ok' : 'no' }}"></span></a>
    <a class="wa-rail-btn" href="{{ route('dashboard') }}" title="Panel de {{ $marca }}" aria-label="Panel de {{ $marca }}"><x-icono name="layout-dashboard"/></a>
  </div>
  <div class="wa-rail-bottom"><button type="button" class="wa-rail-btn" id="wabRailTema" title="Cambiar tema" aria-label="Cambiar tema"></button></div>
</nav>

{{-- Lista de conversaciones --}}
<aside class="wa-side">
  <nav class="wa-migas" aria-label="Ruta de navegación"><a href="{{ route('dashboard') }}"><x-icono name="house"/>Inicio</a><x-icono name="chevron-right"/><span aria-current="page">WhatsApp</span></nav>
  <header class="wa-side-head">
    <h1>WhatsApp</h1>
    <div class="wa-head-actions">
      <button type="button" class="wa-ib" id="wabNuevoBtn" title="Nuevo chat" aria-label="Nuevo chat"><x-icono name="message-square-plus"/></button>
      <div class="wa-menu-wrap"><button type="button" class="wa-ib" id="wabMenuBtn" title="Menú" aria-label="Menú" aria-haspopup="menu" aria-expanded="false"><x-icono name="ellipsis-vertical"/></button>
        <div class="wa-menu" id="wabMenu" role="menu" hidden>
          <a role="menuitem" href="{{ route('whatsapp.programados') }}">Programados</a>
          <a role="menuitem" href="{{ route('whatsapp.plantillas') }}">Plantillas</a>
          <a role="menuitem" href="{{ route('whatsapp.conexion') }}">Conexión{{ $cuenta->conectada() && $cuenta->numero ? ' · '.$cuenta->numero : '' }}</a>
          <button type="button" role="menuitem" id="wabRapidasBtn2">Respuestas rápidas</button>
          <button type="button" role="menuitem" id="wabTema">Tema oscuro</button>
          <a role="menuitem" href="{{ route('dashboard') }}">Volver a {{ $marca }}</a>
        </div></div>
    </div>
  </header>
  @unless($cuenta->conectada())
    <div class="wab-sin-vincular"><x-icono name="plug-zap"/><span>El WhatsApp del negocio todavía no está vinculado.</span><a class="wa-btn primario" href="{{ route('whatsapp.conexion') }}">Vincular</a></div>
  @endunless
  <form id="wabNuevo" class="wab-nuevo-chat" hidden>
    <select name="codigo" aria-label="Código de país">@foreach(['+506' => '🇨🇷 +506', '+505' => '🇳🇮 +505', '+504' => '🇭🇳 +504', '+503' => '🇸🇻 +503', '+502' => '🇬🇹 +502', '+507' => '🇵🇦 +507', '+1' => '🇺🇸 +1', '+34' => '🇪🇸 +34', '+52' => '🇲🇽 +52'] as $k => $t)<option value="{{ $k }}">{{ $t }}</option>@endforeach</select>
    <input name="numero" inputmode="tel" required placeholder="Número" aria-label="Número">
    <button class="wa-btn primario">Abrir</button>
  </form>
  <div class="wa-search"><label class="wa-search-box"><x-icono name="search"/><input id="wabBuscar" type="search" placeholder="Buscar un cliente o un número" aria-label="Buscar conversación" autocomplete="off"><button type="button" class="wa-search-x" id="wabBuscarX" aria-label="Borrar búsqueda" hidden><x-icono name="x"/></button></label></div>
  <div class="wa-chips wab-chips" role="tablist" aria-label="Filtrar conversaciones">
    <button type="button" class="wa-chip activo" data-filtro="todos" role="tab" aria-selected="true">Todos</button>
    <button type="button" class="wa-chip" data-filtro="no_leidos" role="tab" aria-selected="false">No leídos</button>
    <button type="button" class="wa-chip" data-filtro="esperando" role="tab" aria-selected="false" title="Se les preguntó si quieren su CV o tarjeta">Esperan «Sí»</button>
    <button type="button" class="wa-chip" data-filtro="archivados" role="tab" aria-selected="false">Archivados</button>
    <select id="wabFiltroEtapa" class="wa-chip" aria-label="Filtrar por etapa"><option value="">Etapa</option>@foreach($etapas as $k => $t)<option value="{{ $k }}">{{ $t }}</option>@endforeach</select>
    <select id="wabFiltroEtq" class="wa-chip" aria-label="Filtrar por etiqueta"><option value="">Etiqueta</option></select>
  </div>
  <div class="wa-list" id="wabLista" aria-label="Conversaciones"></div>
</aside>

{{-- Conversación --}}
<main class="wa-main">
  <div class="wa-intro" id="wabVacio">
    <div class="wa-intro-art">@if($logo)<img src="{{ $logo }}" alt="">@else<x-icono name="messages-square"/>@endif</div>
    <h2>WhatsApp · {{ $marca }}</h2>
    <p>Aquí aparecen las respuestas de sus clientes.<br>Para escribirle a alguien nuevo, toque «Nuevo chat» o el botón WhatsApp en la ficha del cliente.</p>
    <span class="wa-intro-lock"><x-icono name="lock"/>Mensajes guardados cifrados en su sistema</span>
  </div>

  <section class="wa-conv" id="wabConv" aria-label="Conversación" hidden>
    <header class="wa-conv-head">
      <button type="button" class="wa-ib wa-solo-movil" id="wabAtras" aria-label="Volver a la lista"><x-icono name="arrow-left"/></button>
      <button type="button" class="wa-who" id="wabCabInfo" title="Datos del contacto"><span id="wabCabAvatar"></span><span class="wa-who-txt"><strong><span class="wa-trunc" id="wabCabNombre"></span></strong><small id="wabCabSub"></small></span></button>
      <span id="wabVentana"></span>
      <div class="wa-head-actions">
        <button type="button" class="wa-ib" id="wabFind" title="Buscar" aria-label="Buscar mensajes"><x-icono name="search"/></button>
        <div class="wa-menu-wrap"><button type="button" class="wa-ib" id="wabConvMenuBtn" title="Menú" aria-label="Menú del chat" aria-haspopup="menu" aria-expanded="false"><x-icono name="ellipsis-vertical"/></button>
          <div class="wa-menu" id="wabConvMenu" role="menu" hidden>
            <button type="button" role="menuitem" id="wabPanelBtn">Datos del contacto</button>
            <a role="menuitem" id="wabFicha" hidden>Ficha del cliente</a>
            <button type="button" role="menuitem" id="wabFijar"></button>
            <button type="button" role="menuitem" id="wabArchivar"></button>
            <button type="button" role="menuitem" id="wabNoLeido">Marcar como no leído</button>
            <button type="button" role="menuitem" id="wabBaja"></button>
            <button type="button" role="menuitem" id="wabCerrarChat">Cerrar chat</button>
          </div></div>
      </div>
    </header>
    <div class="wab-busqueda" id="wabBusqueda" role="search" hidden>
      <label class="wa-search-box"><x-icono name="search"/><input id="wabBuscarMsg" type="search" placeholder="Buscar en esta conversación" aria-label="Buscar en esta conversación" autocomplete="off"></label><small id="wabBuscarN" role="status"></small>
      <button type="button" class="wa-ib" id="wabBuscarSig" aria-label="Más antiguo"><x-icono name="chevron-up"/></button><button type="button" class="wa-ib" id="wabBuscarAnt" aria-label="Más reciente"><x-icono name="chevron-down"/></button><button type="button" class="wa-ib" id="wabBuscarCerrar" aria-label="Cerrar la búsqueda"><x-icono name="x"/></button>
    </div>
    <div class="wa-body-wrap">
      <div class="wa-messages" id="wabMensajes" role="log" aria-label="Mensajes" aria-live="polite">
        <button type="button" id="wabAnteriores" class="wa-cargar" hidden>Cargar mensajes anteriores</button>
        <div id="wabItems"></div>
      </div>
      <div class="wa-fecha-flotante" id="wabFechaFlotante" hidden></div>
      <button type="button" class="wa-bajar" id="wabBajar" aria-label="Ir al último mensaje" hidden><x-icono name="chevron-down"/><span id="wabBajarN" hidden></span></button>
      <section class="wa-preview" id="wabPreview" hidden aria-label="Vista previa del envío"></section>
    </div>
    <footer class="wa-composer" id="wabRedactar">
      <div class="wa-emojis" id="wabEmojis" hidden></div>
      <div class="wab-rapidas" id="wabRapidas" hidden role="listbox" aria-label="Respuestas rápidas"></div>
      <div class="wab-aviso-env" id="wabAviso" hidden></div>
      <div class="wa-bar" id="wabBarra" hidden></div>
      <div class="wab-programar-env" id="wabProgramar" hidden><x-icono name="calendar-clock"/><label>Enviar el <input type="datetime-local" id="wabCuando"></label><button type="button" class="wa-ib" id="wabProgramarQuitar" aria-label="No programar"><x-icono name="x"/></button></div>
      <form class="wa-row" id="wabForm" autocomplete="off">
        <div class="wa-menu-wrap"><button type="button" class="wa-ib" id="wabAdjuntar" title="Adjuntar" aria-label="Adjuntar" aria-haspopup="menu" aria-expanded="false"><x-icono name="plus"/></button>
          <div class="wa-attach" id="wabAdjMenu" role="menu" hidden>
            <button type="button" role="menuitem" data-pick="doc"><span class="wa-dot" style="--c:#7f66ff"><x-icono name="file-text"/></span>Documento</button>
            <button type="button" role="menuitem" data-pick="media"><span class="wa-dot" style="--c:#007bfc"><x-icono name="image"/></span>Fotos y videos</button>
            <button type="button" role="menuitem" data-pick="camara"><span class="wa-dot" style="--c:#ff2e74"><x-icono name="camera"/></span>Cámara</button>
            <button type="button" role="menuitem" data-pick="audio"><span class="wa-dot" style="--c:#fa6533"><x-icono name="headphones"/></span>Audio</button>
            <button type="button" role="menuitem" id="wabCvBtn" hidden><span class="wa-dot" style="--c:var(--brand)"><x-icono name="id-card"/></span>Currículum del cliente</button>
            <button type="button" role="menuitem" id="wabTarjetaBtn" hidden><span class="wa-dot" style="--c:#02a698"><x-icono name="contact"/></span>Tarjeta de presentación</button>
            <button type="button" role="menuitem" id="wabPlantillaBtn"><span class="wa-dot" style="--c:#1f9d55"><x-icono name="layout-template"/></span>Plantilla</button>
            <button type="button" role="menuitem" id="wabRapidasBtn"><span class="wa-dot" style="--c:#d08a10"><x-icono name="zap"/></span>Respuesta rápida</button>
            <button type="button" role="menuitem" id="wabRelojBtn"><span class="wa-dot" style="--c:#5f6b7a"><x-icono name="calendar-clock"/></span>Programar el envío</button>
          </div></div>
        <div class="wa-input"><button type="button" class="wa-ib" id="wabEmojiBtn" title="Emojis" aria-label="Emojis"><x-icono name="smile"/></button><textarea id="wabTexto" rows="1" maxlength="4096" placeholder="Escribe un mensaje" aria-label="Escribe un mensaje" disabled></textarea></div>
        <button type="button" class="wa-ib wa-mic" id="wabVoz" title="Grabar nota de voz" aria-label="Grabar nota de voz"><x-icono name="mic"/></button>
        <button type="submit" class="wa-send" id="wabEnviar" aria-label="Enviar" hidden><x-icono name="send-horizontal"/></button>
      </form>
      <div class="wa-rec" id="wabGrabando" hidden>
        <button type="button" class="wa-ib" id="wabGrabCancelar" title="Eliminar" aria-label="Eliminar grabación"><x-icono name="trash-2"/></button>
        <span class="wa-rec-dot" id="wabGrabPunto"></span><strong id="wabGrabTiempo">0:00</strong>
        <canvas id="wabOnda" width="320" height="32" aria-hidden="true"></canvas>
        <button type="button" class="wa-ib" id="wabGrabPausa" aria-label="Pausar"></button>
        <button type="button" class="wa-send" id="wabGrabEnviar" title="Enviar" aria-label="Enviar nota de voz"><x-icono name="send-horizontal"/></button>
      </div>
      <p class="wa-status" id="wabEstado" role="status" hidden></p>
    </footer>
  </section>
</main>

{{-- Datos del contacto (CRM) --}}
<aside class="wa-info" id="wabPanel" hidden aria-label="Datos del contacto">
  <header class="wa-info-head"><button type="button" class="wa-ib" id="wabPanelCerrar" aria-label="Cerrar"><x-icono name="x"/></button><h2>Datos del contacto</h2></header>
  <div class="wab-info-cuerpo" id="wabPanelCuerpo"></div>
</aside>
</div>

<input type="file" id="wabArchivo" hidden multiple>
<input type="file" id="wabCamara" accept="image/*,video/*" capture="environment" hidden>
<div class="wa-toast" id="wabToast" role="status" hidden></div>
<div class="wab-dialogos">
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
<script src="{{ $v('js/chat-emojis.js') }}" defer></script>
<script src="{{ $v('js/whatsapp.js') }}" defer></script>
</body></html>
