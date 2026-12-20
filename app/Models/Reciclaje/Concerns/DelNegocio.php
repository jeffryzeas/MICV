<?php

namespace App\Models\Reciclaje\Concerns;

use App\Support\Reciclaje;
use Illuminate\Database\Eloquent\Builder;

/**
 * Cada recicladora ve y toca solo sus datos: todas las consultas se filtran por su negocio
 * y todo lo nuevo se guarda con su cyber_id.
 */
trait DelNegocio
{
    public static function bootDelNegocio(): void
    {
        static::addGlobalScope('negocio', function (Builder $q) {
            $id = Reciclaje::negocioId();
            // Sin negocio (p. ej. un comando) no se filtra; en la web la ruta ya exige uno.
            if ($id > 0) {
                $q->where($q->getModel()->qualifyColumn('cyber_id'), $id);
            }
        });
        static::creating(function ($m) {
            if (empty($m->cyber_id)) {
                $m->cyber_id = Reciclaje::negocioId() ?: null;
            }
        });
    }
}
