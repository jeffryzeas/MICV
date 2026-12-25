@props(['t', 'icono' => null, 'nota' => null])
{{-- Parte de un formulario: a la izquierda qué es; a la derecha, los campos. --}}
<section {{ $attributes->class('ig-sec') }}>
    <div><h3>@if($icono)<x-icono :name="$icono" />@endif{{ $t }}</h3>@if($nota)<p>{{ $nota }}</p>@endif</div>
    <div class="ig-campos">{{ $slot }}</div>
</section>
