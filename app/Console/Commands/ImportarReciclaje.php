<?php

namespace App\Console\Commands;

use App\Models\Cyber;
use App\Models\User;
use App\Support\Reciclaje;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Pasa los datos del sistema REI (respaldo .sql de mysqldump) a una recicladora de MiCV.
 *
 *   php artisan reciclaje:importar REI /ruta/rei_respaldo.sql
 *   php artisan reciclaje:importar REI /ruta/rei_respaldo.sql --usuarios --archivos=/ruta/rei/storage/app/public
 *
 * No hace falta crear otra base de datos: el respaldo se lee directamente.
 * Los registros reciben números internos nuevos y todas las relaciones se reconectan.
 */
class ImportarReciclaje extends Command
{
    protected $signature = 'reciclaje:importar
        {negocio : Código del negocio (recicladora) en MiCV}
        {respaldo : Archivo .sql del respaldo de REI (mysqldump)}
        {--usuarios : Crear también los usuarios de REI como personal del negocio (con sus permisos)}
        {--archivos= : Carpeta storage/app/public de REI, para copiar los logos}
        {--prueba : Solo mostrar qué se importaría, sin guardar}';

    protected $description = 'Importa los datos del sistema REI a una recicladora de MiCV';

    /** Tablas en orden (padres antes que hijos) → tabla en MiCV. */
    private const TABLAS = [
        'perfil_negocio' => 'rec_perfiles', 'clientes' => 'rec_clientes', 'cliente_contactos' => 'rec_cliente_contactos', 'proveedores' => 'rec_proveedores',
        'personal' => 'rec_personal', 'transportes' => 'rec_transportes', 'firma_configuraciones' => 'rec_firma_configuraciones',
        'ordenes_trabajo' => 'rec_ordenes_trabajo', 'despachos' => 'rec_despachos', 'certificados' => 'rec_certificados', 'etiquetas' => 'rec_etiquetas',
        'boletas' => 'rec_boletas', 'informes_estanones' => 'rec_informes_estanones', 'informe_estanon_lineas' => 'rec_informe_estanon_lineas',
        'cargas' => 'rec_cargas', 'carga_productos' => 'rec_carga_productos', 'carga_bloques' => 'rec_carga_bloques', 'carga_bloque_items' => 'rec_carga_bloque_items',
        'solventes' => 'rec_solventes', 'solvente_consumos' => 'rec_solvente_consumos', 'pinturas' => 'rec_pinturas', 'pintura_entradas' => 'rec_pintura_entradas',
        'pintura_gastos' => 'rec_pintura_gastos', 'insumos' => 'rec_insumos', 'insumo_movimientos' => 'rec_insumo_movimientos', 'desechos' => 'rec_desechos',
        'pichinga_tipos' => 'rec_pichinga_tipos', 'pichinga_movimientos' => 'rec_pichinga_movimientos', 'auditorias' => 'rec_auditorias',
    ];

    /** Columnas que apuntan a otra tabla de REI (se reconectan con los números nuevos). */
    private const RELACIONES = [
        'cliente_contactos' => ['cliente_id' => 'clientes'],
        'firma_configuraciones' => ['personal_id' => 'personal'],
        'ordenes_trabajo' => ['cliente_id' => 'clientes'],
        'despachos' => ['orden_trabajo_id' => 'ordenes_trabajo', 'cliente_id' => 'clientes', 'cliente_contacto_id' => 'cliente_contactos', 'transporte_id' => 'transportes',
            'firma_adicional_1_personal_id' => 'personal', 'firma_adicional_2_personal_id' => 'personal'],
        'certificados' => ['orden_trabajo_id' => 'ordenes_trabajo', 'cliente_id' => 'clientes', 'recibido_cliente_contacto_id' => 'cliente_contactos'],
        'etiquetas' => ['orden_trabajo_id' => 'ordenes_trabajo'],
        'informes_estanones' => ['proveedor_id' => 'proveedores'],
        'informe_estanon_lineas' => ['informe_estanon_id' => 'informes_estanones', 'boleta_id' => 'boletas'],
        'carga_productos' => ['carga_id' => 'cargas'],
        'carga_bloques' => ['carga_id' => 'cargas'],
        'carga_bloque_items' => ['bloque_id' => 'carga_bloques', 'carga_producto_id' => 'carga_productos'],
        'solvente_consumos' => ['solvente_id' => 'solventes'],
        'pintura_entradas' => ['pintura_id' => 'pinturas'],
        'pintura_gastos' => ['pintura_id' => 'pinturas'],
        'insumo_movimientos' => ['insumo_id' => 'insumos'],
    ];

