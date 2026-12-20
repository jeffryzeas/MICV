<?php

namespace App\Models\Reciclaje;

use App\Models\Reciclaje\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class Etiqueta extends Model
{
    use Concerns\DelNegocio; // cada recicladora ve solo sus datos
    protected $table = 'rec_etiquetas';

    use Auditable;

    protected $guarded = [];

    protected $casts = [
        'fecha_entrega' => 'date',
    ];

    public function ordenTrabajo()
    {
        return $this->belongsTo(OrdenTrabajo::class);
    }

    /** Da formato al calibre: 1.8 -> "BV-1.8mm" (siempre con un decimal). */
    public static function formatoCalibre($mm): ?string
    {
        if ($mm === null || $mm === '') {
            return null;
        }
        return 'BV-' . number_format((float) $mm, 1, '.', '') . 'mm';
    }

    /** Extrae solo el número de mm desde "BV-1.8mm" -> "1.8" (para editar). */
    public function calibreMm(): ?string
    {
        if (! $this->calibre) {
            return null;
        }
        preg_match('/([0-9]+(?:\.[0-9]+)?)/', $this->calibre, $m);
        return $m[1] ?? null;
    }
}
