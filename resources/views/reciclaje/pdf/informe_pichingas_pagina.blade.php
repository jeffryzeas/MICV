@php
    $p = $perfil ?? \App\Models\Reciclaje\PerfilNegocio::actual();
    $azul = $p->color_primario ?: '#0B3C74';
    $oro = $p->color_secundario ?: '#c9971f';
    $logo = \App\Support\Reciclaje::imagenData($p->logo);
    $logoPyme = \App\Support\Reciclaje::imagenData($p->logo_pyme);
    $movsPagina = collect($pagina['movimientos'] ?? []);
    $inventarioPagina = collect($pagina['inventario'] ?? []);
@endphp

<table class="rei-encab">
    <tr>
        <td style="width:50%;text-align:left">
            @if($logo)
                <img src="{{ $logo }}" style="height:42px;max-width:220px">
            @else
                <div class="rei-marca" style="color:{{ $azul }}">{{ $p->nombre ?? '' }}<small style="color:{{ $oro }}">RECOLECTAMOS · RECICLAMOS · REUTILIZAMOS</small></div>
            @endif
        </td>
        <td style="width:50%;text-align:right">
            @if($logoPyme)
                <img src="{{ $logoPyme }}" style="height:42px;max-width:145px">
            @else
                <div class="rei-marca" style="text-align:right;font-size:10px;color:{{ $azul }}">PYME<br><small style="font-size:7px;color:{{ $oro }}">ID {{ $p->id_pyme ?? '' }}</small></div>
            @endif
        </td>
    </tr>
</table>
<div class="rei-rule1" style="border-color:{{ $azul }}"></div>
<div class="rei-rule2" style="border-color:{{ $oro }}"></div>

<div class="pdf-title" style="color:{{ $azul }}">HISTORIAL DE LAVADO DE PICHINGAS</div>
<div class="pdf-periodo">Período: {{ \Illuminate\Support\Carbon::parse($desde)->format('d/m/Y') }} al {{ \Illuminate\Support\Carbon::parse($hasta)->format('d/m/Y') }}</div>

@if(!empty($pagina['mostrar_resumen']))
<table class="res">
    <tr>
        <td><div class="k">Registros</div><div class="v">{{ $resumen['registros'] }}</div></td>
        <td><div class="k">Lavadas</div><div class="v">{{ $resumen['lavadas'] }}</div></td>
        <td><div class="k">Salidas</div><div class="v">{{ $resumen['salidas'] }}</div></td>
        <td><div class="k">Informativas</div><div class="v">{{ $resumen['informativas'] }}</div></td>
    </tr>
</table>
@endif

@if($movsPagina->isNotEmpty() || ($numeroPagina === 1 && $inventarioPagina->isEmpty()))
<div class="section-title">Movimientos del período</div>
<table class="g">
    <colgroup>
        <col style="width:12%"><col style="width:24%"><col style="width:8%"><col style="width:12%"><col style="width:18%"><col style="width:26%">
    </colgroup>
    <thead><tr><th>Fecha</th><th>Tipo / descripción</th><th class="c">Cant.</th><th>Clase</th><th>Responsable</th><th>Nota</th></tr></thead>
    <tbody>
    @forelse($movsPagina as $m)
        <tr>
            <td>{{ optional($m->fecha)->format('d/m/Y') }}</td>
            <td>{{ $m->tipo }}</td>
            <td class="c">{{ $m->cantidad }}</td>
            <td>{{ !$m->cuenta ? 'Informativo' : ($m->movimiento === 'lavada' ? 'Lavado' : 'Salida') }}</td>
            <td>{{ $m->responsable ?: '—' }}</td>
            <td>{{ $m->nota ?: '—' }}</td>
        </tr>
    @empty
        <tr><td colspan="6" class="empty">Sin movimientos en el período.</td></tr>
    @endforelse
    </tbody>
</table>
@endif

@if($inventarioPagina->isNotEmpty())
<div class="section-title">Existencia actual por tipo</div>
<table class="g">
    <colgroup><col style="width:36%"><col style="width:16%"><col style="width:16%"><col style="width:16%"><col style="width:16%"></colgroup>
    <thead><tr><th>Tipo</th><th class="c">Lavadas acumuladas</th><th class="c">Salidas acumuladas</th><th class="c">Disponible</th><th class="c">Estado</th></tr></thead>
    <tbody>
    @foreach($inventarioPagina as $i)
        <tr>
            <td>{{ $i->tipo }}</td>
            <td class="c">{{ $i->lavadas }}</td>
            <td class="c">{{ $i->salidas }}</td>
            <td class="c"><strong>{{ $i->disponible }}</strong></td>
            <td class="c">{{ $i->activo ? 'Activo' : 'Inactivo' }}</td>
        </tr>
    @endforeach
    </tbody>
</table>
@endif
