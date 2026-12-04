@php
    $acciones = [
        ['url' => route('admin.tiktok.index'), 'label' => 'Cuentas monitoreadas'],
        ['url' => route('admin.tiktok.nuevo'), 'label' => 'Registrar cuenta', 'primary' => true, 'icon' => 'plus'],
    ];
    if (isset($cuenta)) {
        $acciones[] = ['url' => route('admin.tiktok.cuenta', $cuenta), 'label' => 'Captura de la cuenta'];
        $acciones[] = ['url' => route('admin.tiktok.diagnostico', $cuenta), 'label' => 'Diagnóstico de conexión', 'icon' => 'activity'];
        foreach (['mensajes' => 'Comentarios', 'participantes' => 'Participantes', 'salas' => 'Salas y fechas'] as $key => $nombre) {
            $acciones[] = [
                'url' => route('admin.tiktok.auditoria', [$cuenta] + array_merge($parametros ?? [], ['vista' => $key])),
                'label' => $nombre,
            ];
        }
    }
    $acciones[] = ['url' => route('admin.tiktok.telegram.index'), 'label' => 'Notificaciones de Telegram'];
@endphp
<x-module-menu :items="$acciones" label="Acciones de auditoría" />
