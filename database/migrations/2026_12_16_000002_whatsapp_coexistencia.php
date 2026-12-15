<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Coexistencia: el mismo número sigue en la app WhatsApp Business del celular y también en el sistema.
        Schema::table('whatsapp_cuenta', function (Blueprint $t) {
            $t->boolean('coexistencia')->default(false)->after('metodo');
            $t->timestamp('contactos_sync_en')->nullable()->after('coexistencia');
            $t->timestamp('historial_sync_en')->nullable()->after('contactos_sync_en');
            $t->unsignedTinyInteger('historial_progreso')->nullable()->after('historial_sync_en');
            $t->string('historial_estado', 255)->nullable()->after('historial_progreso');
        });
        Schema::table('whatsapp_contactos', function (Blueprint $t) {
            $t->string('nombre_celular', 150)->nullable()->after('nombre_perfil'); // como lo guardó en los contactos del celular
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_contactos', fn (Blueprint $t) => $t->dropColumn('nombre_celular'));
        Schema::table('whatsapp_cuenta', fn (Blueprint $t) => $t->dropColumn(['coexistencia', 'contactos_sync_en', 'historial_sync_en', 'historial_progreso', 'historial_estado']));
    }
};
