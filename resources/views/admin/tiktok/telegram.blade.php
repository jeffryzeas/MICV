<x-layout titulo="Telegram · Comentarios de LIVE" activo="tiktok">
    <div class="gestion tt-app au-app">
        <header class="page-heading tt-page-heading">
            <div>
                <p class="tt-eyebrow">Administración / TikTok / Notificaciones</p>
                <p class="tt-subtitle">Un mensaje de texto por comentario, con autor, origen, hora e ID de sala. Sin fotos.</p>
            </div><x-ui.button :href="route('admin.tiktok.index')" variant="secondary" icon="arrow-left">Cuentas</x-ui.button>
        </header>
        <div class="au-shell au-shell-toolbar">@include('admin.tiktok.menu')<main class="au-content">
                <div class="au-telegram-grid">
                    <section class="gestion-surface au-block">
                        <div class="au-settings-state">
                            <h3><x-icono name="send" class="size-5" />Bot y destinatario</h3><span class="tt-status"
                                data-estado="{{ $cfg->activo ? 'en_live' : 'inactivo' }}">{{ $cfg->activo ? 'Envíos activados' : 'Envíos pausados' }}</span>
                        </div>
                        <form method="POST" action="{{ route('admin.tiktok.telegram.guardar') }}" class="au-telegram-form">@csrf
                            <x-ui.field label="Token del bot" for="tg-token" error="telegram_token"
                                hint="Se obtiene de @BotFather. Deje vacío para conservar el token guardado."><input id="tg-token"
                                    class="campo" name="telegram_token" type="password" autocomplete="new-password" maxlength="125"
                                    placeholder="{{ filled($cfg->getRawOriginal('bot_token')) ? 'Token guardado de forma cifrada' : 'Token de @BotFather' }}"></x-ui.field>
                            <x-ui.field label="Chat privado autorizado" for="tg-chat" error="chat_id"
                                hint="Destino fijo del sistema: @jeffryzeasni. No se envía a otros usuarios ni a grupos."><input
                                    id="tg-chat" class="campo" name="chat_id" value="{{ \App\Models\TikTokTelegramConfig::DESTINO }}"
                                    maxlength="24" readonly required autocomplete="off"></x-ui.field>
                            <x-ui.field label="Perfiles que enviarán comentarios" for="tg-alcance"><select id="tg-alcance" class="campo"
                                    name="alcance">
                                    <option value="todas" @selected(old('alcance', $cfg->alcance) === 'todas')>Todos los perfiles monitoreados</option>
                                    <option value="seleccionadas" @selected(old('alcance', $cfg->alcance) === 'seleccionadas')>Solo los perfiles seleccionados abajo
                                    </option>
                                </select></x-ui.field>
                            <x-ui.field label="Selección de perfiles" for="tg-cuentas" error="cuentas"
                                hint="Se usa solo si elige perfiles seleccionados. Puede marcar varios."><select id="tg-cuentas"
                                    class="campo" name="cuentas[]" multiple size="5">
                                    @foreach ($cuentas as $c)
                                        <option value="{{ $c->id }}" @selected(in_array($c->id, array_map('intval', old('cuentas', $cfg->cuentas ?? [])), true))>{{ '@' . $c->usuario }}</option>
                                    @endforeach
                                </select>
                            </x-ui.field>
                            <x-ui.button type="submit" icon="save">Guardar configuración</x-ui.button>
                        </form>
                        <div class="gestion-related-links">
                            <form method="POST" action="{{ route('admin.tiktok.telegram.verificar') }}">@csrf<x-ui.button type="submit"
                                    variant="secondary" icon="shield-check">Comprobar bot y chat</x-ui.button></form>
                            <p class="tt-note">
                                {{ $cfg->verificada_en ? 'Bot y chat verificados' . ($cfg->bot_usuario ? ' · @' . $cfg->bot_usuario : '') : 'Pendiente de comprobar la conexión.' }}
                            </p>
                        </div>
                        <form method="POST" action="{{ route('admin.tiktok.telegram.activar') }}" class="gestion-notice"
                            data-jz-confirmar="{{ $cfg->activo ? '¿Pausar los envíos de Telegram?' : '¿Enviar los comentarios nuevos al chat configurado?' }}"
                            data-jz-detalle="Chat de destino: {{ \App\Models\TikTokTelegramConfig::DESTINO }} · @jeffryzeasni. Los comentarios anteriores no se envían automáticamente."
                            data-jz-boton="{{ $cfg->activo ? 'Sí, pausar' : 'Sí, activar Telegram' }}">@csrf<input type="hidden"
                                name="activo" value="{{ $cfg->activo ? 0 : 1 }}"><x-ui.button type="submit" :icon="$cfg->activo ? 'pause' : 'play'"
                                :disabled="!$cfg->activo && !$cfg->verificada_en">{{ $cfg->activo ? 'Pausar Telegram' : 'Activar comentarios nuevos' }}</x-ui.button></form>
                        @if ($cfg->ultimo_error)
                            <p class="gestion-notice gestion-notice-warning" role="status">{{ $cfg->ultimo_error }}</p>
                        @endif
                    </section>
                    <aside class="gestion-surface au-block">
                        <h3><x-icono name="info" class="size-5" />Preparar el bot</h3>
                        <ol class="au-help">
                            <li>Cree el bot con <strong>@BotFather</strong> y guarde aquí su token.</li>
                            <li>Abra el bot en Telegram y pulse <strong>Iniciar</strong>. Hágalo desde la cuenta @jeffryzeasni para que el
                                bot pueda escribirle.</li>
                            <li>Compruebe la conexión al chat privado autorizado. Su ID ya está fijado y no se puede cambiar.</li>
                            <li>Active los envíos para los comentarios nuevos.</li>
                        </ol>
                        <p class="tt-note">Los campos <strong>api_id</strong> y <strong>api_hash</strong> de Telegram Core no son el token
                            de un bot. Esta integración utiliza Telegram Bot API.</p>
                        <h3 style="margin-top:24px"><x-icono name="message-square" class="size-5" />Formato del mensaje</h3>
                        <pre class="au-sample">Comentario de LIVE
