<?php

namespace App\Models\Reciclaje;

use App\Models\Reciclaje\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class Proveedor extends Model
{
    use Concerns\DelNegocio; // cada recicladora ve solo sus datos
    use Auditable;

    protected $table = 'rec_proveedores';
    protected $guarded = [];
    protected $casts = ['activo' => 'boolean'];

    public static function tipos(): array
    {
        return ['metal' => 'Metal', 'plastico' => 'Plástico', 'mixto' => 'Mixto'];
    }
}
