@php
    use App\Support\Iglesia;
    $cuentas = Iglesia::esJefe() && auth()->user()->tienePermiso('personal');
@endphp
<x-iglesia.pagina :titulo="$c->nombre" activo="igl-campos" :volver="route('iglesia.campos.index')" volver-a="Campos">
    <x-slot name="acciones"><x-ui.button :href="route('iglesia.campos.edit', $c)" icon="pencil" variant="secondary">Editar</x-ui.button></x-slot>
    <section class="ig-hero"><span class="ig-logo"><x-icono name="map-pinned" class="size-8" /></span><div class="min-w-0"><h2>{{ $c->nombre }}</h2><p>{{ $c->lugar() ?: 'Sin dirección' }}{{ $c->activo ? '' : ' · Inactivo' }}</p>@if($c->horarios || $c->telefono)<p>{{ implode(' · ', array_filter([$c->horarios, $c->telefono])) }}</p>@endif</div></section>
    <div class="ig-kpis">
        @foreach(['activo', 'catecumeno', 'pasivo', 'amigo'] as $e)<a class="ig-kpi" href="{{ route('iglesia.miembros.index', ['campo' => $c->id, 'estado' => $e]) }}"><span>{{ Iglesia::ESTADOS[$e] }}s</span><b>{{ $cuenta[$e] ?? 0 }}</b></a>@endforeach
        <a class="ig-kpi" href="{{ route('iglesia.ninos.index', ['campo' => $c->id]) }}"><span>Niños</span><b>{{ $ninos }}</b></a>
    </div>
    <div class="ig-cols par">
        <div>
            <x-iglesia.caja t="Obrero del campo" icono="user-check" :enlace="route('iglesia.campos.obrero', $c)" :ver="$c->obrero ? 'Cambiar' : 'Registrar'" lista>
                @if($m = $c->obrero)<a class="ig-fila" href="{{ route('iglesia.miembros.show', $m) }}"><x-iglesia.avatar :m="$m" class="size-14 text-base" /><span class="ig-t"><b>{{ $m->nombreCompleto() }}</b><small>{{ $m->g('Obrero', 'Obrera') }} · {{ $m->codigo }}{{ $m->telefono ? ' · '.$m->telefono : '' }}</small></span></a>
                @else<x-iglesia.vacio icono="user-check" t="Sin obrero todavía" :enlace="route('iglesia.campos.obrero', $c)" boton="Registrar obrero" />@endif
            </x-iglesia.caja>
            <x-iglesia.caja t="Membresía del campo" icono="users-round"><div class="flex flex-wrap gap-2"><x-ui.button :href="route('iglesia.miembros.index', ['campo' => $c->id])" variant="secondary" icon="users-round">Ver miembros</x-ui.button><x-ui.button :href="route('iglesia.miembros.elegir', ['campo' => $c->id])" icon="user-plus">Registrar en este campo</x-ui.button></div></x-iglesia.caja>
            <x-iglesia.caja t="Directivas" icono="network" lista :enlace="Iglesia::puede('igl_directivas') ? route('iglesia.directivas.index', ['campo' => $c->id]) : null">@forelse($c->directivas as $d)<a class="ig-fila" href="{{ route('iglesia.directivas.show', $d) }}"><span class="ig-t"><b>{{ $d->nombre }}</b><small>{{ $d->integrantes->count() }} integrantes{{ $d->presidente() ? ' · preside '.$d->presidente()->nombreCompleto() : '' }}</small></span></a>@empty<p class="ig-cuerpo text-sm text-gray-500">Sin directivas.</p>@endforelse</x-iglesia.caja>
        </div>
        <div>
            <x-iglesia.caja t="Usuarios que lo administran" icono="user-cog" nota="Entran con su cuenta y ven solo los datos de este campo.">
                @foreach($c->usuarios as $u)<div class="mb-3 flex items-center gap-3"><span class="min-w-0 flex-1 text-sm"><b class="block">{{ $u->name }}</b><span class="text-gray-500">{{ $u->usuario }}{{ $u->activo ? '' : ' · desactivado' }}</span></span><a class="btn btn-sec !min-h-0 !py-1.5 text-xs" href="{{ route('equipo.editar', $u) }}">Permisos</a><form method="POST" action="{{ route('iglesia.campos.usuario.quitar', [$c, $u]) }}" data-pregunta="¿Quitar a {{ $u->name }} de este campo? Su cuenta quedará desactivada.">@csrf @method('DELETE')<button class="p-2 text-gray-500 hover:text-red-700" aria-label="Quitar"><x-icono name="x" class="size-4" /></button></form></div>@endforeach
                @if($cuentas)
                    @if($disponibles->isNotEmpty())<form method="POST" action="{{ route('iglesia.campos.usuario', $c) }}" class="mb-5 flex flex-wrap items-end gap-3">@csrf<x-iglesia.f n="user_id" t="Asignar a alguien del equipo" vacio="Elija" req :op="$disponibles->pluck('name', 'id')->all()" class="flex-1" /><x-ui.button type="submit" variant="secondary">Asignar</x-ui.button></form>@endif
                    <form method="POST" action="{{ route('iglesia.campos.usuario', $c) }}" class="ig-campos">@csrf
                        <p class="w2 text-sm font-bold">Crear usuario</p>
                        <x-iglesia.f n="name" t="Nombre completo" :v="$c->obrero?->nombreCompleto()" req placeholder="Ej: Marcos Blandón" /><x-iglesia.f n="perfil" t="Qué hará" :op="['obrero' => 'Obrero: todo el campo', 'secretario' => 'Secretario', 'tesorero' => 'Tesorero', 'director' => 'Director de escuela dominical', 'maestro' => 'Maestro de niños']" />
                        <x-iglesia.f n="usuario" t="Usuario" req minlength="3" autocomplete="off" autocapitalize="characters" placeholder="Ej: MARCOS.ROSARIO" /><x-iglesia.f n="email" t="Correo" tipo="email" req placeholder="Ej: marcos@correo.com" />
                        <x-iglesia.f n="password" t="Contraseña" tipo="password" req minlength="8" autocomplete="new-password" /><x-iglesia.f n="password_confirmation" t="Repetir contraseña" tipo="password" req autocomplete="new-password" />
                        <div class="w2"><x-ui.button type="submit" icon="user-plus" class="w-full">Crear usuario</x-ui.button></div></form>
                @endif
            </x-iglesia.caja>
        </div>
    </div>
</x-iglesia.pagina>
