@php
    $perfilBoleta = $perfil ?? \App\Models\Reciclaje\PerfilNegocio::actual();
    $modoPdf = $modoPdf ?? false;
    $logoBoleta = null;
    if (!empty($perfilBoleta->logo)) {
        $rutaLogo = \App\Support\Reciclaje::rutaArchivo($perfilBoleta->logo);
        if (file_exists($rutaLogo) && is_file($rutaLogo)) {
            if ($modoPdf) {
                $mime = function_exists('mime_content_type') ? mime_content_type($rutaLogo) : null;
                $mime = $mime ?: 'image/png';
                $logoBoleta = 'data:'.$mime.';base64,'.base64_encode(file_get_contents($rutaLogo));
            } else {
                $logoBoleta = \App\Support\Reciclaje::imagenData($perfilBoleta->logo);
            }
        }
    }

    $marcadoDoc = function ($v) {
        if (is_bool($v)) return $v;
        if (is_numeric($v)) return (int)$v === 1;
        $v = mb_strtolower(trim((string)$v));
        return $v !== '' && !in_array($v, ['0','no','false'], true);
    };

    $tiposDoc = \App\Models\Reciclaje\Boleta::tiposEnvase();
    $guardadosDoc = collect($boleta->detalles ?? [])->values();
    $usadosDoc = [];
    $filasDoc = [];
    foreach ($tiposDoc as $tipoDoc) {
        $idxDoc = null;
        foreach ($guardadosDoc as $kDoc => $gDoc) {
            if (!isset($usadosDoc[$kDoc]) && data_get($gDoc,'item') === $tipoDoc) { $idxDoc = $kDoc; break; }
        }
        if ($idxDoc !== null) {
            $filasDoc[] = $guardadosDoc[$idxDoc];
            $usadosDoc[$idxDoc] = true;
        } else {
            $filasDoc[] = ['item'=>$tipoDoc,'cant'=>null,'entrega'=>false,'recoleccion'=>false,'peso'=>null,'otro'=>null];
        }
    }
    foreach ($guardadosDoc as $kDoc => $gDoc) {
        if (!isset($usadosDoc[$kDoc])) $filasDoc[] = $gDoc;
    }
@endphp

