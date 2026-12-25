<?php

namespace App\Http\Controllers\Pos;

use App\Models\Cliente;
use App\Models\Pos\PosCaja;
use App\Models\Pos\PosCategoria;
use App\Models\Pos\PosProducto;
use App\Models\Pos\PosPendiente;
use App\Models\Pos\PosVenta;
use App\Services\Pos\Ventas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Pantalla de venta (la caja registradora). */
class VenderController extends PosBase
{
    public function index(Request $request)
    {
        $c = $this->comunes($request);
        $idPendiente = $request->validate(['pendiente' => ['nullable', 'uuid']])['pendiente'] ?? null;
        $caja = PosCaja::abiertaDe($c['cyberPos']->id);
        if (!$caja) {
            return view('pos.abrir', $c + ['pendiente' => $idPendiente,
                'ultima' => PosCaja::where('cyber_id', $c['cyberPos']->id)->where('estado', 'cerrada')->latest('id')->first()]);
        }
        $cfg = $c['cfg'];
        // No se mandan todos los productos (con miles se pondría lenta la terminal): solo los rápidos
        // (favoritos y lo más vendido). El resto se busca por nombre o código en el servidor.
        $idsPendiente = $idPendiente ? collect(PosPendiente::where('cyber_id', $cfg->cyber_id)->find($idPendiente)?->contenido['carrito']['items'] ?? [])->pluck('producto_id')->filter()->all() : [];
        $productos = $this->rapidos($cfg, $idsPendiente);
        $cliente = null;
        if ($request->filled('cliente')) {
            $cl = Cliente::find($request->integer('cliente'));
            if ($cl && $cl->esVisiblePara($request->user())) {
                $cliente = ['id' => $cl->id, 'texto' => $cl->nombreCompleto() . ' · ' . ($cl->documentoFormateado() ?: '')];
            }
        }
        $pendientePre = null;
        if ($idPendiente) {
            $pendiente = PosPendiente::where('cyber_id', $cfg->cyber_id)
                ->where('user_id', $request->user()->id)->whereNull('venta_id')->findOrFail($idPendiente);
            $contenido = $pendiente->contenido;
            abort_if($contenido['moneda'] !== $cfg->moneda, 409, 'La moneda del pendiente difiere de la moneda actual del POS.');
            $carrito = $contenido['carrito'];
            $cl = empty($carrito['cliente_id']) ? null : Cliente::find($carrito['cliente_id']);
            $pendientePre = [
                'id' => $pendiente->id,
                'nombre' => $contenido['nombre'],
                'carrito' => $carrito,
                'cliente' => $cl?->esVisiblePara($request->user()) ? ['id' => $cl->id, 'texto' => $cl->nombreCompleto()] : null,
            ];
        }
        return view('pos.vender', $c + [
            'caja' => $caja,
            'productos' => $productos,
            'categorias' => PosCategoria::where('cyber_id', $c['cyberPos']->id)->orderBy('orden')->orderBy('nombre')->get(['id', 'nombre', 'color']),
            'clientePre' => $cliente,
            'pendientePre' => $pendientePre,
            'totalProductos' => PosProducto::where('cyber_id', $cfg->cyber_id)->where('activo', true)->count(),
        ]);
    }

    /** Lo que necesita la terminal de cada producto. */
    public static function fila(PosProducto $p, \App\Models\Pos\PosConfig $cfg): array
    {
        return [
            'foto' => $p->fotoUrl(), 'id' => $p->id, 'n' => $p->nombre, 'c' => $p->codigo, 'p' => (float) $p->precio, 't' => $p->tipo, 'cat' => $p->categoria_id,
            's' => $p->controla_stock ? (float) $p->stock : null, 'min' => $p->controla_stock ? (float) $p->stock_minimo : null,
            'u' => $p->unidad, 'f' => (bool) $p->favorito, 'tasa' => $p->tasa($cfg),
            'pm' => $p->precio_mayor !== null && (float) $p->mayor_desde > 0 ? (float) $p->precio_mayor : null, 'md' => (float) $p->mayor_desde ?: null, 'v' => $p->vencido() ? $p->vence_en->format('d/m/Y') : null,
        ];
    }

