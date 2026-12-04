<section class="panel mt-5" id="tt-publicaciones">
    <h3 class="tt-heading"><x-icono name="clapperboard" />Publicaciones públicas</h3>
    <p class="tt-note">Registre la URL pública de un video. TikTok controla su reproducción y privacidad. Los comentarios de publicaciones se
        incorporan mediante una importación autorizada, no desde el capturador de lives.</p>
    <form method="POST" action="{{ route('admin.tiktok.publicacion', $cuenta) }}" class="tt-publication-form"
        data-jz-confirmar="¿Registrar esta publicación pública?">@csrf<x-ui.field label="URL del video" for="tt-video-url"><input
                id="tt-video-url" class="campo" type="url" name="url" required
                placeholder="https://www.tiktok.com/{{ '@' . $cuenta->usuario }}/video/1234567890123456789"></x-ui.field><x-ui.field
            label="Título de referencia" for="tt-video-titulo"><input id="tt-video-titulo" class="campo" name="titulo"
                maxlength="255"></x-ui.field><x-ui.button type="submit" icon="plus">Agregar publicación</x-ui.button></form>
    @foreach ($publicaciones as $p)
        <details class="tt-publication">
            <summary>{{ $p->titulo ?: 'Video ' . $p->video_id }}</summary><a class="gestion-link" href="{{ $p->url() }}" target="_blank"
                rel="noopener noreferrer">Abrir publicación en TikTok <x-icono name="external-link" class="size-4" /></a><iframe
                class="tt-video" loading="lazy" title="Video público de {{ '@' . $cuenta->usuario }}"
                src="https://www.tiktok.com/player/v1/{{ $p->video_id }}" allowfullscreen referrerpolicy="no-referrer"></iframe>
            <form method="POST" enctype="multipart/form-data" action="{{ route('admin.tiktok.importar', [$cuenta, $p]) }}" class="space-y-3"
                data-jz-confirmar="¿Importar los comentarios autorizados?">@csrf<x-ui.field label="Archivo JSON o CSV" :for="'importar-' . $p->id"
                    hint="Columnas: id, autor, nombre, texto, fecha. Máximo 5000 filas y 5 MB."><input class="campo"
                        id="importar-{{ $p->id }}" type="file" name="archivo" accept=".json,.csv" required></x-ui.field><label
                    class="tt-checkbox"><input type="checkbox" name="confirmo" value="1" required><span>Confirmo que tengo autorización
                        para importar estos datos y que no proceden de eludir restricciones de acceso.</span></label><x-ui.button
                    type="submit" variant="secondary" icon="file-up">Importar comentarios</x-ui.button></form>
        </details>
    @endforeach
</section>
