@php
    // $u = píxeles por pulgada: 96 para el PDF impreso; mayor para la imagen del eBook.
    $px = fn ($in) => round($in * $u, 2).'px';
    $c1 = $libro->portada_color1; $c2 = $libro->portada_color2;
    $pl = $libro->portada_plantilla;
    $s = $p['sangrado']; $tapa = $p['tapa']; $alto = $p['altoTapa']; $lomo = $p['lomo'];
    // ebook = solo la portada; contra = solo la contraportada (PDF para leer); impresa = todo con lomo y sangrado
    $soloFrente = $modo === 'ebook'; $soloAtras = $modo === 'contra';
    if ($soloAtras) $s = 0;
    $W = ($soloFrente || $soloAtras) ? $tapa : $p['ancho']; $H = ($soloFrente || $soloAtras) ? $alto : $p['alto'];
    $xFrente = $soloFrente ? 0 : $s + $tapa + $lomo; $yTapa = ($soloFrente || $soloAtras) ? 0 : $s;
    $xAtras = $s; $seguro = 0.4;
    $titulo = $libro->titulo; $largo = mb_strlen($titulo);
    $tamTit = $largo > 60 ? 0.36 : ($largo > 38 ? 0.46 : ($largo > 22 ? 0.58 : 0.72)); // pulgadas, en 6 in de ancho
    $tamTit *= $tapa / 6;
    $oscuro = in_array($pl, ['mistico', 'clasico', 'moderno', 'foto'], true);
    $tinta = $oscuro ? '#ffffff' : $c1;
    // Cielo de estrellas determinista por libro
    mt_srand($libro->id * 7919);
    $estrellas = '';
    for ($i = 0; $i < 260; $i++) { $estrellas .= '<circle cx="'.mt_rand(0, 1000).'" cy="'.mt_rand(0, 1000).'" r="'.(mt_rand(2, 14) / 10).'" fill="#fff" opacity="'.(mt_rand(15, 95) / 100).'"/>'; }
    $cielo = 'data:image/svg+xml;base64,'.base64_encode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1000 1000" preserveAspectRatio="none">'.$estrellas.'</svg>');
    $atras = $libro->contraportada ?: trim(strip_tags(str_replace(['<br>', '<br/>', '</p>', '</li>'], "\n", (string) $libro->descripcion)));
    $atras = \Illuminate\Support\Str::limit($atras, 900);
