<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Punto de venta: precio por mayor desde cierta cantidad y fecha de vencimiento del producto. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['precio_mayor' => fn (Blueprint $t) => $t->decimal('precio_mayor', 14, 2)->nullable(), 'mayor_desde' => fn (Blueprint $t) => $t->decimal('mayor_desde', 12, 2)->nullable(), 'vence_en' => fn (Blueprint $t) => $t->date('vence_en')->nullable()] as $c => $f) {
            if (!Schema::hasColumn('pos_productos', $c)) {
                Schema::table('pos_productos', $f);
            }
        }
    }

    public function down(): void
    {
        foreach (['precio_mayor', 'mayor_desde', 'vence_en'] as $c) {
            if (Schema::hasColumn('pos_productos', $c)) {
                Schema::table('pos_productos', fn (Blueprint $t) => $t->dropColumn($c));
            }
        }
    }
};
