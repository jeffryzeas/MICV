<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
@php
    $p = $perfil ?? \App\Models\Reciclaje\PerfilNegocio::actual();
    $azul = $p->color_primario ?: '#0B3C74';
    $oro  = $p->color_secundario ?: '#c9971f';
    $azulSuave = '#eaf1f8';
    $grisBorde = '#d9e1ea';
    $grisTexto = '#5b6776';
    $logo = \App\Support\Reciclaje::imagenData($p->logo);
    $logoPyme = \App\Support\Reciclaje::imagenData($p->logo_pyme);
@endphp
<style>
    @page { margin: 15mm 15mm 17mm 15mm; }
    body { font-family: sans-serif; color:#17212b; font-size:11.5px; }
    .header { width:100%; border-collapse:collapse; margin-bottom:8px; }
    .header td { vertical-align:middle; }
    .logo-box { width:20%; }
    .brand-box { width:60%; text-align:center; }
    .side-box { width:20%; text-align:right; }
    .ph { border:1px dashed #cfd6df; color:#b6bec9; font-size:9px; text-align:center; padding:18px 0; border-radius:6px; display:inline-block; }
    .brand-title { font-size:20px; font-weight:bold; color:{{ $azul }}; letter-spacing:.7px; }
    .brand-sub { font-size:10px; color:{{ $grisTexto }}; margin-top:3px; }
    .doc-title { margin-top:10px; text-align:center; background:{{ $azulSuave }}; color:{{ $azul }}; border:1px solid {{ $grisBorde }}; padding:10px 14px; border-radius:10px; }
    .doc-title .main { font-size:18px; font-weight:bold; letter-spacing:1.2px; }
    .doc-title .sub { font-size:10.5px; color:#49576a; margin-top:4px; }
    .rule1 { border-bottom:2.3px solid {{ $azul }}; margin-top:6px; }
    .rule2 { border-bottom:1px solid {{ $oro }}; margin-top:2px; margin-bottom:12px; }
    .section-title { font-size:12.5px; font-weight:bold; color:{{ $azul }}; margin:18px 0 8px; }
    .section-line { border-bottom:1px solid {{ $oro }}; width:56px; margin-bottom:10px; }
    table.grid { width:100%; border-collapse:collapse; }
    table.grid td, table.grid th { border:1px solid {{ $grisBorde }}; padding:8px 9px; }
    table.grid td.label { width:28%; background:#f8fafc; color:#415064; font-weight:bold; }
    table.grid td.value { font-weight:bold; }
    table.tablex { width:100%; border-collapse:collapse; }
    table.tablex th { background:{{ $azul }}; color:#fff; padding:8px 9px; font-size:11px; text-align:left; }
    table.tablex td { border:1px solid {{ $grisBorde }}; padding:9px; font-size:11.5px; }
    .declare { border:1px solid {{ $grisBorde }}; background:#fbfcfe; padding:12px 13px; line-height:1.75; text-align:justify; }
    .footer-phrase { margin-top:20px; text-align:center; font-size:10.5px; color:{{ $azul }}; font-style:italic; }
    .sig-table { width:100%; border-collapse:collapse; margin-top:46px; }
    .sig-table td { width:33.33%; text-align:center; padding:0 10px; vertical-align:top; }
    .sig-space { height:38px; }
    .sig-line { border-top:1px solid #1f2937; height:8px; }
    .sig-role { font-weight:bold; font-size:11px; color:#374151; }
    .sig-label { font-size:10px; color:#6b7280; margin-top:4px; }
</style>
</head>
<body>
<table class="header">
    <tr>
        <td class="logo-box">
            @if($logo)
                <img src="{{ $logo }}" style="height:58px; max-width:130px;">
            @else
                <div class="ph" style="width:130px;">LOGO EMPRESA</div>
            @endif
        </td>
        <td class="brand-box">
            <div class="brand-title">{{ strtoupper($p->nombre ?? '') }}</div>
            <div class="brand-sub">Documento de control y trazabilidad de reacondicionamiento</div>
        </td>
        <td class="side-box">
            @if($logoPyme)
                <img src="{{ $logoPyme }}" style="height:58px; max-width:110px;">
            @else
                <div class="ph" style="width:100px;">LOGO PYME</div>
            @endif
        </td>
    </tr>
</table>
<div class="rule1"></div>
<div class="rule2"></div>

<div class="doc-title">
    <div class="main">CERTIFICADO DE REACONDICIONAMIENTO</div>
    <div class="sub">Control de producto terminado reacondicionado</div>
</div>

<div class="section-title">Información general</div>
<div class="section-line"></div>
<table class="grid">
    <tr>
        <td class="label">Código</td>
        <td class="value">{{ $certificado->codigo ?? '—' }}</td>
        <td class="label">Consecutivo</td>
        <td class="value">{{ $certificado->consecutivo ?? '—' }}</td>
    </tr>
    <tr>
        <td class="label">Cliente</td>
        <td class="value">{{ $certificado->cliente ?? '—' }}</td>
        <td class="label">Orden de Trabajo</td>
        <td class="value">{{ $certificado->ordenTrabajo->numero ?? '—' }}</td>
    </tr>
    <tr>
        <td class="label">Lote</td>
        <td class="value">{{ $certificado->lote ?? '—' }}</td>
        <td class="label">Fecha de Entrega</td>
        <td class="value">{{ optional($certificado->fecha_entrega)->format('d/m/Y') }}</td>
    </tr>
</table>

<div class="section-title">Detalle del envase</div>
<div class="section-line"></div>
<table class="tablex">
    <tr>
        <th style="width:45%">Tipo de Envase</th>
        <th style="width:30%">Capacidad</th>
        <th style="width:25%">Cantidad</th>
    </tr>
    <tr>
        <td>{{ $certificado->tipo_envase ?? '' }}</td>
        <td>{{ $certificado->capacidad ?? '' }}</td>
        <td>{{ $certificado->cantidad ?? '' }}</td>
    </tr>
</table>

<div class="section-title">Declaración</div>
<div class="section-line"></div>
<div class="declare">
    {{ $certificado->declaracion ?? 'Se certifica que el lote fue reacondicionado conforme a los procedimientos internos y cumple los requisitos de calidad establecidos para su entrega.' }}
</div>

<table class="sig-table">
    <tr>
        <td>
            <div class="sig-space"></div>
            <div class="sig-line"></div>
            <div class="sig-role">Inspector de Calidad</div>
            <div class="sig-label">Firma</div>
        </td>
        <td>
            <div class="sig-space"></div>
            <div class="sig-line"></div>
            <div class="sig-role">Gerente General</div>
            <div class="sig-label">Firma</div>
        </td>
        <td>
            <div class="sig-space"></div>
            <div class="sig-line"></div>
            <div class="sig-role">Recibido por el Cliente</div>
            <div class="sig-label">Firma</div>
        </td>
    </tr>
</table>

<div class="footer-phrase">"{{ $p->frase_pdf ?? 'Garantizamos trazabilidad en todos nuestros procesos así protegemos la salud y el ambiente' }}"</div>
</body>
</html>
