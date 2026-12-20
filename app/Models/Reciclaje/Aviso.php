<?php

namespace App\Models\Reciclaje;

use Illuminate\Database\Eloquent\Model;

/** Bitácora de avisos enviados (resumen al jefe, felicitaciones de cumpleaños). */
class Aviso extends Model
{
    use Concerns\DelNegocio;

    protected $table = 'rec_avisos';

    protected $guarded = [];

    protected $casts = ['fecha' => 'date'];

    public function mensaje()
    {
        return $this->belongsTo(\App\Models\WhatsApp\Mensaje::class, 'mensaje_id');
    }

    public function usuario()
    {
        return $this->belongsTo(\App\Models\User::class, 'user_id');
    }
}
