<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clientes', fn (Blueprint $t) => $t->json('cv_preferencias')->nullable());
        Schema::create('cv_solicitudes', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('cyber_id')->nullable()->constrained()->cascadeOnDelete();
            $t->string('etiqueta', 100);
            $t->string('token_hash', 64)->unique();
            $t->text('token');
            $t->timestamp('vence_en')->index();
            $t->timestamp('revocado_en')->nullable();
            $t->timestamp('recibido_en')->nullable()->index();
            $t->longText('datos')->nullable();
            $t->string('foto')->nullable();
            $t->string('diseno', 40)->nullable();
            $t->string('paleta', 40)->nullable();
            $t->string('idioma', 2)->default('es');
            $t->foreignId('cliente_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('atendida_por')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('atendida_en')->nullable();
            $t->timestamp('descartada_en')->nullable();
            $t->timestamps();
            $t->index(['cyber_id', 'recibido_en']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cv_solicitudes');
        Schema::table('clientes', fn (Blueprint $t) => $t->dropColumn('cv_preferencias'));
    }
};
