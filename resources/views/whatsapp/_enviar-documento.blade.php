{{-- Enviar la tarjeta (o el CV) de un cliente por WhatsApp al número registrado, sin preguntar nada.
     Botones: <button data-wa-enviar="cv|tarjeta" data-cliente="ID" data-telefono="8888 7777">…</button> --}}
<script>window.WA_DOCS = {!! json_encode(['url' => url('whatsapp/clientes')], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES) !!};</script>
<script src="{{ asset('js/whatsapp-docs.js') }}?v={{ filemtime(public_path('js/whatsapp-docs.js')) }}" defer></script>
