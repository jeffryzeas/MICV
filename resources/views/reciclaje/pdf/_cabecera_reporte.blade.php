@php
    $p = $perfil ?? \App\Models\Reciclaje\PerfilNegocio::actual();
    $azul = $p->color_primario ?: '#0B3C74';
    $oro = $p->color_secundario ?: '#c9971f';
    $logo = \App\Support\Reciclaje::imagenData($p->logo);
    $logoPyme = \App\Support\Reciclaje::imagenData($p->logo_pyme);
@endphp
<style>
    .rei-encab { width:100%; border-collapse:collapse; margin:0; }
    .rei-encab td { vertical-align:middle; height:58px; border:0; padding:0; }
    .rei-ph { border:1px dashed #cfd6df; color:#9aa6b2; font-size:8px; text-align:center; padding:16px 4px; display:inline-block; }
    .rei-marca { color:{{ $azul }}; font-size:14px; font-weight:bold; line-height:1.15; }
    .rei-marca small { color:{{ $oro }}; display:block; font-size:7px; letter-spacing:.8px; margin-top:3px; }
    .rei-rule1 { border-bottom:2.4px solid {{ $azul }}; margin-top:7px; }
    .rei-rule2 { border-bottom:1px solid {{ $oro }}; margin-top:2px; margin-bottom:9px; }
</style>
<table class="rei-encab">
    <tr>
        <td style="width:50%; text-align:left">
            @if($logo)
                <img src="{{ $logo }}" style="height:52px; max-width:250px">
            @else
                <div class="rei-marca">{{ $p->nombre ?? '' }}<small>RECOLECTAMOS · RECICLAMOS · REUTILIZAMOS</small></div>
            @endif
        </td>
        <td style="width:50%; text-align:right">
            @if($logoPyme)
                <img src="{{ $logoPyme }}" style="height:52px; max-width:160px">
            @else
                <div class="rei-marca" style="text-align:right; font-size:11px">PYME<br><small style="font-size:8px">ID {{ $p->id_pyme ?? '' }}</small></div>
            @endif
        </td>
    </tr>
</table>
<div class="rei-rule1"></div>
<div class="rei-rule2"></div>
