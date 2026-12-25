<?php

namespace App\Models\Iglesia;

use Illuminate\Database\Eloquent\Model;

class Seguimiento extends Model
{
    use Concerns\DeLaIglesia;

    public const DE_CAMPO = 'nino';

    public const TIPOS = ['visita' => 'Visita al hogar', 'llamada' => 'Llamada', 'aprendizaje' => 'Aprendizaje', 'conducta' => 'Conducta', 'logro' => 'Logro', 'oracion' => 'Petición de oración', 'otro' => 'Otro'];

    protected $table = 'igl_seguimientos';

    protected $guarded = ['id', 'cyber_id'];

    protected $casts = ['fecha' => 'date', 'detalle' => 'encrypted'];

    public function nino()
    {
        return $this->belongsTo(Nino::class);
    }

    public function autor()
    {
        return $this->belongsTo(\App\Models\User::class, 'user_id');
    }
}
