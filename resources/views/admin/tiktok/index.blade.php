<x-layout titulo="TikTok · Lives y comentarios" activo="tiktok">
    <div class="gestion tt-app">
        <header class="page-heading tt-page-heading">
            <div>
                <p class="tt-eyebrow">Administración / Monitoreo</p>
                <p class="tt-subtitle">Cuentas públicas, archivo de actividad e informes por LIVE.</p>
            </div>
        </header>@include('admin.tiktok.menu')
        <div class="tt-index-health">@include('admin.tiktok.salud')</div>
        <div class="space-y-5">
            @if ($nuevo ?? false)
                <section class="panel">
                    <h3 class="tt-heading">Registrar cuenta</h3>
                    <form method="POST" action="{{ route('admin.tiktok.guardar') }}" class="space-y-4"
                        data-jz-confirmar="¿Registrar esta cuenta de TikTok?" data-jz-boton="Sí, registrar">@csrf<x-ui.field
                            label="Usuario de TikTok" for="tt-usuario"
                            hint="Solo el @usuario que desea monitorear. La sala pública se busca automáticamente."><input id="tt-usuario"
                                class="campo" name="usuario" value="{{ old('usuario') }}" required maxlength="25" placeholder="@usuario"
                                autocapitalize="none" spellcheck="false"></x-ui.field><x-ui.field label="Nombre de referencia"
                            for="tt-nombre"><input id="tt-nombre" name="nombre" class="campo" value="{{ old('nombre') }}" maxlength="150"
                                placeholder="Opcional"></x-ui.field><x-ui.field label="Notas internas" for="tt-notas">
                            <textarea id="tt-notas" class="campo" name="notas" rows="3" maxlength="1000" placeholder="Contexto para este monitoreo">{{ old('notas') }}</textarea>
                        </x-ui.field><x-ui.button type="submit" icon="plus">Registrar cuenta</x-ui.button></form>
                    <div class="tt-capture-note"><x-icono name="shield-check" class="size-4" />
                        <p>Las cuentas nuevas quedan pausadas hasta que active su captura. El monitoreo activo continúa al cerrar sesión.
                        </p>
                    </div>
                </section>
            @else<section class="panel">
                    <div class="tt-section-heading">
                        <h3>Cuentas registradas <span class="gestion-count">{{ $cuentas->total() }}</span></h3>
                    </div>
                    <div class="gestion-table-scroll">
                        <table class="gestion-table">
                            <thead>
                                <tr>
                                    <th>Cuenta</th>
                                    <th>Captura</th>
                                    <th>Archivo</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($cuentas as $c)
                                    <tr>
                                        <td><strong>{{ '@' . $c->usuario }}</strong><small>{{ $c->perfil_publico['nombre'] ?? $c->nombre }}</small>
                                        </td>
                                        <td><span class="tt-status"
                                                data-estado="{{ $c->monitorear && !$salud['activo'] ? 'inactivo' : $c->estado }}">{{ $c->monitorear && !$salud['activo'] ? 'Sin señal del capturador' : $c->etiquetaEstado() }}</span>
                                        </td>
                                        <td>{{ $c->lives_count }} lives<small>{{ number_format($c->comentarios_count) }}
                                                comentarios</small></td>
                                        <td><a class="gestion-link" href="{{ route('admin.tiktok.auditoria', $c) }}"><x-icono name="search"
                                                    class="size-4" />Auditar</a><br><a class="gestion-link"
                                                href="{{ route('admin.tiktok.cuenta', $c) }}">Abrir captura <x-icono name="arrow-up-right"
                                                    class="size-4" /></a></td>
                                </tr>@empty<tr>
                                        <td colspan="4">
                                            <div class="tt-empty tt-empty-small"><x-icono name="radio" class="size-8" /><strong>Su archivo
                                                    comienza aquí</strong>
                                                <p>Registre una cuenta pública y active el monitoreo para guardar los mensajes que TikTok
                                                    entregue.</p>
                                            </div>
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    @if ($cuentas->hasPages())
                        <div class="gestion-pagination">{{ $cuentas->links() }}</div>
                    @endif
                </section>
            @endif
        </div>
        <p class="tt-note">El capturador utiliza TikTokLive, una integración no oficial. Las restricciones y la disponibilidad del servicio
            dependen de TikTok. Los informes documentan lo recibido; no certifican identidad ni exhaustividad.</p>
    </div>
</x-layout>
