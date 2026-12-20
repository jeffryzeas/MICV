<?php

namespace App\Models\Reciclaje;

use App\Models\Reciclaje\Concerns\Auditable;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class CargaBloqueItem extends Model
{
    use Concerns\DelNegocio; // cada recicladora ve solo sus datos
    use Auditable;

    protected $table = 'rec_carga_bloque_items';
    protected $guarded = [];

    public function bloque()
    {
        return $this->belongsTo(CargaBloque::class, 'bloque_id');
    }

    public function producto()
    {
        return $this->belongsTo(CargaProducto::class, 'carga_producto_id');
    }

    public function creador()
    {
        return $this->belongsTo(User::class, 'creado_por');
    }

    public function getNombreProductoAttribute(): string
    {
        return $this->producto?->nombre ?: ($this->producto_nombre ?: 'Producto eliminado');
    }
}
