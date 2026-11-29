<?php

namespace App\Console\Commands;

use App\Models\TelegramCvAcceso;
use App\Models\TelegramCvCuenta;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Process\Process;

class DiagnosticarTelegram extends Command
{
    protected $signature = 'micv:telegram-diagnostico {--python : Comprueba Python y Telethon sin iniciar sesión ni contactar Telegram}';

    protected $description = 'Consulta el estado de vinculación sin mostrar credenciales, números ni tokens QR';

    public function handle(): int
    {
        $ok = true;
        if (! function_exists('proc_open')) {
            $this->error('PHP: proc_open no está disponible.');
            $ok = false;
        }
        $python = config('telegram_cv.python');
        if (! is_string($python) || ! is_executable($python)) {
            $this->error('Python: el ejecutable configurado no está disponible para este usuario. Revise TELEGRAM_CV_PYTHON y los permisos.');
            $ok = false;
        } elseif ($this->option('python') && function_exists('proc_open')) {
            try {
                $p = new Process([$python, '-c', 'import sys, telethon; print(sys.version.split()[0]); print(telethon.__version__)'], base_path(), ['PYTHONDONTWRITEBYTECODE' => '1']);
                $p->setTimeout(10)->mustRun();
                $versiones = preg_split('/\s+/', trim($p->getOutput()));
                if (count($versiones) !== 2 || ! preg_match('/^[0-9.]+$/D', $versiones[0]) || ! preg_match('/^[0-9.a-zA-Z+-]+$/D', $versiones[1])) {
                    throw new \RuntimeException;
                }
                $this->info('Python '.$versiones[0].' · Telethon '.$versiones[1].' disponibles.');
            } catch (\Throwable) {
                $this->error('Python: no se pudo importar Telethon. Ejecute bin/instalar-telegram-cv.sh.');
                $ok = false;
            }
        } else {
            $this->info('Python: ejecutable disponible. Use --python para comprobar Telethon.');
        }
        if (! is_dir(config('telegram_cv.directorio')) || ! is_writable(config('telegram_cv.directorio'))) {
            $this->error('Almacenamiento privado de Telegram: no disponible para escritura. Revise la instalación y el usuario del servicio.');
            $ok = false;
        }
        try {
            if (! Schema::hasTable('telegram_cv_cuentas') || ! Schema::hasTable('telegram_cv_accesos')) {
                $this->error('Faltan las migraciones de Telegram. Actualice el módulo.');

                return self::FAILURE;
            }
            // No firstOrCreate: el diagnóstico no modifica la cuenta ni la sesión.
            $cuenta = TelegramCvCuenta::where('sistema', true)->first();
            if (! $cuenta) {
                $this->warn('Todavía no se ha configurado Telegram del sistema.');

                return $ok ? self::SUCCESS : self::FAILURE;
            }
            $this->line('Estado de la cuenta: '.(in_array($cuenta->estado, ['desconectada', 'codigo', 'clave', 'qr', 'conectada'], true) ? $cuenta->estado : 'desconocido'));
            $a = TelegramCvAcceso::where('telegram_cuenta_id', $cuenta->id)->latest()->first();
            if ($a) {
                $this->line('Última vinculación QR: '.$a->estado);
                if ($a->detalle) {
                    $this->line('Detalle: '.$a->detalle);
                }
                if ($a->estado === 'en_cola' && $a->created_at->lt(now()->subSeconds(30))) {
                    $this->warn('El trabajo no ha iniciado. Compruebe micv-telegram-login y su cola.');
                    $ok = false;
                }
                if (in_array($a->estado, ['generando', 'esperando'], true) && $a->latido_en?->lt(now()->subSeconds(30))) {
                    $this->warn('El capturador QR dejó de actualizar su estado. Genere una nueva vinculación después de revisar el servicio.');
                    $ok = false;
                }
                if (in_array($a->estado, ['en_cola', 'generando', 'esperando'], true) && ! $a->activo()) {
                    $this->warn('Esta vinculación ya venció. Genere un QR nuevo.');
                    $ok = false;
                }
                if ($a->estado === 'error') {
                    $ok = false;
                }
            } else {
                $this->line('No hay solicitudes de vinculación QR.');
            }
            if ($cuenta->estado === 'codigo') {
                $this->line('Hay un código pendiente. En la pantalla de la cuenta puede elegir «Conectar con QR en lugar de código».');
            }
        } catch (\Throwable) {
            $this->error('No se pudo consultar el estado. Revise la base de datos y las migraciones.');

            return self::FAILURE;
        }

        return $ok ? self::SUCCESS : self::FAILURE;
    }
}
