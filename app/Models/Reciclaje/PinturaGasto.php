<?php

namespace App\Models\Reciclaje;

use App\Models\Reciclaje\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class PinturaGasto extends Model
{
    use Concerns\DelNegocio; // cada recicladora ve solo sus datos
    use Auditable;

    protected $table = 'rec_pintura_gastos';
    protected $guarded = [];
    protected $casts = ['fecha' => 'date', 'cubetas' => 'decimal:2', 'galones_pintura' => 'decimal:2', 'galones_thinner' => 'decimal:2'];

    // Cuántos galones trae una cubeta (para el cálculo automático de auditoría).
    public const GAL_PINTURA_POR_CUBETA = 5;
    public const GAL_THINNER_POR_CUBETA = 2;

    public function pintura()
    {
        return $this->belongsTo(Pintura::class);
    }
}
