<?php

namespace App\Models\Reciclaje;

use App\Models\Reciclaje\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class Desecho extends Model
{
    use Concerns\DelNegocio; // cada recicladora ve solo sus datos
    use Auditable;

    protected $table = 'rec_desechos';
    protected $guarded = [];
    protected $casts = ['fecha' => 'date', 'peso' => 'decimal:2'];
}
