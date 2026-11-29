<?php

use App\Models\Cliente;
use App\Models\TelegramCvAcceso;
use App\Models\TelegramCvCuenta;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ViewErrorBag;

// HTML real de Blade para las pruebas del navegador. Base efímera; no conecta con Telegram.
require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'database.connections.sqlite.url' => null, 'cache.default' => 'array', 'session.driver' => 'array', 'app.url' => 'http://qr.example.test', 'app.key' => 'base64:'.base64_encode(str_repeat('x', 32))]);
DB::purge('sqlite');
Artisan::call('migrate', ['--force' => true]);
URL::forceRootUrl('http://qr.example.test');
URL::forceScheme('http');
$u = User::create(['usuario' => 'QR-BROWSER', 'name' => 'Prueba QR', 'email' => 'qr@example.test', 'rol' => 'admin', 'activo' => true, 'password' => 'Prueba123456']);
Auth::guard()->setUser($u);
$c = TelegramCvCuenta::sistema();
$c->update(['api_id' => 12345, 'api_hash' => str_repeat('a', 32), 'estado' => 'qr']);
$a = new TelegramCvAcceso(['telegram_cuenta_id' => $c->id, 'user_id' => $u->id, 'revision' => $c->revision, 'estado' => 'en_cola', 'expira_en' => now()->addMinutes(5)]);
$a->id = '00000000-0000-4000-8000-000000000123';
$a->save();
View::share('errors', new ViewErrorBag);
if (($argv[1] ?? '') === 'envio') {
    $c->update(['estado' => 'conectada', 'sesion' => str_repeat('s', 100), 'telefono' => '+50688887777', 'telegram_id' => '700001']);
    $persona = Cliente::create(['user_id' => $u->id, 'primer_nombre' => 'Ana', 'primer_apellido' => 'Prueba', 'activo' => true]);
    echo view('telegram-cv.crear', ['cuenta' => $c->fresh(), 'clientes' => collect([$persona])])->render();
    exit;
}
echo view('telegram-cv.cuenta', ['cuenta' => $c->fresh(), 'qr' => $a])->render();
