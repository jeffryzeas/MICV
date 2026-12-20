<?php

namespace App\Models\Reciclaje;

use Illuminate\Database\Eloquent\Model;

class Auditoria extends Model
{
    use Concerns\DelNegocio; // cada recicladora ve solo sus datos
    protected $table = 'rec_auditorias';
    protected $guarded = [];

    public function registrarManual() {}
}
