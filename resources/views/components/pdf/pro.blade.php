@props(['titulo', 'proceso' => '', 'strip' => [], 'nombre' => '', 'logo' => null, 'logo2' => null, 'lema' => 'Recolectamos · Reciclamos · Reutilizamos', 'frase' => null, 'colores' => null])
{{--
    Diseño «pro» de los PDF (reciclaje, punto de venta…) (mismo lenguaje que el Despacho): encabezado con logos,
    franja oscura con los datos del documento, secciones numeradas, campos, tablas con totales y firmas.
    El pie con «Página X de Y» y la franja de colores los pone Chromium en cada hoja (Pdf::pro()).

    Uso:
    <x-reciclaje.pdf titulo="Registro de carga" proceso="Carga de viajes" :strip="[['Código','CG-1',true], ['Fecha','21/12/2026']]">
        <div class="sec"><span class="num">1</span><h2>…</h2><span class="ln"></span></div> …
    </x-reciclaje.pdf>
--}}
@php
    $strip = array_values(array_filter($strip));
    // Colores: los de la recicladora (verde) por defecto; los demás negocios mandan los suyos (Exportar::marca()).
    $k = array_merge(['principal' => '#1B6B34', 'acento' => '#5FA83A', 'oscuro' => '#0F2A44', 'secundario' => '#1D5FA8', 'claro' => '#F4F7F5'], (array) $colores);