    /** Favoritos y lo más vendido en 60 días (hasta 48), más los que pida un pendiente. */
    private function rapidos(\App\Models\Pos\PosConfig $cfg, array $extra = [])
    {
        $top = \App\Models\Pos\PosVentaItem::query()->whereNotNull('producto_id')
            ->whereHas('venta', fn ($v) => $v->where('cyber_id', $cfg->cyber_id)->where('estado', '!=', 'anulada')->where('created_at', '>=', now()->subDays(60)))
            ->selectRaw('producto_id, SUM(cantidad) n')->groupBy('producto_id')->orderByDesc('n')->limit(48)->pluck('producto_id')->all();
        $base = PosProducto::where('cyber_id', $cfg->cyber_id)->where('activo', true);
        $lista = (clone $base)->where(fn ($q) => $q->where('favorito', true)->orWhereIn('id', $top ?: [0])->orWhereIn('id', $extra ?: [0]))->limit(120)->get();
        if ($lista->count() < 24) { // negocio nuevo: completa con los primeros del catálogo
            $lista = $lista->merge((clone $base)->whereNotIn('id', $lista->pluck('id'))->orderBy('nombre')->limit(24 - $lista->count())->get());
        }
        $orden = array_flip($top);

        return $lista->sortBy([fn ($a, $b) => $b->favorito <=> $a->favorito, fn ($a, $b) => ($orden[$a->id] ?? 999) <=> ($orden[$b->id] ?? 999), fn ($a, $b) => strcmp($a->nombre, $b->nombre)])
            ->values()->map(fn ($p) => self::fila($p, $cfg));
    }

    /**
     * Búsqueda para la terminal: por código exacto (lector o cámara) o por nombre / categoría.
     * Devuelve hasta 60 productos.
     */
    public function buscar(Request $request)
    {
        $cfg = $this->config($request);
        $d = $request->validate(['q' => 'nullable|string|max:100', 'codigo' => 'nullable|string|max:60', 'cat' => 'nullable|string|max:10', 'para' => 'nullable|in:compra']);
        // Para compras se agrega el costo y el proveedor (solo a quien puede registrar compras).
        $compra = ($d['para'] ?? null) === 'compra' && ($request->user()->esAdmin() || $request->user()->tienePermiso('pos.compras'));
        $fila = fn ($p) => self::fila($p, $cfg) + ($compra ? ['k' => (float) $p->costo, 'pv' => $p->proveedor_id] : []);
        $base = PosProducto::where('cyber_id', $cfg->cyber_id)->where('activo', true)->when($compra, fn ($w) => $w->where('tipo', 'producto'));
        if (!empty($d['codigo'])) {
            $p = (clone $base)->where('codigo', trim($d['codigo']))->first();

            return response()->json(['productos' => $p ? [$fila($p)] : []]);
        }
        $q = trim((string) ($d['q'] ?? ''));
        $lista = $base->when($q !== '', function ($w) use ($q) {
            foreach (preg_split('/\s+/', $q) as $palabra) {
                $w->where(fn ($x) => $x->where('nombre', 'like', '%'.$palabra.'%')->orWhere('codigo', 'like', $palabra.'%'));
            }
        })
            ->when(($d['cat'] ?? '') === 'fav', fn ($w) => $w->where('favorito', true))
            ->when(ctype_digit((string) ($d['cat'] ?? '')), fn ($w) => $w->where('categoria_id', (int) $d['cat']))
            ->orderByDesc('favorito')->orderBy('nombre')->limit(60)->get();

        return response()->json(['productos' => $lista->map($fila)->values()]);
    }

    /** Cliente nuevo sin salir de la venta: nombre y, si lo tiene, teléfono y documento. */
    public function clienteRapido(Request $request)
    {
        $cy = $this->cyber($request);
        $request->merge(['tipo_persona' => 'fisica']);
        [$c, $yaEstaba] = app(\App\Http\Controllers\ClienteFacturacionController::class)->registrarPara($request, $cy);

        return response()->json(['ok' => true, 'cliente' => ['id' => $c->id, 'texto' => trim($c->nombreCompleto().' · '.($c->documentoFormateado() ?: ''), ' ·')],
            'mensaje' => $yaEstaba ? 'Ese documento ya estaba registrado: se usa esa ficha.' : 'Cliente registrado.']);
    }

