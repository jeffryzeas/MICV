<div class="empresa-titulo">{{ strtoupper($perfil->nombre ?? '') }}</div>

<table class="header">
    <tr>
        <td style="width:50%; text-align:left">
            @if($logo)
                <img src="{{ $logo }}" style="height:44px; max-width:230px">
            @else
                <div class="brand">{{ $perfil->nombre ?? '' }}</div>
                <div class="brand-small">RECOLECTAMOS · RECICLAMOS · REUTILIZAMOS</div>
            @endif
        </td>
        <td style="width:50%; text-align:right">
            @if($logoPyme)
                <img src="{{ $logoPyme }}" style="height:42px; max-width:145px">
            @else
                <div class="brand" style="font-size:11pt">PYME</div>
                <div class="brand-small">ID {{ $perfil->id_pyme ?? '' }}</div>
            @endif
        </td>
    </tr>
</table>
<div class="rule1"></div>
<div class="rule2"></div>

<div class="title">INFORME MENSUAL DE ESTAÑONES · RECOLECCIÓN</div>

<table class="topline">
    <tr>
        <td>Período: <strong>{{ ucfirst($informe->periodo->locale('es')->translatedFormat('F Y')) }}</strong></td>
        <td class="code">@if($paginaIndex === 0)Código: {{ $informe->codigo }}@endif</td>
    </tr>
</table>

@if($paginaIndex === 0)
    <table class="meta">
        <tr>
            <td class="k">Informe N.º</td><td><strong>{{ $informe->numeroTexto() }}</strong></td>
            <td class="k">Fecha</td><td>{{ optional($informe->fecha_informe)->format('d/m/Y') }}</td>
            <td class="k">Mes</td><td>{{ ucfirst($informe->periodo->locale('es')->translatedFormat('F Y')) }}</td>
        </tr>
    </table>

    <table class="summary">
        <tr>
            <td><div class="sum-num">{{ $resumen['boletas'] }}</div><div class="sum-label">Boletas</div></td>
            <td><div class="sum-num">{{ $resumen['lineas'] }}</div><div class="sum-label">Líneas</div></td>
            <td><div class="sum-num">{{ number_format($resumen['cantidad'], 0) }}</div><div class="sum-label">Cantidad total</div></td>
            <td><div class="sum-num">{{ $pesoTexto === '' ? '0' : $pesoTexto }}</div><div class="sum-label">Peso registrado</div></td>
        </tr>
    </table>
@endif

<table class="detail">
    <colgroup>
        <col style="width:9%">
        <col style="width:8%">
        <col style="width:18%">
        <col style="width:23%">
        <col style="width:8%">
        <col style="width:8%">
        <col style="width:26%">
    </colgroup>
    <thead>
        <tr>
            <th>N.º Boleta</th>
            <th>Fecha</th>
            <th>Proveedor</th>
            <th>Tipo de envase</th>
            <th class="center">Cantidad</th>
            <th class="center">Peso</th>
            <th>Comentario</th>
        </tr>
    </thead>
    <tbody>
    @forelse($lineasPagina as $localIndex => $linea)
        <tr class="{{ $localIndex % 2 ? 'alt' : '' }}">
            <td><strong>{{ $linea->boleta_numero }}</strong></td>
            <td>{{ optional($linea->boleta_fecha)->format('d/m/Y') }}</td>
            <td>{{ $informe->proveedor_nombre }}</td>
            <td>{{ $linea->tipo_envase }}</td>
            <td class="center"><strong>{{ $linea->cantidad }}</strong></td>
            <td class="center">{{ $linea->peso !== null ? rtrim(rtrim(number_format((float)$linea->peso,2,'.',''),'0'),'.') : '—' }}</td>
            <td class="comment">
                @if($linea->comentario_origen)<span class="comment-origin">{{ $linea->comentario_origen }}</span>@endif
                @if($linea->comentario_origen && $linea->comentario_manual)<br>@endif
                @if($linea->comentario_manual)<span class="comment-manual">{{ $linea->comentario_manual }}</span>@endif
            </td>
        </tr>
    @empty
        <tr><td colspan="7" class="center" style="padding:7mm; color:#64748b">Sin recolecciones registradas durante el mes.</td></tr>
    @endforelse

    @if($paginaIndex === $totalPaginas - 1 && $informe->lineas->isNotEmpty())
        <tr class="total">
            <td colspan="4" style="text-align:right">TOTALES</td>
            <td class="center">{{ number_format($resumen['cantidad'],0) }}</td>
            <td class="center">{{ $pesoTexto === '' ? '0' : $pesoTexto }}</td>
            <td></td>
        </tr>
    @endif
    </tbody>
</table>

@if($paginaIndex === $totalPaginas - 1)
    <table class="authorization">
        <tr>
            <td>
                <div class="auth-name">{{ $informe->aprobado_nombre ?: '' }}</div>
                <div class="auth-line">AUTORIZADO POR</div>
            </td>
        </tr>
    </table>
@endif

