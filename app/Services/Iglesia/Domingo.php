<?php

namespace App\Services\Iglesia;

use App\Models\Iglesia\Culto;
use App\Models\Iglesia\CultoPersona;
use App\Models\Iglesia\Miembro;
use App\Models\Iglesia\Nino;
use App\Models\Iglesia\Rol;
use App\Models\Iglesia\RolTarea;
use App\Support\Iglesia;
use Illuminate\Support\Collection;

/** Lo que se mueve cada domingo: a quién se le pasa lista, quién ha faltado y a quién le toca servir. */
class Domingo
{
    /** Faltas seguidas para avisar que hay que visitar a la persona. */
    public const FALTAS = 3;

    /** Cultos con sus totales ya contados. */
    public static function cultos($campo = null)
    {
        return Culto::with('campo')->delCampo($campo)->withCount(['personas as miembros' => fn ($q) => $q->where('presente', true)->whereNotNull('miembro_id'), 'personas as ninos' => fn ($q) => $q->where('presente', true)->whereNotNull('nino_id'), 'personas as lista'])
            ->orderByDesc('fecha')->orderByDesc('id');
    }

    public static function total(Culto $c): int
    {
        return $c->miembros + $c->ninos + $c->visitas + $c->amigos;
    }

    /** Miembros que faltaron a los últimos domingos en los que se les pasó lista. */
    public static function ausentes($campo = null): Collection
    {
        $ids = collect();
        foreach (Culto::delCampo($campo)->where('tipo', 'dominical')->selectRaw('campo_id')->distinct()->pluck('campo_id') as $c) {
            $ultimos = Culto::delCampo((string) (int) $c)->where('tipo', 'dominical')->orderByDesc('fecha')->limit(self::FALTAS)->pluck('id');
            if ($ultimos->count() === self::FALTAS) {
                $ids = $ids->merge(CultoPersona::whereIn('culto_id', $ultimos)->whereNotNull('miembro_id')->groupBy('miembro_id')
                    ->havingRaw('COUNT(*) = '.self::FALTAS.' AND SUM(CASE WHEN presente = 1 THEN 1 ELSE 0 END) = 0')->pluck('miembro_id'));
            }
        }

        return $ids->isEmpty() ? collect() : Miembro::with('campo')->whereIn('id', $ids)->whereIn('estado', ['activo', 'pasivo', 'catecumeno'])->orderBy('primer_nombre')->get();
    }

    /** @return array{0:Collection,1:Collection} miembros y niños de una lista */
    public static function lista(?int $campo): array
    {
        $c = (string) (int) $campo;

        return [Miembro::with('cargos')->delCampo($c)->whereIn('estado', ['activo', 'catecumeno', 'pasivo'])->orderBy('primer_nombre')->orderBy('primer_apellido')->get(),
            Nino::with('clase')->delCampo($c)->where('activo', true)->whereNull('miembro_id')->orderBy('nombres')->orderBy('apellidos')->get()];
    }

    /** Asistencia de una persona en los últimos 6 meses: [veces que vino, veces que se pasó lista]. */
    public static function de(Miembro|Nino $x): array
    {
        $q = CultoPersona::where($x instanceof Nino ? 'nino_id' : 'miembro_id', $x->id)->whereHas('culto', fn ($q) => $q->where('tipo', 'dominical')->whereDate('fecha', '>=', now()->subMonths(6)->toDateString()));

        return [(clone $q)->where('presente', true)->count(), $q->count()];
    }

    /**
     * Reparte las tareas empezando por quien lleva más tiempo sin que le toque, sin repetir personas.
     * El mensaje es del pastor; la escuela dominical y la alabanza, de quien tiene ese cargo.
     *
     * @return array<string, Miembro>
     */
    public static function repartir(string $clase, array $tareas, ?int $campo, string $fecha): array
    {
        $gente = Miembro::with('cargos')->delCampo((string) (int) $campo)->whereIn('estado', $clase === 'aseo' ? ['activo', 'catecumeno'] : ['activo'])->get()->keyBy('id');
        $ultima = RolTarea::whereHas('rol', fn ($q) => $q->where('clase', $clase)->whereDate('fecha', '<', $fecha))->whereIn('miembro_id', $gente->keys())->join('igl_roles', 'igl_roles.id', '=', 'igl_rol_tareas.rol_id')
            ->groupBy('miembro_id')->selectRaw('miembro_id, MAX(igl_roles.fecha) f')->pluck('f', 'miembro_id');
        $otro = Rol::where('clase', $clase === 'aseo' ? 'privilegio' : 'aseo')->delCampo((string) (int) $campo)->whereDate('fecha', $fecha)->with('tareas')->get()->flatMap(fn ($r) => $r->tareas->pluck('miembro_id'))->filter()->flip();
        $cola = $gente->sortBy(fn ($m) => [(int) isset($otro[$m->id]), (string) ($ultima[$m->id] ?? ''), crc32($fecha.$m->id)])->values();
        $campoObrero = $campo ? \App\Models\Iglesia\Campo::find($campo)?->obrero_id : Iglesia::perfil()->pastor_id;
        $usados = [];
        $r = [];
        $con = fn (string $rx) => $cola->first(fn ($m) => !isset($usados[$m->id]) && preg_match($rx, $m->cargosVigentes()));
        foreach ($tareas as $t) { // primero las que piden a alguien en especial
            $m = $clase === 'aseo' ? null : match (true) {
                (bool) preg_match('/mensaje|predica/iu', $t) => $gente->get($campoObrero),
                (bool) preg_match('/alabanza/iu', $t) => $con('/alabanza/iu'),
                (bool) preg_match('/escuela/iu', $t) => $con('/maestr/iu'),
                default => null,
            };
            if ($m && !isset($usados[$m->id])) {
                $usados[$m->id] = true;
                $r[$t] = $m;
            }
        }
        if ($campoObrero) {
            $usados[$campoObrero] = true; // el pastor no entra en la rotación
        }
        foreach ($tareas as $t) {
            if (!isset($r[$t]) && ($m = $cola->first(fn ($m) => !isset($usados[$m->id])))) {
                $usados[$m->id] = true;
                $r[$t] = $m;
            }
        }

        return $r;
    }
}
