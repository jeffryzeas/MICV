@props(['icono' => 'inbox', 't', 'nota' => null, 'enlace' => null, 'boton' => null])
<div {{ $attributes->class('ig-vacio') }}><x-icono :name="$icono" /><b>{{ $t }}</b>@if($nota)<p>{{ $nota }}</p>@endif @if($enlace)<a href="{{ $enlace }}" class="btn btn-pri">{{ $boton }}</a>@endif</div>
