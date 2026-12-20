<?php

namespace App\Models\Reciclaje;

use Illuminate\Database\Eloquent\Model;

class InsumoMovimiento extends Model
{
    use Concerns\DelNegocio; // cada recicladora ve solo sus datos
    protected $table = 'rec_insumo_movimientos';
    protected $guarded = [];
    protected $casts = ['fecha' => 'date', 'cantidad' => 'decimal:2'];

    public function insumo()
    {
        return $this->belongsTo(Insumo::class);
    }
}
