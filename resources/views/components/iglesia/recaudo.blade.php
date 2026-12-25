@props(['x', 'dado'])
@php($p = $x->porcentaje((float) $dado))
<div class="mb-1.5 flex justify-between gap-3 text-sm"><b class="min-w-0 break-words">{{ $x->nombre }}</b><b>{{ $p }}%</b></div>
<div class="ig-barra" role="progressbar" aria-valuenow="{{ $p }}" aria-valuemin="0" aria-valuemax="100" aria-label="Avance de {{ $x->nombre }}"><i class="{{ $p < 40 ? 'poco' : '' }}" style="width:{{ max(1, $p) }}%"></i></div>
<p class="mt-1.5 text-xs text-gray-500">{{ \App\Services\Iglesia\Hoja::dinero($dado, $x->moneda) }} de {{ \App\Services\Iglesia\Hoja::dinero($x->meta, $x->moneda) }}{{ $x->cerrado_en ? ' · Cerrado' : ($x->hasta ? ' · hasta el '.$x->hasta->format('d/m/Y') : '') }}</p>
