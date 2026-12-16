{{-- Enviar el CV o la tarjeta de un cliente por WhatsApp desde cualquier pantalla.
     Botones: <button data-wa-enviar="cv|tarjeta" data-cliente="ID" data-nombre="Ana">…</button> --}}
@php
    $waDocs = [
        'url' => url('whatsapp/clientes'),
        'aviso' => (bool) \App\Models\WhatsApp\Plantilla::delSistema('aviso'),
        'plantillas' => route('whatsapp.plantillas'),
        'disenos' => collect(\App\Services\CvDatos::DISENOS)->map(fn ($d, $k) => is_array($d) ? ($d['nombre'] ?? $d[0] ?? $k) : $d),
    ];
@endphp
<dialog class="wab-dialogo" id="waDocDlg" aria-labelledby="waDocT">
    <form method="dialog" class="wab-dialogo-cuerpo">
        <header><h2 id="waDocT">Enviar por WhatsApp</h2><button value="cancelar" class="wab-icono-btn" aria-label="Cerrar"><x-icono name="x" class="size-5"/></button></header>
        <p class="text-sm text-gray-600" id="waDocPara"></p>
        <div class="grid gap-3 sm:grid-cols-2" id="waDocCv">
            <label class="grid gap-1 text-sm"><span class="font-semibold text-gray-700">Diseño</span><select id="waDocDiseno" class="campo"></select></label>
            <label class="grid gap-1 text-sm"><span class="font-semibold text-gray-700">Idioma</span><select id="waDocIdioma" class="campo"><option value="es">Español</option><option value="en">Inglés</option></select></label>
        </div>
        <label class="flex items-center gap-2 text-sm" id="waDocHojaL"><input type="checkbox" id="waDocHoja" class="accent-azul-800"> Mandar también la hoja para imprimir (10 tarjetas en PDF)</label>
        <div class="wab-info-envio ok text-sm">
            <p class="font-semibold">Cómo le llega:</p>
            <ul class="mt-1 list-disc space-y-0.5 pl-5">
                <li>Si el cliente le escribió en las últimas 24 h, el documento sale <b>directo</b>.</li>
                <li>Si no, le llega <b>«¿Desea recibirlo ahora?»</b> con los botones <b>Sí, enviármelo</b> / <b>No, gracias</b>. Al tocar Sí, el documento le llega solo.</li>
            </ul>
            <p class="mt-2 text-amber-800" id="waDocSinAviso" hidden>Falta la plantilla «Documento listo»: créela en <a href="{{ $waDocs['plantillas'] }}" class="font-semibold underline">Plantillas del sistema</a> para poder preguntar.</p>
        </div>
        <label class="grid gap-1 text-sm"><span class="font-semibold text-gray-700">Mensaje con el documento (opcional)</span><textarea id="waDocTexto" rows="2" maxlength="1024" class="campo"></textarea></label>
        <footer><button value="cancelar" class="btn btn-sec">Cancelar</button><button type="button" id="waDocEnviar" class="btn btn-pri"><x-icono name="send" class="size-4"/><span>Enviar</span></button></footer>
    </form>
</dialog>
<script>window.WA_DOCS = {!! json_encode($waDocs, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!};</script>
<script src="{{ asset('js/whatsapp-docs.js') }}?v={{ filemtime(public_path('js/whatsapp-docs.js')) }}" defer></script>
