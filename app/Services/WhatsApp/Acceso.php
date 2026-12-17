<?php

namespace App\Services\WhatsApp;

use App\Models\WhatsApp\Cuenta;
use App\Models\WhatsApp\Plantilla;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Código de verificación por WhatsApp al crear la cuenta (plantilla de autenticación con el botón «Copiar código»).
 */
class Acceso
{
    public const MINUTOS = 10;

    public function __construct(private Api $api)
    {
    }

    public static function huella(string $waId): string
    {
        return hash_hmac('sha256', 'wa:'.$waId, (string) config('app.key'));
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

    /** «50688887777» → «+506 8888 7777». */
    public static function bonito(string $waId): string
    {
        return preg_match('/^(50[2-7])(\d{4})(\d{4})$/', $waId, $m) ? "+{$m[1]} {$m[2]} {$m[3]}" : '+'.$waId;
    }
}
