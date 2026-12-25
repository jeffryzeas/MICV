@php
    use App\Services\Iglesia\Hoja;
    use App\Support\Iglesia;
    $fija = (bool) Iglesia::directivaFija();
    $ve = fn ($x) => Iglesia::puede($x);
    $cuentas = Iglesia::esJefe() && auth()->user()->tienePermiso('personal');
    $pre = $d->presidente();
@endphp
<x-iglesia.pagina :titulo="$d->nombre" activo="igl-directivas" :volver="$fija ? null : route('iglesia.directivas.index')" volver-a="Directivas">
    @unless($fija)<x-slot name="acciones"><x-ui.button :href="route('iglesia.directivas.edit', $d)" icon="pencil" variant="secondary">Editar</x-ui.button></x-slot>
    @endunless
    <section class="ig-hero">
        <span class="ig-logo"><x-icono name="network" class="size-8" /></span>
        <div class="min-w-0"><h2>{{ $d->nombre }}</h2><p>{{ Iglesia::nombreDe($d) }}{{ $d->periodo() ? ' · '.$d->periodo() : '' }}{{ $d->activa ? '' : ' · Terminada' }}</p>@if($d->notas)<p>{{ $d->notas }}</p>@endif</div>
    </section>
    @if($saldos !== null)
        <div class="ig-kpis">
            @forelse($saldos as $mon => $t)<div class="ig-kpi fuerte {{ $t < 0 ? 'mal' : '' }}"><span>Dinero de la directiva</span><b>{{ Hoja::dinero($t, $mon) }}</b></div>@empty<div class="ig-kpi fuerte"><span>Dinero de la directiva</span><b>{{ Hoja::dinero(0, Iglesia::perfil()->moneda) }}</b></div>@endforelse
            <div class="ig-kpi"><span>Integrantes</span><b>{{ $d->integrantes->count() }}</b></div>
            @if($actas !== null)<div class="ig-kpi"><span>Actas</span><b>{{ $actas->count() }}</b></div>@endif
        </div>
    @endif
    <div class="ig-acciones">
        @if($ve('igl_finanzas'))<a class="ig-accion" href="{{ route('iglesia.finanzas.create', ['clase' => 'ingresos', 'tipo' => 'ofrenda_especial', 'directiva' => $d->id]) }}"><span class="ig-ic" style="--c:#0f7a4d"><x-icono name="hand-coins" /></span>Anotar ingreso</a><a class="ig-accion" href="{{ route('iglesia.finanzas.create', ['clase' => 'gastos', 'directiva' => $d->id]) }}"><span class="ig-ic" style="--c:#a8431f"><x-icono name="shopping-cart" /></span>Anotar gasto</a>@endif
        @if($ve('igl_recaudos'))<a class="ig-accion" href="{{ route('iglesia.recaudos.create', ['directiva' => $d->id]) }}"><span class="ig-ic" style="--c:#8a6512"><x-icono name="piggy-bank" /></span>Nuevo recaudo</a>@endif
        @if($ve('igl_actas'))<a class="ig-accion" href="{{ route('iglesia.actas.create', ['directiva' => $d->id]) }}"><span class="ig-ic" style="--c:#6b4fa3"><x-icono name="notebook-pen" /></span>Nueva acta</a>@endif
        @if($ve('igl_documentos'))<a class="ig-accion" href="{{ route('iglesia.documentos.create', ['tipo' => 'carta_campana', 'directiva_id' => $d->id]) }}"><span class="ig-ic"><x-icono name="megaphone" /></span>Carta de campaña</a>@endif
    </div>
    <div class="ig-cols">
        <div>
            <x-iglesia.caja t="Integrantes" icono="users-round" lista>
                @forelse($d->integrantes as $m)
                    <div class="ig-fila"><x-iglesia.avatar :m="$m" class="size-12 text-sm" /><span class="ig-t"><b>{{ $m->nombreCompleto() }}</b><small>{{ $m->pivot->cargo }}{{ $m->telefono ? ' · '.$m->telefono : '' }}</small></span>
                        @unless($fija)<form method="POST" action="{{ route('iglesia.directivas.quitar', [$d, $m]) }}" data-pregunta="¿Quitar a {{ $m->nombreCompleto() }} de la directiva?">@csrf @method('DELETE')<button class="p-2 text-gray-500 hover:text-red-700" aria-label="Quitar a {{ $m->nombreCompleto() }}"><x-icono name="x" class="size-5" /></button></form>@endunless</div>
                @empty<x-iglesia.vacio icono="users-round" t="Todavía no tiene integrantes" />@endforelse
                @unless($fija)
                    <form method="POST" action="{{ route('iglesia.directivas.agregar', $d) }}" class="ig-cuerpo border-t border-gray-200 dark:border-gray-700">@csrf
                        <p class="mb-3 text-sm font-bold">Agregar integrante</p>
                        <div class="ig-campos"><x-iglesia.persona n="miembro_id" t="Miembro" req /><x-iglesia.f n="cargo" t="Cargo" req list="igl-cargos-dir" autocomplete="off" placeholder="Ej: Tesorera" /></div><datalist id="igl-cargos-dir">@foreach(\App\Support\Iglesia::CARGOS_DIRECTIVA as $c)<option value="{{ $c }}">@endforeach</datalist>
                        <div class="mt-3 flex justify-end"><x-ui.button type="submit" icon="plus">Agregar</x-ui.button></div>
                    </form>
                @endunless
            </x-iglesia.caja>
            @if($movs !== null)<x-iglesia.caja t="Últimos movimientos" icono="wallet" lista :enlace="route('iglesia.finanzas.index', $fija ? [] : ['directiva' => $d->id])">@forelse($movs as $m)<x-iglesia.mov :m="$m" />@empty<x-iglesia.vacio icono="wallet" t="Sin dinero registrado" nota="Ofrendas especiales, ventas, colaboraciones y gastos de esta directiva." />@endforelse</x-iglesia.caja>@endif
        </div>
        <div>
            @if($recaudos->isNotEmpty())<x-iglesia.caja t="Recaudos" icono="piggy-bank"><div class="space-y-4">@foreach($recaudos as $x)<a class="block" href="{{ route('iglesia.recaudos.show', $x) }}"><x-iglesia.recaudo :x="$x" :dado="$x->dado ?? 0" /></a>@endforeach</div></x-iglesia.caja>@endif
            @if($actas !== null && $actas->isNotEmpty())<x-iglesia.caja t="Actas" icono="notebook-pen" lista>@foreach($actas as $a)<a class="ig-fila" target="_blank" href="{{ route('iglesia.actas.pdf', $a) }}"><span class="ig-t"><b>{{ $a->titulo }}</b><small>{{ $a->numero }} · {{ $a->fecha->format('d/m/Y') }}</small></span></a>@endforeach</x-iglesia.caja>@endif
            @if($cuentas)
                <x-iglesia.caja t="Usuario del presidente" icono="user-cog" nota="Entra con su cuenta y ve solo esta directiva: integrantes, dinero, recaudos y actas.">
                    @foreach($d->usuarios as $u)
                        <div class="mb-3 flex items-center gap-3"><span class="min-w-0 flex-1 text-sm"><b class="block">{{ $u->name }}</b><span class="text-gray-500">{{ $u->usuario }}{{ $u->activo ? '' : ' · desactivado' }}</span></span><a class="btn btn-sec !min-h-0 !py-1.5 text-xs" href="{{ route('equipo.editar', $u) }}">Permisos</a>
                            <form method="POST" action="{{ route('iglesia.directivas.usuario.quitar', [$d, $u]) }}" data-pregunta="¿Quitarle el acceso a {{ $u->name }}? Su cuenta quedará desactivada.">@csrf @method('DELETE')<button class="p-2 text-gray-500 hover:text-red-700" aria-label="Quitar acceso"><x-icono name="x" class="size-4" /></button></form></div>
                    @endforeach
                    <form method="POST" action="{{ route('iglesia.directivas.usuario', $d) }}" class="space-y-3">@csrf<input type="hidden" name="perfil" value="presidente">
                        <x-iglesia.f n="name" t="Nombre completo" :v="$pre?->nombreCompleto()" req placeholder="Ej: Marta Zelaya" /><x-iglesia.f n="usuario" t="Usuario" req minlength="3" autocomplete="off" autocapitalize="characters" placeholder="Ej: MARTA.JOVENES" /><x-iglesia.f n="email" t="Correo" tipo="email" :v="$pre?->correo" req placeholder="Ej: marta@correo.com" />
                        <x-iglesia.f n="password" t="Contraseña" tipo="password" req minlength="8" autocomplete="new-password" /><x-iglesia.f n="password_confirmation" t="Repetir contraseña" tipo="password" req autocomplete="new-password" />
                        <x-ui.button type="submit" icon="user-plus" class="w-full">Crear usuario</x-ui.button></form>
                </x-iglesia.caja>
            @endif
        </div>
    </div>
</x-iglesia.pagina>
