<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/** Comprobación y respaldo; nunca crea bases, usuarios SQL ni claves. */
class InstalacionExistente
{
    public function verificar(string $raiz): array
    {
        $e = InstalacionEntorno::leer($raiz);
        if (empty($e['APP_KEY']) || $e['APP_KEY'] !== config('app.key')) {
            throw new \RuntimeException('Falta la clave original o no coincide con la configuración en uso. Restaure su configuración; no se generó otra clave.');
        }
        $conexion = DB::connection();
        $driver = $conexion->getConfig('driver');
        if (! in_array($driver, ['sqlite', 'mysql'], true)) {
            throw new \RuntimeException('El modo protegido admite bases existentes MySQL/MariaDB o SQLite.');
        }
        if ($driver === 'sqlite' && (! is_file($conexion->getConfig('database')) || ! filesize($conexion->getConfig('database')))) {
            throw new \RuntimeException('No se encontró la base SQLite existente. Se detuvo sin crear otra base.');
        }
        $conexion->select('SELECT 1');
        if (! Schema::hasTable('users') || ! Schema::hasTable('migrations')) {
            throw new \RuntimeException('La conexión no corresponde a una instalación reconocida. No se crearán tablas automáticamente.');
        }
        $aplicadas = DB::table('migrations')->pluck('migration')->all();
        $pendientes = array_values(array_diff(array_map(fn ($f) => basename($f, '.php'), glob($raiz.'/database/migrations/*.php')), $aplicadas));

        return ['driver' => $driver, 'pendientes' => $pendientes];
    }

    public function respaldar(string $raiz): string
    {
        $estado = $this->verificar($raiz);
        $dir = $raiz.'/storage/app/private/respaldos-instalacion/'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(5));
        if (! mkdir($dir, 0700, true)) {
            throw new \RuntimeException('No se pudo crear el directorio privado de respaldo.');
        }
        $archivos = [];
        try {
            if (! copy($raiz.'/.env', $dir.'/.env')) {
                throw new \RuntimeException('No se pudo respaldar .env.');
            }
            chmod($dir.'/.env', 0600);
            $archivos[] = '.env';
            if (is_file($raiz.'/bootstrap/cache/config.php')) {
                if (! copy($raiz.'/bootstrap/cache/config.php', $dir.'/config.php')) {
                    throw new \RuntimeException('No se pudo respaldar la configuración en uso.');
                }
                chmod($dir.'/config.php', 0600);
                $archivos[] = 'config.php';
            }
            if ($estado['driver'] === 'sqlite') {
                if (! class_exists(\SQLite3::class)) {
                    throw new \RuntimeException('Se necesita la extensión SQLite3 para crear el respaldo consistente.');
                }
                $origen = new \SQLite3(DB::connection()->getConfig('database'), SQLITE3_OPEN_READONLY);
                $destino = new \SQLite3($dir.'/database.sqlite');
                try {
                    if (! $origen->backup($destino) || $destino->querySingle('PRAGMA integrity_check') !== 'ok') {
                        throw new \RuntimeException('Falló la verificación del respaldo SQLite.');
                    }
                } finally {
                    $destino->close();
                    $origen->close();
                }
                $archivo = 'database.sqlite';
            } else {
                $archivo = 'database.sql';
                $this->mysql($dir.'/'.$archivo.'.part');
                if (! is_file($dir.'/'.$archivo.'.part') || filesize($dir.'/'.$archivo.'.part') < 100 || ! rename($dir.'/'.$archivo.'.part', $dir.'/'.$archivo)) {
                    throw new \RuntimeException('El respaldo MySQL quedó incompleto.');
                }
            }
            chmod($dir.'/'.$archivo, 0600);
            $archivos[] = $archivo;
            $hashes = [];
            foreach ($archivos as $nombre) {
                $hashes[$nombre] = hash_file('sha256', $dir.'/'.$nombre);
            }
            file_put_contents($dir.'/verificacion.json', json_encode(['completo' => true, 'driver' => $estado['driver'], 'sha256' => $hashes], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));
            chmod($dir.'/verificacion.json', 0600);

            return $dir;
        } catch (\Throwable $e) {
            // Se conserva cualquier archivo parcial para diagnóstico, pero nunca
            // se marca como completo ni se continúa con las migraciones.
            throw new \RuntimeException('No se obtuvo un respaldo completo. No se ejecutarán migraciones. '.$e->getMessage(), previous: $e);
        }
    }

    protected function mysql(string $salida): void
    {
        $finder = new ExecutableFinder;
        $bin = $finder->find('mariadb-dump') ?? $finder->find('mysqldump');
        if (! $bin) {
            throw new \RuntimeException('Falta mariadb-dump o mysqldump. Instale el cliente y vuelva a intentar; no se modificó la base.');
        }
        $c = DB::connection()->getConfig();
        $db = $c['database'];
        if (! preg_match('/^[a-zA-Z0-9_][a-zA-Z0-9_$-]{0,63}$/D', $db)) {
            throw new \RuntimeException('El nombre de base requiere un respaldo manual antes de migrar.');
        }
        $args = [$bin, '--no-defaults', '--single-transaction', '--quick', '--hex-blob', '--skip-lock-tables', '--no-tablespaces', '--user='.$c['username'], '--result-file='.$salida];
        if (! empty($c['unix_socket'])) {
            $args[] = '--socket='.$c['unix_socket'];
        } else {
            $args[] = '--host='.($c['host'] ?? '127.0.0.1');
            $args[] = '--port='.($c['port'] ?? 3306);
        }
        foreach (['CA', 'CERT', 'KEY'] as $tipo) {
            $const = 'PDO::MYSQL_ATTR_SSL_'.$tipo;
            if (defined($const) && ! empty($c['options'][constant($const)])) {
                $args[] = '--ssl-'.strtolower($tipo).'='.$c['options'][constant($const)];
            }
        }
        $args[] = $db;
        $p = new Process($args, null, ['MYSQL_PWD' => (string) ($c['password'] ?? '')]);
        $p->setTimeout(600);
        $p->run();
        if (! $p->isSuccessful()) {
            throw new \RuntimeException('El cliente de respaldo MySQL falló. Revise acceso, espacio libre y permisos del usuario de base de datos.');
        }
    }
}
