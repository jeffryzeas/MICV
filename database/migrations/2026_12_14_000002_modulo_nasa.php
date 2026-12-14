<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Módulo NASA: acceso (como Herramientas PDF), llave de api.nasa.gov y favoritos de cada usuario.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('configuracion', function (Blueprint $t) {
            $t->boolean('nasa_negocios')->default(false);
            $t->boolean('nasa_clientes')->default(false);
            $t->text('nasa_api_key')->nullable(); // cifrada con APP_KEY
        });
        Schema::create('nasa_favoritos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('tipo', 20);
            $t->string('ref', 120);
            $t->string('titulo', 250);
            $t->string('imagen', 600)->nullable();
            $t->string('enlace', 600)->nullable();
            $t->json('datos')->nullable();
            $t->timestamps();
            $t->unique(['user_id', 'tipo', 'ref']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nasa_favoritos');
        Schema::table('configuracion', function (Blueprint $t) {
            $t->dropColumn(['nasa_negocios', 'nasa_clientes', 'nasa_api_key']);
        });
    }
};
