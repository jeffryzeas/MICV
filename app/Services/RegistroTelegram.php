<?php

namespace App\Services;

use App\Jobs\EnviarCodigoRegistroTelegram;
use App\Models\RegistroPendiente;
use App\Models\TelegramCvCuenta;
use App\Support\Pais;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class RegistroTelegram
{
    public static function huella(string $telefono): string
    {
        return hash_hmac('sha256', $telefono, (string) config('app.key'));
    }

    public static function dividirTelefono(string $telefono): array
    {
        $codigos = array_keys(Pais::telefonos());
        usort($codigos, fn ($a, $b) => strlen($b) <=> strlen($a));
        foreach ($codigos as $c) {
            if (str_starts_with($telefono, $c)) {
                return [$c, substr($telefono, strlen($c))];
            }
        }

        return [null, $telefono];
    }

    public static function disponible(): bool
    {
        return Recaptcha::activo() && (bool) TelegramCvCuenta::where('sistema', true)->first()?->lista();
    }

    public static function limitar(string $telefono): void
    {
        $k = 'registro-tg:'.self::huella($telefono);
        if (RateLimiter::tooManyAttempts($k, 5)) {
            throw ValidationException::withMessages(['telefono_telegram' => 'Este número ya recibió varios códigos. Espere antes de solicitar otro.']);
        }
        if (RateLimiter::tooManyAttempts('registro-tg-global', 100)) {
            throw ValidationException::withMessages(['telefono_telegram' => 'La verificación por Telegram está ocupada. Elija correo o inténtelo más tarde.']);
        }
        RateLimiter::hit($k, 3600);
        RateLimiter::hit('registro-tg-global', 3600);
    }

    public function enviar(RegistroPendiente $p, string $codigo): array
    {
        if (! self::disponible()) {
            return ['aviso_correo' => 'La verificación por Telegram no está disponible. Elija correo electrónico o contacte a la administración.'];
        }
        self::limitar($p->datos['telefono_telegram']);
        $c = TelegramCvCuenta::where('sistema', true)->firstOrFail();
        $p->update(['entrega_estado' => 'en_cola', 'entrega_error' => null]);
        try {
            EnviarCodigoRegistroTelegram::dispatch($p->id, $p->entrega_revision, $c->revision, $codigo);
        } catch (\Throwable) {
            $p->update(['entrega_estado' => 'error', 'entrega_error' => 'No se pudo iniciar el envío del código.']);

            return ['aviso_correo' => 'No se pudo iniciar el envío del código por Telegram.'];
        }

        return ['mensaje' => 'Su código se enviará al número de Telegram indicado. Puede seguir el estado en esta página.'];
    }
}
