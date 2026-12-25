<?php

namespace App\Models\Iglesia;

use Illuminate\Database\Eloquent\Model;

/** Recaudo con meta: «vamos a juntar para el piano». Unos tienen cuota; cualquiera puede aportar. */
class Recaudo extends Model
{
    use Concerns\DeLaIglesia;

    public const CON_CAMPO = true;

    protected $table = 'igl_recaudos';

    protected $guarded = ['id', 'cyber_id'];

    protected $casts = ['desde' => 'date', 'hasta' => 'date', 'cerrado_en' => 'datetime', 'meta' => 'decimal:2'];

    public function obligados()
    {
        return $this->belongsToMany(Miembro::class, 'igl_recaudo_miembros')->withPivot('cuota')->orderBy('primer_nombre')->orderBy('primer_apellido');
    }

    public function movimientos()
    {
        return $this->hasMany(Movimiento::class);
    }

    public function directiva()
    {
        return $this->belongsTo(Directiva::class);
    }

    public function aportes()
    {
        return $this->movimientos()->vigentes()->where('tipo', 'recaudo');
    }

    public function porcentaje(float $dado): int
    {
        return (float) $this->meta > 0 ? (int) min(100, floor($dado / (float) $this->meta * 100)) : 0;
    }
}
