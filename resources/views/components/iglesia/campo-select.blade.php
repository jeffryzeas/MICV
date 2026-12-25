@props(['v' => null, 'filtro' => false])
@php($campos = \App\Support\Iglesia::campos())
@if($campos->isNotEmpty())
    @if($filtro)
        <x-iglesia.f n="campo" t="Campo" :v="request('campo')" vacio="Todos" :op="[0 => 'Solo la iglesia madre'] + $campos->pluck('nombre', 'id')->all()" />
    @else
        <x-iglesia.f n="campo_id" t="Campo" :v="$v" vacio="Iglesia madre" :op="$campos->pluck('nombre', 'id')->all()" {{ $attributes }} />
    @endif
@endif
