<?php

namespace App\Models\Iglesia;

use Illuminate\Database\Eloquent\Model;

class Historial extends Model
{
    use Concerns\DeLaIglesia;

    public const DE_CAMPO = 'miembro';

    protected $table = 'igl_historial';

    protected $guarded = ['id', 'cyber_id'];

    protected $casts = ['fecha' => 'date', 'detalle' => 'encrypted'];

    public function miembro()
    {
        return $this->belongsTo(Miembro::class);
    }

    public function autor()
    {
        return $this->belongsTo(\App\Models\User::class, 'user_id');
    }

    public function etiqueta(): string
    {
        return \App\Support\Iglesia::HECHOS[$this->tipo][0] ?? $this->tipo;
    }

    public function icono(): string
    {
        return \App\Support\Iglesia::HECHOS[$this->tipo][1] ?? 'circle';
    }
}
