<?php

namespace App\Models\Iglesia;

use Illuminate\Database\Eloquent\Model;

class Cargo extends Model
{
    use Concerns\DeLaIglesia;

    public const CON_CAMPO = true;

    protected $table = 'igl_cargos';

    protected $guarded = ['id', 'cyber_id'];

    protected $casts = ['desde' => 'date', 'hasta' => 'date'];

    public function miembro()
    {
        return $this->belongsTo(Miembro::class);
    }

    public function scopeVigentes($q)
    {
        return $q->where(fn ($w) => $w->whereNull('hasta')->orWhere('hasta', '>=', now()->toDateString()));
    }
}
