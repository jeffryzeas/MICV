<article class="tt-message" data-id="{{ $m['id'] }}" data-ms="{{ $m['ms'] }}">
    <div class="tt-message-photo">
        @if ($m['foto'])
            <img src="{{ $m['foto'] }}" alt="Foto pública observada" loading="lazy">
        @endif
        <x-icono name="user" class="size-5" />
    </div>
    <div class="tt-message-main">
        <header>
            <div><strong>{{ $m['nombre'] ?: 'Nombre no entregado' }}</strong>
                @if ($m['perfil_url'])
                    <a href="{{ $m['perfil_url'] }}" target="_blank"
                    rel="noopener noreferrer">{{ '@' . $m['autor'] }}</a>@else<span>{{ $m['autor'] }}</span>
                @endif
            </div><time>{{ $m['fecha'] }}</time>
        </header>
        <p class="tt-message-text">{{ $m['texto'] }}</p>
        <footer><span
                class="tt-source">{{ !empty($m['usuario_sala']) ? 'Chat @' . $m['usuario_sala'] : ($m['origen'] === 'live_publico' ? 'LIVE público' : 'Importación') }}</span><span
                data-tt-photo-state>{{ ['listo' => 'Foto conservada', 'pendiente' => 'Foto pendiente', 'procesando' => 'Guardando foto', 'error' => 'Foto no disponible', 'no_recibida' => 'Sin foto recibida'][$m['foto_estado']] ?? 'Sin foto disponible' }}</span>
            <details>
                <summary>Datos de captura</summary>
                <dl>
                    <dt>ID público</dt>
                    <dd>{{ $m['autor_id'] ?: 'No entregado' }}</dd>
                    <dt>ID del mensaje</dt>
                    <dd>{{ $m['id_evento'] ?: 'No registrado' }}</dd>
                    <dt>Recepción UTC</dt>
                    <dd>{{ $m['utc'] }}</dd>
                    <dt>SHA-256 de captura</dt>
                    <dd class="tt-hash">{{ $m['hash'] ?: 'Sin hash original: captura anterior o importación.' }}</dd>
                </dl>
            </details>
        </footer>
    </div>
</article>
