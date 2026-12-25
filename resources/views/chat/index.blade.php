@php
$yo=auth()->user();$cfg=\App\Models\Configuracion::actualSegura();$cy=$yo->esCyber()?$yo->cyber:null;
$color=$cy?->color_primario??$cfg?->color_primario??'#0B3C74';if(!preg_match('/^#[0-9a-f]{6}$/i',$color))$color='#0B3C74';
$logo=$cy?->logoUrl()??(($cfg&&\App\Support\Archivos::existe($cfg->logo))?route('marca.logo'):null);
$marca=$cy?->nombre??$cfg?->nombre_negocio??'Mi CV';$me=\App\Http\Controllers\ChatPerfilController::datos($yo);
$panel=$yo->esCliente()?route('mi-cv.panel'):route('dashboard');
$chatBoot=[
  'plataforma'=>$cfg?->nombre_negocio?:'Mi CV','me'=>$me,'perfil'=>route('perfil.edit'),
  'datos'=>$yo->esCliente()?route('mi-cv.editar'):route('perfil.edit'),
  'admin'=>$yo->esAdmin(),'driver'=>$conDriver?url('driver'):null,'trozo'=>\App\Services\ChatAdjunto::trozo(),
  'escaner'=>$yo->tienePermiso('documentos')?route('documentos.index'):null,
];
$iconos=['arrow-left','search','ellipsis-vertical','message-square-plus','x','plus','smile','mic','send-horizontal','trash-2','pause','play','file-text','file','image','camera','headphones','hard-drive','download','reply','forward','copy','pencil','chevron-down','chevron-left','chevron-right','chevron-up','timer','lock','info','user-round','moon','sun','log-out','layout-dashboard','bell','check','check-check','clock','ban','folder','video','music','circle-check','badge-check','shield-check','messages-square','loader-circle','scan-line','circle-alert','external-link','sheet','presentation','file-archive','arrow-down','square','circle-play','volume-2','maximize','corner-up-left','star','settings','eye'];
@endphp
<!doctype html><html lang="es" style="--brand:{{ $color }}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover,interactive-widget=resizes-content"><meta name="csrf-token" content="{{ csrf_token() }}"><meta name="theme-color" content="{{ $color }}"><title>SMS JZ · {{ $marca }}</title><link rel="icon" href="{{ asset('favicon.svg') }}"><link rel="stylesheet" href="{{ asset('css/chat-jz.css') }}?v={{ filemtime(public_path('css/chat-jz.css')) }}"><script>try{const p=localStorage.getItem('jz-tema');document.documentElement.dataset.theme=(p?p==='oscuro':matchMedia('(prefers-color-scheme: dark)').matches)?'dark':'light'}catch(e){document.documentElement.dataset.theme='light'}</script></head>
<body class="wa-body">
<script type="application/json" id="jzc-boot">@json($chatBoot)</script>
<div class="wa" id="jz-chat" data-base="{{ url('mensajes') }}" data-view="list">

{{-- Barra lateral angosta (como WhatsApp Web) --}}
<nav class="wa-rail" aria-label="Navegación">
  <div class="wa-rail-top">
    <button type="button" class="wa-rail-btn activo" id="jzc-rail-chats" title="Chats" aria-label="Chats"><x-icono name="messages-square"/><span class="wa-rail-badge" id="jzc-rail-total" hidden></span></button>
    @if($conDriver)<a class="wa-rail-btn" href="{{ url('driver') }}" title="Driver" aria-label="Driver"><x-icono name="hard-drive"/></a>@endif
    <a class="wa-rail-btn" href="{{ $panel }}" title="Panel de Mi CV" aria-label="Panel de Mi CV"><x-icono name="layout-dashboard"/></a>
  </div>
  <div class="wa-rail-bottom">
    <button type="button" class="wa-rail-btn" id="jzc-rail-tema" title="Cambiar tema" aria-label="Cambiar tema"><x-icono name="moon"/></button>
    <button type="button" class="wa-rail-btn wa-rail-me" id="jzc-me" title="Perfil" aria-label="Perfil"></button>
  </div>
</nav>

