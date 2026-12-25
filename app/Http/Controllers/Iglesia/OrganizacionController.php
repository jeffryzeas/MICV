<?php

namespace App\Http\Controllers\Iglesia;

use App\Http\Controllers\Controller;
use App\Models\Actividad;
use App\Models\Iglesia\Campo;
use App\Models\Iglesia\Cargo;
use App\Models\Iglesia\Directiva;
use App\Models\Iglesia\Miembro;
use App\Models\Iglesia\Movimiento;
use App\Models\User;
use App\Services\Iglesia\Miembros;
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
        if ($d = Iglesia::directivaFija()) {
            return redirect()->route('iglesia.directivas.show', $d);
        }
        $r->validate(['campo' => 'nullable|integer']);
        $c = $r->query('campo');

        return view('iglesia.directivas.index', [
            'directivas' => Directiva::with(['integrantes', 'campo', 'usuarios'])->delCampo($c)->orderByDesc('activa')->orderBy('nombre')->get(),
            'cargos' => Cargo::with(['miembro', 'campo'])->whereHas('miembro')->delCampo($c)->vigentes()->get()->sortBy(fn ($x) => array_search($x->cargo, Iglesia::CARGOS) === false ? 99 : array_search($x->cargo, Iglesia::CARGOS)),
        ]);
    }

    public function directiva(Directiva $directiva)
    {
        $fin = Iglesia::puede('igl_finanzas');
        $q = fn () => Movimiento::vigentes()->where('directiva_id', $directiva->id);

        return view('iglesia.directivas.show', ['d' => $directiva->load(['integrantes', 'campo', 'usuarios']), 'movs' => $fin ? $q()->with(['miembro', 'recaudo'])->orderByDesc('fecha')->orderByDesc('id')->limit(8)->get() : null,
            'saldos' => $fin ? $q()->where('fondo', 'directiva')->selectRaw('moneda, SUM(CASE WHEN salida = 1 THEN -monto ELSE monto END) t')->groupBy('moneda')->toBase()->pluck('t', 'moneda') : null,
            'actas' => Iglesia::puede('igl_actas') ? \App\Models\Iglesia\Acta::where('directiva_id', $directiva->id)->orderByDesc('fecha')->limit(5)->get() : null,
            'recaudos' => Iglesia::puede('igl_recaudos') ? \App\Models\Iglesia\Recaudo::where('directiva_id', $directiva->id)->withSum('aportes as dado', 'monto')->orderByDesc('id')->limit(4)->get() : collect()]);
    }

    public function formDirectiva(?Directiva $directiva = null)
    {
        abort_if(Iglesia::directivaFija(), 403);

        return view('iglesia.directivas.form', ['d' => $directiva?->exists ? $directiva : new Directiva(['desde' => now(), 'activa' => true])]);
    }

    public function guardarDirectiva(Request $r, ?Directiva $directiva = null)
    {
        abort_if(Iglesia::directivaFija(), 403);
        $d = $r->validate(['nombre' => 'required|string|max:150', 'campo_id' => ['nullable', 'integer', $this->deLaIglesia('igl_campos')], 'desde' => 'nullable|date', 'hasta' => 'nullable|date|after_or_equal:desde', 'notas' => 'nullable|string|max:1000']);
        if ($directiva?->exists) {
            // El dinero de una directiva se queda en su iglesia: con movimientos ya no cambia de campo.
            if ((int) $directiva->campo_id !== (int) ($d['campo_id'] ?? 0) && Movimiento::where('directiva_id', $directiva->id)->exists()) {
                return back()->withInput()->withErrors(['campo_id' => 'Esta directiva ya tiene dinero registrado y no puede cambiar de iglesia.']);
            }
            $directiva->update($d + ['activa' => $r->boolean('activa')]);
        } else {
            $directiva = Directiva::create($d + ['activa' => true]);
        }

        return redirect()->route('iglesia.directivas.show', $directiva)->with('mensaje', $directiva->wasRecentlyCreated ? 'Directiva creada. Ahora agregue a sus integrantes.' : 'Directiva actualizada.');
    }

    public function borrarDirectiva(Directiva $directiva)
    {
        abort_unless(Iglesia::esJefe(), 403);
        if ($directiva->usuarios()->exists() || Movimiento::where('directiva_id', $directiva->id)->exists()) {
            return back()->withErrors(['general' => 'Esta directiva ya tiene usuarios o dinero registrado. Márquela como terminada para conservar su historia.']);
        }
        $directiva->delete();

        return redirect()->route('iglesia.directivas.index')->with('mensaje', 'Directiva borrada.');
    }

    public function agregarIntegrante(Request $r, Directiva $directiva)
    {
        abort_if(Iglesia::directivaFija(), 403, 'Los integrantes los asigna la iglesia.');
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
        abort_if(Iglesia::directivaFija(), 403, 'Los integrantes los asigna la iglesia.');
        if ($directiva->integrantes()->detach($miembro->id)) {
            $miembro->anotar('cargo', now()->toDateString(), 'Dejó la directiva '.$directiva->nombre.'.');
        }

        return back()->with('mensaje', 'Se quitó de la directiva.');
    }

    public function formCargo()
    {
        abort_if(Iglesia::directivaFija(), 403);

        return view('iglesia.directivas.cargo');
    }

    public function darCargo(Request $r, Miembros $s)
    {
        abort_if(Iglesia::directivaFija(), 403);
        $d = $r->validate(['miembro_id' => 'required|integer', 'cargo' => 'required|string|max:80', 'campo_id' => ['nullable', 'integer', $this->deLaIglesia('igl_campos')], 'desde' => 'nullable|date|before_or_equal:today'], [], ['miembro_id' => 'miembro']);
        $m = Miembro::findOrFail($d['miembro_id']);
        // Nombrar pastor de la iglesia madre pasa por el mismo camino que registrarlo: su nombre sale en los documentos.
        if (in_array($d['cargo'], ['Pastor', 'Pastora'], true) && blank($d['campo_id'] ?? null)) {
            abort_unless(Iglesia::esJefe(), 403, 'Al pastor lo nombra el encargado de la iglesia.');
            DB::transaction(fn () => $s->nombrarPastor($m));
        } else {
            DB::transaction(function () use ($d, $m) {
                $c = Cargo::create($d);
                $m->anotar('cargo', $d['desde'] ?? now()->toDateString(), 'Nombrado: '.$d['cargo'].($c->campo ? ' en '.$c->campo->nombre : '').'.');
            });
        }

        return redirect()->route('iglesia.directivas.index')->with('mensaje', $m->nombreCompleto().' quedó como '.mb_strtolower($d['cargo']).'.');
    }

    public function terminarCargo(Cargo $cargo)
    {
        abort_if(Iglesia::directivaFija(), 403);
        $cargo->update(['hasta' => now()->subDay()->toDateString()]);
        $cargo->miembro?->anotar('cargo', now()->toDateString(), 'Terminó su cargo: '.$cargo->cargo.'.');

        return back()->with('mensaje', 'Cargo terminado. Queda en el historial del miembro.');
    }

    // ── Campos ──

    public function campos()
    {
        return view('iglesia.campos.index', ['campos' => Campo::with(['obrero', 'usuarios'])->withCount(['directivas', 'miembros as activos' => fn ($q) => $q->where('estado', 'activo'), 'miembros as total' => fn ($q) => $q->whereNotIn('estado', ['fallecido', 'trasladado'])])->orderByDesc('activo')->orderBy('nombre')->get()]);
    }

    public function formCampo(?Campo $campo = null)
    {
        return view('iglesia.campos.form', ['c' => $campo?->exists ? $campo->load('obrero') : new Campo(['activo' => true])]);
    }

    /** El obrero se registra aquí mismo, en la membresía de su campo. Si ya era miembro de la iglesia, se usa su ficha. */
    private function registrarObrero(Request $r, Campo $campo, Miembros $s): ?Miembro
    {
        if (blank($r->input('primer_nombre')) && blank($r->input('numero_documento'))) {
            return null;
        }
        $num = \App\Support\Documentos::limpiar($r->input('tipo_documento'), $r->input('numero_documento'));
        $m = $num ? Miembro::where('tipo_documento', $r->input('tipo_documento'))->where('numero_documento', $num)->first() : null;
        if (!$m) {
            $r->merge(['campo_id' => $campo->id, 'estado' => 'activo', 'fecha_ingreso' => $r->input('fecha_ingreso') ?: now()->toDateString(), 'direccion' => $r->input('obrero_direccion'), 'telefono' => $r->input('obrero_telefono')]);
            $m = $s->guardar($r);
        }
        $s->nombrarObrero($campo, $m);

        return $m;
    }

    public function guardarCampo(Request $r, Miembros $s, ?Campo $campo = null)
    {
        $d = $r->validate(['nombre' => 'required|string|max:150', 'direccion' => 'nullable|string|max:255', 'municipio' => 'nullable|string|max:100', 'departamento' => 'nullable|string|max:100', 'telefono' => 'nullable|string|max:40',
            'horarios' => 'nullable|string|max:255', 'fundado_en' => 'nullable|date|before_or_equal:today', 'notas' => 'nullable|string|max:1000']);
        $nuevo = !$campo?->exists;
        [$campo, $m] = DB::transaction(function () use ($campo, $d, $r, $s, $nuevo) {
            $nuevo ? $campo = Campo::create($d + ['activo' => true]) : $campo->update($d + ['activo' => $r->boolean('activo')]);

            return [$campo, $nuevo ? $this->registrarObrero($r, $campo, $s) : null];
        });
        Actividad::registrar('iglesia_campo', $campo->nombre);

        return redirect()->route('iglesia.campos.show', $campo)->with('mensaje', 'Campo guardado.'.($m ? ' '.$m->nombreCompleto().' quedó como su '.mb_strtolower($m->g('Obrero', 'Obrera')).'.' : ''));
    }

    public function formObrero(Campo $campo)
    {
        return view('iglesia.campos.obrero', ['c' => $campo->load('obrero')]);
    }

    public function guardarObrero(Request $r, Miembros $s, Campo $campo)
    {
        $m = DB::transaction(fn () => $this->registrarObrero($r, $campo, $s));
        if (!$m) {
            return back()->withInput()->withErrors(['primer_nombre' => 'Escriba los datos del obrero.']);
        }
        Actividad::registrar('iglesia_campo', $campo->nombre.' · obrero '.$m->codigo);

        return redirect()->route('iglesia.campos.show', $campo)->with('mensaje', $m->nombreCompleto().' quedó como '.mb_strtolower($m->g('Obrero', 'Obrera')).' de '.$campo->nombre.'.');
    }

    public function campo(Campo $campo)
    {
        return view('iglesia.campos.show', ['c' => $campo->load(['obrero', 'usuarios', 'directivas.integrantes']), 'ninos' => \App\Models\Iglesia\Nino::where('campo_id', $campo->id)->where('activo', true)->count(), 'cuenta' => $campo->miembros()->selectRaw('estado, COUNT(*) n')->groupBy('estado')->pluck('n', 'estado'),
            'disponibles' => User::where('cyber_id', Iglesia::negocioId())->where('rol', 'cyber')->whereNotNull('encargado_id')->whereNull('iglesia_campo_id')->whereNull('iglesia_directiva_id')->where('activo', true)->orderBy('name')->get()]);
    }

    public function borrarCampo(Campo $campo)
    {
        abort_unless(Iglesia::esJefe(), 403);
        foreach (['miembros', 'movimientos', 'ceremonias', 'ninos', 'directivas', 'actas', 'documentos', 'clases', 'cargos', 'afiches', 'recaudos', 'cultos', 'roles', 'bienes'] as $t) {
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

    // ── Usuarios limitados a un campo o a una directiva ──

    /** Crea la cuenta (o asigna una del equipo) y la deja limitada con $limite. */
    private function usuario(Request $r, array $limite, array $perfiles, string $donde): User
    {
        abort_unless(Iglesia::esJefe() && $r->user()->tienePermiso('personal'), 403, 'Solo el encargado de la iglesia crea usuarios.');
        $cy = Iglesia::negocio();
        if ($r->filled('user_id')) {
            $u = User::where('cyber_id', $cy->id)->where('rol', 'cyber')->whereNotNull('encargado_id')->whereNull('iglesia_campo_id')->whereNull('iglesia_directiva_id')->findOrFail($r->integer('user_id'));
            $u->update($limite);

            return $u;
        }
        $r->merge(['usuario' => mb_strtoupper(trim((string) $r->input('usuario'))), 'email' => mb_strtolower(trim((string) $r->input('email')))]);
        $d = $r->validate(['name' => 'required|string|max:150', 'usuario' => ['required', 'string', 'min:3', 'max:40', 'regex:/^[A-Z0-9._-]+$/', Rule::unique('users', 'usuario')], 'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')],
            'password' => ['required', 'confirmed', Password::min(8)], 'perfil' => ['required', Rule::in($perfiles)]], [], ['name' => 'nombre']);
        $encargado = $r->user()->esAdmin() ? User::where('cyber_id', $cy->id)->where('rol', 'cyber')->whereNull('encargado_id')->where('activo', true)->orderBy('id')->first() : $r->user();
        abort_unless($encargado, 422, 'La iglesia necesita primero un usuario encargado (Usuarios → Crear usuario).');
        $permisos = array_values(array_filter(Permisos::completar(Permisos::perfil($d['perfil'])), fn ($p) => $cy->moduloHabilitado(\App\Support\Negocios::moduloPermiso($p) ?? $p) && $r->user()->tienePermiso($p)));
        $u = User::create(['name' => $d['name'], 'usuario' => $d['usuario'], 'email' => $d['email'], 'password' => $d['password'], 'rol' => 'cyber', 'cyber_id' => $cy->id, 'encargado_id' => $encargado->id, 'activo' => true, 'permisos' => $permisos] + $limite);
        Actividad::registrar('cajero_crear', $u->usuario.' · '.$donde);

        return $u;
    }

    public function usuarioCampo(Request $r, Campo $campo)
    {
        $u = $this->usuario($r, ['iglesia_campo_id' => $campo->id], ['obrero', 'secretario', 'tesorero', 'maestro', 'director'], 'campo '.$campo->nombre);

        return back()->with('mensaje', "{$u->name} ({$u->usuario}) ya puede entrar. Solo verá los datos de {$campo->nombre}.");
    }

    /** El presidente entra con su cuenta y ve solo su directiva: integrantes, dinero, recaudos y actas. */
    public function usuarioDirectiva(Request $r, Directiva $directiva)
    {
        $u = $this->usuario($r, ['iglesia_directiva_id' => $directiva->id, 'iglesia_campo_id' => $directiva->campo_id], ['presidente'], $directiva->nombre);

        return back()->with('mensaje', "{$u->name} ({$u->usuario}) ya puede entrar. Solo verá {$directiva->nombre}.");
    }

    public function quitarUsuario(Request $r, Campo $campo, User $usuario)
    {
        abort_unless(Iglesia::esJefe() && (int) $usuario->iglesia_campo_id === $campo->id, 403);

        return $this->desactivar($usuario);
    }

    public function quitarUsuarioDirectiva(Request $r, Directiva $directiva, User $usuario)
    {
        abort_unless(Iglesia::esJefe() && (int) $usuario->iglesia_directiva_id === $directiva->id, 403);

        return $this->desactivar($usuario);
    }

    /** No se deja abierto: sin su límite vería toda la iglesia, por eso se desactiva hasta que lo reasignen. */
    private function desactivar(User $usuario)
    {
        $usuario->update(['iglesia_campo_id' => null, 'iglesia_directiva_id' => null, 'activo' => false]);

        return back()->with('mensaje', "{$usuario->name} ya no tiene acceso. Su cuenta quedó desactivada; puede reactivarla en Mi equipo.");
    }
}
