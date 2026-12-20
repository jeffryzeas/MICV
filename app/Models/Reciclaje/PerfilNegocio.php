<?php

namespace App\Models\Reciclaje;

use App\Support\Reciclaje;
use Illuminate\Database\Eloquent\Model;

/** Datos que salen en los documentos de la recicladora (nombre, ID PYME, frase, logos). Uno por negocio. */
class PerfilNegocio extends Model
{
    use Concerns\DelNegocio; // cada recicladora ve solo sus datos
    protected $table = 'rec_perfiles';
    protected $guarded = [];

    protected $casts = [
        'aviso_activo' => 'boolean', 'aviso_destinos' => 'array', 'aviso_sin_movimiento' => 'boolean', 'aviso_incluir' => 'array', 'aviso_ultimo' => 'date',
    ];

    /** Valores iniciales: los del negocio en MiCV. */
    public static function inicial(): array
    {
        $c = Reciclaje::negocio();

        return [
            'nombre' => $c?->nombre ?: 'Recicladora',
            'direccion' => $c?->direccion,
            'telefono' => $c?->telefono,
            'email' => $c?->correo,
            'frase_pdf' => 'Garantizamos trazabilidad en todos nuestros procesos así protegemos la salud y el ambiente',
            'color_primario' => $c?->color_primario ?: '#0B3C74',
            'color_secundario' => $c?->color_secundario ?: '#c9971f',
        ];
    }

    /** Perfil del negocio actual (o uno con los datos iniciales, sin guardar). */
    public static function actual(): self
    {
        return static::first() ?? new static(self::inicial());
    }
}
