<?php

namespace App\Services\Pos;

use App\Models\Pos\PosConfig;
use App\Models\Pos\PosProducto;
use Illuminate\Support\Collection;

/**
 * Valor del inventario de hoy: cuánto costó lo que hay (al costo), cuánto vale vendido (a precio)
 * y la ganancia que deja. Si los precios incluyen IVA, la ganancia se calcula sin el impuesto.
 */
class ValorInventario
{
    /**
     * @return array{filas: Collection, totales: array}
     */
    public static function calcular(PosConfig $cfg, array $f = []): array
    {
        $q = trim((string) ($f['q'] ?? ''));
        $filas = PosProducto::where('cyber_id', $cfg->cyber_id)->where('activo', true)->where('tipo', 'producto')->where('controla_stock', true)
            ->with('categoria')
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('nombre', 'like', '%'.$q.'%')->orWhere('codigo', $q)))
            ->when(!empty($f['categoria']), fn ($w) => $w->where('categoria_id', (int) $f['categoria']))
            ->when(($f['ver'] ?? '') === 'bajo', fn ($w) => $w->whereColumn('stock', '<=', 'stock_minimo'))
            ->when(($f['ver'] ?? '') === 'agotado', fn ($w) => $w->where('stock', '<=', 0))
            ->when(($f['ver'] ?? '') === 'sin_costo', fn ($w) => $w->where(fn ($x) => $x->whereNull('costo')->orWhere('costo', 0)))
            ->orderBy('nombre')->get()
            ->map(function (PosProducto $p) use ($cfg) {
                $stock = max(0.0, (float) $p->stock);
                $tasa = $p->tasa($cfg);
                $precioNeto = $cfg->preciosIncluyen() && $tasa > 0 ? (float) $p->precio / (1 + $tasa / 100) : (float) $p->precio;
                $costo = (float) $p->costo;
                $valorCosto = round($stock * $costo, 2);
                $valorVenta = round($stock * (float) $p->precio, 2);
                $ganancia = round($stock * ($precioNeto - $costo), 2);

                return (object) [
                    'producto' => $p, 'stock' => (float) $p->stock, 'costo' => $costo, 'precio' => (float) $p->precio,
                    'valor_costo' => $valorCosto, 'valor_venta' => $valorVenta, 'ganancia' => $ganancia,
                    'margen' => $precioNeto > 0 ? round(($precioNeto - $costo) / $precioNeto * 100, 1) : null,
                    'sin_costo' => $costo <= 0, 'bajo' => $p->stockBajo(), 'agotado' => (float) $p->stock <= 0,
                ];
            });

        $vc = (float) $filas->sum('valor_costo');
        $vv = (float) $filas->sum('valor_venta');
        $g = (float) $filas->sum('ganancia');

        return ['filas' => $filas, 'totales' => [
            'productos' => $filas->count(), 'unidades' => (float) $filas->sum(fn ($r) => max(0, $r->stock)),
            'valor_costo' => $vc, 'valor_venta' => $vv, 'ganancia' => $g, 'margen' => ($vc + $g) > 0 ? round($g / ($vc + $g) * 100, 1) : null, // ganancia sobre lo que se cobraría (sin impuesto)
            'bajos' => $filas->where('bajo', true)->count(), 'agotados' => $filas->where('agotado', true)->count(), 'sin_costo' => $filas->where('sin_costo', true)->count(),
        ]];
    }
}
