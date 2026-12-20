<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
@php
    $p = $perfil ?? \App\Models\Reciclaje\PerfilNegocio::actual();
    $azul = $p->color_primario ?: '#0B3C74';
    $oro  = $p->color_secundario ?: '#c9971f';
    $grisBorde = '#d9e1ea';
    $grisTexto = '#5b6776';
    $azulSuave = '#eef4fb';
    $servicios = $orden->servicios ?? [];
    $tocadoServ = !empty($servicios);
    $entregar = $orden->cliente_entregar ?? [];
    $equipos = $orden->equipos ?? [];
    $desechos = $orden->desechos ?? [];
    $epp = $orden->epp ?? [];
    $tipos = ['metalico' => 'Tambor Metálico', 'plastico' => 'Tambor Plástico', 'ibc' => 'Tanqueta IBC'];
    $logo = \App\Support\Reciclaje::imagenData($p->logo);
    $logoPyme = \App\Support\Reciclaje::imagenData($p->logo_pyme);
@endphp
<style>
    @page { margin: 14mm 14mm 16mm 14mm; }
    body { font-family: sans-serif; color:#17212b; font-size:10.8px; }
    .header { width:100%; border-collapse:collapse; }
    .header td { vertical-align:middle; }
    .logo-l { width:18%; }
    .brand { width:64%; text-align:center; }
    .logo-r { width:18%; text-align:right; }
    .ph { border:1px dashed #cfd6df; color:#b6bec9; font-size:9px; text-align:center; padding:18px 0; border-radius:6px; display:inline-block; }
    .brand-name { font-size:18px; font-weight:bold; color:{{ $azul }}; letter-spacing:.7px; }
    .brand-sub { font-size:10px; color:{{ $grisTexto }}; margin-top:3px; }
    .rule1 { border-bottom:2.2px solid {{ $azul }}; margin-top:6px; }
    .rule2 { border-bottom:1px solid {{ $oro }}; margin-top:2px; margin-bottom:10px; }
    .doc-banner { width:100%; border-collapse:collapse; margin-bottom:12px; }
    .doc-banner td { border:1px solid {{ $grisBorde }}; background:{{ $azulSuave }}; padding:10px 12px; }
    .doc-title { font-size:17px; font-weight:bold; color:{{ $azul }}; }
    .doc-sub { font-size:10px; color:#475569; margin-top:2px; }
    .doc-meta { text-align:right; font-size:10.5px; color:#334155; line-height:1.55; }
    .section { margin-top:13px; page-break-inside:avoid; }
    .section-title { font-size:12.2px; font-weight:bold; color:{{ $azul }}; margin-bottom:7px; }
    .section-line { border-bottom:1px solid {{ $oro }}; width:56px; margin-bottom:9px; }
    table.meta-grid { width:100%; border-collapse:collapse; }
    table.meta-grid td { border:1px solid {{ $grisBorde }}; padding:7px 8px; vertical-align:top; }
    table.meta-grid td.label { width:22%; background:#f8fafc; color:#425164; font-weight:bold; }
    table.meta-grid td.value { width:28%; font-weight:bold; }
    table.full { width:100%; border-collapse:collapse; }
    table.full th { background:{{ $azul }}; color:#fff; font-size:10.3px; text-align:left; padding:7px 8px; }
    table.full td { border:1px solid {{ $grisBorde }}; padding:8px; font-size:10.6px; vertical-align:top; }
    .inline-checks { font-size:10.7px; line-height:1.85; }
    .sig-table { width:100%; border-collapse:collapse; margin-top:12px; }
    .sig-table td { width:33.33%; padding:0 9px; text-align:center; vertical-align:top; }
    .sig-role { font-weight:bold; font-size:11px; color:#111827; }
    .sig-sub { font-size:9.8px; color:#6b7280; margin-top:3px; }
    .sig-name { font-size:10.5px; color:#111827; margin-top:6px; }
    .sig-space { height:26px; }
    .sig-line { border-top:1px solid #111827; height:8px; }
    .sig-lbl { font-size:10px; color:#6b7280; }
    .note-box { border:1px solid {{ $grisBorde }}; background:#fbfcfe; padding:7px 9px; color:#334155; }
</style>
</head>
<body>
<table class="header">
    <tr>
        <td class="logo-l">@if($logo)<img src="{{ $logo }}" style="height:54px; max-width:120px;">@else<div class="ph" style="width:120px;">LOGO EMPRESA</div>@endif</td>
        <td class="brand">
            <div class="brand-name">{{ strtoupper($p->nombre ?? '') }}</div>
            <div class="brand-sub">Proceso de reacondicionamiento y control operativo</div>
        </td>
        <td class="logo-r">@if($logoPyme)<img src="{{ $logoPyme }}" style="height:54px; max-width:100px;">@else<div class="ph" style="width:95px;">LOGO PYME</div>@endif</td>
    </tr>
</table>
<div class="rule1"></div>
<div class="rule2"></div>

<table class="doc-banner">
    <tr>
        <td style="width:70%">
            <div class="doc-title">ORDEN DE TRABAJO</div>
            <div class="doc-sub">Reacondicionamiento de envases industriales</div>
        </td>
        <td style="width:30%" class="doc-meta">
            <b>Código:</b> {{ $orden->codigo ?? 'OT-001' }}<br>
            <b>N.º Orden:</b> {{ $orden->numero }}<br>
            <b>Fecha:</b> {{ optional($orden->fecha)->format('d/m/Y') }}
        </td>
    </tr>
</table>

<div class="section">
    <div class="section-title">1. Información general</div>
    <div class="section-line"></div>
    <table class="meta-grid">
        <tr>
            <td class="label">Cliente</td><td class="value">{{ $orden->cliente }}</td>
            <td class="label">Contacto</td><td class="value">{{ $orden->contacto ?? '' }}</td>
        </tr>
        <tr>
            <td class="label">Orden de Compra</td><td class="value">{{ $orden->orden_compra ?? '' }}</td>
            <td class="label">Prioridad</td><td class="value">@foreach (['alta'=>'Alta','media'=>'Media','baja'=>'Baja'] as $kk => $vv){{ $orden->prioridad === $kk ? '☑' : '☐' }} {{ $vv }} &nbsp; @endforeach</td>
        </tr>
        <tr>
            <td class="label">Responsable del Proceso</td><td class="value">{{ $orden->responsable ?? '' }}</td>
            <td class="label">Supervisor</td><td class="value">{{ $orden->supervisor ?? '' }}</td>
        </tr>
    </table>
</div>

<div class="section">
    <div class="section-title">2. Información del lote</div>
    <div class="section-line"></div>
    <table class="meta-grid">
        <tr>
            <td class="label">Código del Lote</td><td class="value">{{ $orden->codigo_lote ?? '' }}</td>
            <td class="label">Capacidad</td><td class="value">{{ $orden->capacidad ?? '' }}</td>
        </tr>
        <tr>
            <td class="label">Tipo de Envase</td><td class="value" colspan="3">@foreach ($tipos as $kk => $vv){{ $orden->tipo_envase === $kk ? '☑' : '☐' }} {{ $vv }} &nbsp;&nbsp; @endforeach</td>
        </tr>
        <tr>
            <td class="label">Cant. procedencia</td><td class="value">{{ $orden->cant_procedencia ?? '' }}</td>
            <td class="label">Cant. para procesar</td><td class="value">{{ $orden->cant_procesar ?? '' }}</td>
        </tr>
        <tr>
            <td class="label">Cantidad entregada</td><td class="value">{{ $orden->cantidad ?? '' }}</td>
            <td class="label">Estado</td><td class="value">{{ ucfirst($orden->estado ?? 'pendiente') }}</td>
        </tr>
    </table>
</div>

<div class="section">
    <div class="section-title">3. Cliente entregar</div>
    <div class="section-line"></div>
    <div class="note-box inline-checks">
        @foreach (['Metal','Plásticos','Pichingas','Tanquetas','Cubetas'] as $op)
            {{ in_array($op, $entregar) ? '☑' : '☐' }} {{ $op }} &nbsp;&nbsp;
        @endforeach
    </div>
</div>

<div class="section">
    <div class="section-title">4. Servicios solicitados</div>
    <div class="section-line"></div>
    <table class="full">
        <tr><th style="width:70%">Servicio</th><th style="width:15%">Sí</th><th style="width:15%">No</th></tr>
        @foreach (\App\Models\Reciclaje\OrdenTrabajo::listaServicios() as $s)
            <tr>
                <td>{{ $s }}</td>
                <td style="text-align:center">{{ in_array($s, $servicios) ? 'X' : '' }}</td>
                <td style="text-align:center">{{ ($tocadoServ && !in_array($s, $servicios)) ? 'X' : '' }}</td>
            </tr>
        @endforeach
    </table>
    <div class="note-box" style="margin-top:8px;"><b>Observación:</b> {{ $orden->observacion_servicios ?? '' }}</div>
</div>

<div class="section">
    <div class="section-title">5. Equipo utilizado</div>
    <div class="section-line"></div>
    <table class="full">
        <tr><th style="width:45%">Equipo</th><th>Estado</th></tr>
        @foreach (\App\Models\Reciclaje\OrdenTrabajo::listaEquipos() as $eq)
            @php $val = $equipos[$eq] ?? []; $est = $val['estado'] ?? ''; @endphp
            <tr>
                <td>{{ $eq }}</td>
                <td>{{ $est === 'Bueno' ? '☑' : '☐' }} Bueno &nbsp;&nbsp;&nbsp; {{ $est === 'Requiere mantenimiento' ? '☑' : '☐' }} Requiere mantenimiento</td>
            </tr>
        @endforeach
    </table>
</div>

<div class="section">
    <div class="section-title">6. Parámetros del proceso</div>
    <div class="section-line"></div>
    <table class="meta-grid">
        <tr>
            <td class="label">Hora de inicio</td><td class="value">{{ $orden->hora_inicio ?? '' }}</td>
            <td class="label">Hora de finalización</td><td class="value">{{ $orden->hora_fin ?? '' }}</td>
        </tr>
        <tr>
            <td class="label">Presión de aire</td><td class="value">{{ $orden->presion_aire ?? '' }}</td>
            <td class="label">Pintura utilizada</td><td class="value">{{ $orden->pintura ?? '' }}</td>
        </tr>
        <tr>
            <td class="label">Thinner utilizado</td><td class="value" colspan="3">{{ $orden->thinner ?? '' }}</td>
        </tr>
    </table>
</div>

<div class="section">
    <div class="section-title">7. Desechos generados</div>
    <div class="section-line"></div>
    <table class="full">
        <tr><th style="width:72%">Aspecto Ambiental</th><th>Cantidad</th></tr>
        @foreach (\App\Models\Reciclaje\OrdenTrabajo::listaDesechos() as $d)
            <tr><td>{{ $d }}</td><td>{{ $desechos[$d] ?? '' }}</td></tr>
        @endforeach
    </table>
</div>

<div class="section">
    <div class="section-title">8. Seguridad y salud</div>
    <div class="section-line"></div>
    <div class="note-box inline-checks">
        <b>Uso obligatorio de EPP:</b> &nbsp;
        @foreach (\App\Models\Reciclaje\OrdenTrabajo::listaEpp() as $item)
            {{ in_array($item, $epp) ? '☑' : '☐' }} {{ $item }} &nbsp;&nbsp;
        @endforeach
    </div>
</div>

<div class="section">
    <div class="section-title">9. Aprobaciones</div>
    <div class="section-line"></div>
    <table class="sig-table">
        <tr>
            <td>
                <div class="sig-role">Elaboró</div>
                <div class="sig-sub">Operador de Pintura</div>
                <div class="sig-name">Nombre: {{ $orden->elaboro ?? '' }}</div>
                <div class="sig-space"></div>
                <div class="sig-line"></div>
                <div class="sig-lbl">Firma</div>
            </td>
            <td>
                <div class="sig-role">Revisó</div>
                <div class="sig-sub">Inspector de Calidad</div>
                <div class="sig-name">Nombre: {{ $orden->reviso ?? '' }}</div>
                <div class="sig-space"></div>
                <div class="sig-line"></div>
                <div class="sig-lbl">Firma</div>
            </td>
            <td>
                <div class="sig-role">Aprobó</div>
                <div class="sig-sub">Supervisor de Producción</div>
                <div class="sig-name">Nombre: {{ $orden->aprobo ?? '' }}</div>
                <div class="sig-space"></div>
                <div class="sig-line"></div>
                <div class="sig-lbl">Firma y Sello</div>
            </td>
        </tr>
    </table>
</div>
</body>
</html>
