<?php

namespace App\Models\Reciclaje;

use App\Models\Reciclaje\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class CargaProducto extends Model
{
    use Concerns\DelNegocio; // cada recicladora ve solo sus datos
    use Auditable;

    protected $table = 'rec_carga_productos';
    protected $guarded = [];

    public function carga()
    {
        return $this->belongsTo(Carga::class);
    }

    public function items()
    {
        return $this->hasMany(CargaBloqueItem::class, 'carga_producto_id');
    }
}
