<?php

namespace App\Http\Controllers\Iglesia;

use App\Http\Controllers\Controller;
use App\Models\Actividad;
use App\Models\Iglesia\Directiva;
use App\Models\Iglesia\Miembro;
use App\Models\Iglesia\Movimiento;
use App\Models\Iglesia\Perfil;
use App\Models\Iglesia\Recaudo;
use App\Services\Iglesia\Fondos;
use App\Services\Iglesia\Hoja;
use App\Support\Iglesia;
use App\Support\PosPaises;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Recaudos: meta, quién tiene cuota, cuánto ha dado cada uno y cuánto falta. */
class RecaudoController extends Controller
{
    public function index()
    {
        return view('iglesia.recaudos.index', ['recaudos' => Recaudo::with(['directiva', 'campo'])->withCount('obligados')->withSum('aportes as dado', 'monto')->orderByRaw('cerrado_en IS NOT NULL')->orderByDesc('id')->paginate(18)]);
    }

    public function create()
    {
        return view('iglesia.recaudos.form', ['x' => new Recaudo(['desde' => now(), 'moneda' => Iglesia::perfil()->moneda])] + $this->listas());
    }

    public function edit(Recaudo $recaudo)
    {
        abort_if($recaudo->cerrado_en, 403, 'Este recaudo ya se cerró.');

        return view('iglesia.recaudos.form', ['x' => $recaudo->load('obligados')] + $this->listas());
    }

    private function listas(): array
    {
        return ['directivas' => Directiva::with('integrantes:id')->where('activa', true)->orderBy('nombre')->get(), 'miembros' => Miembro::with('campo')->whereIn('estado', ['activo', 'catecumeno', 'pasivo'])->orderBy('primer_nombre')->orderBy('primer_apellido')->get()];
    }

    public function store(Request $r)
    {
        return $this->guardar($r, new Recaudo);
    }

    public function update(Request $r, Recaudo $recaudo)
    {
        abort_if($recaudo->cerrado_en, 403, 'Este recaudo ya se cerró.');

        return $this->guardar($r, $recaudo);
    }

    private function guardar(Request $r, Recaudo $x)
    {
        $neg = Iglesia::negocioId();
        $d = $r->validate(['nombre' => 'required|string|max:150', 'motivo' => 'nullable|string|max:500', 'meta' => 'required|numeric|gt:0|max:999999999', 'moneda' => [$x->exists ? 'nullable' : 'required', Rule::in(array_unique(array_column(PosPaises::PAISES, 0)))],
            'desde' => 'required|date', 'hasta' => 'nullable|date|after_or_equal:desde', 'campo_id' => ['nullable', 'integer', Rule::exists('igl_campos', 'id')->where('cyber_id', $neg)], 'directiva_id' => ['nullable', 'integer', Rule::exists('igl_directivas', 'id')->where('cyber_id', $neg)],
            'quien' => 'nullable|array|max:2000', 'quien.*' => 'integer', 'cuota' => 'nullable|array', 'cuota.*' => 'nullable|numeric|min:0|max:999999999']);
        $dir = Iglesia::directivaFija() ?? (($d['directiva_id'] ?? null) ?: null);
        $quien = Miembro::whereIn('id', $d['quien'] ?? [])->pluck('id');
        // Quien no tiene una cuota escrita recibe la parte pareja de la meta.
        $pareja = $quien->isEmpty() ? 0 : ceil((float) $d['meta'] / $quien->count() * 100) / 100;
        $cuotas = $quien->mapWithKeys(fn ($id) => [$id => ['cuota' => filled($d['cuota'][$id] ?? null) ? (float) $d['cuota'][$id] : $pareja]])->all();
        DB::transaction(function () use ($x, $d, $dir, $cuotas, $r) {
            $datos = collect($d)->only(['nombre', 'motivo', 'meta', 'desde', 'hasta'])->all();
            if (!$x->exists) { // la moneda y el dueño del dinero no cambian después
                $datos += ['moneda' => $d['moneda'], 'directiva_id' => $dir, 'campo_id' => $dir ? Directiva::findOrFail($dir)->campo_id : (($d['campo_id'] ?? null) ?: null), 'user_id' => $r->user()->id];
            }
            $x->fill($datos)->save();
            $x->obligados()->sync($cuotas);
        });
        Actividad::registrar('iglesia_recaudo', $x->nombre);

        return redirect()->route('iglesia.recaudos.show', $x)->with('mensaje', 'Recaudo guardado.');
    }

