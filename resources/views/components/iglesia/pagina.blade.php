@props(['titulo' => 'Iglesia', 'activo' => 'igl-inicio', 'nota' => null, 'volver' => null, 'volverA' => 'Volver'])
@php($iglesias = auth()->user()?->esAdmin() ? \App\Support\Iglesia::negocios() : collect())
<x-layout :titulo="$titulo" :activo="$activo">
    <div class="igl space-y-5">
        @if($iglesias->count() > 1)
            <label class="panel flex flex-wrap items-center gap-3 !py-3 text-sm"><x-icono name="church" class="size-4 text-azul-800" /><b>Iglesia:</b>
                <select class="campo !w-auto min-w-0 flex-1 sm:flex-none" onchange="location.href=this.value">@foreach($iglesias as $n)<option value="{{ route('iglesia.negocio', $n) }}" @selected(\App\Support\Iglesia::negocioId() === $n->id)>{{ $n->nombre }}</option>@endforeach</select></label>
        @endif
        @if($nota || $volver || isset($acciones))
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex min-w-0 flex-wrap items-center gap-3">
                    @if($volver)<x-ui.button :href="$volver" variant="secondary" icon="arrow-left">{{ $volverA }}</x-ui.button>@endif
                    @if($nota)<p class="text-sm text-gray-500">{{ $nota }}</p>@endif
                </div>
                @isset($acciones)<div class="flex flex-wrap gap-2">{{ $acciones }}</div>@endisset
            </div>
        @endif
        {{ $slot }}
    </div>
    @push('scripts')
        <script>window.IGL_DOC = { url: @json(route('iglesia.documento')), paises: @json(\App\Support\Pais::paraJs()), ayuda: @json(\App\Support\Documentos::ayudas()) };</script>
        <script src="{{ asset('js/iglesia.js') }}?v={{ filemtime(public_path('js/iglesia.js')) }}"></script>
    @endpush
</x-layout>