    /** Columnas con usuarios de REI (se reconectan si se importan los usuarios; si no, quedan vacías). */
    private const USUARIOS = ['cargas' => ['creado_por', 'finalizado_por', 'restaurado_por'], 'carga_bloques' => ['creado_por'], 'carga_bloque_items' => ['creado_por'], 'auditorias' => ['user_id']];

    /** @var array<string, array<int,int>> tabla REI → [id viejo → id nuevo] */
    private array $mapa = [];

    public function handle(): int
    {
        $negocio = Cyber::where('codigo', mb_strtoupper((string) $this->argument('negocio')))->first();
        if (!$negocio) {
            $this->error('No existe un negocio con ese código. Créelo primero en Negocios y actívele los módulos de reciclaje.');

            return self::FAILURE;
        }
        $archivo = (string) $this->argument('respaldo');
        if (!is_file($archivo) || !is_readable($archivo)) {
            $this->error('No se encontró el archivo de respaldo: '.$archivo);

            return self::FAILURE;
        }
        $previos = collect(self::TABLAS)->sum(fn ($t) => DB::table($t)->where('cyber_id', $negocio->id)->count());
        if ($previos > 0 && !$this->option('prueba')) {
            $this->error("{$negocio->nombre} ya tiene {$previos} registros de reciclaje. Para no duplicar, la importación se hace solo una vez sobre una recicladora vacía.");

            return self::FAILURE;
        }

        $this->info('Leyendo el respaldo…');
        $datos = self::leerRespaldo($archivo);
        if (!array_intersect_key($datos, self::TABLAS)) {
            $this->error('El archivo no parece un respaldo de REI (no tiene tablas como boletas, despachos, clientes…).');

            return self::FAILURE;
        }
        foreach (self::TABLAS as $t => $_) {
            if (isset($datos[$t])) {
                $this->line(sprintf('  %-24s %6d', $t, count($datos[$t])));
            }
        }
        if ($this->option('prueba')) {
            $this->info('Prueba: no se guardó nada.');

            return self::SUCCESS;
        }

        Reciclaje::usar($negocio);
        try {
            DB::transaction(function () use ($datos, $negocio) {
                if ($this->option('usuarios')) {
                    $this->importarUsuarios($datos['users'] ?? [], $negocio);
                }
                foreach (self::TABLAS as $t => $destino) {
                    $this->importarTabla($t, $destino, $datos[$t] ?? [], $negocio);
                }
                $this->reconectarBoletas($negocio);
            });
        } finally {
            Reciclaje::usar(null);
        }
        if ($dir = $this->option('archivos')) {
            $this->copiarLogos(rtrim((string) $dir, '/'), $negocio);
        }
        $total = collect($this->mapa)->except('users')->sum(fn ($m) => count($m));
        $this->info("Listo: {$total} registros pasaron a {$negocio->nombre}.");
        if (!array_intersect(array_keys(Reciclaje::MODULOS), (array) $negocio->modulos)) {
            $this->warn('Recuerde activarle los módulos de reciclaje al negocio en Negocios.');
        }

        return self::SUCCESS;
    }

