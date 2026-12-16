@php
    $yo = auth()->user();
    $esAdmin = $yo->esAdmin();
    $paises = \App\Support\Nacionalidades::paises();
    $nacs = \App\Support\Nacionalidades::lista();
    $url = fn (array $cambios = [], array $menos = []) => route('clientes.index', array_merge($filtro->parametros($menos), $cambios));
    $kpis = [
        ['Total', $totales['total'] ?? 0, 'users', []],
        ['Con cuenta propia', $totales['con_cuenta'] ?? 0, 'user-check', ['cuenta' => 'con']],
        ['Nuevos este mes', $totales['nuevos'] ?? 0, 'sparkles', ['desde' => now()->startOfMonth()->format('Y-m-d')]],
        ['Sin foto', $totales['sin_foto'] ?? 0, 'image-off', ['foto' => 'sin']],
        ['Hombres', $totales['hombres'] ?? 0, 'user-round', ['sexo' => 'M']],
        ['Mujeres', $totales['mujeres'] ?? 0, 'user-round', ['sexo' => 'F']],
    ];
    $masFiltros = collect(['pais_nacimiento', 'nacionalidad', 'cuenta', 'estado', 'foto', 'desde', 'hasta', 'tipo_documento'])->contains(fn ($k) => $f[$k] !== '');
    $hayLote = $puedeEditar || $puedeEliminar;
