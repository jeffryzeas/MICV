<?php

namespace App\Http\Controllers\Iglesia;

use App\Http\Controllers\Controller;
use App\Models\Actividad;
use App\Models\Iglesia\Campo;
use App\Models\Iglesia\Directiva;
use App\Models\Iglesia\Miembro;
use App\Models\Iglesia\Movimiento;
use App\Models\Iglesia\Perfil;
use App\Models\Iglesia\Recaudo;
use App\Services\Iglesia\Fondos;
use App\Services\Iglesia\Hoja;
use App\Support\Archivos;
use App\Support\Iglesia;
use App\Support\PosPaises;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Dinero de la iglesia por fondos. Nada se borra: lo equivocado se anula y queda a la vista. */
class FinanzasController extends Controller
{
    /** Cada lista con su formulario: [título, singular, ícono, tipos]. */
    public const CLASES = [
        'ingresos' => ['Diezmos, ofrendas e ingresos', 'Anotar ingreso', 'hand-coins'],
        'gastos' => ['Compras y gastos', 'Registrar gasto', 'shopping-cart'],
        'entregas' => ['Entregas al pastor y al presbiterio', 'Registrar entrega', 'landmark'],
        'materiales' => ['Donaciones materiales', 'Registrar donación material', 'package'],
    ];

    /** Tipos que puede registrar el usuario en cada formulario. */
    public static function tipos(string $clase): array
    {
        $dir = Iglesia::directivaFija();

        return match ($clase) {
            // El presidente de una directiva maneja lo de su directiva; los diezmos los lleva la iglesia.
            'ingresos' => collect(Movimiento::INGRESOS)->except($dir ? ['diezmo', 'primicia', 'recaudo'] : ['recaudo'])->all(),
            'gastos' => ['gasto' => Movimiento::SALIDAS['gasto']],
            'entregas' => $dir ? [] : collect(Movimiento::SALIDAS)->except('gasto')->all(),
            'materiales' => ['material' => Movimiento::TIPOS['material']],
        };
    }

    private function filtrada(Request $r, $desde, $hasta, ?string $clase = null)
    {
        $r->validate(['tipo' => ['nullable', Rule::in(array_keys(Movimiento::TIPOS))], 'campo' => 'nullable|integer', 'miembro' => 'nullable|integer', 'directiva' => 'nullable|integer', 'recaudo' => 'nullable|integer', 'q' => 'nullable|string|max:100', 'categoria' => ['nullable', Rule::in(array_keys(Movimiento::CATEGORIAS))]]);
        $l = '%'.addcslashes((string) $r->query('q'), '%_\\').'%';

        return Movimiento::with(['miembro', 'campo', 'directiva', 'recaudo', 'autor'])->entre($desde->toDateString(), $hasta->toDateString())->delCampo($r->query('campo'))
            ->when($clase, fn ($q) => match ($clase) {
                'gastos' => $q->where('tipo', 'gasto'), 'entregas' => $q->whereIn('tipo', ['entrega_pastor', 'presbiterio']), 'materiales' => $q->where('tipo', 'material'),
                default => $q->where('salida', false)->whereNotIn('tipo', ['material', 'traslado']),
            })
            ->when($r->query('q'), fn ($q) => $q->where(fn ($w) => $w->where('nombre', 'like', $l)->orWhere('numero', 'like', $l)->orWhere('concepto', 'like', $l)->orWhere('referencia', 'like', $l)))
            ->when($r->query('tipo'), fn ($q, $v) => $q->where('tipo', $v))->when($r->query('categoria'), fn ($q, $v) => $q->where('categoria', $v))
            ->when($r->query('miembro'), fn ($q, $v) => $q->where('miembro_id', $v))->when($r->query('directiva'), fn ($q, $v) => $q->where('directiva_id', $v))->when($r->query('recaudo'), fn ($q, $v) => $q->where('recaudo_id', $v));
    }