    private function importarTabla(string $tabla, string $destino, array $filas, Cyber $negocio): void
    {
        $columnas = array_flip(\Illuminate\Support\Facades\Schema::getColumnListing($destino));
        $rel = self::RELACIONES[$tabla] ?? [];
        $usuarios = self::USUARIOS[$tabla] ?? [];
        $this->mapa[$tabla] = [];
        foreach ($filas as $f) {
            $viejo = (int) ($f['id'] ?? 0);
            unset($f['id']);
            foreach ($rel as $col => $origen) {
                if (isset($f[$col]) && $f[$col] !== null) {
                    $f[$col] = $this->mapa[$origen][(int) $f[$col]] ?? null;
                }
            }
            foreach ($usuarios as $col) {
                if (array_key_exists($col, $f)) {
                    $f[$col] = $f[$col] !== null ? ($this->mapa['users'][(int) $f[$col]] ?? null) : null;
                }
            }
            if ($tabla === 'perfil_negocio') {
                // Uno por negocio: si ya existe, se completa.
                $f = array_intersect_key($f, $columnas);
                DB::table($destino)->updateOrInsert(['cyber_id' => $negocio->id], $f + ['created_at' => now(), 'updated_at' => now()]);
                continue;
            }
            $f = array_intersect_key($f, $columnas);
            $f['cyber_id'] = $negocio->id;
            $nuevo = DB::table($destino)->insertGetId($f);
            if ($viejo) {
                $this->mapa[$tabla][$viejo] = (int) $nuevo;
            }
        }
    }

    /** Boletas: la referencia del nombre depende del tipo (cliente o proveedor). */
    private function reconectarBoletas(Cyber $negocio): void
    {
        foreach (DB::table('rec_boletas')->where('cyber_id', $negocio->id)->whereNotNull('nombre_referencia_id')->get(['id', 'nombre_tipo', 'nombre_referencia_id']) as $b) {
            $origen = $b->nombre_tipo === 'proveedor' ? 'proveedores' : ($b->nombre_tipo === 'cliente' ? 'clientes' : null);
            DB::table('rec_boletas')->where('id', $b->id)->update(['nombre_referencia_id' => $origen ? ($this->mapa[$origen][(int) $b->nombre_referencia_id] ?? null) : null]);
        }
    }

    /** Usuarios de REI → personal del negocio. El primer administrador de REI queda como encargado si el negocio no tiene. */
    private function importarUsuarios(array $filas, Cyber $negocio): void
    {
        $this->mapa['users'] = [];
        $encargado = User::where('cyber_id', $negocio->id)->where('rol', 'cyber')->whereNull('encargado_id')->orderBy('id')->first();
        foreach ($filas as $f) {
            $usuario = mb_strtoupper(preg_replace('/[^A-Za-z0-9._-]/', '', (string) ($f['username'] ?? '')) ?: 'REI'.$f['id']);
            $existente = User::where('usuario', $usuario)->first();
            if ($existente) {
                if ((int) $existente->cyber_id === (int) $negocio->id) {
                    $this->mapa['users'][(int) $f['id']] = $existente->id;
                } else {
                    $this->warn("  Usuario {$usuario} ya existe en otro negocio: se omite.");
                }
                continue;
            }
            $correo = filter_var($f['email'] ?? '', FILTER_VALIDATE_EMAIL) && !User::where('email', $f['email'])->exists()
                ? $f['email'] : Str::lower($usuario).'@'.Str::lower($negocio->codigo).'.reciclaje.local';
            $esJefe = ($f['role'] ?? '') === 'admin' && !$encargado;
            $permisos = array_values(array_filter(array_map(fn ($p) => Reciclaje::esModulo('rec_'.$p) ? 'rec_'.$p : null, (array) json_decode((string) ($f['permisos'] ?? '[]'), true))));
            $u = new User;
            $u->forceFill([
                'usuario' => $usuario, 'name' => $f['name'] ?: $usuario, 'email' => $correo, 'rol' => 'cyber', 'cyber_id' => $negocio->id,
                'encargado_id' => $esJefe ? null : $encargado?->id, 'permisos' => $esJefe ? null : $permisos, 'activo' => (bool) ($f['activo'] ?? true),
                'email_verified_at' => $f['email_verified_at'] ?? now(),
            ]);
            // La misma contraseña de REI (mismo formato de Laravel).
            $u->setRawAttributes(array_merge($u->getAttributes(), ['password' => (string) $f['password']]));
            $u->save();
            if ($esJefe) {
                $encargado = $u;
            }
            $this->mapa['users'][(int) $f['id']] = $u->id;
            $this->line("  Usuario {$usuario} → ".($esJefe ? 'encargado' : 'personal'));
        }
    }

