@php
    use App\Services\Iglesia\Hoja;
    $i = $d['iglesia'];
    $a = Hoja::hex($i['color'] ?? null); $b = Hoja::hex($i['color2'] ?? null, '#C9971F');
    // El nombre se escribe con mayúscula inicial aunque lo hayan digitado todo en mayúsculas o en minúsculas.
    $bien = fn ($n) => $n === mb_strtoupper($n) || $n === mb_strtolower($n) ? preg_replace_callback('/\b(De|Del|La|Las|Los|Y)\b/u', fn ($x) => mb_strtolower($x[0]), mb_convert_case($n, MB_CASE_TITLE)) : $n;
    $nombres = array_map($bien, array_values(array_filter($d['nombres'])));
    $doble = count($nombres) > 1;
    $largo = max(array_map('mb_strlen', $nombres));
    $lineas = mb_strlen($d['cuerpo']);
    $apretado = $lineas > 450 || ($doble && $logo);
    $nom = ($doble ? ($largo > 28 ? 25 : 29) : ($largo > 36 ? 31 : ($largo > 28 ? 36 : 42))) * ($lineas > 450 ? .88 : 1);
    $tx = $lineas > 450 ? 12.5 : ($lineas > 300 ? 14 : ($doble ? 14.5 : 16));
    $lugar = implode(', ', array_filter([$i['municipio'] ?? null, $i['departamento'] ?? null]));
    $esquina = '<svg viewBox="0 0 100 100"><path d="M4 96V30Q4 4 30 4H96" fill="none" stroke="'.$b.'" stroke-width="3"/><path d="M12 80V36Q12 12 36 12H80" fill="none" stroke="'.$b.'" stroke-width="1.2"/><path d="M12 12c14 2 24 12 26 26C24 36 14 26 12 12z" fill="'.$b.'"/><circle cx="44" cy="44" r="2.6" fill="'.$b.'"/></svg>';
@endphp
<!doctype html><html lang="es"><head><meta charset="utf-8"><title>{{ $d['titulo'] }} {{ $doc->numero }}</title><style>
{!! Hoja::fuentes('sans', 'serif', 'titulo', 'playfair') !!}
@page{size:11in 8.5in;margin:0}*{box-sizing:border-box}html,body{margin:0;padding:0}
body{-webkit-print-color-adjust:exact;print-color-adjust:exact;font-family:IgSerif,serif;color:#20242c}
.h{position:relative;width:11in;height:8.5in;overflow:hidden;background:#fffdf8}
.m1{position:absolute;inset:.3in;border:5px solid {{ $a }}}.m2{position:absolute;inset:.42in;border:1.2px solid {{ $b }}}
.e{position:absolute;width:.95in;height:.95in}.e svg{width:100%;height:100%;display:block}.e1{left:.5in;top:.5in}.e2{right:.5in;top:.5in;transform:rotate(90deg)}.e3{right:.5in;bottom:.5in;transform:rotate(180deg)}.e4{left:.5in;bottom:.5in;transform:rotate(270deg)}
.c{position:absolute;inset:.68in .95in .66in;display:flex;flex-direction:column;align-items:center;text-align:center}
.logo{height:{{ $apretado ? '.8in' : '.98in' }};max-width:2.4in;object-fit:contain;margin-bottom:.06in}
.ig{font:700 18pt/1.2 IgTitulo;text-transform:uppercase;color:{{ $a }};max-width:7.6in}
.dn{font:400 11pt/1.45 IgSerif;color:#4b5563}
.mid{margin:auto 0;display:flex;flex-direction:column;align-items:center;max-width:100%}
.t{font:700 {{ mb_strlen($d['titulo']) > 34 ? 25 : 34 }}pt/1.12 IgTitulo;color:{{ $a }};margin:0 0 .09in}
.ot{font:italic 400 14.5pt IgSerif;color:#4b5563}
.n{font:700 {{ round($nom, 1) }}pt/1.22 IgPlayfair,serif;color:#1b2130;margin:.07in 0 .02in}.n i{display:block;font:italic 400 14pt/1.3 IgSerif;color:#6b7280}
.ln{display:flex;align-items:center;gap:.12in;width:5.8in;margin:.07in 0 .13in}.ln::before,.ln::after{content:"";flex:1;height:1.4px;background:{{ $b }}}.ln i{width:.1in;height:.1in;background:{{ $b }};transform:rotate(45deg)}
.tx{font-size:{{ $tx }}pt;line-height:1.5;max-width:7.9in;white-space:pre-line;text-wrap:balance}
.ts{font-size:12pt;color:#4b5563;margin-top:.09in}
.p{width:100%;display:flex;align-items:flex-end;justify-content:space-between;gap:.25in;padding:0 .42in}
.fs{flex:1;display:flex;justify-content:center;gap:.5in}.f{width:2.45in;text-align:center;font-size:11pt;line-height:1.3;padding-top:.5in}
.f b{display:block;border-top:1.2px solid #374151;padding-top:.05in}.f span{color:#4b5563;font-size:10pt}
.q,.r{width:1.25in;font:400 7pt/1.4 IgSans;color:#4b5563;text-align:center}.q svg{display:block;width:.86in;height:.86in;margin:0 auto .04in}.q b{display:block;font-size:7.4pt;color:#1f2937}.r{font-size:8pt;line-height:1.5}
.an{position:absolute;inset:0;display:grid;place-items:center;font:800 90pt IgSans;color:rgb(185 28 28 / .22);transform:rotate(-24deg)}
</style></head><body><div class="h"><div class="m1"></div><div class="m2"></div>@foreach([1,2,3,4] as $k)<div class="e e{{ $k }}">{!! $esquina !!}</div>@endforeach
<div class="c">
    @if($logo)<img class="logo" src="{{ $logo }}" alt="">@endif
    <div class="ig">{{ $i['nombre'] }}</div>
    <div class="dn">{{ implode(' · ', array_filter([$i['denominacion'] ?? null, ($i['personeria'] ?? null) ? 'Personería jurídica '.$i['personeria'] : null, ($i['campo'] ?? null) ? 'Campo '.$i['campo'] : null])) }}</div>
    <div class="mid"><div class="t">{{ $d['titulo'] }}</div>
    <div class="ot">Se otorga a</div>
    <div class="n">{{ $nombres[0] }}@if($doble)<i>y</i>{{ $nombres[1] }}@endif</div>
    <div class="ln"><i></i></div>
    <div class="tx">{{ $d['cuerpo'] }}</div>
    @if($d['testigos'])<div class="ts">Testigos: {{ implode(', ', $d['testigos']) }}</div>@endif
    <div class="ts">{{ $lugar ? $lugar.', ' : '' }}{{ \App\Services\Iglesia\Emisor::fecha($doc->fecha) }}</div>
    </div><div class="p">
        <div class="q">{!! $qr !!}Valide este documento<b>{{ $doc->codigo }}</b></div>
        <div class="fs">@foreach($d['firmas'] as $f)<div class="f"><b>{{ $f['nombre'] }}</b><span>{{ $f['cargo'] }}</span></div>@endforeach</div>
        <div class="r">N.º {{ $doc->numero }}@foreach($d['registro'] as $k => $v)<br>{{ $k }}: {{ $v }}@endforeach</div>
    </div>
</div>@if($doc->anulado_en)<div class="an">ANULADO</div>@endif</div></body></html>
