<!doctype html><html lang="es"><head><meta charset="utf-8"><style>{!! \App\Services\CvDatos::fuentesCss('pro') !!}
@page{size:Letter;margin:18mm}body{font-family:CvSans,sans-serif;color:#1f2937;font-size:11pt;line-height:1.55;margin:0}h1{font-size:18pt;margin:0 0 2mm;color:#0b2447;overflow-wrap:anywhere}.f{color:#6b7280;font-size:9pt;margin-bottom:6mm}p{white-space:pre-wrap;overflow-wrap:anywhere;margin:0 0 5mm}li{list-style:none;margin:0 0 2mm;padding-left:7mm;position:relative;break-inside:avoid}ul{padding:0;margin:0}li::before{content:"";position:absolute;left:0;top:1mm;width:3.4mm;height:3.4mm;border:.4mm solid #0b3c74;border-radius:.6mm}li.ok{color:#6b7280;text-decoration:line-through}li.ok::before{background:#0b3c74}</style></head><body>
<h1>{{ $n->titulo ?: 'Nota' }}</h1><div class="f">{{ $n->updated_at->translatedFormat('d \d\e F \d\e Y') }}{{ $n->etiqueta ? ' · '.$n->etiqueta : '' }}</div>
@if($n->texto)<p>{{ $n->texto }}</p>@endif
@if($n->lista)<ul>@foreach($n->lista as $i)<li class="{{ $i['ok'] ? 'ok' : '' }}">{{ $i['t'] }}</li>@endforeach</ul>@endif
</body></html>
