@php
    $p = $perfil ?? \App\Models\Reciclaje\PerfilNegocio::actual();
    $ot = $certificado->ordenTrabajo;

    $imagenData = function (?string $rutaRelativa): ?string {
        if (!$rutaRelativa) return null;
        $ruta = \App\Support\Reciclaje::rutaArchivo($rutaRelativa);
        if (!is_file($ruta)) return null;
        $mime = function_exists('mime_content_type') ? (mime_content_type($ruta) ?: 'image/png') : 'image/png';
        return 'data:'.$mime.';base64,'.base64_encode(file_get_contents($ruta));
    };
    $logoCert = $imagenData($p->logo ?? null);
    $logoPymeCert = $imagenData($p->logo_pyme ?? null);
    $cantidad = $certificado->cantidad ?? '';
    $cantidadComentario = trim((string)($certificado->cantidad_comentario ?? ''));
    $declaracion = trim((string)($certificado->declaracion ?? ''));
    if ($declaracion === '') {
        $declaracion = 'Se certifica que el lote fue reacondicionado conforme a los procedimientos internos y cumple los requisitos de calidad.';
    }
@endphp

<style>
  *{box-sizing:border-box;margin:0;padding:0}
  .rei-cert-page{
    --green:#1B6B34; --green2:#5FA83A; --blue:#1D5FA8; --navy:#0F2A44;
    --ink:#000000; --muted:#000000; --line:#DDE3EA; --soft:#F4F7F5; --softb:#EEF4FA;
    font-family:"Segoe UI",Arial,sans-serif;color:var(--ink);text-rendering:geometricPrecision;
    width:816px;height:1056px;background:#fff;position:relative;padding:35px 45px 48px;overflow:hidden;
  }
  .rei-cert-page .bar{position:absolute;left:0;right:0;display:flex}
  .rei-cert-page .bar span:nth-child(1){flex:0 0 57%;background:var(--green)}
  .rei-cert-page .bar span:nth-child(2){flex:0 0 5%;background:var(--green2)}
  .rei-cert-page .bar span:nth-child(3){flex:1;background:var(--blue)}
  .rei-cert-page .bar.top{top:0;height:7px}
  .rei-cert-page .bar.bottom{bottom:0;height:4px}
  .rei-cert-page .bar.bottom span:nth-child(2){background:var(--green)}

  .rei-cert-page .header{display:flex;align-items:center;gap:14px}
  .rei-cert-page .header .logo{height:84px;max-width:100px;object-fit:contain}
  .rei-cert-page .logo-fallback{width:82px;height:76px;border:1px dashed #cfd6df;border-radius:5px;color:#000000;font-size:9px;display:flex;align-items:center;justify-content:center;text-align:center}
  .rei-cert-page .brand{flex:1;padding-top:4px}
  .rei-cert-page .brand .n1{font-weight:700;font-size:27px;line-height:1.1;color:var(--green);letter-spacing:.35px;white-space:nowrap}
  .rei-cert-page .brand .tag{font-size:10px;color:var(--muted);margin-top:4px;letter-spacing:.4px}
  .rei-cert-page .brand .rule{width:46px;height:2px;background:var(--green2);margin:7px 0 6px}
  .rei-cert-page .header .pyme{height:58px;max-width:95px;object-fit:contain;align-self:flex-start;margin-top:6px}
  .rei-cert-page .pyme-fallback{width:86px;height:54px;border:1px dashed #cfd6df;border-radius:5px;color:#000000;font-size:8px;display:flex;align-items:center;justify-content:center;text-align:center;align-self:flex-start;margin-top:6px}

  .rei-cert-page .strip{display:grid;grid-template-columns:20% 34% 26% 20%;background:var(--navy);border-radius:8px;margin-top:10px;padding:8px 0}
  .rei-cert-page .strip div{padding:0 18px;border-left:1px solid #2C4A68}
  .rei-cert-page .strip div:first-child{border-left:0}
  .rei-cert-page .strip .l{display:block;font-size:8.4px;font-weight:500;letter-spacing:1px;color:#9FB3C8;text-transform:uppercase}
  .rei-cert-page .strip .v{display:block;font-size:13.5px;font-weight:700;color:#fff;white-space:nowrap}
  .rei-cert-page .strip .v.hl{color:#A8E07F;font-size:14.5px}

  .rei-cert-page .ctitle{text-align:center;margin:40px 0 6px}
  .rei-cert-page .ctitle h1{font-size:22.5px;font-weight:700;color:var(--navy);letter-spacing:3px}
  .rei-cert-page .ctitle .rule{width:58px;height:2px;background:var(--green2);margin:8px auto 8px}
  .rei-cert-page .ctitle p{font-size:11px;color:var(--muted)}

  .rei-cert-page .sec{display:flex;align-items:center;gap:10px;margin:26px 0 12px}
  .rei-cert-page .sec .num{width:27px;height:27px;border-radius:5px;background:var(--green);color:#fff;font-weight:700;font-size:13px;display:flex;align-items:center;justify-content:center;flex:0 0 27px}
  .rei-cert-page .sec h2{font-size:14px;font-weight:700;color:var(--navy);text-transform:uppercase;letter-spacing:.8px;white-space:nowrap}
  .rei-cert-page .sec .ln{flex:1;height:1px;background:var(--line)}

  .rei-cert-page .grid{display:grid;gap:7px}
  .rei-cert-page .g2{grid-template-columns:1fr 1fr}
  .rei-cert-page .g3{grid-template-columns:repeat(3,1fr)}
  .rei-cert-page .f{border:1px solid var(--line);border-radius:5px;padding:7px 12px 6px 13px;position:relative;min-height:48px}
  .rei-cert-page .f::before{content:"";position:absolute;left:0;top:8px;bottom:8px;width:3px;background:var(--green2)}
  .rei-cert-page .f .l{font-size:8.8px;font-weight:500;letter-spacing:.6px;color:var(--muted);text-transform:uppercase;display:block}
  .rei-cert-page .f .v{font-size:13.3px;font-weight:700;color:var(--ink);display:block;line-height:1.35;margin-top:3px}

  .rei-cert-page table{width:100%;border-collapse:separate;border-spacing:0;border:1px solid var(--line);border-radius:6px;overflow:hidden}
  .rei-cert-page table.env th{height:32px;background:var(--soft);font-size:9.5px;font-weight:700;color:var(--green);letter-spacing:1px;text-transform:uppercase;text-align:left;padding:5px 12px}
  .rei-cert-page table.env td{height:40px;font-size:12.8px;padding:0 12px;border-top:1px solid var(--line)}
  .rei-cert-page table.env td.tipo{font-weight:500}
  .rei-cert-page table.env td.cap{font-weight:700;border-left:1px solid var(--line)}
  .rei-cert-page table.env td.cant{border-left:1px solid var(--line)}
  .rei-cert-page table.env .blank{display:flex;justify-content:flex-end;align-items:flex-end;height:16px;border-bottom:1px dashed #000000;font-size:8.6px;color:var(--muted);font-weight:300}
  .rei-cert-page table.env .qty{font-weight:700;color:var(--ink)}
  .rei-cert-page table.env .qty-note{font-weight:500;color:var(--ink);margin-left:5px}

  .rei-cert-page .decl{display:flex;align-items:center;gap:16px;background:var(--soft);border:1px solid #D5E6D9;border-radius:8px;padding:14px 20px;position:relative}
  .rei-cert-page .decl::before{content:"";position:absolute;left:0;top:11px;bottom:11px;width:4px;background:var(--green)}
  .rei-cert-page .decl .seal{flex:0 0 40px;height:40px;border-radius:50%;background:var(--green);display:flex;align-items:center;justify-content:center;color:#fff;font-size:24px;font-weight:700}
  .rei-cert-page .decl p{font-size:12.8px;line-height:1.55}
  .rei-cert-page .decl small{display:block;margin-top:6px;font-size:9.6px;font-weight:500;color:var(--green);letter-spacing:.4px}

  .rei-cert-page .sig{border:1px solid var(--line);border-radius:6px;padding:14px 16px 10px;position:relative;overflow:hidden;min-height:124px}
  .rei-cert-page .sig::before{content:"";position:absolute;top:0;left:0;right:0;height:4px;background:var(--green)}
  .rei-cert-page .sig.alt::before{background:var(--blue)}
  .rei-cert-page .sig .role{font-size:10.4px;font-weight:700;color:var(--navy);letter-spacing:.8px;text-transform:uppercase}
  .rei-cert-page .sig .sub2{font-size:9px;color:var(--muted);margin-top:2px}
  .rei-cert-page .sig .line{border-top:1px solid #000000;margin-top:52px;padding-top:3px;text-align:center;font-size:9px;color:var(--muted)}

  .rei-cert-page .quote{text-align:center;margin-top:26px}
  .rei-cert-page .quote .hr{width:320px;height:1px;background:var(--line);margin:0 auto 12px}
  .rei-cert-page .quote p{font-size:12px;color:var(--blue)}

  .rei-cert-page .foot{position:absolute;left:45px;right:45px;bottom:21px;border-top:1px solid var(--line);padding-top:6px;display:flex;justify-content:space-between;font-size:9px;color:#6B7785}
  .rei-cert-page .foot .mid{color:var(--green);font-weight:500;letter-spacing:1px}
</style>

<div class="rei-cert-page">
  <div class="bar top"><span></span><span></span><span></span></div>

  <header class="header cert">
    @if($logoCert)
      <img class="logo" src="{{ $logoCert }}" alt="{{ $p->nombre }}">
    @else
      <div class="logo-fallback">LOGO<br>EMPRESA</div>
    @endif
    <div class="brand">
      <div class="n1">{{ mb_strtoupper((string) ($p->nombre ?? '')) }}</div>
      <div class="tag">Recolectamos &nbsp;·&nbsp; Reciclamos &nbsp;·&nbsp; Reutilizamos</div>
      <div class="rule"></div>
    </div>
    @if($logoPymeCert)
      <img class="pyme" src="{{ $logoPymeCert }}" alt="PYME Costa Rica">
    @else
      <div class="pyme-fallback">LOGO PYME</div>
    @endif
  </header>

  <div class="strip">
    <div><span class="l">Código</span><span class="v">{{ $certificado->codigo ?? 'CRI' }}</span></div>
    <div><span class="l">Consecutivo</span><span class="v hl">{{ $certificado->consecutivo ?? '' }}</span></div>
    <div><span class="l">Fecha de entrega</span><span class="v">{{ optional($certificado->fecha_entrega)->format('d/m/Y') }}</span></div>
    <div><span class="l">Página</span><span class="v">1 de 1</span></div>
  </div>

  <div class="ctitle">
    <h1>CERTIFICADO DE REACONDICIONAMIENTO</h1>
    <div class="rule"></div>
    <p>Por medio del presente se hace constar la siguiente información del lote entregado</p>
  </div>

  <div class="sec"><span class="num">1</span><h2>Información del Lote</h2><span class="ln"></span></div>
  <div class="grid g2">
    <div class="f"><span class="l">Cliente</span><span class="v">{{ $certificado->cliente ?? '' }}</span></div>
    <div class="f"><span class="l">Orden de Trabajo</span><span class="v">{{ $ot->numero ?? '' }}</span></div>
    <div class="f"><span class="l">Lote</span><span class="v">{{ $certificado->lote ?? '' }}</span></div>
    <div class="f"><span class="l">Fecha de Entrega</span><span class="v">{{ optional($certificado->fecha_entrega)->format('d/m/Y') }}</span></div>
  </div>

  <div class="sec"><span class="num">2</span><h2>Detalle de Envases</h2><span class="ln"></span></div>
  <table class="env">
    <thead><tr><th style="width:53%">Tipo de envase</th><th style="width:21%;border-left:1px solid var(--line)">Capacidad</th><th style="border-left:1px solid var(--line)">Cantidad</th></tr></thead>
    <tbody><tr>
      <td class="tipo">{{ $certificado->tipo_envase ?? '' }}</td>
      <td class="cap">{{ $certificado->capacidad ?? '' }}</td>
      <td class="cant">@if($cantidad !== '' && $cantidad !== null)<span class="qty">{{ $cantidad }}</span>@endif @if($cantidadComentario !== '')<span class="qty-note">{{ $cantidadComentario }}</span>@elseif($cantidad === '' || $cantidad === null)<span class="blank">&nbsp;</span>@endif</td>
    </tr></tbody>
  </table>

  <div class="sec"><span class="num">3</span><h2>Declaración</h2><span class="ln"></span></div>
  <div class="decl">
    <span class="seal">✓</span>
    <div>
      <p>{{ $declaracion }}</p>
      <small>Lote {{ $certificado->lote ?? '' }} &nbsp;·&nbsp; OT {{ $ot->numero ?? '' }}</small>
    </div>
  </div>

  <div class="sec"><span class="num">4</span><h2>Firmas</h2><span class="ln"></span></div>
  <div class="grid g3">
    <div class="sig"><span class="role">Inspector de Calidad</span><div class="sub2">{{ $p->nombre }}</div><div class="line">Firma</div></div>
    <div class="sig"><span class="role">Gerente General</span><div class="sub2">{{ $p->nombre }}</div><div class="line">Firma</div></div>
    <div class="sig alt"><span class="role">Recibido por el Cliente</span><div class="sub2">{{ $certificado->cliente ?? '' }}</div><div class="line">Firma</div></div>
  </div>

  <div class="quote"><div class="hr"></div><p>“{{ $p->frase_pdf ?? 'Garantizamos trazabilidad en todos nuestros procesos así protegemos la salud y el ambiente' }}”</p></div>

  <footer class="foot">
    <span>Documento controlado &nbsp;·&nbsp; {{ $certificado->codigo ?? 'CRI' }}</span>
    <span class="mid">RECOLECTAMOS · RECICLAMOS · REUTILIZAMOS</span>
    <span>Consecutivo {{ $certificado->consecutivo ?? '' }} &nbsp;·&nbsp; Página 1 de 1</span>
  </footer>
  <div class="bar bottom"><span></span><span></span><span></span></div>
</div>
