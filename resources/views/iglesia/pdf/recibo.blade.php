@php
    use App\Services\Iglesia\Hoja;
    use App\Support\Iglesia;
    $a = Hoja::hex($p->cyber?->color_primario); $b = Hoja::hex($p->cyber?->color_secundario, '#C9971F');
    $din = fn ($n) => Hoja::dinero($n, $m->moneda);
    $mat = $m->esMaterial();
    $n = count($m->detalle ?? []);
    $alto = $n > 4 ? '11in' : '5.5in'; // media carta; con muchos renglones, hoja completa
    $titulo = $mat ? 'Recibo de donación material' : ['gasto' => 'Comprobante de gasto', 'entrega_pastor' => 'Entrega de diezmos', 'presbiterio' => 'Envío al presbiterio'][$m->tipo] ?? 'Recibo';
    $firma = $m->campo?->obrero ? [$m->campo->obrero->nombreCompleto(), $m->campo->obrero->g('Obrero', 'Obrera')] : [$p->pastor_nombre, $p->cargoPastor()];
@endphp
<!doctype html><html lang="es"><head><meta charset="utf-8"><title>{{ $titulo }} {{ $m->numero }}</title><style>{!! Hoja::fuentes('sans') !!}
@page{size:8.5in {{ $alto }};margin:0}*{box-sizing:border-box}body{margin:0;font:400 9pt/1.4 IgSans;color:#1f2937;-webkit-print-color-adjust:exact}
.h{position:relative;height:{{ $n > 4 ? 'auto' : '5.48in' }};min-height:5.48in;padding:.34in .5in .3in;display:flex;flex-direction:column}.h::before{content:"";position:absolute;left:0;right:0;top:0;height:.12in;background:{{ $a }}}
.e{display:flex;align-items:center;gap:12px;padding-bottom:9px;border-bottom:2px solid {{ $b }}}.e img{height:50px;max-width:96px;object-fit:contain}.e h1{font-size:12.5pt;margin:0;color:{{ $a }};line-height:1.2}.e p{margin:1px 0 0;font-size:7.6pt;color:#4b5563}
.n{margin-left:auto;text-align:right;white-space:nowrap;font-size:8.4pt}.n b{display:block;font-size:13pt;color:{{ $a }}}
.m{display:flex;align-items:center;justify-content:space-between;gap:16px;background:#f2f5fa;border-radius:8px;padding:9px 14px;margin:11px 0 9px}.m b{font-size:18pt;color:{{ $a }};white-space:nowrap}.m strong{display:block;font-size:11pt}.m small{color:#4b5563;font-size:8pt}
.g{display:grid;grid-template-columns:1fr 1fr;gap:5px 22px}.g div{border-bottom:1px solid #e3e7ee;padding-bottom:3px;min-width:0;overflow-wrap:anywhere}.g span{display:block;font-size:7.2pt;color:#5b6472}.g .w{grid-column:1/-1}
table{width:100%;border-collapse:collapse;margin-top:9px;font-size:8.4pt}th{background:{{ $a }};color:#fff;text-align:left;padding:4px 7px;font-weight:600}td{padding:3.5px 7px;border-bottom:1px solid #e3e7ee}.r{text-align:right;font-variant-numeric:tabular-nums}
.v{color:#4b5563;font-size:8.2pt;margin:8px 0 0}
.f{display:flex;justify-content:space-between;gap:.6in;margin-top:auto;padding-top:.45in}.f div{flex:1;border-top:1px solid #374151;text-align:center;padding-top:3px;font-size:8.4pt;line-height:1.35}.f span{color:#4b5563}
.x{position:absolute;inset:0;display:grid;place-items:center;font:800 70pt IgSans;color:rgb(185 28 28/.2);transform:rotate(-18deg)}</style></head><body><div class="h">
<div class="e">@if($logo)<img src="{{ $logo }}" alt="">@endif<div><h1>{{ $p->nombreIglesia() }}</h1><p>{{ implode(' · ', array_filter([$p->denominacion, $p->personeria ? 'Personería jurídica '.$p->personeria : null])) }}</p><p>{{ implode(' · ', array_filter([$p->direccion, $p->lugar(), $p->telefono])) }}</p></div><div class="n">{{ $titulo }}<b>{{ $m->numero }}</b>{{ \App\Services\Iglesia\Emisor::fecha($m->fecha) }}</div></div>
<div class="m"><span><strong>{{ $m::TIPOS[$m->tipo] ?? '' }}</strong><small>{{ $mat ? 'Se recibe en cosas; no es dinero' : ($m->salida ? 'Sale de: ' : 'Para: ').$m->fondoLegible() }}</small></span><b>{{ $mat ? ($m->monto > 0 ? '≈ '.$din($m->monto) : 'En especie') : $din($m->monto) }}</b></div>
<div class="g"><div><span>{{ $m->salida ? 'Pagado o entregado a' : 'Recibimos de' }}</span><b>{{ $m->quien() }}</b>{{ $m->miembro ? ' ('.$m->miembro->codigo.')' : '' }}</div><div><span>Iglesia</span>{{ Iglesia::nombreDe($m) }}{{ $m->directiva ? ' · '.$m->directiva->nombre : '' }}</div>
@unless($mat)<div class="w"><span>La cantidad de</span><b>{{ \App\Services\Iglesia\Fondos::enLetras((float) $m->monto, $m->moneda) }}</b></div>@endunless
<div class="w"><span>Concepto</span>{{ $m->concepto ?: ($m::TIPOS[$m->tipo] ?? '') }}{{ $m->categoria ? ' · '.($m::CATEGORIAS[$m->categoria] ?? '') : '' }}</div>
@unless($mat)<div><span>Forma de pago</span>{{ $m::METODOS[$m->metodo] ?? '' }}</div><div><span>{{ $m->tipo === 'gasto' ? 'Factura' : 'Referencia' }}</span>{{ $m->referencia ?: '—' }}</div>@endunless</div>
@if($m->detalle)<table><thead><tr><th>Artículo</th><th class="r">Cantidad</th><th class="r">{{ $mat ? 'Valor c/u' : 'Precio c/u' }}</th><th class="r">Total</th></tr></thead><tbody>@foreach($m->detalle as $x)<tr><td>{{ $x['d'] }}</td><td class="r">{{ rtrim(rtrim(number_format($x['c'], 2), '0'), '.') }}</td><td class="r">{{ $x['p'] !== null ? $din($x['p']) : '—' }}</td><td class="r">{{ $x['p'] !== null ? $din($x['p'] * $x['c']) : '—' }}</td></tr>@endforeach</tbody></table>@endif
@if(!$m->salida)<p class="v">«Dios ama al dador alegre.» 2 Corintios 9:7</p>@endif
<div class="f"><div>{{ $m->salida ? $m->quien() : $m->autor?->name }}<br><span>{{ $m->salida ? 'Recibí conforme' : 'Recibido por' }}</span></div><div>{{ $firma[0] }}<br><span>{{ $firma[1] }}</span></div></div>
@if($m->anulado_en)<div class="x">ANULADO</div>@endif</div></body></html>
