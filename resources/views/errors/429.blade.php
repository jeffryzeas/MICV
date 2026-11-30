@php
    $seg = (int) ($segundosEspera ?? $exception?->getHeaders()['Retry-After'] ?? 60);
    $espera = $seg >= 3600 ? ceil($seg / 3600) . ' hora(s)' : ($seg >= 60 ? ceil($seg / 60) . ' minuto(s)' : $seg . ' segundos');
@endphp
@include('errors._base', ['codigo' => 429, 'icono' => 'hand', 'titulo' => 'Espere antes de volver a intentar', 'mensaje' => 'Esta acción alcanzó su límite temporal. Podrá intentarlo de nuevo en <b>' . e($espera) . '</b>.'])