{{-- Lista de chats --}}
<aside class="wa-side">
  <nav class="wa-migas" aria-label="Ruta de navegación"><a href="{{ $panel }}"><x-icono name="house"/>Inicio</a><x-icono name="chevron-right"/><span aria-current="page">Chats</span></nav>
  <header class="wa-side-head">
    <h1>Chats</h1>
    <div class="wa-head-actions">
      <button type="button" class="wa-ib" id="jzc-nuevo" title="Nuevo chat" aria-label="Nuevo chat"><x-icono name="message-square-plus"/></button>
      <div class="wa-menu-wrap"><button type="button" class="wa-ib" id="jzc-menu-btn" title="Menú" aria-label="Menú" aria-haspopup="menu"><x-icono name="ellipsis-vertical"/></button>
        <div class="wa-menu" id="jzc-menu" role="menu" hidden>
          <button type="button" role="menuitem" id="jzc-menu-perfil">Perfil</button>
          <button type="button" role="menuitem" id="jzc-tema">Tema oscuro</button>
          @if($yo->esAdmin())<a role="menuitem" href="{{ route('admin.chat.avisos') }}">Publicar aviso</a>@endif
          <a role="menuitem" href="{{ $panel }}">Volver a {{ $marca }}</a>
          <form method="POST" action="{{ route('logout') }}">@csrf<button role="menuitem" class="wa-peligro">Cerrar sesión</button></form>
        </div></div>
    </div>
  </header>
  <div class="wa-search"><label class="wa-search-box"><x-icono name="search"/><input id="jzc-buscar" type="search" placeholder="Buscar un chat o iniciar uno nuevo" aria-label="Buscar un chat o iniciar uno nuevo" autocomplete="off"><button type="button" class="wa-search-x" id="jzc-buscar-x" aria-label="Borrar búsqueda" hidden><x-icono name="x"/></button></label></div>
  <div class="wa-chips" role="tablist"><button type="button" class="wa-chip activo" id="jzc-todos" role="tab" aria-selected="true">Todos</button><button type="button" class="wa-chip" id="jzc-no-leidos" role="tab" aria-selected="false">No leídos</button></div>
  <div class="wa-list" id="jzc-lista" role="list"></div>
  <div class="wa-list" id="jzc-resultados" hidden></div>
  <section class="wa-drawer" id="jzc-sheet" hidden></section>
</aside>

