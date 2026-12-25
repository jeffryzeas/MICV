<?php

namespace App\Http\Controllers\Iglesia;

use App\Http\Controllers\Controller;
use App\Models\Actividad;
use App\Models\Iglesia\Asistencia;
use App\Models\Iglesia\Campo;
use App\Models\Iglesia\Culto;
use App\Models\Iglesia\CultoPersona;
use App\Services\Iglesia\Domingo;
use App\Services\Iglesia\Hoja;
use App\Support\Iglesia;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** El director de la escuela dominical pasa lista: la congregación por nombre; visitas y amigos, solo cuántos fueron. */
class AsistenciaController extends Controller
{
    public function index(Request $r)
    {
        $r->validate(['campo' => 'nullable|integer']);
        $campo = $r->query('campo');
        $ultimos = Domingo::cultos($campo)->where('tipo', 'dominical')->limit(12)->get()->reverse()->values();

        return view('iglesia.asistencia.index', ['cultos' => Domingo::cultos($campo)->paginate(20)->withQueryString(), 'ultimos' => $ultimos, 'ausentes' => Domingo::ausentes($campo)]);
    }

    private function campo(Request $r): ?int
    {
        $r->validate(['campo' => 'nullable|integer', 'campo_id' => 'nullable|integer']);
        $c = Iglesia::campoFijo() ?? ((int) ($r->input('campo_id') ?: $r->query('campo')) ?: null);

        return $c ? Campo::findOrFail($c)->id : null;
    }

    private function culto(?int $campo, string $fecha, string $tipo): ?Culto
    {
        return Culto::delCampo((string) (int) $campo)->whereDate('fecha', $fecha)->where('tipo', $tipo)->first();
    }

    public function create(Request $r)
    {
        $r->validate(['fecha' => 'nullable|date|before_or_equal:today', 'tipo' => ['nullable', Rule::in(array_keys(Culto::TIPOS))]]);
        $hoy = \App\Services\Cumpleanos::ahora();
        $fecha = $r->query('fecha', ($hoy->isSunday() ? $hoy : $hoy->copy()->previous('Sunday'))->toDateString());
        $campo = $this->campo($r);
        $tipo = $r->query('tipo', 'dominical');
        $c = $this->culto($campo, $fecha, $tipo);
        [$miembros, $ninos] = Domingo::lista($campo);
        $si = $c ? $c->personas()->where('presente', true)->get() : collect();
        // Si el maestro ya pasó lista en su clase ese día, esos niños salen marcados.
        $deClase = $c ? collect() : Asistencia::whereDate('fecha', $fecha)->where('presente', true)->whereIn('nino_id', $ninos->pluck('id'))->pluck('nino_id');

        return view('iglesia.asistencia.form', ['c' => $c ?? new Culto(['fecha' => $fecha, 'tipo' => $tipo]), 'fecha' => $fecha, 'tipo' => $tipo, 'campo' => $campo, 'miembros' => $miembros, 'ninos' => $ninos,
            'siM' => $si->pluck('miembro_id')->filter()->flip(), 'siN' => $si->pluck('nino_id')->filter()->merge($deClase)->flip()]);
    }

    public function store(Request $r)
    {
        $d = $r->validate(['fecha' => 'required|date|before_or_equal:today|after:2000-01-01', 'tipo' => ['required', Rule::in(array_keys(Culto::TIPOS))], 'visitas' => 'nullable|integer|min:0|max:9999', 'amigos' => 'nullable|integer|min:0|max:9999', 'tema' => 'nullable|string|max:200', 'director' => 'nullable|string|max:150', 'nota' => 'nullable|string|max:500',
            'm' => 'nullable|array|max:3000', 'm.*' => 'integer', 'n' => 'nullable|array|max:3000', 'n.*' => 'integer']);
        $campo = $this->campo($r);
        [$miembros, $ninos] = Domingo::lista($campo);
        $c = DB::transaction(function () use ($d, $campo, $miembros, $ninos, $r) {
            // El candado evita dos listas del mismo domingo si se guarda desde dos teléfonos.
            \App\Models\Iglesia\Perfil::where('cyber_id', Iglesia::negocioId())->lockForUpdate()->first();
            $c = $this->culto($campo, $d['fecha'], $d['tipo']) ?? new Culto(['fecha' => $d['fecha'], 'tipo' => $d['tipo'], 'campo_id' => $campo]);
            $c->fill(collect($d)->only(['tema', 'director', 'nota'])->all() + ['visitas' => (int) ($d['visitas'] ?? 0), 'amigos' => (int) ($d['amigos'] ?? 0), 'user_id' => $r->user()->id])->save();
            $c->personas()->where(fn ($q) => $q->whereIn('miembro_id', $miembros->pluck('id'))->orWhereIn('nino_id', $ninos->pluck('id')))->delete();
            $filas = $miembros->map(fn ($m) => ['culto_id' => $c->id, 'miembro_id' => $m->id, 'nino_id' => null, 'presente' => in_array($m->id, array_map('intval', $d['m'] ?? []), true)])
                ->concat($ninos->map(fn ($n) => ['culto_id' => $c->id, 'miembro_id' => null, 'nino_id' => $n->id, 'presente' => in_array($n->id, array_map('intval', $d['n'] ?? []), true)]));
            $filas->chunk(300)->each(fn ($x) => CultoPersona::insert($x->values()->all()));

            return $c;
        });
        Actividad::registrar('iglesia_asistencia', $c->fecha->toDateString());

        return redirect()->route('iglesia.asistencia.show', $c)->with('mensaje', 'Asistencia guardada.');
    }

    public function show(Request $r, int $asistencia)
    {
        $c = Domingo::cultos()->with(['personas.miembro', 'personas.nino'])->findOrFail($asistencia);
        $datos = ['c' => $c, 'total' => Domingo::total($c), 'si' => $c->personas->where('presente', true), 'no' => $c->personas->where('presente', false)];

        return $r->query('formato') === 'pdf' ? Hoja::informe('iglesia.pdf.asistencia', $datos, 'asistencia-'.$c->fecha->toDateString().'.pdf', 'Asistencia') : view('iglesia.asistencia.show', $datos);
    }

    public function destroy(Culto $asistencia)
    {
        abort_unless(Iglesia::esJefe(), 403);
        $asistencia->delete();

        return redirect()->route('iglesia.asistencia.index')->with('mensaje', 'Lista borrada.');
    }
}
