<?php

namespace App\Models\Iglesia;

use Illuminate\Database\Eloquent\Model;

/** Quién hace qué un domingo: privilegios del culto o aseo del templo. */
class Rol extends Model
{
    use Concerns\DeLaIglesia;

    public const CON_CAMPO = true;

    protected $table = 'igl_roles';

    protected $guarded = ['id', 'cyber_id'];

    protected $casts = ['fecha' => 'date'];

    public function tareas()
    {
        return $this->hasMany(RolTarea::class)->orderBy('orden')->orderBy('id');
    }
}
