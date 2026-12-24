@php
    use App\Services\Libros\Maquetador as M;
    $in = fn ($v) => rtrim(rtrim(number_format($v, 4, '.', ''), '0'), '.').'in';
    $grande = $t['ancho'] >= 7;
    $cuerpo = $grande ? '12pt' : '11pt';
    $toc = fn ($k) => $estado['toc'][$k] ?? '000';
    $marca = fn ($k) => $marcas ? '<span class="marca">@@M'.$k.'@@</span>' : '';
    $anio = now()->year;
@endphp
<!DOCTYPE html>
<html lang="{{ $libro->idioma }}">
<head>
<meta charset="utf-8">
<title>{{ $libro->titulo }}</title>
<style>
{!! $fuentes !!}
@page { size: {{ $in($t['ancho']) }} {{ $in($t['alto']) }}; margin: {{ $in($m['arriba']) }} {{ $in($m['exterior']) }} {{ $in($m['abajo']) }} {{ $in($m['interior']) }}; }
@page :right { margin-left: {{ $in($m['interior']) }}; margin-right: {{ $in($m['exterior']) }};
  @bottom-right { content: counter(page); font: 9.5pt '{{ $familia }}', serif; color: #333; vertical-align: top; padding-top: .18in; } }
@page :left { margin-left: {{ $in($m['exterior']) }}; margin-right: {{ $in($m['interior']) }};
  @bottom-left { content: counter(page); font: 9.5pt '{{ $familia }}', serif; color: #333; vertical-align: top; padding-top: .18in; }
  @top-left { content: {!! M::cssTexto(mb_strtoupper($libro->titulo)) !!}; font: 7.5pt 'Cinzel', serif; letter-spacing: .12em; color: #666; vertical-align: bottom; padding-bottom: .16in; } }
@page sin { @bottom-left { content: none } @bottom-right { content: none } @top-left { content: none } @top-right { content: none } }
@foreach($caps as $c)
@page c{{ $c->id }}:right { @top-right { content: {!! M::cssTexto($c->titulo) !!}; font: italic 8.5pt '{{ $familia }}', serif; color: #666; vertical-align: bottom; padding-bottom: .16in; } }
@endforeach
@page apertura:right { @top-right { content: none } }
@page apertura:left { @top-left { content: none } }

html { font-family: '{{ $familia }}', Georgia, serif; font-size: {{ $cuerpo }}; color: #111; }
body { margin: 0; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
p { margin: 0; text-align: justify; text-indent: 1.4em; line-height: 1.5; orphans: 2; widows: 2; hyphens: auto; }
h2 + p, h3 + p, blockquote + p, ul + p, ol + p, .inicio + p, hr + p { text-indent: 0; }
h2 { font-size: 1.12em; font-weight: 600; margin: 1.4em 0 .6em; text-align: left; break-after: avoid; letter-spacing: .01em; }
h3 { font-size: 1em; font-style: italic; font-weight: 600; margin: 1.1em 0 .4em; break-after: avoid; }
blockquote { margin: 1em 1.6em; font-style: italic; color: #333; border-left: 1.5pt solid #999; padding-left: .9em; }
blockquote p { text-indent: 0; }
ul, ol { margin: .6em 0 .6em 1.4em; padding: 0; line-height: 1.5; }
li { margin: .2em 0; }
hr { border: 0; text-align: center; margin: 1.2em 0; } hr::after { content: '❦'; font-size: 1.1em; color: #555; }
strong { font-weight: 700; }
.marca { position: absolute; font-size: 1px; color: #fff; }

.sin { page: sin; }
.salto { break-before: page; }
.blanca { page: sin; break-before: page; height: 1in; }
.centro { text-align: center; }

/* Portadilla y portada interior */
.portadilla { padding-top: 2.2in; text-align: center; font-family: 'Cinzel', serif; font-size: 15pt; letter-spacing: .08em; }
.portada { text-align: center; padding-top: 1.4in; break-before: page; }
.portada h1 { font-size: 26pt; line-height: 1.15; font-weight: 600; margin: 0; }
.portada .sub { font-size: 13pt; font-style: italic; margin-top: .25in; color: #333; }
.portada .orn { margin: .45in auto; width: 1in; border-top: .8pt solid #555; }
.portada .autor { font-family: 'Cinzel', serif; font-size: 12.5pt; letter-spacing: .1em; }
.legal { break-before: page; font-size: 8.5pt; line-height: 1.45; color: #333; padding-top: {{ $in($t['alto'] - $m['arriba'] - $m['abajo'] - 3.2) }}; }
.legal p { text-indent: 0; text-align: left; margin-bottom: .55em; }
.dedicatoria { break-before: page; padding-top: 2in; text-align: center; font-style: italic; font-size: 1.05em; line-height: 1.6; white-space: pre-line; }

/* Índice */
.indice { page: apertura; break-before: right; }
.indice h1, .capitulo h1.titulo, .extra h1 { font-weight: 600; }
.indice h1 { font-family: 'Cinzel', serif; text-align: center; font-size: 15pt; letter-spacing: .12em; margin: .6in 0 .35in; }
.indice ol { list-style: none; margin: 0; padding: 0; }
.indice li { display: flex; align-items: baseline; gap: .4em; margin: .38em 0; line-height: 1.3; }
.indice .n { width: 1.8em; flex: none; color: #555; font-variant-numeric: oldstyle-nums; }
.indice .t { flex: 0 1 auto; }
.indice .puntos { flex: 1; border-bottom: .6pt dotted #888; transform: translateY(-.22em); min-width: .5in; }
.indice .p { flex: none; font-variant-numeric: oldstyle-nums; }

/* Apertura de capítulo */
.capitulo { break-before: page; }
.capitulo .cab { padding-top: 1.35in; text-align: center; margin-bottom: .45in; }
.capitulo .num { font-family: 'Cinzel', serif; font-size: 10pt; letter-spacing: .3em; color: #555; }
.capitulo h1.titulo { font-size: 21pt; line-height: 1.2; margin: .14in 0 0; }
.capitulo .orn { margin: .2in auto 0; color: #777; font-size: 12pt; }
.capitulo .texto > p:first-child { text-indent: 0; }
.capitulo .texto > p:first-child::first-letter { float: left; font-size: 3.4em; line-height: .82; padding: .06em .08em 0 0; font-weight: 600; }
.capitulo .texto > p:first-child::first-line { font-variant: small-caps; letter-spacing: .03em; }
.extra { break-before: page; page: apertura; }
.extra .cab { padding-top: 1.35in; text-align: center; margin-bottom: .4in; }
.extra h1 { font-size: 18pt; margin: 0; }
.notas { page: sin; break-before: page; }
.notas h1 { font-family: 'Cinzel', serif; font-size: 12pt; letter-spacing: .2em; text-align: center; margin: .3in 0 .3in; font-weight: 400; color: #555; }
.notas .renglon { border-bottom: .5pt solid #bbb; height: .34in; }
</style>
</head>
<body>

{{-- Páginas 1-4: portadilla, reverso en blanco, portada interior, página legal --}}
<div class="sin portadilla">{{ $libro->titulo }}</div>
<div class="blanca"></div>
<div class="sin portada">
    <h1>{{ $libro->titulo }}</h1>
    @if($libro->subtitulo)<div class="sub">{{ $libro->subtitulo }}</div>@endif
    <div class="orn"></div>
    <div class="autor">{{ mb_strtoupper($libro->autor()) }}</div>
</div>
<div class="sin legal">
    <p><strong>{{ $libro->tituloCompleto() }}</strong></p>
    <p>© {{ $anio }} {{ $libro->autor() }}. Todos los derechos reservados.</p>
    <p>Ninguna parte de esta publicación puede ser reproducida, almacenada o transmitida en forma alguna ni por ningún medio sin el permiso previo y por escrito del autor, salvo citas breves en reseñas.</p>
    @if($libro->tipo === 'novela' || $libro->tipo === 'cuentos')<p>Esta es una obra de ficción. Los nombres, personajes, lugares y sucesos son producto de la imaginación del autor o se usan de forma ficticia.</p>@endif
    @if(in_array($libro->tipo, ['guia', 'espiritual'], true))<p>Este libro tiene fines informativos y de reflexión. No sustituye la orientación de un profesional de la salud, legal o financiero.</p>@endif
    @if($libro->isbn && ($conIsbn ?? false))<p>ISBN: {{ $libro->isbn }}</p>@endif
    <p>{{ $libro->edicion ? 'Edición '.$libro->edicion : 'Primera edición' }}: {{ now()->locale('es')->translatedFormat('F \d\e Y') }}</p>
</div>

@if($libro->dedicatoria)<div class="sin dedicatoria">{{ $libro->dedicatoria }}</div>@endif
@if($libro->epigrafe)<div class="sin dedicatoria">{{ $libro->epigrafe }}</div>@endif

{{-- Índice: siempre en página derecha --}}
@if((4 + ($libro->dedicatoria ? 1 : 0) + ($libro->epigrafe ? 1 : 0)) % 2 === 1)<div class="blanca"></div>@endif
<section class="indice">
    <h1>Índice</h1>
    <ol>
        @foreach($caps as $c)
            <li><span class="n">{{ $loop->iteration }}.</span><span class="t">{{ $c->titulo }}</span><span class="puntos"></span><span class="p">{{ $toc($c->id) }}</span></li>
        @endforeach
        @if($libro->agradecimientos)<li><span class="n"></span><span class="t">Agradecimientos</span><span class="puntos"></span><span class="p">{{ $toc('agradecimientos') }}</span></li>@endif
        @if($libro->sobre_autor)<li><span class="n"></span><span class="t">Sobre el autor</span><span class="puntos"></span><span class="p">{{ $toc('sobre_autor') }}</span></li>@endif
    </ol>
</section>

{{-- Capítulos: cada uno empieza en página derecha (se agrega una en blanco si hace falta) --}}
@foreach($caps as $c)
    @if(in_array($c->id, $estado['blancos'], true))<div class="blanca"></div>@endif
    <section class="capitulo" style="page: c{{ $c->id }}">
        <div class="cab">{!! $marca($c->id) !!}
            <div class="num">CAPÍTULO {{ $loop->iteration }}</div>
            <h1 class="titulo">{{ $c->titulo }}</h1>
            <div class="orn">❦</div>
        </div>
        <div class="texto">{!! M::html($c->contenido) !!}</div>
    </section>
@endforeach

@if($libro->agradecimientos)
    <section class="extra"><div class="cab">{!! $marca('agradecimientos') !!}<h1>Agradecimientos</h1></div><div class="texto">{!! M::html($libro->agradecimientos) !!}</div></section>
@endif
@if($libro->sobre_autor)
    <section class="extra"><div class="cab">{!! $marca('sobre_autor') !!}<h1>Sobre el autor</h1></div><div class="texto">{!! M::html($libro->sobre_autor) !!}</div></section>
@endif

{{-- Páginas de notas para llegar al mínimo de KDP y a un total par --}}
@for($i = 0; $i < ($estado['relleno'] ?? 0); $i++)
    <div class="notas"><h1>NOTAS</h1>@for($r = 0; $r < ($grande ? 22 : 17); $r++)<div class="renglon"></div>@endfor</div>
@endfor
</body>
</html>
