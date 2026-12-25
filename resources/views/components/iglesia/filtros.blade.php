@props(['ej' => 'Buscar', 'oculto' => [], 'limpiar' => null, 'buscar' => true])
{{-- Buscador grande y filtros que se aplican al elegirlos. --}}
@php($hay = collect(request()->query())->except(['page', ...$oculto])->filter(fn ($v) => $v !== null && $v !== '')->isNotEmpty())
<form method="GET" class="ig-filtros" data-auto role="search">
    @foreach($oculto as $o)@if(request()->filled($o))<input type="hidden" name="{{ $o }}" value="{{ request($o) }}">@endif @endforeach
    @if($buscar)<div class="q"><x-icono name="search" /><input type="search" name="q" value="{{ request('q') }}" class="campo" placeholder="{{ $ej }}" aria-label="{{ $ej }}"></div>@endif
    {{ $slot }}
    @if($hay)<a class="ig-limpiar" href="{{ $limpiar ?? url()->current() }}">Quitar filtros</a>@endif
    <noscript><button class="btn btn-pri">Buscar</button></noscript>
</form>
