<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
@php
    $p = $perfil ?? \App\Models\Reciclaje\PerfilNegocio::actual();
    $azul = $p->color_primario ?: '#0B3C74';
    $oro  = $p->color_secundario ?: '#c9971f';
    $grisBorde = '#d9e1ea';
    $grisTexto = '#5a6776';
    $azulSuave = '#eef4fb';
    $logo = \App\Support\Reciclaje::imagenData($p->logo);
    $logoPyme = \App\Support\Reciclaje::imagenData($p->logo_pyme);
    $ot = $despacho->ordenTrabajo;
    $cert = optional($ot)->certificados->first();
    $verif = $despacho->verificacion ?? [];
    $ccod = $cert ? ($cert->codigo ?: ($cert->consecutivo ?: null)) : null;
@endphp
<style>
    @page { margin: 14mm 14mm 16mm 14mm; }
    body { font-family: sans-serif; color:#17212b; font-size:11px; }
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
    .doc-meta { text-align:right; font-size:10.5px; color:#334155; line-height:1.5; }
    .section { margin-top:14px; }
    .section-title { font-size:12.5px; font-weight:bold; color:{{ $azul }}; margin-bottom:7px; }
    .section-line { border-bottom:1px solid {{ $oro }}; width:56px; margin-bottom:9px; }
    table.meta-grid { width:100%; border-collapse:collapse; }
    table.meta-grid td { border:1px solid {{ $grisBorde }}; padding:8px 9px; }
    table.meta-grid td.label { width:22%; background:#f8fafc; color:#425164; font-weight:bold; }
    table.meta-grid td.value { width:28%; font-weight:bold; }
    table.full { width:100%; border-collapse:collapse; }
    table.full th { background:{{ $azul }}; color:#fff; font-size:10.5px; text-align:left; padding:8px 9px; }
    table.full td { border:1px solid {{ $grisBorde }}; padding:9px; font-size:10.8px; vertical-align:top; }
    .chk { text-align:center; width:42px; font-weight:bold; }
    .note-box { border:1px solid {{ $grisBorde }}; background:#fbfcfe; padding:8px 10px; color:#334155; font-size:10.5px; }
    .page-break { page-break-before: always; }
    .sig-table { width:100%; border-collapse:collapse; margin-top:18px; }
    .sig-table td { width:33.33%; padding:0 10px; text-align:center; vertical-align:top; }
    .sig-top { font-weight:bold; font-size:11px; color:#1f2937; margin-bottom:6px; }
    .sig-name { font-size:10.5px; color:#111827; }
    .sig-space { height:28px; }
    .sig-line { border-top:1px solid #111827; height:8px; }
    .sig-lbl { font-size:10px; color:#6b7280; }
</style>
</head>
<body>
<table class="header">
    <tr>
        <td class="logo-l">@if($logo)<img src="{{ $logo }}" style="height:56px; max-width:120px;">@else<div class="ph" style="width:120px;">LOGO EMPRESA</div>@endif</td>
        <td class="brand">
            <div class="brand-name">{{ strtoupper($p->nombre ?? '') }}</div>
            <div class="brand-sub">Proceso de despacho y entrega de producto terminado</div>
        </td>
        <td class="logo-r">@if($logoPyme)<img src="{{ $logoPyme }}" style="height:56px; max-width:100px;">@else<div class="ph" style="width:92px;">LOGO PYME</div>@endif</td>
    </tr>
</table>
<div class="rule1"></div>
<div class="rule2"></div>

<table class="doc-banner">
    <tr>
        <td style="width:70%">
            <div class="doc-title">REGISTRO DE DESPACHO DE ENVASES</div>
            <div class="doc-sub">Documento de control para salida y entrega al cliente</div>
        </td>
        <td style="width:30%" class="doc-meta">
            <b>Código:</b> {{ $despacho->codigo ?? 'FR001' }}<br>
            <b>Versión:</b> 1.0<br>
            <b>Proceso:</b> Despacho de Producto Terminado
        </td>
    </tr>
</table>

<div class="section">
    <div class="section-title">1. Información general</div>
    <div class="section-line"></div>
    <table class="meta-grid">
        <tr>
            <td class="label">N.º de Registro</td><td class="value">{{ $despacho->numero }}</td>
            <td class="label">Fecha</td><td class="value">{{ optional($despacho->fecha)->format('d/m/Y') }}</td>
        </tr>
        <tr>
            <td class="label">Hora de salida</td><td class="value">{{ $despacho->hora_salida ?? '' }}</td>
            <td class="label">Orden de Trabajo</td><td class="value">{{ $ot->numero ?? '' }}</td>
        </tr>
        <tr>
            <td class="label">Factura N.º</td><td class="value">{{ $despacho->factura ?? '' }}</td>
            <td class="label">Orden de compra</td><td class="value">{{ $despacho->orden_compra ?? '' }}</td>
        </tr>
        <tr>
            <td class="label">Cliente</td><td class="value">{{ $despacho->cliente ?? '' }}</td>
            <td class="label">Contacto</td><td class="value">{{ $despacho->contacto ?? '' }}</td>
        </tr>
        <tr>
            <td class="label">Teléfono</td><td class="value">{{ $despacho->telefono ?? '' }}</td>
            <td class="label">Dirección de entrega</td><td class="value">{{ $despacho->direccion_entrega ?? '' }}</td>
        </tr>
    </table>
</div>

<div class="section">
    <div class="section-title">2. Transporte</div>
    <div class="section-line"></div>
    <table class="meta-grid">
        <tr>
            <td class="label">Transportista</td><td class="value">{{ $despacho->transportista ?? '' }}</td>
            <td class="label">Placa del vehículo</td><td class="value">{{ $despacho->placa ?? '' }}</td>
        </tr>
        <tr>
            <td class="label">Conductor</td><td class="value">{{ $despacho->conductor ?? '' }}</td>
            <td class="label">Certificado asociado</td><td class="value">{{ $ccod ?: '—' }}</td>
        </tr>
    </table>
</div>

<div class="page-break"></div>

<table class="header">
    <tr>
        <td class="logo-l">@if($logo)<img src="{{ $logo }}" style="height:52px; max-width:110px;">@else<div class="ph" style="width:110px;">LOGO EMPRESA</div>@endif</td>
        <td class="brand"><div class="brand-name" style="font-size:16px;">REGISTRO DE DESPACHO DE ENVASES</div><div class="brand-sub">Continuación del documento</div></td>
        <td class="logo-r">@if($logoPyme)<img src="{{ $logoPyme }}" style="height:52px; max-width:95px;">@else<div class="ph" style="width:90px;">LOGO PYME</div>@endif</td>
    </tr>
</table>
<div class="rule1"></div>
<div class="rule2"></div>

<div class="section">
    <div class="section-title">3. Verificación de calidad antes del despacho</div>
    <div class="section-line"></div>
    <table class="full">
        <tr>
            <th style="width:48%">Requisito</th>
            <th class="chk">Sí</th>
            <th class="chk">No</th>
            <th>Observaciones</th>
        </tr>
        @foreach (\App\Models\Reciclaje\Despacho::listaRequisitos() as $i => $req)
            @php $v = $verif[$i] ?? []; $m = $v['si'] ?? null; @endphp
            <tr>
                <td>{{ $req }}</td>
                <td class="chk">{{ ($m === '1' || $m === 1) ? 'X' : '' }}</td>
                <td class="chk">{{ ($m === '0' || $m === 0) ? 'X' : '' }}</td>
                <td>{{ $v['obs'] ?? '' }}</td>
            </tr>
        @endforeach
    </table>
</div>

<div class="section">
    <div class="section-title">4. Documentos entregados</div>
    <div class="section-line"></div>
    <table class="full">
        <tr><th style="width:76%">Documento</th><th class="chk">Sí</th><th class="chk">No</th></tr>
        <tr>
            <td>Certificado de Reacondicionamiento ({{ $ccod ?: 'CRI' }})</td>
            <td class="chk">{{ $despacho->doc_certificado === true ? 'X' : '' }}</td>
            <td class="chk">{{ $despacho->doc_certificado === false ? 'X' : '' }}</td>
        </tr>
    </table>
    <div class="note-box" style="margin-top:8px;">Este documento respalda la entrega del producto reacondicionado al cliente y su correspondiente verificación previa al despacho.</div>
</div>

<div class="section">
    <div class="section-title">5. Firmas de aprobación</div>
    <div class="section-line"></div>
    <table class="sig-table">
        <tr>
            <td>
                <div class="sig-top">Reciclaje Envases (Gerente)</div>
                <div class="sig-name">Nombre: {{ $despacho->firma_reciclaje ?? '' }}</div>
                <div class="sig-space"></div>
                <div class="sig-line"></div>
                <div class="sig-lbl">Firma</div>
            </td>
            <td>
                <div class="sig-top">Cliente (recibe)</div>
                <div class="sig-name">Nombre: {{ $despacho->firma_cliente ?? '' }}</div>
                <div class="sig-space"></div>
                <div class="sig-line"></div>
                <div class="sig-lbl">Firma</div>
            </td>
            <td>
                <div class="sig-top">Chofer</div>
                <div class="sig-name">Nombre: {{ $despacho->firma_chofer ?? '' }}</div>
                <div class="sig-space"></div>
                <div class="sig-line"></div>
                <div class="sig-lbl">Firma</div>
            </td>
        </tr>
    </table>
</div>
</body>
</html>
