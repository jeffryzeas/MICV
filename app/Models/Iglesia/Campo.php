<?php

namespace App\Models\Iglesia;

use Illuminate\Database\Eloquent\Model;

class Campo extends Model
{
    use Concerns\DeLaIglesia;

    protected $table = 'igl_campos';

    protected $guarded = ['id', 'cyber_id'];

    protected $casts = ['fundado_en' => 'date', 'activo' => 'boolean'];

    protected static function booted(): void
    {
        static::addGlobalScope('mi_campo', function ($q) {
            if ($c = \App\Support\Iglesia::campoFijo()) {
                $q->whereKey($c);
            }
        });
    }

    public function obrero()
    {
        return $this->belongsTo(Miembro::class, 'obrero_id')->withTrashed();
    }

    public function miembros()
    {
        return $this->hasMany(Miembro::class);
    }

    public function directivas()
    {
        return $this->hasMany(Directiva::class);
    }

    public function usuarios()
    {
        return $this->hasMany(\App\Models\User::class, 'iglesia_campo_id');
    }

    public function lugar(): string
    {
        return implode(', ', array_filter([$this->direccion, $this->municipio, $this->departamento]));
    }
}
