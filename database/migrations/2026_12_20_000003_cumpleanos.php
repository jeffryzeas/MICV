<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Cumpleaños de las personas de los CV: felicitación por WhatsApp (plantilla) o SMS copiado.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('configuracion', function (Blueprint $t) {
            $t->boolean('cumple_activo')->default(false);   // felicitar solo, por WhatsApp
            $t->string('cumple_hora', 5)->default('08:00'); // hora de Costa Rica
            $t->text('cumple_mensaje')->nullable();         // texto para SMS / copiar
            $t->date('cumple_ultimo')->nullable();
        });
        Schema::create('cumple_felicitaciones', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cliente_id')->constrained('clientes')->cascadeOnDelete();
            $t->unsignedSmallInteger('anio');
            $t->string('telefono', 30)->nullable();
            $t->string('canal', 20)->default('whatsapp');
            $t->string('estado', 20)->default('pendiente'); // enviado | fallido
            $t->text('detalle')->nullable();
            $t->foreignId('mensaje_id')->nullable()->constrained('whatsapp_mensajes')->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['cliente_id', 'anio']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cumple_felicitaciones');
        Schema::table('configuracion', fn (Blueprint $t) => $t->dropColumn(['cumple_activo', 'cumple_hora', 'cumple_mensaje', 'cumple_ultimo']));
    }
};
