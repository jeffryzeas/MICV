@php
    $p = $perfil ?? \App\Models\Reciclaje\PerfilNegocio::actual();
    $ot = $despacho->ordenTrabajo;
    $cert = optional($ot)->certificados->first();
    $verif = $despacho->verificacion ?? [];
    $ccod = $cert ? ($cert->codigo ?: ($cert->consecutivo ?: null)) : null;

    $imagenData = function (?string $rutaRelativa): ?string {
        if (!$rutaRelativa) return null;
        $ruta = \App\Support\Reciclaje::rutaArchivo($rutaRelativa);
        if (!is_file($ruta)) return null;
        $mime = function_exists('mime_content_type') ? (mime_content_type($ruta) ?: 'image/png') : 'image/png';
        return 'data:'.$mime.';base64,'.base64_encode(file_get_contents($ruta));
    };
    $logoDespacho = $imagenData($p->logo ?? null);
    $logoPymeDespacho = $imagenData($p->logo_pyme ?? null);

    $marcado = static function ($valor, $esperado): bool {
        if ($valor === true || $valor === 1 || $valor === '1') return $esperado === 1;
        if ($valor === false || $valor === 0 || $valor === '0') return $esperado === 0;
        return false;
    };
@endphp

<style>
  *{box-sizing:border-box;margin:0;padding:0}
  .rei-dispatch-page{
    --green:#1B6B34; --green2:#5FA83A; --blue:#1D5FA8; --navy:#0F2A44;
    --ink:#000000; --muted:#000000; --line:#DDE3EA; --soft:#F4F7F5; --softb:#EEF4FA;
    font-family:"Segoe UI",Arial,sans-serif;color:var(--ink);text-rendering:geometricPrecision;
    width:816px;height:1056px;background:#fff;position:relative;padding:35px 45px 48px;overflow:hidden;
  }
  .rei-dispatch-page .bar{position:absolute;left:0;right:0;display:flex}
  .rei-dispatch-page .bar span:nth-child(1){flex:0 0 57%;background:var(--green)}
  .rei-dispatch-page .bar span:nth-child(2){flex:0 0 5%;background:var(--green2)}
  .rei-dispatch-page .bar span:nth-child(3){flex:1;background:var(--blue)}
  .rei-dispatch-page .bar.top{top:0;height:7px}
  .rei-dispatch-page .bar.bottom{bottom:0;height:4px}
  .rei-dispatch-page .bar.bottom span:nth-child(2){background:var(--green)}

  .rei-dispatch-page .header{display:flex;align-items:center;gap:14px}
  .rei-dispatch-page .header .logo{height:74px;max-width:92px;object-fit:contain}
  .rei-dispatch-page .logo-fallback{width:78px;height:70px;border:1px dashed #cfd6df;border-radius:5px;color:#000000;font-size:9px;display:flex;align-items:center;justify-content:center;text-align:center}
  .rei-dispatch-page .brand{flex:1}
  .rei-dispatch-page .brand .n1{font-weight:700;font-size:28px;line-height:1.1;color:var(--green);letter-spacing:.5px;white-space:nowrap}
  .rei-dispatch-page .brand .tag{font-size:10px;color:var(--muted);margin-top:3px;letter-spacing:.4px}
  .rei-dispatch-page .brand .rule{width:46px;height:2px;background:var(--green2);margin:7px 0 6px}
  .rei-dispatch-page .brand .doc{font-weight:700;font-size:15.5px;color:var(--navy)}
  .rei-dispatch-page .brand .doc small{font-weight:400;font-size:10.5px;color:var(--muted);margin-left:6px}
  .rei-dispatch-page .header .pyme{height:58px;max-width:95px;object-fit:contain;align-self:flex-start;margin-top:6px}
  .rei-dispatch-page .pyme-fallback{width:86px;height:54px;border:1px dashed #cfd6df;border-radius:5px;color:#000000;font-size:8px;display:flex;align-items:center;justify-content:center;text-align:center;align-self:flex-start;margin-top:6px}

  .rei-dispatch-page .strip{display:grid;grid-template-columns:13% 11% 30% 24% 22%;background:var(--navy);border-radius:8px;margin-top:10px;padding:8px 0}
  .rei-dispatch-page .strip div{padding:0 18px;border-left:1px solid #2C4A68}
  .rei-dispatch-page .strip div:first-child{border-left:0}
  .rei-dispatch-page .strip .l{display:block;font-size:8.4px;font-weight:500;letter-spacing:1px;color:#9FB3C8;text-transform:uppercase}
  .rei-dispatch-page .strip .v{display:block;font-size:13.5px;font-weight:700;color:#fff;white-space:nowrap}
  .rei-dispatch-page .strip .v.hl{color:#A8E07F;font-size:14.5px}

  .rei-dispatch-page .sec{display:flex;align-items:center;gap:10px;margin:15px 0 8px}
  .rei-dispatch-page .sec .num{width:27px;height:27px;border-radius:5px;background:var(--green);color:#fff;font-weight:700;font-size:13px;display:flex;align-items:center;justify-content:center;flex:0 0 27px}
  .rei-dispatch-page .sec h2{font-size:14px;font-weight:700;color:var(--navy);text-transform:uppercase;letter-spacing:.8px;white-space:nowrap}
  .rei-dispatch-page .sec .ln{flex:1;height:1px;background:var(--line)}

  .rei-dispatch-page .grid{display:grid;gap:7px}
  .rei-dispatch-page .g2{grid-template-columns:1fr 1fr}
  .rei-dispatch-page .g3{grid-template-columns:repeat(3,1fr)}
  .rei-dispatch-page .g-dir{grid-template-columns:32% 1fr}
  .rei-dispatch-page .f{border:1px solid var(--line);border-radius:5px;padding:5px 12px 5px 13px;position:relative;min-height:37px}
  .rei-dispatch-page .f::before{content:"";position:absolute;left:0;top:8px;bottom:8px;width:3px;background:var(--green2)}
  .rei-dispatch-page .f .l{font-size:8.8px;font-weight:500;letter-spacing:.6px;color:var(--muted);text-transform:uppercase;display:block}
  .rei-dispatch-page .f .v{font-size:13.3px;font-weight:700;color:var(--ink);display:block;line-height:1.35}
  .rei-dispatch-page .f .blank{display:flex;justify-content:flex-end;align-items:flex-end;height:18px;border-bottom:1px dashed #000000;font-size:8.6px;color:var(--muted);font-weight:300}

  .rei-dispatch-page table.quality{width:100%;border-collapse:separate;border-spacing:0;border:1px solid var(--line);border-radius:6px;overflow:hidden}
  .rei-dispatch-page table.quality th{background:var(--soft);font-size:9.5px;font-weight:700;color:var(--green);letter-spacing:1px;text-transform:uppercase;text-align:left;padding:5px 12px;height:24px}
  .rei-dispatch-page table.quality td{font-size:11.4px;padding:0 12px;height:21px;border-top:1px solid var(--line)}
  .rei-dispatch-page table.quality tbody tr:first-child td{border-top:0}
  .rei-dispatch-page table.quality tbody tr:nth-child(even){background:#FAFBFC}
  .rei-dispatch-page .c-n{width:38px;color:var(--muted);font-weight:500;font-size:10px}
  .rei-dispatch-page .c-ck{width:52px;text-align:center;border-left:1px solid var(--line)}
  .rei-dispatch-page th.c-ck{text-align:center}
  .rei-dispatch-page .c-obs{width:36%;border-left:1px solid var(--line)}
  .rei-dispatch-page .c-obs .obs-line{display:block;border-bottom:1px dotted #000000;min-height:14px;font-size:9.6px;line-height:13px;color:#000000}
  .rei-dispatch-page .box{display:inline-flex;width:12px;height:12px;border:1.1px solid #000000;border-radius:2.5px;vertical-align:middle;background:#fff;align-items:center;justify-content:center;font-size:9px;font-weight:700;line-height:1;color:var(--green)}

  .rei-dispatch-page .docrow{display:flex;align-items:center;gap:10px;background:var(--softb);border:1px solid #D3E2F1;border-radius:6px;padding:9px 14px}
  .rei-dispatch-page .docrow .ic{width:19px;height:19px;border-radius:3px;background:var(--blue);color:#fff;font-weight:700;font-size:10.5px;display:flex;align-items:center;justify-content:center}
  .rei-dispatch-page .docrow .t{flex:1;font-size:12px;font-weight:500}
  .rei-dispatch-page .docrow .t small{font-weight:400;color:var(--muted);font-size:12px}
  .rei-dispatch-page .docrow .opt{display:flex;gap:26px;font-size:9.5px;font-weight:700;color:var(--muted);margin-right:40px}
  .rei-dispatch-page .docrow .opt label{display:flex;align-items:center;gap:5px}

  .rei-dispatch-page .sig{border:1px solid var(--line);border-radius:6px;padding:14px 16px 10px;position:relative;overflow:hidden}
  .rei-dispatch-page .sig::before{content:"";position:absolute;top:0;left:0;right:0;height:4px;background:var(--green)}
  .rei-dispatch-page .sig.alt::before{background:var(--blue)}
  .rei-dispatch-page .sig .hd{display:flex;justify-content:space-between;align-items:baseline}
  .rei-dispatch-page .sig .role{font-size:10.4px;font-weight:700;color:var(--navy);letter-spacing:.8px;text-transform:uppercase}
  .rei-dispatch-page .sig .sub{font-size:9px;color:var(--muted)}
  .rei-dispatch-page .sig .name{font-size:12.6px;font-weight:500;margin-top:2px}
  .rei-dispatch-page .sig .line{border-top:1px solid #000000;margin-top:26px;padding-top:3px;text-align:center;font-size:9px;color:var(--muted)}

  .rei-dispatch-page .foot{position:absolute;left:45px;right:45px;bottom:21px;border-top:1px solid var(--line);padding-top:6px;display:flex;justify-content:space-between;font-size:9px;color:#6B7785}
  .rei-dispatch-page .foot .mid{color:var(--green);font-weight:500;letter-spacing:1px}
</style>

<div class="rei-dispatch-page" id="reiDespachoDocumento">
  <div class="bar top"><span></span><span></span><span></span></div>

  <header class="header">
    @if($logoDespacho)
      <img class="logo" src="{{ $logoDespacho }}" alt="{{ $p->nombre }}">
    @else
      <div class="logo-fallback">LOGO<br>EMPRESA</div>
    @endif
    <div class="brand">
      <div class="n1">{{ mb_strtoupper((string) ($p->nombre ?? '')) }}</div>
      <div class="tag">Recolectamos &nbsp;·&nbsp; Reciclamos &nbsp;·&nbsp; Reutilizamos</div>
      <div class="rule"></div>
      <div class="doc">Registro de Despacho de Envases<small>| &nbsp;Proceso: Despacho de Producto Terminado</small></div>
    </div>
    @if($logoPymeDespacho)
      <img class="pyme" src="{{ $logoPymeDespacho }}" alt="PYME Costa Rica">
    @else
      <div class="pyme-fallback">LOGO PYME</div>
    @endif
  </header>

  <div class="strip">
    <div><span class="l">Código</span><span class="v">{{ $despacho->codigo ?? 'FR001' }}</span></div>
    <div><span class="l">Versión</span><span class="v">1.0</span></div>
    <div><span class="l">N.º de registro</span><span class="v hl">{{ $despacho->numero ?? '' }}</span></div>
    <div><span class="l">Fecha</span><span class="v">{{ optional($despacho->fecha)->format('d-m-Y') }}</span></div>
    <div><span class="l">Página</span><span class="v">1 de 1</span></div>
  </div>

  <div class="sec"><span class="num">1</span><h2>Información General</h2><span class="ln"></span></div>
  <div class="grid g2">
    <div class="f"><span class="l">Orden de Trabajo (OT)</span><span class="v">{{ $ot->numero ?? '' }}</span></div>
    <div class="f"><span class="l">Hora de salida</span>@if($despacho->hora_salida)<span class="v">{{ $despacho->hora_salida }}</span>@else<span class="blank">hh : mm</span>@endif</div>
    <div class="f"><span class="l">Factura N.º</span><span class="v">{{ $despacho->factura ?? '' }}</span></div>
    <div class="f"><span class="l">Orden de compra</span><span class="v">{{ $despacho->orden_compra ?? '' }}</span></div>
    <div class="f"><span class="l">Cliente</span><span class="v">{{ $despacho->cliente ?? '' }}</span></div>
    <div class="f"><span class="l">Contacto del cliente</span><span class="v">{{ $despacho->contacto ?? '' }}</span></div>
  </div>
  <div class="grid g-dir" style="margin-top:7px">
    <div class="f"><span class="l">Teléfono</span><span class="v">{{ $despacho->telefono ?? '' }}</span></div>
    <div class="f"><span class="l">Dirección de entrega</span><span class="v">{{ $despacho->direccion_entrega ?? '' }}</span></div>
  </div>

  <div class="sec"><span class="num">2</span><h2>Detalle de Transporte</h2><span class="ln"></span></div>
  <div class="grid g3">
    <div class="f"><span class="l">Transportista</span><span class="v">{{ $despacho->transportista ?? '' }}</span></div>
    <div class="f"><span class="l">Placa del vehículo</span><span class="v">{{ $despacho->placa ?? '' }}</span></div>
    <div class="f"><span class="l">Conductor</span><span class="v">{{ $despacho->conductor ?? '' }}</span></div>
  </div>

  <div class="sec"><span class="num">3</span><h2>Verificación de Calidad Antes del Despacho</h2><span class="ln"></span></div>
  <table class="quality">
    <thead><tr><th class="c-n">#</th><th>Requisito</th><th class="c-ck">Sí</th><th class="c-ck">No</th><th class="c-obs">Observaciones</th></tr></thead>
    <tbody>
      @foreach (\App\Models\Reciclaje\Despacho::listaRequisitos() as $i => $req)
        @php $filaVerif = $verif[$i] ?? []; $m = $filaVerif['si'] ?? null; @endphp
        <tr>
          <td class="c-n">{{ str_pad((string)($i + 1), 2, '0', STR_PAD_LEFT) }}</td>
          <td>{{ $req }}</td>
          <td class="c-ck"><span class="box">{{ $marcado($m, 1) ? 'X' : '' }}</span></td>
          <td class="c-ck"><span class="box">{{ $marcado($m, 0) ? 'X' : '' }}</span></td>
          <td class="c-obs"><span class="obs-line">{{ $filaVerif['obs'] ?? '' }}</span></td>
        </tr>
      @endforeach
    </tbody>
  </table>

  <div class="sec"><span class="num">4</span><h2>Documentos Entregados</h2><span class="ln"></span></div>
  <div class="docrow">
    <span class="ic">D</span>
    <span class="t">Certificado de Reacondicionamiento <small>({{ $ccod ?: 'CRI' }})</small></span>
    <span class="opt">
      <label><span class="box">{{ $despacho->doc_certificado === true ? 'X' : '' }}</span>SÍ</label>
      <label><span class="box">{{ $despacho->doc_certificado === false ? 'X' : '' }}</span>NO</label>
    </span>
  </div>

  <div class="sec"><span class="num">5</span><h2>Aprobaciones</h2><span class="ln"></span></div>
  <div class="grid g3">
    <div class="sig"><div class="hd"><span class="role">Reciclaje Envases</span><span class="sub">Gerente</span></div><div class="name">{{ $despacho->firma_reciclaje ?? '' }}</div><div class="line">Firma</div></div>
    <div class="sig alt"><div class="hd"><span class="role">Cliente</span><span class="sub">Recibe conforme</span></div><div class="name">{{ $despacho->firma_cliente ?? '' }}</div><div class="line">Firma</div></div>
    <div class="sig"><div class="hd"><span class="role">Chofer</span><span class="sub">Transporte</span></div><div class="name">{{ $despacho->firma_chofer ?? '' }}</div><div class="line">Firma</div></div>
  </div>

  <footer class="foot">
    <span>Documento controlado &nbsp;·&nbsp; {{ $despacho->codigo ?? 'FR001' }} &nbsp;·&nbsp; Versión 1.0</span>
    <span class="mid">RECOLECTAMOS · RECICLAMOS · REUTILIZAMOS</span>
    <span>Registro {{ $despacho->numero ?? '' }} &nbsp;·&nbsp; Página 1 de 1</span>
  </footer>
  <div class="bar bottom"><span></span><span></span><span></span></div>
</div>
