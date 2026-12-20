<?php

namespace App\Models\Reciclaje;

use Illuminate\Database\Eloquent\Model;

class FirmaConfiguracion extends Model
{
    use Concerns\DelNegocio; // cada recicladora ve solo sus datos
    /** Nombre real creado por la migración. Laravel inferiría firma_configuracions. */
    protected $table = 'rec_firma_configuraciones';

    protected $guarded = [];

    public function personal()
    {
        return $this->belongsTo(Personal::class);
    }

    public static function definiciones(): array
    {
        return [
            'orden' => [
                'titulo' => 'Orden de Trabajo',
                'campos' => [
                    'responsable' => ['label' => 'Responsable del Proceso', 'cargo' => 'responsable_proceso'],
                    'supervisor'  => ['label' => 'Supervisor', 'cargo' => 'supervisor'],
                    'elaboro'     => ['label' => 'Elaboró (Operador)', 'cargo' => 'operador'],
                    'reviso'      => ['label' => 'Revisó (Inspector)', 'cargo' => 'inspector'],
                    'aprobo'      => ['label' => 'Aprobó (Supervisor)', 'cargo' => 'supervisor'],
                ],
            ],
            'despacho' => [
                'titulo' => 'Despacho',
                'campos' => [
                    'firma_reciclaje' => ['label' => 'Reciclaje Envases (Gerente)', 'cargo' => 'gerente'],
                ],
            ],
        ];
    }

    public static function personalId(string $modulo, string $campo): ?int
    {
        return static::where('modulo', $modulo)->where('campo', $campo)->value('personal_id');
    }

    public static function nombre(string $modulo, string $campo): ?string
    {
        $id = static::personalId($modulo, $campo);
        if (!$id) return null;
        return Personal::whereKey($id)->where('activo', true)->value('nombre');
    }


    public static function personaConfigurada(string $modulo, string $campo): ?Personal
    {
        $id = static::personalId($modulo, $campo);
        if (!$id) return null;
        return Personal::whereKey($id)->where('activo', true)->first();
    }
}
