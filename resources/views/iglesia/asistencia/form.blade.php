@php
    use App\Models\Iglesia\Culto;
    use App\Support\Iglesia;
    $grupos = ['activo' => 'Activos', 'catecumeno' => 'Catecúmenos', 'pasivo' => 'Pasivos'];
@endphp
<x-iglesia.pagina titulo="Pasar lista" activo="igl-asistencia" :volver="route('iglesia.asistencia.index')" volver-a="Asistencia">
    <form method="GET" class="ig-filtros" data-auto><x-iglesia.f n="fecha" t="Fecha" tipo="date" :v="$fecha" max="{{ now()->toDateString() }}" /><x-iglesia.f n="tipo" t="Actividad" :v="$tipo" :op="Culto::TIPOS" />@if(Iglesia::campos()->isNotEmpty())<x-iglesia.f n="campo" t="Iglesia" :v="$campo" :vacio="Iglesia::perfil()->nombreIglesia()" :op="Iglesia::campos()->pluck('nombre', 'id')->all()" />@endif</form>
    @if($c->exists)<p class="ig-dicho"><x-icono name="info" /><span>Esta lista ya se guardó. Puede corregirla y volver a guardar.</span></p>@endif
    <form method="POST" action="{{ route('iglesia.asistencia.store') }}" class="space-y-4" data-pasar-lista>@csrf
        <input type="hidden" name="fecha" value="{{ $fecha }}"><input type="hidden" name="tipo" value="{{ $tipo }}"><input type="hidden" name="campo_id" value="{{ $campo }}">
        <div class="ig-conteo" aria-live="polite"><div><b data-c="p">0</b><span>Llegaron</span></div><div><b data-c="v">0</b><span>Visitas</span></div><div><b data-c="a">0</b><span>Amigos</span></div><div><b data-c="t">0</b><span>Total</span></div></div>
        <div class="ig-cols">
            <div>
                <div class="ig-filtros"><div class="q"><x-icono name="search" /><input type="search" class="campo" data-buscar placeholder="Buscar a alguien en la lista" aria-label="Buscar a alguien en la lista"></div></div>
                @foreach($grupos as $e => $t)@php($g = $miembros->where('estado', $e))
                    @if($g->isNotEmpty())<section class="ig-caja"><header><h3>{{ $t }} ({{ $g->count() }})</h3><button type="button" class="btn btn-sec !min-h-0 !py-1.5 text-xs" data-todos-de>Marcar todos</button></header>@foreach($g as $m)<label class="ig-marca"><input type="checkbox" name="m[]" value="{{ $m->id }}" @checked(isset($siM[$m->id]))><x-iglesia.avatar :m="$m" class="size-11 text-xs" /><span class="ig-t"><b>{{ $m->nombreCompleto() }}</b><small>{{ $m->cargosVigentes() ?: $m->codigo }}</small></span><span class="ok"><x-icono name="check" /></span></label>@endforeach</section>@endif
                @endforeach
                @foreach($ninos->groupBy(fn ($n) => $n->clase?->nombre ?? 'Niños sin clase') as $t => $g)<section class="ig-caja"><header><h3><x-icono name="baby" />{{ $t }} ({{ $g->count() }})</h3><button type="button" class="btn btn-sec !min-h-0 !py-1.5 text-xs" data-todos-de>Marcar todos</button></header>@foreach($g as $n)<label class="ig-marca"><input type="checkbox" name="n[]" value="{{ $n->id }}" @checked(isset($siN[$n->id]))><x-iglesia.avatar :m="$n" nino class="size-11 text-xs" /><span class="ig-t"><b>{{ $n->nombreCompleto() }}</b><small>{{ $n->edad() !== null ? $n->edad().' años' : $n->codigo }}</small></span><span class="ok"><x-icono name="check" /></span></label>@endforeach</section>@endforeach
                @if($miembros->isEmpty() && $ninos->isEmpty())<section class="ig-caja"><x-iglesia.vacio icono="users-round" t="Esta iglesia todavía no tiene miembros ni niños registrados" /></section>@endif
            </div>
            <div>
                <x-iglesia.caja t="Visitas y amigos" icono="hand-heart" nota="Solo cuántos llegaron. No hace falta preguntar nombres."><div class="space-y-4">@foreach([['visitas', 'Visitas', 'Hermanos de otras iglesias.'], ['amigos', 'Amigos', 'Personas que todavía no conocen al Señor.']] as [$k, $t, $nota])<div><label class="label-campo" for="n-{{ $k }}">{{ $t }}</label><div class="ig-mas"><button type="button" data-suma="-1" aria-label="Quitar uno a {{ $t }}">−</button><input id="n-{{ $k }}" type="number" name="{{ $k }}" min="0" max="9999" inputmode="numeric" class="campo" value="{{ old($k, $c->$k ?? 0) }}"><button type="button" data-suma="1" aria-label="Sumar uno a {{ $t }}">+</button></div><p class="mt-1 text-xs text-gray-500">{{ $nota }}</p></div>@endforeach</div></x-iglesia.caja>
                <x-iglesia.caja t="Del día" icono="book-open"><div class="space-y-4"><x-iglesia.f n="tema" t="Tema o lección" :v="$c->tema" placeholder="Ej: La fe de Abraham" /><x-iglesia.f n="director" t="Dirigió" :v="$c->director ?? auth()->user()->name" placeholder="Ej: Ruth Castillo" /><x-iglesia.f n="nota" t="Nota" tipo="textarea" filas="2" :v="$c->nota" placeholder="Ej: hubo santa cena" /></div></x-iglesia.caja>
            </div>
        </div>
        <div class="ig-pie !max-w-none"><x-ui.button type="submit" icon="save">Guardar asistencia</x-ui.button></div>
    </form>
</x-iglesia.pagina>
