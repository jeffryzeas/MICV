<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Varias fotos por producto (la principal sigue en pos_productos.foto; las demás aquí)
 * y catálogo en línea del negocio con enlace fijo para pedir por WhatsApp.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('pos_producto_fotos')) {
            Schema::create('pos_producto_fotos', function (Blueprint $t) {
                $t->id();
                $t->foreignId('producto_id')->constrained('pos_productos')->cascadeOnDelete();
                $t->string('ruta');
                $t->unsignedSmallInteger('orden')->default(0);
                $t->timestamps();
                $t->index(['producto_id', 'orden']);
            });
        }
        if (!Schema::hasColumn('pos_productos', 'en_catalogo')) {
            Schema::table('pos_productos', fn (Blueprint $t) => $t->boolean('en_catalogo')->default(true));
        }
        if (!Schema::hasColumn('pos_productos', 'descripcion')) {
            Schema::table('pos_productos', fn (Blueprint $t) => $t->string('descripcion', 600)->nullable());
        }
        Schema::table('pos_config', function (Blueprint $t) {
            if (!Schema::hasColumn('pos_config', 'catalogo_activo')) $t->boolean('catalogo_activo')->default(false);
            if (!Schema::hasColumn('pos_config', 'catalogo_slug')) $t->string('catalogo_slug', 80)->nullable()->unique();
            if (!Schema::hasColumn('pos_config', 'catalogo_mensaje')) $t->string('catalogo_mensaje', 300)->nullable();
            if (!Schema::hasColumn('pos_config', 'catalogo_existencias')) $t->boolean('catalogo_existencias')->default(false);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_producto_fotos');
        foreach (['en_catalogo', 'descripcion'] as $c) {
            if (Schema::hasColumn('pos_productos', $c)) Schema::table('pos_productos', fn (Blueprint $t) => $t->dropColumn($c));
        }
        foreach (['catalogo_activo', 'catalogo_slug', 'catalogo_mensaje', 'catalogo_existencias'] as $c) {
            if (Schema::hasColumn('pos_config', $c)) {
                Schema::table('pos_config', function (Blueprint $t) use ($c) {
                    if ($c === 'catalogo_slug') $t->dropUnique(['catalogo_slug']);
                    $t->dropColumn($c);
                });
            }
        }
    }
};
