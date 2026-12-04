<x-telegram-cv-shell titulo="Enviar tarjeta por Telegram" tab="nuevo">
    <header class="flex flex-wrap items-start justify-between gap-3 mb-5">
        <div>
            <h2 class="font-semibold text-azul-950 flex items-center gap-2">Enviar tarjeta por Telegram</h2>
            <p class="text-sm text-gray-500">{{ $persona->nombreCompleto() }} · se enviará como PDF desde Telegram del sistema.</p>
        </div><x-ui.button :href="route('tarjetas.editar', $persona)" variant="secondary" icon="pencil">Editar tarjeta</x-ui.button>
    </header>
    @if (!$cuenta->lista())
        <p class="border border-amber-200 bg-amber-50 text-amber-800 rounded-lg p-4 text-sm mb-5">La administración debe conectar Telegram
            del sistema antes de enviar tarjetas.</p>
    @endif
    <div class="grid grid-cols-1 xl:grid-cols-2 gap-5 items-start"><x-form-panel>
            <h3 class="font-semibold text-azul-950 flex items-center gap-2 mb-4">Destinatario</h3>
            <form method="POST" action="{{ route('admin.telegram-cv.enviar') }}"
                data-envio-directo="{{ route('admin.telegram-cv.destino') }}" class="space-y-5">@csrf<input type="hidden" name="tipo"
                    value="tarjeta"><input type="hidden" name="cliente_id" value="{{ $persona->id }}"><input type="hidden"
                    name="confirmar_contacto" value="1"><input type="hidden" name="contacto"
                    value="Tarjeta de {{ mb_substr($persona->nombreCompleto(), 0, 60) }}"><x-ui.field label="Número que recibirá la tarjeta"
                    for="tarjeta-telefono"
                    hint="Incluya + y código de país. El destinatario debe tener Telegram y permitir localizar su cuenta."><input
                        class="campo" id="tarjeta-telefono" name="telefono" type="tel" required pattern="\+[1-9][0-9]{7,14}"
                        placeholder="+50688887777" value="{{ old('telefono') }}"></x-ui.field><x-ui.field label="Mensaje"
                    for="tarjeta-mensaje">
                    <textarea class="campo" id="tarjeta-mensaje" name="mensaje" @readonly(!auth()->user()->esAdmin()) required maxlength="1024" rows="4">{{ old('mensaje', 'Saludos cordiales. Le compartimos la tarjeta de presentación de ' . mb_substr($persona->nombreCompleto(), 0, 200) . '.') }}</textarea>
                </x-ui.field>
                <p class="text-sm text-gray-500 my-4">
                    @unless (auth()->user()->esAdmin())
                        El sistema redacta el saludo que acompaña la tarjeta.
                    @endunless Se comprobará el número de destino y se solicitará su confirmación antes de enviar.
                </p><x-ui.button type="submit" icon="file-search" :disabled="!$cuenta->lista()">Enviar tarjeta</x-ui.button>
            </form>
        </x-form-panel><x-form-panel>
            <h3 class="font-semibold text-azul-950 flex items-center gap-2 mb-4">Tarjeta guardada</h3><iframe srcdoc="{{ $tarjetaHtml }}"
                sandbox="allow-scripts" title="Vista previa de su tarjeta"
                style="width:100%;height:330px;border:1px solid #dce4ee;border-radius:8px"></iframe>
            <p class="text-sm text-gray-500 mt-4">El PDF temporal se retira al finalizar el envío. El historial conservará el registro y el
                diseño para generar nuevamente la tarjeta con sus datos actuales.</p>
        </x-form-panel></div>
</x-telegram-cv-shell>
