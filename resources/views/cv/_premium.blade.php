{{-- Diseños premium: misma información, diez composiciones distintas. Uso: @include('cv._premium', ['estilo' => 'gala']) --}}
@php
    $lat = $paleta['lateral']; $ac = $paleta['acento']; $suave = $paleta['suave'];
    $sl = \App\Support\Color::textoSobre($lat); $sa = \App\Support\Color::textoSobre($ac);
    // [encabezado, columna A, columna B]: qué bloques van en cada zona.
    $orden = [
        'linea' => [['nombre', 'foto'], ['perfil', 'experiencia', 'estudios', 'referencias'], ['contacto', 'habilidades', 'idiomas', 'datos', 'familia']],
        'panorama' => [['foto', 'nombre', 'contacto'], ['perfil', 'experiencia', 'estudios', 'referencias'], ['habilidades', 'idiomas', 'datos', 'familia']],
        'distincion' => [['foto', 'nombre', 'contacto'], ['perfil', 'experiencia', 'estudios'], ['habilidades', 'idiomas', 'datos', 'referencias', 'familia']],
        'retrato' => [[], ['nombre', 'perfil', 'experiencia', 'estudios', 'referencias'], ['foto', 'contacto', 'habilidades', 'idiomas', 'datos', 'familia']],
        'gala' => [['nombre', 'foto', 'contacto'], ['perfil', 'experiencia', 'estudios', 'referencias'], ['habilidades', 'idiomas', 'datos', 'familia']],
        'brote' => [['foto', 'nombre'], ['perfil', 'experiencia', 'estudios', 'referencias'], ['contacto', 'habilidades', 'idiomas', 'datos', 'familia']],
        'bitacora' => [['nombre', 'contacto', 'foto'], ['perfil', 'experiencia', 'estudios'], ['habilidades', 'idiomas', 'datos', 'referencias', 'familia']],
        'mosaico' => [[], ['nombre', 'perfil', 'experiencia', 'estudios', 'referencias'], ['foto', 'contacto', 'habilidades', 'idiomas', 'datos', 'familia']],
        'dueto' => [['nombre'], ['perfil', 'experiencia', 'estudios', 'referencias'], ['foto', 'contacto', 'habilidades', 'idiomas', 'datos', 'familia']],
        'capital' => [['foto', 'nombre', 'contacto'], ['perfil', 'experiencia', 'estudios'], ['habilidades', 'idiomas', 'datos', 'referencias', 'familia']],
    ][$estilo];
