<x-layout :titulo="'Auditoría · @' . $cuenta->usuario" activo="tiktok">
    <div class="gestion tt-app au-app">
        <header class="page-heading tt-page-heading">
            <div>
                <p class="tt-eyebrow">Administración / TikTok / {{ '@' . $cuenta->usuario }}</p>
                <h2 class="page-title">Auditoría de {{ ['mensajes' => 'mensajes', 'participantes' => 'participantes', 'salas' => 'salas'][$vista] }}
                </h2>
                <p class="tt-subtitle">Consulte las capturas guardadas, sin generar PDF ni ZIP.</p>
            </div><x-ui.button :href="route('admin.tiktok.auditoria', [$cuenta] + \Illuminate\Support\Arr::except($parametros, ['corte']))" variant="secondary" icon="refresh-cw">Actualizar consulta</x-ui.button>
        </header>
        <div class="au-shell au-shell-toolbar">@include('admin.tiktok.menu')<main class="au-content">
                <div class="au-context">
                    <div><strong>{{ $perfil['nombre'] }}</strong><span>{{ '@' . $cuenta->usuario }} ·
                            {{ \App\Services\TikTokConsulta::zona() }}</span></div><span class="au-cut"><x-icono name="clock"
                            class="size-4" />Corte de consulta #{{ $corte }}</span>
                </div>
                <div class="au-metrics">
                    @foreach (['mensajes' => ['messages-square', 'Mensajes'], 'participantes' => ['users', 'Identificadores'], 'salas' => ['radio', 'Salas con registros']] as $key => $metric)
                        <div class="gestion-surface"><x-icono :name="$metric[0]" class="size-5" />
                            <div><span>{{ $metric[1] }}</span><strong>{{ number_format($resumen[$key]) }}</strong></div>
                        </div>
                    @endforeach
                </div>
                <form method="GET" class="gestion-surface au-filter" aria-label="Filtros de auditoría"><input type="hidden"
                        name="vista" value="{{ $vista }}"><input type="hidden" name="corte" value="{{ $corte }}">
                    @if ($actor)
                        <input type="hidden" name="actor" value="{{ $actor }}">
                    @endif
                    <div class="au-filter-title"><x-icono name="sliders-horizontal" class="size-4" /><strong>Filtrar la consulta</strong>
                    </div>
                    <div class="au-filter-grid">
                        <x-ui.field label="Desde" for="au-desde"><input class="campo" id="au-desde" type="date" name="desde"
                                value="{{ $f['desde'] }}" required></x-ui.field><x-ui.field label="Hasta" for="au-hasta"><input
                                class="campo" id="au-hasta" type="date" name="hasta" value="{{ $f['hasta'] }}"
                                required></x-ui.field>
                        <x-ui.field label="Sala / LIVE" for="au-live"><select class="campo" id="au-live" name="live_id">
                                <option value="">Todas las salas</option>
                                @foreach ($cuenta->lives()->latest('iniciado_ms')->get() as $l)
                                    <option value="{{ $l->id }}" @selected((string) ($f['live_id'] ?? '') === (string) $l->id)>{{ $l->titulo ?: 'Sala ' . $l->sala }}
                                    </option>
                                @endforeach
                            </select>
                        </x-ui.field>
                        <x-ui.field label="Texto o usuario" for="au-q"><input class="campo" id="au-q" name="q"
                                maxlength="100" value="{{ $f['q'] ?? '' }}" placeholder="Buscar en los mensajes"></x-ui.field>
                        @if (!empty($f['publicacion_id']))
                            <input type="hidden" name="publicacion_id" value="{{ $f['publicacion_id'] }}">
                        @endif
                        <x-ui.field label="Orden de mensajes" for="au-orden"><select class="campo" id="au-orden" name="orden">
                                <option value="reciente" @selected($orden === 'reciente')>Más recientes primero</option>
                                <option value="antiguo" @selected($orden === 'antiguo')>Más antiguos primero</option>
                            </select></x-ui.field>
                        <div class="au-filter-actions"><x-ui.button type="submit" icon="search">Consultar</x-ui.button><a
                                class="gestion-link" href="{{ route('admin.tiktok.auditoria', [$cuenta, 'vista' => $vista]) }}">Limpiar
                                filtros</a></div>
                    </div>
                </form>
                @if ($seleccion)
                    @php($s = app(\App\Services\TikTokConsulta::class)->fila($seleccion))
                    <section class="gestion-surface au-person">
                        <div class="au-avatar">
                            @if ($s['foto'])
                            <img src="{{ $s['foto'] }}" alt="Foto pública conservada">@else<x-icono name="user" class="size-6" />
                            @endif
                        </div>
                        <div><strong>{{ $seleccion->nombre ?: 'Nombre no entregado' }}</strong>
                            <p>{{ '@' . $seleccion->autor }} · ID público {{ $seleccion->autor_id ?: 'no entregado' }}</p><small>Los mensajes
                                de esta identidad aparecen debajo. No equivale a identidad personal verificada.</small>
                        </div><a class="gestion-link"
                            href="{{ route('admin.tiktok.auditoria', [$cuenta] + \Illuminate\Support\Arr::except($parametros, ['actor'])) }}">Quitar
                            selección</a>
                    </section>
                @endif
                <section class="gestion-surface au-results">
                    <header class="gestion-list-toolbar">
                        <div>
                            <h3><x-icono :name="['mensajes' => 'messages-square', 'participantes' => 'users', 'salas' => 'history'][$vista]"
                                    class="size-5" />{{ ['mensajes' => 'Mensajes capturados', 'participantes' => 'Participantes observados', 'salas' => 'Salas de la selección'][$vista] }}
                            </h3>
                            <p>{{ $f['desde'] }} — {{ $f['hasta'] }} · Datos hasta el corte #{{ $corte }}</p>
                        </div><span class="au-small">Sin crear archivos</span>
                    </header>
                    <div class="gestion-table-scroll">
                        <table class="gestion-table au-table">
                            @if ($vista === 'mensajes')
                                <thead>
                                    <tr>
                                        <th>Fecha y hora</th>
                                        <th>Participante</th>
                                        <th>Comentario y origen</th>
                                        <th>Registro</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($registros as $m)
                                        @php($row = app(\App\Services\TikTokConsulta::class)->fila($m))<tr>
                                            <td class="au-date">
                                                {{ $row['fecha'] }}<small>{{ \App\Services\TikTokConsulta::zona() }}</small></td>
                                            <td>
                                                <div class="au-row-person">
                                                    <div class="au-avatar">
                                                        @if ($row['foto'])
                                                            <img src="{{ $row['foto'] }}" alt="Foto pública conservada"
                                                            loading="lazy">@else<x-icono name="user" class="size-4" />
                                                        @endif
                                                    </div>
                                                    <div>
                                                        <strong>{{ $m->nombre ?: 'Nombre no entregado' }}</strong><small>{{ '@' . $m->autor }}</small>
                                                    </div>
                                                </div>
                                            </td>
                                            <td>
                                                <p class="au-message">{{ \Illuminate\Support\Str::limit($m->texto, 240) }}</p>
                                                <small>{{ $m->origen === 'live_publico' ? 'LIVE público' : 'Importación autorizada' }}
                                                    @if ($row['usuario_sala'])
                                                        · Chat {{ '@' . $row['usuario_sala'] }}
                                                        @endif @if ($m->live)
                                                            · Sala {{ $m->live->sala }}
                                                        @endif
                                                </small>
                                            </td>
                                            <td><a class="gestion-link" href="{{ route('admin.tiktok.registro', [$cuenta, $m]) }}"><x-icono
                                                        name="eye"
                                                        class="size-4" />#{{ $m->id }}</a><small>{{ $m->hash_registro ? 'Hash conservado' : 'Sin hash original' }}</small>
                                            </td>
                                        </tr>
                                    @empty<tr>
                                            <td colspan="4" class="gestion-empty"><x-icono name="search" class="size-8" />No hay
                                                mensajes con estos filtros.</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            @elseif($vista === 'participantes')
                                <thead>
                                    <tr>
                                        <th>Perfil observado</th>
                                        <th>Mensajes</th>
                                        <th>Primero / último</th>
                                        <th>Consulta</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($grupos as $g)
                                        @php($m = $perfiles->get($g->ultimo_id))@php($row = app(\App\Services\TikTokConsulta::class)->fila($m))<tr>
                                            <td>
                                                <div class="au-row-person">
                                                    <div class="au-avatar">
                                                        @if ($row['foto'])
                                                            <img src="{{ $row['foto'] }}" alt="Foto pública conservada"
                                                            loading="lazy">@else<x-icono name="user" class="size-4" />
                                                        @endif
                                                    </div>
                                                    <div>
                                                        <strong>{{ $m->nombre ?: 'Nombre no entregado' }}</strong><small>{{ '@' . $m->autor }}</small><small>ID
                                                            {{ $m->autor_id ?: 'no entregado' }}</small></div>
                                                </div>
                                            </td>
                                            <td><strong>{{ number_format($g->mensajes) }}</strong><small>En esta selección</small></td>
                                            <td>{{ \App\Services\TikTokConsulta::fecha($g->primero_ms) }}<small>{{ \App\Services\TikTokConsulta::fecha($g->ultimo_ms) }}</small>
                                            </td>
                                            <td><a class="gestion-link"
                                                    href="{{ route('admin.tiktok.auditoria', [$cuenta] + array_merge($parametros, ['vista' => 'mensajes', 'actor' => $g->identidad])) }}"><x-icono
                                                        name="messages-square" class="size-4" />Ver comentarios</a></td>
                                        </tr>
                                    @empty<tr>
                                            <td colspan="4" class="gestion-empty">No hay participantes en esta selección.</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            @else
                                <thead>
                                    <tr>
                                        <th>Sala observada</th>
                                        <th>Mensajes</th>
                                        <th>Fechas de los eventos</th>
                                        <th>Consulta</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($salas as $s)
                                        @php($l = $lives->get($s->live_id))<tr>
                                            <td><strong>{{ $l?->titulo ?: 'LIVE público' }}</strong><small>{{ $l?->sala }} · LIVE local
                                                    #{{ $s->live_id }}</small></td>
                                            <td>{{ number_format($s->mensajes) }}<small>En esta selección</small></td>
                                            <td>{{ \App\Services\TikTokConsulta::fecha($s->primero_ms) }}<small>{{ \App\Services\TikTokConsulta::fecha($s->ultimo_ms) }}</small>
                                            </td>
                                            <td><a class="gestion-link"
                                                    href="{{ route('admin.tiktok.auditoria', [$cuenta] + array_merge($parametros, ['vista' => 'mensajes', 'live_id' => $s->live_id])) }}"><x-icono
                                                        name="eye" class="size-4" />Abrir sala</a></td>
                                        </tr>
                                    @empty<tr>
                                            <td colspan="4" class="gestion-empty">No hay salas de LIVE en esta selección.</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            @endif
                        </table>
                    </div>
                    <div class="gestion-pagination">{{ ($registros ?? ($grupos ?? $salas))->links() }}</div>
                </section>
                <p class="au-footnote"><x-icono name="info" class="size-4" />La consulta muestra datos recibidos por el sistema. Un
                    perfil privado puede escribir mensajes públicos. No se accede a su contenido privado ni se verifica su identidad real.
                </p>
            </main>
        </div>
    </div>
</x-layout>