    /** Totales por moneda (nunca se suman monedas distintas). El saldo inicial, los traslados y lo material no son ingreso. */
    private function resumen($q): array
    {
        $res = [];
        foreach ((clone $q)->withoutEagerLoads()->vigentes()->whereNotIn('tipo', Movimiento::SIN_TOTAL)->reorder()->selectRaw('moneda, tipo, salida, COUNT(*) n, SUM(monto) t')->groupBy('moneda', 'tipo', 'salida')->get() as $f) {
            $x = &$res[$f->moneda];
            $x ??= ['entra' => 0, 'sale' => 0, 'n' => 0, 'tipos' => []];
            $x[$f->salida ? 'sale' : 'entra'] += (float) $f->t;
            $x['n'] += $f->n;
            $x['tipos'][$f->tipo] = ['n' => $f->n, 'total' => (float) $f->t];
            unset($x);
        }
        foreach ($res as &$x) {
            uasort($x['tipos'], fn ($a, $b) => $b['total'] <=> $a['total']);
        }

        return $res ?: [Iglesia::perfil()->moneda => ['entra' => 0, 'sale' => 0, 'n' => 0, 'tipos' => []]];
    }

    /** Panel: cuánto hay en cada fondo y qué pasó en el mes. */
    public function index(Request $r)
    {
        [$desde, $hasta] = InicioController::rango($r);
        $q = $this->filtrada($r, $desde, $hasta);

        return view('iglesia.finanzas.index', ['fondos' => Fondos::resumen($r->query('campo')), 'resumen' => $this->resumen($q), 'desde' => $desde, 'hasta' => $hasta,
            'ultimos' => (clone $q)->orderByDesc('fecha')->orderByDesc('id')->limit(12)->get(), 'materiales' => Movimiento::vigentes()->where('tipo', 'material')->entre($desde->toDateString(), $hasta->toDateString())->delCampo($r->query('campo'))->count(),
            'recaudos' => Iglesia::puede('igl_recaudos') ? Recaudo::whereNull('cerrado_en')->withSum('aportes as dado', 'monto')->orderByDesc('id')->limit(4)->get() : collect()]);
    }

    public function lista(Request $r, string $clase)
    {
        abort_unless(self::tipos($clase), 403);
        [$desde, $hasta] = $r->filled('miembro') && !$r->filled('desde') ? [now()->startOfYear(), now()->startOfDay()] : InicioController::rango($r);
        $q = $this->filtrada($r, $desde, $hasta, $clase);

        return view('iglesia.finanzas.lista', ['clase' => $clase, 'def' => self::CLASES[$clase], 'resumen' => $this->resumen($q), 'movs' => (clone $q)->orderByDesc('fecha')->orderByDesc('id')->paginate(30)->withQueryString(), 'desde' => $desde, 'hasta' => $hasta,
            'directivas' => Directiva::where('activa', true)->orderBy('nombre')->get(), 'filtroMiembro' => $r->filled('miembro') ? Miembro::find($r->integer('miembro')) : null, 'n' => (clone $q)->vigentes()->count()]);
    }

    public function create(Request $r, string $clase)
    {
        $tipos = self::tipos($clase);
        abort_unless($tipos, 403);
        $campos = Iglesia::campos();
        // Saldos para que el formulario diga cuánto hay antes de gastar.
        $saldos = Movimiento::vigentes()->where('fondo', '!=', 'material')->selectRaw('moneda, fondo, campo_id, directiva_id, recaudo_id, SUM(CASE WHEN salida = 1 THEN -monto ELSE monto END) t')->groupBy('moneda', 'fondo', 'campo_id', 'directiva_id', 'recaudo_id')->toBase()->get()
            ->groupBy(fn ($f) => implode('|', [$f->moneda, $f->fondo, (int) $f->campo_id, $f->fondo === 'directiva' ? (int) $f->directiva_id : 0, $f->fondo === 'recaudo' ? (int) $f->recaudo_id : 0]))->map(fn ($g) => round($g->sum('t'), 2));

        return view('iglesia.finanzas.form', ['clase' => $clase, 'def' => self::CLASES[$clase], 'tipos' => $tipos, 'saldos' => $saldos, 'p' => Iglesia::perfil(),
            'directivas' => Directiva::where('activa', true)->orderBy('nombre')->get(), 'recaudos' => Recaudo::whereNull('cerrado_en')->orderBy('nombre')->get(),
            'pastores' => $campos->load('obrero')->mapWithKeys(fn ($c) => [$c->id => $c->obrero?->nombreCompleto()])->filter()->all(), 'm' => $r->filled('miembro') ? Miembro::find($r->integer('miembro')) : null]);
    }