@endphp
<!doctype html>
<html lang="{{ $lang }}"><head><meta charset="utf-8"><title>CV — {{ $c->nombreCompleto() }}</title>
@include('cv._base-pro')
<style>
:root { --l: {{ $lat }}; --a: {{ $ac }}; --s: {{ $suave }}; --sl: {{ $sl }}; --sa: {{ $sa }}; --ad: color-mix(in srgb, var(--a) 68%, #000); --tx: #3a4250; --ti: #161c28; }
.fit { display: flex; flex-direction: column; color: var(--tx); font-size: 9pt; line-height: 1.5; }
.cuerpo { flex: 1; display: grid; grid-template-columns: minmax(0, 1fr) 2.35in; min-height: 0; }
.col { min-width: 0; } h1 { font-weight: 800; font-size: 28pt; line-height: 1.05; color: var(--l); overflow-wrap: anywhere; }
h1 span { display: block; } .puesto { font-size: 10.5pt; font-weight: 600; color: var(--ad); margin-top: 7px; }
.foto { flex-shrink: 0; width: 1.4in; height: 1.4in; overflow: hidden; background: var(--l); color: var(--sl); display: flex; align-items: center; justify-content: center; }
.foto img { width: 100%; height: 100%; object-fit: cover; object-position: center 20%; display: block; } .foto span { font-size: 32pt; font-weight: 800; letter-spacing: .02em; }
.sec { margin-bottom: .19in; } .sec h2 { font-size: 10pt; font-weight: 800; color: var(--l); text-transform: uppercase; letter-spacing: .1em; margin-bottom: 9px; break-after: avoid; }
.texto { white-space: pre-line; } ul { list-style: none; }
.contacto li { display: flex; align-items: flex-start; gap: 8px; margin-bottom: 7px; font-size: 8.5pt; line-height: 1.4; overflow-wrap: anywhere; }
.contacto i { flex-shrink: 0; width: 14px; height: 14px; margin-top: 1px; color: var(--a); } .contacto svg { width: 100%; height: 100%; display: block; } .contacto span { min-width: 0; }
.item { margin-bottom: 12px; break-inside: avoid; } .ti { font-size: 10pt; font-weight: 700; color: var(--ti); line-height: 1.35; } .su { font-size: 8.8pt; font-weight: 600; color: var(--l); }
.fecha { font-size: 7.8pt; font-weight: 600; color: #6b7484; } .de { font-size: 8.7pt; margin-top: 3px; white-space: pre-line; }
.chips { display: flex; flex-wrap: wrap; gap: 6px; } .chips li { font-size: 8.3pt; font-weight: 500; }
.idiomas li { display: flex; justify-content: space-between; align-items: center; gap: 8px; margin-bottom: 8px; } .idiomas b { display: block; font-size: 8.8pt; color: var(--ti); line-height: 1.3; } .idiomas em { font-style: normal; font-size: 7.7pt; opacity: .8; }
.pts { display: flex; gap: 3px; flex-shrink: 0; } .pts i { width: 7px; height: 7px; border-radius: 50%; background: currentColor; opacity: .2; } .pts i.si { background: var(--a); opacity: 1; }
dl div { margin-bottom: 7px; } dt { font-size: 7.2pt; font-weight: 600; text-transform: uppercase; letter-spacing: .06em; opacity: .7; } dd { font-size: 8.7pt; font-weight: 500; overflow-wrap: anywhere; }
.refs { display: grid; gap: 9px 16px; } .ref b, .ref span { display: block; overflow-wrap: anywhere; } .ref b { font-size: 9pt; color: var(--ti); } .ref span { font-size: 8.3pt; }
.a .refs { grid-template-columns: 1fr 1fr; }
/* Zona oscura: se usa en las columnas y tarjetas de color. */
.osc { color: var(--sl); } .osc h2, .osc .idiomas b, .osc .ref b, .osc .ti { color: var(--sl); }
@switch($estilo)
@case('linea')
.fit { padding: .62in .65in .4in; } .cab { display: flex; justify-content: space-between; gap: .3in; padding-bottom: .32in; } h1 { font-size: 41pt; letter-spacing: -.035em; line-height: .98; color: #11151c; } .n2 { color: var(--a); }
.puesto { color: #11151c; font-weight: 500; font-size: 11.5pt; margin-top: 14px; } .foto { width: 1.35in; height: 1.62in; filter: grayscale(1); } .cuerpo { gap: .5in; border-top: 2.5px solid #11151c; padding-top: .24in; grid-template-columns: minmax(0, 1fr) 2.05in; }
.sec h2 { text-transform: none; letter-spacing: -.01em; font-size: 12pt; color: #11151c; } .sec { margin-bottom: .24in; } .item { display: grid; grid-template-columns: 1.05in minmax(0, 1fr); gap: .16in; } .fecha { padding-top: 2px; } .su { color: var(--ad); }
.chips { display: block; } .chips li { padding: 4px 0; border-bottom: 1px solid #e4e7ec; } .contacto i { color: #11151c; }
@break
@case('panorama')
.cab { position: relative; background: var(--l); color: var(--sl); padding: .5in .55in .42in 2.95in; min-height: 2.15in; border-bottom: .09in solid var(--a); } .cab::before { content: ""; position: absolute; inset: 0; background: linear-gradient(115deg, transparent 58%, rgba(255,255,255,.07) 58% 74%, rgba(255,255,255,.13) 74%); }
.cab > * { position: relative; } .cab .foto { position: absolute; left: .55in; top: .42in; width: 2.05in; height: 2.05in; border-radius: 50%; border: .08in solid #fff; box-shadow: 0 6px 20px rgba(0,0,0,.22); background: var(--a); color: var(--sa); } .foto span { font-size: 46pt; }
h1, .cab .puesto { color: var(--sl); } .cab .puesto { opacity: .92; } .cab .b-contacto { margin: .17in 0 0; } .cab .sec h2 { display: none; } .cab .contacto { display: flex; flex-wrap: wrap; gap: 5px 18px; } .cab .contacto li { margin: 0; } .cab .contacto i { color: var(--sl); opacity: .8; }
.cuerpo { grid-template-columns: 2.1in minmax(0, 1fr); gap: .35in; padding: .3in .55in .35in; } .b { order: -1; padding-top: .32in; } .sec h2 { display: flex; align-items: center; gap: 10px; } .sec h2::after { content: ""; flex: 1; height: 2px; background: var(--s); }
.chips li { background: var(--s); color: var(--l); border-radius: 5px; padding: 4px 9px; } .a .item { border-left: 3px solid var(--s); padding-left: .15in; } .a .fecha { color: var(--ad); font-weight: 700; }
@break
@case('distincion')
.hoja::before { content: ""; position: absolute; inset: .25in; border: 1.6px solid var(--l); } .hoja::after { content: ""; position: absolute; inset: .32in; border: .6px solid var(--a); } .fit { padding: .58in .72in .5in; }
.cab { text-align: center; padding-bottom: .22in; } .cab .foto { margin: 0 auto .15in; width: 1.3in; height: 1.3in; border-radius: 50%; border: 3px solid #fff; outline: 1.4px solid var(--a); } h1 { font-family: 'CvSerif', Georgia, serif; font-weight: 700; font-size: 30pt; } h1 span { display: inline; }
.cab .puesto { text-transform: uppercase; letter-spacing: .24em; font-size: 8.8pt; } .cab .sec h2 { display: none; } .cab .sec { margin: .14in 0 0; } .cab .contacto { display: flex; flex-wrap: wrap; justify-content: center; gap: 4px 20px; } .cab .contacto li { margin: 0; }
.cuerpo { grid-template-columns: minmax(0, 1fr) 2.2in; border-top: 1px solid var(--a); padding-top: .24in; } .a { padding-right: .3in; } .b { border-left: 1px solid var(--a); padding-left: .3in; } .sec h2 { font-family: 'CvSerif', Georgia, serif; font-size: 13pt; text-transform: none; letter-spacing: 0; padding-bottom: 5px; border-bottom: 1px solid #e3e6ea; }
.su { font-style: italic; } .chips { display: block; } .chips li { padding: 3px 0 3px 13px; position: relative; } .chips li::before { content: ""; position: absolute; left: 0; top: 10px; width: 5px; height: 5px; background: var(--a); transform: rotate(45deg); }
@break
@case('retrato')
.fit::before { content: ""; position: absolute; top: 0; bottom: 0; right: 0; width: 2.95in; background: var(--l); } .cuerpo { grid-template-columns: minmax(0, 1fr) 2.95in; position: relative; } .a { padding: .6in .42in .35in .6in; } .b { color: var(--sl); }
.b .foto { width: 2.95in; height: 3.05in; background: linear-gradient(150deg, var(--a), var(--l)); } .b .foto span { font-size: 78pt; } .b .sec { margin: .24in .32in 0; } .b h2, .b .idiomas b { color: var(--sl); } .b h2 { padding-bottom: 6px; border-bottom: 1px solid rgba(255,255,255,.25); }
.titular { margin-bottom: .28in; } h1 { font-size: 35pt; letter-spacing: -.025em; } .n1 { font-weight: 500; font-size: 27pt; } .puesto { display: inline-block; background: var(--a); color: var(--sa); padding: 5px 13px; border-radius: 3px; margin-top: 13px; }
.b-perfil .texto { font-size: 9.6pt; } .b-perfil h2 { display: none; } .a h2 { font-size: 11pt; } .a h2 span { box-shadow: inset 0 -.45em 0 var(--s); padding-right: 6px; } .chips li { border: 1px solid rgba(255,255,255,.4); border-radius: 20px; padding: 3px 10px; } .b dt { opacity: .75; }
@break
@case('gala')
.fit { background: #fffdf8; } .cab { position: relative; background: var(--l); color: var(--sl); margin: .3in .3in 0; padding: .42in .45in .36in; display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 0 .35in; } .cab::before { content: ""; position: absolute; inset: .11in; border: 1px solid var(--a); }
.cab > * { position: relative; } h1 { font-family: 'CvSerif', Georgia, serif; font-weight: 700; font-size: 33pt; color: var(--a); } .cab .puesto { color: var(--sl); letter-spacing: .2em; text-transform: uppercase; font-size: 8.6pt; font-weight: 500; margin-top: 11px; } .cab .foto { grid-row: 1 / 3; grid-column: 2; width: 1.45in; height: 1.75in; border: 1.5px solid var(--a); padding: 5px; background: transparent; color: var(--a); } .foto span { font-family: 'CvSerif', serif; font-size: 40pt; }
.cab .sec h2 { display: none; } .cab .sec { margin: .17in 0 0; align-self: end; } .cab .contacto { display: flex; flex-wrap: wrap; gap: 5px 18px; } .cab .contacto li { margin: 0; font-size: 8.2pt; } .cuerpo { padding: .32in .55in .4in; gap: .4in; }
.sec h2 { font-family: 'CvSerif', Georgia, serif; text-transform: none; letter-spacing: 0; font-size: 14pt; display: flex; align-items: center; gap: 12px; } .sec h2::after { content: ""; flex: 1; height: 1px; background: var(--a); } .su { color: var(--ad); } .b { background: var(--s); padding: .22in .22in .05in; align-self: start; } .chips { display: block; } .chips li { padding: 4px 0; border-bottom: 1px solid rgba(0,0,0,.08); }
@break
@case('brote')
.hoja::before { content: ""; position: absolute; width: 4.6in; height: 3.7in; right: -1.1in; top: -1.35in; background: var(--s); border-radius: 58% 42% 47% 53% / 45% 52% 48% 55%; } .hoja::after { content: ""; position: absolute; width: 2.6in; height: 2.3in; left: -1.15in; bottom: -1in; background: var(--a); opacity: .3; border-radius: 47% 53% 60% 40% / 55% 42% 58% 45%; } .fit { position: relative; z-index: 1; padding: .5in .55in .4in; }
.cab { display: flex; align-items: center; gap: .32in; margin-bottom: .3in; } .foto { width: 1.75in; height: 1.75in; border-radius: 57% 43% 46% 54% / 48% 55% 45% 52%; box-shadow: .1in .1in 0 var(--a); } h1 { font-size: 31pt; letter-spacing: -.02em; } .n1 { color: var(--a); } .puesto { color: var(--l); }
.cuerpo { grid-template-columns: minmax(0, 1fr) 2.3in; gap: .32in; } .sec h2 { text-transform: none; letter-spacing: 0; font-size: 10.5pt; } .sec h2 span { display: inline-block; background: var(--l); color: var(--sl); padding: 4px 15px; border-radius: 30px; } .b .sec { background: var(--s); border-radius: 20px; padding: .17in; margin-bottom: .14in; } .b .sec h2 span { background: none; color: var(--l); padding: 0; }
.chips li { background: #fff; color: var(--l); border-radius: 20px; padding: 4px 11px; } .a .item { padding-left: .22in; position: relative; } .a .item::before { content: ""; position: absolute; left: 0; top: 5px; width: 10px; height: 10px; border-radius: 0 60% 60% 60%; background: var(--a); }
@break
@case('bitacora')
.fit { padding: .5in .55in .4in; counter-reset: s; } .cab { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 0 .3in; padding-bottom: .25in; } .cab .foto { grid-column: 2; grid-row: 1 / 3; width: 1.5in; height: 1.5in; border-radius: 14px; } h1 { font-size: 33pt; letter-spacing: -.03em; } h1 span { display: inline; } .n2 { color: var(--a); }
.cab .sec h2 { display: none; } .cab .sec { margin: .15in 0 0; } .cab .contacto { display: flex; flex-wrap: wrap; gap: 5px 18px; } .cab .contacto li { margin: 0; } .cuerpo { gap: .35in; grid-template-columns: minmax(0, 1fr) 2.05in; }
.a { position: relative; padding-left: 1.22in; } .a::before { content: ""; position: absolute; left: 1.02in; top: 6px; bottom: .1in; width: 2.5px; background: var(--s); } .a .sec h2 { position: relative; font-size: 11.5pt; } .a .sec h2::before { counter-increment: s; content: "0" counter(s); position: absolute; left: -.34in; top: -2px; width: .28in; height: .28in; border-radius: 50%; background: var(--l); color: var(--sl); display: flex; align-items: center; justify-content: center; font-size: 7.5pt; letter-spacing: 0; }
.a .item { position: relative; padding-left: .08in; } .a .item::before { content: ""; position: absolute; left: -.247in; top: 5px; width: 9px; height: 9px; border-radius: 50%; background: #fff; border: 2.5px solid var(--a); } .a .fecha { position: absolute; left: -1.22in; width: .92in; text-align: right; top: 2px; color: var(--l); line-height: 1.3; } .a .texto { padding-left: .08in; }
.b { background: var(--s); border-radius: 14px; padding: .2in .2in 0; } .chips li { background: #fff; border-radius: 6px; padding: 4px 9px; }
@break
@case('mosaico')
.hoja { background: #eef1f5; } .fit { padding: .3in; } .cuerpo { grid-template-columns: minmax(0, 1fr) 2.45in; gap: .14in; } .col { display: flex; flex-direction: column; gap: .14in; } .col > * { background: #fff; border-radius: 16px; padding: .22in .25in; margin: 0; }
.titular { background: var(--l) !important; padding: .36in .3in !important; } .titular h1 { color: var(--sl); font-size: 30pt; letter-spacing: -.02em; } .titular .puesto { color: var(--sl); opacity: .85; } .col > .foto { width: 100%; height: 2.45in; padding: 0; background: linear-gradient(140deg, var(--a), var(--l)) !important; } .foto span { font-size: 64pt; }
.b-contacto { background: var(--a) !important; color: var(--sa); } .b-contacto h2, .b-contacto i { color: var(--sa) !important; } .b-hab { background: var(--s) !important; } .b-idi { background: var(--l) !important; color: var(--sl); } .b-idi h2, .b-idi b { color: var(--sl) !important; } .chips li { background: #fff; color: var(--l); border-radius: 8px; padding: 5px 10px; font-weight: 600; } .b-exp { flex: 1; } .b > :last-child { flex: 1; }
.a .item { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 0 12px; } .a .fecha { order: 2; background: var(--s); color: var(--l); border-radius: 20px; padding: 3px 10px; align-self: start; }
@break
@case('dueto')
.fit::before { content: ""; position: absolute; inset: 0 auto 0 0; width: 3.05in; background: var(--s); z-index: -1; } .hoja::after { content: "{{ mb_substr($c->primer_nombre ?: $c->primer_apellido, 0, 1) }}"; position: absolute; right: -.1in; top: -.95in; font: 700 250pt/1 'CvSerif', Georgia, serif; color: var(--l); opacity: .06; } .fit { position: relative; z-index: 1; }
.cab { padding: .5in .55in .3in; } h1 { font-size: 38pt; letter-spacing: -.03em; line-height: 1; } .n2 { color: var(--a); padding-left: .9in; } .cab .puesto { padding-left: .93in; color: var(--l); font-size: 11.5pt; } .cuerpo { grid-template-columns: 3.05in minmax(0, 1fr); } .b { order: -1; padding: 0 .3in .3in .55in; } .a { padding: 0 .55in .3in .38in; }
.b .foto { width: 2.05in; height: 2.3in; margin-bottom: .24in; border-radius: 4px 60px 4px 4px; } .foto span { font-size: 54pt; } .sec h2 { font-size: 9.5pt; letter-spacing: .16em; border-top: 2.5px solid var(--a); display: inline-block; padding-top: 7px; } .a .item { padding-bottom: 11px; border-bottom: 1px solid #e6e9ee; } .a .item:last-child { border: 0; } .a .fecha { color: var(--ad); font-weight: 700; } .chips li { background: var(--l); color: var(--sl); padding: 4px 10px; border-radius: 3px; } .b .contacto i { color: var(--l); }
@break
@case('capital')
.fit { padding: .55in .6in .4in; } .cab { display: grid; grid-template-columns: 1.75in minmax(0, 1fr); gap: 0 .32in; padding-bottom: .3in; align-items: center; } .cab .foto { grid-row: 1 / 3; width: 1.75in; height: 1.95in; box-shadow: inset 0 -.09in 0 var(--a); position: relative; } .cab .foto::after { content: ""; position: absolute; left: 0; right: 0; bottom: 0; height: .09in; background: var(--a); } .foto span { font: 700 66pt/1 'CvSerif', Georgia, serif; }
h1 { font-family: 'CvSerif', Georgia, serif; font-weight: 700; font-size: 34pt; } .cab { row-gap: .14in; } .cab .titular { align-self: end; } .cab .sec { margin: 0; align-self: start; } .cab .sec h2 { display: none; } .cab .contacto { display: grid; grid-template-columns: 1fr 1fr; gap: 6px 16px; } .cab .contacto li { margin: 0; }
.cuerpo { display: block; } .a .sec { display: grid; grid-template-columns: 1.75in minmax(0, 1fr); gap: 0 .32in; border-top: 1px solid var(--l); padding-top: .15in; } .a .sec h2 { grid-row: 1 / 30; font-size: 9.5pt; } .a .sec > :not(h2) { grid-column: 2; } .a .item { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 0 14px; } .a .fecha { order: 2; color: var(--ad); font-weight: 700; }
.b { background: var(--l); margin-top: .22in; padding: .26in .3in .08in; columns: 3; column-gap: .32in; color: var(--sl); } .b .sec { break-inside: avoid; } .b h2, .b .idiomas b, .b .ref b { color: var(--sl); } .chips { display: block; } .chips li { padding: 2.5px 0; }
@break
@endswitch
</style></head><body><div class="hoja"><div class="fit p-{{ $estilo }}">
@if($orden[0])<header class="cab">@foreach($orden[0] as $b)@include('cv._premium-bloque')@endforeach</header>@endif
<div class="cuerpo"><main class="col a">@foreach($orden[1] as $b)@include('cv._premium-bloque')@endforeach</main><aside class="col b">@foreach($orden[2] as $b)@include('cv._premium-bloque')@endforeach</aside></div>
</div></div>
@include('cv._una-hoja')</body></html>
