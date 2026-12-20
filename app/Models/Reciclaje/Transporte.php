<?php

namespace App\Models\Reciclaje;

use App\Models\Reciclaje\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class Transporte extends Model
{
    use Concerns\DelNegocio; // cada recicladora ve solo sus datos
    protected $table = 'rec_transportes';

    use Auditable;

    protected $guarded = [];
    protected $casts = ['activo' => 'boolean'];
}
