<?php

namespace App\Models\Iglesia;

use Illuminate\Database\Eloquent\Model;

class Asistencia extends Model
{
    use Concerns\DeLaIglesia;

    public const DE_CAMPO = 'nino';

    protected $table = 'igl_asistencias';

    protected $guarded = ['id', 'cyber_id'];

    protected $casts = ['fecha' => 'date', 'presente' => 'boolean', 'biblia' => 'boolean', 'versiculo' => 'boolean'];

    public function nino()
    {
        return $this->belongsTo(Nino::class);
    }

    public function clase()
    {
        return $this->belongsTo(Clase::class);
    }
}
