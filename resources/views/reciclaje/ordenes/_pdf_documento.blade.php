@php
    $p = $perfil ?? \App\Models\Reciclaje\PerfilNegocio::actual();
    $servicios = $orden->servicios ?? [];
    $tocadoServ = !empty($servicios);
    $entregar = $orden->cliente_entregar ?? [];
    $equipos = $orden->equipos ?? [];
    $desechos = $orden->desechos ?? [];
    $epp = $orden->epp ?? [];
    $tipos = ['metalico' => 'Tambor Metálico', 'plastico' => 'Tambor Plástico', 'ibc' => 'Tanqueta IBC'];

    $imagenData = function (?string $rutaRelativa): ?string {
        if (!$rutaRelativa) return null;
        $ruta = \App\Support\Reciclaje::rutaArchivo($rutaRelativa);
        if (!is_file($ruta)) return null;
        $mime = function_exists('mime_content_type') ? (mime_content_type($ruta) ?: 'image/png') : 'image/png';
        return 'data:'.$mime.';base64,'.base64_encode(file_get_contents($ruta));
    };
    $logoOrden = $imagenData($p->logo ?? null);
    $logoPymeOrden = $imagenData($p->logo_pyme ?? null);

    $codigoOrden = trim((string)($orden->codigo ?? ''));
    if ($codigoOrden === '') {
        $codigoOrden = 'OT-'.str_pad((string)($orden->secuencia ?? $orden->id ?? 1), 3, '0', STR_PAD_LEFT);
    }

    $cantProcedenciaN = $orden->cant_procedencia ?? '';
    $cantProcedenciaTxt = trim((string)($orden->cant_procedencia_comentario ?? ''));
    $cantProcesarN = $orden->cant_procesar ?? '';
    $cantProcesarTxt = trim((string)($orden->cant_procesar_comentario ?? ''));
    $cantEntregadaN = $orden->cantidad ?? '';
    $cantEntregadaTxt = trim((string)($orden->cantidad_comentario ?? ''));

    $listaServicios = array_values(\App\Models\Reciclaje\OrdenTrabajo::listaServicios());
    $mitadServicios = max(1, (int)ceil(count($listaServicios) / 2));
    $serviciosIzq = array_slice($listaServicios, 0, $mitadServicios);
    $serviciosDer = array_slice($listaServicios, $mitadServicios);
    $listaDesechos = array_values(\App\Models\Reciclaje\OrdenTrabajo::listaDesechos());
@endphp

