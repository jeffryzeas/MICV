<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Módulos de reciclaje (antes el sistema REI), dentro de MiCV.
 * Cada tabla lleva cyber_id: cada recicladora (negocio) ve solo sus datos.
 * Esquema = el último de REI (migraciones hasta 2026-10-06).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rec_perfiles', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cyber_id')->unique()->constrained('cybers')->cascadeOnDelete(); // un perfil por negocio
            $t->string('nombre')->nullable();
            $t->string('id_pyme')->nullable();
            $t->string('direccion')->nullable();
            $t->string('telefono')->nullable();
            $t->string('email')->nullable();
            $t->text('frase_pdf')->nullable();
            $t->string('color_primario')->default('#0B3C74');
            $t->string('color_secundario')->default('#c9971f');
            $t->string('logo')->nullable();
            $t->string('logo_pyme')->nullable();
            $t->string('recaptcha_site')->nullable();
            $t->string('recaptcha_secret')->nullable();
            $t->timestamps();
        });
        Schema::create('rec_clientes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cyber_id')->constrained('cybers')->cascadeOnDelete(); // negocio dueño
            $t->string('nombre');
            $t->string('contacto')->nullable();
            $t->string('telefono')->nullable();
            $t->string('email')->nullable();
            $t->string('direccion')->nullable();
            $t->text('notas')->nullable();
            $t->boolean('activo')->default(true);
            $t->timestamps();
        });
        Schema::create('rec_cliente_contactos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cyber_id')->constrained('cybers')->cascadeOnDelete(); // negocio dueño
            $t->foreignId('cliente_id')->constrained('rec_clientes')->cascadeOnDelete();
            $t->string('nombre');
            $t->string('cargo')->nullable();
            $t->string('telefono')->nullable();
            $t->string('email')->nullable();
            $t->boolean('es_principal')->default(false);
            $t->boolean('puede_recibir')->default(true);
            $t->boolean('activo')->default(true);
            $t->timestamps();
        });
        Schema::create('rec_proveedores', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cyber_id')->constrained('cybers')->cascadeOnDelete(); // negocio dueño
            $t->string('nombre');
            $t->string('cedula')->nullable();
            $t->string('telefono')->nullable();
            $t->string('email')->nullable();
            $t->string('direccion')->nullable();
            $t->string('tipo')->nullable();
            $t->text('notas')->nullable();
            $t->boolean('activo')->default(true);
            $t->timestamps();
        });
        Schema::create('rec_personal', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cyber_id')->constrained('cybers')->cascadeOnDelete(); // negocio dueño
            $t->string('nombre');
            $t->string('cedula')->nullable();
            $t->string('puesto')->nullable();
            $t->longText('puestos')->nullable();
            $t->string('telefono')->nullable();
            $t->string('email')->nullable();
            $t->boolean('activo')->default(true);
            $t->timestamps();
        });
        Schema::create('rec_transportes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cyber_id')->constrained('cybers')->cascadeOnDelete(); // negocio dueño
            $t->string('transportista');
            $t->string('conductor')->nullable();
            $t->string('placa')->nullable();
            $t->string('vehiculo')->nullable();
            $t->boolean('activo')->default(true);
            $t->timestamps();
        });
        Schema::create('rec_firma_configuraciones', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cyber_id')->constrained('cybers')->cascadeOnDelete(); // negocio dueño
            $t->string('modulo', 40);
            $t->string('campo', 60);
            $t->foreignId('personal_id')->nullable()->constrained('rec_personal')->nullOnDelete();
            $t->timestamps();
            $t->index(['cyber_id', 'modulo']);
        });
        Schema::create('rec_ordenes_trabajo', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cyber_id')->constrained('cybers')->cascadeOnDelete(); // negocio dueño
            $t->string('numero');
            $t->string('codigo')->nullable();
            $t->unsignedInteger('numero_viaje')->nullable();
            $t->unsignedInteger('secuencia')->nullable();
            $t->date('fecha')->nullable();
            $t->foreignId('cliente_id')->nullable()->constrained('rec_clientes')->nullOnDelete();
            $t->string('cliente');
            $t->string('contacto')->nullable();
            $t->string('orden_compra')->nullable();
            $t->string('responsable')->nullable();
            $t->string('supervisor')->nullable();
            $t->string('prioridad', 20)->default('media');
            $t->string('codigo_lote')->nullable();
            $t->string('tipo_envase', 20)->default('metalico');
            $t->string('capacidad')->nullable();
            $t->unsignedInteger('cant_procedencia')->nullable();
            $t->string('cant_procedencia_comentario')->nullable();
            $t->unsignedInteger('cant_procesar')->nullable();
            $t->string('cant_procesar_comentario')->nullable();
            $t->unsignedInteger('cantidad')->nullable();
            $t->string('cantidad_comentario')->nullable();
            $t->longText('cliente_entregar')->nullable();
            $t->longText('servicios')->nullable();
            $t->text('observacion_servicios')->nullable();
            $t->longText('equipos')->nullable();
            $t->time('hora_inicio')->nullable();
            $t->time('hora_fin')->nullable();
            $t->string('presion_aire')->nullable();
            $t->string('pintura')->nullable();
            $t->string('thinner')->nullable();
            $t->longText('desechos')->nullable();
            $t->longText('epp')->nullable();
            $t->string('elaboro')->nullable();
            $t->string('reviso')->nullable();
            $t->string('aprobo')->nullable();
            $t->string('estado', 20)->default('pendiente');
            $t->timestamps();
            $t->unique(['cyber_id', 'numero']); // único dentro de cada negocio
        });
        Schema::create('rec_despachos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cyber_id')->constrained('cybers')->cascadeOnDelete(); // negocio dueño
            $t->string('codigo')->nullable();
            $t->string('numero');
            $t->unsignedInteger('secuencia')->nullable();
            $t->unsignedInteger('numero_viaje')->nullable();
            $t->string('orden_compra')->nullable();
            $t->foreignId('orden_trabajo_id')->nullable()->constrained('rec_ordenes_trabajo')->nullOnDelete();
            $t->date('fecha')->nullable();
            $t->foreignId('cliente_id')->nullable()->constrained('rec_clientes')->nullOnDelete();
            $t->time('hora_salida')->nullable();
            $t->string('factura')->nullable();
            $t->string('cliente')->nullable();
            $t->string('contacto')->nullable();
            $t->string('telefono')->nullable();
            $t->string('direccion_entrega')->nullable();
            $t->foreignId('cliente_contacto_id')->nullable()->constrained('rec_cliente_contactos')->nullOnDelete();
            $t->foreignId('transporte_id')->nullable()->constrained('rec_transportes')->nullOnDelete();
            $t->string('transportista')->nullable();
            $t->string('placa')->nullable();
            $t->string('conductor')->nullable();
            $t->longText('verificacion')->nullable();
            $t->boolean('doc_certificado')->nullable();
            $t->string('firma_reciclaje')->nullable();
            $t->foreignId('firma_adicional_1_personal_id')->nullable()->constrained('rec_personal')->nullOnDelete();
            $t->string('firma_adicional_1_nombre')->nullable();
            $t->string('firma_adicional_1_cargo')->nullable();
            $t->foreignId('firma_adicional_2_personal_id')->nullable()->constrained('rec_personal')->nullOnDelete();
            $t->string('firma_adicional_2_nombre')->nullable();
            $t->string('firma_adicional_2_cargo')->nullable();
            $t->string('firma_cliente')->nullable();
            $t->string('firma_chofer')->nullable();
            $t->string('estado', 20)->default('parcial');
            $t->timestamps();
            $t->unique(['cyber_id', 'numero']); // único dentro de cada negocio
        });
        Schema::create('rec_certificados', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cyber_id')->constrained('cybers')->cascadeOnDelete(); // negocio dueño
            $t->string('codigo')->nullable();
            $t->string('consecutivo');
            $t->unsignedInteger('secuencia')->nullable();
            $t->foreignId('orden_trabajo_id')->nullable()->constrained('rec_ordenes_trabajo')->nullOnDelete();
            $t->foreignId('cliente_id')->nullable()->constrained('rec_clientes')->nullOnDelete();
            $t->string('cliente')->nullable();
            $t->string('lote')->nullable();
            $t->date('fecha_entrega')->nullable();
            $t->string('tipo_envase')->default('Tambor metálico');
            $t->string('capacidad')->default('200 L');
            $t->unsignedInteger('cantidad')->nullable();
            $t->string('cantidad_comentario')->nullable();
            $t->text('declaracion')->nullable();
            $t->string('inspector')->nullable();
            $t->string('gerente')->nullable();
            $t->string('recibido_cliente')->nullable();
            $t->foreignId('recibido_cliente_contacto_id')->nullable()->constrained('rec_cliente_contactos')->nullOnDelete();
            $t->string('estado', 20)->default('pendiente');
            $t->timestamps();
            $t->unique(['cyber_id', 'consecutivo']); // único dentro de cada negocio
        });
        Schema::create('rec_etiquetas', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cyber_id')->constrained('cybers')->cascadeOnDelete(); // negocio dueño
            $t->foreignId('orden_trabajo_id')->nullable()->constrained('rec_ordenes_trabajo')->nullOnDelete();
            $t->date('fecha_entrega')->nullable();
            $t->string('proveedor')->nullable();
            $t->string('empresa')->nullable();
            $t->string('codigo_ot')->nullable();
            $t->string('calibre')->nullable();
            $t->string('numero_lote')->nullable();
            $t->timestamps();
        });
        Schema::create('rec_boletas', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cyber_id')->constrained('cybers')->cascadeOnDelete(); // negocio dueño
            $t->string('numero');
            $t->string('nombre')->nullable();
            $t->string('nombre_tipo', 20)->nullable();
            $t->unsignedBigInteger('nombre_referencia_id')->nullable();
            $t->string('direccion')->nullable();
            $t->date('fecha');
            $t->string('responsable')->nullable();
            $t->string('movimiento', 20)->default('entrada');
            $t->longText('detalles')->nullable();
            $t->string('firma_reciclaje_nombre')->nullable();
            $t->string('firma_reciclaje_cedula')->nullable();
            $t->string('firma_cliente_nombre')->nullable();
            $t->string('firma_cliente_cedula')->nullable();
            $t->text('observaciones')->nullable();
            $t->timestamps();
            $t->unique(['cyber_id', 'numero']); // único dentro de cada negocio
        });
        Schema::create('rec_informes_estanones', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cyber_id')->constrained('cybers')->cascadeOnDelete(); // negocio dueño
            $t->unsignedBigInteger('numero');
            $t->string('codigo', 40);
            $t->date('periodo');
            $t->date('fecha_informe');
            $t->unsignedBigInteger('proveedor_id');
            $t->string('proveedor_nombre');
            $t->string('gerente_nombre')->nullable();
            $t->string('aprobado_nombre')->nullable();
            $t->timestamps();
            $t->unique(['cyber_id', 'numero']); // único dentro de cada negocio
            $t->unique(['cyber_id', 'codigo']); // único dentro de cada negocio
            $t->index(['cyber_id', 'periodo']);
            $t->index(['cyber_id', 'proveedor_id']);
        });
        Schema::create('rec_informe_estanon_lineas', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cyber_id')->constrained('cybers')->cascadeOnDelete(); // negocio dueño
            $t->foreignId('informe_estanon_id')->constrained('rec_informes_estanones')->cascadeOnDelete();
            $t->unsignedBigInteger('boleta_id')->nullable();
            $t->unsignedInteger('detalle_indice')->default(0);
            $t->string('boleta_numero', 40);
            $t->date('boleta_fecha');
            $t->string('tipo_envase');
            $t->unsignedInteger('cantidad')->default(0);
            $t->decimal('peso', 12, 2)->nullable();
            $t->text('comentario_origen')->nullable();
            $t->text('comentario_manual')->nullable();
            $t->timestamps();
        });
        Schema::create('rec_cargas', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cyber_id')->constrained('cybers')->cascadeOnDelete(); // negocio dueño
            $t->string('codigo', 40)->nullable();
            $t->string('titulo', 180);
            $t->date('fecha');
            $t->string('referencia', 180)->nullable();
            $t->text('observaciones')->nullable();
            $t->string('estado', 20)->default('abierta');
            $t->foreignId('creado_por')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('finalizado_at')->nullable();
            $t->foreignId('finalizado_por')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('restaurado_at')->nullable();
            $t->foreignId('restaurado_por')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['cyber_id', 'codigo']); // único dentro de cada negocio
            $t->index(['cyber_id', 'estado']);
        });
        Schema::create('rec_carga_productos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cyber_id')->constrained('cybers')->cascadeOnDelete(); // negocio dueño
            $t->foreignId('carga_id')->constrained('rec_cargas')->cascadeOnDelete();
            $t->string('nombre', 180);
            $t->string('descripcion')->nullable();
            $t->timestamps();
        });
        Schema::create('rec_carga_bloques', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cyber_id')->constrained('cybers')->cascadeOnDelete(); // negocio dueño
            $t->foreignId('carga_id')->constrained('rec_cargas')->cascadeOnDelete();
            $t->unsignedInteger('numero');
            $t->string('observacion')->nullable();
            $t->foreignId('creado_por')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('rec_carga_bloque_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cyber_id')->constrained('cybers')->cascadeOnDelete(); // negocio dueño
            $t->foreignId('bloque_id')->constrained('rec_carga_bloques')->cascadeOnDelete();
            $t->foreignId('carga_producto_id')->nullable()->constrained('rec_carga_productos')->nullOnDelete();
            $t->string('producto_nombre', 180)->nullable();
            $t->unsignedInteger('cantidad');
            $t->string('comentario')->nullable();
            $t->foreignId('creado_por')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('rec_solventes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cyber_id')->constrained('cybers')->cascadeOnDelete(); // negocio dueño
            $t->string('codigo')->nullable();
            $t->string('tipo')->default('thinner');
            $t->string('nombre');
            $t->string('responsable')->nullable();
            $t->string('proposito')->default('lavar');
            $t->decimal('galones_total', 8, 2)->default(55.00);
            $t->decimal('rinde_por_cubeta', 8, 2)->nullable();
            $t->date('fecha_inicio')->nullable();
            $t->string('estado')->default('activo');
            $t->string('saldo_tipo', 20)->nullable();
            $t->date('fecha_finalizado')->nullable();
            $t->timestamps();
            $t->index(['cyber_id', 'estado']);
        });
        Schema::create('rec_solvente_consumos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cyber_id')->constrained('cybers')->cascadeOnDelete(); // negocio dueño
            $t->foreignId('solvente_id')->constrained('rec_solventes')->cascadeOnDelete();
            $t->date('fecha');
            $t->string('persona')->nullable();
            $t->decimal('galones', 8, 2)->default(0.00);
            $t->integer('estanones_lavados')->nullable();
            $t->integer('revisados')->nullable();
            $t->integer('pendientes')->nullable();
            $t->boolean('uso_vario')->default(false);
            $t->string('nota')->nullable();
            $t->timestamps();
        });
        Schema::create('rec_pinturas', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cyber_id')->constrained('cybers')->cascadeOnDelete(); // negocio dueño
            $t->string('codigo')->nullable();
            $t->string('nombre');
            $t->string('color')->nullable();
            $t->decimal('cubetas_total', 8, 2)->default(0.00);
            $t->decimal('alerta_minima', 8, 2)->default(1.00);
            $t->string('estado')->default('activo');
            $t->timestamps();
        });
        Schema::create('rec_pintura_entradas', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cyber_id')->constrained('cybers')->cascadeOnDelete(); // negocio dueño
            $t->foreignId('pintura_id')->constrained('rec_pinturas')->cascadeOnDelete();
            $t->date('fecha');
            $t->decimal('cubetas', 8, 2)->default(0.00);
            $t->string('descripcion')->nullable();
            $t->string('responsable')->nullable();
            $t->timestamps();
        });
        Schema::create('rec_pintura_gastos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cyber_id')->constrained('cybers')->cascadeOnDelete(); // negocio dueño
            $t->foreignId('pintura_id')->constrained('rec_pinturas')->cascadeOnDelete();
            $t->date('fecha');
            $t->decimal('cubetas', 8, 2)->default(0.00);
            $t->decimal('galones_pintura', 8, 2)->nullable();
            $t->decimal('galones_thinner', 8, 2)->nullable();
            $t->integer('estanones_pintados')->nullable();
            $t->string('color')->nullable();
            $t->string('responsable')->nullable();
            $t->string('nota')->nullable();
            $t->timestamps();
        });
        Schema::create('rec_insumos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cyber_id')->constrained('cybers')->cascadeOnDelete(); // negocio dueño
            $t->string('codigo')->nullable();
            $t->string('nombre');
            $t->string('categoria')->default('otro');
            $t->string('unidad')->default('unidad');
            $t->decimal('alerta_minima', 10, 2)->default(0.00);
            $t->string('estado')->default('activo');
            $t->timestamps();
        });
        Schema::create('rec_insumo_movimientos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cyber_id')->constrained('cybers')->cascadeOnDelete(); // negocio dueño
            $t->foreignId('insumo_id')->constrained('rec_insumos')->cascadeOnDelete();
            $t->date('fecha');
            $t->string('tipo');
            $t->decimal('cantidad', 10, 2)->default(0.00);
            $t->string('responsable')->nullable();
            $t->string('nota')->nullable();
            $t->timestamps();
        });
        Schema::create('rec_desechos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cyber_id')->constrained('cybers')->cascadeOnDelete(); // negocio dueño
            $t->date('fecha');
            $t->decimal('peso', 10, 2)->nullable();
            $t->string('origen')->nullable();
            $t->string('tipo_estanon')->nullable();
            $t->string('tipo_residuo')->nullable();
            $t->string('quien_saco')->nullable();
            $t->string('nota')->nullable();
            $t->timestamps();
        });
        Schema::create('rec_pichinga_tipos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cyber_id')->constrained('cybers')->cascadeOnDelete(); // negocio dueño
            $t->string('nombre');
            $t->boolean('activo')->default(true);
            $t->timestamps();
            $t->unique(['cyber_id', 'nombre']); // único dentro de cada negocio
        });
        Schema::create('rec_pichinga_movimientos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cyber_id')->constrained('cybers')->cascadeOnDelete(); // negocio dueño
            $t->date('fecha');
            $t->string('tipo');
            $t->integer('cantidad')->default(0);
            $t->string('movimiento')->default('lavada');
            $t->boolean('cuenta')->default(true);
            $t->string('responsable')->nullable();
            $t->string('nota')->nullable();
            $t->timestamps();
            $t->index(['cyber_id', 'fecha']);
            $t->index(['cyber_id', 'tipo']);
            $t->index(['cyber_id', 'responsable']);
        });
        Schema::create('rec_auditorias', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cyber_id')->constrained('cybers')->cascadeOnDelete(); // negocio dueño
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('usuario')->nullable();
            $t->string('accion');
            $t->string('modulo')->nullable();
            $t->string('referencia')->nullable();
            $t->string('ip')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rec_auditorias');
        Schema::dropIfExists('rec_pichinga_movimientos');
        Schema::dropIfExists('rec_pichinga_tipos');
        Schema::dropIfExists('rec_desechos');
        Schema::dropIfExists('rec_insumo_movimientos');
        Schema::dropIfExists('rec_insumos');
        Schema::dropIfExists('rec_pintura_gastos');
        Schema::dropIfExists('rec_pintura_entradas');
        Schema::dropIfExists('rec_pinturas');
        Schema::dropIfExists('rec_solvente_consumos');
        Schema::dropIfExists('rec_solventes');
        Schema::dropIfExists('rec_carga_bloque_items');
        Schema::dropIfExists('rec_carga_bloques');
        Schema::dropIfExists('rec_carga_productos');
        Schema::dropIfExists('rec_cargas');
        Schema::dropIfExists('rec_informe_estanon_lineas');
        Schema::dropIfExists('rec_informes_estanones');
        Schema::dropIfExists('rec_boletas');
        Schema::dropIfExists('rec_etiquetas');
        Schema::dropIfExists('rec_certificados');
        Schema::dropIfExists('rec_despachos');
        Schema::dropIfExists('rec_ordenes_trabajo');
        Schema::dropIfExists('rec_firma_configuraciones');
        Schema::dropIfExists('rec_transportes');
        Schema::dropIfExists('rec_personal');
        Schema::dropIfExists('rec_proveedores');
        Schema::dropIfExists('rec_cliente_contactos');
        Schema::dropIfExists('rec_clientes');
        Schema::dropIfExists('rec_perfiles');
    }
};
