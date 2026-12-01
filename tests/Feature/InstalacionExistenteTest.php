<?php

namespace Tests\Feature;

use App\Support\InstalacionEntorno;
use App\Support\InstalacionExistente;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

class InstalacionExistenteTest extends TestCase
{
    private string $raiz;

    private string $base;

    protected function setUp(): void
    {
        parent::setUp();
        $this->raiz = storage_path('framework/testing/proteccion-'.Str::uuid());
        $this->base = $this->raiz.'/produccion.sqlite';
        File::ensureDirectoryExists($this->raiz.'/database/migrations');
        File::ensureDirectoryExists($this->raiz.'/bootstrap/cache');
        $sqlite = new \SQLite3($this->base);
        $sqlite->exec('CREATE TABLE users(id INTEGER PRIMARY KEY,nombre TEXT); INSERT INTO users VALUES(1,"Conservar cliente"); CREATE TABLE migrations(migration TEXT,batch INTEGER); INSERT INTO migrations VALUES("2026_anterior",1)');
        $sqlite->close();
        file_put_contents($this->raiz.'/.env', 'APP_KEY=base64:'.base64_encode(str_repeat('p', 32))."\nDB_CONNECTION=sqlite\nDB_DATABASE=\"{$this->base}\"\nTELEGRAM_DATO=conservar\n");
        config(['app.key' => InstalacionEntorno::leer($this->raiz)['APP_KEY'], 'database.default' => 'proteccion', 'database.connections.proteccion' => ['driver' => 'sqlite', 'database' => $this->base, 'prefix' => '', 'foreign_key_constraints' => true]]);
    }

    protected function tearDown(): void
    {
        DB::purge('proteccion');
        File::deleteDirectory($this->raiz);
        parent::tearDown();
    }

    public function test_comprobacion_no_altera_configuracion_ni_base_y_lista_solo_migraciones_pendientes(): void
    {
        file_put_contents($this->raiz.'/database/migrations/2026_anterior.php', '<?php');
        file_put_contents($this->raiz.'/database/migrations/2026_nueva.php', '<?php');
        $antes = [hash_file('sha256', $this->base), file_get_contents($this->raiz.'/.env')];
        $estado = (new InstalacionExistente)->verificar($this->raiz);
        $this->assertSame(['2026_nueva'], $estado['pendientes']);
        $this->assertSame('sqlite', $estado['driver']);
        $this->assertSame($antes, [hash_file('sha256', $this->base), file_get_contents($this->raiz.'/.env')]);
        $this->assertSame(1, DB::table('users')->count());
    }

    public function test_no_crea_otra_base_si_la_original_falta(): void
    {
        unlink($this->base);
        try {
            (new InstalacionExistente)->verificar($this->raiz);
            $this->fail();
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('sin crear otra base', $e->getMessage());
        }
        $this->assertFileDoesNotExist($this->base);
    }

    public function test_clave_distinta_bloquea_sin_reescribir_la_original(): void
    {
        $antes = file_get_contents($this->raiz.'/.env');
        config(['app.key' => 'otra-clave']);
        try {
            (new InstalacionExistente)->verificar($this->raiz);
            $this->fail();
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('clave original', $e->getMessage());
        }
        $this->assertSame($antes, file_get_contents($this->raiz.'/.env'));
    }

    public function test_base_equivocada_sin_tablas_de_sistema_no_se_inicializa(): void
    {
        DB::statement('DROP TABLE users');
        $hash = hash_file('sha256', $this->base);
        try {
            (new InstalacionExistente)->verificar($this->raiz);
            $this->fail();
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('no corresponde', $e->getMessage());
        }
        $this->assertSame($hash, hash_file('sha256', $this->base));
    }

    public function test_respaldo_sqlite_es_consistente_privado_y_conserva_datos_y_configuracion(): void
    {
        $config = '<?php return ["configuracion"=>"conservar"];';
        file_put_contents($this->raiz.'/bootstrap/cache/config.php', $config);
        $antes = hash_file('sha256', $this->base);
        $dir = (new InstalacionExistente)->respaldar($this->raiz);
        $copia = new \SQLite3($dir.'/database.sqlite', SQLITE3_OPEN_READONLY);
        $this->assertSame('Conservar cliente', $copia->querySingle('SELECT nombre FROM users WHERE id=1'));
        $copia->close();
        $this->assertSame($antes, hash_file('sha256', $this->base));
        $this->assertSame(file_get_contents($this->raiz.'/.env'), file_get_contents($dir.'/.env'));
        $this->assertSame($config, file_get_contents($dir.'/config.php'));
        $this->assertSame(0700, fileperms($dir) & 0777);
        $this->assertSame(0600, fileperms($dir.'/database.sqlite') & 0777);
        $m = json_decode(file_get_contents($dir.'/verificacion.json'), true);
        $this->assertTrue($m['completo']);
        foreach ($m['sha256'] as $archivo => $hash) {
            $this->assertSame($hash, hash_file('sha256', $dir.'/'.$archivo));
        }
    }

