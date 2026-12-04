<x-layout :titulo="'Registro #' . $comentario->id" activo="tiktok">
    <div class="gestion tt-app au-app">
        <header class="page-heading tt-page-heading">
            <div>
                <p class="tt-eyebrow">Administración / TikTok / {{ '@' . $cuenta->usuario }}</p>
                <h2 class="page-title">Detalle del registro #{{ $comentario->id }}</h2>
                <p class="tt-subtitle">Texto capturado, procedencia y comprobación del registro almacenado.</p>
            </div><x-ui.button :href="route('admin.tiktok.auditoria', $cuenta)" variant="secondary" icon="arrow-left">Auditoría</x-ui.button>
        </header>
        <div class="au-shell au-shell-toolbar">@include('admin.tiktok.menu')<main class="au-content">
                <section class="gestion-surface au-record">
                    <header class="au-record-head">
                        <div class="au-avatar au-avatar-large">
                            @if ($fila['foto'])
                            <img src="{{ $fila['foto'] }}" alt="Foto pública conservada">@else<x-icono name="user" class="size-7" />
                            @endif
                        </div>
                        <div>
                            <h3>{{ $comentario->nombre ?: 'Nombre no entregado' }}</h3>
                            <p>{{ '@' . $comentario->autor }}</p><small>ID público {{ $comentario->autor_id ?: 'no entregado' }}</small>
                        </div><span class="au-tag">{{ $comentario->origen === 'live_publico' ? 'LIVE público' : 'Importación autorizada' }}</span>
                    </header>
                    <div class="au-record-message">{{ $comentario->texto }}</div>
                    <div class="au-record-time"><x-icono name="clock" class="size-4" />{{ $fila['fecha'] }} ·
                        {{ \App\Services\TikTokConsulta::zona() }}</div>
                </section>
                <div class="au-two">
                    <section class="gestion-surface au-block">
                        <h3><x-icono name="radio" class="size-5" />Procedencia</h3>
                        <dl class="gestion-description">
                            <div>
                                <dt>Perfil monitoreado</dt>
                                <dd>{{ '@' . $cuenta->usuario }}</dd>
                            </div>
                            <div>
                                <dt>Chat de origen</dt>
                                <dd>{{ $fila['usuario_sala'] ? '@' . $fila['usuario_sala'] : 'No entregado' }}</dd>
                            </div>
                            <div>
                                <dt>ID de sala TikTok</dt>
                                <dd>{{ $comentario->live?->sala ?: 'No corresponde a LIVE' }}</dd>
                            </div>
                            <div>
                                <dt>LIVE local</dt>
                                <dd>{{ $comentario->live_id ? '#' . $comentario->live_id : 'No corresponde' }}</dd>
                            </div>
                            <div>
                                <dt>ID del mensaje</dt>
                                <dd>{{ $fila['id_evento'] ?: 'No registrado' }}</dd>
                            </div>
                            <div>
                                <dt>Recepción UTC</dt>
                                <dd>{{ $fila['utc'] }}</dd>
                            </div>
                            <div>
                                <dt>Hora del evento UTC</dt>
                                <dd>{{ \App\Services\TikTokIntegridad::utc($comentario->ocurrido_ms) }}</dd>
                            </div>
                            <div>
                                <dt>Origen de la hora</dt>
                                <dd>{{ $comentario->datos_publicos['fecha_evento_origen'] ?? 'No declarado' }}</dd>
                            </div>
                        </dl>
                    </section>
                    <section class="gestion-surface au-block">
                        <h3><x-icono name="shield-check" class="size-5" />Integridad del registro</h3>
                        <p class="au-check au-check-{{ $integridad }}">
                            {{ ['coincide' => 'Coincide con su hash de captura', 'difiere' => 'El registro no coincide con su hash original', 'sin_sello' => 'Sin hash original de captura'][$integridad] }}
                        </p><label class="label-campo">SHA-256 conservado</label>
                        <p class="au-hash">{{ $comentario->hash_registro ?: 'No registrado al capturar' }}</p><label
                            class="label-campo">SHA-256 calculado al consultar</label>
                        <p class="au-hash">{{ $actual }}</p>
                        <p class="tt-note">La coincidencia detecta cambios respecto al registro conservado. No certifica la identidad del
                            autor ni la autenticidad de TikTok.</p>
                    </section>
                </div>
                <section class="gestion-surface au-block">
                    <h3><x-icono name="image" class="size-5" />Foto y datos disponibles</h3>
                    <dl class="gestion-description">
                        <div>
                            <dt>Foto</dt>
                            <dd>{{ ['listo' => 'Conservada', 'pendiente' => 'Pendiente', 'procesando' => 'En proceso', 'error' => 'No disponible', 'no_recibida' => 'No recibida'][$fila['foto_estado']] ?? $fila['foto_estado'] }}
                            </dd>
                        </div>
                        <div>
                            <dt>SHA-256 de imagen</dt>
                            <dd class="au-hash">{{ $comentario->avatar?->sha256 ?: 'No disponible' }}</dd>
                        </div>
                        <div>
                            <dt>Biografía entregada</dt>
                            <dd>{{ $fila['bio'] ?: 'No entregada' }}</dd>
                        </div>
                        <div>
                            <dt>Idioma del mensaje</dt>
                            <dd>{{ $fila['idioma'] ?: 'No entregado' }}</dd>
                        </div>
                        <div>
                            <dt>Adaptador</dt>
                            <dd>{{ $comentario->datos_publicos['adaptador'] ?? 'No declarado' }} ·
                                {{ $comentario->datos_publicos['fuente'] ?? 'No declarado' }}</dd>
                        </div>
                    </dl>
                    @if ($comentario->avatar?->estado === 'listo')
                        <x-ui.button :href="route('admin.tiktok.adjunto', [$comentario->avatar, 'descarga' => 1])" icon="file-down" variant="secondary">Descargar imagen conservada</x-ui.button>
                    @endif
                </section>
            </main>
        </div>
    </div>
</x-layout>
