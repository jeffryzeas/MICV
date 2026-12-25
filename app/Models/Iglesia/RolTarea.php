<?php

namespace App\Models\Iglesia;

use Illuminate\Database\Eloquent\Model;

class RolTarea extends Model
{
    protected $table = 'igl_rol_tareas';

    protected $guarded = ['id'];

    public $timestamps = false;

    public function rol()
    {
        return $this->belongsTo(Rol::class);
    }

    public function miembro()
    {
        return $this->belongsTo(Miembro::class)->withTrashed();
    }

    public function quien(): string
    {
        return $this->miembro?->nombreCompleto() ?: (string) $this->nombre;
    }
}
