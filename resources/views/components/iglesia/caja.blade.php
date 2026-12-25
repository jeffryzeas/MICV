@props(['t', 'icono' => null, 'enlace' => null, 'ver' => 'Ver todo', 'nota' => null, 'lista' => false])
<section {{ $attributes->class('ig-caja') }}>
    <header><h3>@if($icono)<x-icono :name="$icono" />@endif{{ $t }}</h3>@if($enlace)<a href="{{ $enlace }}">{{ $ver }}</a>@endif @if($nota)<p>{{ $nota }}</p>@endif</header>
    @if($lista){{ $slot }}@else<div class="ig-cuerpo">{{ $slot }}</div>@endif
</section>
