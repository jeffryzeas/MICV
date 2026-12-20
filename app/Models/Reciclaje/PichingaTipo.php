<?php

namespace App\Models\Reciclaje;

use Illuminate\Database\Eloquent\Model;

class PichingaTipo extends Model
{
    use Concerns\DelNegocio; // cada recicladora ve solo sus datos
    protected $table = 'rec_pichinga_tipos';
    protected $guarded = [];
    protected $casts = ['activo' => 'boolean'];
}
