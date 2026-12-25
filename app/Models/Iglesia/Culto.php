<?php

namespace App\Models\Iglesia;

use Illuminate\Database\Eloquent\Model;

/** Lista de asistencia de un domingo: personas por nombre; visitas y amigos solo por cantidad. */
class Culto extends Model
{
    use Concerns\DeLaIglesia;

    public const CON_CAMPO = true;

    public const TIPOS = ['dominical' => 'Escuela dominical', 'culto' => 'Culto', 'especial' => 'Actividad especial'];

    protected $table = 'igl_cultos';

    protected $guarded = ['id', 'cyber_id'];

    protected $casts = ['fecha' => 'date'];

    public function personas()
    {
        return $this->hasMany(CultoPersona::class);
    }
}
