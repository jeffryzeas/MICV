<?php

namespace App\Http\Controllers\Iglesia;

use App\Http\Controllers\Controller;
use App\Models\Actividad;
use App\Models\Iglesia\Ceremonia;
use App\Models\Iglesia\Miembro;
use App\Models\Iglesia\Nino;
use App\Models\Iglesia\Perfil;
use App\Services\Iglesia\Miembros;
use App\Support\Iglesia;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Libro de bautismos, presentaciones de niños y matrimonios. */
class CeremoniaController extends Controller
{
    public function index(Request $r)
    {
        $r->validate(['tipo' => ['nullable', Rule::in(array_keys(Ceremonia::TIPOS))], 'campo' => 'nullable|integer', 'anio' => 'nullable|integer|between:1900,2100', 'q' => 'nullable|string|max:100']);
        $l = '%'.addcslashes((string) $r->query('q'), '%_\\').'%';

        return view('iglesia.ceremonias.index', ['lista' => Ceremonia::with(['campo', 'documentos'])->delCampo($r->query('campo'))->when($r->query('tipo'), fn ($q, $v) => $q->where('tipo', $v))
            ->when($r->query('anio'), fn ($q, $v) => $q->whereYear('fecha', $v))
            ->when($r->query('q'), fn ($q) => $q->where(fn ($w) => $w->where('nombre', 'like', $l)->orWhere('nombre2', 'like', $l)->orWhere('numero', 'like', $l)))->orderByDesc('fecha')->orderByDesc('id')->paginate(25)->withQueryString(),
            'anios' => Ceremonia::pluck('fecha')->map(fn ($f) => $f->year)->unique()->sortDesc()->values(),
            'cuenta' => Ceremonia::delCampo($r->query('campo'))->selectRaw('tipo, COUNT(*) n')->groupBy('tipo')->pluck('n', 'tipo')]);
    }

    public function create(Request $r)
    {
        abort_unless(isset(Ceremonia::TIPOS[$r->query('tipo')]), 404);
        $c = new Ceremonia(['tipo' => $r->query('tipo'), 'fecha' => now(), 'lugar' => $r->query('tipo') === 'bautismo' ? null : 'Templo de '.Iglesia::perfil()->nombreIglesia(), 'ministro' => Iglesia::perfil()->pastor_nombre]);
        if ($r->filled('miembro') && ($m = Miembro::find($r->integer('miembro')))) {
            $c->fill(['miembro_id' => $m->id, 'nombre' => $m->nombreCompleto(), 'documento' => $m->documentoFormateado(), 'nacimiento' => $m->fecha_nacimiento, 'campo_id' => $m->campo_id]);
            if ($c->tipo === 'matrimonio' && $m->sexo === 'F') { // quien llega es la esposa
                $c->fill(['miembro2_id' => $m->id, 'nombre2' => $c->nombre, 'documento2' => $c->documento, 'miembro_id' => $m->conyuge_id, 'nombre' => $m->conyuge, 'documento' => $m->conyugeMiembro?->documentoFormateado()]);
            } elseif ($c->tipo === 'matrimonio') {
                $c->fill(['miembro2_id' => $m->conyuge_id, 'nombre2' => $m->conyuge, 'documento2' => $m->conyugeMiembro?->documentoFormateado()]);
            }
        }
        if ($r->filled('nino') && ($n = Nino::find($r->integer('nino')))) {
            $c->fill(['nino_id' => $n->id, 'nombre' => $n->nombreCompleto(), 'documento' => $n->codigo_nacimiento, 'nacimiento' => $n->fecha_nacimiento, 'padre' => $n->padre, 'madre' => $n->madre, 'campo_id' => $n->campo_id]);
        }

        return view('iglesia.ceremonias.form', compact('c'));
    }

    public function show(Ceremonia $ceremonia)
    {
        return view('iglesia.ceremonias.show', ['c' => $ceremonia->load(['miembro', 'miembro2', 'nino', 'campo', 'documentos'])]);
    }

    /** Bautismo de varias personas el mismo día: se marcan y cada una queda con su registro. */
    public function grupo()
    {
        return view('iglesia.ceremonias.grupo', ['personas' => Miembro::with('campo')->whereNull('bautizado_en')->whereIn('estado', ['catecumeno', 'amigo', 'pasivo', 'activo'])->orderByRaw("CASE WHEN estado = 'catecumeno' THEN 0 ELSE 1 END")->orderBy('primer_nombre')->get(), 'p' => Iglesia::perfil()]);
    }

