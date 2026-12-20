<?php

namespace App\Models\Reciclaje;

use App\Models\Reciclaje\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class InformeEstanon extends Model
{
    use Concerns\DelNegocio; // cada recicladora ve solo sus datos
    use Auditable;

    protected $table = 'rec_informes_estanones';
    protected $guarded = [];

    protected $casts = [
        'periodo' => 'date',
        'fecha_informe' => 'date',
    ];

    public function lineas()
    {
        return $this->hasMany(InformeEstanonLinea::class, 'informe_estanon_id');
    }

    public function proveedor()
    {
        return $this->belongsTo(Proveedor::class, 'proveedor_id');
    }

    public function numeroTexto(): string
    {
        return str_pad((string) $this->numero, 4, '0', STR_PAD_LEFT);
    }
}
