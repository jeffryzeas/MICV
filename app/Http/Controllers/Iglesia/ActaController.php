<?php

namespace App\Http\Controllers\Iglesia;

use App\Http\Controllers\Controller;
use App\Models\Actividad;
use App\Models\Iglesia\Acta;
use App\Models\Iglesia\Directiva;
use App\Models\Iglesia\Perfil;
use App\Services\Iglesia\Hoja;
use App\Support\Iglesia;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Actas: se escriben como borrador y al cerrarlas ya no cambian. */
class ActaController extends Controller
{
    public function index(Request $r)
    {
        $r->validate(['q' => 'nullable|string|max:100', 'campo' => 'nullable|integer', 'directiva' => 'nullable|integer']);
        $l = '%'.addcslashes((string) $r->query('q'), '%_\\').'%';

        return view('iglesia.actas.index', ['actas' => Acta::with(['campo', 'directiva'])->delCampo($r->query('campo'))->when($r->query('directiva'), fn ($q, $v) => $q->where('directiva_id', $v))
            ->when($r->query('q'), fn ($q) => $q->where(fn ($w) => $w->where('titulo', 'like', $l)->orWhere('numero', 'like', $l)))->orderByDesc('fecha')->orderByDesc('id')->paginate(25)->withQueryString(), 'directivas' => Directiva::orderBy('nombre')->get()]);
    }

    public function create(Request $r)
    {
        $dir = $r->filled('directiva') ? Directiva::with('integrantes')->find($r->integer('directiva')) : null;
        $deCargo = fn ($c) => $dir?->integrantes->first(fn ($m) => $m->pivot->cargo === $c)?->nombreCompleto();
        $a = new Acta(['fecha' => now(), 'clase' => 'ordinaria', 'directiva_id' => $dir?->id, 'campo_id' => $dir?->campo_id, 'titulo' => $dir ? 'Reunión de '.$dir->nombre : null, 'asistentes' => $dir?->integrantes->map->nombreCompleto()->all(),
            'preside' => $deCargo('Presidente') ?: Iglesia::perfil()->pastor_nombre, 'secretario' => $deCargo('Secretario') ?: Iglesia::perfil()->secretario_nombre]);

        return view('iglesia.actas.form', ['a' => $a, 'directivas' => Directiva::orderBy('nombre')->get()]);
    }

    public function edit(Acta $acta)
    {
        abort_if($acta->cerrada_en, 403, 'El acta ya está cerrada.');

        return view('iglesia.actas.form', ['a' => $acta, 'directivas' => Directiva::orderBy('nombre')->get()]);
    }

    public function store(Request $r)
    {
        return $this->guardar($r, new Acta);
    }

    public function update(Request $r, Acta $acta)
    {
        abort_if($acta->cerrada_en, 403, 'El acta ya está cerrada.');

        return $this->guardar($r, $acta);
    }

    private function guardar(Request $r, Acta $a)
    {
        $neg = Iglesia::negocioId();
        $d = $r->validate(['titulo' => 'required|string|max:200', 'clase' => ['required', Rule::in(array_keys(Acta::CLASES))], 'fecha' => 'required|date|after:1950-01-01', 'hora_inicio' => 'nullable|date_format:H:i', 'hora_fin' => 'nullable|date_format:H:i', 'lugar' => 'nullable|string|max:200', 'preside' => 'nullable|string|max:150', 'secretario' => 'nullable|string|max:150',
            'directiva_id' => ['nullable', 'integer', Rule::exists('igl_directivas', 'id')->where('cyber_id', $neg)], 'campo_id' => ['nullable', 'integer', Rule::exists('igl_campos', 'id')->where('cyber_id', $neg)],
            'asistentes' => 'nullable|string|max:10000', 'agenda' => 'nullable|string|max:5000', 'desarrollo' => 'nullable|string|max:60000', 'acuerdos' => 'nullable|array|max:60', 'acuerdos.*.t' => 'nullable|string|max:1000', 'acuerdos.*.r' => 'nullable|string|max:150', 'acuerdos.*.f' => 'nullable|date']);
        foreach (['asistentes', 'agenda'] as $c) { // uno por línea
            $d[$c] = array_values(array_filter(array_map('trim', preg_split('/\R/', (string) ($d[$c] ?? '')))));
        }
        $d['acuerdos'] = array_values(array_filter($d['acuerdos'] ?? [], fn ($x) => filled($x['t'] ?? null)));
        $dir = filled($d['directiva_id'] ?? null) ? Directiva::findOrFail($d['directiva_id']) : null;
        $d['campo_id'] = $dir ? $dir->campo_id : ($d['campo_id'] ?? null);
        DB::transaction(function () use ($a, $d, $neg, $r) {
            if (!$a->exists) {
                $d += ['numero' => Perfil::siguiente($neg, 'acta', 'A'), 'user_id' => $r->user()->id];
            }
            $a->fill($d);
            if ($r->boolean('cerrar')) {
                $a->cerrada_en = now();
            }
            $a->save();
        });
        Actividad::registrar('iglesia_acta', $a->numero);

        return redirect()->route('iglesia.actas.index')->with('mensaje', 'Acta '.$a->numero.($a->cerrada_en ? ' cerrada. Ya no se puede cambiar.' : ' guardada como borrador.'));
    }

    public function destroy(Acta $acta)
    {
        abort_unless(!$acta->cerrada_en || Iglesia::esJefe(), 403, 'Un acta cerrada solo la borra el encargado.');
        $acta->delete();
        Actividad::registrar('iglesia_acta_borrar', $acta->numero);

        return back()->with('mensaje', 'Acta borrada.');
    }

    public function pdf(Acta $acta)
    {
        return Hoja::informe('iglesia.pdf.acta', ['a' => $acta->load(['directiva', 'campo'])], $acta->numero.'.pdf', 'Acta '.$acta->numero);
    }
}
