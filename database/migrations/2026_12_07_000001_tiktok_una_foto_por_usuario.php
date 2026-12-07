<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Una sola foto por usuario de TikTok y cuenta monitoreada.
 *
 * Antes cada foto se guardaba por LIVE + dirección de la imagen. TikTok firma esas direcciones y las
 * cambia a cada rato, así que la misma persona se descargaba una y otra vez. Ahora la foto se identifica
 * por el usuario (autor_clave) y solo se vuelve a descargar cuando la imagen cambia de verdad.
 * Las fotos repetidas que ya existan se limpian con: php artisan micv:tiktok-fotos-unificar
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('tiktok_adjuntos', function (Blueprint $t) {
            $t->char('usuario_clave', 64)->nullable()->after('live_id');
            $t->char('imagen_clave', 64)->nullable()->after('url_sha256');
            $t->boolean('actualizar')->default(false)->after('estado');
            $t->unsignedBigInteger('revisado_ms')->nullable()->after('descargado_ms');
        });

        Schema::table('tiktok_adjuntos', function (Blueprint $t) {
            // La foto ya no pertenece a un LIVE: si se borra ese LIVE, la foto sigue sirviendo a los demás.
            $t->dropForeign(['live_id']);
            $t->dropUnique(['live_id', 'url_sha256']);
        });

        Schema::table('tiktok_adjuntos', function (Blueprint $t) {
            $t->unsignedBigInteger('live_id')->nullable()->change();
            $t->foreign('live_id')->references('id')->on('tiktok_lives')->nullOnDelete();
            $t->unique(['cuenta_id', 'usuario_clave']);
        });
    }

    public function down(): void
    {
        Schema::table('tiktok_adjuntos', function (Blueprint $t) {
            $t->dropUnique(['cuenta_id', 'usuario_clave']);
            $t->dropForeign(['live_id']);
        });
        Schema::table('tiktok_adjuntos', function (Blueprint $t) {
            $t->dropColumn(['usuario_clave', 'imagen_clave', 'actualizar', 'revisado_ms']);
        });
        // Las fotos sin LIVE no tienen lugar en el esquema anterior.
        \Illuminate\Support\Facades\DB::table('tiktok_adjuntos')->whereNull('live_id')->delete();
        Schema::table('tiktok_adjuntos', function (Blueprint $t) {
            $t->unsignedBigInteger('live_id')->nullable(false)->change();
            $t->foreign('live_id')->references('id')->on('tiktok_lives')->cascadeOnDelete();
            $t->unique(['live_id', 'url_sha256']);
        });
    }
};
