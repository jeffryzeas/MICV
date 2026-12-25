<?php

namespace App\Http\Controllers\Iglesia;

use App\Http\Controllers\Controller;
use App\Models\Actividad;
use App\Models\Iglesia\Campo;
use App\Models\Iglesia\Miembro;
use App\Models\Iglesia\Rol;
use App\Services\Iglesia\Domingo;
use App\Services\Iglesia\Hoja;
use App\Support\Iglesia;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Privilegios del culto y rol de aseo: quién sirve el próximo domingo. La ruta dice de cuál se trata. */
class RolController extends Controller
{
    /** clase => [título, id del menú, ícono, ruta, qué se reparte] */
    public const CLASES = ['privilegio' => ['Privilegios del domingo', 'igl-privilegios', 'mic-vocal', 'iglesia.privilegios', 'Privilegio'], 'aseo' => ['Rol de aseo', 'igl-aseo', 'spray-can', 'iglesia.aseo', 'Área']];

    private function clase(Request $r): string
    {
        return $r->route()->named('iglesia.aseo.*') ? 'aseo' : 'privilegio';
    }

    /** @return array{0:string,1:?int} fecha y campo pedidos */
    private function cual(Request $r): array
    {
        $r->validate(['fecha' => 'nullable|date|after:2000-01-01|before:2100-01-01', 'campo' => 'nullable|integer', 'campo_id' => 'nullable|integer']);
        $c = Iglesia::campoFijo() ?? ((int) ($r->input('campo_id') ?: $r->query('campo')) ?: null);

        return [$r->filled('fecha') ? Carbon::parse($r->input('fecha'))->toDateString() : Iglesia::domingo()->toDateString(), $c ? Campo::findOrFail($c)->id : null];
    }

    private function rol(string $clase, string $fecha, ?int $campo): ?Rol
    {
        return Rol::with('tareas.miembro')->where('clase', $clase)->delCampo((string) (int) $campo)->whereDate('fecha', $fecha)->first();
    }

    public function index(Request $r)
    {
        $clase = $this->clase($r);
        [$fecha, $campo] = $this->cual($r);
        $rol = $this->rol($clase, $fecha, $campo);
        if ($r->query('formato') === 'pdf') {
            abort_unless($rol, 404);

            return Hoja::informe('iglesia.pdf.rol', ['rol' => $rol, 'def' => self::CLASES[$clase], 'campo' => $campo ? Campo::find($campo) : null], $clase.'-'.$fecha.'.pdf', self::CLASES[$clase][0]);
        }

        return view('iglesia.roles.index', ['clase' => $clase, 'def' => self::CLASES[$clase], 'fecha' => Carbon::parse($fecha), 'campo' => $campo, 'rol' => $rol, 'texto' => $rol ? $this->texto($rol, $clase) : null,
            'otros' => Rol::where('clase', $clase)->delCampo((string) (int) $campo)->whereDate('fecha', '!=', $fecha)->with('tareas.miembro')->orderByDesc('fecha')->limit(8)->get()]);
    }

    /** Mensaje listo para el grupo de WhatsApp de la iglesia. */
    private function texto(Rol $rol, string $clase): string
    {
        $q = Iglesia::nombreDe($rol->load('campo'));

        return '*'.self::CLASES[$clase][0]."*\n$q\n".ucfirst($rol->fecha->locale('es')->translatedFormat('l j \d\e F')).":\n\n".$rol->tareas->map(fn ($t) => '• '.$t->tarea.': '.($t->quien() ?: 'por asignar'))->implode("\n").($rol->nota ? "\n\n".$rol->nota : '')."\n\nDios les bendiga.";
    }

    public function edit(Request $r)
    {
        $clase = $this->clase($r);
        [$fecha, $campo] = $this->cual($r);
        $rol = $this->rol($clase, $fecha, $campo);
        $anterior = $rol ? null : Rol::where('clase', $clase)->delCampo((string) (int) $campo)->whereDate('fecha', '<', $fecha)->orderByDesc('fecha')->with('tareas')->first();
        // Se empieza con las mismas tareas de la vez pasada, o con las habituales.
        $filas = $rol ? $rol->tareas->map(fn ($t) => ['tarea' => $t->tarea, 'm' => $t->miembro, 'nombre' => $t->nombre])->all()
            : array_map(fn ($t) => ['tarea' => $t, 'm' => null, 'nombre' => null], $anterior?->tareas->pluck('tarea')->all() ?: ($clase === 'aseo' ? Iglesia::ASEO : Iglesia::PRIVILEGIOS));
        if ($r->boolean('repartir')) {
            $s = Domingo::repartir($clase, array_column($filas, 'tarea'), $campo, $fecha);
            $filas = array_map(fn ($f) => ['tarea' => $f['tarea'], 'm' => $s[$f['tarea']] ?? null, 'nombre' => null], $filas);
        }

        return view('iglesia.roles.form', ['clase' => $clase, 'def' => self::CLASES[$clase], 'fecha' => Carbon::parse($fecha), 'campo' => $campo, 'rol' => $rol, 'filas' => $filas, 'repartido' => $r->boolean('repartir')]);
    }

    public function store(Request $r)
    {
        $clase = $this->clase($r);
        $r->validate(['fecha' => 'required|date']);
        [$fecha, $campo] = $this->cual($r);
        $d = $r->validate(['nota' => 'nullable|string|max:500', 'filas' => 'required|array|max:40', 'filas.*.tarea' => 'nullable|string|max:80', 'filas.*.miembro_id' => 'nullable|integer', 'filas.*.nombre' => 'nullable|string|max:150']);
        $filas = collect($d['filas'])->filter(fn ($f) => filled($f['tarea'] ?? null))->values();
        if ($filas->isEmpty()) {
            return back()->withInput()->withErrors(['general' => 'Escriba al menos una tarea.']);
        }
        $miembros = Miembro::whereIn('id', $filas->pluck('miembro_id')->filter())->get()->keyBy('id');
        DB::transaction(function () use ($clase, $fecha, $campo, $d, $filas, $miembros, $r) {
            \App\Models\Iglesia\Perfil::where('cyber_id', Iglesia::negocioId())->lockForUpdate()->first();
            $rol = $this->rol($clase, $fecha, $campo) ?? new Rol(['clase' => $clase, 'fecha' => $fecha, 'campo_id' => $campo]);
            $rol->fill(['nota' => $d['nota'] ?? null, 'user_id' => $r->user()->id])->save();
            $rol->tareas()->delete();
            foreach ($filas as $k => $f) {
                $m = $miembros[$f['miembro_id'] ?? 0] ?? null;
                $rol->tareas()->create(['tarea' => trim($f['tarea']), 'miembro_id' => $m?->id, 'nombre' => $m?->nombreCompleto() ?? ($f['nombre'] ?? null), 'orden' => $k]);
            }
        });
        Actividad::registrar('iglesia_rol', $clase.' '.$fecha);

        return redirect()->route(self::CLASES[$clase][3].'.index', ['fecha' => $fecha, 'campo' => $campo])->with('mensaje', 'Guardado para el '.Carbon::parse($fecha)->locale('es')->translatedFormat('l j \d\e F').'.');
    }
}
