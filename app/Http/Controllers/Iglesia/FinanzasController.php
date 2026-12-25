<?php

namespace App\Http\Controllers\Iglesia;

use App\Http\Controllers\Controller;
use App\Models\Actividad;
use App\Models\Iglesia\Directiva;
use App\Models\Iglesia\Miembro;
use App\Models\Iglesia\Movimiento;
use App\Models\Iglesia\Perfil;
use App\Services\Iglesia\Hoja;
use App\Support\Iglesia;
use App\Support\PosPaises;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Diezmos, ofrendas, donaciones y gastos. Nada se borra: lo equivocado se anula y queda a la vista. */
class FinanzasController extends Controller
{
    private function filtrada(Request $r, $desde, $hasta)
    {
        $r->validate(['tipo' => ['nullable', Rule::in(array_keys(Movimiento::TIPOS))], 'campo' => 'nullable|integer', 'miembro' => 'nullable|integer']);

        return Movimiento::with(['miembro', 'campo', 'directiva'])->entre($desde->toDateString(), $hasta->toDateString())->delCampo($r->query('campo'))
            ->when($r->query('tipo'), fn ($q, $v) => $q->where('tipo', $v))->when($r->query('miembro'), fn ($q, $v) => $q->where('miembro_id', $v));
    }

    /** Totales por moneda (nunca se suman monedas distintas). */
    private function resumen($q): array
    {
        $res = [];
        foreach ((clone $q)->withoutEagerLoads()->vigentes()->reorder()->selectRaw('moneda, tipo, salida, COUNT(*) n, SUM(monto) t')->groupBy('moneda', 'tipo', 'salida')->get() as $f) {
            $x = &$res[$f->moneda];
            $x ??= ['entra' => 0, 'sale' => 0, 'n' => 0, 'tipos' => []];
            $x[$f->salida ? 'sale' : 'entra'] += (float) $f->t;
            $x['n'] += $f->n;
            $x['tipos'][$f->tipo] = ['n' => $f->n, 'total' => (float) $f->t];
            unset($x);
        }

        return $res ?: [Iglesia::perfil()->moneda => ['entra' => 0, 'sale' => 0, 'n' => 0, 'tipos' => []]];
    }

    public function index(Request $r)
    {
        [$desde, $hasta] = InicioController::rango($r);
        $q = $this->filtrada($r, $desde, $hasta);

        return view('iglesia.finanzas', ['resumen' => $this->resumen($q), 'movs' => (clone $q)->orderByDesc('fecha')->orderByDesc('id')->paginate(30)->withQueryString(), 'desde' => $desde, 'hasta' => $hasta,
            'directivas' => Directiva::where('activa', true)->orderBy('nombre')->get(), 'filtroMiembro' => $r->filled('miembro') ? Miembro::find($r->integer('miembro')) : null]);
    }

    public function store(Request $r)
    {
        $neg = Iglesia::negocioId();
        $d = $r->validate(['tipo' => ['required', Rule::in(array_keys(Movimiento::TIPOS))], 'monto' => 'required|numeric|gt:0|max:999999999', 'moneda' => ['required', Rule::in(array_unique(array_column(PosPaises::PAISES, 0)))], 'fecha' => 'required|date|before_or_equal:today|after:1990-01-01',
            'miembro_id' => ['nullable', 'integer', Rule::exists('igl_miembros', 'id')->where('cyber_id', $neg)], 'nombre' => 'nullable|string|max:150', 'metodo' => ['required', Rule::in(array_keys(Movimiento::METODOS))],
            'concepto' => 'nullable|string|max:255', 'referencia' => 'nullable|string|max:80', 'campo_id' => ['nullable', 'integer', Rule::exists('igl_campos', 'id')->where('cyber_id', $neg)], 'directiva_id' => ['nullable', 'integer', Rule::exists('igl_directivas', 'id')->where('cyber_id', $neg)]]);
        if ($d['tipo'] === 'gasto' && blank($d['concepto'] ?? null)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['concepto' => 'Escriba en qué se gastó.']);
        }
        $m = filled($d['miembro_id'] ?? null) ? Miembro::findOrFail($d['miembro_id']) : null;
        $d['campo_id'] = ($d['campo_id'] ?? null) ?: $m?->campo_id;
        $mov = \Illuminate\Support\Facades\DB::transaction(fn () => Movimiento::create($d + ['salida' => $d['tipo'] === 'gasto', 'user_id' => $r->user()->id, 'numero' => Perfil::siguiente($neg, 'recibo', $d['tipo'] === 'gasto' ? 'G' : 'R', 5)]));
        Actividad::registrar('iglesia_movimiento', $mov->numero);

