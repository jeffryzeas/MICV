<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Driver: unidad de archivos del administrador, con permisos a usuarios y negocios y enlaces públicos.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('driver_items', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('parent_id')->nullable()->constrained('driver_items')->cascadeOnDelete();
            $t->string('tipo', 10); // carpeta | archivo
            $t->string('nombre', 255);
            $t->string('ext', 20)->nullable();
            $t->string('mime', 150)->nullable();
            $t->string('clase', 20)->nullable(); // imagen, video, audio, pdf, office, texto, comprimido, otro
            $t->unsignedBigInteger('tamano')->default(0);
            $t->unsignedBigInteger('version_id')->nullable();
            $t->string('color', 20)->nullable();
            $t->text('descripcion')->nullable();
            $t->boolean('favorito')->default(false);
            $t->string('vista_estado', 20)->nullable(); // pendiente | procesando | lista | error | no
            $t->json('meta')->nullable();
            $t->timestamp('eliminado_en')->nullable();
            $t->unsignedBigInteger('eliminado_raiz_id')->nullable();
            $t->foreignId('creado_por')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('actualizado_por')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('ultimo_acceso')->nullable();
            $t->timestamps();
            $t->index(['parent_id', 'eliminado_en']);
            $t->index(['owner_id', 'eliminado_en']);
            $t->index('nombre');
        });

        Schema::create('driver_versiones', function (Blueprint $t) {
            $t->id();
            $t->foreignId('item_id')->constrained('driver_items')->cascadeOnDelete();
            $t->unsignedInteger('numero');
            $t->string('ruta', 255);
            $t->unsignedBigInteger('tamano');
            $t->string('mime', 150)->nullable();
            $t->char('hash', 64)->nullable();
            $t->string('nombre', 255);
            $t->string('nota', 255)->nullable();
            $t->foreignId('subido_por')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('created_at')->nullable();
            $t->unique(['item_id', 'numero']);
        });

        Schema::create('driver_permisos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('item_id')->constrained('driver_items')->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $t->foreignId('cyber_id')->nullable()->constrained('cybers')->cascadeOnDelete();
            $t->string('rol', 10)->default('ver'); // ver | editar
            $t->boolean('descargar')->default(true);
            $t->timestamp('vence_en')->nullable();
            $t->foreignId('creado_por')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['item_id', 'user_id']);
            $t->unique(['item_id', 'cyber_id']);
        });

        Schema::create('driver_enlaces', function (Blueprint $t) {
            $t->id();
            $t->foreignId('item_id')->constrained('driver_items')->cascadeOnDelete();
            $t->string('token', 64)->unique();
            $t->string('etiqueta', 120)->nullable();
            $t->string('clave')->nullable();
            $t->timestamp('vence_en')->nullable();
            $t->boolean('descargar')->default(true);
            $t->unsignedInteger('max_descargas')->nullable();
            $t->unsignedInteger('descargas')->default(0);
            $t->unsignedInteger('visitas')->default(0);
            $t->timestamp('ultimo_acceso')->nullable();
            $t->boolean('activo')->default(true);
            $t->foreignId('creado_por')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('driver_eventos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('item_id')->nullable()->constrained('driver_items')->nullOnDelete();
            $t->foreignId('enlace_id')->nullable()->constrained('driver_enlaces')->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('accion', 30);
            $t->string('detalle', 255)->nullable();
            $t->string('ip', 45)->nullable();
            $t->string('agente', 255)->nullable();
            $t->timestamp('created_at')->nullable()->index();
            $t->index(['item_id', 'created_at']);
        });

        Schema::create('driver_subidas', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('parent_id')->nullable()->constrained('driver_items')->cascadeOnDelete();
            $t->foreignId('item_id')->nullable()->constrained('driver_items')->cascadeOnDelete(); // nueva versión de este archivo
            $t->string('nombre', 255);
            $t->unsignedBigInteger('tamano');
            $t->unsignedBigInteger('recibido')->default(0);
            $t->unsignedInteger('trozos')->default(0);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['driver_subidas', 'driver_eventos', 'driver_enlaces', 'driver_permisos', 'driver_versiones', 'driver_items'] as $tabla) {
            Schema::dropIfExists($tabla);
        }
    }
};
