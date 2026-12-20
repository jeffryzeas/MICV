<?php

namespace App\Models\Reciclaje;

use Illuminate\Database\Eloquent\Model;

class ClienteContacto extends Model
{
    use Concerns\DelNegocio; // cada recicladora ve solo sus datos
    protected $table = 'rec_cliente_contactos';

    protected $guarded = [];
    protected $casts = [
        'es_principal' => 'boolean',
        'puede_recibir' => 'boolean',
        'activo' => 'boolean',
        'fecha_nacimiento' => 'date',
    ];

    public function cliente()
    {
        return $this->belongsTo(Cliente::class);
    }
}
