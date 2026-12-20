<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Cumpleaños pasó a MiCV (fichas de CV): se quitan sus columnas de reciclaje.
// «Enviar por API» desde Mensajes / SMS: el aviso guarda los textos que salen al tocar «Ver mensajes».
return new class extends Migration
{
    public function up(): void
    {
        $perfil = array_values(array_filter(['cumple_activo', 'cumple_hora', 'cumple_mensaje', 'cumple_avisar_jefe', 'cumple_ultimo'],
            fn ($c) => Schema::hasColumn('rec_perfiles', $c)));
        if ($perfil) {
            Schema::table('rec_perfiles', fn (Blueprint $t) => $t->dropColumn($perfil));
        }
        foreach (['rec_personal', 'rec_cliente_contactos'] as $tabla) {
            if (Schema::hasColumn($tabla, 'fecha_nacimiento')) {
                Schema::table($tabla, fn (Blueprint $t) => $t->dropColumn('fecha_nacimiento'));
            }
        }
        if (!Schema::hasColumn('rec_avisos', 'textos')) {
            Schema::table('rec_avisos', fn (Blueprint $t) => $t->json('textos')->nullable()->after('detalle'));
        }
    }

    public function down(): void
    {
        Schema::table('rec_avisos', fn (Blueprint $t) => $t->dropColumn('textos'));
        Schema::table('rec_perfiles', function (Blueprint $t) {
            $t->boolean('cumple_activo')->default(false);
            $t->string('cumple_hora', 5)->default('08:00');
            $t->text('cumple_mensaje')->nullable();
            $t->boolean('cumple_avisar_jefe')->default(true);
            $t->date('cumple_ultimo')->nullable();
        });
        Schema::table('rec_personal', fn (Blueprint $t) => $t->date('fecha_nacimiento')->nullable());
        Schema::table('rec_cliente_contactos', fn (Blueprint $t) => $t->date('fecha_nacimiento')->nullable());
    }
};
