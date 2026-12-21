@props(['titulo', 'proceso' => '', 'strip' => [], 'perfil' => null])
{{-- PDF de reciclaje: el diseño «pro» común con el logo, el logo PYME y la frase de la recicladora. --}}
@php
    $p = $perfil ?? \App\Models\Reciclaje\PerfilNegocio::actual();
@endphp
<x-pdf.pro :titulo="$titulo" :proceso="$proceso" :strip="$strip" :nombre="(string) ($p->nombre ?? '')"
    :logo="\App\Support\Reciclaje::imagenData($p->logo ?? null)" :logo2="\App\Support\Reciclaje::imagenData($p->logo_pyme ?? null)" :frase="$p->frase_pdf ?? null">
    {{ $slot }}
</x-pdf.pro>
