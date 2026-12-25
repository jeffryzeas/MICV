@props(['m', 'nino' => false])
@if($m && \App\Support\Archivos::existe($m->foto))
    <img src="{{ route($nino ? 'iglesia.ninos.foto' : 'iglesia.miembros.foto', $m) }}?v={{ $m->updated_at?->timestamp }}" alt="" loading="lazy" {{ $attributes->class('shrink-0 rounded-full object-cover') }}>
@else
    <span {{ $attributes->class('grid shrink-0 place-items-center rounded-full bg-azul-800 font-semibold text-white') }} aria-hidden="true">{{ $m?->iniciales() ?? '?' }}</span>
@endif
