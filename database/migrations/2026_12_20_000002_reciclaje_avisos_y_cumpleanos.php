<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Reciclaje: resumen del día por WhatsApp al jefe y módulo de cumpleaños.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rec_perfiles', function (Blueprint $t) {
            $t->boolean('aviso_activo')->default(false);      // enviar el resumen cada tarde
            $t->string('aviso_hora', 5)->default('17:00');
            $t->json('aviso_destinos')->nullable();           // [{nombre, telefono}]
            $t->boolean('aviso_sin_movimiento')->default(false); // enviarlo aunque no haya pasado nada
            $t->json('aviso_incluir')->nullable();            // qué mensajes de «Mensajes / SMS» van: resumen, pichingas, solventes
            $t->date('aviso_ultimo')->nullable();
            $t->boolean('cumple_activo')->default(false);     // felicitar solo
            $t->string('cumple_hora', 5)->default('08:00');
            $t->text('cumple_mensaje')->nullable();           // texto para SMS / copiar
            $t->boolean('cumple_avisar_jefe')->default(true); // incluir cumpleaños en el resumen
            $t->date('cumple_ultimo')->nullable();
        });
        Schema::table('rec_personal', fn (Blueprint $t) => $t->date('fecha_nacimiento')->nullable());
        Schema::table('rec_cliente_contactos', fn (Blueprint $t) => $t->date('fecha_nacimiento')->nullable());
        Schema::create('rec_avisos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cyber_id')->constrained('cybers')->cascadeOnDelete();
            $t->string('tipo', 20);                 // resumen | cumple
            $t->date('fecha');
            $t->string('referencia', 60)->nullable(); // personal:5 / contacto:9
            $t->string('nombre')->nullable();
            $t->string('telefono', 30)->nullable();
            $t->string('canal', 20)->default('whatsapp');
            $t->string('estado', 20)->default('pendiente'); // enviado | fallido | omitido
            $t->text('detalle')->nullable();
            $t->foreignId('mensaje_id')->nullable()->constrained('whatsapp_mensajes')->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['cyber_id', 'tipo', 'fecha']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rec_avisos');
        Schema::table('rec_cliente_contactos', fn (Blueprint $t) => $t->dropColumn('fecha_nacimiento'));
        Schema::table('rec_personal', fn (Blueprint $t) => $t->dropColumn('fecha_nacimiento'));
        Schema::table('rec_perfiles', fn (Blueprint $t) => $t->dropColumn(['aviso_activo', 'aviso_hora', 'aviso_destinos', 'aviso_sin_movimiento', 'aviso_incluir', 'aviso_ultimo',
            'cumple_activo', 'cumple_hora', 'cumple_mensaje', 'cumple_avisar_jefe', 'cumple_ultimo']));
    }
};
