<?php

namespace App\Http\Controllers\Pos;

use App\Models\Pos\PosProducto;
use Illuminate\Http\Request;
use Picqer\Barcode\BarcodeGeneratorSVG;

/** Adaptación del flujo Barcode de fajarghifar/laravel-point-of-sale (MIT).
 * Véase referencias/pos-base/LICENSE y docs/modulos/REFERENCIAS-POS.md.
 */
class EtiquetaController extends PosBase
{
    public function index(Request $r)
    {
        $d = $r->validate(['q' => 'nullable|string|max:100', 'copias' => 'nullable|integer|min:1|max:20', 'precio' => 'nullable|boolean']);
        $c = $this->comunes($r);
        $productos = PosProducto::where('cyber_id', $c['cyberPos']->id)->where('activo', true)
            ->whereNotNull('codigo')->where('codigo', '!=', '')
            ->when($r->filled('q'), fn ($q) => $q->where(fn ($w) => $w->where('nombre', 'like', '%'.$d['q'].'%')->orWhere('codigo', $d['q'])))
            ->orderBy('nombre')->paginate(24)->withQueryString();
        $generator = new BarcodeGeneratorSVG;
        $barcodes = [];
        foreach ($productos as $p) {
            // CODE128 imprimible; el SVG solo contiene las barras calculadas por Picqer.
            if (preg_match('/^[\x20-\x7E]{1,48}$/D', $p->codigo)) {
                $barcodes[$p->id] = preg_replace('/^.*?(?=<svg)/s', '', $generator->getBarcode($p->codigo, $generator::TYPE_CODE_128, 2, 42));
            }
        }

        return response()->view('pos.etiquetas', $c + ['productos' => $productos, 'barcodes' => $barcodes, 'copias' => (int) ($d['copias'] ?? 1), 'conPrecio' => $r->boolean('precio', true)])->header('Cache-Control','private, no-store');
    }
}
