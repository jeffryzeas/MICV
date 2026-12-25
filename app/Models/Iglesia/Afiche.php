<?php

namespace App\Models\Iglesia;

use Illuminate\Database\Eloquent\Model;

class Afiche extends Model
{
    use Concerns\DeLaIglesia;

    public const CON_CAMPO = true;

    protected $table = 'igl_afiches';

    protected $guarded = ['id', 'cyber_id'];

    protected $casts = ['datos' => 'array'];
}
