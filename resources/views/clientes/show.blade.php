@php
    $yo = auth()->user();
    $cyberColores = ($yo->esAdmin() ? null : $yo->cyber) ?? $cliente->cybers->first();
    $avance = $cliente->porcentajeCompleto();
    $pendientes = $cliente->pendientesCv();
    $faltan = collect($pendientes)->reject(fn ($p) => $p[1]);
    $tel = preg_replace('/\D/', '', (string) $cliente->telefono);
    $codTel = ltrim($cliente->datosPais()['telefono'] ?? '', '+');
    $waNegocio = $yo->esAdmin() && \App\Models\WhatsApp\Cuenta::actual()->conectada();
    $pn = $cliente->paisNacimiento();
    $puedeEditar = $yo->tienePermiso('clientes.editar');
    $editar = fn ($ancla) => $puedeEditar ? route('clientes.edit', $cliente).'#'.$ancla : null;
    $acciones = [
        'cliente_crear' => ['Registró la ficha', 'user-plus'], 'cliente_vincular' => ['Vinculó la ficha a su negocio', 'link'],
        'cliente_editar' => ['Editó los datos', 'pencil'], 'cliente_acceso_crear' => ['Creó el acceso personal', 'key-round'],
        'cliente_permisos_edicion' => ['Cambió lo que puede editar', 'shield-check'],
        'cliente_cuenta_activar' => ['Activó la cuenta', 'circle-check'], 'cliente_cuenta_desactivar' => ['Desactivó la cuenta', 'user-x'],
        'cliente_cuenta_recuperar' => ['Envió código para cambiar contraseña', 'mail'], 'cliente_cuenta_sesiones' => ['Cerró las sesiones', 'log-out'],
        'usuario_verificar_manual' => ['Verificó el correo', 'mail-check'],
        'cv_pdf' => ['Descargó el CV en PDF', 'file-text'], 'cv_word' => ['Descargó el CV en Word', 'file-text'], 'cv_correo' => ['Envió el CV por correo', 'send'],
        'tarjeta_guardar' => ['Guardó la tarjeta de presentación', 'contact'], 'tarjeta_correo' => ['Envió la tarjeta por correo', 'send'],
        'tarjeta_pdf' => ['Descargó la tarjeta (PDF)', 'contact'], 'tarjeta_png' => ['Descargó la tarjeta (imagen)', 'contact'],
    ];
    $dato = fn ($v) => filled($v) ? $v : null;
