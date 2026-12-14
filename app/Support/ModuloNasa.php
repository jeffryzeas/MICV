<?php

namespace App\Support;

use App\Models\Configuracion;
use App\Models\User;

/** Acceso al módulo NASA: el admin siempre; negocios (con permiso) y clientes solo si el admin lo habilitó. */
class ModuloNasa
{
    public const SECCIONES = [
        'apod' => ['Foto del día', 'Astronomy Picture of the Day: hoy, cualquier fecha desde 1995, al azar y por rangos.', 'sparkles'],
        'asteroides' => ['Asteroides y bólidos', 'Objetos que pasan cerca de la Tierra, riesgo de impacto y bólidos que entraron a la atmósfera.', 'orbit'],
        'tierra' => ['Tierra en vivo', 'Mapa satelital del día, la Tierra completa desde el espacio y eventos naturales activos.', 'earth'],
        'clima' => ['Clima espacial', 'Llamaradas solares, eyecciones de masa coronal y tormentas geomagnéticas.', 'sun'],
        'biblioteca' => ['Biblioteca de la NASA', 'Más de 140 000 fotos, videos y audios oficiales de la NASA.', 'library'],
        'exoplanetas' => ['Exoplanetas', 'Todos los planetas confirmados fuera del Sistema Solar, con buscador y estadísticas.', 'globe'],
    ];

    public static function puedeUsar(?User $u): bool
    {
        if (!$u) {
            return false;
        }
        if ($u->esAdmin()) {
            return true;
        }
        $conf = Configuracion::actualSegura();
        if ($u->esCliente()) {
            return (bool) $conf?->nasa_clientes;
        }

        return (bool) $conf?->nasa_negocios && $u->tienePermiso('nasa');
    }
}
