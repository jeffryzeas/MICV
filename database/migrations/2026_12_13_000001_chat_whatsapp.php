<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Chat al estilo WhatsApp: tipos de mensaje, respuestas, reenvíos, reacciones, palomitas de entregado,
// mensajes temporales, «ver una vez», adjuntos cifrados en reposo y subidas por partes.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('jz_mensajes', function (Blueprint $t) {
            $t->string('tipo', 15)->nullable()->after('texto'); // voz, foto, video, audio, documento, driver, evento
            $t->foreignId('respuesta_id')->nullable()->after('tipo')->constrained('jz_mensajes')->nullOnDelete();
            $t->boolean('reenviado')->default(false);
            $t->longText('meta')->nullable(); // cifrada con APP_KEY (no es JSON legible)
            $t->boolean('una_vez')->default(false);
            $t->timestamp('abierto_en')->nullable();
            $t->timestamp('escuchado_en')->nullable();
            $t->timestamp('expira_en')->nullable()->index();
            $t->text('llave')->nullable(); // llave del adjunto, cifrada con APP_KEY
        });
        Schema::table('jz_chats', function (Blueprint $t) {
            $t->unsignedBigInteger('uno_entregado')->default(0);
            $t->unsignedBigInteger('dos_entregado')->default(0);
            $t->unsignedInteger('temporal_segundos')->nullable();
        });
        Schema::create('jz_reacciones', function (Blueprint $t) {
            $t->id();
            $t->foreignId('mensaje_id')->constrained('jz_mensajes')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->string('emoji', 16);
            $t->timestamps();
            $t->unique(['mensaje_id', 'user_id']);
        });
        Schema::create('jz_subidas', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('chat_id')->constrained('jz_chats')->cascadeOnDelete();
            $t->string('nombre', 200);
            $t->unsignedBigInteger('tamano');
            $t->unsignedBigInteger('recibido')->default(0);
            $t->unsignedInteger('trozos')->default(0);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('jz_subidas');
        Schema::dropIfExists('jz_reacciones');
        Schema::table('jz_chats', fn (Blueprint $t) => $t->dropColumn(['uno_entregado', 'dos_entregado', 'temporal_segundos']));
        Schema::table('jz_mensajes', function (Blueprint $t) {
            $t->dropConstrainedForeignId('respuesta_id');
            $t->dropColumn(['tipo', 'reenviado', 'meta', 'una_vez', 'abierto_en', 'escuchado_en', 'expira_en', 'llave']);
        });
    }
};
