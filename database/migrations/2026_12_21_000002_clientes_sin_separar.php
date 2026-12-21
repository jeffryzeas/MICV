<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Los clientes de los negocios «solo POS» son los mismos clientes de MiCV: no se separan por «tipo de ficha».
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('clientes', 'tipo_ficha')) {
            Schema::table('clientes', function (Blueprint $t) {
                $t->dropIndex(['tipo_ficha']);
                $t->dropColumn('tipo_ficha');
            });
        }
    }

    public function down(): void
    {
        Schema::table('clientes', function (Blueprint $t) {
            $t->string('tipo_ficha', 20)->default('cv')->after('id');
            $t->index('tipo_ficha');
        });
    }
};
