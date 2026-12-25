<?php

namespace App\Models\Iglesia\Concerns;

use App\Support\Iglesia;
use Illuminate\Database\Eloquent\Builder;

/**
 * Cada iglesia ve y toca solo sus datos; un usuario asignado a un campo, solo los de su campo.
 * Las tablas con campo_id declaran CON_CAMPO; las que cuelgan de otra (historial, asistencia…) declaran DE_CAMPO con su relación.
 */
trait DeLaIglesia
{
    public static function bootDeLaIglesia(): void
    {
        static::addGlobalScope('iglesia', function (Builder $q) {
            $id = Iglesia::negocioId();
            if ($id <= 0) {
                return; // comandos y validación pública, que filtran por su cuenta
            }
            $m = $q->getModel();
            $q->where($m->qualifyColumn('cyber_id'), $id);
            $campo = Iglesia::campoFijo();
            if ($campo && defined(static::class.'::CON_CAMPO')) {
                $q->where($m->qualifyColumn('campo_id'), $campo);
            } elseif ($campo && defined(static::class.'::DE_CAMPO')) {
                $q->whereHas(static::DE_CAMPO);
            }
            // El presidente de una directiva ve solo lo de la suya.
            if ($dir = Iglesia::directivaFija()) {
                match (static::class) {
                    \App\Models\Iglesia\Directiva::class => $q->whereKey($dir),
                    \App\Models\Iglesia\Movimiento::class, \App\Models\Iglesia\Acta::class, \App\Models\Iglesia\Recaudo::class => $q->where($m->qualifyColumn('directiva_id'), $dir),
                    \App\Models\Iglesia\Miembro::class => $q->whereIn($m->qualifyColumn('id'), fn ($s) => $s->select('miembro_id')->from('igl_directiva_miembros')->where('directiva_id', $dir)),
                    default => null,
                };
            }
        });
        static::creating(function ($m) {
            $m->cyber_id = $m->cyber_id ?: (Iglesia::negocioId() ?: null);
        });
        // El campo del usuario manda siempre, venga lo que venga en el formulario.
        static::saving(function ($m) {
            if (defined(static::class.'::CON_CAMPO') && ($campo = Iglesia::campoFijo())) {
                $m->campo_id = $campo;
            }
            if (($dir = Iglesia::directivaFija()) && in_array(static::class, [\App\Models\Iglesia\Movimiento::class, \App\Models\Iglesia\Acta::class, \App\Models\Iglesia\Recaudo::class], true)) {
                $m->directiva_id = $dir;
            }
        });
    }

    /** Filtro por campo de la iglesia madre: '' todos, '0' la iglesia madre, N ese campo. */
    public function scopeDelCampo(Builder $q, $campo): Builder
    {
        if ($campo === null || $campo === '') {
            return $q;
        }

        return (string) $campo === '0' ? $q->whereNull($this->qualifyColumn('campo_id')) : $q->where($this->qualifyColumn('campo_id'), (int) $campo);
    }

    /** Entre dos fechas, incluidas (con whereDate para que SQLite y MySQL den lo mismo). */
    public function scopeEntre(Builder $q, string $desde, string $hasta): Builder
    {
        return $q->whereDate($this->qualifyColumn('fecha'), '>=', $desde)->whereDate($this->qualifyColumn('fecha'), '<=', $hasta);
    }

    public function campo()
    {
        return $this->belongsTo(\App\Models\Iglesia\Campo::class);
    }
}
