<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// País de nacimiento: el lugar de nacimiento ya no se toma del país del documento
// (un nicaragüense con DIMEX de Costa Rica nació en Nicaragua, no en Costa Rica).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clientes', function (Blueprint $t) {
            $t->string('pais_nacimiento', 2)->nullable()->after('fecha_nacimiento');
        });
        // Fichas existentes: se deduce del documento nacional o de la nacionalidad.
        \App\Models\Cliente::query()->select(['id', 'pais', 'tipo_documento', 'numero_documento', 'nacionalidad'])
            ->chunkById(500, function ($filas) {
                foreach ($filas as $c) {
                    $p = $c->paisNacimientoDeducido();
                    if ($p) {
                        \Illuminate\Support\Facades\DB::table('clientes')->where('id', $c->id)->update(['pais_nacimiento' => $p]);
                    }
                }
            });
    }

    public function down(): void
    {
        Schema::table('clientes', function (Blueprint $t) {
            $t->dropColumn('pais_nacimiento');
        });
    }
};
