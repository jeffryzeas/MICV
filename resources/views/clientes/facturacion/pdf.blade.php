@php
    $dinero = fn ($v) => $cfg ? $cfg->dinero($v) : number_format((float) $v, 2);
    $N = fn ($c) => \App\Http\Controllers\ClienteFacturacionController::nombre($c);
    $deben = $clientes->filter(fn ($c) => (float) $c->saldo_pos > 0);
@endphp
<x-pdf.pro titulo="Lista de clientes" proceso="Clientes y cuentas por cobrar" :nombre="$marca['nombre']" :logo="$marca['logo']" :colores="$marca['colores']" lema=""
    :strip="[['Clientes', number_format($clientes->count()), true], ['Le deben', $deben->count()], ['Por cobrar', $dinero($deben->sum('saldo_pos'))], ['Vendido', $dinero($clientes->sum('total_pos'))], ['Emitido', now()->format('d-m-Y')]]">
  @if($q)<div class="nota" style="margin-top:8px"><b>Búsqueda:</b> «{{ $q }}»</div>@endif
  <div class="sec"><span class="num">1</span><h2>Clientes</h2><span class="ln"></span></div>
  <table class="t">
    <thead><tr><th>Cliente</th><th>Identificación</th><th>Teléfono</th><th class="r">Compras</th><th class="r">Total comprado</th><th class="r">Debe</th></tr></thead>
    <tbody>
    @forelse($clientes as $c)
      <tr><td><b>{{ $N($c) }}</b>@if($c->correo)<br><span class="sub">{{ $c->correo }}</span>@endif</td><td>{{ $c->documentoFormateado() ?: '—' }}</td><td>{{ $c->telefono ?: '—' }}</td>
        <td class="r n">{{ (int) $c->compras_pos }}</td><td class="r n">{{ $dinero($c->total_pos) }}</td><td class="r big" style="{{ (float) $c->saldo_pos > 0 ? 'color:#B91C1C' : 'color:#9aa6b2' }}">{{ (float) $c->saldo_pos > 0 ? $dinero($c->saldo_pos) : '—' }}</td></tr>
    @empty
      <tr><td colspan="6" class="vacio">Sin clientes.</td></tr>
    @endforelse
    </tbody>
    @if($clientes->count())<tfoot><tr><td colspan="3">TOTAL</td><td class="r">{{ (int) $clientes->sum('compras_pos') }}</td><td class="r">{{ $dinero($clientes->sum('total_pos')) }}</td><td class="r">{{ $dinero($deben->sum('saldo_pos')) }}</td></tr></tfoot>@endif
  </table>
</x-pdf.pro>
