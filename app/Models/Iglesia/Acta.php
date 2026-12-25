<?php

namespace App\Models\Iglesia;

use Illuminate\Database\Eloquent\Model;

class Acta extends Model
{
    use Concerns\DeLaIglesia;

    public const CON_CAMPO = true;

    public const CLASES = ['ordinaria' => 'Reunión ordinaria', 'extraordinaria' => 'Reunión extraordinaria', 'asamblea' => 'Asamblea de miembros', 'negocios' => 'Sesión de negocios', 'fundacion' => 'Fundación u organización'];

    protected $table = 'igl_actas';

    protected $guarded = ['id', 'cyber_id'];

    protected $casts = ['fecha' => 'date', 'asistentes' => 'array', 'agenda' => 'array', 'acuerdos' => 'array', 'cerrada_en' => 'datetime'];

    public function directiva()
    {
        return $this->belongsTo(Directiva::class);
    }

    public function autor()
    {
        return $this->belongsTo(\App\Models\User::class, 'user_id');
    }
}