    public function guardarGrupo(Request $r)
    {
        $d = $r->validate(['quien' => 'required|array|min:1|max:200', 'quien.*' => 'integer', 'fecha' => 'required|date|after:1900-01-01', 'lugar' => 'nullable|string|max:200', 'ministro' => 'nullable|string|max:150', 'libro' => 'nullable|string|max:20'], ['quien.required' => 'Marque al menos a una persona.']);
        $ms = Miembro::whereIn('id', $d['quien'])->whereNull('bautizado_en')->orderBy('primer_nombre')->get();
        DB::transaction(fn () => $ms->each(fn ($m) => $this->registrar(new Ceremonia, ['nombre' => $m->nombreCompleto(), 'miembro_id' => $m->id, 'documento' => $m->documentoFormateado() ?: null, 'nacimiento' => $m->fecha_nacimiento, 'campo_id' => $m->campo_id]
            + collect($d)->only(['fecha', 'lugar', 'ministro', 'libro'])->all() + ['tipo' => 'bautismo'], 'bautismo', $m, null, null)));
        Actividad::registrar('iglesia_ceremonia', $ms->count().' bautismos');

        return redirect()->route('iglesia.ceremonias.index', ['tipo' => 'bautismo'])->with('mensaje', $ms->count() === 1 ? 'Se registró 1 bautismo.' : 'Se registraron '.$ms->count().' bautismos. Cada uno ya puede tener su certificado.');
    }

    public function edit(Ceremonia $ceremonia)
    {
        return view('iglesia.ceremonias.form', ['c' => $ceremonia]);
    }

    public function store(Request $r)
    {
        return $this->guardar($r, new Ceremonia);
    }

    public function update(Request $r, Ceremonia $ceremonia)
    {
        return $this->guardar($r, $ceremonia);
    }

    private function guardar(Request $r, Ceremonia $c)
    {
        $neg = Iglesia::negocioId();
        $nuevo = !$c->exists;
        $m = ['nullable', 'integer', Rule::exists('igl_miembros', 'id')->where('cyber_id', $neg)];
        $d = $r->validate(['tipo' => [$nuevo ? 'required' : 'prohibited', Rule::in(array_keys(Ceremonia::TIPOS))], 'fecha' => 'required|date|after:1900-01-01', 'lugar' => 'nullable|string|max:200', 'ministro' => 'nullable|string|max:150',
            'miembro_id' => $m, 'miembro2_id' => $m, 'nino_id' => ['nullable', 'integer', Rule::exists('igl_ninos', 'id')->where('cyber_id', $neg)], 'nombre' => 'nullable|string|max:150', 'nombre2' => 'nullable|string|max:150', 'documento' => 'nullable|string|max:60', 'documento2' => 'nullable|string|max:60',
            'nacimiento' => 'nullable|date|before_or_equal:today', 'padre' => 'nullable|string|max:150', 'madre' => 'nullable|string|max:150', 'testigos' => 'nullable|array|max:10', 'testigos.*' => 'nullable|string|max:150', 'libro' => 'nullable|string|max:20', 'folio' => 'nullable|string|max:20',
            'acta_civil' => 'nullable|string|max:120', 'notas' => 'nullable|string|max:1000', 'campo_id' => ['nullable', 'integer', Rule::exists('igl_campos', 'id')->where('cyber_id', $neg)]]);
        $tipo = $d['tipo'] ?? $c->tipo;
        $uno = filled($d['miembro_id'] ?? null) ? Miembro::findOrFail($d['miembro_id']) : null;
        $dos = filled($d['miembro2_id'] ?? null) ? Miembro::findOrFail($d['miembro2_id']) : null;
        $nino = filled($d['nino_id'] ?? null) ? Nino::findOrFail($d['nino_id']) : null;
        $d['nombre'] = $uno?->nombreCompleto() ?? $nino?->nombreCompleto() ?? ($d['nombre'] ?? null);
        $d['nombre2'] = $dos?->nombreCompleto() ?? ($d['nombre2'] ?? null);
        $d['documento'] = ($d['documento'] ?? null) ?: ($uno?->documentoFormateado() ?: $nino?->codigo_nacimiento);
        $d['documento2'] = ($d['documento2'] ?? null) ?: $dos?->documentoFormateado();
        $d['nacimiento'] = ($d['nacimiento'] ?? null) ?: ($uno?->fecha_nacimiento ?? $nino?->fecha_nacimiento);
        $d['testigos'] = array_values(array_filter($d['testigos'] ?? []));
        $d['campo_id'] = ($d['campo_id'] ?? null) ?: ($uno?->campo_id ?? $nino?->campo_id);
        $e = [];
        blank($d['nombre']) && $e['nombre'] = $tipo === 'matrimonio' ? 'Elija o escriba el nombre del esposo.' : 'Elija o escriba el nombre.';
        if ($tipo === 'matrimonio') {
            blank($d['nombre2']) && $e['nombre2'] = 'Elija o escriba el nombre de la esposa.';
            if ($uno && $dos && $uno->is($dos)) {
                $e['nombre2'] = 'Es la misma persona en los dos lados.';
            }
            foreach ([$uno, $dos] as $x) {
                if ($x?->fecha_nacimiento && $d['fecha'] >= '2017-01-01' && $x->fecha_nacimiento->diffInYears(\Illuminate\Support\Carbon::parse($d['fecha'])) < 18) {
                    $e['fecha'] = $x->nombreCompleto().' tiene menos de 18 años en esa fecha. Revise la fecha de la boda y la de nacimiento.';
                }
            }
        }
        if ($e) {
            throw ValidationException::withMessages($e);
        }
        $this->registrar($c, $d, $tipo, $uno, $dos, $nino);
        Actividad::registrar('iglesia_ceremonia', $c->numero);

        return redirect()->route('iglesia.ceremonias.show', $c)->with('mensaje', Ceremonia::TIPOS[$tipo][0].' guardado con el registro '.$c->numero.'.');
    }

