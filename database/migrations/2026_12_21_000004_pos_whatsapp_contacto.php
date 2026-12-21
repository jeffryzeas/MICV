<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** WhatsApp del negocio para pedidos: sale en la ficha del producto que se comparte. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('pos_config', 'whatsapp')) {
            Schema::table('pos_config', fn (Blueprint $t) => $t->string('whatsapp', 40)->nullable()->after('telefono'));
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('pos_config', 'whatsapp')) {
            Schema::table('pos_config', fn (Blueprint $t) => $t->dropColumn('whatsapp'));
        }
    }
};
