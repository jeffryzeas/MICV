@php
    $azul = $perfil->color_primario ?: '#0B3C74';
    $oro = $perfil->color_secundario ?: '#c9971f';
    $logo = \App\Support\Reciclaje::imagenData($perfil->logo);
    $logoPyme = \App\Support\Reciclaje::imagenData($perfil->logo_pyme);
@endphp
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<style>
    body{font-family:dejavusans,sans-serif;color:#000;font-size:9px;line-height:1.35}
    table{border-collapse:collapse;width:100%}
    .head td{border:0;vertical-align:middle;padding:0 0 5px}
    .brand{font-size:14px;font-weight:bold;color:{{ $azul }}}
    .tag{font-size:7px;color:{{ $oro }};letter-spacing:.6px;font-weight:bold}
    .r1{border-top:3px solid {{ $azul }};margin-top:2px}.r2{border-top:1px solid {{ $oro }};margin-top:2px}
    .title{text-align:center;font-size:16px;font-weight:bold;color:#000;margin:10px 0 1px}
    .sub{text-align:center;font-size:8px;color:#555;margin-bottom:8px}
    .meta td{border:1px solid #aaa;padding:5px 6px}.meta .k{font-size:7px;color:#555;text-transform:uppercase;font-weight:bold}.meta .v{font-size:9px;color:#000;font-weight:bold;margin-top:1px}
    .sec{font-size:10px;font-weight:bold;color:#000;margin:10px 0 4px;border-left:4px solid {{ $azul }};padding:2px 0 2px 6px}
    .sum th,.sum td,.det th,.det td{border:1px solid #999;padding:5px 6px;color:#000}
    .sum th,.det th{background:#f1f5f9;font-size:8px;text-align:left}
    .qty{text-align:right!important;font-size:11px;font-weight:bold}
    .block{margin:7px 0 9px;page-break-inside:avoid}
    .block-title{background:#111;color:#fff;padding:5px 7px;font-weight:bold;font-size:9px}
    .obs{font-size:8px;color:#333;margin-top:3px}
    .state{display:inline-block;border:1px solid #888;padding:2px 5px;font-size:7px;font-weight:bold}
    .note{margin-top:9px;border:1px solid #aaa;background:#fafafa;padding:7px;font-size:8px}
    .footnote{font-size:7.5px;color:#666;margin-top:10px;text-align:center}
</style>
</head>
<body>
<table class="head"><tr>
    <td style="width:55%">
        @if($logo)<img src="{{ $logo }}" style="height:42px;max-width:230px">@else<div class="brand">{{ $perfil->nombre ?? '' }}</div><div class="tag">RECOLECTAMOS · RECICLAMOS · REUTILIZAMOS</div>@endif
    </td>
    <td style="width:45%;text-align:right">
        @if($logoPyme)<img src="{{ $logoPyme }}" style="height:40px;max-width:150px">@else<div style="font-weight:bold;color:{{ $azul }}">PYME</div><div class="tag">ID {{ $perfil->id_pyme ?? '' }}</div>@endif
    </td>
</tr></table>
<div class="r1"></div><div class="r2"></div>

<div class="title">{{ $modo === 'general' ? 'REGISTRO GENERAL DE CARGA - AUDITORÍA' : 'PRODUCTOS CARGADOS' }}</div>
<div class="sub">{{ $carga->titulo }}</div>

<table class="meta">
<tr>
    <td style="width:25%"><div class="k">Código</div><div class="v">{{ $carga->codigo }}</div></td>
    <td style="width:25%"><div class="k">Fecha</div><div class="v">{{ optional($carga->fecha)->format('d/m/Y') }}</div></td>
    <td style="width:25%"><div class="k">Estado</div><div class="v">{{ $carga->estaFinalizada() ? 'FINALIZADA' : 'EN PROCESO' }}</div></td>
    <td style="width:25%"><div class="k">Referencia</div><div class="v">{{ $carga->referencia ?: '—' }}</div></td>
</tr>
</table>

<div class="sec">Productos cargados - total del viaje</div>
<table class="sum">
    <thead><tr><th>Producto</th><th style="width:24%;text-align:right">Cantidad total</th></tr></thead>
    <tbody>
    @forelse($totales as $producto)
        <tr><td><strong>{{ $producto->nombre }}</strong>@if($producto->descripcion)<br><span style="font-size:7.5px;color:#555">{{ $producto->descripcion }}</span>@endif</td><td class="qty">{{ (int) $producto->cantidad_total }}</td></tr>
    @empty
        <tr><td colspan="2" style="text-align:center;color:#666;padding:12px">Sin productos registrados.</td></tr>
    @endforelse
    </tbody>
</table>

@if($modo === 'general')
    <div class="sec">Detalle de carga por bloques de estiba</div>
    @forelse($carga->bloques as $bloque)
        <div class="block">
            <div class="block-title">{{ $bloque->titulo }} · {{ optional($bloque->created_at)->format('d/m/Y H:i') }} · {{ $bloque->creador?->name ?? $bloque->creador?->username ?? 'Sistema' }}</div>
            <table class="det">
                <thead><tr><th>Producto</th><th style="width:15%;text-align:right">Cantidad</th><th style="width:37%">Comentario</th></tr></thead>
                <tbody>
                @forelse($bloque->items as $item)
                    <tr><td><strong>{{ $item->nombre_producto }}</strong></td><td class="qty">{{ $item->cantidad }}</td><td>{{ $item->comentario ?: '—' }}</td></tr>
                @empty
                    <tr><td colspan="3" style="text-align:center;color:#666">Bloque sin productos.</td></tr>
                @endforelse
                </tbody>
            </table>
            @if($bloque->observacion)<div class="obs"><strong>Observación del bloque:</strong> {{ $bloque->observacion }}</div>@endif
        </div>
    @empty
        <div class="note">No existen bloques de estiba registrados.</div>
    @endforelse

    <div class="sec">Trazabilidad del registro</div>
    <table class="meta">
        <tr>
            <td style="width:33%"><div class="k">Creada por</div><div class="v">{{ $carga->creador?->name ?? $carga->creador?->username ?? 'Sistema' }}</div><div style="font-size:7px;color:#555">{{ optional($carga->created_at)->format('d/m/Y H:i') }}</div></td>
            <td style="width:33%"><div class="k">Finalizada por</div><div class="v">{{ $carga->finalizador?->name ?? $carga->finalizador?->username ?? '—' }}</div><div style="font-size:7px;color:#555">{{ optional($carga->finalizado_at)->format('d/m/Y H:i') ?: '—' }}</div></td>
            <td style="width:34%"><div class="k">Última restauración</div><div class="v">{{ $carga->restaurador?->name ?? $carga->restaurador?->username ?? '—' }}</div><div style="font-size:7px;color:#555">{{ optional($carga->restaurado_at)->format('d/m/Y H:i') ?: '—' }}</div></td>
        </tr>
    </table>
@endif

@if($carga->observaciones)<div class="note"><strong>Observaciones generales:</strong> {{ $carga->observaciones }}</div>@endif
<div class="footnote">{{ $perfil->frase_pdf ?? 'Garantizamos trazabilidad en todos nuestros procesos así protegemos la salud y el ambiente' }}</div>
</body>
</html>
