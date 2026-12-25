<?php

namespace App\Support;

use App\Models\Configuracion;
use App\Models\User;

/** Lo que cada cliente (usuario registrado) puede usar en su portal, módulo por módulo. */
class ModulosCliente
{
    public const MODULOS = [
        'cv' => ['Ver y descargar su CV', 'file-text'],
        'cartas' => ['Cartas', 'mail'],
        'tarjetas' => ['Tarjeta de presentación', 'contact'],
        'chat' => ['Mensajes y trabajos', 'messages-square'],
        'postulaciones' => ['CV a empresas', 'briefcase'],
        'telegram' => ['CV por Telegram', 'send'],
        'driver' => ['Driver (lo que se le comparta)', 'hard-drive'],
        'notas' => ['Notas', 'sticky-note'],
        'pdf' => ['Herramientas PDF', 'file-cog'],
        'nasa' => ['NASA', 'rocket'],
    ];

    /** Los dos que dependen de un interruptor general; el resto viene activo. */
    private const GENERALES = ['pdf' => 'pdf_clientes', 'nasa' => 'nasa_clientes'];

    private const RUTAS = [
        'cv.' => 'cv', 'cartas.' => 'cartas', 'tarjetas.' => 'tarjetas', 'chat.' => 'chat', 'postulaciones.' => 'postulaciones',
        'admin.telegram-cv.' => 'telegram', 'driver.' => 'driver', 'notas.' => 'notas', 'pdf.' => 'pdf', 'nasa.' => 'nasa',
    ];

    /** @return string[] módulos que la cuenta puede usar ahora */
    public static function de(User $u): array
    {
        if ($u->modulos_cliente !== null) {
            return array_values(array_intersect(array_keys(self::MODULOS), $u->modulos_cliente));
        }
        $conf = Configuracion::actualSegura();

        return array_values(array_filter(array_keys(self::MODULOS), fn ($m) => !isset(self::GENERALES[$m]) || (bool) $conf?->{self::GENERALES[$m]}));
    }

    public static function puede(User $u, string $modulo): bool
    {
        return $u->esCliente() && in_array($modulo, self::de($u), true);
    }

    public static function deRuta(?string $ruta): ?string
    {
        if ($ruta === null || str_starts_with($ruta, 'driver.publico')) {
            return null;
        }
        foreach (self::RUTAS as $prefijo => $modulo) {
            if (str_starts_with($ruta, $prefijo)) {
                return $modulo;
            }
        }

        return null;
    }

    /** Lo que $quien puede conceder: un negocio no enciende PDF ni NASA si el administrador los tiene apagados. */
    public static function concedibles(User $quien): array
    {
        $conf = Configuracion::actualSegura();

        return array_values(array_filter(array_keys(self::MODULOS), fn ($m) => $quien->esAdmin() || !isset(self::GENERALES[$m]) || (bool) $conf?->{self::GENERALES[$m]}));
    }
}
