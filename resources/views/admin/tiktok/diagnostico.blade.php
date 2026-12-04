<x-layout :titulo="'Diagnóstico · @' . $cuenta->usuario" activo="tiktok">
    <div class="gestion tt-app">
        <header class="page-heading">
            <div>
                <h2 class="page-title">Diagnóstico de conexión</h2>
                <p class="text-sm text-gray-500 mt-2">Consulta las respuestas que recibe este VPS y distingue servicio activo, sala detectada
                    y chat conectado.</p>
            </div>
        </header>
        @include('admin.tiktok.menu')
        <div class="grid gap-4 md:grid-cols-3 mb-5">
            <section class="panel">
                <p class="label-campo">Perfil principal</p><strong class="text-lg">{{ '@' . $cuenta->usuario }}</strong>
                <p class="text-sm text-gray-500 mt-2">Se comprueba aunque haya salas alternativas.</p>
            </section>
            <section class="panel">
                <p class="label-campo">Capturador</p><strong
                    class="text-lg">{{ $salud['activo'] ? 'Servicio activo' : 'Sin señal del servicio' }}</strong>
                <p class="text-sm text-gray-500 mt-2">{{ $cuenta->etiquetaEstado() }}. El servicio activo no confirma una conexión de chat.
                </p>
            </section>
            <section class="panel">
                <p class="label-campo">Fuentes configuradas</p><strong class="text-lg">{{ count($usuarios) }}</strong>
                <p class="text-sm text-gray-500 mt-2">{{ implode(' · ', array_map(fn($u) => '@' . $u, $usuarios)) }}</p>
            </section>
        </div>
        <section class="panel mb-5">
            <h3 class="font-semibold text-azul-950 mb-3">Estado de cada conexión</h3>
            <div class="overflow-x-auto">
                <table class="w-full text-sm text-left">
                    <thead>
                        <tr class="border-b">
                            <th class="p-3">Usuario</th>
                            <th class="p-3">Estado</th>
                            <th class="p-3">Último detalle</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($fuentes as $f)
                            <tr class="border-b">
                                <td class="p-3 font-semibold">{{ '@' . $f['usuario'] }}@if ($f['usuario'] === $cuenta->usuario)
                                        <span class="block text-xs text-gray-500">Principal</span>
                                    @endif
                                </td>
                                <td class="p-3">{{ $f['etiqueta'] }}</td>
                                <td class="p-3">{{ $f['detalle'] ?: 'Sin incidencia registrada.' }}</td>
                            </tr>@empty<tr>
                                    <td class="p-3">{{ '@' . $cuenta->usuario }}</td>
                                    <td class="p-3">{{ $cuenta->etiquetaEstado() }}</td>
                                    <td class="p-3">{{ $cuenta->detalle ?: 'Búsqueda automática del perfil principal.' }}</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
            <section class="panel" id="tt-diagnostico" data-url="{{ route('admin.tiktok.diagnostico.ejecutar', $cuenta) }}">
                <h3 class="font-semibold text-azul-950 mb-3">Comprobar respuestas públicas desde el VPS</h3>
                <p class="text-sm text-gray-500 mb-4">Realiza hasta cuatro consultas HTTPS. No pausa la captura, modifica la base ni abre otro
                    chat. Las claves y cookies se ocultan; las respuestas largas se recortan.</p>
                <form id="tt-diag-form" method="POST" action="{{ route('admin.tiktok.diagnostico.ejecutar', $cuenta) }}"
                    class="flex flex-wrap gap-4 items-end">@csrf<div class="w-full sm:w-72"><x-ui.field label="Usuario a comprobar"
                            for="tt-diag-usuario"><select class="campo" name="usuario" id="tt-diag-usuario">
                                @foreach ($usuarios as $u)
                                    <option value="{{ $u }}">
                                        {{ '@' . $u }}{{ $u === $cuenta->usuario ? ' · perfil principal' : '' }}</option>
                                @endforeach
                            </select></x-ui.field></div><x-ui.button type="submit" icon="activity" id="tt-diag-iniciar">Ejecutar comprobación</x-ui.button><x-ui.button variant="secondary" icon="download" id="tt-diag-descargar" disabled>Descargar
                        diagnóstico JSON</x-ui.button></form>
                <p class="text-sm text-gray-600 mt-4" id="tt-diag-estado" role="status">Listo para comprobar. El diagnóstico se conserva solo
                    en esta pestaña.</p>
                <progress id="tt-diag-progreso" max="4" value="0" class="w-full mt-3" hidden
                    aria-label="Avance del diagnóstico"></progress>
                <dl id="tt-diag-entorno" class="text-xs text-gray-500 mt-3 flex flex-wrap gap-4"></dl>
                <div id="tt-diag-resultados" class="space-y-4 mt-5"></div>
                <details class="mt-5 border-t pt-4">
                    <summary class="font-semibold text-sm cursor-pointer">Cómo interpretar el informe</summary>
                    <ul class="list-disc pl-5 mt-3 text-sm text-gray-600 space-y-2">
                        <li>HTTP 200 con HTML sin perfil no confirma un LIVE.</li>
                        <li>El error JSON muestra mensaje, línea, columna y posición, además de una vista saneada de la respuesta.</li>
                        <li>Una sala publicada todavía necesita una conexión de chat válida.</li>
                        <li>Las consultas se detienen ante acceso denegado o límites. No se eluden verificaciones ni restricciones.</li>
                        <li>El SHA-256 identifica los bytes originales observados. La vista exportada está saneada y puede ser parcial; el hash
                            no certifica identidad ni autenticidad de TikTok.</li>
                    </ul>
                </details>
            </section>
        </div>
        @push('scripts')
            <script src="{{ asset('js/tiktok-diagnostico.js') }}?v={{ filemtime(public_path('js/tiktok-diagnostico.js')) }}" defer></script>
        @endpush
    </x-layout>
