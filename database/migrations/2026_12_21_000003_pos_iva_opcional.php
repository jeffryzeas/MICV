<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// IVA opcional: apagado para todos; solo se cobra y se muestra si el negocio (o el admin) lo activa.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pos_config', fn (Blueprint $t) => $t->boolean('usa_impuesto')->default(false)->after('impuesto_tasa'));
    }

    public function down(): void
    {
        Schema::table('pos_config', fn (Blueprint $t) => $t->dropColumn('usa_impuesto'));
    }
};
