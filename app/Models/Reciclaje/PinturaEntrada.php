<?php

namespace App\Models\Reciclaje;

use App\Models\Reciclaje\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class PinturaEntrada extends Model
{
    use Concerns\DelNegocio; // cada recicladora ve solo sus datos
    use Auditable;

    protected $table = 'rec_pintura_entradas';
    protected $guarded = [];
    protected $casts = ['fecha' => 'date', 'cubetas' => 'decimal:2'];

    public function pintura()
    {
        return $this->belongsTo(Pintura::class);
    }
}
