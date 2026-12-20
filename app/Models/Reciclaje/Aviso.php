<?php

namespace App\Models\Reciclaje;

use Illuminate\Database\Eloquent\Model;

/** Bitácora de avisos enviados (reporte diario al jefe). */
class Aviso extends Model
{
    use Concerns\DelNegocio;

    protected $table = 'rec_avisos';

    protected $guarded = [];

    protected $casts = ['fecha' => 'date', 'textos' => 'array'];

    public function mensaje()
    {
        return $this->belongsTo(\App\Models\WhatsApp\Mensaje::class, 'mensaje_id');
    }

    public function usuario()
    {
        return $this->belongsTo(\App\Models\User::class, 'user_id');
    }
}
