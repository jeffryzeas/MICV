@php
    use App\Models\Iglesia\Movimiento;
    use App\Http\Controllers\Iglesia\FinanzasController as F;
    use App\Services\Iglesia\Hoja;
    $q = ['clase' => $clase] + request()->query() + ['desde' => $desde->toDateString(), 'hasta' => $hasta->toDateString()];
    $tipos = $clase === 'ingresos' ? Movimiento::INGRESOS : F::tipos($clase);
@endphp
<x-iglesia.pagina :titulo="$def[0]" activo="igl-finanzas" :nota="$filtroMiembro ? 'Solo de '.$filtroMiembro->nombreCompleto() : null">
    <x-slot name="acciones"><x-ui.button :href="route('iglesia.finanzas.exportar', $q)" target="_blank" variant="secondary" icon="file-down">PDF</x-ui.button><x-ui.button :href="route('iglesia.finanzas.exportar', ['formato' => 'excel'] + $q)" variant="secondary" icon="file-spreadsheet">Excel</x-ui.button><x-ui.button :href="route('iglesia.finanzas.create', array_filter(['clase' => $clase, 'miembro' => request('miembro')]))" icon="plus">{{ $def[1] }}</x-ui.button></x-slot>
    @include('iglesia.finanzas._nav')
    <x-iglesia.filtros ej="Buscar por nombre, número de recibo o concepto" :oculto="['miembro']">
        <x-iglesia.f n="desde" t="Desde" tipo="date" :v="$desde" /><x-iglesia.f n="hasta" t="Hasta" tipo="date" :v="$hasta" />
        @if(count($tipos) > 1)<x-iglesia.f n="tipo" t="Tipo" :v="request('tipo')" vacio="Todos" :op="$tipos" />@endif
        @if($clase === 'gastos')<x-iglesia.f n="categoria" t="En qué" :v="request('categoria')" vacio="Todo" :op="Movimiento::CATEGORIAS" />@endif
        <x-iglesia.campo-select filtro />
        @if($directivas->isNotEmpty() && !\App\Support\Iglesia::directivaFija() && $clase !== 'entregas')<x-iglesia.f n="directiva" t="Directiva" :v="request('directiva')" vacio="Todas" :op="$directivas->pluck('nombre', 'id')->all()" />@endif
    </x-iglesia.filtros>
    <div class="ig-kpis">
        @if($clase !== 'materiales')@foreach($resumen as $mon => $r)<div class="ig-kpi fuerte"><span>Total del período</span><b>{{ Hoja::dinero($clase === 'ingresos' ? $r['entra'] : $r['sale'], $mon) }}</b></div>
            @if(count($r['tipos']) > 1)@foreach(array_slice($r['tipos'], 0, 3, true) as $t => $x)<div class="ig-kpi"><span>{{ Movimiento::TIPOS[$t] ?? $t }}</span><b>{{ Hoja::dinero($x['total'], $mon) }}</b></div>@endforeach @endif @endforeach @endif
        <div class="ig-kpi"><span>Registros</span><b>{{ $n }}</b></div>
    </div>
    <section class="ig-caja">@forelse($movs as $m)<x-iglesia.mov :m="$m" />@empty<x-iglesia.vacio :icono="$def[2]" t="No hay nada en estas fechas" :enlace="route('iglesia.finanzas.create', $clase)" :boton="$def[1]" />@endforelse</section>
    {{ $movs->links() }}
</x-iglesia.pagina>