{{-- Conversación --}}
<main class="wa-main">
  <div class="wa-intro" id="jzc-empty">
    <div class="wa-intro-art">@if($logo)<img src="{{ $logo }}" alt="">@else<x-icono name="messages-square"/>@endif</div>
    <h2>SMS JZ · {{ $marca }}</h2>
    <p>Envíe y reciba mensajes, notas de voz, fotos, videos y documentos.<br>Solo usted y la persona con quien conversa pueden verlos.</p>
    <span class="wa-intro-lock"><x-icono name="lock"/>Mensajes y archivos cifrados al guardarse</span>
  </div>

  <section class="wa-conv" id="jzc-conv" hidden>
    <header class="wa-conv-head">
      <button type="button" class="wa-ib wa-solo-movil" id="jzc-volver" aria-label="Volver a los chats"><x-icono name="arrow-left"/></button>
      <button type="button" class="wa-who" id="jzc-who" title="Info. del contacto"><span id="jzc-avatar"></span><span class="wa-who-txt"><strong id="jzc-nombre"></strong><small id="jzc-sub"></small></span></button>
      <div class="wa-head-actions">
        <button type="button" class="wa-ib" id="jzc-find" title="Buscar" aria-label="Buscar mensajes"><x-icono name="search"/></button>
        <div class="wa-menu-wrap"><button type="button" class="wa-ib" id="jzc-conv-menu-btn" title="Menú" aria-label="Menú del chat" aria-haspopup="menu"><x-icono name="ellipsis-vertical"/></button>
          <div class="wa-menu" id="jzc-conv-menu" role="menu" hidden>
            <button type="button" role="menuitem" id="jzc-m-info">Info. del contacto</button>
            <button type="button" role="menuitem" id="jzc-m-temporal">Mensajes temporales</button>
            <button type="button" role="menuitem" id="jzc-m-archivos">Archivos, enlaces y documentos</button>
            @if($yo->esAdmin())<label class="wa-menu-check" role="menuitemcheckbox"><input type="checkbox" id="jzc-sistema"> Enviar como aviso de Sistema JZ</label>@endif
            <button type="button" role="menuitem" id="jzc-m-cerrar">Cerrar chat</button>
          </div></div>
      </div>
    </header>
    <div class="wa-body-wrap">
      <div class="wa-messages" id="jzc-historial" role="log" aria-label="Mensajes" aria-live="polite">
        <div class="wa-cifrado"><x-icono name="lock"/><span>Los mensajes y archivos se guardan cifrados. Solo usted y esta persona pueden leerlos o escucharlos. Ni el administrador tiene acceso.</span></div>
        <button type="button" id="jzc-anteriores" class="wa-cargar" hidden>Cargar mensajes anteriores</button>
        <div id="jzc-items"></div>
      </div>
      <div class="wa-fecha-flotante" id="jzc-fecha-flotante" hidden></div>
      <button type="button" class="wa-bajar" id="jzc-scroll" aria-label="Ir al último mensaje" hidden><x-icono name="chevron-down"/><span id="jzc-scroll-n" hidden></span></button>
      <section class="wa-preview" id="jzc-preview" hidden aria-label="Vista previa del envío"></section>
    </div>
    <footer class="wa-composer" id="jzc-composer">
      <div class="wa-emojis" id="jzc-emojis" hidden></div>
      <div class="wa-bar" id="jzc-bar" hidden></div>
      <div class="wa-temporal-aviso" id="jzc-temporal-aviso" hidden></div>
      <form class="wa-row" id="jzc-form" autocomplete="off">
        <div class="wa-menu-wrap"><button type="button" class="wa-ib" id="jzc-attach" title="Adjuntar" aria-label="Adjuntar" aria-haspopup="menu"><x-icono name="plus"/></button>
          <div class="wa-attach" id="jzc-attach-menu" role="menu" hidden>
            <button type="button" role="menuitem" data-pick="doc"><span class="wa-dot" style="--c:#7f66ff"><x-icono name="file-text"/></span>Documento</button>
            <button type="button" role="menuitem" data-pick="media"><span class="wa-dot" style="--c:#007bfc"><x-icono name="image"/></span>Fotos y videos</button>
            <button type="button" role="menuitem" data-pick="camara"><span class="wa-dot" style="--c:#ff2e74"><x-icono name="camera"/></span>Cámara</button>
            <button type="button" role="menuitem" data-pick="audio"><span class="wa-dot" style="--c:#fa6533"><x-icono name="headphones"/></span>Audio</button>
            @if($conDriver)<button type="button" role="menuitem" data-pick="driver"><span class="wa-dot" style="--c:var(--brand)"><x-icono name="hard-drive"/></span>Driver</button>@endif
            @if($yo->tienePermiso('documentos'))<a role="menuitem" href="{{ route('documentos.index') }}" target="_blank" rel="noopener"><span class="wa-dot" style="--c:#02a698"><x-icono name="scan-line"/></span>Escanear documento</a>@endif
          </div></div>
        <div class="wa-input"><button type="button" class="wa-ib" id="jzc-emoji-btn" title="Emojis" aria-label="Emojis"><x-icono name="smile"/></button><textarea id="jzc-texto" rows="1" maxlength="6000" placeholder="Escribe un mensaje" aria-label="Escribe un mensaje" disabled></textarea></div>
        <button type="button" class="wa-ib wa-mic" id="jzc-record" title="Grabar nota de voz" aria-label="Grabar nota de voz"><x-icono name="mic"/></button>
        <button type="submit" class="wa-send" id="jzc-enviar" aria-label="Enviar" hidden><x-icono name="send-horizontal"/></button>
      </form>
      <div class="wa-rec" id="jzc-grabando" hidden>
        <button type="button" class="wa-ib" id="jzc-record-cancel" title="Eliminar" aria-label="Eliminar grabación"><x-icono name="trash-2"/></button>
        <span class="wa-rec-dot" id="jzc-rec-dot"></span><strong id="jzc-record-time">0:00</strong>
        <canvas id="jzc-wave" width="320" height="32" aria-hidden="true"></canvas>
        <audio id="jzc-rec-audio" hidden></audio>
        <button type="button" class="wa-ib" id="jzc-record-pause" title="Pausar" aria-label="Pausar grabación"><x-icono name="pause"/></button>
        <button type="button" class="wa-send" id="jzc-record-send" title="Enviar" aria-label="Enviar nota de voz"><x-icono name="send-horizontal"/></button>
      </div>
      <p class="wa-status" id="jzc-estado" role="status" hidden></p>
    </footer>
  </section>
</main>

<aside class="wa-info" id="jzc-info-panel" hidden></aside>
</div>

<input id="jzc-file" type="file" hidden multiple>
<input id="jzc-camera" type="file" accept="image/*,video/*" capture="environment" hidden>
<div class="wa-toast" id="jzc-toast" role="status" hidden></div>
<template id="jzc-icons">@foreach($iconos as $ic)<span data-icon="{{ $ic }}"><x-icono :name="$ic" /></span>@endforeach</template>
<script src="{{ asset('js/hls-video.js') }}?v={{ filemtime(public_path('js/hls-video.js')) }}" data-hls="{{ asset('vendor/hls.min.js') }}?v=1.7.4"></script>
<script src="{{ asset('js/chat-emojis.js') }}?v={{ filemtime(public_path('js/chat-emojis.js')) }}" defer></script>
<script src="{{ asset('js/chat-jz.js') }}?v={{ filemtime(public_path('js/chat-jz.js')) }}" defer></script>
</body></html>
