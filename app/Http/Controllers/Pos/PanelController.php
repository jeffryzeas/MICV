<?php

namespace App\Http\Controllers\Pos;

use App\Models\Pos\PosCaja;
use App\Models\Pos\PosProducto;
use App\Models\Pos\PosVenta;
use App\Models\Pos\PosVentaItem;
use App\Models\Pos\PosVentaPago;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Panel del día: lo que el dueño mira durante la jornada. Los análisis por período están en Reportes. */
class PanelController extends PosBase
{
    public function index(Request $request)
    {
        $c = $this->comunes($request);
        $datos = $this->datos($c['cyberPos']->id);
        $datos['inventario'] = \App\Services\Pos\ValorInventario::calcular($c['cfg'])['totales']; // siempre a la vista

        // La página se refresca sola: el navegador pide solo el contenido del panel.
        if ($request->boolean('parcial')) {
            return response()->view('pos._panel-contenido', $c + $datos)->header('Cache-Control', 'private, no-store');
        }

        return view('pos.panel', $c + $datos);
    }

    private function datos(int $cyberId): array
    {
        $ahora = Carbon::now();
        $hoy = $ahora->copy()->startOfDay();
        $ayer = $hoy->copy()->subDay();
        // "Ayer a esta hora": compara la jornada de hoy con el mismo tramo de ayer.
        $ayerHastaAhora = $ayer->copy()->setTimeFrom($ahora);

        $pagadas = fn () => PosVenta::where('cyber_id', $cyberId)->where('estado', 'pagada');
        $resumen = function (Carbon $desde, Carbon $hasta) use ($pagadas) {
            $r = $pagadas()->whereBetween('created_at', [$desde, $hasta])
                ->selectRaw('COUNT(*) n, COALESCE(SUM(total),0) total, COALESCE(SUM(impuesto),0) impuesto, COALESCE(SUM(costo_total),0) costo')
                ->first();
            $n = (int) $r->n;
            $total = (float) $r->total;

            return [
                'ventas' => $n,
                'total' => $total,
                'promedio' => $n ? $total / $n : 0,
                'ganancia' => $total - (float) $r->impuesto - (float) $r->costo,
            ];
        };

        $hoyR = $resumen($hoy, $ahora);
        $ayerR = $resumen($ayer, $ayerHastaAhora);
        $variacion = fn (string $k) => $ayerR[$k] > 0 ? round(($hoyR[$k] - $ayerR[$k]) / $ayerR[$k] * 100) : null;

        $idsHoy = $pagadas()->whereBetween('created_at', [$hoy, $ahora])->pluck('id');

        // Ventas por hora: hoy contra ayer completo, para ver qué horas faltan por venir.
        $porHora = function (Carbon $desde, Carbon $hasta) use ($pagadas) {
            $filas = $pagadas()->whereBetween('created_at', [$desde, $hasta])->get(['created_at', 'total']);
            $horas = array_fill(0, 24, 0.0);
            foreach ($filas as $f) {
                $horas[(int) $f->created_at->format('G')] += (float) $f->total;
            }

            return $horas;
        };
        $horasHoy = $porHora($hoy, $ahora);
        $horasAyer = $porHora($ayer, $hoy->copy()->subSecond());

        // Últimos 7 días, incluido hoy.
        $semana = [];
        for ($d = $hoy->copy()->subDays(6); $d <= $hoy; $d->addDay()) {
            $semana[$d->format('Y-m-d')] = 0.0;
        }
        $pagadas()->where('created_at', '>=', $hoy->copy()->subDays(6))
            ->selectRaw('SUBSTR(created_at,1,10) dia, SUM(total) total')->groupByRaw('SUBSTR(created_at,1,10)')
            ->pluck('total', 'dia')->each(function ($t, $dia) use (&$semana) {
                if (array_key_exists($dia, $semana)) {
                    $semana[$dia] = (float) $t;
                }
            });

        $porMetodo = PosVentaPago::whereIn('venta_id', $idsHoy)->selectRaw('metodo, SUM(monto) total')->groupBy('metodo')
            ->pluck('total', 'metodo')->map(fn ($v) => (float) $v)->all();
        if (isset($porMetodo['efectivo'])) {
            $porMetodo['efectivo'] -= (float) $pagadas()->whereIn('id', $idsHoy)->sum('cambio');
        }
        arsort($porMetodo);

        $caja = PosCaja::abiertaDe($cyberId);

        return [
            'ahora' => $ahora,
            'hoy' => $hoyR,
            'ayer' => $ayerR,
            'variacion' => ['total' => $variacion('total'), 'ventas' => $variacion('ventas'), 'promedio' => $variacion('promedio'), 'ganancia' => $variacion('ganancia')],
            'horasHoy' => $horasHoy,
            'horasAyer' => $horasAyer,
            'semana' => $semana,
            'porMetodo' => $porMetodo,
            'top' => PosVentaItem::whereIn('venta_id', $idsHoy)
                ->selectRaw('descripcion, SUM(cantidad) cant, SUM(total) total')
                ->groupBy('producto_id', 'descripcion')->orderByDesc('total')->limit(6)->get(),
            'ultimas' => PosVenta::where('cyber_id', $cyberId)->with('usuario:id,name', 'cliente')->latest('id')->limit(8)->get(),
            'anuladasHoy' => PosVenta::where('cyber_id', $cyberId)->where('estado', 'anulada')->whereBetween('created_at', [$hoy, $ahora])->count(),
            'devolucionesHoy' => \App\Models\Pos\PosDevolucion::where('cyber_id', $cyberId)->whereBetween('created_at', [$hoy, $ahora])
                ->selectRaw('COUNT(*) n, COALESCE(SUM(total),0) total')->first(),
            'porCobrar' => (float) \App\Models\Pos\PosCuenta::where('cyber_id', $cyberId)->where('saldo', '>', 0)->sum('saldo'),
            'caja' => $caja,
            'cajaResumen' => $caja?->resumen(),
            'porVencer' => PosProducto::where('cyber_id', $cyberId)->porVencer()->orderBy('vence_en')->limit(6)->get(['id', 'nombre', 'stock', 'unidad', 'vence_en']),
            'bajos' => PosProducto::where('cyber_id', $cyberId)->where('activo', true)->where('controla_stock', true)
                ->whereColumn('stock', '<=', 'stock_minimo')->orderBy('stock')->limit(8)->get(['id', 'nombre', 'stock', 'stock_minimo', 'unidad']),
        ];
    }
}
