<?php

namespace App\Models\Reciclaje;

use App\Models\Reciclaje\Concerns\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Personal extends Model
{
    use Concerns\DelNegocio; // cada recicladora ve solo sus datos
    use Auditable;

    protected $table = 'rec_personal';
    protected $guarded = [];
    protected $casts = [
        'activo' => 'boolean',
        'puestos' => 'array',
        'fecha_nacimiento' => 'date',
    ];

    public static function puestos(): array
    {
        return [
            'operario'             => 'Operario',
            'operador'             => 'Operador',
            'responsable_proceso'  => 'Responsable del Proceso',
            'inspector'            => 'Inspector de Calidad',
            'supervisor'           => 'Supervisor de Producción',
            'chofer'               => 'Chofer',
            'gerente'              => 'Gerente General',
        ];
    }

    public function cargos(): array
    {
        $cargos = array_values(array_filter($this->puestos ?? []));
        if (!$cargos && $this->puesto && $this->puesto !== 'receptor') {
            $cargos[] = $this->puesto;
        }
        return array_values(array_unique($cargos));
    }

    public function tieneCargo(string $cargo): bool
    {
        return in_array($cargo, $this->cargos(), true);
    }

    public function scopeConCargo(Builder $query, string $cargo): Builder
    {
        return $query->where(function ($q) use ($cargo) {
            $q->whereJsonContains('puestos', $cargo)
                ->orWhere(function ($legacy) use ($cargo) {
                    $legacy->whereNull('puestos')->where('puesto', $cargo);
                });
        });
    }

    public function cargosTexto(): string
    {
        $catalogo = static::puestos();
        $textos = array_map(fn ($c) => $catalogo[$c] ?? $c, $this->cargos());
        return $textos ? implode(' · ', $textos) : 'Sin cargos asignados';
    }
}
