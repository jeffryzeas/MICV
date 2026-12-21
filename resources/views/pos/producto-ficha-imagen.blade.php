{{-- Ficha del producto para publicar en WhatsApp (1080 × 1350, se captura a doble resolución). --}}
@php
    $c = $marca['colores'];
    $pri = $c['principal']; $acc = $c['acento']; $osc = $c['oscuro'];
    $tinta = \App\Support\Color::luminancia($pri) < 0.2 ? $pri : '#0f172a';
    $nombre = $p->nombre;
    $tam = mb_strlen($nombre) > 46 ? 50 : (mb_strlen($nombre) > 28 ? 60 : 72);
    $inicial = mb_strtoupper(mb_substr($negocio ?: 'N', 0, 1));
    $disponible = $p->tipo === 'servicio' || !$p->controla_stock || (float) $p->stock > 0;
@endphp
<!DOCTYPE html>
<html lang="es"><head><meta charset="utf-8"><title>{{ $nombre }}</title>
<style>
{!! $fuentesCss !!}
*{box-sizing:border-box;margin:0;padding:0}
html,body{width:1080px;height:1350px;background:#fff}
body{font-family:'CvSans',Arial,sans-serif;color:#0f172a;-webkit-font-smoothing:antialiased}
.ficha{position:relative;width:1080px;height:1350px;overflow:hidden;background:#fff;display:flex;flex-direction:column}
.top{display:flex;align-items:center;gap:22px;padding:34px 56px;background:{{ $pri }};color:#fff;position:relative}
.top:after{content:'';position:absolute;left:0;right:0;bottom:-10px;height:10px;background:{{ $acc }}}
.logo{width:92px;height:92px;border-radius:50%;background:#fff;display:grid;place-items:center;overflow:hidden;flex:none;box-shadow:0 0 0 4px rgba(255,255,255,.35)}
.logo img{width:100%;height:100%;object-fit:contain}
.logo b{font-size:46px;font-weight:800;color:{{ $pri }}}
.neg{min-width:0}
.neg strong{display:block;font-size:40px;font-weight:800;line-height:1.1;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:860px}
.neg span{display:block;margin-top:6px;font-size:22px;font-weight:500;opacity:.85}
.foto{position:relative;height:560px;flex:none;margin-top:10px;display:grid;place-items:center;overflow:hidden;
  background:radial-gradient(circle at 12% 20%,{{ $acc }}55 0 120px,transparent 121px),radial-gradient(circle at 92% 85%,{{ $pri }}33 0 190px,transparent 191px),radial-gradient({{ $pri }}22 2px,transparent 2.5px) 0 0/26px 26px,linear-gradient(160deg,{{ $c['claro'] }},#fff)}
/* Fondo: la misma foto, grande y desenfocada, para que nunca quede en blanco. */
.fondo{position:absolute;inset:-60px;background-size:cover;background-position:center;filter:blur(34px) saturate(1.6);transform:scale(1.2);opacity:.75;mix-blend-mode:multiply}
.velo{position:absolute;inset:0;background:linear-gradient(180deg,transparent 75%,rgba(255,255,255,.85))}
.cinta{position:absolute;left:-10%;right:-10%;top:58%;height:170px;background:{{ $pri }};transform:rotate(-6deg);box-shadow:0 14px 0 {{ $acc }}}
.marco{position:absolute;top:92px;bottom:26px;left:50%;transform:translateX(-50%);width:640px;display:flex;align-items:center;justify-content:center;background:#fff;border-radius:34px;padding:22px;box-shadow:0 30px 60px -20px rgba(15,23,42,.45),0 0 0 8px rgba(255,255,255,.7)}
.marco img{width:100%;height:100%;object-fit:contain;border-radius:18px}
.mini{position:absolute;right:40px;bottom:34px;display:flex;flex-direction:column;gap:12px;z-index:2}
.mini img{width:104px;height:104px;object-fit:cover;border-radius:20px;background:#fff;box-shadow:0 0 0 5px #fff,0 10px 20px rgba(15,23,42,.25)}
.chips{z-index:2}
.sinfoto{width:360px;height:360px;border-radius:50%;background:{{ $pri }};color:#fff;display:grid;place-items:center;font-size:170px;font-weight:800;box-shadow:0 0 0 18px {{ $c['claro'] }},0 0 0 22px {{ $acc }}}
.chips{position:absolute;top:30px;left:56px;right:56px;display:flex;justify-content:space-between}
.chip{display:inline-flex;align-items:center;gap:10px;padding:10px 22px;border-radius:999px;font-size:22px;font-weight:700;background:#fff;color:{{ $tinta }};box-shadow:0 4px 14px rgba(15,23,42,.12)}
.chip.ok{background:#16a34a;color:#fff}
.chip i{width:12px;height:12px;border-radius:50%;background:currentColor;display:inline-block}
.info{padding:22px 56px 0;flex:1;min-height:0;display:flex;flex-direction:column}
h1{flex:none;font-size:{{ $tam }}px;line-height:1.08;font-weight:800;color:#0f172a;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
.fila{flex:none;display:flex;align-items:center;justify-content:space-between;gap:30px;margin-top:22px}
.precio{display:inline-flex;align-items:baseline;gap:14px;background:{{ $pri }};color:#fff;border-radius:24px;padding:16px 34px 18px;box-shadow:0 10px 0 {{ $acc }}}
.precio small{font-size:24px;font-weight:600;opacity:.85}
.precio strong{font-size:84px;font-weight:800;line-height:1;letter-spacing:-1px;white-space:nowrap}
.codigo{text-align:center;min-width:0}
.codigo .bar{height:70px;display:flex;justify-content:center}
.codigo .bar svg{height:100%;max-width:330px}
.codigo p{margin-top:6px;font-size:22px;font-weight:600;letter-spacing:4px;color:#334155;font-family:monospace}
.codigo p small{font-family:'CvSans',Arial,sans-serif;letter-spacing:1px;font-size:17px;font-weight:800;color:{{ $tinta }}}
.pedir{margin-top:auto;display:flex;align-items:stretch;gap:28px;padding:20px 0 26px}
.contacto{flex:1;min-width:0;display:flex;flex-direction:column;justify-content:center;gap:16px}
.contacto .t{font-size:24px;font-weight:700;color:{{ $tinta }};text-transform:uppercase;letter-spacing:2px}
.linea{display:flex;align-items:center;gap:16px;font-size:27px;font-weight:600;color:#1e293b;min-width:0}
.linea span{white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.linea.wa{font-size:44px;font-weight:800;color:#0f172a}
.ico{width:54px;height:54px;border-radius:16px;display:grid;place-items:center;flex:none;background:{{ $c['claro'] }};color:{{ $pri }}}
.wa .ico{width:68px;height:68px;background:#22c55e;color:#fff;border-radius:20px}
.ico svg{width:58%;height:58%}
.qr{width:220px;flex:none;text-align:center}
.qr .caja{width:220px;height:220px;padding:14px;background:#fff;border-radius:22px;box-shadow:0 0 0 5px {{ $acc }}}
.qr .caja svg{width:100%;height:100%;display:block}
.qr p{margin-top:12px;font-size:19px;font-weight:700;color:#334155;line-height:1.25}
.pie{background:{{ $osc }};color:#fff;padding:20px 56px;display:flex;justify-content:space-between;align-items:center;font-size:22px;font-weight:600}
.pie b{color:{{ $c['resalte'] }}}
</style></head>
<body>
<div class="ficha">
    <div class="top">
        <div class="logo">@if($marca['logo'])<img src="{{ $marca['logo'] }}" alt="">@else<b>{{ $inicial }}</b>@endif</div>
        <div class="neg"><strong>{{ $negocio }}</strong>@if($cfg->direccion)<span>{{ \Illuminate\Support\Str::limit($cfg->direccion, 70) }}</span>@endif</div>
    </div>

    <div class="foto">
        <div class="chips">
            <span class="chip">@if($p->categoria)<i></i> {{ $p->categoria->nombre }}@else {{ $p->tipo === 'servicio' ? 'Servicio' : 'Producto' }}@endif</span>
            @if($disponible)<span class="chip ok">✓ Disponible</span>@endif
        </div>
        @if($foto)<div class="cinta"></div><div class="fondo" style="background-image:url('{{ $foto }}')"></div><div class="velo"></div><div class="marco"><img src="{{ $foto }}" alt=""></div>
            @if(!empty($extras))<div class="mini">@foreach($extras as $x)<img src="{{ $x }}" alt="">@endforeach</div>@endif
        @else<div class="sinfoto">{{ mb_strtoupper(mb_substr($nombre, 0, 1)) }}</div>@endif
    </div>

    <div class="info">
        <h1>{{ $nombre }}</h1>
        <div class="fila">
            <div class="precio"><strong>{{ $cfg->dinero($p->precio) }}</strong>@if($p->unidad && $p->unidad !== 'unidad')<small>/ {{ $p->unidad }}</small>@endif</div>
            @if($p->codigo)
                <div class="codigo">@if($barras)<div class="bar">{!! $barras !!}</div>@endif<p><small>SKU</small> {{ $p->codigo }}</p></div>
            @endif
        </div>

        <div class="pedir">
            <div class="contacto">
                <div class="t">Pídalo aquí</div>
                @if($whatsapp)
                    <div class="linea wa"><div class="ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M7.9 20A9 9 0 1 0 4 16.1L2 22Z"/><path d="M9 10a.5.5 0 0 0 1 0V9a.5.5 0 0 0-1 0v1a5 5 0 0 0 5 5h1a.5.5 0 0 0 0-1h-1a.5.5 0 0 0 0 1"/></svg></div><span>{{ $whatsapp }}</span></div>
                @endif
                @if($cfg->correo)
                    <div class="linea"><div class="ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-10 6L2 7"/></svg></div><span>{{ $cfg->correo }}</span></div>
                @endif
                @if(!$whatsapp && !$cfg->correo)
                    <div class="linea"><span>Visítenos en {{ $negocio }}</span></div>
                @endif
            </div>
            @if($enlaceWa)
                <div class="qr"><div class="caja" id="qr"></div><p>Escanee y escríbanos por WhatsApp</p></div>
            @endif
        </div>
    </div>

    <div class="pie"><span>{{ $negocio }}</span><span>Precio sujeto a cambio · <b>{{ now()->format('d/m/Y') }}</b></span></div>
</div>
@if($enlaceWa)<script>{!! $qrJs !!}</script>@endif
<script>
(async () => {
    try {
        @if($enlaceWa)
        if (window.QRCodeStyling) {
            const qr = new QRCodeStyling({ width: 600, height: 600, type: 'svg', data: @json($enlaceWa), margin: 0,
                qrOptions: { errorCorrectionLevel: 'M' }, dotsOptions: { type: 'rounded', color: @json($tinta) },
                cornersSquareOptions: { type: 'extra-rounded', color: @json($tinta) }, cornersDotOptions: { type: 'dot', color: '#0f172a' }, backgroundOptions: { color: '#ffffff' } });
            document.getElementById('qr').innerHTML = await (await qr.getRawData('svg')).text();
        }
        @endif
        await Promise.all([...document.images].map(i => i.complete ? 0 : new Promise(r => { i.onload = i.onerror = r; })));
        if (document.fonts) await document.fonts.ready;
    } catch (e) { console.error(e); }
    window.tarjetaLista = true;
})();
</script>
</body></html>