    public function store(Request $r)
    {
        $neg = Iglesia::negocioId();
        $dir = Iglesia::directivaFija();
        $permitidos = array_keys(array_merge(...array_map(fn ($c) => self::tipos($c), array_keys(self::CLASES))));
        $tipo = (string) $r->input('tipo');
        // «De qué fondo sale»: iglesia, d12 (directiva 12) o r5 (recaudo 5).
        if (preg_match('/^([dr])(\d+)$/', (string) $r->input('sale_de'), $x)) {
            $r->merge([$x[1] === 'd' ? 'directiva_id' : 'recaudo_id' => (int) $x[2]]);
        }
        $existe = fn ($t) => ['nullable', 'integer', Rule::exists($t, 'id')->where('cyber_id', $neg)];
        $d = $r->validate(['tipo' => ['required', Rule::in($permitidos)], 'monto' => [$tipo === 'material' ? 'nullable' : 'required', 'numeric', $tipo === 'material' ? 'gte:0' : 'gt:0', 'max:999999999'], 'moneda' => ['required', Rule::in(array_unique(array_column(PosPaises::PAISES, 0)))], 'fecha' => 'required|date|before_or_equal:today|after:1990-01-01',
            'miembro_id' => $existe('igl_miembros'), 'nombre' => 'nullable|string|max:150', 'metodo' => ['nullable', Rule::in(array_keys(Movimiento::METODOS))], 'concepto' => 'nullable|string|max:255', 'referencia' => 'nullable|string|max:80',
            'campo_id' => $existe('igl_campos'), 'directiva_id' => $existe('igl_directivas'), 'recaudo_id' => $existe('igl_recaudos'), 'fondo' => ['nullable', Rule::in(['iglesia', 'pastor'])], 'categoria' => ['nullable', Rule::in(array_keys(Movimiento::CATEGORIAS))],
            'detalle' => 'nullable|array|max:40', 'detalle.*.d' => 'nullable|string|max:150', 'detalle.*.c' => 'nullable|numeric|min:0|max:99999', 'detalle.*.p' => 'nullable|numeric|min:0|max:99999999',
            'comprobante' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:51200']], [], ['miembro_id' => 'persona']);
        unset($d['comprobante']);
        $m = filled($d['miembro_id'] ?? null) ? Miembro::findOrFail($d['miembro_id']) : null;
        $d['nombre'] = $m?->nombreCompleto() ?? ($d['nombre'] ?? null); // copia: el recibo no cambia si después cambia la ficha
        $salida = isset(Movimiento::SALIDAS[$tipo]);
        $d['campo_id'] = Iglesia::campoFijo() ?? (($d['campo_id'] ?? null) ?: null);
        if ($dir) {
            $d['directiva_id'] = $dir;
        }
        if (in_array($tipo, ['diezmo', 'entrega_pastor', 'presbiterio'], true)) {
            $d['directiva_id'] = $d['recaudo_id'] = null;
        }
        if (!$salida && !$dir) {
            $d['recaudo_id'] = null; // los aportes a un recaudo se anotan en Recaudos
        }
        if (filled($d['recaudo_id'] ?? null)) {
            $rec = Recaudo::whereNull('cerrado_en')->findOrFail($d['recaudo_id']);
            $d['directiva_id'] = $rec->directiva_id;
            $d['campo_id'] = $rec->campo_id;
        } elseif (filled($d['directiva_id'] ?? null)) {
            $d['campo_id'] = Directiva::findOrFail($d['directiva_id'])->campo_id;
        }

        // Renglones: lo comprado o lo donado, con su cantidad.
        $d['detalle'] = collect($d['detalle'] ?? [])->filter(fn ($x) => filled($x['d'] ?? null))->map(fn ($x) => ['d' => trim($x['d']), 'c' => (float) (($x['c'] ?? null) ?: 1), 'p' => filled($x['p'] ?? null) ? (float) $x['p'] : null])->values()->all() ?: null;
        if ($tipo === 'gasto' && blank($d['concepto'] ?? null) && !$d['detalle']) {
            throw ValidationException::withMessages(['concepto' => 'Escriba en qué se gastó.']);
        }
        if ($tipo === 'material') {
            if (!$d['detalle'] && blank($d['concepto'] ?? null)) {
                throw ValidationException::withMessages(['concepto' => 'Escriba qué donaron.']);
            }
            $d['monto'] = ($d['monto'] ?? null) ?: 0; // valor aproximado; no suma
        }
        if ($tipo === 'gasto') {
            $d['concepto'] = ($d['concepto'] ?? null) ?: mb_substr(implode(', ', array_column($d['detalle'], 'd')), 0, 255);
            $d['categoria'] = ($d['categoria'] ?? null) ?: 'otro';
        } else {
            $d['categoria'] = null;
        }
        if ($tipo === 'entrega_pastor' && !$d['nombre']) {
            $campo = $d['campo_id'] ? Campo::with('obrero')->find($d['campo_id']) : null;
            $d['nombre'] = $campo ? $campo->obrero?->nombreCompleto() : Iglesia::perfil()->pastor_nombre;
        }
        if ($tipo === 'presbiterio' && !$d['nombre']) {
            $d['nombre'] = Iglesia::perfil()->presbiterio ?: 'Presbiterio';
        }
        $d['fondo'] = Fondos::de($d);
        $d['metodo'] = ($d['metodo'] ?? null) ?: 'efectivo';
        $foto = $r->hasFile('comprobante') ? Archivos::guardarImagen($r->file('comprobante'), 'iglesia/comprobantes', 1600) : null;
        $serie = $tipo === 'gasto' ? 'G' : ($salida ? 'E' : ($tipo === 'material' ? 'D' : 'R'));
        try {
            $mov = DB::transaction(function () use ($d, $salida, $r, $neg, $serie, $foto) {
                if ($salida) {
                    Fondos::exigir($d);
                }

                return Movimiento::create($d + ['salida' => $salida, 'comprobante' => $foto, 'user_id' => $r->user()->id, 'numero' => Perfil::siguiente($neg, $serie === 'R' || $serie === 'G' ? 'recibo' : 'mov-'.$serie, $serie, 5)]);
            });
        } catch (\Throwable $e) {
            Archivos::borrar($foto);
            throw $e;
        }
        Actividad::registrar('iglesia_movimiento', $mov->numero);
        $msj = Movimiento::TIPOS[$mov->tipo].($mov->esMaterial() ? '' : ' de '.Hoja::dinero($mov->monto, $mov->moneda)).' registrado con el número '.$mov->numero.'.';

        return $r->boolean('otro')
            ? redirect()->route('iglesia.finanzas.create', ['clase' => $mov->clase(), 'tipo' => $mov->tipo, 'fecha' => $mov->fecha->toDateString(), 'campo' => $mov->campo_id])->with('mensaje', $msj.' Puede anotar el siguiente.')
            : redirect()->route('iglesia.finanzas.show', $mov)->with('mensaje', $msj);
    }

    public function show(Movimiento $movimiento)
    {
        return view('iglesia.finanzas.show', ['m' => $movimiento->load(['miembro', 'campo', 'directiva', 'recaudo', 'autor']), 'bien' => Iglesia::puede('igl_inventario') ? \App\Models\Iglesia\Bien::where('movimiento_id', $movimiento->id)->get() : null]);
    }

    public function comprobante(Movimiento $movimiento)
    {
        abort_unless(Archivos::existe($movimiento->comprobante), 404);

        return Storage::disk(Archivos::DISCO)->response($movimiento->comprobante, null, ['Cache-Control' => 'private, max-age=3600']);
    }

    public function anular(Request $r, Movimiento $movimiento)
    {
        abort_unless(Iglesia::esJefe() || (int) $movimiento->user_id === (int) $r->user()->id, 403, 'Solo quien lo registró o el encargado puede anularlo.');
        $d = $r->validate(['motivo' => 'required|string|max:255']);
        abort_if($movimiento->anulado_en, 422, 'Ya estaba anulado.');
        abort_if($movimiento->tipo === 'traslado', 422, 'Un traslado entre fondos no se anula.');
        $movimiento->update(['anulado_en' => now(), 'motivo_anulacion' => $d['motivo']]);
        Actividad::registrar('iglesia_anular', $movimiento->numero.' · '.$d['motivo']);

        return back()->with('mensaje', $movimiento->numero.' anulado. Ya no cuenta en el fondo.');
    }

    public function recibo(Movimiento $movimiento)
    {
        $p = Iglesia::perfil();

        return Hoja::pdf(view('iglesia.pdf.recibo', ['m' => $movimiento->load(['miembro', 'campo.obrero', 'directiva', 'recaudo', 'autor']), 'p' => $p, 'logo' => $p->logoData()])->render(), 'recibo-'.$movimiento->numero.'.pdf');
    }

    public function exportar(Request $r)
    {
        $r->validate(['clase' => ['nullable', Rule::in(array_keys(self::CLASES))]]);
        $clase = $r->query('clase');
        [$desde, $hasta] = InicioController::rango($r);
        $q = $this->filtrada($r, $desde, $hasta, $clase);
        $movs = (clone $q)->orderBy('fecha')->orderBy('id')->get();
        $res = $this->resumen($q);
        $m = $r->filled('miembro') ? Miembro::find($r->integer('miembro')) : null;
        $titulo = $m ? 'Aportes de '.$m->nombreCompleto() : ($clase ? self::CLASES[$clase][0] : 'Informe económico');
        $periodo = 'Del '.$desde->format('d/m/Y').' al '.$hasta->format('d/m/Y');
        if ($r->query('formato') === 'excel') {
            $c = fn ($n, $a, $t = 'texto', $x = []) => ['nombre' => $n, 'ancho' => $a, 'tipo' => $t] + $x;
            $hojas = [];
            foreach (array_unique(array_merge(array_keys($res), $movs->pluck('moneda')->all())) as $mon) {
                $hojas[] = ['nombre' => 'Movimientos '.$mon, 'totales' => true, 'nota' => 'Los anulados van en cero.', 'columnas' => [$c('Número', 16), $c('Fecha', 12, 'fecha'), $c('Tipo', 24), $c('Fondo', 28), $c('De / para', 32), $c('Concepto', 34), $c('Forma', 15), $c('Referencia', 16), $c('Iglesia', 24), $c('Entra', 14, 'decimal', ['total' => true]), $c('Sale', 14, 'decimal', ['total' => true]), $c('Estado', 12)],
                    'filas' => $movs->where('moneda', $mon)->map(fn ($x) => [$x->numero, $x->fecha->toDateString(), Movimiento::TIPOS[$x->tipo] ?? $x->tipo, $x->fondoLegible(), $x->quien(), $x->concepto, Movimiento::METODOS[$x->metodo] ?? '', $x->referencia, Iglesia::nombreDe($x), $x->salida || $x->anulado_en || $x->esMaterial() ? null : (float) $x->monto, $x->salida && !$x->anulado_en ? (float) $x->monto : null, $x->anulado_en ? 'Anulado' : 'Vigente'])->values()->all()];
            }

            return Hoja::excel($titulo, $periodo, $hojas, 'finanzas.xlsx');
        }

        return Hoja::informe('iglesia.pdf.finanzas', ['titulo' => $titulo, 'periodo' => $periodo, 'resumen' => $res, 'movs' => $movs, 'fondos' => $clase || $m ? null : Fondos::resumen($r->query('campo'))], 'finanzas.pdf', 'Informe económico');
    }
}
