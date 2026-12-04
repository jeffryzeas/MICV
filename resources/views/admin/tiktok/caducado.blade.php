<x-layout titulo="Informe temporal caducado" activo="tiktok">
    <div class="gestion tt-app au-app">
        <header class="page-heading">
            <div>
                <p class="tt-eyebrow">Administración / TikTok / Archivos temporales</p>
            </div>
        </header>
        <section class="gestion-surface au-block" style="max-width:780px;margin:40px auto;padding:36px;">
            <h3><x-icono name="clock" class="size-6" />El plazo de descarga terminó</h3>
            <p>Los PDF y ZIP están disponibles durante cinco minutos después de generarse. Este enlace ya caducó.</p>
            <p class="tt-note" style="margin:16px 0 24px;">Los comentarios, perfiles observados y fotos originales se conservan. Puede
                consultar la información en pantalla o preparar un informe nuevo.</p>
            <div class="tt-actions"><x-ui.button :href="route('admin.tiktok.auditoria', $cuenta)" icon="search">Consultar Auditoría</x-ui.button><x-ui.button
                    :href="route('admin.tiktok.cuenta', $cuenta) . '#tt-informes'" icon="file-text" variant="secondary">Preparar otro informe</x-ui.button></div>
        </section>
    </div>
</x-layout>