    public function test_respaldo_fallido_no_publica_verificacion_completa(): void
    {
        $p = new class extends InstalacionExistente
        {
            public function verificar(string $r): array
            {
                return ['driver' => 'mysql', 'pendientes' => []];
            }

            protected function mysql(string $s): void
            {
                throw new \RuntimeException('Simulación sin espacio.');
            }
        };
        try {
            $p->respaldar($this->raiz);
            $this->fail();
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('No se ejecutarán migraciones', $e->getMessage());
        }
        $this->assertCount(0, glob($this->raiz.'/storage/app/private/respaldos-instalacion/*/verificacion.json'));
        $this->assertSame(1, DB::table('users')->count());
    }

    public function test_respaldo_mysql_usa_la_cuenta_configurada_sin_contrasena_en_argumentos(): void
    {
        File::ensureDirectoryExists($this->raiz.'/bin');
        $bin = $this->raiz.'/bin/mariadb-dump';
        $log = $this->raiz.'/argumentos';
        file_put_contents($bin, "#!/bin/sh\n[ \"\$MYSQL_PWD\" = 'clave-fixture' ] || exit 4\nprintf '%s\\n' \"\$@\" > ".escapeshellarg($log)."\nfor arg in \"\$@\"; do case \"\$arg\" in --result-file=*) destino=\"\${arg#--result-file=}\";; esac; done\nprintf '%s' '".str_repeat('-- SQL de prueba. ', 20)."' > \"\$destino\"\n");
        chmod($bin, 0700);
        $path = getenv('PATH');
        putenv('PATH='.$this->raiz.'/bin:'.$path);
        DB::purge('proteccion');
        config(['database.connections.proteccion' => ['driver' => 'mysql', 'host' => '127.0.0.1', 'port' => 3306, 'database' => 'produccion', 'username' => 'micv', 'password' => 'clave-fixture', 'prefix' => '']]);
        $p = new class extends InstalacionExistente
        {
            public function verificar(string $r): array
            {
                return ['driver' => 'mysql', 'pendientes' => []];
            }
        };
        try {
            $dir = $p->respaldar($this->raiz);
            $llamada = file_get_contents($log);
            $this->assertStringContainsString('--user=micv', $llamada);
            $this->assertStringContainsString('--single-transaction', $llamada);
            $this->assertStringNotContainsString('clave-fixture', $llamada);
            $this->assertStringNotContainsString('--user=root', $llamada);
            $this->assertFileExists($dir.'/database.sql');
            $this->assertTrue(json_decode(file_get_contents($dir.'/verificacion.json'), true)['completo']);
            $this->assertSame(0600, fileperms($dir.'/database.sql') & 0777);
        } finally {
            putenv('PATH='.$path);
        }
    }

    public function test_nuevo_no_reemplaza_env_ni_sqlite_existentes_aunque_se_invoque_directamente(): void
    {
        $antes = file_get_contents($this->raiz.'/.env');
        try {
            InstalacionEntorno::configurar($this->raiz, ['nuevo' => true]);
            $this->fail();
        } catch (\RuntimeException) {
        }
        $this->assertSame($antes, file_get_contents($this->raiz.'/.env'));
        unlink($this->raiz.'/.env');
        File::ensureDirectoryExists($this->raiz.'/storage/app/private');
        copy($this->base, $this->raiz.'/storage/app/private/database.sqlite');
        try {
            InstalacionEntorno::configurar($this->raiz, ['nuevo' => true]);
            $this->fail();
        } catch (\RuntimeException) {
        }
        $this->assertFileDoesNotExist($this->raiz.'/.env');
        $this->assertSame(hash_file('sha256', $this->base), hash_file('sha256', $this->raiz.'/storage/app/private/database.sqlite'));
    }
}
