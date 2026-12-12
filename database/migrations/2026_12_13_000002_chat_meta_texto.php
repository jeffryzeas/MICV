<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// «meta» de los mensajes se guarda cifrada (texto base64), no como JSON:
// MySQL rechaza un texto cifrado en una columna JSON («Invalid JSON text»).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('jz_mensajes', function (Blueprint $t) {
            $t->longText('meta')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('jz_mensajes', function (Blueprint $t) {
            $t->json('meta')->nullable()->change();
        });
    }
};
