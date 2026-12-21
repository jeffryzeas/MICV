<?php

namespace App\Http\Controllers;

use App\Models\Cyber;
use App\Models\Pos\PosCategoria;
use App\Models\Pos\PosConfig;
use App\Models\Pos\PosProducto;
use App\Models\Pos\PosProductoFoto;
use App\Services\Exportar\Exportar;
use App\Support\Archivos;
use App\Support\Ejemplos;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Catálogo en línea del negocio: enlace fijo (/tienda/{slug}) para mandarle a los clientes.
 * Ven los productos con fotos y precio, arman su pedido y lo envían por WhatsApp. No hay pagos en línea.
 */
class CatalogoPublicoController extends Controller
{
    /**
     * Catálogo por su dirección. Si no está disponible se muestra una página clara
     * (no un error en blanco), y al dueño con sesión se le ofrece publicarlo.
     */
    private function config(string $slug): PosConfig
    {
        $limpio = \Illuminate\Support\Str::lower(trim($slug, " .-_"));
        $cfg = PosConfig::where('catalogo_slug', $limpio)->first();
        if ($cfg && $limpio !== $slug && request()->isMethod('GET')) {
            abort(redirect()->to(str_replace('/tienda/'.rawurlencode($slug), '/tienda/'.$limpio, request()->fullUrl()), 301));
        }
        $cy = $cfg ? Cyber::find($cfg->cyber_id) : null;
        if (!$cfg || !$cy || !$cfg->catalogo_activo || !$cy->activo) {
            $u = request()->user();
            $esDueno = $u && $cfg && ($u->esAdmin() || (int) $u->cyber_id === (int) $cfg->cyber_id);
            abort(response()->view('catalogo.no-disponible', [
                'motivo' => !$cfg ? 'no_existe' : (!$cfg->catalogo_activo ? 'apagado' : 'inactivo'),
                'negocio' => $cfg ? ($cfg->nombre_comercial ?: $cy?->nombre) : null, 'esDueno' => $esDueno,
            ], 404));
        }

        return $cfg->setRelation('cyber', $cy);
    }

    private function productos(PosConfig $cfg)
    {
        return PosProducto::where('cyber_id', $cfg->cyber_id)->where('activo', true)->where('en_catalogo', true);
    }

    /** Número de WhatsApp en formato internacional (solo dígitos) o null. */
    public static function whatsapp(PosConfig $cfg): ?string
    {
        $d = preg_replace('/\D+/', '', (string) ($cfg->whatsapp ?: $cfg->telefono));
        if ($d === '') return null;
        if (strlen($d) <= 8) $d = preg_replace('/\D+/', '', Ejemplos::de($cfg->pais)['prefijo']).$d;

        return $d;
    }

    private function comunes(PosConfig $cfg): array
    {
        $cy = $cfg->cyber;

        return [
            'cfg' => $cfg, 'marca' => Exportar::marca($cy), 'negocio' => $cfg->nombre_comercial ?: $cy->nombre,
            'wa' => self::whatsapp($cfg), 'slug' => $cfg->catalogo_slug,
            'logoUrl' => $cy->logo ? Archivos::dataUri($cy->logo) : null,
        ];
    }

    public function index(Request $request, string $slug)
    {
        $cfg = $this->config($slug);
        $d = $request->validate(['q' => 'nullable|string|max:80', 'cat' => 'nullable|integer']);
        $base = $this->productos($cfg);
        $categorias = PosCategoria::where('cyber_id', $cfg->cyber_id)
            ->whereIn('id', (clone $base)->whereNotNull('categoria_id')->select('categoria_id'))->orderBy('nombre')->get(['id', 'nombre']);
        $q = trim((string) ($d['q'] ?? ''));
        $productos = $base->with('categoria')->withCount('fotos')
            ->when($q !== '', function ($w) use ($q) {
                foreach (preg_split('/\s+/', $q) as $p) {
                    $w->where(fn ($x) => $x->where('nombre', 'like', "%$p%")->orWhere('codigo', 'like', "$p%")->orWhere('descripcion', 'like', "%$p%"));
                }
            })
            ->when($d['cat'] ?? null, fn ($w, $c) => $w->where('categoria_id', $c))
            ->orderByDesc('favorito')->orderBy('nombre')->paginate(24)->withQueryString();

        // Destacados (favoritos) en carrusel, solo en la portada sin filtros.
        $destacados = ($q === '' && empty($d['cat']) && (int) $request->query('page', 1) === 1)
            ? $this->productos($cfg)->where('favorito', true)->with('categoria')->withCount('fotos')->orderBy('nombre')->limit(12)->get() : collect();
        if ($destacados->count() < 2) $destacados = collect();

        return response()->view('catalogo.index', $this->comunes($cfg) + compact('productos', 'categorias', 'q', 'destacados') + ['cat' => (int) ($d['cat'] ?? 0)])
            ->header('X-Robots-Tag', 'noarchive');
    }

    public function producto(string $slug, int $producto)
    {
        $cfg = $this->config($slug);
        $p = $this->productos($cfg)->with('categoria', 'fotos')->findOrFail($producto);
        $otros = $this->productos($cfg)->with('categoria')->withCount('fotos')->where('id', '!=', $p->id)->when($p->categoria_id, fn ($w) => $w->where('categoria_id', $p->categoria_id))
            ->inRandomOrder()->limit(4)->get();

        return view('catalogo.producto', $this->comunes($cfg) + compact('p', 'otros'));
    }

    /** Foto pública: 0 = la principal; si no, una de la galería. */
    public function foto(string $slug, int $producto, ?int $foto = null)
    {
        $cfg = $this->config($slug);
        $p = $this->productos($cfg)->findOrFail($producto);
        $ruta = $foto ? PosProductoFoto::where('producto_id', $p->id)->findOrFail($foto)->ruta : $p->foto;
        abort_unless(Archivos::existe($ruta), 404);

        return response(Storage::disk(Archivos::DISCO)->get($ruta), 200, [
            'Content-Type' => Storage::disk(Archivos::DISCO)->mimeType($ruta),
            'Cache-Control' => 'public, max-age=86400', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** URL pública de las fotos de un producto (principal primero). */
    public static function fotos(PosProducto $p, string $slug): array
    {
        $u = [];
        if ($p->foto) $u[] = route('catalogo.foto', [$slug, $p->id, 'v' => substr(sha1($p->foto), 0, 10)]);
        foreach ($p->relationLoaded('fotos') ? $p->fotos : [] as $f) {
            $u[] = route('catalogo.foto', [$slug, $p->id, $f->id, 'v' => substr(sha1($f->ruta), 0, 10)]);
        }

        return $u;
    }
}