        return back()->with('mensaje', Movimiento::TIPOS[$mov->tipo].' de '.Hoja::dinero($mov->monto, $mov->moneda).' registrado. Recibo '.$mov->numero.'.')->with('recibo', $mov->id);
    }

    public function anular(Request $r, Movimiento $movimiento)
    {
        abort_unless(Iglesia::esJefe() || (int) $movimiento->user_id === (int) $r->user()->id, 403, 'Solo quien lo registró o el encargado puede anularlo.');
        $d = $r->validate(['motivo' => 'required|string|max:255']);
        abort_if($movimiento->anulado_en, 422, 'Ya estaba anulado.');
        $movimiento->update(['anulado_en' => now(), 'motivo_anulacion' => $d['motivo']]);
        Actividad::registrar('iglesia_anular', $movimiento->numero.' · '.$d['motivo']);

        return back()->with('mensaje', 'Recibo '.$movimiento->numero.' anulado.');
    }

    public function recibo(Movimiento $movimiento)
    {
        $p = Iglesia::perfil();

        return Hoja::pdf(view('iglesia.pdf.recibo', ['m' => $movimiento->load(['miembro', 'campo']), 'p' => $p, 'logo' => $p->logoData()])->render(), 'recibo-'.$movimiento->numero.'.pdf');
    }

    public function exportar(Request $r)
    {
        [$desde, $hasta] = InicioController::rango($r);
        $q = $this->filtrada($r, $desde, $hasta);
        $movs = (clone $q)->orderBy('fecha')->orderBy('id')->get();
        $res = $this->resumen($q);
        $m = $r->filled('miembro') ? Miembro::find($r->integer('miembro')) : null;
        $titulo = $m ? 'Aportes de '.$m->nombreCompleto() : 'Diezmos, ofrendas y gastos';
        $periodo = 'Del '.$desde->format('d/m/Y').' al '.$hasta->format('d/m/Y');
        if ($r->query('formato') === 'excel') {
            $c = fn ($n, $a, $t = 'texto', $x = []) => ['nombre' => $n, 'ancho' => $a, 'tipo' => $t] + $x;
            $hojas = [];
            foreach (array_keys($res) as $mon) {
                $hojas[] = ['nombre' => 'Movimientos '.$mon, 'totales' => true, 'nota' => 'Los anulados van en cero.', 'columnas' => [$c('Recibo', 16), $c('Fecha', 12, 'fecha'), $c('Tipo', 14), $c('De / para', 32), $c('Concepto', 34), $c('Forma', 15), $c('Referencia', 16), $c('Campo', 22), $c('Ingreso', 14, 'decimal', ['total' => true]), $c('Gasto', 14, 'decimal', ['total' => true]), $c('Estado', 12)],
                    'filas' => $movs->where('moneda', $mon)->map(fn ($x) => [$x->numero, $x->fecha->toDateString(), Movimiento::TIPOS[$x->tipo], $x->quien(), $x->concepto, Movimiento::METODOS[$x->metodo] ?? '', $x->referencia, $x->campo?->nombre ?? 'Iglesia madre', $x->salida || $x->anulado_en ? null : (float) $x->monto, $x->salida && !$x->anulado_en ? (float) $x->monto : null, $x->anulado_en ? 'Anulado' : 'Vigente'])->values()->all()];
            }

            return Hoja::excel($titulo, $periodo, $hojas, 'finanzas.xlsx');
        }

        return Hoja::informe('iglesia.pdf.finanzas', ['titulo' => $titulo, 'periodo' => $periodo, 'resumen' => $res, 'movs' => $movs], 'finanzas.pdf', 'Informe económico');
    }
}
