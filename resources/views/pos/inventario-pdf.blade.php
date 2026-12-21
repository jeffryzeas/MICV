@php
    $cant = fn ($n) => rtrim(rtrim(number_format((float) $n, 2, '.', ','), '0'), '.');
@endphp
<x-pdf.pro titulo="Inventario valorizado" proceso="Existencias, costo, venta y ganancia" :nombre="$marca['nombre']" :logo="$marca['logo']" :colores="$marca['colores']" lema=""
    :strip="[['Al', now()->format('d-m-Y'), true], ['Productos', $t['productos']], ['Valor al costo', $cfg->dinero($t['valor_costo'])], ['Valor a la venta', $cfg->dinero($t['valor_venta'])], ['Ganancia', $cfg->dinero($t['ganancia'])]]">

  <div class="sec"><span class="num">1</span><h2>Resumen</h2><span class="ln"></span></div>
  <div class="kpis">
    <div class="kpi"><span class="l">Valor al costo</span><span class="v">{{ $cfg->dinero($t['valor_costo']) }}</span></div>
    <div class="kpi"><span class="l">Valor a la venta</span><span class="v">{{ $cfg->dinero($t['valor_venta']) }}</span></div>
    <div class="kpi ok"><span class="l">Ganancia</span><span class="v">{{ $cfg->dinero($t['ganancia']) }}</span></div>
    <div class="kpi az"><span class="l">Margen</span><span class="v">{{ $t['margen'] !== null ? $cant($t['margen']).' %' : '—' }}</span></div>
  </div>
  @if(array_filter($f))<div class="nota" style="margin-top:6px"><b>Filtro:</b> {{ collect([$f['q'] ?? null ? '«'.$f['q'].'»' : null, ['bajo' => 'por agotarse', 'agotado' => 'agotados', 'sin_costo' => 'sin costo'][$f['ver'] ?? ''] ?? null])->filter()->implode(' · ') ?: 'categoría' }}</div>@endif

  <div class="sec"><span class="num">2</span><h2>Detalle por producto</h2><span class="ln"></span></div>
  <table class="t">
    <thead><tr><th>Producto</th><th class="r">Exist.</th><th class="r">Costo</th><th class="r">Precio</th><th class="r">Valor costo</th><th class="r">Valor venta</th><th class="r">Ganancia</th><th class="r">Margen</th></tr></thead>
    <tbody>
    @forelse($filas as $x)
      <tr><td><b>{{ $x->producto->nombre }}</b>@if($x->producto->codigo)<br><span class="sub">SKU {{ $x->producto->codigo }}</span>@endif</td>
        <td class="r n">{{ $cant($x->stock) }}</td><td class="r n">{{ $x->sin_costo ? '—' : $cfg->dinero($x->costo) }}</td><td class="r n">{{ $cfg->dinero($x->precio) }}</td>
        <td class="r n">{{ $cfg->dinero($x->valor_costo) }}</td><td class="r n">{{ $cfg->dinero($x->valor_venta) }}</td>
        <td class="r big">{{ $cfg->dinero($x->ganancia) }}</td><td class="r sub">{{ $x->margen !== null ? $cant($x->margen).' %' : '—' }}</td></tr>
    @empty
      <tr><td colspan="8" class="vacio">Sin productos con control de existencias.</td></tr>
    @endforelse
    </tbody>
    @if($filas->isNotEmpty())<tfoot><tr><td>TOTAL</td><td class="r">{{ $cant($t['unidades']) }}</td><td></td><td></td><td class="r">{{ $cfg->dinero($t['valor_costo']) }}</td><td class="r">{{ $cfg->dinero($t['valor_venta']) }}</td><td class="r">{{ $cfg->dinero($t['ganancia']) }}</td><td class="r">{{ $t['margen'] !== null ? $cant($t['margen']).' %' : '' }}</td></tr></tfoot>@endif
  </table>

  <div class="firmas f2">
    <div class="sig"><div class="role">Contó / elaboró</div><div class="name"></div><div class="line">Firma</div></div>
    <div class="sig alt"><div class="role">Revisó</div><div class="name"></div><div class="line">Firma</div></div>
  </div>
</x-pdf.pro>