@endphp
<!DOCTYPE html>
<html lang="{{ $libro->idioma }}"><head><meta charset="utf-8"><title>Portada</title>
<style>
{!! $fuentes !!}
@page { size: {{ $px($W) }} {{ $px($H) }}; margin: 0; }
* { box-sizing: border-box; margin: 0; padding: 0; }
html, body { width: {{ $px($W) }}; height: {{ $px($H) }}; overflow: hidden; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
.lienzo { position: relative; width: {{ $px($W) }}; height: {{ $px($H) }}; overflow: hidden;
@switch($pl)
  @case('mistico') background: radial-gradient(ellipse at {{ ($soloFrente || $soloAtras) ? '50%' : '75%' }} 38%, {{ $c1 }} 0%, #0b1026 55%, #05060f 100%); @break
  @case('clasico') background: {{ $c1 }}; @break
  @case('moderno') background: {{ $c1 }}; @break
  @case('minimal') background: #f7f4ee; @break
  @default background: {{ $c1 }};
@endswitch
}
.cielo { position: absolute; inset: 0; background: url('{{ $cielo }}') center/100% 100% no-repeat; opacity: .9; }
.panel { position: absolute; top: {{ $px($yTapa) }}; height: {{ $px($alto) }}; }
.frente { left: {{ $px($xFrente) }}; width: {{ $px($tapa + ($soloFrente ? 0 : $s)) }}; }
.atras { left: 0; width: {{ $px($s + $tapa) }}; }
.contenido { position: absolute; top: {{ $px($seguro) }}; bottom: {{ $px($seguro) }}; left: {{ $px($seguro) }}; width: {{ $px($tapa - 2 * $seguro) }}; display: flex; flex-direction: column; align-items: center; text-align: center; color: {{ $tinta }}; }
.atras .contenido { left: {{ $px($s + $seguro) }}; text-align: left; align-items: stretch; }
.titulo { font-size: {{ $px($tamTit) }}; line-height: 1.08; overflow-wrap: break-word; }
.sub { font-size: {{ $px(0.2 * $tapa / 6) }}; line-height: 1.35; margin-top: {{ $px(.22) }}; opacity: .92; }
.autor { margin-top: auto; font-size: {{ $px(0.22 * $tapa / 6) }}; letter-spacing: .14em; }
.foto-frente { position: absolute; inset: 0; background-size: cover; background-position: center; }
.luz { position: absolute; left: 50%; top: 60%; width: {{ $px($tapa * .9) }}; height: {{ $px($tapa * .9) }}; transform: translate(-50%, -50%); border-radius: 50%;
       background: radial-gradient(circle, {{ $c2 }}cc 0%, {{ $c2 }}44 28%, transparent 68%); filter: blur({{ $px(.05) }}); }
.contra { font-family: 'Lora', serif; font-size: {{ $px(.165) }}; line-height: 1.6; white-space: pre-line; margin-top: {{ $px(.3) }}; }
.contra-tit { font-size: {{ $px(.3) }}; line-height: 1.15; }
.contra-autor { margin-top: {{ $px(.35) }}; font-size: {{ $px(.15) }}; letter-spacing: .12em; opacity: .85; }
.contra-linea { width: {{ $px(.8) }}; margin-top: {{ $px(.22) }}; border-top: {{ $px(.015) }} solid currentColor; opacity: .6; }
/* Místico: portal de luz con rayos y horizonte */
.rayos { position: absolute; left: 50%; top: 60%; width: {{ $px($tapa * 1.6) }}; height: {{ $px($tapa * 1.6) }}; transform: translate(-50%, -50%);
  background: repeating-conic-gradient(from 0deg, {{ $c2 }}22 0deg 3deg, transparent 3deg 14deg); border-radius: 50%;
  -webkit-mask: radial-gradient(circle, #000 0%, transparent 62%); mask: radial-gradient(circle, #000 0%, transparent 62%); }
.portal { position: absolute; left: 50%; top: 60%; width: {{ $px($tapa * .34) }}; height: {{ $px($tapa * .52) }}; transform: translate(-50%, -50%);
  border-radius: {{ $px($tapa * .17) }} {{ $px($tapa * .17) }} {{ $px(.04) }} {{ $px(.04) }};
  background: radial-gradient(ellipse at 50% 78%, #fffbea 0%, {{ $c2 }} 32%, {{ $c2 }}55 62%, transparent 100%);
  box-shadow: 0 0 {{ $px(.5) }} {{ $px(.12) }} {{ $c2 }}77, inset 0 0 {{ $px(.25) }} #fff8; border: {{ $px(.02) }} solid {{ $c2 }}aa; }
.horizonte { position: absolute; left: 0; right: 0; bottom: 0; height: 30%; background: linear-gradient(180deg, transparent, #000a 70%); }
.horizonte::before { content: ''; position: absolute; left: {{ ($soloFrente || $soloAtras) ? '8%' : '54%' }}; right: 4%; top: 0; height: {{ $px(.02) }}; background: linear-gradient(90deg, transparent, {{ $c2 }}cc, transparent); }
.codigo { position: absolute; right: {{ $px($seguro - .15) }}; bottom: {{ $px($seguro - .15) }}; width: {{ $px(2.1) }}; height: {{ $px(1.3) }}; }
.lomo { position: absolute; top: 0; height: 100%; left: {{ $px($s + $tapa) }}; width: {{ $px($lomo) }}; display: flex; align-items: center; justify-content: center; }
.lomo .txt { writing-mode: vertical-rl; display: flex; align-items: center; gap: {{ $px(.35) }}; white-space: nowrap; font-size: {{ $px(min(.17, $lomo * .45)) }}; color: {{ $tinta }}; }
@switch($pl)
  @case('mistico')
    .titulo { font-family: 'Cinzel', serif; font-weight: 700; color: {{ $c2 }}; text-shadow: 0 0 {{ $px(.12) }} {{ $c2 }}88; letter-spacing: .03em; margin-top: {{ $px(.55) }}; }
    .sub { font-family: 'Lora', serif; font-style: italic; color: #e8e6ff; }
    .autor { font-family: 'Montserrat', sans-serif; font-weight: 600; color: #fff; }
    .contra-tit { font-family: 'Cinzel', serif; color: {{ $c2 }}; } .contra { color: #e9e9f5; }
    .lomo .txt { font-family: 'Cinzel', serif; color: {{ $c2 }}; }
    @break
  @case('clasico')
    .marco { position: absolute; inset: {{ $px(.32) }}; border: {{ $px(.03) }} solid {{ $c2 }}; outline: {{ $px(.012) }} solid {{ $c2 }}; outline-offset: {{ $px(-.1) }}; }
    .titulo { font-family: 'Playfair Display', serif; font-weight: 900; margin-top: {{ $px(1.1) }}; }
    .sub { font-family: 'Playfair Display', serif; font-style: italic; color: {{ $c2 }}; }
    .autor { font-family: 'Cinzel', serif; color: {{ $c2 }}; }
    .contra-tit { font-family: 'Playfair Display', serif; font-weight: 700; color: {{ $c2 }}; } .contra { color: #f3efe6; }
    .lomo .txt { font-family: 'Cinzel', serif; color: {{ $c2 }}; }
    @break
  @case('moderno')
    .bloque { position: absolute; left: 0; right: 0; bottom: 0; height: 38%; background: {{ $c2 }}; }
    .titulo { font-family: 'Montserrat', sans-serif; font-weight: 800; text-transform: uppercase; text-align: left; align-self: stretch; margin-top: {{ $px(.4) }}; letter-spacing: -.01em; }
    .sub { font-family: 'Montserrat', sans-serif; text-align: left; align-self: stretch; }
    .autor { font-family: 'Montserrat', sans-serif; font-weight: 800; color: {{ $c1 }}; align-self: stretch; text-align: left; }
    .contra-tit { font-family: 'Montserrat', sans-serif; font-weight: 800; text-transform: uppercase; } .contra { color: #fff; font-family: 'Montserrat', sans-serif; }
    .lomo .txt { font-family: 'Montserrat', sans-serif; font-weight: 800; }
    @break
  @case('minimal')
    .titulo { font-family: 'Playfair Display', serif; font-weight: 400; font-style: italic; margin-top: {{ $px(1.6) }}; }
    .linea { width: {{ $px(.9) }}; border-top: {{ $px(.02) }} solid {{ $c2 }}; margin: {{ $px(.3) }} auto 0; }
    .sub { font-family: 'Lora', serif; color: #444; }
    .autor { font-family: 'Cinzel', serif; color: {{ $c1 }}; }
    .contra-tit { font-family: 'Playfair Display', serif; font-style: italic; } .contra { color: #333; }
    .lomo .txt { font-family: 'Cinzel', serif; color: {{ $c1 }}; }
    @break
  @default
    .sombra { position: absolute; inset: 0; background: linear-gradient(180deg, rgba(0,0,0,.55) 0%, rgba(0,0,0,0) 35%, rgba(0,0,0,0) 60%, rgba(0,0,0,.7) 100%); }
    .titulo { font-family: 'Playfair Display', serif; font-weight: 900; text-shadow: 0 {{ $px(.02) }} {{ $px(.1) }} rgba(0,0,0,.6); margin-top: {{ $px(.2) }}; }
    .sub { font-family: 'Lora', serif; font-style: italic; text-shadow: 0 0 {{ $px(.08) }} rgba(0,0,0,.7); }
    .autor { font-family: 'Montserrat', sans-serif; font-weight: 600; text-shadow: 0 0 {{ $px(.08) }} rgba(0,0,0,.7); }
    .contra-tit { font-family: 'Playfair Display', serif; font-weight: 700; } .contra { color: #fff; }
    .lomo .txt { font-family: 'Montserrat', sans-serif; font-weight: 600; }
@endswitch
</style></head>
<body><div class="lienzo">
    @if($pl === 'mistico')<div class="cielo"></div><div class="horizonte"></div>@endif

    @unless($soloFrente)
        {{-- Contraportada (KDP pone el código de barras abajo a la derecha: esa zona queda libre) --}}
        <div class="panel atras">
            <div class="contenido">
                <div class="contra-tit">{{ $libro->titulo }}</div>
                <div class="contra-linea"></div>
                @if($atras)<div class="contra">{{ $atras }}</div>@endif
                <div class="contra-autor">{{ mb_strtoupper($libro->autor()) }}</div>
            </div>
            @if($soloAtras && !empty($barras))
                {{-- Como lo imprime Amazon: recuadro blanco abajo a la derecha con el ISBN y su código de barras --}}
                <div style="position:absolute;right:{{ $px(.25) }};bottom:{{ $px(.25) }};width:{{ $px(2) }};height:{{ $px(1.2) }};background:#fff;display:flex;flex-direction:column;align-items:center;justify-content:center;padding:{{ $px(.08) }}">
                    <div style="font-family:'Montserrat',sans-serif;font-size:{{ $px(.09) }};color:#000;letter-spacing:.06em;margin-bottom:{{ $px(.04) }}">ISBN {{ $libro->isbn }}</div>
                    <div style="width:{{ $px(1.75) }};height:{{ $px(.78) }}">{!! str_replace('<svg ', '<svg preserveAspectRatio="none" style="width:100%;height:100%" ', $barras) !!}</div>
                    <div style="font-family:'Montserrat',sans-serif;font-size:{{ $px(.1) }};color:#000;letter-spacing:.18em;margin-top:{{ $px(.02) }}">{{ preg_replace('/\D/', '', $libro->isbn) }}</div>
                </div>
            @endif
        </div>
        {{-- Lomo: texto solo con más de 79 páginas --}}
        @unless($soloAtras)<div class="lomo">@if($conLomo)<div class="txt"><b>{{ \Illuminate\Support\Str::limit($libro->titulo, 60) }}</b><span>{{ $libro->autor() }}</span></div>@endif</div>@endunless
    @endunless

    {{-- Portada --}}
    @unless($soloAtras)
    <div class="panel frente">
        @if($pl === 'foto' && $imagen)<div class="foto-frente" style="background-image:url('{{ $imagen }}')"></div><div class="sombra"></div>@endif
        @if($pl === 'mistico')<div class="rayos"></div><div class="luz"></div><div class="portal"></div>@if($imagen)<div class="foto-frente" style="background-image:url('{{ $imagen }}');opacity:.35;mix-blend-mode:screen"></div>@endif @endif
        @if($pl === 'clasico')<div class="marco"></div>
            <div style="position:absolute;left:20%;right:20%;top:62%;display:flex;align-items:center;gap:{{ $px(.18) }}">
                <span style="flex:1;border-top:{{ $px(.015) }} solid {{ $c2 }}"></span>
                <span style="width:{{ $px(.32) }};height:{{ $px(.32) }};transform:rotate(45deg);border:{{ $px(.02) }} solid {{ $c2 }};display:grid;place-items:center"><span style="width:45%;height:45%;background:{{ $c2 }}"></span></span>
                <span style="flex:1;border-top:{{ $px(.015) }} solid {{ $c2 }}"></span></div>@endif
        @if($pl === 'moderno')<div class="bloque"></div>
            <div style="position:absolute;right:{{ $px(.25) }};bottom:{{ $px(.05) }};font-family:'Montserrat',sans-serif;font-weight:800;font-size:{{ $px($tapa * .62) }};line-height:.8;color:{{ $c1 }};opacity:.14">{{ mb_strtoupper(mb_substr($titulo, 0, 1)) }}</div>@endif
        @if($pl === 'minimal')
            <div style="position:absolute;left:50%;top:66%;width:{{ $px($tapa * .42) }};height:{{ $px($tapa * .42) }};transform:translate(-50%,-50%);border-radius:50%;border:{{ $px(.02) }} solid {{ $c2 }};background:radial-gradient(circle,{{ $c2 }}22,transparent 70%)"></div>
            <div style="position:absolute;left:18%;right:18%;top:calc(66% + {{ $px($tapa * .21) }});border-top:{{ $px(.015) }} solid {{ $c1 }};opacity:.5"></div>@endif
        <div class="contenido">
            <div class="titulo">{{ $titulo }}</div>
            @if($pl === 'minimal')<div class="linea"></div>@endif
            @if($libro->subtitulo)<div class="sub">{{ $libro->subtitulo }}</div>@endif
            @if($pl !== 'foto' && $imagen && in_array($pl, ['clasico', 'minimal', 'moderno'], true))
                <div style="margin-top:{{ $px(.35) }};width:{{ $px($tapa * .55) }};height:{{ $px($tapa * .55) }};border-radius:{{ $pl === 'moderno' ? $px(.12) : '50%' }};background:url('{{ $imagen }}') center/cover;box-shadow:0 0 0 {{ $px(.04) }} {{ $c2 }};{{ $pl === 'moderno' ? 'position:relative;z-index:1' : '' }}"></div>
            @endif
            <div class="autor">{{ mb_strtoupper($libro->autor()) }}</div>
        </div>
    </div>
    @endunless
</div>
<script>document.fonts.ready.then(() => { window.tarjetaLista = true; });</script>
</body></html>
