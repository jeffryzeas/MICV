<x-iglesia.pagina :titulo="$p->nombreIglesia()" activo="igl-inicio" :nota="$p->lema ?: ucfirst(now()->translatedFormat('l j \d\e F \d\e Y'))">
    @php($ve = fn ($m) => \App\Support\Iglesia::puede($m))
    <x-slot name="acciones">
        @if($ve('igl_miembros'))<x-ui.button :href="route('iglesia.miembros.create')" icon="user-plus">Registrar miembro</x-ui.button>@endif
        @if($ve('igl_finanzas'))<x-ui.button :href="route('iglesia.finanzas.index')" variant="secondary" icon="hand-coins">Anotar diezmo u ofrenda</x-ui.button>@endif
    </x-slot>
    @if($campo = \App\Support\Iglesia::campoFijo())<p class="rounded-lg border border-blue-200 bg-blue-50 p-3 text-sm text-blue-900">Usted administra el campo <b>{{ \App\Models\Iglesia\Campo::find($campo)?->nombre }}</b>.</p>@endif
    @if($ve('igl_perfil') && !$p->pastor_nombre)<a href="{{ route('iglesia.perfil') }}" class="flex items-center gap-3 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm font-semibold text-amber-900"><x-icono name="pen-line" class="size-5 shrink-0" /><span>Complete los datos de la iglesia: logo, pastor y firmas. Salen en los certificados, cartas y afiches.</span></a>@endif

    <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
        @if($ve('igl_miembros'))
            @foreach(['activo' => 'Miembros activos', 'catecumeno' => 'Catecúmenos', 'pasivo' => 'Pasivos'] as $e => $t)<a href="{{ route('iglesia.miembros.index', ['estado' => $e]) }}" class="stat-card hover:shadow-md"><span>{{ $t }}</span><strong>{{ $estados[$e] ?? 0 }}</strong></a>@endforeach
        @endif
        @if($ninos !== null)<a href="{{ route('iglesia.ninos.index') }}" class="stat-card hover:shadow-md"><span>Niños</span><strong>{{ $ninos }}</strong></a>@endif
        @if($campos !== null)<a href="{{ route('iglesia.campos.index') }}" class="stat-card hover:shadow-md"><span>Campos</span><strong>{{ $campos }}</strong></a>@endif
        @foreach($ingresos as $mon => $t)<a href="{{ route('iglesia.finanzas.index') }}" class="stat-card hover:shadow-md"><span>Ingresos del mes</span><strong>{{ \App\Services\Iglesia\Hoja::dinero($t, $mon) }}</strong></a>@endforeach
    </div>

    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-6">
        @foreach(\App\Support\Iglesia::MENU as [$mod, , $ruta, $ic, $t])@if($ve($mod))<a href="{{ route($ruta) }}" class="panel !p-4 transition hover:shadow-md"><x-icono :name="$ic" class="mb-2 size-6 text-azul-800" /><span class="block text-sm font-semibold leading-tight">{{ $t }}</span></a>@endif @endforeach
    </div>

    <div class="grid gap-5 lg:grid-cols-2">
        @if($ve('igl_miembros'))<x-ui.panel title="Últimos movimientos" icon="history">
            @forelse($historial as $h)<a href="{{ route('iglesia.miembros.show', $h->miembro) }}" class="flex items-center gap-3 border-b border-gray-100 py-2.5 last:border-0"><x-iglesia.avatar :m="$h->miembro" class="size-9 text-xs" /><span class="min-w-0 flex-1"><b class="block truncate text-sm">{{ $h->miembro->nombreCompleto() }}</b><span class="block text-xs text-gray-500">{{ $h->etiqueta() }}</span></span><time class="shrink-0 text-xs text-gray-500">{{ $h->fecha->format('d/m/Y') }}</time></a>@empty<p class="text-sm text-gray-500">Todavía no hay miembros registrados.</p>@endforelse
        </x-ui.panel>@endif
        <div class="space-y-5">
            @if($ve('igl_cumpleanos'))<x-ui.panel title="Cumpleaños de estos días" icon="cake">
                @forelse($cumple as $x)<div class="flex items-center gap-3 border-b border-gray-100 py-2.5 last:border-0"><x-iglesia.avatar :m="$x->m" class="size-9 text-xs" /><b class="min-w-0 flex-1 truncate text-sm">{{ $x->m->nombreCompleto() }}</b><span class="text-xs {{ $x->dias === 0 ? 'font-bold text-pink-600' : 'text-gray-500' }}">{{ $x->dias === 0 ? '¡Hoy!' : ($x->dias === 1 ? 'Mañana' : 'En '.$x->dias.' días') }}</span></div>@empty<p class="text-sm text-gray-500">Nadie cumple años en los próximos 7 días.</p>@endforelse
            </x-ui.panel>@endif
            @if($ceremonias->isNotEmpty())<x-ui.panel title="Próximas ceremonias" icon="calendar">@foreach($ceremonias as $c)<div class="flex justify-between gap-3 border-b border-gray-100 py-2.5 text-sm last:border-0"><span><b>{{ $c->titular() }}</b><small class="block text-gray-500">{{ $c::TIPOS[$c->tipo][0] }}</small></span><time>{{ $c->fecha->format('d/m/Y') }}</time></div>@endforeach</x-ui.panel>@endif
        </div>
    </div>
</x-iglesia.pagina>
