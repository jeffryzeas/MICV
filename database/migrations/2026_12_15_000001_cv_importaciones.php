<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // CV importados desde PDF o imagen. Los que no se pudieron guardar solos quedan «por revisar».
        Schema::create('cv_importaciones', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('cyber_id')->nullable()->constrained()->nullOnDelete();
            $t->string('archivo', 200);
            $t->string('estado', 20)->index(); // creado | existia | revisar
            $t->string('nombre', 200)->nullable();
            $t->foreignId('cliente_id')->nullable()->constrained()->nullOnDelete();
            $t->longText('datos')->nullable(); // cifrado
            $t->string('foto')->nullable();
            $t->text('faltan')->nullable(); // JSON con lo que falta
            $t->string('metodo', 10)->default('texto'); // texto | ocr
            $t->timestamp('atendida_en')->nullable();
            $t->timestamps();
            $t->index(['user_id', 'estado']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cv_importaciones');
    }
};
