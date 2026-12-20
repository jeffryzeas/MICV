<?php

namespace App\Models\Reciclaje;

use App\Models\Reciclaje\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class Pintura extends Model
{
    use Concerns\DelNegocio; // cada recicladora ve solo sus datos
    protected $table = 'rec_pinturas';

    use Auditable;

    protected $guarded = [];
    protected $casts = [
        'cubetas_total' => 'decimal:2',
        'alerta_minima' => 'decimal:2',
    ];

    public function gastos()
    {
        return $this->hasMany(PinturaGasto::class)->orderBy('fecha');
    }

    public function entradas()
    {
        return $this->hasMany(PinturaEntrada::class)->orderByDesc('fecha');
    }

    public function gastado(): float
    {
        return (float) $this->gastos()->sum('cubetas');
    }

    public function disponible(): float
    {
        return (float) $this->cubetas_total - $this->gastado();
    }

    public function estanonesPintados(): int
    {
        return (int) $this->gastos()->sum('estanones_pintados');
    }

    public function porAgotarse(): bool
    {
        return $this->disponible() <= (float) $this->alerta_minima;
    }
}