@endphp
<x-layout :titulo="$esAdmin ? 'Clientes y usuarios registrados' : 'Lista de clientes'" activo="clientes">
<div class="gestion gestion-clientes cli">
    <header class="page-heading">
        <div><p class="mt-1 text-sm text-gray-500">Fichas personales, currículums y cuentas de quienes se registraron.</p></div>
        <div class="gestion-actions">
            <details class="gestion-export"><summary class="btn btn-sec"><x-icono name="download" class="size-4"/>Exportar</summary><x-exportar :ruta="route('clientes.exportar')" :parametros="$filtro->parametros()"/></details>
            @if($puedeEditar)<x-ui.button :href="route('clientes.importar')" icon="file-up" variant="secondary">Importar CV (PDF o foto)</x-ui.button>@endif
            @if($puedeEditar)<x-ui.button :href="route('clientes.create')" icon="user-plus">Registrar cliente</x-ui.button>@endif
        </div>
    </header>

    {{-- Totales: cada tarjeta filtra la lista --}}
    <nav class="cli-kpis" aria-label="Totales y filtros rápidos">
        @foreach($kpis as [$etq, $n, $ic, $filtroRapido])
            @php $activo = $filtroRapido && collect($filtroRapido)->every(fn ($v, $k) => ($f[$k] ?? '') === $v); @endphp
            <a href="{{ $filtroRapido ? ($activo ? $url([], array_keys($filtroRapido)) : $url($filtroRapido)) : route('clientes.index') }}" @class(['cli-kpi', 'activo' => $activo]) @if($activo) aria-current="true" @endif>
                <span class="cli-kpi-ic"><x-icono :name="$ic" class="size-4"/></span>
                <span><strong>{{ number_format($n) }}</strong><small>{{ $etq }}</small></span>
            </a>
        @endforeach
    </nav>

    {{-- Búsqueda y filtros --}}
    <form method="GET" action="{{ route('clientes.index') }}" class="cli-filtros panel" id="cli-filtros" role="search">
        <div class="cli-filtros-fila">
            <label class="cli-buscar">
                <x-icono name="search" class="size-4"/>
                <span class="sr-only">Buscar</span>
                <input type="search" name="q" value="{{ $f['q'] }}" placeholder="Nombre, documento, correo, teléfono o profesión" autocomplete="off">
            </label>
            <select name="sexo" class="campo" aria-label="Sexo">
                <option value="">Sexo: todos</option>
                <option value="M" @selected($f['sexo'] === 'M')>Masculino</option>
                <option value="F" @selected($f['sexo'] === 'F')>Femenino</option>
                <option value="O" @selected($f['sexo'] === 'O')>Otro</option>
            </select>
            @if($esAdmin)
            <select name="cyber_id" class="campo" aria-label="Negocio">
                <option value="">Negocio: todos</option>
                @foreach($cybers as $cy)<option value="{{ $cy->id }}" @selected($f['cyber_id'] === (string) $cy->id)>{{ $cy->nombre }}</option>@endforeach
            </select>
            @endif
            <select name="orden" class="campo" aria-label="Ordenar por">
                @foreach(\App\Support\ClientesFiltro::ORDENES as $k => $t)<option value="{{ $k }}" @selected($f['orden'] === $k)>{{ $t }}</option>@endforeach
            </select>
            <button type="submit" class="btn btn-pri"><x-icono name="search" class="size-4"/>Buscar</button>
        </div>
        <details class="cli-mas" @if($masFiltros) open @endif>
            <summary><x-icono name="sliders-horizontal" class="size-4"/>Más filtros</summary>
            <div class="cli-mas-grid">
                <label class="label-campo">País de nacimiento
                    <select name="pais_nacimiento" class="campo mt-1.5"><option value="">Todos</option>@foreach($paises as $pc => $pn)<option value="{{ $pc }}" @selected($f['pais_nacimiento'] === $pc)>{{ \App\Support\Pais::banderaDe($pc) }} {{ $pn }}</option>@endforeach</select>
                </label>
                <label class="label-campo">Nacionalidad
                    <select name="nacionalidad" class="campo mt-1.5"><option value="">Todas</option>@foreach($nacs as $pc => $n)<option value="{{ $pc }}" @selected($f['nacionalidad'] === $pc)>{{ $n[1] }}</option>@endforeach</select>
                </label>
                <label class="label-campo">Cuenta propia
                    <select name="cuenta" class="campo mt-1.5"><option value="">Todas</option>@foreach(\App\Support\ClientesFiltro::CUENTAS as $k => $t)<option value="{{ $k }}" @selected($f['cuenta'] === $k)>{{ $t }}</option>@endforeach</select>
                </label>
                <label class="label-campo">Estado de la ficha
                    <select name="estado" class="campo mt-1.5"><option value="">Todos</option><option value="activo" @selected($f['estado'] === 'activo')>Activos</option><option value="mantenimiento" @selected($f['estado'] === 'mantenimiento')>En mantenimiento</option></select>
                </label>
                <label class="label-campo">Foto
                    <select name="foto" class="campo mt-1.5"><option value="">Con o sin foto</option><option value="con" @selected($f['foto'] === 'con')>Con foto</option><option value="sin" @selected($f['foto'] === 'sin')>Sin foto</option></select>
                </label>
                <label class="label-campo">Tipo de documento
                    <select name="tipo_documento" class="campo mt-1.5">
                        <option value="">Todos</option>
                        @foreach(\App\Support\Pais::todos() as $pc => $pd)
                            <optgroup label="{{ $pd['nombre'] }}">@foreach($pd['documentos'] as $k => $t)@if($k !== 'pasaporte' || $pc === 'OT')<option value="{{ $k }}" @selected($f['tipo_documento'] === $k)>{{ $t }}</option>@endif @endforeach</optgroup>
                        @endforeach
                    </select>
                </label>
                <label class="label-campo">Registrado desde<input type="date" name="desde" value="{{ $f['desde'] }}" class="campo mt-1.5"></label>
                <label class="label-campo">Registrado hasta<input type="date" name="hasta" value="{{ $f['hasta'] }}" class="campo mt-1.5"></label>
            </div>
        </details>
        <input type="hidden" name="por_pagina" value="{{ $f['por_pagina'] }}">
    </form>

    @if($activos)
    <div class="cli-chips" aria-label="Filtros aplicados">
        @foreach($activos as $k => $t)
            <a href="{{ $url([], [$k]) }}" class="cli-chip" title="Quitar este filtro">{{ $t }}<x-icono name="x" class="size-3.5"/></a>
        @endforeach
        <a href="{{ route('clientes.index') }}" class="cli-chip-limpiar">Quitar todos</a>
    </div>
    @endif

    <section class="gestion-surface" aria-label="Listado de clientes">
        <div class="cli-barra">
            <h3>{{ $activos ? 'Resultados' : 'Clientes registrados' }} <span class="gestion-count">{{ number_format($clientes->total()) }}</span></h3>
            <form method="GET" action="{{ route('clientes.index') }}" class="cli-por-pagina">
                @foreach($filtro->parametros(['por_pagina']) as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
                <label>Mostrar <select name="por_pagina" class="campo" onchange="this.form.submit()">@foreach(\App\Support\ClientesFiltro::POR_PAGINA as $n)<option value="{{ $n }}" @selected($f['por_pagina'] === (string) $n)>{{ $n }}</option>@endforeach</select></label>
            </form>
        </div>

        @if($hayLote)
        {{-- Barra de acciones en lote: aparece al marcar clientes --}}
        <form method="POST" action="{{ route('clientes.lote') }}" class="cli-lote" id="cli-lote" hidden>
            @csrf
            <div id="cli-lote-ids"></div>
            @foreach($filtro->parametros(['por_pagina', 'orden']) as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}" data-filtro>@endforeach
            <input type="hidden" name="todos" value="0" id="cli-lote-todos">
            <input type="hidden" name="cyber_destino" id="cli-lote-cyber">
            <input type="hidden" name="confirmar" id="cli-lote-confirmar">
            <div class="cli-lote-info">
                <button type="button" class="cli-lote-x" id="cli-lote-quitar" aria-label="Quitar selección"><x-icono name="x" class="size-4"/></button>
                <strong id="cli-lote-n">0</strong>&nbsp;seleccionados
                @if($clientes->total() > $clientes->count())
                    <button type="button" class="cli-lote-todos" id="cli-lote-todos-btn" hidden>Seleccionar los {{ number_format($clientes->total()) }} resultados</button>
                @endif
            </div>
            <div class="cli-lote-acc">
                <button type="button" class="btn btn-sec" data-lote="exportar"><x-icono name="file-spreadsheet" class="size-4"/>Exportar Excel</button>
                @php $waNegocio = $esAdmin && \App\Models\WhatsApp\Cuenta::actual()->conectada(); @endphp
                @if($waNegocio)
                    <button type="button" class="btn btn-sec" data-lote="whatsapp" data-url="{{ route('whatsapp.plantillas') }}"><x-icono name="message-circle" class="size-4"/>Enviar plantilla WhatsApp</button>
                @endif
                @if($puedeEditar)
                    <button type="submit" name="accion" value="activar" class="btn btn-sec"><x-icono name="circle-check" class="size-4"/>Activar</button>
                    <button type="submit" name="accion" value="mantenimiento" class="btn btn-sec"><x-icono name="wrench" class="size-4"/>Mantenimiento</button>
                @endif
                @if($esAdmin && $cybers->isNotEmpty())
                    <button type="button" class="btn btn-sec" data-lote="negocio_asignar"><x-icono name="store" class="size-4"/>Asignar negocio</button>
                    <button type="button" class="btn btn-sec" data-lote="negocio_quitar"><x-icono name="store" class="size-4"/>Quitar de negocio</button>
                @endif
                @if($puedeEliminar)
                    <button type="button" class="btn btn-danger" data-lote="eliminar"><x-icono name="trash-2" class="size-4"/>Eliminar</button>
                @endif
            </div>
        </form>
        @endif

        <div class="gestion-table-scroll" role="region" aria-label="Clientes y sus fichas" tabindex="0">
        <table class="gestion-table cli-tabla">
            <thead>
                <tr>
                    @if($hayLote)<th scope="col" class="cli-col-check"><input type="checkbox" id="cli-todos" class="cli-check" aria-label="Seleccionar todos los de esta página"></th>@endif
                    <th scope="col">Cliente</th>
                    <th scope="col">Documento</th>
                    <th scope="col">Nacimiento</th>
                    <th scope="col">Contacto</th>
                    @if($esAdmin)<th scope="col" class="cli-col-negocio">Negocio</th>@endif
                    <th scope="col">CV</th>
                    <th scope="col" class="cli-col-registro">Registro</th>
                    <th scope="col" class="gestion-actions-heading"><span class="sr-only">Acciones</span></th>
                </tr>
            </thead>
            <tbody>
            @forelse($clientes as $c)
                @php
                    $cuenta = $c->usuario;
                    $avance = $c->porcentajeCompleto();
                    $tel = preg_replace('/\D/', '', (string) $c->telefono);
                    $codTel = $c->datosPais()['telefono'] ?? '';
                @endphp
                <tr @class(['cli-fila', 'inactivo' => !$c->activo]) data-id="{{ $c->id }}">
                    @if($hayLote)<td class="cli-col-check"><input type="checkbox" class="cli-check cli-sel" value="{{ $c->id }}" aria-label="Seleccionar a {{ $c->nombreCompleto() }}"></td>@endif
                    <td class="cli-col-nombre">
                        <a href="{{ route('clientes.show', $c) }}" class="cli-persona">
                            @if($c->tieneFoto())
                                <img src="{{ route('clientes.foto', $c) }}" class="cli-av" alt="" loading="lazy">
                            @else
                                <span class="cli-av cli-av-vacio" title="Sin foto">{{ mb_strtoupper(mb_substr($c->primer_nombre, 0, 1).mb_substr($c->primer_apellido, 0, 1)) }}</span>
                            @endif
                            <span class="min-w-0">
                                <strong class="cli-nombre">{{ $c->nombreCompleto() }}</strong>
                                <span class="cli-sub">{{ $c->profesion ?: ($c->sexoLegible() ?: '') }}@if($c->edad()) · {{ $c->edad() }} años @endif</span>
                            </span>
                        </a>
                        <span class="cli-badges">
                            @if($cuenta)
                                @if(!$cuenta->activo)<span class="cli-badge rojo" title="La cuenta propia está desactivada">Cuenta desactivada</span>
                                @elseif($cuenta->verificado())<span class="cli-badge morado" title="Se registró y verificó su cuenta. Último acceso: {{ $cuenta->ultimo_acceso?->diffForHumans() ?? 'nunca' }}"><x-icono name="badge-check" class="size-3"/>Usuario registrado</span>
                                @else<span class="cli-badge ambar" title="Tiene cuenta, pero no ha verificado el correo">Cuenta sin verificar</span>@endif
                            @endif
                            @unless($c->activo)<span class="cli-badge rojo">Mantenimiento</span>@endunless
                        </span>
                    </td>
                    <td class="cli-col-doc">
                        <span class="font-mono text-xs">{{ $c->documentoFormateado() }}</span>
                        <span class="cli-sub">{{ $c->datosPais()['bandera'] ?? '' }} {{ $c->tipoDocumentoLegible() }}</span>
                    </td>
                    <td class="cli-col-nac">
                        @php $pn = $c->paisNacimiento(); @endphp
                        <span>{{ $pn ? \App\Support\Pais::banderaDe($pn) : '' }} {{ $c->nombrePaisNacimiento() ?? '—' }}</span>
                        <span class="cli-sub">{{ $c->lugarNacimiento() ?? '' }}</span>
                    </td>
                    <td class="cli-col-contacto">
                        @if($tel)
                            @if($waNegocio ?? false)
                                <a class="cli-wa" href="{{ route('whatsapp.index', ['cliente' => $c->id]) }}" title="Abrir el chat en WhatsApp del negocio"><x-icono name="message-circle" class="size-3.5"/>{{ $c->telefono }}</a>
                            @else
                                <a class="cli-wa" href="https://wa.me/{{ ltrim($codTel, '+') }}{{ $tel }}" target="_blank" rel="noopener" title="Escribir por WhatsApp"><x-icono name="message-circle" class="size-3.5"/>{{ $c->telefono }}</a>
                            @endif
                        @endif
                        @if($c->correo)<span class="cli-sub truncate max-w-[14rem]" title="{{ $c->correo }}">{{ $c->correo }}</span>@endif
                        @if(!$tel && !$c->correo)<span class="text-gray-400">—</span>@endif
                    </td>
                    @if($esAdmin)<td class="cli-col-negocio text-xs">{{ $c->cybers->pluck('nombre')->implode(', ') ?: '—' }}</td>@endif
                    <td class="cli-col-cv">
                        <span class="cli-avance" style="--p: {{ $avance }}" title="CV completo al {{ $avance }} %"><span></span></span>
                        <small @class(['cli-avance-n', 'ok' => $avance >= 80, 'medio' => $avance >= 50 && $avance < 80])>{{ $avance }} %</small>
                    </td>
                    <td class="cli-col-registro">
                        <span title="{{ $c->created_at?->format('d/m/Y h:i A') }}">{{ $c->created_at?->format('d/m/Y') }}</span>
                        <span class="cli-sub">{{ $c->updated_at && $c->updated_at->gt($c->created_at?->copy()->addMinute()) ? 'Act. '.$c->updated_at->diffForHumans() : '' }}</span>
                    </td>
                    <td class="gestion-row-actions cli-col-acc">
                        <a href="{{ route('clientes.show', $c) }}" class="cli-acc-pri"><x-icono name="id-card" class="size-4"/>Ficha</a>
                        <details class="cli-menu">
                            <summary aria-label="Más acciones para {{ $c->nombreCompleto() }}"><x-icono name="ellipsis-vertical" class="size-4"/></summary>
                            <div class="cli-menu-lista" role="menu">
                                @if($puedeEditar)<a role="menuitem" href="{{ route('clientes.edit', $c) }}"><x-icono name="pencil" class="size-4"/>Editar datos y CV</a>@endif
                                <a role="menuitem" href="{{ route('clientes.show', $c) }}#generar-cv"><x-icono name="file-text" class="size-4"/>Generar CV (PDF / Word)</a>
                                <a role="menuitem" href="{{ route('tarjetas.editar', $c) }}"><x-icono name="contact" class="size-4"/>Tarjeta de presentación</a>
                                <a role="menuitem" href="{{ route('fotos.index', ['cliente' => $c->id]) }}"><x-icono name="camera" class="size-4"/>Fotos carné</a>
                                @if($yo->tienePermiso('pos.vender'))<a role="menuitem" href="{{ route('pos.vender', ['cliente' => $c->id]) }}"><x-icono name="banknote" class="size-4"/>Cobrar</a>@endif
                                @if($cuenta)<a role="menuitem" href="{{ route('clientes.show', $c) }}#cuenta"><x-icono name="shield-check" class="size-4"/>Administrar su cuenta</a>@endif
                            </div>
                        </details>
                    </td>
                </tr>
            @empty
                <tr><td colspan="{{ 8 + ($esAdmin ? 1 : 0) + ($hayLote ? 1 : 0) }}" class="gestion-empty">
                    <x-icono name="search-x" class="size-8 text-gray-300"/>
                    <p class="mt-2 font-semibold text-gray-600">{{ $activos ? 'Ningún cliente coincide con los filtros.' : 'Todavía no hay clientes registrados.' }}</p>
                    @if($activos)<a href="{{ route('clientes.index') }}" class="gestion-link mt-2">Quitar los filtros</a>@elseif($puedeEditar)<a href="{{ route('clientes.create') }}" class="gestion-link mt-2">Registrar el primero</a>@endif
                </td></tr>
            @endforelse
            </tbody>
        </table>
        </div>
        <div class="gestion-pagination">@include('partials.paginacion', ['p' => $clientes])</div>
    </section>
</div>

@if($hayLote)
@push('scripts')
<script>
(() => {
    const form = document.getElementById('cli-lote');
    const sels = [...document.querySelectorAll('.cli-sel')];
    const todos = document.getElementById('cli-todos');
    const n = document.getElementById('cli-lote-n');
    const ids = document.getElementById('cli-lote-ids');
    const todosBtn = document.getElementById('cli-lote-todos-btn');
    const campoTodos = document.getElementById('cli-lote-todos');
    const total = {{ $clientes->total() }};
    const cybers = {!! json_encode($cybers->map(fn ($x) => ['id' => $x->id, 'nombre' => $x->nombre])->values(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) !!};
    let todosResultados = false;

    function pintar() {
        const marcados = sels.filter(s => s.checked);
        form.hidden = marcados.length === 0;
        if (!marcados.length) todosResultados = false;
        n.textContent = todosResultados ? total.toLocaleString('es-CR') : marcados.length;
        campoTodos.value = todosResultados ? '1' : '0';
        ids.replaceChildren(...(todosResultados ? [] : marcados.map(s => Object.assign(document.createElement('input'), { type: 'hidden', name: 'ids[]', value: s.value }))));
        if (todos) {
            todos.checked = marcados.length === sels.length && sels.length > 0;
            todos.indeterminate = marcados.length > 0 && marcados.length < sels.length;
        }
        if (todosBtn) {
            todosBtn.hidden = !(marcados.length === sels.length && !todosResultados);
        }
        sels.forEach(s => s.closest('tr').classList.toggle('marcada', s.checked));
    }
    sels.forEach(s => s.addEventListener('change', pintar));
    todos?.addEventListener('change', () => { sels.forEach(s => (s.checked = todos.checked)); todosResultados = false; pintar(); });
    todosBtn?.addEventListener('click', () => { todosResultados = true; pintar(); });
    document.getElementById('cli-lote-quitar').addEventListener('click', () => { sels.forEach(s => (s.checked = false)); todosResultados = false; pintar(); });
    // Marcar varios con Shift como en Gmail.
    let ultimo = null;
    sels.forEach((s, i) => s.addEventListener('click', e => {
        if (e.shiftKey && ultimo !== null) { const [a, b] = [Math.min(ultimo, i), Math.max(ultimo, i)]; for (let k = a; k <= b; k++) sels[k].checked = s.checked; pintar(); }
        ultimo = i;
    }));

    function enviar(accion) {
        const b = Object.assign(document.createElement('input'), { type: 'hidden', name: 'accion', value: accion });
        form.append(b);
        form.submit();
    }
    const cuantos = () => todosResultados ? total : sels.filter(s => s.checked).length;
    form.addEventListener('submit', e => {
        const accion = e.submitter?.value;
        if (!accion) return;
        e.preventDefault();
        const txt = accion === 'activar' ? 'quedarán activos' : 'quedarán en mantenimiento (no aparecen para generar CV)';
        Swal.fire({ title: `¿Cambiar ${cuantos()} clientes?`, text: `Los clientes seleccionados ${txt}.`, icon: 'question', showCancelButton: true, confirmButtonText: 'Sí, cambiar', cancelButtonText: 'Cancelar', confirmButtonColor: '#0B3C74' })
            .then(r => r.isConfirmed && enviar(accion));
    });
    form.querySelectorAll('[data-lote]').forEach(b => b.addEventListener('click', () => {
        const accion = b.dataset.lote;
        if (accion === 'whatsapp') {
            const elegidos = sels.filter(s => s.checked).map(s => s.value);
            if (todosResultados || elegidos.length > 100) { jzAlerta({ icon: 'info', title: 'Elija hasta 100 clientes de esta página para enviar por WhatsApp.' }); return; }
            location.href = b.dataset.url + '?clientes=' + elegidos.join(',');
            return;
        }
        if (accion === 'exportar') {
            const p = new URLSearchParams();
            form.querySelectorAll('[data-filtro]').forEach(i => p.set(i.name, i.value));
            if (!todosResultados) { p.delete('ids'); p.set('ids', sels.filter(s => s.checked).map(s => s.value).join(',')); }
            p.set('formato', 'excel');
            location.href = @json(route('clientes.exportar')) + '?' + p.toString();
            return;
        }
        if (accion === 'negocio_asignar' || accion === 'negocio_quitar') {
            const opciones = Object.fromEntries(cybers.map(c => [c.id, c.nombre]));
            Swal.fire({ title: accion === 'negocio_asignar' ? `Asignar ${cuantos()} clientes a un negocio` : `Quitar ${cuantos()} clientes de un negocio`, input: 'select', inputOptions: opciones, inputPlaceholder: 'Elija el negocio', showCancelButton: true, confirmButtonText: accion === 'negocio_asignar' ? 'Asignar' : 'Quitar', cancelButtonText: 'Cancelar', confirmButtonColor: '#0B3C74', inputValidator: v => !v && 'Elija un negocio' })
                .then(r => { if (r.isConfirmed) { document.getElementById('cli-lote-cyber').value = r.value; enviar(accion); } });
            return;
        }
        if (accion === 'eliminar') {
            Swal.fire({ title: `¿Eliminar ${cuantos()} clientes?`, html: 'Se borran del sistema <b>con todo su CV, fotos y su cuenta</b>. No se puede deshacer.<br><br>Escriba <b>ELIMINAR</b> para confirmar.', input: 'text', icon: 'warning', showCancelButton: true, confirmButtonText: 'Eliminar', cancelButtonText: 'Cancelar', confirmButtonColor: '#c0392b', inputValidator: v => v !== 'ELIMINAR' && 'Escriba ELIMINAR en mayúsculas' })
                .then(r => { if (r.isConfirmed) { document.getElementById('cli-lote-confirmar').value = r.value; enviar('eliminar'); } });
        }
    }));
    // Cerrar el menú de una fila al abrir otro o al hacer clic afuera.
    document.addEventListener('click', e => document.querySelectorAll('.cli-menu[open]').forEach(d => !d.contains(e.target) && d.removeAttribute('open')));
    pintar();
})();
</script>
@endpush
@else
@push('scripts')
<script>document.addEventListener('click', e => document.querySelectorAll('.cli-menu[open]').forEach(d => !d.contains(e.target) && d.removeAttribute('open')));</script>
@endpush
@endif
</x-layout>