@endphp
<x-layout titulo="Ficha del cliente" activo="clientes">
<div class="ficha">
    <nav class="ficha-migas" aria-label="Ruta"><a href="{{ route('clientes.index') }}"><x-icono name="arrow-left" class="size-4"/>Clientes</a><span>/</span><span class="truncate">{{ $cliente->nombreCompleto() }}</span></nav>

    {{-- Encabezado --}}
    <section class="ficha-hero">
        <div class="ficha-foto">
            @if($cliente->tieneFoto())
                <img src="{{ route('clientes.foto', $cliente) }}" alt="Foto de {{ $cliente->nombreCompleto() }}">
            @else
                <span class="ficha-foto-vacia">{{ mb_strtoupper(mb_substr($cliente->primer_nombre, 0, 1).mb_substr($cliente->primer_apellido, 0, 1)) }}<small>Sin foto</small></span>
            @endif
        </div>
        <div class="ficha-id">
            <div class="ficha-titulo">
                <h1>{{ $cliente->nombreCompleto() }}</h1>
                <span @class(['cli-badge', 'verde' => $cliente->activo, 'rojo' => !$cliente->activo])>{{ $cliente->activo ? 'Ficha activa' : 'En mantenimiento' }}</span>
                @if($cuenta)
                    @if(!$cuenta->activo)<span class="cli-badge rojo">Cuenta desactivada</span>
                    @elseif($cuenta->verificado())<span class="cli-badge morado"><x-icono name="badge-check" class="size-3"/>Usuario registrado</span>
                    @else<span class="cli-badge ambar">Cuenta sin verificar</span>@endif
                @endif
            </div>
            <p class="ficha-linea">{{ $cliente->datosPais()['bandera'] ?? '' }} {{ $cliente->tipoDocumentoLegible() }} · <span class="font-mono">{{ $cliente->documentoFormateado() }}</span></p>
            <p class="ficha-linea">
                @if($cliente->profesion)<strong>{{ $cliente->profesion }}</strong> · @endif
                @if($cliente->edad()){{ $cliente->edad() }} años · @endif
                @if($pn){{ \App\Support\Pais::banderaDe($pn) }} Nació en {{ $cliente->nombrePaisNacimiento() }}@endif
                @if($cliente->nacionalidad) · {{ $cliente->nacionalidad }}@endif
            </p>
            <div class="ficha-contacto">
                @if($tel)
                    @if($waNegocio)
                        <a href="{{ route('whatsapp.index', ['cliente' => $cliente->id]) }}" class="ficha-chip verde" title="Escribir desde el WhatsApp del negocio"><x-icono name="message-circle" class="size-4"/>WhatsApp</a>
                    @else
                        <a href="https://wa.me/{{ $codTel }}{{ $tel }}" target="_blank" rel="noopener" class="ficha-chip verde"><x-icono name="message-circle" class="size-4"/>WhatsApp</a>
                    @endif
                    <a href="tel:+{{ $codTel }}{{ $tel }}" class="ficha-chip"><x-icono name="phone" class="size-4"/>{{ $cliente->telefono }}</a>
                @endif
                @if($cliente->correo)
                    <a href="mailto:{{ $cliente->correo }}" class="ficha-chip"><x-icono name="mail" class="size-4"/><span class="truncate max-w-[16rem]">{{ $cliente->correo }}</span></a>
                    <button type="button" class="ficha-chip" onclick="jzCopiar(@js($cliente->correo), 'Correo')" aria-label="Copiar correo" title="Copiar correo"><x-icono name="copy" class="size-4"/></button>
                @endif
            </div>
            <p class="ficha-meta">
                @if($yo->esAdmin())Negocio: <strong>{{ $cliente->cybers->pluck('nombre')->implode(', ') ?: 'ninguno' }}</strong> · @endif
                Registrado el {{ $cliente->created_at?->format('d/m/Y') }}@if($cliente->creador) por {{ $cliente->creador->usuario }}@endif
                @if($cliente->updated_at && $cliente->created_at && $cliente->updated_at->gt($cliente->created_at->copy()->addMinute())) · actualizado {{ $cliente->updated_at->diffForHumans() }}@endif
            </p>
        </div>
        <div class="ficha-acciones">
            @if($puedeEditar)<a href="{{ route('clientes.edit', $cliente) }}" class="btn btn-pri"><x-icono name="pencil" class="size-4"/>Editar</a>@endif
            <a href="#generar-cv" class="btn btn-sec"><x-icono name="file-text" class="size-4"/>Generar CV</a>
            @if($tel && $waNegocio)<button type="button" class="btn btn-sec" data-wa-enviar="cv" data-cliente="{{ $cliente->id }}" data-nombre="{{ $cliente->nombreCompleto() }}" data-telefono="{{ $cliente->telefono }}"><x-icono name="send" class="size-4"/>CV por WhatsApp</button>@endif
            <details class="cli-menu">
                <summary class="btn btn-sec !grid !size-auto !px-3" aria-label="Más acciones"><x-icono name="ellipsis-vertical" class="size-4"/></summary>
                <div class="cli-menu-lista" role="menu">
                    <a role="menuitem" href="{{ route('tarjetas.editar', $cliente) }}"><x-icono name="contact" class="size-4"/>Tarjeta de presentación</a>
                    @if($tel && $waNegocio)
                        <button type="button" role="menuitem" data-wa-enviar="tarjeta" data-cliente="{{ $cliente->id }}" data-nombre="{{ $cliente->nombreCompleto() }}" data-telefono="{{ $cliente->telefono }}"><x-icono name="send" class="size-4"/>Tarjeta por WhatsApp</button>
                        <a role="menuitem" href="{{ route('whatsapp.index', ['cliente' => $cliente->id]) }}"><x-icono name="message-circle" class="size-4"/>Chat de WhatsApp</a>
                    @endif
                    <a role="menuitem" href="{{ route('fotos.index', ['cliente' => $cliente->id]) }}"><x-icono name="camera" class="size-4"/>Fotos carné</a>
                    @if($yo->tienePermiso('pos.vender'))<a role="menuitem" href="{{ route('pos.vender', ['cliente' => $cliente->id]) }}"><x-icono name="banknote" class="size-4"/>Cobrar</a>@endif
                    @if($yo->esAdmin() || ($yo->esEncargado() && ($yo->tienePermiso('clientes.acceso') || $yo->tienePermiso('clientes.permisos'))))<a role="menuitem" href="{{ route('clientes.acceso', $cliente) }}"><x-icono name="shield-check" class="size-4"/>Acceso y permisos del portal</a>@endif
                    @if($yo->esAdmin() && $cuenta)<a role="menuitem" href="{{ route('admin.avisos.index', ['grupo' => 'uno', 'correo' => $cuenta->email]) }}"><x-icono name="megaphone" class="size-4"/>Enviar recordatorio</a>@endif
                    @if($yo->esAdmin())
                        <form method="POST" action="{{ route('clientes.destroy', $cliente) }}" onsubmit="return confBorrar(event)">@csrf @method('DELETE')
                            <button type="submit" role="menuitem" class="!text-red-700"><x-icono name="trash-2" class="size-4 !text-red-500"/>Eliminar del sistema</button>
                        </form>
                    @endif
                </div>
            </details>
        </div>
    </section>

    <nav class="ficha-tabs" aria-label="Secciones de la ficha">
        <a href="#resumen">Resumen</a><a href="#curriculum">Currículum</a><a href="#generar-cv">Generar CV</a><a href="#cuenta">Cuenta</a><a href="#historial">Historial</a>
    </nav>

    <div class="ficha-grid" id="resumen">
        <div class="ficha-col">
            <section class="ficha-panel">
                <h2><x-icono name="id-card" class="size-[18px]"/>Datos personales</h2>
                <dl class="ficha-dl">
                    <div><dt>Fecha de nacimiento</dt><dd>{{ $cliente->fecha_nacimiento?->format('d/m/Y') ?? '—' }}@if($cliente->edad()) <span class="text-gray-400">({{ $cliente->edad() }} años)</span>@endif</dd></div>
                    <div><dt>Sexo</dt><dd>{{ $cliente->sexoLegible() ?? '—' }}</dd></div>
                    <div><dt>País de nacimiento</dt><dd>{{ $pn ? \App\Support\Pais::banderaDe($pn).' ' : '' }}{{ $cliente->nombrePaisNacimiento() ?? '—' }}</dd></div>
                    <div><dt>{{ $cliente->divisionesNacimiento()[0] }} / {{ $cliente->divisionesNacimiento()[1] }}</dt><dd>{{ $cliente->lugarNacimiento() ?? '—' }}</dd></div>
                    <div><dt>Nacionalidad</dt><dd>{{ $cliente->nacionalidad ?? '—' }}</dd></div>
                    <div><dt>Reside en</dt><dd>{{ $cliente->residenciaLegible() }}</dd></div>
                    <div><dt>Estado civil</dt><dd>{{ $cliente->estado_civil ?? '—' }}</dd></div>
                    <div><dt>Hijos</dt><dd>{{ $cliente->numero_hijos ?? '—' }}</dd></div>
                    <div><dt>{{ $cliente->datosPais()['seguro_largo'] }}</dt><dd>{{ $cliente->inss_nss ?? '—' }}</dd></div>
                    <div><dt>Documento emitido en</dt><dd>{{ $cliente->datosPais()['nombre'] }}</dd></div>
                    @if($cliente->nombre_padre || $cliente->nombre_madre)
                        <div><dt>Padre</dt><dd>{{ $cliente->nombre_padre ?? '—' }}</dd></div>
                        <div><dt>Madre</dt><dd>{{ $cliente->nombre_madre ?? '—' }}</dd></div>
                    @endif
                </dl>
            </section>
            <section class="ficha-panel">
                <h2><x-icono name="phone" class="size-[18px]"/>Contacto</h2>
                <dl class="ficha-dl">
                    <div><dt>Celular</dt><dd>{{ $cliente->celulares() ?? '—' }}</dd></div>
                    <div><dt>Correo</dt><dd class="break-all">{{ $cliente->correo ?? '—' }}</dd></div>
                    <div class="sm:col-span-2"><dt>Dirección</dt><dd>{{ $cliente->direccion ?? '—' }}</dd></div>
                    @foreach($cliente->enlaces() as [$tipo, $texto])
                        <div><dt>{{ ['linkedin' => 'LinkedIn', 'github' => 'GitHub', 'web' => 'Sitio web'][$tipo] }}</dt><dd><a href="https://{{ $texto }}" target="_blank" rel="noopener nofollow" class="text-azul-800 hover:underline break-all">{{ $texto }}</a></dd></div>
                    @endforeach
                </dl>
                @if($cliente->notas)<p class="ficha-notas"><x-icono name="sticky-note" class="size-4"/>{{ $cliente->notas }}</p>@endif
            </section>
        </div>

        <aside class="ficha-col">
            <section class="ficha-panel ficha-avance">
                <div class="ficha-anillo" style="--p: {{ $avance }}" role="img" aria-label="CV completo al {{ $avance }} %"><span>{{ $avance }}<small>%</small></span></div>
                <div>
                    <h2 class="!mb-1">Avance del currículum</h2>
                    <p class="text-sm text-gray-500">{{ $faltan->isEmpty() ? '¡Completo! Tiene todo lo que pide un buen CV.' : 'Le faltan '.$faltan->count().' '.($faltan->count() === 1 ? 'parte' : 'partes').' para un CV completo.' }}</p>
                </div>
                <ul class="ficha-checklist">
                    @foreach($pendientes as [$texto, $hecho, $ancla])
                        <li @class(['hecho' => $hecho])>
                            <x-icono :name="$hecho ? 'circle-check' : 'circle'" class="size-4"/>
                            @if(!$hecho && ($l = $editar($ancla)))<a href="{{ $l }}">{{ $texto }}</a>@else<span>{{ $texto }}</span>@endif
                        </li>
                    @endforeach
                </ul>
            </section>
        </aside>
    </div>

    {{-- Currículum --}}
    <section class="ficha-panel" id="curriculum">
        <h2><x-icono name="briefcase" class="size-[18px]"/>Currículum</h2>
        @if($cliente->perfil_profesional)<p class="ficha-perfil">{{ $cliente->perfil_profesional }}</p>@endif
        <div class="ficha-cv-grid">
            <div>
                <h3><x-icono name="graduation-cap" class="size-4"/>Formación</h3>
                @forelse($cliente->estudios as $e)
                    <p class="ficha-item"><strong>{{ $e->nivelLegible() }}</strong>{{ $e->lineaCv() }}</p>
                @empty<p class="ficha-vacio">Sin estudios registrados.@if($l = $editar('bloque-estudios')) <a href="{{ $l }}">Agregar</a>@endif</p>@endforelse
            </div>
            <div>
                <h3><x-icono name="briefcase" class="size-4"/>Experiencia</h3>
                @forelse($cliente->experiencias as $exp)
                    <p class="ficha-item">{{ $exp->lineaCv() }}</p>
                @empty<p class="ficha-vacio">Sin experiencia registrada.@if($l = $editar('bloque-experiencias')) <a href="{{ $l }}">Agregar</a>@endif</p>@endforelse
            </div>
            <div>
                <h3><x-icono name="languages" class="size-4"/>Idiomas</h3>
                @forelse($cliente->idiomas as $i)
                    <p class="ficha-item"><strong>{{ $i->idioma }}</strong>{{ $i->nivelTexto() }}</p>
                @empty<p class="ficha-vacio">Sin idiomas.@if($l = $editar('bloque-idiomas')) <a href="{{ $l }}">Agregar</a>@endif</p>@endforelse
            </div>
            <div>
                <h3><x-icono name="sparkles" class="size-4"/>Habilidades</h3>
                @if($cliente->habilidades->isNotEmpty())
                    <div class="flex flex-wrap gap-1.5">@foreach($cliente->habilidades as $h)<span class="ficha-tag">{{ $h->habilidad }}</span>@endforeach</div>
                @else<p class="ficha-vacio">Sin habilidades.@if($l = $editar('bloque-habilidades')) <a href="{{ $l }}">Agregar</a>@endif</p>@endif
            </div>
            <div class="lg:col-span-2">
                <h3><x-icono name="contact" class="size-4"/>Referencias</h3>
                @forelse($cliente->referencias as $ref)
                    <p class="ficha-item">{{ $ref->lineaCv() }}</p>
                @empty<p class="ficha-vacio">Sin referencias.@if($l = $editar('bloque-referencias')) <a href="{{ $l }}">Agregar</a>@endif</p>@endforelse
            </div>
        </div>
    </section>

    @include('partials.generador-cv', ['cliente' => $cliente, 'cv' => $cv, 'paletas' => $paletas, 'cyberColores' => $cyberColores])

    <div class="ficha-grid">
        {{-- Cuenta propia --}}
        <section class="ficha-panel" id="cuenta">
            <h2><x-icono name="shield-check" class="size-[18px]"/>Cuenta propia</h2>
            @if($cuenta)
                <dl class="ficha-dl">
                    <div><dt>Usuario</dt><dd class="font-mono">{{ $cuenta->usuario }}</dd></div>
                    <div><dt>Estado</dt><dd>@if($cuenta->activo)<span class="cli-badge verde">Activa</span>@else<span class="cli-badge rojo">Desactivada</span>@endif</dd></div>
                    <div><dt>Correo</dt><dd class="break-all">{{ $cuenta->email }}
                        @if($cuenta->email_verified_at)<span class="cli-badge verde ml-1"><x-icono name="mail-check" class="size-3"/>Verificado</span>
                        @elseif($cuenta->medioVerificado())<span class="cli-badge verde ml-1">Verificado por {{ $cuenta->medioVerificado() }}</span>
                        @else<span class="cli-badge ambar ml-1">Sin verificar</span>@endif</dd></div>
                    <div><dt>Se registró</dt><dd>{{ $cuenta->created_at?->format('d/m/Y h:i A') ?? '—' }}</dd></div>
                    <div><dt>Último ingreso</dt><dd>{{ $cuenta->ultimo_acceso ? $cuenta->ultimo_acceso->format('d/m/Y h:i A').' ('.$cuenta->ultimo_acceso->diffForHumans().')' : 'Nunca ha ingresado' }}</dd></div>
                    <div><dt>Última actividad</dt><dd>{{ $sesiones['ultima']?->diffForHumans() ?? '—' }}@if($sesiones['abiertas']) · <span class="text-emerald-700 font-semibold">{{ $sesiones['abiertas'] }} {{ $sesiones['abiertas'] === 1 ? 'sesión abierta' : 'sesiones abiertas' }}</span>@endif</dd></div>
                    <div class="sm:col-span-2"><dt>Términos y privacidad</dt><dd>{{ $cuenta->terminos_aceptados_en ? 'Aceptados el '.$cuenta->terminos_aceptados_en->format('d/m/Y').($cuenta->terminos_version ? ' (versión '.$cuenta->terminos_version.')' : '') : 'Aún no los acepta' }}</dd></div>
                </dl>
                @if($puedeCuenta)
                <div class="ficha-cuenta-acc">
                    <form method="POST" action="{{ route('clientes.cuenta.estado', $cliente) }}" data-confirmar="{{ $cuenta->activo ? '¿Desactivar la cuenta? No podrá ingresar y se cerrarán sus sesiones. Su ficha y su CV no se borran.' : '¿Activar la cuenta? Podrá volver a ingresar.' }}">@csrf @method('PUT')
                        <input type="hidden" name="activo" value="{{ $cuenta->activo ? 0 : 1 }}">
                        <button class="btn {{ $cuenta->activo ? 'btn-danger' : 'btn-pri' }}"><x-icono :name="$cuenta->activo ? 'user-x' : 'circle-check'" class="size-4"/>{{ $cuenta->activo ? 'Desactivar cuenta' : 'Activar cuenta' }}</button>
                    </form>
                    @if($cuenta->activo)
                    <form method="POST" action="{{ route('clientes.cuenta.recuperar', $cliente) }}" data-confirmar="Se enviará a {{ $cuenta->email }} un código para que cree una contraseña nueva. ¿Continuar?">@csrf
                        <button class="btn btn-sec"><x-icono name="key-round" class="size-4"/>Enviar código para cambiar contraseña</button>
                    </form>
                    @endif
                    <form method="POST" action="{{ route('clientes.cuenta.sesiones', $cliente) }}" data-confirmar="Se cerrará su sesión en todos los teléfonos y computadoras. ¿Continuar?">@csrf
                        <button class="btn btn-sec"><x-icono name="log-out" class="size-4"/>Cerrar sus sesiones</button>
                    </form>
                    @if($yo->esAdmin() && !$cuenta->verificado())
                    <form method="POST" action="{{ route('clientes.cuenta.verificar', $cliente) }}" data-confirmar="¿Marcar el correo {{ $cuenta->email }} como verificado? Hágalo solo si confirmó que es de esta persona.">@csrf
                        <button class="btn btn-sec"><x-icono name="mail-check" class="size-4"/>Marcar correo verificado</button>
                    </form>
                    @endif
                </div>
                @endif
            @else
                <p class="ficha-vacio">Esta persona no tiene cuenta propia: su CV lo maneja el negocio.</p>
                @if($yo->esAdmin() || ($yo->esEncargado() && $yo->tienePermiso('clientes.acceso')))
                    <a href="{{ route('clientes.acceso', $cliente) }}" class="btn btn-sec mt-3"><x-icono name="user-plus" class="size-4"/>Crear acceso para que edite su CV</a>
                @endif
            @endif
        </section>

        {{-- Historial --}}
        <section class="ficha-panel" id="historial">
            <h2><x-icono name="history" class="size-[18px]"/>Historial</h2>
            @if($historial->isEmpty())
                <p class="ficha-vacio">Todavía no hay movimientos registrados.</p>
            @else
                <ol class="ficha-historial">
                    @foreach($historial as $h)
                        @php [$txt, $ic] = $acciones[$h->accion] ?? [ucfirst(str_replace('_', ' ', $h->accion)), 'dot']; @endphp
                        <li>
                            <span class="ficha-hist-ic"><x-icono :name="$ic" class="size-3.5"/></span>
                            <div><strong>{{ $txt }}</strong>
                                <small>{{ $h->created_at?->format('d/m/Y h:i A') }} · {{ $h->usuario?->usuario ?? 'Sistema' }}</small></div>
                        </li>
                    @endforeach
                </ol>
            @endif
        </section>
    </div>
