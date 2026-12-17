<?php

namespace App\Services\Driver;

use App\Models\Driver\Item;
use App\Models\User;

/** Convierte elementos del Driver en datos para la interfaz, con las direcciones correctas (privadas o de enlace público). */
class Presentador
{
    /** @param  callable(Item, string, array): string  $url  arma la dirección de una acción sobre un archivo */
    public function __construct(private Acceso $acceso, private $url = null) {}

    public static function privado(Acceso $acceso): self
    {
        return new self($acceso, fn (Item $i, string $accion, array $extra = []) => route('driver.archivo', ['item' => $i->uuid, 'accion' => $accion] + $extra));
    }

    public static function publico(Acceso $acceso, string $token): self
    {
        return new self($acceso, fn (Item $i, string $accion, array $extra = []) => route('driver.publico.archivo', ['token' => $token, 'item' => $i->uuid, 'accion' => $accion] + $extra));
    }

    public function item(Item $i, ?User $u = null, ?array $nivel = null, array $compartidos = []): array
    {
        $nivel ??= $u ? $this->acceso->nivel($u, $i) : ['rol' => 'ver', 'descargar' => true];
        $url = $this->url;
        $m = $i->meta ?? [];
        $d = [
            'id' => $i->uuid, 'tipo' => $i->tipo, 'nombre' => $i->nombre, 'ext' => $i->ext, 'clase' => $i->clase,
            'tamano' => (int) $i->tamano, 'color' => $i->color, 'favorito' => (bool) $i->favorito,
            'creado' => $i->created_at?->toIso8601String(), 'modificado' => $i->updated_at?->toIso8601String(),
            'eliminado' => $i->eliminado_en?->toIso8601String(),
            'rol' => $nivel['rol'], 'descargar' => $nivel['descargar'],
            'compartido' => $compartidos[$i->id] ?? false,
        ];
        if ($i->tipo === 'archivo') {
            $d += [
                'mime' => $i->mime, 'vista' => $i->vista_estado,
                'mini' => !empty($m['mini']) ? $url($i, 'mini', ['v' => $i->version_id]) : null,
                'previa' => !empty($m['previa']) ? $url($i, 'previa', ['v' => $i->version_id]) : null,
                'ver' => $url($i, 'ver', ['v' => $i->version_id]),
                'medio' => !empty($m['reproducir']) ? $url($i, 'medio', ['v' => $i->version_id]) : null,
                'hls' => !empty($m['hls']) && !empty($m['reproducir']) ? $url($i, 'hls', ['v' => $i->version_id, 'n' => 'lista']) : null,
                'sprite' => !empty($m['sprite']) ? ['url' => $url($i, 'sprite', ['v' => $i->version_id])] + $m['sprite'] : null,
                'pagina' => in_array($i->clase, ['pdf', 'office'], true) ? $url($i, 'pagina', ['v' => $i->version_id, 'n' => '__N__', 'ancho' => '__A__']) : null,
                'texto' => in_array($i->clase, ['texto'], true) || $i->ext === 'csv' ? $url($i, 'texto', []) : null,
                'descarga' => $nivel['descargar'] ? $url($i, 'descargar', []) : null,
                'meta' => array_intersect_key($m, array_flip(['ancho', 'alto', 'duracion', 'paginas', 'tamanos', 'progreso', 'error', 'protegido', 'animada', 'titulo', 'artista', 'convertido', 'vcodec'])),
            ];
        }

        return $d;
    }
}
