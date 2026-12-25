{{-- Secciones del dinero de la iglesia. --}}
<nav class="igl-tabs" aria-label="Finanzas">
    <a href="{{ route('iglesia.finanzas.index') }}" @if(!($clase ?? null)) aria-current="page" @endif>Resumen</a>
    @foreach(\App\Http\Controllers\Iglesia\FinanzasController::CLASES as $k => $x)
        @if(\App\Http\Controllers\Iglesia\FinanzasController::tipos($k))<a href="{{ route('iglesia.finanzas.lista', $k) }}" @if(($clase ?? null) === $k) aria-current="page" @endif>{{ ['ingresos' => 'Diezmos e ingresos', 'gastos' => 'Compras y gastos', 'entregas' => 'Pastor y presbiterio', 'materiales' => 'Donaciones materiales'][$k] }}</a>@endif
    @endforeach
    @if(\App\Support\Iglesia::puede('igl_recaudos'))<a href="{{ route('iglesia.recaudos.index') }}">Recaudos</a>@endif
</nav>
