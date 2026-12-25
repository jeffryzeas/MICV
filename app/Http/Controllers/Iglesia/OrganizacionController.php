<?php

namespace App\Http\Controllers\Iglesia;

use App\Http\Controllers\Controller;
use App\Models\Actividad;
use App\Models\Iglesia\Campo;
use App\Models\Iglesia\Cargo;
use App\Models\Iglesia\Directiva;
use App\Models\Iglesia\Miembro;
use App\Models\User;
use App\Support\Iglesia;
use App\Support\Permisos;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/** Cargos (pastor, diáconos…), directivas y campos con su obrero y sus usuarios. */
class OrganizacionController extends Controller
{
    private function deLaIglesia(string $tabla)
    {
        return Rule::exists($tabla, 'id')->where('cyber_id', Iglesia::negocioId());
    }

    public function directivas(Request $r)
    {
        $r->validate(['campo' => 'nullable|integer']);
        $c = $r->query('campo');

        return view('iglesia.directivas', [
            'directivas' => Directiva::with(['integrantes', 'campo'])->delCampo($c)->orderByDesc('activa')->orderBy('nombre')->get(),
            'cargos' => Cargo::with(['miembro', 'campo'])->whereHas('miembro')->delCampo($c)->vigentes()->get()->sortBy(fn ($x) => array_search($x->cargo, Iglesia::CARGOS) === false ? 99 : array_search($x->cargo, Iglesia::CARGOS)),
        ]);
    }

    public function guardarDirectiva(Request $r, ?Directiva $directiva = null)
    {
        $d = $r->validate(['nombre' => 'required|string|max:150', 'tipo' => ['required', Rule::in(array_keys(Iglesia::DIRECTIVAS))], 'campo_id' => ['nullable', 'integer', $this->deLaIglesia('igl_campos')],
            'desde' => 'nullable|date', 'hasta' => 'nullable|date|after_or_equal:desde', 'notas' => 'nullable|string|max:1000']);
        $directiva?->exists ? $directiva->update($d + ['activa' => $r->boolean('activa')]) : Directiva::create($d + ['activa' => true]);

        return back()->with('mensaje', $directiva?->exists ? 'Directiva actualizada.' : 'Directiva creada. Ahora agregue a sus miembros.');
    }

    public function borrarDirectiva(Directiva $directiva)
    {
        abort_unless(Iglesia::esJefe(), 403);
        $directiva->delete();

        return back()->with('mensaje', 'Directiva borrada.');
    }

    public function agregarIntegrante(Request $r, Directiva $directiva)
    {
        $d = $r->validate(['miembro_id' => 'required|integer', 'cargo' => 'required|string|max:80'], [], ['miembro_id' => 'miembro']);
        $m = Miembro::findOrFail($d['miembro_id']);
        $orden = array_search($d['cargo'], Iglesia::CARGOS_DIRECTIVA);
        DB::transaction(function () use ($directiva, $m, $d, $orden) {
            $directiva->integrantes()->syncWithoutDetaching([$m->id => ['cyber_id' => $directiva->cyber_id, 'cargo' => $d['cargo'], 'orden' => $orden === false ? 50 : $orden]]);
            $m->anotar('cargo', now()->toDateString(), $d['cargo'].' de '.$directiva->nombre.'.');
        });

        return back()->with('mensaje', $m->nombreCompleto().' es '.mb_strtolower($d['cargo']).' de '.$directiva->nombre.'.');
    }

    public function quitarIntegrante(Directiva $directiva, Miembro $miembro)
    {
        if ($directiva->integrantes()->detach($miembro->id)) {
            $miembro->anotar('cargo', now()->toDateString(), 'Dejó la directiva '.$directiva->nombre.'.');
        }

        return back()->with('mensaje', 'Se quitó de la directiva.');
    }

