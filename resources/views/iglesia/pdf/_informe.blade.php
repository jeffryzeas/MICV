<!doctype html><html lang="es"><head><meta charset="utf-8"><style>
{!! \App\Services\Iglesia\Hoja::fuentes('sans') !!}
*{box-sizing:border-box}body{margin:0;font:400 9pt/1.45 IgSans,sans-serif;color:#1f2937;-webkit-print-color-adjust:exact}
.en{display:flex;align-items:center;gap:12px;border-bottom:2px solid {{ $color }};padding-bottom:9px;margin-bottom:12px}.en img.lg{height:52px;max-width:110px;object-fit:contain}.en h1{font-size:13pt;margin:0;color:{{ $color }};line-height:1.2}.en p{margin:2px 0 0;font-size:8pt;color:#4b5563}
h2{font-size:14pt;margin:0 0 2px;color:#111827}h3{font-size:10pt;margin:15px 0 6px;color:{{ $color }};break-after:avoid}.sub{color:#4b5563;margin:0 0 11px}
table{width:100%;border-collapse:collapse}thead{display:table-header-group}tr{break-inside:avoid}th{background:{{ $color }};color:#fff;text-align:left;padding:6px 7px;font-size:8pt;font-weight:600}td{padding:5px 7px;border-bottom:1px solid #e3e7ee;vertical-align:top;font-size:8.6pt;overflow-wrap:anywhere}tbody tr:nth-child(even) td{background:#f7f8fb}
.r{text-align:right;font-variant-numeric:tabular-nums}.c{text-align:center}tfoot td{font-weight:700;border-top:2px solid {{ $color }};background:#fff}
.k{display:grid;grid-template-columns:repeat(4,1fr);gap:9px;margin:0 0 13px}.k div{border:1px solid #dde2ea;border-radius:6px;padding:8px 10px}.k span{display:block;font-size:7.6pt;color:#4b5563}.k b{font-size:12.5pt}
.dl{display:grid;grid-template-columns:repeat(3,1fr);gap:7px 16px}.dl div{border-bottom:1px solid #e3e7ee;padding-bottom:4px;min-width:0;overflow-wrap:anywhere}.dl span{display:block;font-size:7.4pt;color:#5b6472}.dl b{font-weight:600}
.ft{width:96px;height:112px;object-fit:cover;border-radius:7px;border:1px solid #cfd6e1;flex:none}.per{display:flex;gap:16px;align-items:center;margin-bottom:10px}
.fir{display:flex;justify-content:space-around;gap:34px;margin-top:58px;break-inside:avoid}.fir div{flex:1;max-width:230px;border-top:1px solid #374151;text-align:center;padding-top:5px}.pre{white-space:pre-line}ol{margin:0;padding-left:18px}li{margin-bottom:4px}.x{color:#b91c1c;font-weight:700}
</style></head><body><div class="en">@if($logo)<img class="lg" src="{{ $logo }}" alt="">@endif<div><h1>{{ $p->nombreIglesia() }}</h1><p>{{ implode(' · ', array_filter([$p->denominacion, $p->direccion, $p->lugar(), $p->telefono])) }}</p></div></div>{!! $contenido !!}</body></html>