</div>

@push('scripts')
<script>
function confBorrar(e){e.preventDefault();Swal.fire({title:'¿Eliminar a esta persona?',text:'Se borra del sistema con todo su CV, fotos y su cuenta. No se puede deshacer.',icon:'warning',showCancelButton:true,confirmButtonColor:'#c0392b',confirmButtonText:'Sí, eliminar',cancelButtonText:'Cancelar'}).then(r=>{if(r.isConfirmed)e.target.submit();});return false;}
document.querySelectorAll('form[data-confirmar]').forEach(f => f.addEventListener('submit', e => {
    if (f.dataset.ok) return;
    e.preventDefault();
    Swal.fire({ title: 'Confirmar', text: f.dataset.confirmar, icon: 'question', showCancelButton: true, confirmButtonText: 'Sí, continuar', cancelButtonText: 'Cancelar', confirmButtonColor: '#0B3C74' })
        .then(r => { if (r.isConfirmed) { f.dataset.ok = '1'; f.requestSubmit(); } });
}));
document.addEventListener('click', e => document.querySelectorAll('.cli-menu[open]').forEach(d => !d.contains(e.target) && d.removeAttribute('open')));
</script>
@endpush
@if($tel && $waNegocio)@include('whatsapp._enviar-documento')@endif
</x-layout>
