<x-telegram-cv-shell titulo="Revisar envío de Telegram">
    @php($pendiente=in_array($e->estado,['borrador','en_cola','enviando'],true))
    <div class="flex flex-wrap items-center justify-between gap-3 mb-5">
        <p class="text-gray-500">Revise el destinatario, el mensaje y el documento antes de confirmar.</p>
        <x-ui.button :href="route('admin.telegram-cv.crear')" variant="secondary" icon="plus">Otro envío</x-ui.button>
    </div>
    <div class="grid grid-cols-1 xl:grid-cols-2 gap-5 items-start">
        <x-form-panel titulo="Contenido del envío" icono="file-search">
            <x-form-section titulo="Destinatario" icono="contact-round">
                <dl class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
                    @foreach(['Nombre en Telegram'=>$e->destinatario,'Número indicado'=>$e->telefono,'ID de Telegram'=>$e->destinatario_id,'Enviar desde'=>$e->remitente] as $label=>$valor)
                        <div><dt class="text-xs text-gray-500 mb-1">{{ $label }}</dt><dd class="font-semibold break-words">{{ $valor }}</dd></div>
                    @endforeach
                </dl>
                <p class="text-xs text-gray-500 mt-4">Compruebe que la cuenta encontrada pertenece al destinatario correcto.</p>
            </x-form-section>
            <x-form-section titulo="Texto del mensaje" icono="message-square" separador>
                <div class="rounded-lg border border-gray-200 bg-gray-50 p-4 whitespace-pre-wrap break-words text-sm leading-relaxed">{{ $e->mensaje }}</div>
            </x-form-section>
            @if(in_array($e->tipo,['cv','tarjeta'],true))
                <x-form-section :titulo="$e->tipo==='tarjeta'?'Tarjeta de presentación adjunta':'CV adjunto'" icono="paperclip" separador>
                    <p class="font-semibold text-sm text-azul-950">{{ $e->candidato }}</p>
                    <p class="text-xs text-gray-500 mt-1 mb-3 break-words">{{ $e->cv_nombre }} · {{ number_format($e->cv_bytes/1024,1) }} KB</p>
                    <p class="text-sm text-gray-500 mb-4">{{ $pendiente?'PDF temporal: se retira al terminar el envío.':'El PDF se genera de nuevo con los datos actuales y el diseño de este registro.' }}</p>
                    <x-ui.button :href="route('admin.telegram-cv.pdf',$e)" variant="secondary" icon="download">{{ $pendiente?'Descargar y revisar PDF':($e->tipo==='tarjeta'?'Generar tarjeta actual':'Generar CV con datos actuales') }}</x-ui.button>
                    <details class="mt-4"><summary class="text-xs text-gray-500 cursor-pointer">Datos del registro</summary><p class="text-xs text-gray-500 font-mono break-all mt-2">Envío: {{ $e->id }}</p><p class="text-xs text-gray-500 font-mono break-all mt-2">SHA-256 del PDF preparado: {{ $e->cv_sha256 }}</p></details>
                </x-form-section>
            @endif
        </x-form-panel>
        <x-form-panel titulo="Estado del envío" icono="send" id="tgcv-delivery" :data-estado="$e->estado" :data-url="route('admin.telegram-cv.estado',$e)">
            <p><span class="post-status" id="tgcv-status" data-estado="{{ $e->estado }}">{{ \App\Models\TelegramCvEnvio::ESTADOS[$e->estado]??$e->estado }}</span></p>
            <p class="text-sm text-gray-500 mt-4" id="tgcv-detail">{{ $e->detalle?:['borrador'=>'Todavía no se ha enviado. Revise el destinatario y el contenido.','en_cola'=>'Esperando al trabajador de Telegram. Puede salir y volver a esta página.','enviando'=>'Enviando desde Telegram del sistema.'][$e->estado]??'' }}</p>
            <p class="text-xs text-gray-500 mt-3" id="tgcv-date">{{ $e->enviado_en?->timezone('America/Costa_Rica')->format('d/m/Y h:i:s A') }}</p>
            @if($e->estado==='borrador')
                <div class="border-t border-gray-200 mt-5 pt-5 space-y-3">
                    <form method="POST" action="{{ route('admin.telegram-cv.confirmar',$e) }}" data-jz-confirmar="¿Enviar este {{ $e->tipo==='tarjeta'?'tarjeta y mensaje':($e->tipo==='cv'?'CV y mensaje':'mensaje') }} por Telegram?" data-jz-detalle="Destino: {{ $e->destinatario }} · {{ $e->telefono }} · ID {{ $e->destinatario_id }}. Saldrá desde {{ $e->remitente }}." data-jz-boton="Sí, enviar por Telegram">
                        @csrf<input type="hidden" name="confirmar" value="1"><x-ui.button type="submit" icon="send">Confirmar y enviar</x-ui.button>
                    </form>
                    <form method="POST" action="{{ route('admin.telegram-cv.eliminar',$e) }}" data-jz-confirmar="¿Descartar este borrador?" data-jz-boton="Sí, descartar">
                        @csrf @method('DELETE')<x-ui.button type="submit" variant="secondary" icon="trash-2">Descartar borrador</x-ui.button>
                    </form>
                </div>
            @endif
            <p class="text-xs text-gray-500 border-t border-gray-200 mt-5 pt-4">La confirmación de Telegram acredita que el servicio aceptó el envío, no su lectura. Si el resultado es incierto, revise la conversación antes de preparar otro envío.</p>
        </x-form-panel>
    </div>
</x-telegram-cv-shell>
