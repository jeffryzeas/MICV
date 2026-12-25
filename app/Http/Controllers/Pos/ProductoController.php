<?php

namespace App\Http\Controllers\Pos;

use App\Models\Actividad;
use App\Models\Pos\PosCategoria;
use App\Models\Pos\PosMovimiento;
use App\Models\Pos\PosProducto;
use App\Models\Pos\PosProveedor;
use App\Services\Pos\{Inventario,CatalogoProductos,CatalogoAuxiliar};
use App\Support\PosPaises;
use App\Support\Archivos;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Productos, servicios, categorías e inventario (ajustes y kardex). */
class ProductoController extends PosBase
{
    public function categoriaCrear(Request $r){return view('pos.categoria-form',$this->comunes($r));}
    public function foto(Request $request, PosProducto $producto)
    {
        $this->delCyber($request,$producto);
        abort_unless(Archivos::existe($producto->foto),404);
        return response(Storage::disk(Archivos::DISCO)->get($producto->foto),200,[
            'Content-Type'=>Storage::disk(Archivos::DISCO)->mimeType($producto->foto),
            'Cache-Control'=>'private, max-age=3600','Vary'=>'Cookie','X-Content-Type-Options'=>'nosniff',
        ]);
    }
    /** Foto de la galería del producto. */
    public function galeria(Request $request, PosProducto $producto, \App\Models\Pos\PosProductoFoto $foto)
    {
        $this->delCyber($request,$producto);
        abort_unless($foto->producto_id === $producto->id && Archivos::existe($foto->ruta),404);
        return response(Storage::disk(Archivos::DISCO)->get($foto->ruta),200,[
            'Content-Type'=>Storage::disk(Archivos::DISCO)->mimeType($foto->ruta),
            'Cache-Control'=>'private, max-age=3600','Vary'=>'Cookie','X-Content-Type-Options'=>'nosniff',
        ]);
    }
    public function index(Request $request)
    {
        $c = $this->comunes($request);
        $id = $c['cyberPos']->id;
        $q = PosProducto::where('cyber_id', $id)->with('categoria', 'proveedor')
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($w) => $w->where('nombre', 'like', '%' . $request->input('q') . '%')->orWhere('codigo', $request->input('q'))))
            ->when($request->filled('categoria'), fn ($q) => $q->where('categoria_id', $request->integer('categoria')))
            ->when($request->input('ver') === 'bajo', fn ($q) => $q->where('controla_stock', true)->whereColumn('stock', '<=', 'stock_minimo'))
            ->when($request->input('ver') === 'vence', fn ($q) => $q->porVencer()->reorder('vence_en'))
            ->when($request->input('ver') === 'inactivos', fn ($q) => $q->where('activo', false), fn ($q) => $q->where('activo', true));
        $valor = \App\Services\Pos\ValorInventario::calcular($c['cfg'])['totales'];
        return view('pos.productos', $c + [
            'productos' => $q->orderBy('nombre')->paginate(40)->withQueryString(),
            'categorias' => PosCategoria::where('cyber_id', $id)->withCount('productos')->orderBy('orden')->orderBy('nombre')->get(),
            'bajos' => PosProducto::where('cyber_id', $id)->where('activo', true)->where('controla_stock', true)->whereColumn('stock', '<=', 'stock_minimo')->count(),
            'valor' => $valor,
            'porVencer' => PosProducto::where('cyber_id', $id)->porVencer()->count(),
            'total' => PosProducto::where('cyber_id', $id)->where('activo', true)->count(),
        ]);
    }

    public function crear(Request $request)
    {
        return $this->formulario($request, new PosProducto(['tipo' => $request->input('tipo', 'producto'), 'activo' => true, 'unidad' => 'unid.']));
    }

    public function editar(Request $request, PosProducto $producto)
    {
        $this->delCyber($request, $producto);
        return $this->formulario($request, $producto);
    }

    protected function formulario(Request $request, PosProducto $p)
    {
        $c = $this->comunes($request);
        return view('pos.producto-form', $c + [
            'p' => $p,
            'categorias' => PosCategoria::where('cyber_id', $c['cyberPos']->id)->orderBy('nombre')->get(),
            'proveedores' => PosProveedor::where('cyber_id', $c['cyberPos']->id)->where('activo', true)->orderBy('nombre')->get(),
        ]);
    }

    public function guardar(Request $request)
    {
        $cy = $this->cyber($request);
        $p = CatalogoProductos::crear($request,$cy->id);
        Actividad::registrar('pos_producto_crear', $p->nombre);
        return redirect()->route($request->boolean('otro') ? 'pos.productos.crear' : 'pos.productos', $request->boolean('otro') ? ['tipo' => $p->tipo] : [])
            ->with('mensaje', '«' . $p->nombre . '» guardado.');
    }

    public function actualizar(Request $request, PosProducto $producto)
    {
        $this->delCyber($request, $producto);
        CatalogoProductos::editar($request,$producto);
        Actividad::registrar('pos_producto_editar', $producto->nombre);
        return redirect()->route('pos.productos')->with('mensaje', '«' . $producto->nombre . '» actualizado.');
    }

    /** Con ventas o movimientos no se borra: se desactiva (así no se pierde el historial). */
    public function borrar(Request $request, PosProducto $producto)
    {
        $this->delCyber($request, $producto);
        $deleted = CatalogoProductos::borrar($producto);
        if (!$deleted) {
            return back()->with('mensaje', '«' . $producto->nombre . '» tiene historial: se desactivó (ya no sale en la caja).');
        }
        return back()->with('mensaje', 'Producto borrado.');
    }

    public function ajuste(Request $request, PosProducto $producto)
    {
        $this->delCyber($request, $producto);
        $d = $request->validate([
            'modo' => ['required', 'in:sumar,restar,fijar'],
            'cantidad' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'motivo' => ['required', 'string', 'max:120'],
        ]);
        $cant = DB::transaction(function () use ($producto, $d, $request) {
            $producto = PosProducto::whereKey($producto->id)->lockForUpdate()->firstOrFail();
            $stock = $producto->stock;
            if (!$producto->controla_stock) {
                $producto->update(['controla_stock' => true]);
            }
            $cant = match ($d['modo']) { 'sumar' => (float) $d['cantidad'], 'restar' => -(float) $d['cantidad'], 'fijar' => (float) $d['cantidad'] - (float) $producto->stock };
            if ($cant != 0) {
                Inventario::mover($producto, $cant, 'ajuste', $d['motivo'], $request->user()->id);
            }
            return $cant;
        });
        Actividad::registrar('pos_ajuste', $producto->nombre . ' ' . ($cant > 0 ? '+' : '') . $cant . ' · ' . $d['motivo']);
        return back()->with('mensaje', 'Inventario de «' . $producto->nombre . '» ajustado.');
    }

    /** Ficha del producto: lo que vale, lo que deja, lo que hay y cómo se vende. */
    /**
     * Ficha del producto como imagen HD (1080×1350 a doble resolución) para publicar en WhatsApp:
     * foto, nombre, precio, código y cómo pedirlo (WhatsApp con QR, correo, dirección), con los colores del negocio.
     */
    public function fichaImagen(Request $request, PosProducto $producto)
    {
        $this->delCyber($request, $producto);
        $cfg = $this->comunes($request)['cfg'];
        $producto->load('categoria');
        $cy = \App\Models\Cyber::find($producto->cyber_id);
        $wa = trim((string) ($cfg->whatsapp ?: $cfg->telefono));
        $digitos = preg_replace('/\D+/', '', $wa);
        if ($digitos !== '' && strlen($digitos) <= 8) { // sin código de país: se le pone el del negocio
            $digitos = preg_replace('/\D+/', '', \App\Support\Ejemplos::de($cfg->pais)['prefijo']) . $digitos;
        }
        $barras = null;
        if ($producto->codigo && preg_match('/^[\x20-\x7E]{1,48}$/D', $producto->codigo)) {
            $g = new \Picqer\Barcode\BarcodeGeneratorSVG;
            $barras = preg_replace('/^.*?(?=<svg)/s', '', $g->getBarcode($producto->codigo, $g::TYPE_CODE_128, 2, 60));
        }
        $html = view('pos.producto-ficha-imagen', [
            'p' => $producto, 'cfg' => $cfg, 'marca' => \App\Services\Exportar\Exportar::marca($cy),
            'negocio' => $cfg->nombre_comercial ?: $cy?->nombre, 'foto' => \App\Support\Archivos::dataUri($producto->foto),
            'extras' => $producto->fotos()->limit(3)->get()->map(fn ($f) => \App\Support\Archivos::dataUri($f->ruta))->filter()->values()->all(),
            'barras' => $barras, 'whatsapp' => $wa, 'enlaceWa' => $digitos !== '' ? 'https://wa.me/' . $digitos . '?text=' . rawurlencode('Hola, me interesa: ' . $producto->nombre . ($producto->codigo ? ' (código ' . $producto->codigo . ')' : '')) : null,
            'fuentesCss' => \App\Services\CvDatos::fuentesCss('pro'), 'qrJs' => @file_get_contents(public_path('vendor/qr-code-styling.min.js')) ?: '',
        ])->render();
        try {
            $png = \App\Services\CvPdf::png($html, '.ficha', 2, 1080, 1350);
        } catch (\Throwable $e) {
            report($e);
            return back()->with('error', 'No se pudo crear la imagen de la ficha. Intente de nuevo.');
        }
        $archivo = 'Ficha_' . \Illuminate\Support\Str::slug($producto->nombre) . '.png';
        return response($png, 200, ['Content-Type' => 'image/png', 'Content-Disposition' => ($request->boolean('descargar') ? 'attachment' : 'inline') . '; filename="' . $archivo . '"', 'Cache-Control' => 'private, no-store']);
    }

    public function ficha(Request $request, PosProducto $producto)
    {
        $this->delCyber($request, $producto);
        $c = $this->comunes($request);
        $cfg = $c['cfg'];
        $producto->load('categoria', 'proveedor', 'fotos');
        $vendidas = fn ($desde = null) => \App\Models\Pos\PosVentaItem::where('producto_id', $producto->id)
            ->whereHas('venta', fn ($v) => $v->where('estado', '!=', 'anulada')->when($desde, fn ($w) => $w->where('created_at', '>=', $desde)));
        $tasa = $producto->tasa($cfg);
        $neto = $cfg->preciosIncluyen() && $tasa > 0 ? (float) $producto->precio / (1 + $tasa / 100) : (float) $producto->precio;
        $stock = max(0.0, (float) $producto->stock);

        $barras = null;
        if ($producto->codigo && preg_match('/^[\x20-\x7E]{1,48}$/D', $producto->codigo)) {
            $g = new \Picqer\Barcode\BarcodeGeneratorSVG;
            $barras = preg_replace('/^.*?(?=<svg)/s', '', $g->getBarcode($producto->codigo, $g::TYPE_CODE_128, 2, 50));
        }

        return view('pos.producto-ficha', $c + [
            'p' => $producto, 'barras' => $barras,
            'ganancia' => $neto - (float) $producto->costo,
            'margen' => $neto > 0 ? ($neto - (float) $producto->costo) / $neto * 100 : null,
            'valor' => ['costo' => $stock * (float) $producto->costo, 'venta' => $stock * (float) $producto->precio, 'ganancia' => $stock * ($neto - (float) $producto->costo)],
            'ventas' => [
                'mes_cant' => (float) $vendidas(now()->subDays(30))->sum('cantidad'), 'mes_total' => (float) $vendidas(now()->subDays(30))->sum('total'),
                'cant' => (float) $vendidas()->sum('cantidad'), 'total' => (float) $vendidas()->sum('total'),
                'ultima' => \App\Models\Pos\PosVenta::where('estado', '!=', 'anulada')->whereHas('items', fn ($i) => $i->where('producto_id', $producto->id))->max('created_at'),
            ],
            'movs' => PosMovimiento::where('producto_id', $producto->id)->with('usuario')->latest('id')->limit(8)->get(),
        ]);
    }

    public function kardex(Request $request, PosProducto $producto)
    {
        $this->delCyber($request, $producto);
        return view('pos.kardex', $this->comunes($request) + [
            'p' => $producto,
            'movs' => PosMovimiento::where('producto_id', $producto->id)->with('usuario')->latest('id')->paginate(50),
        ]);
    }

    // ── Categorías (desde la misma pantalla de productos)

    public function categoria(Request $request)
    {
        $cy = $this->cyber($request);
        $cat = $request->filled('id') ? PosCategoria::where('cyber_id',$cy->id)->findOrFail($request->integer('id')) : null;
        $cat = CatalogoAuxiliar::guardar($request,$cy->id,'category',$cat);
        return back()->with('mensaje', 'Categoría guardada.');
    }

    public function categoriaBorrar(Request $request, PosCategoria $categoria)
    {
        $this->delCyber($request, $categoria);
        CatalogoAuxiliar::borrar($categoria);
        return back()->with('mensaje', 'Categoría borrada.');
    }


}
