<?php

// Solo se invoca sobre una instalación existente; no aprovisiona una base nueva.
use App\Support\InstalacionExistente;
use Illuminate\Contracts\Console\Kernel;
use Symfony\Component\Process\Process;

$raiz = dirname(__DIR__, 2);
if (! is_file($raiz.'/.env') || ! is_file($raiz.'/vendor/autoload.php')) {
    fwrite(STDERR, "Faltan .env o vendor de la instalación existente. No se hizo ningún cambio.\n");
    exit(1);
}
require $raiz.'/vendor/autoload.php';
try {
    $app = require $raiz.'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    $proteccion = new InstalacionExistente;
    $estado = $proteccion->verificar($raiz);
    switch ($argv[1] ?? '--verificar') {
        case '--verificar': echo json_encode($estado, JSON_THROW_ON_ERROR),PHP_EOL;
            break;
        case '--rutas':foreach ([config('micv.pdf.node_binary'), config('micv.pdf.npm_binary'), config('micv.pdf.chrome_path'), config('tiktok.python'), config('telegram_cv.python')] as $r) {
            echo $r ?? '',PHP_EOL;
        }break;
        case '--migrar':
            if (! $estado['pendientes']) {
                echo "No hay migraciones pendientes. La base se conserva.\n";
                break;
            }
            $respaldo = $proteccion->respaldar($raiz);
            echo 'Respaldo completo verificado: '.$respaldo,PHP_EOL;
            $usuario = $argv[2] ?? 'www-data';
            if (! preg_match('/^[a-z_][a-z0-9_-]*$/D', $usuario) || $usuario === 'root') {
                throw new RuntimeException('Usuario web no válido.');
            }
            $p = new Process(['runuser', '-u', $usuario, '--', PHP_BINARY, $raiz.'/artisan', 'migrate', '--force', '--no-interaction'], $raiz);
            $p->setTimeout(600);
            $p->run();
            if (! $p->isSuccessful()) {
                throw new RuntimeException('La migración no terminó. El respaldo se conserva; revise el registro de Laravel. No se hará una restauración automática.');
            }
            echo $p->getOutput();
            break;
        default:throw new RuntimeException('Opción desconocida.');
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'Se detuvo el modo protegido. '.($e::class === RuntimeException::class ? $e->getMessage() : 'No se pudo comprobar la instalación o la conexión. Revise la configuración original.')."\n");
    exit(1);
}
