@props(['titulo', 'icono' => null, 'separador' => false])
<section {{ $attributes->class(['jz-seccion', 'border-t border-gray-200 pt-5 mt-5' => $separador]) }} data-titulo="{{ $titulo }}">
    <h3 class="text-sm font-bold uppercase text-azul-800 flex items-center gap-2 mb-3">
        {{ $titulo }}
    </h3>
    {{ $slot }}
</section>
