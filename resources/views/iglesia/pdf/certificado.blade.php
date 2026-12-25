@php
    use App\Services\Iglesia\Hoja;
    $i = $d['iglesia'];
    $a = Hoja::hex($i['color'] ?? null); $b = Hoja::hex($i['color2'] ?? null, '#C9971F');
    $dis = $d['diseno'];
    $largo = max(array_map('mb_strlen', $d['nombres']));
    $lineas = mb_strlen($d['cuerpo']);
    // Tamaños según cuánto hay que escribir: dos nombres (matrimonio) o un texto largo piden letra menor.
    $doble = count(array_filter($d['nombres'])) > 1;
    $e = ($doble ? 0.8 : 1) * ($lineas > 450 ? 0.82 : 1) * ($logo && $doble ? 0.92 : 1);
    $tam = fn ($pt) => round($pt * $e, 1).'pt';
    $tit = mb_strlen($d['titulo']) > 34 ? 28 : 40;
    $tx = $lineas > 450 ? 12.5 : ($lineas > 300 ? 14 : ($doble ? 14.5 : 16.5));
@endphp
<!doctype html><html lang="es"><head><meta charset="utf-8"><title>{{ $d['titulo'] }} {{ $doc->numero }}</title><style>
{!! Hoja::fuentes('sans', 'serif', 'titulo', 'playfair', 'firma') !!}
@page{size:11in 8.5in;margin:0}*{box-sizing:border-box}html,body{margin:0;padding:0}
body{-webkit-print-color-adjust:exact;print-color-adjust:exact;font-family:IgSerif,serif;color:#20242c}
.h{position:relative;width:11in;height:8.5in;overflow:hidden;--a:{{ $a }};--b:{{ $b }}}
.c{position:absolute;inset:.72in .95in .62in;display:flex;flex-direction:column;align-items:center;text-align:center}
.logo{height:.92in;max-width:2.4in;object-fit:contain;margin-bottom:.06in}
.ig{font:700 18pt/1.2 IgTitulo;letter-spacing:.04em;text-transform:uppercase;color:var(--a)}
.dn{font:400 10.5pt/1.4 IgSerif;color:#4b5563}
.mid{margin:auto 0;display:flex;flex-direction:column;align-items:center}.t{font:700 {{ $tam($tit) }}/1.1 IgTitulo;color:var(--a);margin:0 0 .1in;letter-spacing:.01em}
.ot{font:italic 400 15pt IgSerif;color:#4b5563}
.n{font:400 {{ $tam($largo > 34 ? 40 : ($largo > 26 ? 48 : 58)) }}/1.15 IgFirma;color:var(--a);margin:.06in 0 .02in;padding:0 .2in}
.n i{display:block;font:italic 400 15pt IgSerif;color:#6b7280;margin:.01in 0}
.ln{width:5.6in;height:1px;background:var(--b);margin:.06in 0 .13in}
.tx{font-size:{{ $tx }}pt;line-height:1.5;max-width:8in;white-space:pre-line;text-wrap:balance}
.ts{font-size:12pt;color:#4b5563;margin-top:.1in}
.p{width:100%;display:flex;align-items:flex-end;justify-content:space-between;gap:.3in}
.fs{flex:1;display:flex;justify-content:center;gap:.5in}
.f{width:2.35in;text-align:center;font-size:11pt;line-height:1.25;position:relative}
.f .im{height:.58in;display:flex;align-items:flex-end;justify-content:center}.f img{max-height:.62in;max-width:2in}
.f b{display:block;border-top:1px solid #374151;padding-top:.05in;font-weight:700}.f span{color:#4b5563;font-size:10pt}
.q{width:1.35in;font:400 7pt/1.35 IgSans;color:#4b5563;text-align:center}.q svg{display:block;width:.86in;height:.86in;margin:0 auto .05in}
.q b{display:block;font-size:7.6pt;color:#1f2937}
.r{width:1.35in;text-align:center;font:400 8pt/1.45 IgSans;color:#4b5563}.r img{display:block;max-width:1in;max-height:.9in;margin:0 auto .04in}
.an{position:absolute;inset:0;display:grid;place-items:center;font:800 90pt IgSans;color:rgb(185 28 28 / .22);transform:rotate(-24deg);letter-spacing:.08em}
/* Clásico: marco doble con esquinas */
.clasico{background:#fffdf7}
.clasico .m1{position:absolute;inset:.28in;border:3px solid var(--a)}.clasico .m2{position:absolute;inset:.36in;border:1px solid var(--b)}
.clasico .e{position:absolute;width:.62in;height:.62in;border:solid var(--b);border-width:4px 0 0 4px}
.clasico .e1{left:.44in;top:.44in}.clasico .e2{right:.44in;top:.44in;transform:rotate(90deg)}.clasico .e3{right:.44in;bottom:.44in;transform:rotate(180deg)}.clasico .e4{left:.44in;bottom:.44in;transform:rotate(270deg)}
/* Elegante: banda oscura a la izquierda */
.elegante{background:#fff}.elegante .m1{position:absolute;left:0;top:0;bottom:0;width:1.5in;background:#121826}.elegante .m2{position:absolute;left:1.5in;top:0;bottom:0;width:.07in;background:var(--b)}
.elegante .e1{position:absolute;left:.5in;top:.95in;width:.5in;height:6.6in}.elegante .e1::before{content:"{{ addslashes(mb_strtoupper($i['nombre'])) }}";position:absolute;left:50%;top:50%;width:6.6in;text-align:center;transform:translate(-50%,-50%) rotate(-90deg);font:400 {{ mb_strlen($i['nombre']) > 34 ? 11 : 14 }}pt IgTitulo;letter-spacing:.16em;color:#e9dcbc}
.elegante .c{inset:.62in .7in .55in 2.1in}.elegante .ig{display:none}.elegante .t{font-family:IgPlayfair;font-weight:900;font-size:{{ $tam($tit * .95) }};color:#121826}.elegante .n{color:#7a5a12}.elegante .tx{max-width:7.4in}.elegante .f{width:2.1in}.elegante .fs{gap:.25in}
/* Moderno: franjas de color */
.moderno{background:#fff}.moderno .m1{position:absolute;left:0;right:0;top:0;height:.34in;background:var(--a)}.moderno .m2{position:absolute;left:0;right:0;bottom:0;height:.34in;background:var(--a)}
.moderno .e1{position:absolute;left:0;top:.34in;width:0;height:0;border-top:1.9in solid color-mix(in srgb,var(--a) 12%,#fff);border-right:2.6in solid transparent}.moderno .e3{position:absolute;right:0;bottom:.34in;width:0;height:0;border-bottom:1.9in solid color-mix(in srgb,var(--b) 24%,#fff);border-left:2.6in solid transparent}
.moderno .ig{font:800 14pt IgSans;letter-spacing:0;text-transform:none}.moderno .t{font:800 {{ $tam($tit * .92) }}/1.1 IgSans;color:var(--a);letter-spacing:-.01em}.moderno .n{font:900 {{ $tam($largo > 34 ? 30 : ($largo > 26 ? 36 : 44)) }}/1.2 IgPlayfair;color:#111827;margin:.1in 0 .05in}.moderno .ln{height:3px;width:2in}
.moderno .dn,.moderno .f,.moderno .ts{font-family:IgSans;font-size:10pt}.moderno .f b{font-size:9.5pt}.moderno .f span{font-size:8.5pt}.moderno .tx{font-size:{{ round($tx * .86, 1) }}pt;font-family:IgSans;line-height:1.6}
</style></head><body><div class="h {{ $dis }}"><div class="m1"></div><div class="m2"></div>@foreach([1,2,3,4] as $k)<div class="e e{{ $k }}"></div>@endforeach
<div class="c">
    @if($logo)<img class="logo" src="{{ $logo }}" alt="">@endif
    <div class="ig">{{ $i['nombre'] }}</div>
    <div class="dn">{{ implode(' · ', array_filter([$i['denominacion'] ?? null, ($i['personeria'] ?? null) ? 'Personería jurídica '.$i['personeria'] : null, ($i['campo'] ?? null) ? 'Campo '.$i['campo'] : null])) }}</div>
    <div class="mid"><div class="t">{{ $d['titulo'] }}</div>
    <div class="ot">Se otorga a</div>
    <div class="n">{{ $d['nombres'][0] }}@if($d['nombres'][1] ?? null)<i>y</i>{{ $d['nombres'][1] }}@endif</div>
    <div class="ln"></div>
    <div class="tx">{{ $d['cuerpo'] }}</div>
    @if($d['testigos'])<div class="ts">Testigos: {{ implode(', ', $d['testigos']) }}</div>@endif
    <div class="ts">{{ implode(', ', array_filter([$i['municipio'] ?? null, $i['departamento'] ?? null])) }}{{ ($i['municipio'] ?? $i['departamento'] ?? null) ? ', ' : '' }}{{ \App\Services\Iglesia\Emisor::fecha($doc->fecha) }}</div>
    </div><div class="p">
        <div class="q">{!! $qr !!}Valide este documento<b>{{ $doc->codigo }}</b></div>
        <div class="fs">@foreach($d['firmas'] as $f)<div class="f"><div class="im">@if($f['img'] && $imgFirma[$f['img']])<img src="{{ $imgFirma[$f['img']] }}" alt="">@endif</div><b>{{ $f['nombre'] }}</b><span>{{ $f['cargo'] }}</span></div>@endforeach</div>
        <div class="r">@if($sello)<img src="{{ $sello }}" alt="">@endif N.º {{ $doc->numero }}@foreach($d['registro'] as $k => $v)<br>{{ $k }}: {{ $v }}@endforeach</div>
    </div>
</div>@if($doc->anulado_en)<div class="an">ANULADO</div>@endif</div></body></html>
