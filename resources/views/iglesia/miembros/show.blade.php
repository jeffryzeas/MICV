@php
    use App\Services\Iglesia\Hoja;
    use App\Support\Iglesia;
    $f = fn ($x) => $x ? $x->format('d/m/Y') : null;
    $ve = fn ($x) => Iglesia::puede($x);
    $jefe = Iglesia::esJefe();
    $esPastor = (int) $p->pastor_id === $m->id;
    $tel = preg_replace('/\D/', '', $m->telefono_codigo.$m->telefono);
    $pasos = [['Aceptó a Cristo', 'heart', $f($m->fecha_conversion) ?? (in_array($m->estado, ['amigo']) ? null : ($m->bautizado_en ? 'Sí' : null))], ['Bautismo en agua', 'droplets', $m->bautizado_en ? $f($m->bautizado_en) : null], ['Espíritu Santo', 'flame', $m->espiritu_santo ? ($f($m->espiritu_santo_en) ?? 'Sí') : null], ['Ingresó', 'log-in', $f($m->fecha_ingreso)]];
@endphp
<x-iglesia.pagina :titulo="$m->nombreCompleto()" activo="igl-miembros" :volver="route('iglesia.miembros.index')" volver-a="Miembros">
    <x-slot name="acciones">
        <x-ui.button :href="route('iglesia.miembros.ficha', $m)" target="_blank" variant="secondary" icon="file-down">Ficha en PDF</x-ui.button>
        <x-ui.button :href="route('iglesia.miembros.edit', $m)" icon="pencil">Editar</x-ui.button>
    </x-slot>

    <section class="ig-ficha">
        <x-iglesia.foto-ficha :m="$m" />
        <div class="ig-n">
            <h2>{{ $m->nombreCompleto() }}</h2>
            <p>{{ Iglesia::nombreDe($m) }}{{ $m->campo_id ? ' (campo)' : '' }} · {{ $m->codigo }}{{ $m->edad() !== null ? ' · '.$m->edad().' años' : '' }}</p>
            <div class="ig-chips"><x-iglesia.estado :e="$m->estado" />@foreach(array_filter(explode(', ', $m->cargosVigentes())) as $c)<span class="igl-estado">{{ $c }}</span>@endforeach</div>
            <div class="ig-atajos">
                @if($tel)<a class="btn btn-sec" href="tel:+{{ $tel }}"><x-icono name="phone" class="size-4" />Llamar</a><a class="btn btn-sec" href="https://wa.me/{{ $tel }}" target="_blank" rel="noopener"><x-icono name="message-circle" class="size-4" />WhatsApp</a>@endif
                @if($ve('igl_finanzas') && !Iglesia::directivaFija())<a class="btn btn-sec" href="{{ route('iglesia.finanzas.create', ['clase' => 'ingresos', 'tipo' => 'diezmo', 'miembro' => $m->id]) }}"><x-icono name="hand-coins" class="size-4" />Anotar diezmo</a>@endif
                @if($ve('igl_ninos') && in_array($m->sexo, ['M', 'F']))<a class="btn btn-sec" href="{{ route('iglesia.ninos.create', ['de' => $m->id]) }}"><x-icono name="baby" class="size-4" />Registrar hijo</a>@endif
                @if($m->cliente_id && auth()->user()->tienePermiso('clientes.ver'))<a class="btn btn-sec" href="{{ route('clientes.show', $m->cliente_id) }}"><x-icono name="file-text" class="size-4" />Su currículum</a>@endif
            </div>
        </div>
    </section>

    <div class="ig-pasos">@foreach($pasos as [$t, $ic, $v])<div class="ig-paso {{ $v ? 'si' : '' }}"><x-icono :name="$ic" />{{ $t }}<b>{{ $v ?? 'Todavía no' }}</b></div>@endforeach
        @if($domingos[1])<div class="ig-paso {{ $domingos[0] / $domingos[1] >= .5 ? 'si' : '' }}"><x-icono name="clipboard-check" />Asistencia (6 meses)<b>{{ $domingos[0] }} de {{ $domingos[1] }} domingos</b></div>@endif</div>

    <div class="ig-cols">
        <div>
            <x-iglesia.caja t="Datos personales" icono="user">
                <dl class="igl-datos">
                    @foreach(['Documento' => $m->numero_documento ? $m->tipoDocumentoLegible().' '.$m->documentoFormateado() : 'Sin documento. Se identifica con el código '.$m->codigo, 'Fecha de nacimiento' => $f($m->fecha_nacimiento), 'Lugar de nacimiento' => $m->lugar_nacimiento, 'Estado civil' => $m->estado_civil, 'Teléfono' => trim($m->telefono ? $m->telefono_codigo.' '.$m->telefono : ''), 'Correo' => $m->correo, 'Profesión u oficio' => $m->profesion, 'Dirección' => implode(', ', array_filter([$m->direccion, $m->municipio, $m->departamento])), 'Viene de' => $m->procedencia, 'Lugar del bautismo' => $m->bautismo_lugar, 'Ministerio o dones' => $m->ministerio] as $k => $v)
                        @if($v)<div><dt>{{ $k }}</dt><dd>{{ $v }}</dd></div>@endif
                    @endforeach
                </dl>
                @if($jefe && $m->notas)<p class="mt-4 whitespace-pre-line rounded-lg bg-amber-50 p-3 text-sm text-amber-900"><b>Notas pastorales</b><br>{{ $m->notas }}</p>@endif
            </x-iglesia.caja>

            @if($m->conyuge || $hijos->isNotEmpty())
                <x-iglesia.caja t="Familia" icono="users" lista>
                    @if($con = $m->conyugeMiembro)
                        <a class="ig-fila" href="{{ route('iglesia.miembros.show', $con) }}"><x-iglesia.avatar :m="$con" class="size-11 text-sm" /><span class="ig-t"><b>{{ $con->nombreCompleto() }}</b><small>{{ $con->g('Esposo', 'Esposa') }} · {{ $con->estadoLegible() }}</small></span></a>
                    @elseif($m->conyuge)
                        <div class="ig-fila"><span class="ig-ic" style="--c:#6b7280"><x-icono name="user-round" /></span><span class="ig-t"><b>{{ $m->conyuge }}</b><small>{{ $m->g('Esposa', 'Esposo') }} · no está en el sistema</small></span><a class="btn btn-sec" href="{{ route('iglesia.miembros.create', ['como' => 'amigo', 'conyuge' => $m->id]) }}">Registrar</a></div>
                    @endif
                    @foreach($hijos as $h)<a class="ig-fila" href="{{ $ve('igl_ninos') ? route('iglesia.ninos.show', $h) : '#' }}"><x-iglesia.avatar :m="$h" nino class="size-11 text-sm" /><span class="ig-t"><b>{{ $h->nombreCompleto() }}</b><small>{{ $h->sexo === 'F' ? 'Hija' : 'Hijo' }}{{ $h->edad() !== null ? ' · '.$h->edad().' años' : '' }}</small></span></a>@endforeach
                </x-iglesia.caja>
            @endif

            <x-iglesia.caja t="Historial" icono="history" :enlace="route('iglesia.miembros.ficha', $m)" ver="Imprimir">
                <ol class="igl-linea">
                    @foreach($m->historial as $h)
                        <li><span class="igl-punto"><x-icono :name="$h->icono()" class="size-4" /></span>
                            <div class="min-w-0 flex-1"><b>{{ $h->etiqueta() }}</b> <time class="text-xs text-gray-500">{{ $f($h->fecha) }}</time>@if($h->estado_antes && $h->estado_antes !== $h->estado_despues)<span class="block text-xs text-gray-500">Pasó de {{ mb_strtolower(Iglesia::ESTADOS[$h->estado_antes] ?? '') }} a {{ mb_strtolower(Iglesia::ESTADOS[$h->estado_despues] ?? '') }}</span>@endif
                                @if($h->detalle && ($h->tipo !== 'nota' || $jefe))<p class="whitespace-pre-line text-sm text-gray-600">{{ $h->detalle }}</p>@endif
                                @if($h->autor)<small class="text-gray-500">Anotó {{ $h->autor->name }}</small>@endif</div>
                            @if($jefe)<form method="POST" action="{{ route('iglesia.miembros.hecho.borrar', [$m, $h->id]) }}" data-pregunta="¿Quitar este hecho del historial?">@csrf @method('DELETE')<button class="p-2 text-gray-500 hover:text-red-700" aria-label="Quitar del historial"><x-icono name="x" class="size-4" /></button></form>@endif
                        </li>
                    @endforeach
                </ol>
            </x-iglesia.caja>
        </div>

        <div>
            <x-iglesia.caja t="Anotar en su historial" icono="pen-line">
                <form method="POST" action="{{ route('iglesia.miembros.hecho', $m) }}" class="space-y-4">@csrf
                    <x-iglesia.f n="tipo" t="¿Qué pasó?" vacio="Elija" req :op="collect(Iglesia::HECHOS)->except(['campo', 'cargo', 'matrimonio', 'ingreso', 'amigo'])->map(fn ($x) => $x[0])->all()" />
                    <x-iglesia.f n="fecha" t="Fecha" tipo="date" :v="now()" req max="{{ now()->toDateString() }}" />
                    <x-iglesia.f n="detalle" t="Detalle" tipo="textarea" filas="2" placeholder="Ej: en el culto de jóvenes, oró el pastor" />
                    <x-ui.button type="submit" icon="save" class="w-full">Guardar</x-ui.button>
                </form>
            </x-iglesia.caja>

            @if($m->cargos->isNotEmpty() || $m->directivas->isNotEmpty() || $servicio->isNotEmpty())
                <x-iglesia.caja t="Servicio" icono="network">
                    <ul class="space-y-2.5 text-sm">
                        @foreach($m->cargos as $c)<li><b>{{ $c->cargo }}</b>{{ $c->campo ? ' de '.$c->campo->nombre : '' }}<small class="block text-gray-500">{{ $f($c->desde) }}{{ $c->hasta ? ' al '.$f($c->hasta) : ' a la fecha' }}</small></li>@endforeach
                        @foreach($m->directivas as $d)<li><b>{{ $d->pivot->cargo }}</b> · {{ $d->nombre }}</li>@endforeach
                        @foreach($servicio as $s)<li><b>{{ $s->tarea }}</b><small class="block text-gray-500">{{ $s->rol->clase === 'aseo' ? 'Aseo' : 'Privilegio' }} del {{ $f($s->rol->fecha) }}</small></li>@endforeach
                    </ul>
                </x-iglesia.caja>
            @endif

            @if($aportes !== null)
                <x-iglesia.caja :t="'Aportes de '.now()->year" icono="hand-coins" :enlace="route('iglesia.finanzas.lista', ['clase' => 'ingresos', 'miembro' => $m->id])" ver="Ver recibos">
                    @forelse($aportes as $a)<div class="flex justify-between border-b border-gray-100 py-2 text-sm last:border-0 dark:border-gray-700"><span>{{ \App\Models\Iglesia\Movimiento::TIPOS[$a->tipo] ?? $a->tipo }}</span><b>{{ Hoja::dinero($a->t, $a->moneda) }}</b></div>@empty<p class="text-sm text-gray-500">Sin aportes este año.</p>@endforelse
                    @if($aportes->isNotEmpty())<x-ui.button :href="route('iglesia.finanzas.exportar', ['clase' => 'ingresos', 'miembro' => $m->id, 'desde' => now()->startOfYear()->toDateString(), 'hasta' => now()->toDateString()])" target="_blank" variant="secondary" icon="file-down" class="mt-3 w-full">Constancia del año</x-ui.button>@endif
                </x-iglesia.caja>
            @endif

            @if($ve('igl_documentos') && $m->estado !== 'amigo')
                <x-iglesia.caja t="Cartas y certificados" icono="award" lista>
                    @foreach($m->documentos as $d)<a href="{{ route('iglesia.documentos.show', $d) }}" class="ig-fila"><span class="ig-t"><b>{{ \App\Services\Iglesia\Emisor::TIPOS[$d->tipo][0] }}</b><small>{{ $d->numero }} · {{ $f($d->fecha) }}{{ $d->anulado_en ? ' · Anulado' : '' }}</small></span></a>@endforeach
                    <div class="ig-cuerpo"><p class="label-campo mb-2">Hacer un documento</p><div class="flex flex-wrap gap-2">@foreach(\App\Services\Iglesia\Emisor::TIPOS as $k => $t)@if($t[2] === 'miembro')<a class="btn btn-sec !min-h-0 !py-1.5 text-xs" href="{{ route('iglesia.documentos.create', ['tipo' => $k, 'miembro_id' => $m->id]) }}">{{ $t[0] }}</a>@endif @endforeach</div></div>
                </x-iglesia.caja>
            @endif

            @if($jefe)
                <div class="space-y-2">
                    @if($ve('igl_perfil') && !$m->campo_id && !$esPastor && $m->estado === 'activo')<form method="POST" action="{{ route('iglesia.miembros.pastor', $m) }}" data-pregunta="¿{{ $m->nombreCompleto() }} es {{ $m->g('el pastor', 'la pastora') }} de la iglesia? Su nombre saldrá en los certificados, cartas y recibos.">@csrf<x-ui.button type="submit" variant="secondary" icon="church" class="w-full">Nombrar {{ $m->g('pastor', 'pastora') }} de la iglesia</x-ui.button></form>@endif
                    <form method="POST" action="{{ route('iglesia.miembros.destroy', $m) }}" data-pregunta="¿Borrar la ficha de {{ $m->nombreCompleto() }}? Si solo dejó de llegar, es mejor pasarlo a pasivo.">@csrf @method('DELETE')<x-ui.button type="submit" variant="danger" icon="trash-2" class="w-full">Borrar ficha</x-ui.button></form>
                </div>
            @endif
        </div>
    </div>
</x-iglesia.pagina>