@endphp
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>{{ $titulo }}</title>
<style>
  *{box-sizing:border-box;margin:0;padding:0}
  html,body{background:#fff;-webkit-print-color-adjust:exact;print-color-adjust:exact}
  body{font-family:"Segoe UI","DejaVu Sans",Arial,sans-serif;color:#0b1520;font-size:11px;line-height:1.35;
    --green:{{ $k['principal'] }};--green2:{{ $k['acento'] }};--blue:{{ $k['secundario'] }};--navy:{{ $k['oscuro'] }};--line:#DDE3EA;--soft:{{ $k['claro'] }};--softb:#EEF4FA;--muted:#5a6776}

  .hd{display:flex;align-items:center;gap:14px;padding-top:2px}
  .hd .logo{height:64px;max-width:92px;object-fit:contain}
  .hd .ph{width:78px;height:60px;border:1px dashed #cfd6df;border-radius:5px;color:#9aa6b2;font-size:8.5px;display:flex;align-items:center;justify-content:center;text-align:center}
  .hd .brand{flex:1;min-width:0}
  .hd .n1{font-weight:700;font-size:24px;line-height:1.1;color:var(--green);letter-spacing:.4px}
  .hd .tag{font-size:9.5px;color:var(--muted);margin-top:2px;letter-spacing:.4px}
  .hd .rule{width:46px;height:2px;background:var(--green2);margin:6px 0 5px}
  .hd .doc{font-weight:700;font-size:14.5px;color:var(--navy)}
  .hd .doc small{font-weight:400;font-size:10px;color:var(--muted);margin-left:6px}
  .hd .pyme{height:52px;max-width:95px;object-fit:contain;align-self:flex-start;margin-top:4px}

  .strip{display:flex;background:var(--navy);border-radius:8px;margin:10px 0 4px;padding:8px 0}
  .strip div{flex:1 1 auto;padding:0 14px;border-left:1px solid #2C4A68;min-width:0}
  .strip div:first-child{border-left:0}
  .strip .l{display:block;font-size:7.8px;font-weight:500;letter-spacing:1px;color:#9FB3C8;text-transform:uppercase;white-space:nowrap}
  .strip .v{display:block;font-size:12.5px;font-weight:700;color:#fff;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
  .strip .v.hl{color:{{ $k['resalte'] ?? '#A8E07F' }}}

  .sec{display:flex;align-items:center;gap:10px;margin:14px 0 7px;break-after:avoid;page-break-after:avoid}
  .sec .num{width:24px;height:24px;border-radius:5px;background:var(--green);color:#fff;font-weight:700;font-size:12px;display:flex;align-items:center;justify-content:center;flex:0 0 24px}
  .sec h2{font-size:12.5px;font-weight:700;color:var(--navy);text-transform:uppercase;letter-spacing:.8px;white-space:nowrap}
  .sec .ln{flex:1;height:1px;background:var(--line)}

  .grid{display:grid;gap:6px}
  .g2{grid-template-columns:1fr 1fr}.g3{grid-template-columns:repeat(3,1fr)}.g4{grid-template-columns:repeat(4,1fr)}
  .f{border:1px solid var(--line);border-radius:5px;padding:4px 10px 4px 12px;position:relative;min-height:34px;break-inside:avoid}
  .f::before{content:"";position:absolute;left:0;top:7px;bottom:7px;width:3px;background:var(--green2)}
  .f .l{font-size:8px;font-weight:500;letter-spacing:.6px;color:var(--muted);text-transform:uppercase;display:block}
  .f .v{font-size:12px;font-weight:700;display:block;line-height:1.3}

  .kpis{display:grid;gap:6px;grid-template-columns:repeat(4,1fr)}
  .kpi{border:1px solid var(--line);border-radius:6px;padding:7px 10px;background:var(--soft);break-inside:avoid}
  .kpi .l{font-size:7.8px;font-weight:600;letter-spacing:.8px;color:var(--muted);text-transform:uppercase;display:block}
  .kpi .v{font-size:17px;font-weight:800;color:var(--navy);display:block;line-height:1.2}
  .kpi .v small{font-size:10px;font-weight:600;color:var(--muted)}
  .kpi.ok{background:var(--soft);border-color:var(--line)}.kpi.ok .v{color:var(--green)}
  .kpi.az{background:var(--softb);border-color:#D3E2F1}.kpi.az .v{color:var(--blue)}

  table.t{width:100%;border-collapse:separate;border-spacing:0;border:1px solid var(--line);border-radius:6px;overflow:hidden}
  table.t thead{display:table-header-group}
  table.t th{background:var(--soft);font-size:8.6px;font-weight:700;color:var(--green);letter-spacing:.8px;text-transform:uppercase;text-align:left;padding:6px 9px;border-bottom:1px solid var(--line)}
  table.t td{font-size:10.6px;padding:5px 9px;border-top:1px solid var(--line);vertical-align:top}
  table.t tbody tr:first-child td{border-top:0}
  table.t tbody tr:nth-child(even) td{background:#FAFBFC}
  table.t tr{break-inside:avoid;page-break-inside:avoid}
  table.t .r{text-align:right}.c{text-align:center}
  table.t .n{font-weight:700;font-variant-numeric:tabular-nums}
  table.t .big{font-size:13px;font-weight:800;color:var(--navy)}
  table.t tfoot td{background:var(--navy)!important;color:#fff;font-weight:700;border-top:0;font-size:10.8px}
  table.t td.vacio{text-align:center;color:#8a96a3;padding:12px}
  .sub{font-size:8.6px;color:var(--muted);font-weight:400}
  .mas{color:var(--green);font-weight:700}.menos{color:#B45309;font-weight:700}

  .blq{margin-top:9px;break-inside:avoid;page-break-inside:avoid}
  .blq .bt{display:flex;justify-content:space-between;align-items:center;background:var(--navy);color:#fff;border-radius:6px 6px 0 0;padding:6px 10px;font-size:10.5px;font-weight:700}
  .blq .bt span{font-weight:400;color:#C9D6E3;font-size:9px}
  .blq table.t{border-radius:0 0 6px 6px;border-top:0}

  .nota{border:1px solid #D3E2F1;background:var(--softb);border-radius:6px;padding:8px 12px;font-size:10.5px;break-inside:avoid}
  .nota b{color:var(--navy)}

  .firmas{display:grid;gap:10px;grid-template-columns:repeat(3,1fr);margin-top:16px;break-inside:avoid;page-break-inside:avoid}
  .firmas.f2{grid-template-columns:repeat(2,1fr)}
  .sig{border:1px solid var(--line);border-radius:6px;padding:12px 14px 9px;position:relative;overflow:hidden}
  .sig::before{content:"";position:absolute;top:0;left:0;right:0;height:4px;background:var(--green)}
  .sig.alt::before{background:var(--blue)}
  .sig .role{font-size:9.6px;font-weight:700;color:var(--navy);letter-spacing:.8px;text-transform:uppercase}
  .sig .name{font-size:11.5px;font-weight:500;margin-top:2px;min-height:15px}
  .sig .line{border-top:1px solid #000;margin-top:24px;padding-top:3px;text-align:center;font-size:8.6px;color:var(--muted)}
  .lema{text-align:center;color:var(--green);font-size:9.5px;font-style:italic;margin-top:14px}
</style>
</head>
<body>
  <header class="hd">
    @if($logo)<img class="logo" src="{{ $logo }}" alt="">@endif
    <div class="brand">
      <div class="n1">{{ mb_strtoupper((string) $nombre) }}</div>
      @if($lema)<div class="tag">{{ $lema }}</div>@endif
      <div class="rule"></div>
      <div class="doc">{{ $titulo }}@if($proceso)<small>| &nbsp;{{ $proceso }}</small>@endif</div>
    </div>
    @if($logo2)<img class="pyme" src="{{ $logo2 }}" alt="">@endif
  </header>

  @if($strip)
    <div class="strip">
      @foreach($strip as $s)
        <div><span class="l">{{ $s[0] }}</span><span class="v {{ !empty($s[2]) ? 'hl' : '' }}">{{ $s[1] !== null && $s[1] !== '' ? $s[1] : '—' }}</span></div>
      @endforeach
    </div>
  @endif

  {{ $slot }}

  @if($frase)<div class="lema">“{{ $frase }}”</div>@endif
</body>
</html>
