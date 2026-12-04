<section class="panel mt-5" id="tt-visor-flv" data-crear="{{ route('admin.tiktok.flv.crear') }}">
    <h3 class="font-semibold text-azul-950 flex items-center gap-2"><x-icono name="video" class="size-5" />Visor de enlace FLV</h3>
    <p class="text-sm text-gray-500 mt-3">Pegue un enlace FLV vigente de TikTok CDN o prepare una fuente detectada en el diagnóstico. El
        video de este visor no confirma la identidad ni la participación del perfil monitoreado; el chat se captura por separado.</p>
    <form id="tt-flv-form" method="POST" action="{{ route('admin.tiktok.flv.crear') }}" class="mt-4 space-y-4" autocomplete="off">
        @csrf<x-ui.field label="Enlace de transmisión FLV" for="tt-flv-url"><input id="tt-flv-url" class="campo" type="url"
                name="video_url" required maxlength="2048" spellcheck="false" autocomplete="off"
                placeholder="https://pull-flv-…tiktokcdn.com/…flv?…"></x-ui.field>
        <div class="flex flex-wrap gap-3"><x-ui.button type="submit" icon="play" id="tt-flv-preparar">Preparar video
                compatible</x-ui.button><x-ui.button variant="secondary" icon="square" id="tt-flv-detener" disabled>Detener
                visor</x-ui.button></div>
    </form>
    <p id="tt-flv-estado" class="text-sm text-gray-600 mt-4" role="status">Sin una fuente seleccionada.</p>
    <video id="tt-flv-video" controls muted playsinline class="w-full mt-4 rounded-lg bg-black" style="max-height:520px" hidden></video>
    <details class="mt-4">
        <summary class="text-sm font-semibold cursor-pointer">Datos del adaptador</summary>
        <pre id="tt-flv-datos" class="text-xs mt-3 p-3 bg-gray-100 dark:bg-gray-900 rounded-lg" style="white-space:pre-wrap;overflow-wrap:anywhere">El visor usa Python y FFmpeg en el servicio micv-tiktok. Produce HLS H.264/AAC con segmentos rotativos, sin archivar el LIVE completo.</pre>
    </details>
</section>