<style>
    .boleta-fisica { font-family:Arial,Helvetica,sans-serif; color:#1f4f8d; background:#fff; width:100%; margin:0 auto; line-height:1.04; }
    .boleta-fisica table { border-spacing:0; }
    .boleta-cab { width:100%; border-collapse:collapse; margin-bottom:3px; }
    .boleta-cab td { border:0; padding:0; vertical-align:top; }
    .boleta-logo-wrap { display:flex; align-items:flex-start; gap:10px; }
    .boleta-logo-box { width:54px; text-align:center; }
    .boleta-logo-box img { width:46px; height:58px; object-fit:contain; display:block; margin:0 auto; }
    .boleta-logo-fallback { width:42px; height:56px; border:2px solid #2f5e99; border-radius:4px; margin:0 auto; position:relative; }
    .boleta-logo-fallback:before { content:''; position:absolute; left:9px; right:9px; top:9px; bottom:9px; border:2px solid #2f5e99; border-radius:999px; }
    .boleta-empresa { font-weight:700; font-size:17px; line-height:1.03; color:#2f5e99; padding-top:2px; }
    .boleta-lema { font-style:italic; font-size:10px; line-height:1.35; color:#315789; text-align:center; padding-top:3px; }
    .boleta-numero-box { text-align:center; color:#173f78; padding-top:3px; }
    .boleta-numero-box .tit { font-weight:700; font-size:13px; letter-spacing:.3px; }
    .boleta-numero-box .num { margin-top:8px; font-weight:700; color:#b53b3b; font-size:18px; letter-spacing:1.6px; }
    .boleta-titulo { text-align:center; font-weight:700; font-size:17px; letter-spacing:1px; margin:4px 0 6px; color:#315d96; }
    .boleta-subizq { font-weight:700; color:#2f5e99; font-size:10px; margin:0 0 2px 2px; }

    .boleta-info { width:100%; border-collapse:collapse; margin-bottom:5px; table-layout:fixed; }
    .boleta-info td { border:1px solid #315d96; padding:4px 6px; height:22px; font-size:10px; color:#111; vertical-align:middle; }
    .boleta-info .lbl { font-weight:700; color:#315d96; }

    .boleta-det { width:100%; border-collapse:collapse; table-layout:fixed; }
    .boleta-det th,.boleta-det td { border:1px solid #315d96; padding:3px 4px; vertical-align:middle; line-height:1.08; }
    .boleta-det th { font-weight:700; text-align:center; color:#315d96; background:#ffffff; font-size:9px; }
    .boleta-det td { font-size:9.2px; color:#111; height:19px; }
    .boleta-det .n { width:4%; text-align:center; color:#315d96; font-weight:700; }
    .boleta-det .detalle { width:37%; }
    .boleta-det .cant { width:7.5%; text-align:center; }
    .boleta-det .marca { width:11%; text-align:center; }
    .boleta-det td.marca { font-size:13px; font-weight:700; color:#173f78; }
    .boleta-det th.marca { font-size:8px; letter-spacing:0; }
    .boleta-det .peso { width:10%; text-align:center; }
    .boleta-det .otro { width:19.5%; white-space:normal; overflow-wrap:anywhere; }

    .boleta-firmas { width:100%; border-collapse:collapse; margin-top:4px; table-layout:fixed; }
    .boleta-firmas .firma-box { border:1px solid #315d96; padding:0; vertical-align:top; width:50%; height:76px; }
    .boleta-firma-tit { font-weight:700; text-align:center; border-bottom:1px solid #315d96; padding:4px; color:#315d96; font-size:9px; }
    .boleta-firma-cuerpo { padding:25px 7px 0; color:#111; font-size:9px; }
    .boleta-firma-linea { border-bottom:1px solid #315d96; min-height:14px; padding:0 3px 2px; font-size:10px; color:#111; }
    .boleta-firma-labels { width:100%; border-collapse:collapse; margin-top:2px; }
    .boleta-firma-labels td { border:0!important; height:auto!important; padding:0 2px!important; color:#315d96; font-size:7px; text-align:center; }
    @if(!$modoPdf)
    .boleta-fisica { max-width:800px; }
    @media (max-width:900px){ .boleta-fisica { min-width:760px; } }
    @endif
</style>

<div class="boleta-fisica">
    <table class="boleta-cab" cellpadding="0" cellspacing="0">
        <tr>
            <td style="width:47%">
                <div class="boleta-logo-wrap">
                    <div class="boleta-logo-box">
                        @if($logoBoleta)<img src="{{ $logoBoleta }}" alt="Logo">@else<div class="boleta-logo-fallback"></div>@endif
                    </div>
                    <div class="boleta-empresa">{{ mb_strtoupper((string) $perfilBoleta->nombre) }}</div>
                </div>
            </td>
            <td style="width:28%"><div class="boleta-lema">En armonía con el<br>Medio Ambiente,<br>No Bote, Recicle.</div></td>
            <td style="width:25%"><div class="boleta-numero-box"><div class="tit">BOLETA</div><div class="num">N° {{ $boleta->numero }}</div></div></td>
        </tr>
    </table>

    <div class="boleta-titulo">REQUISICIÓN DE ENVASES</div>
    <div class="boleta-subizq">RECICLAJE DE ESTAÑONES</div>

    <table class="boleta-info" cellpadding="0" cellspacing="0">
        <colgroup><col style="width:12%"><col style="width:54%"><col style="width:11%"><col style="width:23%"></colgroup>
        <tr><td class="lbl">Nombre:</td><td>{{ $boleta->nombre ?? '' }}</td><td class="lbl">Fecha:</td><td>{{ optional($boleta->fecha)->format('d/m/Y') }}</td></tr>
        <tr><td class="lbl">Dirección:</td><td>{{ $boleta->direccion ?? '' }}</td><td class="lbl">Responsable:</td><td>{{ $boleta->responsable ?? '' }}</td></tr>
    </table>

    <table class="boleta-det" cellpadding="0" cellspacing="0">
        <thead><tr><th class="n"></th><th class="detalle">DETALLE</th><th class="cant">CANT.</th><th class="marca">ENTREGA</th><th class="marca">RECOLECCIÓN</th><th class="peso">PESO</th><th class="otro">OTRO</th></tr></thead>
        <tbody>
        @foreach($filasDoc as $iDoc=>$dDoc)
            <tr>
                <td class="n">{{ $iDoc+1 }}</td>
                <td class="detalle">{{ data_get($dDoc,'item') }}</td>
                <td class="cant">{{ data_get($dDoc,'cant') ?? '' }}</td>
                <td class="marca">{{ $marcadoDoc(data_get($dDoc,'entrega')) ? 'X' : '' }}</td>
                <td class="marca">{{ $marcadoDoc(data_get($dDoc,'recoleccion')) ? 'X' : '' }}</td>
                <td class="peso">{{ data_get($dDoc,'peso') ?? '' }}</td>
                <td class="otro">{{ data_get($dDoc,'otro') ?? '' }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>

    <table class="boleta-firmas" cellpadding="0" cellspacing="0">
        <tr>
            <td class="firma-box">
                <div class="boleta-firma-tit">POR {{ mb_strtoupper((string) $perfilBoleta->nombre) }}</div>
                <div class="boleta-firma-cuerpo">
                    <div class="boleta-firma-linea">{{ $boleta->firma_reciclaje_nombre ?? '' }}</div>
                    <table class="boleta-firma-labels"><tr><td style="width:58%">NOMBRE</td><td>N° CÉDULA: {{ $boleta->firma_reciclaje_cedula ?? '' }}</td></tr></table>
                </div>
            </td>
            <td class="firma-box">
                <div class="boleta-firma-tit">POR EL CLIENTE</div>
                <div class="boleta-firma-cuerpo">
                    <div class="boleta-firma-linea">{{ $boleta->firma_cliente_nombre ?? '' }}</div>
                    <table class="boleta-firma-labels"><tr><td style="width:58%">NOMBRE</td><td>N° CÉDULA: {{ $boleta->firma_cliente_cedula ?? '' }}</td></tr></table>
                </div>
            </td>
        </tr>
    </table>
</div>
