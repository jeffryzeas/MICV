<?php

namespace App\Services\WhatsApp;

use App\Models\Actividad;
use App\Models\WhatsApp\Cuenta;
use App\Models\WhatsApp\Plantilla;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Vincular, revisar y desvincular el número de WhatsApp (API oficial de Meta). */
class Conexion
{
    public const CAMPOS_WEBHOOK = 'messages,message_template_status_update,account_update,phone_number_quality_update,smb_message_echoes,smb_app_state_sync,history';

    public function __construct(private Api $api)
    {
    }

    private function cuenta(): Cuenta
    {
        return $this->api->cuenta();
    }

    public static function urlWebhook(): string
    {
        return route('webhooks.whatsapp');
    }

    /**
     * Fin del registro integrado de Meta («Vincular con Meta»): llega el código de un solo uso
     * (dura 30 segundos) y los ID del número y de la cuenta de WhatsApp Business.
     */
    public function completarRegistro(string $codigo, ?string $wabaId, ?string $phoneId, ?string $businessId = null, bool $coexistencia = false): void
    {
        $c = $this->cuenta();
        if (!$c->puedeVincularConMeta()) {
            throw new RuntimeException('Primero guarde el ID de la app, la clave secreta y el ID de configuración de Meta.');
        }
        try {
            $resp = Http::timeout(25)->get(Api::BASE.'/'.$c->version.'/oauth/access_token', ['client_id' => $c->app_id, 'client_secret' => $c->app_secret, 'code' => $codigo]);
        } catch (\Illuminate\Http\Client\ConnectionException) {
            throw new RuntimeException('No se pudo conectar con Meta. Revise la conexión a internet del servidor.');
        }
        $r = $this->api->revisar($resp);
        $token = $r['access_token'] ?? throw new RuntimeException('Meta no entregó la llave de acceso. Vuelva a intentarlo.');
        // Si la ventana de Meta no avisó qué cuenta se eligió, se averigua con la llave recién entregada.
        $wabaId = $wabaId ?: $this->wabaDesdeToken($token);
        $c->fill(['token' => $token, 'waba_id' => $wabaId, 'business_id' => $businessId, 'metodo' => 'meta', 'coexistencia' => $coexistencia,
            'contactos_sync_en' => null, 'historial_sync_en' => null, 'historial_progreso' => null, 'historial_estado' => null,
            'token_vence' => isset($r['expires_in']) ? now()->addSeconds((int) $r['expires_in']) : null])->save();
        // En coexistencia Meta solo entrega la cuenta: el número se busca en ella.
        $c->update(['phone_number_id' => $phoneId ?: $this->buscarNumero($wabaId, $coexistencia)]);

        $this->suscribirApp();
        if (!$coexistencia) {
            $this->registrarNumero(); // en coexistencia el número ya está registrado en la app del celular
        }
        $this->terminar($coexistencia ? 'coexistencia' : 'meta');
        if ($coexistencia) {
            $this->sincronizarCelular();
        }
    }

    /** La cuenta de WhatsApp Business que se acaba de compartir (Meta pone la más reciente primero). */
    private function wabaDesdeToken(string $token): string
    {
        $d = $this->api->get('debug_token', ['input_token' => $token], $this->api->tokenApp())['data'] ?? [];
        foreach ($d['granular_scopes'] ?? [] as $g) {
            if (($g['scope'] ?? '') === 'whatsapp_business_management' && !empty($g['target_ids'][0])) {
                return (string) $g['target_ids'][0];
            }
        }
        throw new RuntimeException('Meta no indicó qué cuenta de WhatsApp Business se compartió. Vuelva a vincular y, en la ventana de Meta, elija la cuenta y el número hasta el final.');
    }

    /** El número de la cuenta (en coexistencia, el que sigue en la app WhatsApp Business). */
    private function buscarNumero(string $wabaId, bool $coexistencia): string
    {
        $lista = $this->api->get($wabaId.'/phone_numbers', ['fields' => 'id,display_phone_number,verified_name,is_on_biz_app,platform_type'])['data'] ?? [];
        if (!$lista) {
            throw new RuntimeException('La cuenta de WhatsApp Business no tiene números. Vuelva a intentarlo.');
        }
        $elegido = $coexistencia ? (collect($lista)->firstWhere('is_on_biz_app', true) ?? $lista[0]) : $lista[0];

        return (string) $elegido['id'];
    }

    /**
     * Pide a Meta los contactos y el historial de chats de la app del celular.
     * Llegan después por el webhook. Meta lo permite una sola vez y dentro de las 24 h siguientes a vincular.
     */
    public function sincronizarCelular(): array
    {
        $c = $this->cuenta();
        $hecho = [];
        foreach (['smb_app_state_sync' => 'contactos_sync_en', 'history' => 'historial_sync_en'] as $tipo => $campo) {
            if ($c->$campo) {
                continue;
            }
            try {
                $this->api->post($c->phone_number_id.'/smb_app_data', ['messaging_product' => 'whatsapp', 'sync_type' => $tipo]);
                $c->update([$campo => now()] + ($tipo === 'history' ? ['historial_estado' => 'Esperando que acepte compartir el historial en el celular…'] : []));
                $hecho[] = $tipo;
            } catch (ErrorMeta $e) {
                $c->update(['ultimo_error' => ($tipo === 'history' ? 'Historial: ' : 'Contactos: ').$e->getMessage()]);
            }
        }

        return $hecho;
    }