    public function guardar(Request $request)
    {
        $cfg = $this->config($request);
        $caja = PosCaja::abiertaDe($cfg->cyber_id);
        if (!$caja) {
            return response()->json(['ok' => false, 'mensaje' => 'La caja está cerrada. Ábrala para vender.'], 422);
        }
        $d = $request->validate(Ventas::reglasItems() + [
            'clave_operacion' => ['required_with:pendiente_id', 'nullable', 'uuid'],
            'pendiente_id' => ['nullable', 'uuid'],
            'pagos'                => ['required', 'array', 'min:1', 'max:5'],
            'pagos.*.metodo'       => ['required', 'string', 'max:20'],
            'pagos.*.monto'        => ['required_unless:pagos.*.metodo,dolares', 'nullable', 'numeric', 'min:0'],
            'pagos.*.referencia'   => ['nullable', 'string', 'max:60'],
            'pagos.*.usd'          => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'cliente_id'           => ['nullable', 'integer'],
            'cliente_nombre'       => ['nullable', 'string', 'max:150'],
            'notas'                => ['nullable', 'string', 'max:300'],
        ], [], ['items' => 'productos', 'pagos' => 'pago']);

        if (!empty($d['cliente_id'])) {
            $cl = Cliente::find($d['cliente_id']);
            if (!$cl || !$cl->esVisiblePara($request->user())) {
                $d['cliente_id'] = null;
            }
        }
        $venta = DB::transaction(function () use ($request, $cfg, $caja, $d) {
            $pendiente = empty($d['pendiente_id']) ? null : PosPendiente::where('cyber_id', $cfg->cyber_id)
                ->where('user_id', $request->user()->id)->lockForUpdate()->findOrFail($d['pendiente_id']);
            if ($pendiente?->venta_id) {
                abort_unless(PosVenta::whereKey($pendiente->venta_id)->where('cyber_id', $cfg->cyber_id)
                    ->where('clave_operacion', $d['clave_operacion'])->exists(), 409, 'Este pendiente ya se cobró.');
            } elseif ($pendiente) {
                abort_if($pendiente->contenido['moneda'] !== $cfg->moneda, 409, 'La moneda del pendiente difiere de la moneda actual del POS.');
            }
            $venta = Ventas::registrar($d, $cfg, $caja, $request->user());
            if ($pendiente && !$pendiente->venta_id) {
                $pendiente->venta_id = $venta->id;
                PosPendiente::withoutTimestamps(fn () => $pendiente->save());
            }

            return $venta;
        });

        return response()->json([
            'ok' => true,
            'venta' => ['id' => $venta->id, 'numero' => $venta->numero, 'total' => $cfg->dinero($venta->total), 'cambio' => (float) $venta->cambio, 'cambioTxt' => $cfg->dinero($venta->cambio),
                'usdTxt' => $venta->tasa_usd ? 'Recibió '.\App\Models\Pos\PosConfig::dolares($venta->pagos()->where('metodo', 'dolares')->sum('monto_moneda')).' · T.C. '.$cfg->tasaTxt((float) $venta->tasa_usd).' · cambio en '.$cfg->moneda : null],
            'urls' => [
                'tiquete' => route('pos.ventas.tiquete', $venta),
                'imagen'  => route('pos.ventas.imagen', $venta),
                'factura' => route('pos.ventas.factura', $venta),
                'pdf' => route('pos.ventas.pdf', $venta),
                'correo'  => route('pos.ventas.correo', $venta),
                'ver'     => route('pos.ventas.show', $venta),
            ],
            'correo' => $venta->cliente?->correo,
            // Existencias nuevas para actualizar la pantalla sin recargar.
            'stock' => PosProducto::where('cyber_id', $cfg->cyber_id)->whereIn('id', collect($d['items'])->pluck('producto_id')->filter())->where('controla_stock', true)->pluck('stock', 'id')->map(fn ($s) => (float) $s),
        ]);
    }
}
