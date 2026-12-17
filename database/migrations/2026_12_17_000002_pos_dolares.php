<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Cobro en dólares: tipo de cambio del negocio (compra de US$).
        Schema::table('pos_config', function (Blueprint $t) {
            $t->boolean('usd_activo')->default(true);
            $t->decimal('tasa_usd', 12, 4)->nullable();
            $t->timestamp('tasa_usd_en')->nullable();
        });
        // Cada pago guarda lo que entregó en dólares y la tasa usada; «monto» sigue en moneda local.
        Schema::table('pos_venta_pagos', function (Blueprint $t) {
            $t->string('moneda', 3)->nullable();
            $t->decimal('monto_moneda', 12, 2)->nullable();
            $t->decimal('tasa', 12, 4)->nullable();
        });
        Schema::table('pos_ventas', function (Blueprint $t) {
            $t->decimal('tasa_usd', 12, 4)->nullable();
        });
        // Arqueo: los dólares se cuentan aparte.
        Schema::table('pos_cajas', function (Blueprint $t) {
            $t->decimal('usd_esperado', 12, 2)->nullable();
            $t->decimal('usd_contado', 12, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('pos_cajas', fn (Blueprint $t) => $t->dropColumn(['usd_esperado', 'usd_contado']));
        Schema::table('pos_ventas', fn (Blueprint $t) => $t->dropColumn('tasa_usd'));
        Schema::table('pos_venta_pagos', fn (Blueprint $t) => $t->dropColumn(['moneda', 'monto_moneda', 'tasa']));
        Schema::table('pos_config', fn (Blueprint $t) => $t->dropColumn(['usd_activo', 'tasa_usd', 'tasa_usd_en']));
    }
};
