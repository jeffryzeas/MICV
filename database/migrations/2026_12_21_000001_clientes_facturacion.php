<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Negocios «solo punto de venta»: sus clientes son para facturar (no para hacer CV).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clientes', function (Blueprint $t) {
            $t->string('tipo_ficha', 20)->default('cv')->after('id');          // cv | facturacion
            $t->string('tipo_persona', 10)->nullable()->after('tipo_ficha');    // fisica | juridica
            $t->string('nombre_comercial', 150)->nullable()->after('segundo_apellido');
            $t->string('contacto_nombre', 150)->nullable()->after('nombre_comercial');
            $t->index('tipo_ficha');
        });
        // Una empresa no tiene apellidos, su razón social puede ser larga y un cliente puede no dar identificación.
        Schema::table('clientes', function (Blueprint $t) {
            $t->string('primer_nombre', 150)->change();
            $t->string('primer_apellido', 60)->nullable()->change();
            $t->string('tipo_documento', 30)->nullable()->default('cedula')->change(); // un cliente puede no dar identificación
        });
    }

    public function down(): void
    {
        Schema::table('clientes', function (Blueprint $t) {
            $t->dropIndex(['tipo_ficha']);
            $t->dropColumn(['tipo_ficha', 'tipo_persona', 'nombre_comercial', 'contacto_nombre']);
        });
    }
};
