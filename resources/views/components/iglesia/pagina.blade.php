@props(['titulo' => 'Iglesia', 'activo' => 'igl-inicio', 'nota' => null])
@php($iglesias = auth()->user()?->esAdmin() ? \App\Support\Iglesia::negocios() : collect())
<x-layout :titulo="$titulo" :activo="$activo">
    <div class="igl space-y-5">
        @if($iglesias->count() > 1)
            <label class="panel flex flex-wrap items-center gap-3 !py-3 text-sm"><x-icono name="church" class="size-4 text-azul-800" /><b>Iglesia:</b>
                <select class="campo !w-auto min-w-0 flex-1 sm:flex-none" onchange="location.href=this.value">@foreach($iglesias as $n)<option value="{{ route('iglesia.negocio', $n) }}" @selected(\App\Support\Iglesia::negocioId() === $n->id)>{{ $n->nombre }}</option>@endforeach</select></label>
        @endif
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="min-w-0"><h2 class="page-title break-words">{{ $titulo }}</h2>@if($nota)<p class="mt-1 text-sm text-gray-500">{{ $nota }}</p>@endif</div>
            @isset($acciones)<div class="flex flex-wrap gap-2">{{ $acciones }}</div>@endisset
        </div>
        {{ $slot }}
    </div>
    @push('scripts')<script src="{{ asset('js/iglesia.js') }}?v=1"></script>@endpush
</x-layout>
