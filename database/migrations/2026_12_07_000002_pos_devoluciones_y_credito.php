<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * POS etapa 2: devoluciones parciales con nota de crédito y cuentas por cobrar (crédito / fiado).
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('pos_ventas', function (Blueprint $t) {
            $t->decimal('devuelto', 14, 2)->default(0)->after('costo_total');
        });
        Schema::table('pos_venta_items', function (Blueprint $t) {
            $t->decimal('devuelto', 12, 3)->default(0)->after('cantidad');
        });
        Schema::table('pos_config', function (Blueprint $t) {
            $t->string('prefijo_nota', 10)->default('NC-');
            $t->unsignedInteger('siguiente_nota')->default(1);
            $t->unsignedInteger('siguiente_recibo')->default(1);
            $t->boolean('credito_activo')->default(false);
            // Límite que se asigna a una cuenta nueva. Vacío = sin límite.
            $t->decimal('credito_limite', 14, 2)->nullable();
        });

        Schema::create('pos_devoluciones', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cyber_id')->constrained('cybers')->restrictOnDelete();
            $t->foreignId('venta_id')->constrained('pos_ventas')->restrictOnDelete();
            $t->foreignId('caja_id')->nullable()->constrained('pos_cajas')->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('cliente_id')->nullable()->constrained('clientes')->nullOnDelete();
            $t->uuid('clave_operacion')->nullable();
            $t->unsignedInteger('consecutivo');
            $t->string('numero', 20);
            $t->decimal('subtotal', 14, 2);
            $t->decimal('impuesto', 14, 2);
            $t->decimal('total', 14, 2);
            $t->decimal('costo_total', 14, 2)->default(0);
            // efectivo: sale de la caja · saldo: se acredita a la cuenta del cliente · metodo: se reintegra por tarjeta/SINPE fuera del sistema
            $t->string('reembolso', 10);
            $t->string('metodo', 30)->nullable();
            $t->string('motivo', 200);
            $t->timestamps();
            $t->unique(['cyber_id', 'consecutivo']);
            $t->unique(['cyber_id', 'clave_operacion']);
            $t->index(['cyber_id', 'created_at']);
        });

        Schema::create('pos_devolucion_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('devolucion_id')->constrained('pos_devoluciones')->cascadeOnDelete();
            $t->foreignId('venta_item_id')->constrained('pos_venta_items')->restrictOnDelete();
            $t->foreignId('producto_id')->nullable()->constrained('pos_productos')->nullOnDelete();
            $t->string('descripcion', 200);
            $t->decimal('cantidad', 12, 3);
            $t->decimal('precio', 14, 2);
            $t->decimal('impuesto', 14, 2);
            $t->decimal('total', 14, 2);
            $t->decimal('costo', 14, 2)->default(0);
            $t->boolean('repone')->default(true);
        });

        Schema::create('pos_cuentas', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cyber_id')->constrained('cybers')->restrictOnDelete();
            $t->foreignId('cliente_id')->constrained('clientes')->restrictOnDelete();
            // Positivo: el cliente debe. Negativo: tiene saldo a favor.
            $t->decimal('saldo', 14, 2)->default(0);
            $t->decimal('limite', 14, 2)->nullable();
            $t->boolean('activo')->default(true);
            $t->string('notas', 300)->nullable();
            $t->timestamps();
            $t->unique(['cyber_id', 'cliente_id']);
            $t->index(['cyber_id', 'saldo']);
        });

        Schema::create('pos_cuenta_movimientos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cuenta_id')->constrained('pos_cuentas')->cascadeOnDelete();
            $t->foreignId('cyber_id')->constrained('cybers')->restrictOnDelete();
            // cargo (venta a crédito) · abono · nota_credito (devolución) · anulacion (venta anulada) · ajuste
            $t->string('tipo', 15);
            // Suma a la deuda si es positivo; la reduce si es negativo.
            $t->decimal('monto', 14, 2);
            $t->decimal('saldo', 14, 2);
            $t->foreignId('venta_id')->nullable()->constrained('pos_ventas')->nullOnDelete();
            $t->foreignId('devolucion_id')->nullable()->constrained('pos_devoluciones')->nullOnDelete();
            $t->foreignId('caja_id')->nullable()->constrained('pos_cajas')->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('metodo', 30)->nullable();
            $t->string('numero', 20)->nullable();
            $t->string('referencia', 60)->nullable();
            $t->string('notas', 200)->nullable();
            $t->uuid('clave_operacion')->nullable();
            $t->timestamps();
            $t->unique(['cyber_id', 'clave_operacion']);
            $t->index(['cuenta_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_cuenta_movimientos');
        Schema::dropIfExists('pos_cuentas');
        Schema::dropIfExists('pos_devolucion_items');
        Schema::dropIfExists('pos_devoluciones');
        Schema::table('pos_config', fn (Blueprint $t) => $t->dropColumn(['prefijo_nota', 'siguiente_nota', 'siguiente_recibo', 'credito_activo', 'credito_limite']));
        Schema::table('pos_venta_items', fn (Blueprint $t) => $t->dropColumn('devuelto'));
        Schema::table('pos_ventas', fn (Blueprint $t) => $t->dropColumn('devuelto'));
    }
};
