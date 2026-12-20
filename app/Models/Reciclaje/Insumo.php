<?php

namespace App\Models\Reciclaje;

use App\Models\Reciclaje\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class Insumo extends Model
{
    use Concerns\DelNegocio; // cada recicladora ve solo sus datos
    protected $table = 'rec_insumos';

    use Auditable;

    protected $guarded = [];
    protected $casts = ['alerta_minima' => 'decimal:2'];

    public function movimientos()
    {
        return $this->hasMany(InsumoMovimiento::class)->orderByDesc('fecha')->orderByDesc('id');
    }

    public static function categorias(): array
    {
        return [
            'trapos'    => 'Trapos',
            'fibra'     => 'Fibra',
            'alambrina' => 'Alambrina',
            'esponja'   => 'Esponja verde',
            'otro'      => 'Otro producto',
        ];
    }

    public static function unidades(): array
    {
        return ['unidad' => 'Unidad', 'kg' => 'Kg', 'tubo' => 'Tubo', 'cubeta' => 'Cubeta', 'galon' => 'Galón'];
    }

    public function entradas(): float
    {
        return (float) $this->movimientos()->where('tipo', 'entrada')->sum('cantidad');
    }

    public function salidas(): float
    {
        return (float) $this->movimientos()->where('tipo', 'salida')->sum('cantidad');
    }

    public function stock(): float
    {
        return $this->entradas() - $this->salidas();
    }

    public function porAgotarse(): bool
    {
        return $this->stock() <= (float) $this->alerta_minima;
    }
}