    private function registrar(Ceremonia $c, array $d, string $tipo, ?Miembro $uno, ?Miembro $dos, ?Nino $nino): void
    {
        $nuevo = !$c->exists;
        $neg = Iglesia::negocioId();
        DB::transaction(function () use ($c, $d, $tipo, $nuevo, $uno, $dos, $nino, $neg) {
            if ($nuevo) {
                $d['numero'] = Perfil::siguiente($neg, 'cer-'.$tipo, ['bautismo' => 'B', 'presentacion' => 'P', 'matrimonio' => 'M'][$tipo]);
            }
            $c->fill($d)->save();
            // Lo que ya pasó se refleja en la ficha; una fecha futura solo queda programada.
            if ($c->fecha->isFuture()) {
                return;
            }
            $f = $c->fecha->toDateString();
            if ($tipo === 'bautismo' && $uno && $uno->bautizado_en?->toDateString() !== $f) {
                $uno->update(['bautizado_en' => $f, 'bautismo_lugar' => $c->lugar]);
                $uno->anotar('bautismo', $f, 'Registro '.$c->numero.($c->lugar ? ' · '.$c->lugar : ''));
            }
            if ($tipo === 'presentacion' && $nino) {
                $nino->update(['presentado_en' => $f]);
            }
            if ($tipo === 'matrimonio' && $nuevo) {
                foreach ([[$uno, $dos, $c->nombre2], [$dos, $uno, $c->nombre]] as [$a, $b, $nom]) {
                    if ($a) {
                        $a->update(['estado_civil' => $a->g('Casado', 'Casada'), 'conyuge' => $nom, 'conyuge_id' => $b?->id]);
                        $a->anotar('matrimonio', $f, 'Con '.$nom.'. Registro '.$c->numero);
                    }
                }
                $uno && $dos && app(Miembros::class)->pareja($uno->refresh());
            }
        });
    }

    public function destroy(Ceremonia $ceremonia)
    {
        abort_unless(Iglesia::esJefe(), 403);
        if ($ceremonia->documentos()->whereNull('anulado_en')->exists()) {
            return back()->withErrors(['general' => 'Tiene un certificado vigente. Anule primero el certificado.']);
        }
        $ceremonia->delete();
        Actividad::registrar('iglesia_ceremonia_borrar', $ceremonia->numero);

        return redirect()->route('iglesia.ceremonias.index', ['tipo' => $ceremonia->tipo])->with('mensaje', 'Registro borrado.');
    }
}