    /** Cada persona con su cuota, lo dado y lo que falta. */
    private function estado(Recaudo $x): array
    {
        $aportes = $x->aportes()->with('miembro')->orderByDesc('fecha')->orderByDesc('id')->get();
        $dado = $aportes->whereNotNull('miembro_id')->groupBy('miembro_id')->map(fn ($g) => (float) $g->sum('monto'));
        $filas = $x->obligados()->with('campo')->get()->map(fn ($m) => (object) ['m' => $m, 'cuota' => (float) $m->pivot->cuota, 'dado' => $dado[$m->id] ?? 0.0, 'falta' => max(0, round((float) $m->pivot->cuota - ($dado[$m->id] ?? 0), 2))]);

        return ['x' => $x, 'aportes' => $aportes, 'filas' => $filas->sortByDesc('falta')->values(), 'total' => (float) $aportes->sum('monto'), 'libres' => $aportes->reject(fn ($a) => $a->miembro_id && $filas->contains(fn ($f) => $f->m->id === $a->miembro_id)),
            'gastado' => (float) $x->movimientos()->vigentes()->where('tipo', 'gasto')->sum('monto')];
    }

    public function show(Request $r, Recaudo $recaudo)
    {
        $datos = $this->estado($recaudo->load(['directiva', 'campo']));

        return $r->query('formato') === 'pdf' ? Hoja::informe('iglesia.pdf.recaudo', $datos, 'recaudo.pdf', 'Recaudo') : view('iglesia.recaudos.show', $datos);
    }

    public function aportar(Request $r, Recaudo $recaudo)
    {
        abort_if($recaudo->cerrado_en, 422, 'Este recaudo ya se cerró.');
        $d = $r->validate(['miembro_id' => 'nullable|integer', 'nombre' => 'nullable|string|max:150', 'monto' => 'required|numeric|gt:0|max:999999999', 'fecha' => 'required|date|before_or_equal:today', 'metodo' => ['nullable', Rule::in(array_keys(Movimiento::METODOS))]]);
        $m = filled($d['miembro_id'] ?? null) ? Miembro::findOrFail($d['miembro_id']) : null;
        $mov = DB::transaction(fn () => Movimiento::create(['tipo' => 'recaudo', 'fondo' => 'recaudo', 'salida' => false, 'recaudo_id' => $recaudo->id, 'directiva_id' => $recaudo->directiva_id, 'campo_id' => $recaudo->campo_id, 'miembro_id' => $m?->id,
            'nombre' => $m?->nombreCompleto() ?? ($d['nombre'] ?? null), 'monto' => $d['monto'], 'moneda' => $recaudo->moneda, 'fecha' => $d['fecha'], 'metodo' => ($d['metodo'] ?? null) ?: 'efectivo', 'concepto' => $recaudo->nombre, 'user_id' => $r->user()->id, 'numero' => Perfil::siguiente(Iglesia::negocioId(), 'recibo', 'R', 5)]));
        Actividad::registrar('iglesia_movimiento', $mov->numero);

        return back()->with('mensaje', $mov->quien().' dio '.Hoja::dinero($mov->monto, $mov->moneda).'. Recibo '.$mov->numero.'.')->with('recibo', $mov->id);
    }

    /** Al cerrar, lo que sobró pasa al fondo de la iglesia o de su directiva, y queda anotado. */
    public function cerrar(Request $r, Recaudo $recaudo)
    {
        abort_if($recaudo->cerrado_en, 422, 'Ya estaba cerrado.');
        $sobra = DB::transaction(function () use ($recaudo, $r) {
            Perfil::where('cyber_id', Iglesia::negocioId())->lockForUpdate()->first();
            $s = Fondos::disponible($recaudo->moneda, 'recaudo', $recaudo->campo_id, null, $recaudo->id);
            if ($s > 0) {
                $base = ['tipo' => 'traslado', 'monto' => $s, 'moneda' => $recaudo->moneda, 'fecha' => now()->toDateString(), 'campo_id' => $recaudo->campo_id, 'directiva_id' => $recaudo->directiva_id, 'metodo' => 'efectivo', 'concepto' => 'Sobrante del recaudo «'.$recaudo->nombre.'»', 'user_id' => $r->user()->id];
                foreach ([['recaudo', true, $recaudo->id], [$recaudo->directiva_id ? 'directiva' : 'iglesia', false, null]] as [$f, $sale, $rec]) {
                    Movimiento::create($base + ['fondo' => $f, 'salida' => $sale, 'recaudo_id' => $rec, 'numero' => Perfil::siguiente(Iglesia::negocioId(), 'mov-T', 'T', 5)]);
                }
            }
            $recaudo->update(['cerrado_en' => now()]);

            return $s;
        });
        Actividad::registrar('iglesia_recaudo_cerrar', $recaudo->nombre);

        return back()->with('mensaje', 'Recaudo cerrado.'.($sobra > 0 ? ' Lo que sobró, '.Hoja::dinero($sobra, $recaudo->moneda).', pasó al fondo '.($recaudo->directiva_id ? 'de la directiva.' : 'de la iglesia.') : ''));
    }

    public function destroy(Recaudo $recaudo)
    {
        abort_unless(Iglesia::esJefe(), 403);
        if ($recaudo->movimientos()->exists()) {
            return back()->withErrors(['general' => 'Este recaudo ya tiene aportes. Ciérrelo para conservar su historia.']);
        }
        $recaudo->delete();

        return redirect()->route('iglesia.recaudos.index')->with('mensaje', 'Recaudo borrado.');
    }
}
