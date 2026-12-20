<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Informe de desechos</title>
    @include('reciclaje.pdf._estilos')
    <style>
        .resumen { width:100%; margin:8px 0 10px; border-collapse:collapse; }
        .resumen td { border:1px solid #e5e5e5; padding:6px 8px; }
        .resumen .k { color:#555; font-size:9px; text-transform:uppercase; }
        .resumen .v { color:#0B3C74; font-weight:bold; font-size:12px; }
        .nota { font-size:9px; color:#555; }
        table.g th, table.g td { font-size:7.8px; padding:4px; }
        table.g td { word-wrap:break-word; }
    </style>
</head>
<body>
@include('reciclaje.pdf._cabecera_reporte')

<h1>Informe de desechos de envases</h1>
<div class="nota">Período: {{ \Illuminate\Support\Carbon::parse($desde)->format('d/m/Y') }} al {{ \Illuminate\Support\Carbon::parse($hasta)->format('d/m/Y') }}</div>
@if($busqueda !== '' || $tipoResiduo !== '')
    <div class="nota">
        Filtros:
        @if($tipoResiduo !== '') Residuo: <strong>{{ $tipoResiduo }}</strong>@endif
        @if($busqueda !== '') @if($tipoResiduo !== '') · @endif Búsqueda: <strong>{{ $busqueda }}</strong>@endif
    </div>
@endif

<table class="resumen">
    <tr>
        <td style="width:50%"><div class="k">Registros</div><div class="v">{{ $totalRegistros }}</div></td>
        <td style="width:50%"><div class="k">Peso total registrado</div><div class="v">{{ rtrim(rtrim(number_format($pesoTotal, 2, '.', ','), '0'), '.') }} kg</div></td>
    </tr>
</table>

<table class="g">
    <thead>
        <tr>
            <th>Fecha</th>
            <th style="text-align:right">Peso</th>
            <th>Origen</th>
            <th>Tipo estañón</th>
            <th>Tipo de residuo</th>
            <th>Quién sacó</th>
            <th>Nota</th>
        </tr>
    </thead>
    <tbody>
    @forelse($desechos as $d)
        <tr>
            <td>{{ optional($d->fecha)->format('d/m/Y') }}</td>
            <td style="text-align:right">{{ $d->peso !== null ? rtrim(rtrim(number_format((float)$d->peso, 2, '.', ','), '0'), '.') . ' kg' : '—' }}</td>
            <td>{{ $d->origen ?: '—' }}</td>
            <td>{{ $d->tipo_estanon ?: '—' }}</td>
            <td>{{ $d->tipo_residuo ?: '—' }}</td>
            <td>{{ $d->quien_saco ?: '—' }}</td>
            <td>{{ $d->nota ?: '—' }}</td>
        </tr>
    @empty
        <tr><td colspan="7" style="text-align:center;color:#777;padding:16px">No hay registros para los filtros seleccionados.</td></tr>
    @endforelse
    </tbody>
</table>

<div class="lema">Informe generado por el sistema de control de inventario.</div>
</body>
</html>
