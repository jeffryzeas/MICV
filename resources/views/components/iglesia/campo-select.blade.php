@props(['v' => null, 'filtro' => false, 't' => 'Pertenece a', 'nota' => null])
{{-- A qué iglesia se asigna: la madre o uno de sus campos, siempre por su nombre. --}}
@php($campos = \App\Support\Iglesia::campos())
@php($madre = \App\Support\Iglesia::perfil()->nombreIglesia())
@if($filtro)
    @if($campos->isNotEmpty())<x-iglesia.f n="campo" t="Iglesia" :v="request('campo')" vacio="Todas" :op="[0 => $madre] + $campos->pluck('nombre', 'id')->all()" />@endif
@elseif($campos->isNotEmpty())
    <x-iglesia.f n="campo_id" :t="$t" :v="$v" :vacio="$madre.' (iglesia madre)'" :op="$campos->mapWithKeys(fn ($c) => [$c->id => $c->nombre.' (campo)'])->all()" :nota="$nota" {{ $attributes }} />
@else
    <div {{ $attributes->only('class')->class('min-w-0') }}><p class="label-campo">{{ $t }}</p><p class="ig-dicho"><x-icono name="church" /><b>{{ \App\Support\Iglesia::campoFijo() ? \App\Models\Iglesia\Campo::find(\App\Support\Iglesia::campoFijo())?->nombre : $madre }}</b></p></div>
@endif
