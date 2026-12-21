{{--
    Buscador de productos igual en todo el POS: escribir a mano, pistola lectora (aunque el cursor
    no esté en el campo) o la cámara del celular. Al leer un código, busca de una vez (envía el formulario).
    Uso: <x-pos.buscar :value="request('q')" placeholder="..." />  (dentro de un <form method="GET">)
--}}
@props(['name' => 'q', 'value' => null, 'placeholder' => 'Nombre o código', 'id' => null, 'enviar' => true])
@php $id = $id ?: 'busca-'.$name; @endphp
<div {{ $attributes->class('flex min-w-0 gap-2') }} data-pos-buscar>
    <div class="relative min-w-0 flex-1">
        <x-icono name="scan-barcode" class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-gray-400" />
        <input type="search" id="{{ $id }}" name="{{ $name }}" value="{{ $value }}" maxlength="100" autocomplete="off"
               aria-label="Buscar producto por nombre o código" placeholder="{{ $placeholder }}" class="campo w-full !pl-9" @if($enviar) data-enviar @endif>
    </div>
    <button type="button" class="btn btn-sec shrink-0" data-escanear="#{{ $id }}" @if($enviar) data-escanear-enter @endif title="Escanear con la cámara" aria-label="Escanear el código con la cámara"><x-icono name="camera" class="size-4" /><span class="hidden sm:inline">Cámara</span></button>
</div>
@include('pos._escaner')
@once
<script>
// Pistola lectora en cualquier parte de la pantalla → al buscador; Enter del buscador envía el formulario.
document.addEventListener('DOMContentLoaded', () => {
    const campo = document.querySelector('[data-pos-buscar] input[data-enviar]');
    if (!campo || !window.jzEscaner) return;
    document.addEventListener('keydown', e => {
        if (e.key === 'Enter' && e.target.matches('[data-pos-buscar] input[data-enviar]')) { e.preventDefault(); e.target.form?.requestSubmit(); }
    });
    window.jzEscaner.pistola(codigo => { campo.value = codigo; campo.form?.requestSubmit(); },
        { ignorar: el => el !== campo && el.matches?.('input:not([type=search]), textarea, select') });
});
</script>
@endonce