    private function copiarLogos(string $dir, Cyber $negocio): void
    {
        $perfil = DB::table('rec_perfiles')->where('cyber_id', $negocio->id)->first();
        foreach (['logo', 'logo_pyme'] as $campo) {
            $rel = $perfil?->{$campo};
            if (!$rel || str_contains($rel, '..') || !is_file($dir.'/'.$rel)) {
                continue;
            }
            $destino = 'reciclaje/'.$negocio->id.'/perfil/'.basename($rel);
            Storage::disk('local')->put($destino, (string) file_get_contents($dir.'/'.$rel));
            DB::table('rec_perfiles')->where('cyber_id', $negocio->id)->update([$campo => $destino]);
            $this->line("  Logo copiado: {$campo}");
        }
    }

    /**
     * Lee un respaldo de mysqldump sin necesidad de otra base de datos.
     *
     * @return array<string, array<int, array<string, mixed>>> tabla → filas
     */
    public static function leerRespaldo(string $archivo): array
    {
        $sql = (string) file_get_contents($archivo);
        $columnas = [];
        if (preg_match_all('/CREATE TABLE `(\w+)` \((.*?)\n\)[^;]*;/s', $sql, $m, PREG_SET_ORDER)) {
            foreach ($m as $c) {
                preg_match_all('/^\s*`(\w+)`\s/m', $c[2], $cols);
                $columnas[$c[1]] = $cols[1];
            }
        }
        $datos = [];
        $largo = strlen($sql);
        $pos = 0;
        while (($i = strpos($sql, 'INSERT INTO `', $pos)) !== false) {
            $fin = strpos($sql, '`', $i + 13);
            $tabla = substr($sql, $i + 13, $fin - $i - 13);
            $p = $fin + 1;
            while ($p < $largo && $sql[$p] === ' ') {
                $p++;
            }
            $cols = $columnas[$tabla] ?? [];
            if ($sql[$p] === '(') { // INSERT con lista de columnas
                $cierre = strpos($sql, ')', $p);
                preg_match_all('/`(\w+)`/', substr($sql, $p, $cierre - $p), $mc);
                $cols = $mc[1];
                $p = $cierre + 1;
            }
            $p = stripos($sql, 'VALUES', $p) + 6;
            // Tuplas (...),(...);
            while ($p < $largo) {
                while ($p < $largo && ($sql[$p] === ' ' || $sql[$p] === "\n" || $sql[$p] === "\r" || $sql[$p] === ',')) {
                    $p++;
                }
                if ($sql[$p] === ';') {
                    $p++;
                    break;
                }
                if ($sql[$p] !== '(') {
                    break;
                }
                $p++;
                $fila = [];
                while (true) {
                    while ($sql[$p] === ' ') {
                        $p++;
                    }
                    if ($sql[$p] === "'") {
                        $v = '';
                        $p++;
                        while (true) {
                            $c = $sql[$p];
                            if ($c === '\\') {
                                $s = $sql[$p + 1];
                                $v .= match ($s) { 'n' => "\n", 'r' => "\r", 't' => "\t", '0' => "\0", 'Z' => "\x1a", default => $s };
                                $p += 2;
                            } elseif ($c === "'") {
                                if (($sql[$p + 1] ?? '') === "'") {
                                    $v .= "'";
                                    $p += 2;
                                } else {
                                    $p++;
                                    break;
                                }
                            } else {
                                $v .= $c;
                                $p++;
                            }
                        }
                        $fila[] = $v;
                    } else {
                        $j = $p;
                        while ($sql[$j] !== ',' && $sql[$j] !== ')') {
                            $j++;
                        }
                        $crudo = trim(substr($sql, $p, $j - $p));
                        $fila[] = strtoupper($crudo) === 'NULL' ? null : (is_numeric($crudo) ? $crudo + 0 : $crudo);
                        $p = $j;
                    }
                    if ($sql[$p] === ',') {
                        $p++;

                        continue;
                    }
                    if ($sql[$p] === ')') {
                        $p++;
                        break;
                    }
                }
                $datos[$tabla][] = $cols && count($cols) === count($fila) ? array_combine($cols, $fila) : $fila;
            }
            $pos = $p;
        }

        return $datos;
    }
}