    public function darCargo(Request $r)
    {
        $d = $r->validate(['miembro_id' => 'required|integer', 'cargo' => 'required|string|max:80', 'campo_id' => ['nullable', 'integer', $this->deLaIglesia('igl_campos')], 'desde' => 'nullable|date|before_or_equal:today'], [], ['miembro_id' => 'miembro']);
        $m = Miembro::findOrFail($d['miembro_id']);
        DB::transaction(function () use ($d, $m) {
            $c = Cargo::create($d);
            $m->anotar('cargo', $d['desde'] ?? now()->toDateString(), 'Nombrado: '.$d['cargo'].($c->campo ? ' en '.$c->campo->nombre : '').'.');
            // El pastor de la iglesia madre es quien firma los documentos si todavía no hay firma escrita.
            $p = Iglesia::perfil();
            if (in_array($d['cargo'], ['Pastor', 'Pastora'], true) && !$c->campo_id && !$p->pastor_nombre) {
                $p->update(['pastor_nombre' => $m->nombreCompleto()]);
            }
        });

        return back()->with('mensaje', $m->nombreCompleto().' quedó como '.mb_strtolower($d['cargo']).'.');
    }

    public function terminarCargo(Cargo $cargo)
    {
        $cargo->update(['hasta' => now()->subDay()->toDateString()]);
        $cargo->miembro?->anotar('cargo', now()->toDateString(), 'Terminó su cargo: '.$cargo->cargo.'.');

        return back()->with('mensaje', 'Cargo terminado. Queda en el historial del miembro.');
    }

    // ── Campos ──

    public function campos()
    {
        return view('iglesia.campos.index', ['campos' => Campo::with(['obrero', 'usuarios'])->withCount(['directivas', 'miembros as activos' => fn ($q) => $q->where('estado', 'activo'), 'miembros as total' => fn ($q) => $q->whereNotIn('estado', ['fallecido', 'trasladado'])])->orderByDesc('activo')->orderBy('nombre')->get()]);
    }

    public function guardarCampo(Request $r, ?Campo $campo = null)
    {
        $d = $r->validate(['nombre' => 'required|string|max:150', 'direccion' => 'nullable|string|max:255', 'municipio' => 'nullable|string|max:100', 'departamento' => 'nullable|string|max:100', 'telefono' => 'nullable|string|max:40',
            'horarios' => 'nullable|string|max:255', 'obrero_id' => ['nullable', 'integer', $this->deLaIglesia('igl_miembros')], 'fundado_en' => 'nullable|date|before_or_equal:today', 'notas' => 'nullable|string|max:1000']);
        $antes = $campo?->obrero_id;
        $campo = DB::transaction(function () use ($campo, $d, $r, $antes) {
            $campo?->exists ? $campo->update($d + ['activo' => $r->boolean('activo')]) : $campo = Campo::create($d + ['activo' => true]);
            if ($campo->obrero_id && (int) $campo->obrero_id !== (int) $antes) {
                $m = Miembro::findOrFail($campo->obrero_id);
                Cargo::where('campo_id', $campo->id)->whereIn('cargo', ['Obrero', 'Obrera'])->whereNull('hasta')->update(['hasta' => now()->subDay()->toDateString()]);
                Cargo::create(['miembro_id' => $m->id, 'campo_id' => $campo->id, 'cargo' => $m->g('Obrero', 'Obrera'), 'desde' => now()->toDateString()]);
                $m->anotar('cargo', now()->toDateString(), $m->g('Obrero asignado', 'Obrera asignada').' al campo '.$campo->nombre.'.');
            }

            return $campo;
        });
        Actividad::registrar('iglesia_campo', $campo->nombre);

        return redirect()->route('iglesia.campos.show', $campo)->with('mensaje', 'Campo guardado.');
    }

    public function campo(Campo $campo)
    {
        return view('iglesia.campos.show', ['c' => $campo->load(['obrero', 'usuarios', 'directivas.integrantes']), 'cuenta' => $campo->miembros()->selectRaw('estado, COUNT(*) n')->groupBy('estado')->pluck('n', 'estado'),
            'disponibles' => User::where('cyber_id', Iglesia::negocioId())->where('rol', 'cyber')->whereNotNull('encargado_id')->whereNull('iglesia_campo_id')->where('activo', true)->orderBy('name')->get()]);
    }

