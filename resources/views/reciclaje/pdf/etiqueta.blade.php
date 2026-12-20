<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
@php
    $p = $perfil ?? \App\Models\Reciclaje\PerfilNegocio::actual();
    $azul = $p->color_primario ?: '#0B3C74';
@endphp
<style>
    body { font-family: sans-serif; color:#000; font-size:12px; margin:0; }
    .caja { border:2.5px solid #000; border-radius:8px; padding:10px 12px; }
    .top { border-bottom:1.5px solid #000; padding-bottom:5px; margin-bottom:6px; }
    .r { margin:3px 0; font-size:12px; }
    .k { font-weight:bold; }
    .emp { font-weight:bold; font-size:11px; color:{{ $azul }}; }
    .gcaja { border:2px solid #000; border-radius:6px; text-align:center; margin:8px 0; padding:6px 0; }
    .g { font-size:34px; font-weight:bold; letter-spacing:-1px; }
    .lote { border-top:1.5px solid #000; padding-top:5px; margin-top:6px; font-size:13px; }
    .lote .v { font-weight:bold; }
</style>
</head>
<body>
<div class="caja">
    <div class="top">
        <div class="r"><span class="k">Fecha de Entrega:</span> {{ optional($etiqueta->fecha_entrega)->format('d-m-Y') }}</div>
        <div class="r"><span class="k">Proveedor:</span> {{ $etiqueta->proveedor }}</div>
        <div class="r emp">{{ $etiqueta->empresa ?? strtoupper($p->nombre ?? '') }}</div>
        <div class="r"><span class="k">OT:</span> {{ $etiqueta->codigo_ot ?? ($etiqueta->ordenTrabajo->numero ?? '') }}</div>
    </div>

    <div class="gcaja"><span class="g">{{ $etiqueta->calibre ?? 'BV-0.0mm' }}</span></div>

    <div class="lote"><span class="k">N.º de Lote:</span> <span class="v">{{ $etiqueta->numero_lote }}</span></div>
</div>
</body>
</html>
