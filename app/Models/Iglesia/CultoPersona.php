<?php

namespace App\Models\Iglesia;

use Illuminate\Database\Eloquent\Model;

/** Renglón de una lista; siempre se llega a él por su culto, que ya está limitado a la iglesia. */
class CultoPersona extends Model
{
    protected $table = 'igl_culto_personas';

    protected $guarded = ['id'];

    public $timestamps = false;

    protected $casts = ['presente' => 'boolean'];

    public function culto()
    {
        return $this->belongsTo(Culto::class);
    }

    public function miembro()
    {
        return $this->belongsTo(Miembro::class);
    }

    public function nino()
    {
        return $this->belongsTo(Nino::class);
    }
}
