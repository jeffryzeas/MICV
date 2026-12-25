<?php

namespace App\Models\Iglesia;

use Illuminate\Database\Eloquent\Model;

class Clase extends Model
{
    use Concerns\DeLaIglesia;

    public const CON_CAMPO = true;

    protected $table = 'igl_clases';

    protected $guarded = ['id', 'cyber_id'];

    protected $casts = ['activa' => 'boolean'];

    protected static function booted(): void
    {
        static::addGlobalScope('maestro', function ($q) {
            if (\App\Support\Iglesia::negocioId() && \App\Support\Iglesia::soloSusClases()) {
                $q->where('igl_clases.maestro_user_id', auth()->id());
            }
        });
    }

    public function maestro()
    {
        return $this->belongsTo(Miembro::class, 'maestro_id')->withTrashed();
    }

    public function maestroUsuario()
    {
        return $this->belongsTo(\App\Models\User::class, 'maestro_user_id');
    }

    public function ninos()
    {
        return $this->hasMany(Nino::class);
    }

    public function edades(): string
    {
        return $this->edad_desde === null && $this->edad_hasta === null ? 'Todas las edades' : ($this->edad_desde ?? 0).' a '.($this->edad_hasta ?? 17).' años';
    }
}
