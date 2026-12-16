<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // CRM: cada conversación con su etapa, etiquetas y notas.
        Schema::table('whatsapp_contactos', function (Blueprint $t) {
            $t->string('etapa', 20)->default('nuevo')->index();
            $t->json('etiquetas')->nullable();
            $t->text('notas')->nullable();          // cifrado
            $t->boolean('fijado')->default(false);
            $t->boolean('archivado')->default(false);
        });

        // CV o tarjeta ofrecidos con «¿Desea recibirlo?»: al tocar «Sí» se envía el documento.
        Schema::create('whatsapp_entregas', function (Blueprint $t) {
            $t->id();
            $t->foreignId('contacto_id')->constrained('whatsapp_contactos')->cascadeOnDelete();
            $t->foreignId('cliente_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('tipo', 10);                 // cv | tarjeta
            $t->json('opciones')->nullable();
            $t->string('token', 40)->unique();
            $t->string('estado', 15)->default('esperando')->index(); // esperando | enviando | enviado | rechazado | vencido | fallido
            $t->foreignId('aviso_id')->nullable()->constrained('whatsapp_mensajes')->nullOnDelete();
            $t->foreignId('documento_id')->nullable()->constrained('whatsapp_mensajes')->nullOnDelete();
            $t->string('error', 500)->nullable();
            $t->timestamp('respondido_en')->nullable();
            $t->timestamps();
        });

        // Respuestas rápidas: se escriben con «/» en el chat.
        Schema::create('whatsapp_respuestas', function (Blueprint $t) {
            $t->id();
            $t->string('atajo', 30)->unique();
            $t->text('texto');
            $t->timestamps();
        });

        Schema::table('whatsapp_cuenta', function (Blueprint $t) {
            $t->boolean('login_whatsapp')->default(true);
        });

        // Número de WhatsApp verificado de cada usuario: para entrar con un código.
        Schema::table('users', function (Blueprint $t) {
            $t->text('whatsapp_telefono')->nullable();   // cifrado
            $t->string('whatsapp_hash', 64)->nullable()->unique();
            $t->timestamp('whatsapp_verificado_en')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->dropUnique(['whatsapp_hash']);
            $t->dropColumn(['whatsapp_telefono', 'whatsapp_hash', 'whatsapp_verificado_en']);
        });
        Schema::table('whatsapp_cuenta', fn (Blueprint $t) => $t->dropColumn('login_whatsapp'));
        Schema::dropIfExists('whatsapp_respuestas');
        Schema::dropIfExists('whatsapp_entregas');
        Schema::table('whatsapp_contactos', function (Blueprint $t) {
            $t->dropIndex(['etapa']);
            $t->dropColumn(['etapa', 'etiquetas', 'notas', 'fijado', 'archivado']);
        });
    }
};
