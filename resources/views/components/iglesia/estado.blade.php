@props(['e'])
<span {{ $attributes->class(['igl-estado', 'igl-e-'.$e]) }}>{{ \App\Support\Iglesia::ESTADOS[$e] ?? $e }}</span>
