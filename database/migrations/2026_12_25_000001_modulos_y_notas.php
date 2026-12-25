<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Módulos por cliente, módulos nuevos de negocio (notas, PDF y NASA pasan a poder quitarse) y tabla de notas. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('users', 'modulos_cliente')) {
            Schema::table('users', fn (Blueprint $t) => $t->json('modulos_cliente')->nullable());
        }
        // Los negocios que ya elegían módulos no pierden nada: PDF y NASA los tenían por permiso; Notas es nuevo.
        foreach (DB::table('cybers')->whereNotNull('modulos')->get(['id', 'modulos']) as $c) {
            $m = json_decode((string) $c->modulos, true);
            if (is_array($m)) {
                DB::table('cybers')->where('id', $c->id)->update(['modulos' => json_encode(array_values(array_unique([...$m, 'notas', 'pdf', 'nasa'])))]);
            }
        }
        // Quien ya tenía permisos elegidos recibe el de Notas (son privadas de cada usuario).
        foreach (DB::table('users')->where('rol', 'cyber')->whereNotNull('permisos')->get(['id', 'permisos']) as $u) {
            $p = json_decode((string) $u->permisos, true);
            if (is_array($p) && !in_array('notas', $p, true)) {
                DB::table('users')->where('id', $u->id)->update(['permisos' => json_encode([...$p, 'notas'])]);
            }
        }
        if (!Schema::hasTable('notas')) {
            Schema::create('notas', function (Blueprint $t) {
                $t->id();
                $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $t->text('titulo')->nullable();   // cifrado
                $t->longText('texto')->nullable(); // cifrado
                $t->longText('lista')->nullable(); // cifrado: [{t, ok}]
                $t->string('color', 12)->default('blanco');
                $t->string('etiqueta', 40)->nullable();
                $t->boolean('fijada')->default(false);
                $t->boolean('archivada')->default(false);
                $t->dateTime('recordar_en')->nullable();
                $t->dateTime('recordada_en')->nullable();
                $t->softDeletes();
                $t->timestamps();
                $t->index(['user_id', 'archivada', 'fijada'], 'ix_notas_usuario');
                $t->index('recordar_en', 'ix_notas_recordar');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('notas');
        if (Schema::hasColumn('users', 'modulos_cliente')) {
            Schema::table('users', fn (Blueprint $t) => $t->dropColumn('modulos_cliente'));
        }
    }
};
