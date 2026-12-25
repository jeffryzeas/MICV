@php
    use App\Services\Iglesia\Hoja;
    $i = $d['iglesia'];
    $a = Hoja::hex($i['color'] ?? null); $b = Hoja::hex($i['color2'] ?? null, '#C9971F');
    $n = mb_strlen($d['cuerpo']);
@endphp
<!doctype html><html lang="es"><head><meta charset="utf-8"><title>{{ $d['titulo'] }} {{ $doc->numero }}</title><style>
{!! Hoja::fuentes('sans', 'serif', 'titulo') !!}
@page{size:8.5in 11in;margin:0 0 .5in}@page:first{margin-top:0}*{box-sizing:border-box}body{margin:0;font:400 {{ $n > 2200 ? 11 : 12 }}pt/1.6 IgSerif,serif;color:#1f2430;-webkit-print-color-adjust:exact}
.e{display:flex;align-items:center;gap:.25in;padding:.5in .95in .2in;border-bottom:3px solid {{ $a }};position:relative}.e::after{content:"";position:absolute;left:0;right:0;bottom:-7px;height:2px;background:{{ $b }}}
.e img{height:.95in;max-width:1.6in;object-fit:contain}.e h1{font:700 16pt/1.2 IgTitulo;color:{{ $a }};margin:0;text-transform:uppercase}.e p{margin:.03in 0 0;font:400 8.6pt/1.45 IgSans;color:#4b5563}
.c{padding:.36in .95in 0}.f{text-align:right;margin:0 0 .25in}.t{font:700 14pt IgTitulo;color:{{ $a }};text-align:center;margin:0 0 .22in;text-transform:uppercase}.d{margin:0 0 .2in;white-space:pre-line;font-weight:700}
.x{white-space:pre-line;text-align:justify;hyphens:auto;margin:0}.at{margin:.24in 0 0}
.fs{display:flex;justify-content:center;gap:.7in;margin-top:.45in;break-inside:avoid}.fi{width:2.6in;text-align:center;line-height:1.3}.fi .im{height:.68in;display:flex;align-items:flex-end;justify-content:center}.fi img{max-height:.72in;max-width:2.2in}.fi b{display:block;border-top:1px solid #374151;padding-top:.05in}.fi span{font-size:10.5pt;color:#4b5563}
.s{margin:.32in .95in 0;display:flex;align-items:center;gap:.16in;border-top:1px solid #d6dbe3;padding-top:.13in;break-inside:avoid;font:400 7.8pt/1.5 IgSans;color:#4b5563}.s svg{width:.78in;height:.78in;flex:none}.s b{color:#1f2937}.s img{margin-left:auto;max-height:.9in;max-width:1.2in}
.an{position:fixed;inset:0;display:grid;place-items:center;font:800 84pt IgSans;color:rgb(185 28 28 / .2);transform:rotate(-34deg)}
</style></head><body>
<div class="e">@if($logo)<img src="{{ $logo }}" alt="">@endif<div><h1>{{ $i['nombre'] }}</h1><p>{{ implode(' · ', array_filter([$i['denominacion'] ?? null, ($i['personeria'] ?? null) ? 'Personería jurídica '.$i['personeria'] : null, ($i['campo'] ?? null) ? 'Campo '.$i['campo'] : null])) }}<br>{{ implode(' · ', array_filter([$i['direccion'] ?? null, $i['municipio'] ?? null, $i['telefono'] ?? null, $i['correo'] ?? null])) }}</p></div></div>
<div class="c"><p class="f">{{ implode(', ', array_filter([$i['municipio'] ?? null, $i['departamento'] ?? null])) }}{{ ($i['municipio'] ?? $i['departamento'] ?? null) ? ', ' : '' }}{{ \App\Services\Iglesia\Emisor::fecha($doc->fecha) }}</p>
<h2 class="t">{{ $d['titulo'] }}</h2>@if($d['destinatario'])<p class="d">{{ $d['destinatario'] }}</p>@endif<p class="x">{{ $d['cuerpo'] }}</p>
<p class="at">En Cristo,</p><div class="fs">@foreach($d['firmas'] as $f)<div class="fi"><div class="im">@if($f['img'] && $imgFirma[$f['img']])<img src="{{ $imgFirma[$f['img']] }}" alt="">@endif</div><b>{{ $f['nombre'] }}</b><span>{{ $f['cargo'] }}</span></div>@endforeach</div></div>
<div class="s">{!! $qr !!}<div>Documento <b>N.º {{ $doc->numero }}</b> · Código <b>{{ $doc->codigo }}</b>{{ $doc->vence_en ? ' · Válido hasta el '.\App\Services\Iglesia\Emisor::fecha($doc->vence_en) : '' }}<br>Escanee el código para comprobar que este documento lo emitió la iglesia.</div>@if($sello)<img src="{{ $sello }}" alt="">@endif</div>
@if($doc->anulado_en)<div class="an">ANULADO</div>@endif</body></html>