    /** Conexión manual: ID del número, ID de la cuenta y una llave permanente de «usuario del sistema». */
    public function conectarManual(string $phoneId, string $wabaId, string $token): void
    {
        $c = $this->cuenta();
        // Primero se prueba la llave: si no sirve, no se toca la conexión actual.
        $info = $this->api->get($phoneId, ['fields' => 'display_phone_number,verified_name'], $token);
        if (empty($info['display_phone_number'])) {
            throw new RuntimeException('Ese ID no corresponde a un número de WhatsApp Business.');
        }
        $c->fill(['token' => $token, 'phone_number_id' => $phoneId, 'waba_id' => $wabaId, 'metodo' => 'manual', 'token_vence' => null])->save();
        $this->suscribirApp();
        $this->terminar('manual');
    }

    private function terminar(string $metodo): void
    {
        $c = $this->cuenta();
        $c->fill(['conectado_en' => now(), 'ultimo_error' => null])->save();
        $this->refrescar();
        if ($c->app_id && $c->app_secret) {
            try {
                $this->configurarWebhook();
            } catch (RuntimeException $e) {
                $c->update(['ultimo_error' => 'Webhook: '.$e->getMessage()]);
            }
        }
        Actividad::registrar('whatsapp_vincular', ($c->numero ?: $c->phone_number_id).' ('.$metodo.')');
    }

    /** La app recibe los mensajes y estados de esta cuenta de WhatsApp Business. */
    public function suscribirApp(): void
    {
        $this->api->post($this->cuenta()->waba_id.'/subscribed_apps');
    }

    /** Activa el número en la API (si ya estaba activo, Meta lo indica y se sigue). */
    public function registrarNumero(): void
    {
        $c = $this->cuenta();
        $pin = $c->pin ?: (string) random_int(100000, 999999);
        try {
            $this->api->post($c->phone_number_id.'/register', ['messaging_product' => 'whatsapp', 'pin' => $pin]);
            $c->update(['pin' => $pin]);
        } catch (ErrorMeta $e) {
            // Número ya registrado o con PIN propio: no impide usarlo.
            if (!str_contains(mb_strtolower($e->detalle.' '.$e->getMessage()), 'already') && $e->codigoMeta !== 133005 && $e->codigoMeta !== 100) {
                throw $e;
            }
        }
    }

    /** Datos del número y de la llave. */
    public function refrescar(): array
    {
        $c = $this->cuenta();
        $info = $this->api->get($c->phone_number_id, ['fields' => 'display_phone_number,verified_name,quality_rating,messaging_limit_tier,name_status,code_verification_status']);
        $c->fill([
            'numero' => $info['display_phone_number'] ?? $c->numero,
            'nombre_verificado' => $info['verified_name'] ?? $c->nombre_verificado,
            'calidad' => $info['quality_rating'] ?? null,
            'limite_mensajes' => $info['messaging_limit_tier'] ?? null,
        ]);
        if ($c->app_id && $c->app_secret) {
            try {
                $d = $this->api->get('debug_token', ['input_token' => $c->token], $this->api->tokenApp())['data'] ?? [];
                $vence = (int) ($d['expires_at'] ?? 0);
                $c->token_vence = $vence > 0 ? Carbon::createFromTimestamp($vence) : null;
            } catch (RuntimeException) {
            }
        }
        $c->save();

        return $info;
    }

    /** Le dice a Meta a dónde mandar los mensajes que llegan (necesita el sistema en https público). */
    public function configurarWebhook(): void
    {
        $c = $this->cuenta();
        $url = self::urlWebhook();
        if (!str_starts_with($url, 'https://') || preg_match('~https://(localhost|127\.|10\.|192\.168\.)~', $url)) {
            throw new RuntimeException('El webhook necesita que el sistema esté publicado con https (ahora es '.$url.').');
        }
        $this->api->postForm($c->app_id.'/subscriptions', [
            'object' => 'whatsapp_business_account',
            'callback_url' => $url,
            'verify_token' => $c->verify_token,
            'fields' => self::CAMPOS_WEBHOOK,
            'include_values' => 'true',
        ], $this->api->tokenApp());
    }

    /**
     * Mensaje de prueba. Usa una plantilla propia aprobada que no pida datos ni archivo;
     * «hello_world» (la de ejemplo de Meta) solo sirve con los números de prueba.
     */
    public function probar(string $waId): string
    {
        $p = Plantilla::where('estado', 'APPROVED')->where('nombre', '!=', 'hello_world')
            ->where(fn ($q) => $q->whereNull('encabezado')->orWhereIn('encabezado', ['TEXT', 'NONE', '']))
            ->orderBy('nombre')->get()->first(fn (Plantilla $p) => $p->cantidadVariables() === 0
                && !preg_match('/\{\{/', (string) $p->encabezado_texto));
        $r = $this->api->post($this->cuenta()->phone_number_id.'/messages', [
            'messaging_product' => 'whatsapp', 'to' => $waId, 'type' => 'template',
            'template' => ['name' => $p?->nombre ?? 'hello_world', 'language' => ['code' => $p?->idioma ?? 'en_US']],
        ]);
        $this->ultimaPrueba = $p?->nombre ?? 'hello_world';

        return (string) ($r['messages'][0]['id'] ?? '');
    }

    /** Nombre de la plantilla que usó la última prueba. */
    public ?string $ultimaPrueba = null;

    public function desconectar(): void
    {
        $c = $this->cuenta();
        Actividad::registrar('whatsapp_desvincular', (string) ($c->numero ?: $c->phone_number_id));
        $c->fill(['coexistencia' => false, 'contactos_sync_en' => null, 'historial_sync_en' => null, 'historial_progreso' => null, 'historial_estado' => null,
            'token' => null, 'token_vence' => null, 'waba_id' => null, 'phone_number_id' => null, 'business_id' => null, 'numero' => null,
            'nombre_verificado' => null, 'calidad' => null, 'limite_mensajes' => null, 'metodo' => null, 'conectado_en' => null, 'ultimo_error' => null])->save();
    }
}
