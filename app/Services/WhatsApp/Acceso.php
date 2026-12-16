<?php

namespace App\Services\WhatsApp;

use App\Models\CodigoVerificacion;
use App\Models\User;
use App\Models\WhatsApp\Cuenta;
use App\Models\WhatsApp\Plantilla;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Códigos de acceso por WhatsApp (plantilla de autenticación con el botón «Copiar código»):
 * para verificar el número de cada usuario y después iniciar sesión sin contraseña.
 */
class Acceso
{
    public const MINUTOS = 10;
    public const INTENTOS = 5;
    public const ESPERA = 60; // segundos entre un código y otro

    public function __construct(private Api $api)
    {
    }

    public static function huella(string $waId): string
    {
        return hash_hmac('sha256', 'wa:'.$waId, (string) config('app.key'));
    }

    /** ¿Se puede entrar con WhatsApp? (vinculado, opción activa y plantilla de código aprobada). */
    public static function disponible(): bool
    {
        try {
            if (!Schema::hasTable('whatsapp_cuenta')) {
                return false;
            }
            $c = Cuenta::query()->first();

            return (bool) ($c && $c->conectada() && $c->login_whatsapp && Plantilla::delSistema('codigo'));
        } catch (\Throwable) {
            return false;
        }
    }

    public static function usuarioPorNumero(string $waId): ?User
    {
        return User::where('whatsapp_hash', self::huella($waId))->whereNotNull('whatsapp_verificado_en')->where('activo', true)->first();
    }

    /** Segundos que faltan para poder pedir otro código (0 = ya se puede). */
    public static function espera(User $u, string $tipo): int
    {
        $ultimo = CodigoVerificacion::where('user_id', $u->id)->where('tipo', $tipo)->latest('id')->first();

        return $ultimo ? max(0, self::ESPERA - (int) $ultimo->created_at->diffInSeconds(now())) : 0;
    }

    /** ¿Se pueden mandar códigos por WhatsApp? (vinculado y plantilla de código aprobada). Para verificar registros. */
    public static function puedeEnviarCodigos(): bool
    {
        try {
            if (!Schema::hasTable('whatsapp_cuenta')) {
                return false;
            }
            $c = Cuenta::query()->first();

            return (bool) ($c && $c->conectada() && Plantilla::delSistema('codigo'));
        } catch (\Throwable) {
            return false;
        }
    }

    /** Manda un código ya generado con la plantilla de autenticación («Copiar código»). */
    public function mandar(string $waId, string $codigo): void
    {
        $p = Plantilla::delSistema('codigo') ?? throw new RuntimeException('La plantilla de código de WhatsApp todavía no está aprobada por Meta.');
        $cuenta = Cuenta::actual();
        if (!$cuenta->conectada()) {
            throw new RuntimeException('WhatsApp no está vinculado.');
        }
        $this->api->post($cuenta->phone_number_id.'/messages', [
            'messaging_product' => 'whatsapp', 'recipient_type' => 'individual', 'to' => $waId, 'type' => 'template',
            'template' => ['name' => $p->nombre, 'language' => ['code' => $p->idioma], 'components' => [
                ['type' => 'body', 'parameters' => [['type' => 'text', 'text' => $codigo]]],
                ['type' => 'button', 'sub_type' => 'url', 'index' => '0', 'parameters' => [['type' => 'text', 'text' => $codigo]]],
            ]],
        ]);
    }

    /** Genera un código nuevo y lo manda por WhatsApp al número indicado. */
    public function enviarCodigo(User $u, string $waId, string $tipo): void
    {
        if (!Plantilla::delSistema('codigo')) {
            throw new RuntimeException('La plantilla de código de WhatsApp todavía no está aprobada por Meta.');
        }
        if (!Cuenta::actual()->conectada()) {
            throw new RuntimeException('WhatsApp no está vinculado.');
        }
        if ($falta = self::espera($u, $tipo)) {
            throw new RuntimeException("Espere {$falta} segundos para pedir otro código.");
        }
        $codigo = (string) random_int(100000, 999999);
        CodigoVerificacion::where('user_id', $u->id)->where('tipo', $tipo)->whereNull('usado_en')->delete();
        $registro = CodigoVerificacion::create(['user_id' => $u->id, 'tipo' => $tipo, 'codigo' => Hash::make($codigo), 'expira_en' => now()->addMinutes(self::MINUTOS)]);
        try {
            $this->mandar($waId, $codigo);
        } catch (RuntimeException $e) {
            $registro->delete();
            throw $e;
        }
    }

    /** @return string|null  null = correcto; texto = el error */
    public static function comprobar(User $u, string $codigo, string $tipo): ?string
    {
        $r = CodigoVerificacion::where('user_id', $u->id)->where('tipo', $tipo)->whereNull('usado_en')->latest('id')->first();
        if (!$r) {
            return 'No hay un código vigente. Pida uno nuevo.';
        }
        if ($r->expira_en->isPast()) {
            return 'El código venció. Pida uno nuevo.';
        }
        if ($r->intentos >= self::INTENTOS) {
            return 'Demasiados intentos con este código. Pida uno nuevo.';
        }
        if (!Hash::check(preg_replace('/\D/', '', $codigo), $r->codigo)) {
            $r->increment('intentos');
            $quedan = self::INTENTOS - $r->intentos;

            return $quedan > 0 ? "Código incorrecto. Le quedan {$quedan} intento(s)." : 'Código incorrecto. Pida uno nuevo.';
        }
        $r->update(['usado_en' => now()]);

        return null;
    }

    /** «50688887777» → «+506 8888 7777». */
    public static function bonito(string $waId): string
    {
        return preg_match('/^(50[2-7])(\d{4})(\d{4})$/', $waId, $m) ? "+{$m[1]} {$m[2]} {$m[3]}" : '+'.$waId;
    }
}