    public function borrarCampo(Campo $campo)
    {
        abort_unless(Iglesia::esJefe(), 403);
        foreach (['miembros', 'movimientos', 'ceremonias', 'ninos', 'directivas', 'actas', 'documentos', 'clases', 'cargos', 'afiches'] as $t) {
            if (DB::table('igl_'.$t)->where('campo_id', $campo->id)->exists()) {
                return back()->withErrors(['general' => 'Este campo ya tiene registros. Desactívelo para conservar su historia.']);
            }
        }
        if ($campo->usuarios()->exists()) {
            return back()->withErrors(['general' => 'Quite primero los usuarios del campo.']);
        }
        $campo->delete();

        return redirect()->route('iglesia.campos.index')->with('mensaje', 'Campo borrado.');
    }

    /** Crea el usuario del campo (o asigna uno que ya existe). Queda limitado a los datos de ese campo. */
    public function usuarioCampo(Request $r, Campo $campo)
    {
        abort_unless(Iglesia::esJefe() && $r->user()->tienePermiso('personal'), 403, 'Solo el encargado de la iglesia crea usuarios.');
        $cy = Iglesia::negocio();
        if ($r->filled('user_id')) {
            $u = User::where('cyber_id', $cy->id)->where('rol', 'cyber')->whereNotNull('encargado_id')->findOrFail($r->integer('user_id'));
            $u->update(['iglesia_campo_id' => $campo->id]);

            return back()->with('mensaje', "{$u->name} ahora administra el campo {$campo->nombre}.");
        }
        $r->merge(['usuario' => mb_strtoupper(trim((string) $r->input('usuario'))), 'email' => mb_strtolower(trim((string) $r->input('email')))]);
        $d = $r->validate(['name' => 'required|string|max:150', 'usuario' => ['required', 'string', 'min:3', 'max:40', 'regex:/^[A-Z0-9._-]+$/', Rule::unique('users', 'usuario')], 'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')],
            'password' => ['required', 'confirmed', Password::min(8)], 'perfil' => ['required', Rule::in(['obrero', 'secretario', 'tesorero', 'maestro'])]], [], ['name' => 'nombre']);
        $encargado = $r->user()->esAdmin() ? User::where('cyber_id', $cy->id)->where('rol', 'cyber')->whereNull('encargado_id')->where('activo', true)->orderBy('id')->first() : $r->user();
        abort_unless($encargado, 422, 'La iglesia necesita primero un usuario encargado (Usuarios → Crear usuario).');
        $permisos = array_values(array_filter(Permisos::completar(Permisos::perfil($d['perfil'])), fn ($p) => $cy->moduloHabilitado(\App\Support\Negocios::moduloPermiso($p) ?? $p) && $r->user()->tienePermiso($p)));
        $u = User::create(['name' => $d['name'], 'usuario' => $d['usuario'], 'email' => $d['email'], 'password' => $d['password'], 'rol' => 'cyber', 'cyber_id' => $cy->id, 'encargado_id' => $encargado->id, 'activo' => true, 'permisos' => $permisos, 'iglesia_campo_id' => $campo->id]);
        Actividad::registrar('cajero_crear', $u->usuario.' · campo '.$campo->nombre);

        return back()->with('mensaje', "Usuario {$u->usuario} creado. Solo verá los datos del campo {$campo->nombre}.");
    }

    public function quitarUsuario(Request $r, Campo $campo, User $usuario)
    {
        abort_unless(Iglesia::esJefe() && (int) $usuario->iglesia_campo_id === $campo->id, 403);
        // No se deja abierto: sin campo vería toda la iglesia, por eso se desactiva hasta que lo reasignen.
        $usuario->update(['iglesia_campo_id' => null, 'activo' => false]);

        return back()->with('mensaje', "{$usuario->name} ya no administra este campo. Su cuenta quedó desactivada; puede reactivarla en Mi equipo.");
    }
}
