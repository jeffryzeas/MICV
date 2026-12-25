@php
    use App\Services\Iglesia\Domingo;
    use App\Services\Iglesia\Hoja;
    use App\Support\Iglesia;
    $ve = fn ($m) => Iglesia::puede($m);
    $campo = Iglesia::campoFijo() ? \App\Models\Iglesia\Campo::with('obrero')->find(Iglesia::campoFijo()) : null;
    $logo = $p->logoData();
    $faltaRol = $roles !== null ? array_filter(['privilegio' => 'los privilegios', 'aseo' => 'el rol de aseo'], fn ($k) => !isset($roles[$k]), ARRAY_FILTER_USE_KEY) : [];
    $max = $cultos?->max(fn ($c) => Domingo::total($c)) ?: 1;
@endphp
<x-iglesia.pagina :titulo="$campo?->nombre ?? $p->nombreIglesia()" activo="igl-inicio">
    <section class="ig-hero">
        @if($logo)<img src="{{ $logo }}" alt="">@else<span class="ig-logo"><x-icono name="church" class="size-8" /></span>@endif
        <div class="min-w-0"><h2>{{ $campo?->nombre ?? $p->nombreIglesia() }}</h2><p>{{ implode(' · ', array_filter([$campo ? 'Campo de '.$p->nombreIglesia() : $p->denominacion, $campo ? $campo->obrero?->nombreCompleto() : ($p->pastor_nombre ? $p->cargoPastor().' '.$p->pastor_nombre : null)])) }}</p>@if($p->lema)<p>{{ $p->lema }}</p>@endif</div>
        <div class="ig-dom"><small>{{ $domingo->isToday() ? 'Hoy es' : 'Próximo' }} domingo</small><b>{{ $domingo->locale('es')->translatedFormat('j \d\e F') }}</b></div>
    </section>

    {{-- Lo que necesita atención --}}
    @if($ve('igl_perfil') && !$p->pastor_id)<a href="{{ route('iglesia.miembros.create', ['como' => 'pastor']) }}" class="ig-dicho"><x-icono name="user-check" /><span class="flex-1"><b>Registre al pastor.</b> Su nombre sale en los certificados, cartas y recibos.</span><x-icono name="chevron-right" /></a>@endif
    @if($faltaRol)<a href="{{ route(isset($faltaRol['privilegio']) ? 'iglesia.privilegios.index' : 'iglesia.aseo.index') }}" class="ig-dicho"><x-icono name="calendar-clock" /><span class="flex-1">Para {{ $domingo->isToday() ? 'hoy' : 'el próximo domingo' }} falta asignar <b>{{ implode(' y ', $faltaRol) }}</b>.</span><x-icono name="chevron-right" /></a>@endif

    <div class="ig-acciones">
        @foreach([['igl_asistencia', 'iglesia.asistencia.create', [], 'clipboard-check', 'Pasar lista', '#1f6fa8'], ['igl_finanzas', 'iglesia.finanzas.create', ['clase' => 'ingresos'], 'hand-coins', 'Diezmo u ofrenda', '#0f7a4d'], ['igl_finanzas', 'iglesia.finanzas.create', ['clase' => 'gastos'], 'shopping-cart', 'Compra o gasto', '#a8431f'], ['igl_miembros', 'iglesia.miembros.elegir', [], 'user-plus', 'Registrar persona', '#0b3c74'], ['igl_roles', 'iglesia.privilegios.index', [], 'mic-vocal', 'Privilegios', '#6b4fa3'], ['igl_roles', 'iglesia.aseo.index', [], 'spray-can', 'Rol de aseo', '#0e7490'], ['igl_documentos', 'iglesia.documentos.index', [], 'award', 'Certificado o carta', '#8a6512'], ['igl_ninos', 'iglesia.ninos.create', [], 'baby', 'Registrar niño', '#9b3b6a']] as [$m, $r, $x, $ic, $t, $col])
            @if($ve($m))<a class="ig-accion" href="{{ route($r, $x) }}"><span class="ig-ic" style="--c:{{ $col }}"><x-icono :name="$ic" /></span>{{ $t }}</a>@endif
        @endforeach
    </div>

    <div class="ig-kpis panel">
        @if($ve('igl_miembros'))@foreach(['activo' => 'Miembros activos', 'catecumeno' => 'Catecúmenos', 'pasivo' => 'Pasivos', 'amigo' => 'Amigos'] as $e => $t)<a href="{{ route('iglesia.miembros.index', ['estado' => $e]) }}" class="ig-kpi {{ $e === 'activo' ? 'fuerte' : '' }}"><span>{{ $t }}</span><b>{{ $estados[$e] ?? 0 }}</b></a>@endforeach @endif
        @if($ninos !== null)<a href="{{ route('iglesia.ninos.index') }}" class="ig-kpi"><span>Niños</span><b>{{ $ninos }}</b></a>@endif
        @if($campos !== null && $campos)<a href="{{ route('iglesia.campos.index') }}" class="ig-kpi"><span>Campos</span><b>{{ $campos }}</b></a>@endif
        @if($fondos)@foreach($fondos as $mon => $x)<a href="{{ route('iglesia.finanzas.index') }}" class="ig-kpi ancho {{ $x['iglesia'] < 0 ? 'mal' : '' }}"><span>Fondo disponible</span><b>{{ Hoja::dinero($x['iglesia'], $mon) }}</b><small>Entró este mes: {{ Hoja::dinero($ingresos[$mon] ?? 0, $mon) }}</small></a>@endforeach @endif
    </div>

    <div class="ig-cols">
        <div>
            @if($cultos !== null && $cultos->isNotEmpty())
                <x-iglesia.caja t="Asistencia de los domingos" icono="chart-column" :enlace="route('iglesia.asistencia.index')"><div class="ig-grafica">@foreach($cultos as $c)<a href="{{ route('iglesia.asistencia.show', $c) }}"><b>{{ Domingo::total($c) }}</b><i style="--h:{{ round(Domingo::total($c) / $max, 3) }}"></i><span>{{ $c->fecha->format('d/m') }}</span></a>@endforeach</div></x-iglesia.caja>
            @endif
            @foreach(['privilegio' => ['Privilegios del domingo', 'mic-vocal', 'iglesia.privilegios.index'], 'aseo' => ['Aseo del domingo', 'spray-can', 'iglesia.aseo.index']] as $k => [$t, $ic, $r])
                @if($rol = $roles[$k] ?? null)<x-iglesia.caja :t="$t" :icono="$ic" :enlace="route($r)"><div class="ig-roles">@foreach($rol->tareas->take(8) as $x)<div class="ig-rol {{ $x->quien() ? '' : 'falta' }}">@if($x->miembro)<x-iglesia.avatar :m="$x->miembro" class="size-10 text-xs" />@endif<span class="min-w-0"><small>{{ $x->tarea }}</small><b>{{ $x->quien() ?: 'Por asignar' }}</b></span></div>@endforeach</div></x-iglesia.caja>@endif
            @endforeach
            @if($ve('igl_miembros'))<x-iglesia.caja t="Lo último en la membresía" icono="history" lista :enlace="route('iglesia.miembros.movimientos')">@forelse($historial as $h)<a href="{{ route('iglesia.miembros.show', $h->miembro) }}" class="ig-fila"><x-iglesia.avatar :m="$h->miembro" class="size-11 text-xs" /><span class="ig-t"><b>{{ $h->miembro->nombreCompleto() }}</b><small>{{ $h->etiqueta() }} · {{ Iglesia::nombreDe($h->miembro) }}</small></span><span class="ig-d">{{ $h->fecha->format('d/m/Y') }}</span></a>@empty<x-iglesia.vacio icono="users-round" t="Empiece por registrar a la congregación" :enlace="route('iglesia.miembros.elegir')" boton="Registrar persona" />@endforelse</x-iglesia.caja>@endif
        </div>
        <div>
            @if($recaudos->isNotEmpty())<x-iglesia.caja t="Recaudos" icono="piggy-bank" :enlace="route('iglesia.recaudos.index')"><div class="space-y-4">@foreach($recaudos as $x)<a class="block" href="{{ route('iglesia.recaudos.show', $x) }}"><x-iglesia.recaudo :x="$x" :dado="$x->dado ?? 0" /></a>@endforeach</div></x-iglesia.caja>@endif
            @if($ausentes->isNotEmpty())<x-iglesia.caja t="Para visitar" icono="heart-handshake" lista :nota="'Faltaron los últimos '.Domingo::FALTAS.' domingos.'">@foreach($ausentes->take(6) as $m)<a class="ig-fila" href="{{ $ve('igl_miembros') ? route('iglesia.miembros.show', $m) : '#' }}"><x-iglesia.avatar :m="$m" class="size-10 text-xs" /><span class="ig-t"><b>{{ $m->nombreCompleto() }}</b><small>{{ $m->telefono ?: 'Sin teléfono' }}</small></span></a>@endforeach</x-iglesia.caja>@endif
            @if($ve('igl_cumpleanos'))<x-iglesia.caja t="Cumpleaños de estos días" icono="cake" lista :enlace="route('iglesia.cumpleanos')">@forelse($cumple as $x)<div class="ig-fila"><x-iglesia.avatar :m="$x->m" class="size-10 text-xs" /><span class="ig-t"><b>{{ $x->m->nombreCompleto() }}</b><small>Cumple {{ $x->cumple }} años</small></span><span class="ig-d"><b>{{ $x->dias === 0 ? '¡Hoy!' : ($x->dias === 1 ? 'Mañana' : 'En '.$x->dias.' días') }}</b></span></div>@empty<p class="ig-cuerpo text-sm text-gray-500">Nadie cumple años en los próximos 7 días.</p>@endforelse</x-iglesia.caja>@endif
            @if($ceremonias->isNotEmpty())<x-iglesia.caja t="Próximas ceremonias" icono="calendar" lista>@foreach($ceremonias as $c)<a class="ig-fila" href="{{ route('iglesia.ceremonias.show', $c) }}"><span class="ig-t"><b>{{ $c->titular() }}</b><small>{{ $c::TIPOS[$c->tipo][0] }}</small></span><span class="ig-d"><b>{{ $c->fecha->format('d/m/Y') }}</b></span></a>@endforeach</x-iglesia.caja>@endif
        </div>
    </div>
</x-iglesia.pagina>
