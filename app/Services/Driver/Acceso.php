<?php

namespace App\Services\Driver;

use App\Models\Driver\Item;
use App\Models\Driver\Permiso;
use App\Models\User;

/**
 * Quién puede qué en el Driver.
 * - El administrador es dueño de todo.
 * - Los demás solo ven lo que el admin les compartió (a ellos o a su negocio), con rol «ver» o «editar».
 *   El permiso de una carpeta alcanza todo lo que tiene adentro.
 */
class Acceso
{
    private array $cache = [];

    public static function puedeEntrar(?User $u): bool
    {
        if (!$u) {
            return false;
        }

        return $u->esAdmin() || Permiso::de($u)->whereHas('item', fn ($q) => $q->whereNull('eliminado_en'))->exists();
    }

    /** @return array{rol: ?string, descargar: bool} rol: dueno | editar | ver | null */
    public function nivel(?User $u, Item $i): array
    {
        if (!$u) {
            return ['rol' => null, 'descargar' => false];
        }
        $clave = $u->id.':'.$i->id;
        if (isset($this->cache[$clave])) {
            return $this->cache[$clave];
        }
        if ($u->esAdmin()) {
            return $this->cache[$clave] = ['rol' => 'dueno', 'descargar' => true];
        }
        if ($i->eliminado_en) {
            return $this->cache[$clave] = ['rol' => null, 'descargar' => false];
        }
        $permisos = Permiso::de($u)->whereIn('item_id', $i->ancestrosIds())->get();
        if ($permisos->isEmpty()) {
            return $this->cache[$clave] = ['rol' => null, 'descargar' => false];
        }

        return $this->cache[$clave] = [
            'rol' => $permisos->contains('rol', 'editar') ? 'editar' : 'ver',
            'descargar' => $permisos->contains('descargar', true),
        ];
    }

    public function puedeVer(?User $u, Item $i): bool
    {
        return $this->nivel($u, $i)['rol'] !== null;
    }

    public function puedeEditar(?User $u, Item $i): bool
    {
        return in_array($this->nivel($u, $i)['rol'], ['dueno', 'editar'], true);
    }

    public function puedeDescargar(?User $u, Item $i): bool
    {
        return $this->nivel($u, $i)['descargar'];
    }

    public function esDueno(?User $u): bool
    {
        return (bool) $u?->esAdmin();
    }

    /** Lo compartido con el usuario, sin repetir lo que ya está dentro de otra carpeta compartida. */
    public function raicesCompartidas(User $u)
    {
        $ids = Permiso::de($u)->pluck('item_id')->unique()->all();
        $items = Item::vivos()->whereIn('id', $ids)->get();
        $set = array_flip($ids);

        return $items->filter(function (Item $i) use ($set) {
            foreach (array_slice($i->ancestrosIds(), 0, -1) as $a) {
                if (isset($set[$a])) {
                    return false;
                }
            }

            return true;
        })->values();
    }
}