Nombre: Nombre público
Usuario: @participante
Perfil monitoreado: @perfil
Chat de origen: @sala
ID de sala / LIVE: 123456789...
Hora registrada: fecha y hora AM/PM

Comentario:
Texto recibido del participante</pre>
                        <p class="tt-note">Telegram limita la frecuencia por chat. Las entregas se encolan y respetan las esperas del
                            servicio. Los mensajes muy largos se recortan para mantener un solo envío; el texto original permanece en
                            Auditoría.</p>
                    </aside>
                </div>
                <section class="gestion-surface au-results">
                    <header class="gestion-list-toolbar">
                        <div>
                            <h3><x-icono name="history" class="size-5" />Control de entregas</h3>
                            <p>{{ number_format($resumen['pendiente'] ?? 0) }} pendientes · {{ number_format($resumen['enviado'] ?? 0) }}
                                enviados · {{ number_format($resumen['indeterminado'] ?? 0) }} sin confirmación</p>
                        </div>
                    </header>
                    <div class="gestion-table-scroll">
                        <table class="gestion-table">
                            <thead>
                                <tr>
                                    <th>Perfil / registro</th>
                                    <th>Estado</th>
                                    <th>Fecha</th>
                                    <th>Detalle</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($envios as $e)
                                    <tr>
                                        <td><strong>{{ '@' . ($e->cuenta?->usuario ?? 'Cuenta eliminada') }}</strong><small>Registro
                                                #{{ $e->comentario_id }}</small></td>
                                        <td><span class="tt-status"
                                                data-estado="{{ $e->estado === 'enviado' ? 'en_live' : ($e->estado === 'fallido' ? 'error' : $e->estado) }}">{{ ['pendiente' => 'En cola', 'enviando' => 'Enviando', 'enviado' => 'Enviado', 'fallido' => 'No enviado', 'cancelado' => 'Cancelado', 'indeterminado' => 'Sin confirmación'][$e->estado] ?? $e->estado }}</span>
                                        </td>
                                        <td>{{ $e->created_at->timezone(\App\Services\TikTokConsulta::zona())->format('d/m/Y h:i:s A') }}
                                        </td>
                                        <td>{{ $e->detalle ?: ($e->mensaje_id ? 'Mensaje Telegram #' . $e->mensaje_id : 'Esperando al trabajador de Telegram.') }}
                                        </td>
                                </tr>@empty<tr>
                                        <td colspan="4" class="gestion-empty">Las entregas aparecerán cuando active Telegram y se reciban
                                            comentarios nuevos.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    <div class="gestion-pagination">{{ $envios->links() }}</div>
                </section>
            </main>
        </div>
    </div>
</x-layout>
