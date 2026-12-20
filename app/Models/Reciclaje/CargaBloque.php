<?php

namespace App\Models\Reciclaje;

use App\Models\Reciclaje\Concerns\Auditable;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class CargaBloque extends Model
{
    use Concerns\DelNegocio; // cada recicladora ve solo sus datos
    use Auditable;

    protected $table = 'rec_carga_bloques';
    protected $guarded = [];

    public function carga()
    {
        return $this->belongsTo(Carga::class);
    }

    public function items()
    {
        return $this->hasMany(CargaBloqueItem::class, 'bloque_id')->orderBy('id');
    }

    public function creador()
    {
        return $this->belongsTo(User::class, 'creado_por');
    }

    public function getTituloAttribute(): string
    {
        return 'Bloque de Estiba ' . str_pad((string) $this->numero, 2, '0', STR_PAD_LEFT);
    }
}
