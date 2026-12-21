<?php

namespace App\Http\Controllers\Pos;

use App\Models\Pos\PosCategoria;
use App\Services\Exportar\Exportar;
use App\Services\Pos\ValorInventario;
use Illuminate\Http\Request;

/** Inventario valorizado: lo que hay, cuánto costó, cuánto vale vendido y la ganancia que deja. */
class InventarioController extends PosBase
{
    private function filtros(Request $r): array
    {
        return $r->validate([
            'q' => 'nullable|string|max:100', 'categoria' => 'nullable|integer',
            'ver' => 'nullable|in:bajo,agotado,sin_costo',
        ]);
    }

    public function index(Request $r)
    {
        $c = $this->comunes($r);
        $f = $this->filtros($r);

        return view('pos.inventario', $c + ValorInventario::calcular($c['cfg'], $f) + [
            'f' => $f, 'general' => $f ? ValorInventario::calcular($c['cfg'])['totales'] : null,
            'categorias' => PosCategoria::where('cyber_id', $c['cyberPos']->id)->orderBy('nombre')->get(),
        ]);
    }

    public function exportar(Request $r)
    {
        $formato = $r->validate(['formato' => 'required|in:excel,pdf'])['formato'];
        $cfg = $this->config($r);
        $f = $this->filtros($r);
        ['filas' => $filas, 'totales' => $t] = ValorInventario::calcular($cfg, $f);
        $nombre = 'Inventario-'.now()->format('Ymd');
        if ($formato === 'pdf') {
            return Exportar::pdf($cfg->cyber, 'pos.inventario-pdf', compact('filas', 't', 'cfg', 'f'), $nombre, 'Inventario valorizado');
        }

        return Exportar::excel($cfg->cyber, 'Inventario valorizado', 'Al '.now()->format('d/m/Y'), [[
            'nombre' => 'Inventario',
            'nota' => 'Valor al costo = existencias × costo. Valor a la venta = existencias × precio. Ganancia = lo que dejaría venderlo todo'.($cfg->preciosIncluyen() ? ' (sin el impuesto incluido en el precio)' : '').'.',
            'columnas' => [
                ['nombre' => 'Código', 'ancho' => 16], ['nombre' => 'Producto', 'ancho' => 36], ['nombre' => 'Categoría', 'ancho' => 18],
                ['nombre' => 'Existencias', 'tipo' => 'decimal', 'total' => true], ['nombre' => 'Unidad', 'ancho' => 9],
                ['nombre' => 'Costo unitario', 'tipo' => 'decimal', 'ancho' => 15], ['nombre' => 'Precio de venta', 'tipo' => 'decimal', 'ancho' => 15],
                ['nombre' => 'Valor al costo', 'tipo' => 'decimal', 'total' => true, 'ancho' => 17], ['nombre' => 'Valor a la venta', 'tipo' => 'decimal', 'total' => true, 'ancho' => 17],
                ['nombre' => 'Ganancia', 'tipo' => 'decimal', 'total' => true, 'ancho' => 16], ['nombre' => 'Margen %', 'tipo' => 'decimal', 'ancho' => 11],
                ['nombre' => 'Estado', 'ancho' => 14],
            ],
            'filas' => $filas->map(fn ($x) => [
                $x->producto->codigo, $x->producto->nombre, $x->producto->categoria?->nombre, $x->stock, $x->producto->unidad,
                $x->costo, $x->precio, $x->valor_costo, $x->valor_venta, $x->ganancia, $x->margen,
                $x->agotado ? 'Agotado' : ($x->bajo ? 'Por agotarse' : ($x->sin_costo ? 'Sin costo' : 'Bien')),
            ])->all(),
            'totales' => true,
        ]], $nombre);
    }
}
