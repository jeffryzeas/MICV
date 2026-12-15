<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Conexión con la API oficial de WhatsApp (Cloud API de Meta). Una sola cuenta: la del administrador.
        Schema::create('whatsapp_cuenta', function (Blueprint $t) {
            $t->id();
            $t->string('app_id', 40)->nullable();
            $t->text('app_secret')->nullable();       // cifrado
            $t->string('config_id', 40)->nullable();  // configuración de «Embedded Signup»
            $t->string('version', 10)->default('v26.0');
            $t->string('waba_id', 40)->nullable();
            $t->string('phone_number_id', 40)->nullable();
            $t->string('business_id', 40)->nullable();
            $t->text('token')->nullable();            // cifrado
            $t->timestamp('token_vence')->nullable();
            $t->text('pin')->nullable();              // cifrado: verificación en dos pasos del número
            $t->string('numero', 40)->nullable();     // como lo muestra Meta: +506 8888 8888
            $t->string('nombre_verificado', 150)->nullable();
            $t->string('calidad', 20)->nullable();
            $t->string('limite_mensajes', 40)->nullable();
            $t->string('verify_token', 80);
            $t->string('metodo', 20)->nullable();     // meta | manual
            $t->timestamp('conectado_en')->nullable();
            $t->timestamp('webhook_recibido_en')->nullable();
            $t->text('ultimo_error')->nullable();
            $t->unsignedInteger('limite_diario')->default(150); // tope propio de envíos que inicia el negocio
            $t->timestamps();
        });

        Schema::create('whatsapp_contactos', function (Blueprint $t) {
            $t->id();
            $t->string('wa_id', 25)->unique();        // número en formato internacional sin «+»
            $t->foreignId('cliente_id')->nullable()->constrained()->nullOnDelete();
            $t->string('nombre_perfil', 150)->nullable();
            $t->timestamp('ultimo_entrante_en')->nullable(); // abre la ventana de 24 h
            $t->timestamp('ultimo_mensaje_en')->nullable()->index();
            $t->unsignedInteger('no_leidos')->default(0);
            $t->boolean('no_contactar')->default(false);
            $t->timestamps();
        });

        Schema::create('whatsapp_plantillas', function (Blueprint $t) {
            $t->id();
            $t->string('meta_id', 40)->nullable()->unique();
            $t->string('nombre', 120);
            $t->string('idioma', 10)->default('es');
            $t->string('categoria', 20);              // UTILITY | MARKETING | AUTHENTICATION
            $t->string('estado', 20)->default('PENDING');
            $t->string('encabezado', 10)->default('NONE'); // NONE | TEXT | DOCUMENT | IMAGE
            $t->string('encabezado_texto', 60)->nullable();
            $t->text('cuerpo');
            $t->string('pie', 60)->nullable();
            $t->json('botones')->nullable();
            $t->json('variables')->nullable();        // {1: "primer_nombre", 2: "libre", …}
            $t->string('motivo', 500)->nullable();
            $t->timestamps();
            $t->unique(['nombre', 'idioma']);
        });

        Schema::create('whatsapp_mensajes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('contacto_id')->constrained('whatsapp_contactos')->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('plantilla_id')->nullable()->constrained('whatsapp_plantillas')->nullOnDelete();
            $t->string('direccion', 3);               // in | out
            $t->string('tipo', 20)->default('text');
            $t->longText('cuerpo')->nullable();       // cifrado
            $t->longText('datos')->nullable();        // cifrado: parámetros, archivo, respuesta a…
            $t->string('wamid', 191)->nullable()->unique();
            $t->string('estado', 15)->default('pendiente')->index(); // programado | pendiente | enviado | entregado | leido | fallido | recibido | cancelado
            $t->string('error', 500)->nullable();
            $t->timestamp('programado_para')->nullable()->index();
            $t->timestamp('enviado_en')->nullable();
            $t->string('archivo')->nullable();        // ruta local (disco privado)
            $t->string('archivo_nombre', 200)->nullable();
            $t->string('archivo_mime', 100)->nullable();
            $t->timestamps();
            $t->index(['contacto_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_mensajes');
        Schema::dropIfExists('whatsapp_plantillas');
        Schema::dropIfExists('whatsapp_contactos');
        Schema::dropIfExists('whatsapp_cuenta');
    }
};
