<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Las tarjetas creadas antes ponían el lugar de NACIMIENTO como dirección.
// Las que todavía tienen ese texto (no lo cambió nadie a mano) pasan a la dirección real del cliente.
return new class extends Migration
{
    public function up(): void
    {
        DB::table('tarjetas')->join('clientes', 'clientes.id', '=', 'tarjetas.cliente_id')
            ->select('tarjetas.id', 'tarjetas.datos', 'clientes.direccion', 'clientes.municipio_nacimiento', 'clientes.departamento_nacimiento')
            ->orderBy('tarjetas.id')
            ->chunk(200, function ($filas) {
                foreach ($filas as $f) {
                    $datos = json_decode((string) $f->datos, true);
                    if (!is_array($datos)) {
                        continue;
                    }
                    $nacimiento = trim(implode(', ', array_filter([$f->municipio_nacimiento, $f->departamento_nacimiento])));
                    $actual = trim((string) ($datos['direccion'] ?? ''));
                    if ($actual === '' || $nacimiento === '' || $actual !== mb_substr($nacimiento, 0, 100)) {
                        continue;
                    }
                    $datos['direccion'] = mb_substr(trim((string) $f->direccion), 0, 100);
                    DB::table('tarjetas')->where('id', $f->id)->update(['datos' => json_encode($datos, JSON_UNESCAPED_UNICODE)]);
                }
            });
    }

    public function down(): void
    {
    }
};
