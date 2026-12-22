<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Índices para que el sistema aguante muchos negocios: listas y reportes por negocio y fecha,
 * y búsquedas de clientes por documento, teléfono o correo. Solo se crean si faltan.
 */
return new class extends Migration
{
    /** tabla => [[columnas], ...] */
    private const INDICES = [
        'pos_compras' => [['cyber_id', 'fecha']],
        'pos_movimientos' => [['cyber_id', 'created_at']],
        'pos_cuenta_movimientos' => [['cyber_id', 'created_at']],
        'pos_productos' => [['cyber_id', 'nombre'], ['cyber_id', 'en_catalogo', 'activo']],
        'pos_ventas' => [['cyber_id', 'estado', 'created_at']],
        'pos_cajas' => [['cyber_id', 'created_at']],
        'cliente_cyber' => [['cyber_id', 'created_at']],
        'clientes' => [['numero_documento'], ['telefono'], ['correo'], ['tipo_persona']],
        'rec_boletas' => [['cyber_id', 'fecha']],
        'rec_cargas' => [['cyber_id', 'fecha']],
        'rec_despachos' => [['cyber_id', 'fecha']],
        'rec_ordenes_trabajo' => [['cyber_id', 'fecha']],
        'rec_desechos' => [['cyber_id', 'fecha']],
        'rec_insumo_movimientos' => [['cyber_id', 'fecha']],
        'rec_pintura_entradas' => [['cyber_id', 'fecha']],
        'rec_pintura_gastos' => [['cyber_id', 'fecha']],
        'rec_solvente_consumos' => [['cyber_id', 'fecha']],
        'rec_avisos' => [['cyber_id', 'fecha']],
        'rec_auditorias' => [['cyber_id', 'created_at']],
        'cv_importaciones' => [['cyber_id', 'created_at']],
    ];

    private function nombre(string $tabla, array $cols): string
    {
        return substr('ix_'.$tabla.'_'.implode('_', $cols), 0, 60);
    }

    public function up(): void
    {
        foreach (self::INDICES as $tabla => $lista) {
            if (!Schema::hasTable($tabla)) continue;
            foreach ($lista as $cols) {
                if (!Schema::hasColumns($tabla, $cols) || Schema::hasIndex($tabla, $cols)) continue;
                Schema::table($tabla, fn (Blueprint $t) => $t->index($cols, $this->nombre($tabla, $cols)));
            }
        }
    }

    public function down(): void
    {
        foreach (self::INDICES as $tabla => $lista) {
            if (!Schema::hasTable($tabla)) continue;
            foreach ($lista as $cols) {
                $n = $this->nombre($tabla, $cols);
                if (Schema::hasIndex($tabla, $n)) Schema::table($tabla, fn (Blueprint $t) => $t->dropIndex($n));
            }
        }
    }
};