<style>
  *{box-sizing:border-box;margin:0;padding:0}
  .rei-orden-document{
    --green:#1B6B34; --green2:#5FA83A; --blue:#1D5FA8; --navy:#0F2A44;
    --ink:#000000; --muted:#000000; --line:#DDE3EA; --soft:#F4F7F5; --softb:#EEF4FA;
    font-family:"Segoe UI",Arial,sans-serif;color:var(--ink);text-rendering:geometricPrecision;
    width:816px;background:#fff;
  }
  .rei-orden-page{width:816px;height:1056px;background:#fff;position:relative;padding:35px 45px 48px;overflow:hidden}
  .rei-orden-page + .rei-orden-page{margin-top:0}
  .rei-orden-page .bar{position:absolute;left:0;right:0;display:flex}
  .rei-orden-page .bar span:nth-child(1){flex:0 0 57%;background:var(--green)}
  .rei-orden-page .bar span:nth-child(2){flex:0 0 5%;background:var(--green2)}
  .rei-orden-page .bar span:nth-child(3){flex:1;background:var(--blue)}
  .rei-orden-page .bar.top{top:0;height:7px}
  .rei-orden-page .bar.bottom{bottom:0;height:4px}
  .rei-orden-page .bar.bottom span:nth-child(2){background:var(--green)}

  .rei-orden-page .header{display:flex;align-items:center;gap:14px}
  .rei-orden-page .header .logo{height:74px;max-width:92px;object-fit:contain}
  .rei-orden-page .logo-fallback{width:78px;height:70px;border:1px dashed #cfd6df;border-radius:5px;color:#000000;font-size:9px;display:flex;align-items:center;justify-content:center;text-align:center}
  .rei-orden-page .brand{flex:1}
  .rei-orden-page .brand .n1{font-weight:700;font-size:28px;line-height:1.1;color:var(--green);letter-spacing:.5px;white-space:nowrap}
  .rei-orden-page .brand .tag{font-size:10px;color:var(--muted);margin-top:3px;letter-spacing:.4px}
  .rei-orden-page .brand .rule{width:46px;height:2px;background:var(--green2);margin:7px 0 6px}
  .rei-orden-page .brand .doc{font-weight:700;font-size:15.5px;color:var(--navy)}
  .rei-orden-page .brand .doc small{font-weight:400;font-size:10.5px;color:var(--muted);margin-left:6px}
  .rei-orden-page .header .pyme{height:58px;max-width:95px;object-fit:contain;align-self:flex-start;margin-top:6px}
  .rei-orden-page .pyme-fallback{width:86px;height:54px;border:1px dashed #cfd6df;border-radius:5px;color:#000000;font-size:8px;display:flex;align-items:center;justify-content:center;text-align:center;align-self:flex-start;margin-top:6px}

  .rei-orden-page .strip{display:grid;grid-template-columns:14% 31% 19% 18% 18%;background:var(--navy);border-radius:8px;margin-top:10px;padding:8px 0}
  .rei-orden-page .strip div{padding:0 18px;border-left:1px solid #2C4A68;min-width:0}
  .rei-orden-page .strip div:first-child{border-left:0}
  .rei-orden-page .strip .l{display:block;font-size:8.4px;font-weight:500;letter-spacing:1px;color:#9FB3C8;text-transform:uppercase}
  .rei-orden-page .strip .v{display:block;font-size:13.5px;font-weight:700;color:#fff;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
  .rei-orden-page .strip .v.hl{color:#A8E07F;font-size:14.5px}
  .rei-orden-page .pill{display:inline-block;background:#D64545;color:#fff;font-size:10px;font-weight:700;letter-spacing:.8px;border-radius:9px;padding:1px 12px;margin-top:2px;text-transform:uppercase}

  .rei-orden-page .sec{display:flex;align-items:center;gap:10px;margin:16px 0 9px}
  .rei-orden-page .sec .num{width:27px;height:27px;border-radius:5px;background:var(--green);color:#fff;font-weight:700;font-size:13px;display:flex;align-items:center;justify-content:center;flex:0 0 27px}
  .rei-orden-page .sec h2{font-size:14px;font-weight:700;color:var(--navy);text-transform:uppercase;letter-spacing:.8px;white-space:nowrap}
  .rei-orden-page .sec .ln{flex:1;height:1px;background:var(--line)}

  .rei-orden-page .grid{display:grid;gap:7px}
  .rei-orden-page .g2{grid-template-columns:1fr 1fr}
  .rei-orden-page .g3{grid-template-columns:repeat(3,1fr)}
  .rei-orden-page .f{border:1px solid var(--line);border-radius:5px;padding:5px 12px 5px 13px;position:relative;min-height:37px}
  .rei-orden-page .f::before{content:"";position:absolute;left:0;top:8px;bottom:8px;width:3px;background:var(--green2)}
  .rei-orden-page .f .l{font-size:8.8px;font-weight:500;letter-spacing:.6px;color:var(--muted);text-transform:uppercase;display:block}
  .rei-orden-page .f .v{font-size:13.3px;font-weight:700;color:var(--ink);display:block;line-height:1.35}
  .rei-orden-page .f .blank{display:block;min-height:18px;border-bottom:1px dashed #000000;font-size:10px;color:var(--ink);font-weight:500;line-height:17px;padding-left:2px}

  .rei-orden-page table{width:100%;border-collapse:separate;border-spacing:0;border:1px solid var(--line);border-radius:6px;overflow:hidden}
  .rei-orden-page th{background:var(--soft);font-size:9.5px;font-weight:700;color:var(--green);letter-spacing:1px;text-transform:uppercase;text-align:left;padding:5px 12px;height:24px}
  .rei-orden-page td{font-size:11.4px;padding:0 12px;height:21px;border-top:1px solid var(--line)}
  .rei-orden-page tbody tr:first-child td{border-top:0}
  .rei-orden-page tbody tr:nth-child(even){background:#FAFBFC}
  .rei-orden-page .c-n{width:38px;color:var(--muted);font-weight:500;font-size:10px}
  .rei-orden-page .c-ck{width:52px;text-align:center;border-left:1px solid var(--line)}
  .rei-orden-page th.c-ck{text-align:center}
  .rei-orden-page .col-l{border-left:1px solid var(--line)}

  .rei-orden-page .ck{display:inline-block;width:12px;height:12px;border-radius:2.5px;border:1.1px solid #9AA5B1;background:#fff;vertical-align:-2px;position:relative;flex:0 0 12px}
  .rei-orden-page .ck.on{background:var(--green);border-color:var(--green)}
  .rei-orden-page .ck.on::after{content:"";position:absolute;left:3.6px;top:1px;width:3px;height:6.5px;border:solid #fff;border-width:0 1.8px 1.8px 0;transform:rotate(45deg)}
  .rei-orden-page .chips{display:flex;flex-wrap:wrap;gap:4px 22px;margin-top:2px}
  .rei-orden-page .chips span{display:inline-flex;align-items:center;gap:6px;font-size:12px;color:var(--muted)}
  .rei-orden-page .chips span.on{color:var(--ink);font-weight:700}

  .rei-orden-page .qty{display:grid;grid-template-columns:repeat(3,1fr);gap:8px;margin-top:8px}
  .rei-orden-page .qty>div{background:var(--softb);border:1px solid #D3E2F1;border-radius:5px;padding:7px 14px 8px;min-height:68px;overflow:hidden}
  .rei-orden-page .qty>div.g{background:var(--soft);border-color:#D5E6D9}
  .rei-orden-page .qty .l{display:block;font-size:8.4px;font-weight:500;letter-spacing:.5px;color:var(--muted);text-transform:uppercase}
  .rei-orden-page .qty b{font-size:22.5px;color:var(--blue);font-weight:700;line-height:1.25;word-break:break-word}
  .rei-orden-page .qty .g b{color:var(--green)}
  .rei-orden-page .qty em{font-style:normal;font-size:11.4px;font-weight:500;margin-left:3px;word-break:break-word}

  .rei-orden-page .serv{display:grid;grid-template-columns:1fr 1fr;gap:8px}
  .rei-orden-page .serv td,.rei-orden-page .serv th{height:26.5px}
  .rei-orden-page .serv .c-ck{width:40px}
  .rei-orden-page .serv .c-n{width:30px;padding-right:0}
  .rei-orden-page .serv td{font-size:11px}
  .rei-orden-page .serv td:nth-child(2),.rei-orden-page .serv th:nth-child(2){padding-left:2px}
  .rei-orden-page .obs{margin-top:8px}

  .rei-orden-page table.plain td{height:28px}
  .rei-orden-page .epp{background:var(--soft);border:1px solid #D5E6D9;border-radius:6px;padding:9px 18px 11px;position:relative}
  .rei-orden-page .epp::before{content:"";position:absolute;left:0;top:9px;bottom:9px;width:4px;background:var(--green)}
  .rei-orden-page .epp .t{font-size:9.6px;font-weight:700;color:var(--green);letter-spacing:1px;text-transform:uppercase;margin-bottom:4px}
  .rei-orden-page .epp .chips span{color:var(--ink);font-weight:500}

  .rei-orden-page .sig{border:1px solid var(--line);border-radius:6px;padding:14px 16px 10px;position:relative;overflow:hidden;min-height:116px}
  .rei-orden-page .sig::before{content:"";position:absolute;top:0;left:0;right:0;height:4px;background:var(--green)}
  .rei-orden-page .sig.alt::before{background:var(--blue)}
  .rei-orden-page .sig .hd{display:flex;justify-content:space-between;align-items:baseline;gap:8px}
  .rei-orden-page .sig .role{font-size:10.4px;font-weight:700;color:var(--navy);letter-spacing:.8px;text-transform:uppercase}
  .rei-orden-page .sig .sub{font-size:9px;color:var(--muted);white-space:nowrap}
  .rei-orden-page .sig .name2{font-size:13px;font-weight:500;margin-top:4px;min-height:18px}
  .rei-orden-page .sig .line{border-top:1px solid #000000;margin-top:34px;padding-top:3px;text-align:center;font-size:9px;color:var(--muted)}

  .rei-orden-page .foot{position:absolute;left:45px;right:45px;bottom:21px;border-top:1px solid var(--line);padding-top:6px;display:flex;justify-content:space-between;font-size:9px;color:#6B7785}
  .rei-orden-page .foot .mid{color:var(--green);font-weight:500;letter-spacing:1px}
</style>

<div class="rei-orden-document" id="reiOrdenDocumento">
@foreach([1,2] as $pagina)
<div class="rei-orden-page ot-page" data-orden-pagina="{{ $pagina }}">
  <div class="bar top"><span></span><span></span><span></span></div>
  <header class="header">
    @if($logoOrden)
      <img class="logo" src="{{ $logoOrden }}" alt="{{ $p->nombre }}">
    @else
      <div class="logo-fallback">LOGO<br>EMPRESA</div>
    @endif
    <div class="brand">
      <div class="n1">{{ mb_strtoupper((string) ($p->nombre ?? '')) }}</div>
      <div class="tag">Recolectamos &nbsp;·&nbsp; Reciclamos &nbsp;·&nbsp; Reutilizamos</div>
      <div class="rule"></div>
      <div class="doc">Orden de Trabajo<small>| &nbsp;Proceso: Reacondicionamiento de Envases Industriales</small></div>
    </div>
    @if($logoPymeOrden)
      <img class="pyme" src="{{ $logoPymeOrden }}" alt="PYME Costa Rica">
    @else
      <div class="pyme-fallback">LOGO PYME</div>
    @endif
  </header>
  <div class="strip">
    <div><span class="l">Código</span><span class="v">{{ $codigoOrden }}</span></div>
    <div><span class="l">N.º Orden de trabajo</span><span class="v hl">{{ $orden->numero ?? '' }}</span></div>
    <div><span class="l">Fecha</span><span class="v">{{ optional($orden->fecha)->format('d/m/Y') }}</span></div>
    <div><span class="l">Prioridad</span><span class="pill">{{ strtoupper($orden->prioridad ?? '') }}</span></div>
    <div><span class="l">Página</span><span class="v">{{ $pagina }} de 2</span></div>
  </div>

@if($pagina === 1)
  <div class="sec"><span class="num">1</span><h2>Información General</h2><span class="ln"></span></div>
  <div class="grid g2">
    <div class="f"><span class="l">Cliente</span><span class="v">{{ $orden->cliente ?? '' }}</span></div>
    <div class="f"><span class="l">Contacto</span><span class="v">{{ $orden->contacto ?? '' }}</span></div>
    <div class="f"><span class="l">Orden de Compra</span><span class="v">{{ $orden->orden_compra ?? '' }}</span></div>
    <div class="f"><span class="l">Supervisor</span><span class="v">{{ $orden->supervisor ?? '' }}</span></div>
    <div class="f"><span class="l">Responsable del Proceso</span><span class="v">{{ $orden->responsable ?? '' }}</span></div>
    <div class="f"><span class="l">Prioridad</span><div class="chips">
      @foreach(['alta'=>'Alta','media'=>'Media','baja'=>'Baja'] as $k=>$v)
        <span class="{{ ($orden->prioridad ?? '') === $k ? 'on' : '' }}"><i class="ck {{ ($orden->prioridad ?? '') === $k ? 'on' : '' }}"></i>{{ $v }}</span>
      @endforeach
    </div></div>
  </div>

  <div class="sec"><span class="num">2</span><h2>Información del Lote</h2><span class="ln"></span></div>
  <div class="grid g2">
    <div class="f"><span class="l">Código del Lote</span><span class="v">{{ $orden->codigo_lote ?? '' }}</span></div>
    <div class="f"><span class="l">Capacidad</span><span class="v">{{ $orden->capacidad ?? '' }}</span></div>
  </div>
  <div class="grid" style="margin-top:7px"><div class="f"><span class="l">Tipo de Envase</span><div class="chips">
    @foreach($tipos as $k=>$v)
      <span class="{{ ($orden->tipo_envase ?? '') === $k ? 'on' : '' }}"><i class="ck {{ ($orden->tipo_envase ?? '') === $k ? 'on' : '' }}"></i>{{ $v }}</span>
    @endforeach
  </div></div></div>
  <div class="qty">
    <div><span class="l">Cantidad procedencia de los tambores</span><b>{{ $cantProcedenciaN }}</b>@if($cantProcedenciaTxt !== '')<em>{{ $cantProcedenciaTxt }}</em>@endif</div>
    <div><span class="l">Cantidad para procesar</span><b>{{ $cantProcesarN }}</b>@if($cantProcesarTxt !== '')<em>{{ $cantProcesarTxt }}</em>@endif</div>
    <div class="g"><span class="l">Cantidad entregada</span><b>{{ $cantEntregadaN }}</b>@if($cantEntregadaTxt !== '')<em>{{ $cantEntregadaTxt }}</em>@endif</div>
  </div>

  <div class="sec"><span class="num">3</span><h2>Cliente Entregar</h2><span class="ln"></span></div>
  <div class="grid"><div class="f"><span class="l">Tipo de material</span><div class="chips">
    @foreach(['Metal','Plásticos','Pichingas','Tanquetas','Cubetas'] as $op)
      <span class="{{ in_array($op,$entregar,true) ? 'on' : '' }}"><i class="ck {{ in_array($op,$entregar,true) ? 'on' : '' }}"></i>{{ $op }}</span>
    @endforeach
  </div></div></div>

  <div class="sec"><span class="num">4</span><h2>Servicios Solicitados</h2><span class="ln"></span></div>
  <div class="serv">
    @foreach([$serviciosIzq,$serviciosDer] as $grupo)
      <table><thead><tr><th class="c-n"></th><th style="padding-left:0">Servicio</th><th class="c-ck">Sí</th><th class="c-ck">No</th></tr></thead><tbody>
      @foreach($grupo as $s)
        @php $n = array_search($s,$listaServicios,true); $si=in_array($s,$servicios,true); @endphp
        <tr>
          <td class="c-n">{{ str_pad((string)($n+1),2,'0',STR_PAD_LEFT) }}</td>
          <td>{{ $s }}</td>
          <td class="c-ck"><i class="ck {{ $si ? 'on' : '' }}"></i></td>
          <td class="c-ck"><i class="ck {{ ($tocadoServ && !$si) ? 'on' : '' }}"></i></td>
        </tr>
      @endforeach
      </tbody></table>
    @endforeach
  </div>
  <div class="f obs"><span class="l">Observación</span><span class="blank">{{ $orden->observacion_servicios ?? '' }}</span></div>
@else
  <div class="sec"><span class="num">5</span><h2>Equipo Utilizado</h2><span class="ln"></span></div>
  <table class="plain"><thead><tr><th style="width:45%">Equipo</th><th class="col-l">Estado</th></tr></thead><tbody>
  @foreach(\App\Models\Reciclaje\OrdenTrabajo::listaEquipos() as $eq)
    @php $est = ($equipos[$eq]['estado'] ?? ''); @endphp
    <tr><td style="font-weight:500">{{ $eq }}</td><td class="col-l"><div class="chips">
      <span class="{{ $est === 'Bueno' ? 'on' : '' }}"><i class="ck {{ $est === 'Bueno' ? 'on' : '' }}"></i>Bueno</span>
      <span class="{{ $est === 'Requiere mantenimiento' ? 'on' : '' }}"><i class="ck {{ $est === 'Requiere mantenimiento' ? 'on' : '' }}"></i>Requiere mantenimiento</span>
    </div></td></tr>
  @endforeach
  </tbody></table>

  <div class="sec"><span class="num">6</span><h2>Parámetros del Proceso</h2><span class="ln"></span></div>
  <div class="grid g3">
    <div class="f"><span class="l">Hora de inicio</span><span class="v">{{ $orden->hora_inicio ?? '' }}</span></div>
    <div class="f"><span class="l">Hora de finalización</span><span class="v">{{ $orden->hora_fin ?? '' }}</span></div>
    <div class="f"><span class="l">Presión de aire</span><span class="v">{{ $orden->presion_aire ?? '' }}</span></div>
  </div>
  <div class="grid g2" style="margin-top:7px">
    <div class="f"><span class="l">Pintura utilizada</span><span class="v">{{ $orden->pintura ?? '' }}</span></div>
    <div class="f"><span class="l">Thinner utilizado</span><span class="v">{{ $orden->thinner ?? '' }}</span></div>
  </div>

  <div class="sec"><span class="num">7</span><h2>Desechos Generados</h2><span class="ln"></span></div>
  <table class="plain"><thead><tr><th class="c-n"></th><th style="padding-left:0">Aspecto ambiental</th><th class="col-l" style="width:28%">Cantidad</th></tr></thead><tbody>
  @foreach($listaDesechos as $i=>$d)
    <tr><td class="c-n">{{ str_pad((string)($i+1),2,'0',STR_PAD_LEFT) }}</td><td>{{ $d }}</td><td class="col-l" style="font-weight:700">{{ $desechos[$d] ?? '' }}</td></tr>
  @endforeach
  </tbody></table>

  <div class="sec"><span class="num">8</span><h2>Seguridad y Salud</h2><span class="ln"></span></div>
  <div class="epp"><div class="t">Uso obligatorio de EPP</div><div class="chips">
    @foreach(\App\Models\Reciclaje\OrdenTrabajo::listaEpp() as $item)
      <span class="{{ in_array($item,$epp,true) ? 'on' : '' }}"><i class="ck {{ in_array($item,$epp,true) ? 'on' : '' }}"></i>{{ $item }}</span>
    @endforeach
  </div></div>

  <div class="sec"><span class="num">9</span><h2>Aprobaciones</h2><span class="ln"></span></div>
  <div class="grid g3">
    <div class="sig"><div class="hd"><span class="role">Elaboró</span><span class="sub">Operador de Pintura</span></div><div class="name2">{{ $orden->elaboro ?? '' }}</div><div class="line">Firma</div></div>
    <div class="sig alt"><div class="hd"><span class="role">Revisó</span><span class="sub">Inspector de Calidad</span></div><div class="name2">{{ $orden->reviso ?? '' }}</div><div class="line">Firma</div></div>
    <div class="sig"><div class="hd"><span class="role">Aprobó</span><span class="sub">Supervisor de Producción</span></div><div class="name2">{{ $orden->aprobo ?? '' }}</div><div class="line">Firma y Sello</div></div>
  </div>
@endif

  <footer class="foot">
    <span>Documento controlado &nbsp;·&nbsp; {{ $codigoOrden }}</span>
    <span class="mid">RECOLECTAMOS · RECICLAMOS · REUTILIZAMOS</span>
    <span>{{ $orden->numero ?? '' }} &nbsp;·&nbsp; Página {{ $pagina }} de 2</span>
  </footer>
  <div class="bar bottom"><span></span><span></span><span></span></div>
</div>
@endforeach
</div>
