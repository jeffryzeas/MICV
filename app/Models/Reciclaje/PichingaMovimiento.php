<?php

namespace App\Models\Reciclaje;

use App\Models\Reciclaje\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class PichingaMovimiento extends Model
{
    use Concerns\DelNegocio; // cada recicladora ve solo sus datos
    use Auditable;

    protected $table = 'rec_pichinga_movimientos';
    protected $guarded = [];
    protected $casts = ['fecha' => 'date', 'cuenta' => 'boolean'];

    public static function tiposConocidos()
    {
        return static::query()->select('tipo')->distinct()->orderBy('tipo')->pluck('tipo');
    }
}
