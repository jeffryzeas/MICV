<!DOCTYPE html><html><head><meta charset="utf-8">
@php $p = $perfil ?? \App\Models\Reciclaje\PerfilNegocio::actual(); $azul = $p->color_primario ?: '#0B3C74'; $tE=0;$tS=0; @endphp
<style>
    body { font-family: sans-serif; color:#111; font-size:12px; }
    h1 { color:{{ $azul }}; font-size:16px; margin:0; }
    .sub { color:#555; font-size:11px; margin-top:2px; }
    .rule { border-bottom:2px solid {{ $azul }}; margin:8px 0 12px; }
    table { width:100%; border-collapse:collapse; margin-top:6px; }
    th { background:#eef3fb; color:{{ $azul }}; text-align:left; padding:6px; border:1px solid #cfe0f3; font-size:10px; }
    td { padding:6px; border:1px solid #e5e5e5; font-size:11px; }
    .der { text-align:right; }
    .tot { font-weight:bold; background:#f7f9fc; }
</style></head><body>
<h1>Informe de productos por boletas</h1>
<div class="sub">Cliente/Proveedor: <b>{{ $nombre ?: 'General' }}</b> · Del {{ \Illuminate\Support\Carbon::parse($desde)->format('d/m/Y') }} al {{ \Illuminate\Support\Carbon::parse($hasta)->format('d/m/Y') }} · {{ $p->nombre ?? 'REI' }}</div>
<div class="rule"></div>

<table>
    <tr><th>Producto</th><th class="der">Entró (recolección)</th><th class="der">Salió (entrega)</th></tr>
    @foreach ($productos as $prod => $mov)
        @php $tE+=$mov['entro']; $tS+=$mov['salio']; @endphp
        <tr><td>{{ $prod }}</td><td class="der">{{ $mov['entro'] }}</td><td class="der">{{ $mov['salio'] }}</td></tr>
    @endforeach
    <tr class="tot"><td>TOTALES</td><td class="der">{{ $tE }}</td><td class="der">{{ $tS }}</td></tr>
</table>

<div style="margin-top:14px; font-size:10px; color:#777;">Recolección = productos que entraron de parte del proveedor. Entrega = productos que salieron para el proveedor. Según lo recibido se emite el certificado correspondiente.</div>
</body></html>
