@props(['titulo' => null, 'icono' => null])
<section {{ $attributes->class('bg-white rounded-xl shadow p-4 sm:p-6') }}>
    @if($titulo)
        <h2 class="font-semibold text-azul-950 flex items-center gap-2 mb-4">
            @if($icono)<x-icono :name="$icono" class="size-[18px] text-oro-500" />@endif
            {{ $titulo }}
        </h2>
    @endif
    {{ $slot }}
</section>
