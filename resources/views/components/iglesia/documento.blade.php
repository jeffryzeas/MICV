@props(['m', 'ignorar' => null, 'existente' => false])
{{-- Documento con validación en vivo. La cédula ya dice cuándo y dónde nació, así que eso no se pregunta. --}}
@php
    $tipo = old('tipo_documento', $m->exists || $m->tipo_documento ? (string) $m->tipo_documento : 'cedula');
    $pais = old('pais', $m->pais ?: 'NI');
@endphp
<div class="w2 ig-campos" data-doc>
    <x-iglesia.f n="pais" t="País del documento" :v="$pais" :op="collect(\App\Support\Pais::paraJs())->map(fn ($p, $k) => \App\Support\Pais::de($k)['nombre'])->all()" data-doc-pais />
    <x-iglesia.f n="tipo_documento" t="Tipo de documento" :v="$tipo" vacio="Sin documento" :op="\App\Support\Pais::de($pais)['documentos']" data-doc-tipo />
    <div class="w2 min-w-0" data-doc-caja>
        <x-iglesia.f n="numero_documento" t="Número" :v="$m->documentoFormateado()" autocomplete="off" autocapitalize="characters" placeholder="Ej: 001-150890-0001P" data-doc-numero data-ignorar="{{ $ignorar ?? $m->id }}" :data-usar-existente="$existente" />
        <p class="mt-1 text-xs text-gray-500" data-doc-ayuda></p>
        <div class="live-status" data-doc-estado role="status" aria-live="polite"></div>
    </div>
    <p class="w2 ig-dicho" data-doc-sin hidden><x-icono name="id-card" /><span>No hace falta documento: el sistema le asigna un código propio de la iglesia{{ $m->codigo ? ' ('.$m->codigo.')' : '' }}.</span></p>
    <x-iglesia.f n="fecha_nacimiento" t="Fecha de nacimiento" tipo="date" :v="$m->fecha_nacimiento" max="{{ now()->toDateString() }}" data-doc-nace />
    <x-iglesia.f n="lugar_nacimiento" t="Lugar de nacimiento" :v="$m->lugar_nacimiento" placeholder="Ej: Estelí, Estelí" data-doc-nace />
</div>
