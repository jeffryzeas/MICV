@php
    use App\Models\Iglesia\Movimiento;
    use App\Services\Iglesia\Hoja;
    use App\Support\Iglesia;
    $din = fn ($n, $m) => Hoja::dinero($n, $m);
    $dir = Iglesia::directivaFija();
    $q = request()->query();
@endphp
<x-iglesia.pagina titulo="Diezmos, ofrendas y gastos" activo="igl-finanzas">
    <x-slot name="acciones"><x-ui.button :href="route('iglesia.finanzas.exportar', $q)" target="_blank" variant="secondary" icon="file-down">Informe PDF</x-ui.button><x-ui.button :href="route('iglesia.finanzas.exportar', ['formato' => 'excel'] + $q)" variant="secondary" icon="file-spreadsheet">Excel</x-ui.button></x-slot>
    @include('iglesia.finanzas._nav')
    <div class="ig-acciones">
        @unless($dir)<a class="ig-accion" href="{{ route('iglesia.finanzas.create', ['clase' => 'ingresos', 'tipo' => 'diezmo']) }}"><span class="ig-ic" style="--c:#8a6512"><x-icono name="landmark" /></span>Diezmo</a>@endunless
        <a class="ig-accion" href="{{ route('iglesia.finanzas.create', ['clase' => 'ingresos', 'tipo' => 'ofrenda']) }}"><span class="ig-ic" style="--c:#0f7a4d"><x-icono name="hand-coins" /></span>Ofrenda</a>
        <a class="ig-accion" href="{{ route('iglesia.finanzas.create', ['clase' => 'ingresos', 'tipo' => 'donacion']) }}"><span class="ig-ic" style="--c:#0f7a4d"><x-icono name="heart-handshake" /></span>Donación</a>
        <a class="ig-accion" href="{{ route('iglesia.finanzas.create', 'materiales') }}"><span class="ig-ic" style="--c:#6b4fa3"><x-icono name="package" /></span>Donación material</a>
        <a class="ig-accion" href="{{ route('iglesia.finanzas.create', 'gastos') }}"><span class="ig-ic" style="--c:#a8431f"><x-icono name="shopping-cart" /></span>Compra o gasto</a>
        @unless($dir)<a class="ig-accion" href="{{ route('iglesia.finanzas.create', 'entregas') }}"><span class="ig-ic"><x-icono name="landmark" /></span>Pastor o presbiterio</a>@endunless
    </div>

    <x-iglesia.caja t="Dinero que hay ahora" icono="wallet" nota="El diezmo es del pastor y no se puede gastar en otra cosa. Las donaciones materiales no suman.">
        <div class="space-y-3">
            @foreach($fondos as $mon => $x)
                <div class="ig-kpis">
                    @unless($dir)<div class="ig-kpi fuerte {{ $x['iglesia'] < 0 ? 'mal' : '' }}"><span>Fondo disponible de la iglesia</span><b>{{ $din($x['iglesia'], $mon) }}</b><small>Ofrendas y donaciones en dinero, menos gastos</small></div>
                    <div class="ig-kpi {{ $x['pastor'] < 0 ? 'mal' : '' }}"><span>Diezmos por entregar</span><b>{{ $din($x['pastor'], $mon) }}</b><small>Para el pastor</small></div>@endunless
                    @if($dir || abs($x['directiva']) > 0)<div class="ig-kpi {{ $dir ? 'fuerte' : '' }}"><span>{{ $dir ? 'Dinero de la directiva' : 'En las directivas' }}</span><b>{{ $din($x['directiva'], $mon) }}</b></div>@endif
                    @if(abs($x['recaudo']) > 0)<div class="ig-kpi"><span>Apartado en recaudos</span><b>{{ $din($x['recaudo'], $mon) }}</b></div>@endif
                </div>
            @endforeach
        </div>
    </x-iglesia.caja>

    <x-iglesia.filtros :buscar="false"><x-iglesia.f n="desde" t="Desde" tipo="date" :v="$desde" /><x-iglesia.f n="hasta" t="Hasta" tipo="date" :v="$hasta" /><x-iglesia.campo-select filtro /></x-iglesia.filtros>

    <div class="ig-cols">
        <div><x-iglesia.caja t="Movimientos del período" icono="receipt-text" lista :nota="$desde->format('d/m/Y').' al '.$hasta->format('d/m/Y')">
            @forelse($ultimos as $m)<x-iglesia.mov :m="$m" />@empty<x-iglesia.vacio icono="receipt-text" t="Sin movimientos en estas fechas" />@endforelse
            @if($ultimos->count() === 12)<p class="ig-cuerpo text-sm text-gray-500">Se muestran los 12 últimos. Para ver todos, abra cada lista de arriba.</p>@endif</x-iglesia.caja></div>
        <div>
            @foreach($resumen as $mon => $r)
                <x-iglesia.caja :t="'Entró y salió ('.$mon.')'" icono="chart-column">
                    <div class="mb-3 grid grid-cols-2 gap-3 text-sm"><span>Entró<b class="block text-lg text-emerald-700 dark:text-emerald-300">{{ $din($r['entra'], $mon) }}</b></span><span>Salió<b class="block text-lg text-red-700 dark:text-red-300">{{ $din($r['sale'], $mon) }}</b></span></div>
                    @php($max = max([1, ...array_column($r['tipos'], 'total')]))
                    @foreach($r['tipos'] as $t => $x)<div class="mb-2.5 text-sm"><div class="mb-1 flex justify-between gap-3"><span>{{ Movimiento::TIPOS[$t] ?? $t }} <small class="text-gray-500">({{ $x['n'] }})</small></span><b>{{ $din($x['total'], $mon) }}</b></div><div class="ig-barra !h-2"><i style="width:{{ max(2, round($x['total'] / $max * 100)) }}%{{ isset(Movimiento::SALIDAS[$t]) ? ';background:#b45309' : '' }}"></i></div></div>@endforeach
                    @if($materiales)<p class="mt-3 text-sm text-gray-500">Además hubo {{ $materiales }} {{ $materiales === 1 ? 'donación material' : 'donaciones materiales' }}.</p>@endif
                </x-iglesia.caja>
            @endforeach
            @if($recaudos->isNotEmpty())<x-iglesia.caja t="Recaudos abiertos" icono="piggy-bank" :enlace="route('iglesia.recaudos.index')"><div class="space-y-4">@foreach($recaudos as $x)<a class="block" href="{{ route('iglesia.recaudos.show', $x) }}"><x-iglesia.recaudo :x="$x" :dado="$x->dado ?? 0" /></a>@endforeach</div></x-iglesia.caja>@endif
        </div>
    </div>
</x-iglesia.pagina>
