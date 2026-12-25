<?php

namespace App\Models\Iglesia;

use Illuminate\Database\Eloquent\Model;

class Directiva extends Model
{
    use Concerns\DeLaIglesia;

    public const CON_CAMPO = true;

    protected $table = 'igl_directivas';

    protected $guarded = ['id', 'cyber_id'];

    protected $casts = ['desde' => 'date', 'hasta' => 'date', 'activa' => 'boolean'];

    public function integrantes()
    {
        return $this->belongsToMany(Miembro::class, 'igl_directiva_miembros')->withPivot('id', 'cargo', 'orden')->orderByPivot('orden')->orderByPivot('id');
    }

    public function usuarios()
    {
        return $this->hasMany(\App\Models\User::class, 'iglesia_directiva_id');
    }

    public function presidente(): ?Miembro
    {
        return $this->integrantes->first(fn ($m) => str_starts_with(mb_strtolower($m->pivot->cargo), 'president'));
    }

    public function periodo(): string
    {
        return trim(($this->desde?->format('d/m/Y') ?? '').($this->hasta ? ' al '.$this->hasta->format('d/m/Y') : ''));
    }
}
