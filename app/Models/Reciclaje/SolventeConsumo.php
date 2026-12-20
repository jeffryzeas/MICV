<?php

namespace App\Models\Reciclaje;

use App\Models\Reciclaje\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class SolventeConsumo extends Model
{
    use Concerns\DelNegocio; // cada recicladora ve solo sus datos
    use Auditable;

    protected $table = 'rec_solvente_consumos';
    protected $guarded = [];
    protected $casts = ['fecha' => 'date', 'galones' => 'decimal:2', 'uso_vario' => 'boolean'];

    public function solvente()
    {
        return $this->belongsTo(Solvente::class);
    }
}
