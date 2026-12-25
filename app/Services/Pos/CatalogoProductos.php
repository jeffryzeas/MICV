<?php

namespace App\Services\Pos;

use App\Models\Pos\{PosProducto,PosProductoFoto,PosVentaItem};
use App\Services\FotoProducto;
use App\Support\Archivos;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CatalogoProductos
{
    public static function crear(Request $request, int $tenant): PosProducto
    {
        $data = self::validar($request,$tenant);
        $initial = (float)($data['stock_inicial'] ?? 0);
        unset($data['stock_inicial']);
        $photo = $request->hasFile('foto') ? FotoProducto::guardar($request->file('foto')) : null;
        try {
            return DB::transaction(function () use ($request,$tenant,$data,$initial,$photo) {
                $product = PosProducto::create($data+['cyber_id'=>$tenant,'stock'=>0,'foto'=>$photo]);
                self::galeria($request,$product);
                if ($product->controla_stock && $initial != 0) {
                    Inventario::mover($product,$initial,'inicial','Al crear el producto',$request->user()->id,(float)$product->costo);
                }
                return $product;
            });
        } catch (\Throwable $error) {
            Archivos::borrar($photo);
            throw $error;
        }
    }

    public static function editar(Request $request, PosProducto $product): void
    {
        $data = self::validar($request,(int)$product->cyber_id,$product->id);
        unset($data['stock_inicial']);
        $previous = $product->foto;
        $photo = $request->hasFile('foto') ? FotoProducto::guardar($request->file('foto')) : null;
        if ($photo || $request->boolean('quitar_foto')) $data['foto'] = $photo;
        try {
            DB::transaction(function () use ($request,$product,$data) {
                $product->update($data);
                self::galeria($request,$product);
            });
        } catch (\Throwable $error) {
            Archivos::borrar($photo);
            throw $error;
        }
        if (array_key_exists('foto',$data) && $previous !== $photo) {
            DB::afterCommit(fn()=>Archivos::borrar($previous));
        }
    }

    public static function borrar(PosProducto $product): bool
    {
        if ($product->movimientos()->exists() || PosVentaItem::where('producto_id',$product->id)->exists()) {
            $product->update(['activo'=>false]);
            return false;
        }
        $photos = array_merge([$product->foto], $product->fotos()->pluck('ruta')->all());
        $product->delete();
        DB::afterCommit(fn()=>array_map(fn($r)=>Archivos::borrar($r),$photos));
        return true;
    }

    /** Máximo de fotos por producto (principal + galería). */
    public const MAX_FOTOS = 8;

    /**
     * Galería: quita las marcadas, pone otra como principal y agrega las nuevas (máx. 8 en total).
     */
    private static function galeria(Request $request, PosProducto $product): void
    {
        $quitar = array_map('intval', (array) $request->input('quitar_fotos', []));
        $borrar = [];
        if ($quitar) {
            $q = PosProductoFoto::where('producto_id', $product->id)->whereIn('id', $quitar);
            $borrar = $q->pluck('ruta')->all();
            $q->delete();
        }
        // «Usar como principal»: intercambia la foto de la galería con la principal.
        if ($id = (int) $request->input('principal')) {
            $f = PosProductoFoto::where('producto_id', $product->id)->find($id);
            if ($f) {
                $antes = $product->foto;
                $product->update(['foto' => $f->ruta]);
                $antes ? $f->update(['ruta' => $antes]) : $f->delete();
            }
        }
        $nuevas = array_filter((array) $request->file('fotos', []));
        $lugar = self::MAX_FOTOS - ($product->foto ? 1 : 0) - PosProductoFoto::where('producto_id', $product->id)->count();
        $orden = (int) PosProductoFoto::where('producto_id', $product->id)->max('orden');
        foreach (array_slice($nuevas, 0, max(0, $lugar)) as $archivo) {
            $ruta = FotoProducto::guardar($archivo);
            if (!$product->foto) { $product->update(['foto' => $ruta]); continue; } // sin principal: la primera nueva lo es
            PosProductoFoto::create(['producto_id' => $product->id, 'ruta' => $ruta, 'orden' => ++$orden]);
        }
        // Si quitaron la principal, la primera de la galería pasa a serlo.
        if (!$product->foto && ($f = PosProductoFoto::where('producto_id', $product->id)->orderBy('orden')->first())) {
            $product->update(['foto' => $f->ruta]);
            $f->delete();
        }
        if ($borrar) DB::afterCommit(fn () => array_map(fn ($r) => Archivos::borrar($r), $borrar));
    }

    private static function validar(Request $request, int $cyberId, ?int $id = null): array
    {
        $d = $request->validate([
            'foto'=>['nullable','image','mimes:jpg,jpeg,png,webp','max:51200'],
            'quitar_foto'=>['nullable','boolean'],
            'fotos'=>['nullable','array','max:'.self::MAX_FOTOS],
            'fotos.*'=>['image','mimes:jpg,jpeg,png,webp','max:51200'],
            'quitar_fotos'=>['nullable','array'], 'quitar_fotos.*'=>['integer'],
            'principal'=>['nullable','integer'],
            'descripcion'=>['nullable','string','max:600'],
            'tipo' => ['required', 'in:producto,servicio'],
            'nombre' => ['required', 'string', 'max:150'],
            'codigo' => ['nullable', 'string', 'max:60', Rule::unique('pos_productos', 'codigo')->where('cyber_id', $cyberId)->ignore($id)],
            'categoria_id' => ['nullable', Rule::exists('pos_categorias', 'id')->where('cyber_id', $cyberId)],
            'proveedor_id' => ['nullable', Rule::exists('pos_proveedores', 'id')->where('cyber_id', $cyberId)],
            'precio' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'costo' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'impuesto' => ['nullable', 'in:general,exento,propio'], // no viene si el negocio no trabaja con IVA
            'impuesto_tasa' => ['nullable', 'required_if:impuesto,propio', 'numeric', 'min:0', 'max:100'],
            'stock_inicial' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'stock_minimo' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'unidad' => ['nullable', 'string', 'max:15'],
            'precio_mayor' => ['nullable', 'required_with:mayor_desde', 'numeric', 'min:0', 'max:999999999', 'lte:precio'],
            'mayor_desde' => ['nullable', 'required_with:precio_mayor', 'numeric', 'gt:1', 'max:1000000'],
            'vence_en' => ['nullable', 'date', 'after:2000-01-01', 'before:2100-01-01'],
        ], [
            'precio_mayor.lte' => 'El precio por mayor no puede ser más alto que el precio normal.',
            'mayor_desde.gt' => 'El precio por mayor debe empezar desde 2 unidades o más.',
            'foto.uploaded' => 'La foto no se pudo subir. Vuelva a elegirla: el sistema la ajusta sola antes de enviarla.',
            'foto.image' => 'Ese archivo no es una foto. Use una imagen de la cámara o la galería.',
            'foto.mimes' => 'Use una foto JPG, PNG o WebP.',
            'fotos.max' => 'Máximo '.self::MAX_FOTOS.' fotos por producto.',
            'fotos.*.image' => 'Uno de los archivos no es una foto.',
            'fotos.*.uploaded' => 'Una foto no se pudo subir. Vuelva a elegirla.',
        ], ['codigo' => 'SKU', 'precio' => 'precio de venta', 'impuesto_tasa' => 'tasa de impuesto', 'precio_mayor' => 'precio por mayor', 'mayor_desde' => 'cantidad para el precio por mayor', 'vence_en' => 'vencimiento']);
        unset($d['foto'],$d['quitar_foto'],$d['fotos'],$d['quitar_fotos'],$d['principal']);
        $d['en_catalogo'] = $request->boolean('en_catalogo', true);
        if (!empty($d['impuesto'])) {
            $d['exento'] = $d['impuesto'] === 'exento';
            $d['impuesto_tasa'] = $d['impuesto'] === 'propio' ? $d['impuesto_tasa'] : null;
        } else {
            unset($d['impuesto_tasa']); // sin IVA: lo que tuviera el producto queda igual por si lo activan
        }
        unset($d['impuesto']);
        $d['costo'] = $d['costo'] ?? 0;
        $d['stock_minimo'] = $d['stock_minimo'] ?? 0;
        $d['unidad'] = ($d['unidad'] ?? null) ?: ($d['tipo'] === 'servicio' ? 'serv.' : 'unid.');
        $d['controla_stock'] = $d['tipo'] === 'producto' && $request->boolean('controla_stock');
        $d['favorito'] = $request->boolean('favorito');
        $d['activo'] = $request->boolean('activo', true);
        $d['codigo'] = filled($d['codigo'] ?? null) ? trim($d['codigo']) : null;
        return $d;
    }
}
