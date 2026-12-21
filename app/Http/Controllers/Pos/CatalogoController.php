<?php

namespace App\Http\Controllers\Pos;

use App\Models\Actividad;
use App\Models\Pos\PosProducto;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Administración del catálogo en línea: publicar, enlace para compartir, QR y qué productos salen. */
class CatalogoController extends PosBase
{
    public function index(Request $request)
    {
        $c = $this->comunes($request);
        $cfg = $c['cfg'];
        $d = $request->validate(['q' => 'nullable|string|max:100', 'ver' => 'nullable|in:visibles,ocultos,sin_foto']);
        $base = PosProducto::where('cyber_id', $cfg->cyber_id)->where('activo', true);
        $resumen = [
            'visibles' => (clone $base)->where('en_catalogo', true)->count(),
            'ocultos' => (clone $base)->where('en_catalogo', false)->count(),
            'sin_foto' => (clone $base)->where('en_catalogo', true)->whereNull('foto')->count(),
        ];
        $productos = $base->with('categoria')
            ->when($d['q'] ?? null, function ($w, $q) {
                foreach (preg_split('/\s+/', trim($q)) as $p) {
                    $w->where(fn ($x) => $x->where('nombre', 'like', "%$p%")->orWhere('codigo', 'like', "$p%"));
                }
            })
            ->when(($d['ver'] ?? '') === 'visibles', fn ($w) => $w->where('en_catalogo', true))
            ->when(($d['ver'] ?? '') === 'ocultos', fn ($w) => $w->where('en_catalogo', false))
            ->when(($d['ver'] ?? '') === 'sin_foto', fn ($w) => $w->where('en_catalogo', true)->whereNull('foto'))
            ->orderByDesc('favorito')->orderBy('nombre')->paginate(30)->withQueryString();

        return view('pos.catalogo', $c + compact('resumen', 'productos') + [
            'enlace' => $cfg->catalogo_slug ? route('catalogo.ver', $cfg->catalogo_slug) : null,
            'puedeConfigurar' => $request->user()->esAdmin() || $request->user()->tienePermiso('pos.config'),
            'puedeEditar' => $request->user()->esAdmin() || $request->user()->tienePermiso('pos.productos.editar'),
        ]);
    }

    public function guardar(Request $request)
    {
        $cfg = $this->config($request);
        $d = $request->validate([
            'catalogo_slug' => ['nullable', 'string', 'max:60', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('pos_config', 'catalogo_slug')->ignore($cfg->id)],
            'catalogo_mensaje' => ['nullable', 'string', 'max:300'],
        ], ['catalogo_slug.regex' => 'Use solo minúsculas, números y guiones (ej. mi-tienda).', 'catalogo_slug.unique' => 'Esa dirección ya la usa otro negocio. Pruebe otra.'], ['catalogo_slug' => 'dirección del enlace']);
        $d['catalogo_activo'] = $request->boolean('catalogo_activo');
        $d['catalogo_existencias'] = $request->boolean('catalogo_existencias');
        if (empty($d['catalogo_slug'])) {
            $d['catalogo_slug'] = $cfg->catalogo_slug ?: ConfigController::slugLibre($cfg->nombre_comercial ?: $cfg->cyber?->nombre);
        }
        $cfg->update($d);
        Actividad::registrar('pos_catalogo', ($d['catalogo_activo'] ? 'Publicó' : 'Apagó').' el catálogo '.$d['catalogo_slug']);

        return back()->with('mensaje', $d['catalogo_activo'] ? 'Catálogo publicado. Ya puede compartir el enlace.' : 'Catálogo guardado (apagado: nadie lo puede ver).');
    }

    /** Mostrar u ocultar un producto en el catálogo (un toque). */
    public function producto(Request $request, PosProducto $producto)
    {
        $this->delCyber($request, $producto);
        $producto->update(['en_catalogo' => $request->boolean('en_catalogo')]);

        return $request->expectsJson() ? response()->json(['ok' => true, 'en_catalogo' => $producto->en_catalogo]) : back();
    }
}
