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

    public function tipoLegible(): string
    {
        return \App\Support\Iglesia::DIRECTIVAS[$this->tipo] ?? 'Directiva';
    }

    public function periodo(): string
    {
        return trim(($this->desde?->format('d/m/Y') ?? '').($this->hasta ? ' al '.$this->hasta->format('d/m/Y') : ''));
    }
}
