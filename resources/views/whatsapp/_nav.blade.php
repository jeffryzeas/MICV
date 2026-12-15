{{-- Pestañas del módulo WhatsApp --}}
<nav class="wab-tabs" aria-label="WhatsApp">
    @foreach(['index' => ['Conversaciones', 'messages-square'], 'programados' => ['Programados', 'calendar-clock'], 'plantillas' => ['Plantillas', 'layout-template'], 'conexion' => ['Conexión', 'plug-zap']] as $r => [$t, $ic])
        <a href="{{ route('whatsapp.'.$r) }}" @class(['activo' => request()->routeIs('whatsapp.'.$r)])><x-icono :name="$ic" class="size-4"/>{{ $t }}</a>
    @endforeach
    <span class="wab-estado {{ $cuenta->conectada() ? 'ok' : 'no' }}">
        <span class="wab-punto"></span>{{ $cuenta->conectada() ? ($cuenta->numero ?: 'Vinculado') : 'Sin vincular' }}
    </span>
</nav>
@if(!$cuenta->conectada() && !request()->routeIs('whatsapp.conexion'))
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
        <span class="flex items-center gap-2"><x-icono name="plug-zap" class="size-5"/>El WhatsApp del negocio todavía no está vinculado.</span>
        <a href="{{ route('whatsapp.conexion') }}" class="btn btn-pri">Vincular ahora</a>
    </div>
@endif
