<x-telegram-cv-shell titulo="Chats de Telegram" tab="chat">
<div class="wab-pagina">
    @unless($conectada)
        <div class="mb-5 rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800">
            Telegram del sistema no está conectado. <a class="font-semibold underline" href="{{ route('admin.telegram-cv.cuenta') }}">Conectar cuenta</a>
        </div>
    @else
    <script>window.TGC = {!! json_encode(['lista' => route('admin.telegram-cv.chat.lista'), 'base' => url('telegram-cv/chat'), 'cuenta' => $cuenta->telefono], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES) !!};</script>
    <div class="wab tg" id="tgc" data-vista="lista">
        <aside class="wab-lado">
            <div class="wab-lado-top">
                <div class="wab-buscar"><x-icono name="search" class="size-4"/><input id="tgcBuscar" type="search" placeholder="Buscar chat" aria-label="Buscar chat"></div>
                <button type="button" id="tgcRefrescar" class="wab-icono-btn" title="Actualizar" aria-label="Actualizar la lista"><x-icono name="refresh-cw" class="size-5"/></button>
            </div>
            <ul id="tgcLista" class="wab-lista" aria-label="Chats de Telegram"><li class="p-6 text-center text-sm text-gray-500">Cargando chats…</li></ul>
            <p class="border-t border-gray-100 px-4 py-2 text-[11px] text-gray-400">Chats privados de {{ $cuenta->telefono }}. Se actualizan solos cada pocos segundos.</p>
        </aside>

        <section class="wab-chat" aria-label="Conversación">
            <div class="wab-vacio" id="tgcVacio">
                <x-icono name="send" class="size-14 text-sky-300"/>
                <p class="mt-3 font-semibold text-gray-600">Elija un chat de Telegram</p>
                <p class="mt-1 max-w-sm text-center text-sm text-gray-500">Responda desde aquí con la cuenta de Telegram del sistema. Fotos, audios y documentos se indican en el chat; ábralos en Telegram.</p>
            </div>
            <header class="wab-cab" id="tgcCab" hidden>
                <button type="button" class="wab-icono-btn wab-solo-movil" id="tgcAtras" aria-label="Volver a la lista"><x-icono name="arrow-left" class="size-5"/></button>
                <span class="wab-avatar" id="tgcAvatar"></span>
                <span class="min-w-0 flex-1"><span class="wab-cab-nombre block" id="tgcNombre"></span><span class="wab-cab-sub block" id="tgcSub"></span></span>
                <a id="tgcAbrir" class="wab-icono-btn" target="_blank" rel="noopener" title="Abrir en Telegram" aria-label="Abrir en Telegram" hidden><x-icono name="external-link" class="size-5"/></a>
            </header>
            <div class="wab-mensajes" id="tgcMensajes" hidden aria-live="polite"></div>
            <footer class="wab-redactar" id="tgcRedactar" hidden>
                <div class="wab-aviso" id="tgcAviso" hidden></div>
                <div class="wab-fila">
                    <textarea id="tgcTexto" rows="1" maxlength="4096" placeholder="Escriba un mensaje" aria-label="Mensaje"></textarea>
                    <button type="button" class="wab-enviar" id="tgcEnviar" aria-label="Enviar"><x-icono name="send-horizontal" class="size-5"/></button>
                </div>
            </footer>
        </section>
    </div>
    @push('scripts')<script src="{{ asset('js/telegram-chat.js') }}?v={{ filemtime(public_path('js/telegram-chat.js')) }}" defer></script>@endpush
    @endunless
</div>
</x-telegram-cv-shell>
